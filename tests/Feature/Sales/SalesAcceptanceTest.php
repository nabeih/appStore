<?php

namespace Tests\Feature\Sales;

use App\Actions\Customers\RecordCustomerReceiptAction;
use App\Actions\Finance\PostJournalAction;
use App\Actions\Sales\ExchangeSaleAction;
use App\Actions\Sales\PostSaleAction;
use App\Actions\Sales\ReturnSaleAction;
use App\Actions\Sales\ReverseSalesOperationAction;
use App\Actions\Sales\SaveSaleAction;
use App\Models\CustomerReceipt;
use App\Models\FinancialAccount;
use App\Models\JournalLine;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class SalesAcceptanceTest extends SalesTestCase
{
    public function test_cash_sale_posts_revenue_historical_cost_profit_and_inventory_atomically(): void
    {
        $variant = $this->stock();
        $invoice = $this->sale($variant);
        $this->assertSame(7000, (int) $invoice->total_minor);
        $this->assertSame(4000, (int) $invoice->cost_minor);
        $this->assertSame(0, $invoice->due_minor);
        $this->assertSame(-7000, $this->balance('sales'));
        $this->assertSame(4000, $this->balance('cogs'));
        $this->assertSame(7000, app(PostJournalAction::class)->balance($this->cash->id));
        $this->assertDatabaseHas('inventories', ['product_variant_id' => $variant->id, 'quantity' => 8, 'value_minor' => 16000]);
    }

    public function test_part_paid_sale_and_later_collection_do_not_create_new_revenue_or_cost(): void
    {
        $invoice = $this->sale($this->stock(), ['payment_mode' => 'partial', 'payments' => [['account_id' => $this->cash->id, 'amount' => '30']]]);
        $this->assertSame(4000, $invoice->due_minor);
        $data = ['client_uuid' => (string) Str::uuid(), 'branch_id' => $this->branchId, 'customer_id' => $this->customer->id,
            'allocations' => [['sale_invoice_id' => $invoice->id, 'amount' => '40']], 'payments' => [['account_id' => $this->cash->id, 'amount' => '40']]];
        app(RecordCustomerReceiptAction::class)->execute($data, $this->owner);
        app(RecordCustomerReceiptAction::class)->execute($data, $this->owner);
        $this->assertSame(0, $invoice->fresh()->due_minor);
        $this->assertSame(-7000, $this->balance('sales'));
        $this->assertSame(4000, $this->balance('cogs'));
        $this->assertSame(7000, app(PostJournalAction::class)->balance($this->cash->id));
        $this->assertDatabaseCount('customer_receipts', 2);
    }

    public function test_split_receipt_credits_only_the_selected_cash_and_wallet_accounts(): void
    {
        $wallet = FinancialAccount::create(['name' => 'محفظة محددة', 'code' => 'WALLET', 'type' => 'wallet', 'branch_id' => $this->branchId]);
        $invoice = $this->sale($this->stock('50'), ['payment_mode' => 'partial', 'payments' => [
            ['account_id' => $this->cash->id, 'amount' => '30'], ['account_id' => $wallet->id, 'amount' => '20', 'confirmed' => true]]]);
        $this->assertSame(5000, $invoice->due_minor);
        $this->assertSame(3000, app(PostJournalAction::class)->balance($this->cash->id));
        $this->assertSame(2000, app(PostJournalAction::class)->balance($wallet->id));
    }

    public function test_cash_tender_overpayment_becomes_change_not_income_or_customer_credit(): void
    {
        $invoice = $this->sale($this->stock('40'), ['customer_id' => null, 'payments' => [['account_id' => $this->cash->id, 'amount' => '100']]]);
        $this->assertSame(8000, (int) $invoice->paid_minor);
        $this->assertSame(2000, (int) CustomerReceipt::firstOrFail()->change_minor);
        $this->assertSame(8000, app(PostJournalAction::class)->balance($this->cash->id));
        $this->assertSame(0, $this->balance('customer_credit'));
    }

    public function test_invoice_discount_is_allocated_once_and_a_half_return_receives_45(): void
    {
        $invoice = $this->sale($this->stock('50'), ['discount' => ['type' => 'amount', 'value' => '10']]);
        $this->assertSame(9000, (int) $invoice->total_minor);
        $return = app(ReturnSaleAction::class)->execute($invoice, $this->returnData($invoice, 1,
            ['refund_payments' => [['account_id' => $this->cash->id, 'amount' => '45']]]), $this->owner);
        $this->assertSame(4500, (int) $return->total_minor);
        $this->assertSame(4500, (int) $return->refund_minor);
        $this->assertSame(0, $invoice->fresh()->due_minor);
    }

    public function test_conditional_percentage_discount_is_allocated_and_original_terms_are_saved(): void
    {
        $first = $this->stock('30', '10', 10, 'CONDITION-A');
        $second = $this->stock('20', '8', 10, 'CONDITION-B');
        $invoice = $this->sale($first, ['rows' => [
            ['product_variant_id' => $first->id, 'quantity' => 1],
            ['product_variant_id' => $second->id, 'quantity' => 1],
        ], 'discount' => ['type' => 'percent', 'value' => '10', 'minimum_purchase' => '50']]);

        $this->assertSame(4500, (int) $invoice->total_minor);
        $this->assertSame(500, (int) $invoice->invoice_discount_minor);
        $this->assertSame([300, 200], $invoice->items()->orderByDesc('gross_minor')->pluck('invoice_discount_minor')->map(fn ($value): int => (int) $value)->all());
        $this->assertSame('50', $invoice->discount_instructions['discount']['minimum_purchase']);
    }

    public function test_conditional_discount_is_not_applied_below_its_minimum_but_terms_remain_auditable(): void
    {
        $invoice = $this->sale($this->stock('25'), [
            'discount' => ['type' => 'amount', 'value' => '10', 'minimum_purchase' => '60'],
        ]);

        $this->assertSame(5000, (int) $invoice->total_minor);
        $this->assertSame(0, (int) $invoice->invoice_discount_minor);
        $this->assertSame('60', $invoice->discount_instructions['discount']['minimum_purchase']);
    }

    public function test_repeated_returns_recover_conditional_discount_once_when_remaining_goods_lose_eligibility(): void
    {
        $variant = $this->stock('10', '2', 20, 'CONDITIONAL-RETURN');
        $invoice = $this->sale($variant, ['rows' => [['product_variant_id' => $variant->id, 'quantity' => 10]],
            'discount' => ['type' => 'amount', 'value' => '20', 'minimum_purchase' => '80'],
            'reason' => 'عرض مشروط موثق']);

        foreach ([1, 2] as $index) {
            $return = app(ReturnSaleAction::class)->execute($invoice, $this->returnData($invoice, 1, [
                'refund_payments' => [['account_id' => $this->cash->id, 'amount' => '8']],
            ]), $this->owner);
            $this->assertSame(800, (int) $return->total_minor, 'return '.$index);
            $this->assertSame(0, (int) $return->discount_recovered_minor);
            $invoice->refresh();
        }

        $data = $this->returnData($invoice, 1);
        $crossing = app(ReturnSaleAction::class)->execute($invoice, $data, $this->owner);
        $replay = app(ReturnSaleAction::class)->execute($invoice, $data, $this->owner);

        $this->assertTrue($crossing->is($replay));
        $this->assertSame(0, (int) $crossing->total_minor);
        $this->assertSame(600, (int) $crossing->discount_recovered_minor);
        $this->assertFalse($crossing->discount_snapshot['eligible_after']);
        $this->assertSame(600, $invoice->fresh()->due_minor);
        $this->assertSame(1000, $invoice->fresh()->net_returned_minor);
        $this->assertSame(1000, $this->balance('sales_returns'));
        $this->assertDatabaseCount('sale_returns', 3);
        $this->assertSame(0, (int) JournalLine::sum('debit_minor') - (int) JournalLine::sum('credit_minor'));
        $this->assertSame(0, Artisan::call('app:sales-audit', ['--json' => true]));

        app(ReverseSalesOperationAction::class)->saleReturn($crossing, [
            'reason' => 'عكس آخر مرتجع بعد المراجعة', 'goods_confirmed' => true, 'funds_confirmed' => true,
        ], $this->owner);
        $invoice->refresh();
        $this->assertSame(0, (int) $invoice->discount_recovered_minor);
        $this->assertSame(0, $invoice->due_minor);
        $this->assertSame(1600, $invoice->net_returned_minor);
        $this->assertSame(1600, $this->balance('sales_returns'));
    }

    public function test_crossing_the_condition_on_first_return_reduces_refund_and_preview_explains_the_impact(): void
    {
        $variant = $this->stock('10', '2', 20, 'CONDITION-PREVIEW');
        $invoice = $this->sale($variant, ['rows' => [['product_variant_id' => $variant->id, 'quantity' => 10]],
            'discount' => ['type' => 'amount', 'value' => '20', 'minimum_purchase' => '80'],
            'reason' => 'عرض مشروط موثق']);
        $data = $this->returnData($invoice, 3, [
            'refund_payments' => [['account_id' => $this->cash->id, 'amount' => '10']],
        ]);

        $this->postJson(route('sales.returns.preview', $invoice), $data)
            ->assertOk()->assertJsonPath('total', '10.00')->assertJsonPath('discount_impact', '14.00')
            ->assertJsonPath('discount_condition_lost', true);
        $return = app(ReturnSaleAction::class)->execute($invoice, $data, $this->owner);

        $this->assertSame(1000, (int) $return->total_minor);
        $this->assertSame(0, (int) $return->discount_recovered_minor);
        $this->assertSame(0, $invoice->fresh()->due_minor);
    }

    public function test_conditional_discount_return_reduces_a_part_paid_invoice_without_new_cash(): void
    {
        $variant = $this->stock('10', '2', 20, 'CONDITION-PARTIAL');
        $invoice = $this->sale($variant, ['rows' => [['product_variant_id' => $variant->id, 'quantity' => 10]],
            'discount' => ['type' => 'amount', 'value' => '20', 'minimum_purchase' => '80'],
            'reason' => 'عرض مشروط موثق', 'payment_mode' => 'partial',
            'payments' => [['account_id' => $this->cash->id, 'amount' => '40']]]);

        $return = app(ReturnSaleAction::class)->execute($invoice, $this->returnData($invoice, 3), $this->owner);

        $this->assertSame(1000, (int) $return->total_minor);
        $this->assertSame(1000, (int) $return->debt_reduction_minor);
        $this->assertSame(0, (int) $return->credit_minor);
        $this->assertSame(3000, $invoice->fresh()->due_minor);
        $this->assertSame(4000, app(PostJournalAction::class)->balance($this->cash->id));
    }

    public function test_exchange_uses_recalculated_conditional_return_value(): void
    {
        $original = $this->stock('10', '2', 20, 'CONDITION-EXCHANGE-OLD');
        $replacement = $this->stock('20', '5', 20, 'CONDITION-EXCHANGE-NEW');
        $invoice = $this->sale($original, ['rows' => [['product_variant_id' => $original->id, 'quantity' => 10]],
            'discount' => ['type' => 'amount', 'value' => '20', 'minimum_purchase' => '80'],
            'reason' => 'عرض مشروط موثق']);

        $data = ['client_uuid' => (string) Str::uuid(), 'reason' => 'استبدال موثق',
            'return_rows' => [['sale_item_id' => $invoice->items()->firstOrFail()->id, 'quantity' => 3, 'condition' => 'resellable']],
            'rows' => [['product_variant_id' => $replacement->id, 'quantity' => 1]],
            'payments' => [['account_id' => $this->cash->id, 'amount' => '10']]];
        $preview = app(ExchangeSaleAction::class)->preview($invoice, $data, $this->owner);
        $exchange = app(ExchangeSaleAction::class)->execute($invoice, $data, $this->owner);

        $this->assertSame('10.00', $preview['return_total']);
        $this->assertTrue($preview['discount_condition_lost']);
        $this->assertSame(1000, (int) $exchange->saleReturn->total_minor);
        $this->assertSame(0, (int) $exchange->saleReturn->discount_recovered_minor);
        $this->assertSame(0, $exchange->newInvoice->due_minor);
        $this->assertSame(9000, app(PostJournalAction::class)->balance($this->cash->id));
    }

    public function test_return_70_on_invoice_100_paid_40_cancels_60_debt_and_creates_10_credit(): void
    {
        $variant = $this->stock('10', '2');
        $invoice = $this->sale($variant, ['rows' => [['product_variant_id' => $variant->id, 'quantity' => 10]],
            'payment_mode' => 'partial', 'payments' => [['account_id' => $this->cash->id, 'amount' => '40']]]);
        $return = app(ReturnSaleAction::class)->execute($invoice, $this->returnData($invoice, 7), $this->owner);
        $this->assertSame(6000, (int) $return->debt_reduction_minor);
        $this->assertSame(1000, (int) $return->credit_minor);
        $this->assertSame(0, $invoice->fresh()->due_minor);
        $this->assertSame(0, $this->balance('receivables'));
        $this->assertSame(-1000, $this->balance('customer_credit'));
        $this->assertSame(4000, app(PostJournalAction::class)->balance($this->cash->id));
    }

    public function test_exchange_posts_old_return_new_sale_and_10_receipt_with_negative_5_profit_change(): void
    {
        $old = $this->stock('50', '30', 10, 'OLD');
        $replacement = $this->stock('60', '45', 10, 'NEW');
        $invoice = $this->sale($old, ['rows' => [['product_variant_id' => $old->id, 'quantity' => 1]]]);
        $beforeProfit = -$this->balance('sales') - $this->balance('cogs') - $this->balance('sales_returns');
        $exchange = app(ExchangeSaleAction::class)->execute($invoice, ['client_uuid' => (string) Str::uuid(), 'reason' => 'استبدال',
            'return_rows' => [['sale_item_id' => $invoice->items()->first()->id, 'quantity' => 1, 'condition' => 'resellable']],
            'rows' => [['product_variant_id' => $replacement->id, 'quantity' => 1]], 'payments' => [['account_id' => $this->cash->id, 'amount' => '10']]], $this->owner);
        $afterProfit = -$this->balance('sales') - $this->balance('cogs') - $this->balance('sales_returns');
        $this->assertSame(-500, $afterProfit - $beforeProfit);
        $this->assertSame(0, $exchange->newInvoice->due_minor);
        $this->assertSame(6000, app(PostJournalAction::class)->balance($this->cash->id));
        $this->assertDatabaseHas('inventories', ['product_variant_id' => $old->id, 'quantity' => 10]);
        $this->assertDatabaseHas('inventories', ['product_variant_id' => $replacement->id, 'quantity' => 9]);
    }

    public function test_sale_return_and_post_replays_have_one_stock_and_financial_effect(): void
    {
        $variant = $this->stock();
        $data = $this->saleData($variant);
        $draft = app(SaveSaleAction::class)->execute($data, $this->owner);
        $invoice = app(PostSaleAction::class)->execute($draft, $this->owner);
        app(SaveSaleAction::class)->execute($data, $this->owner);
        app(PostSaleAction::class)->execute($draft, $this->owner);
        $returnData = $this->returnData($invoice, 1);
        app(ReturnSaleAction::class)->execute($invoice, $returnData, $this->owner);
        app(ReturnSaleAction::class)->execute($invoice, $returnData, $this->owner);
        $this->assertDatabaseCount('sale_invoices', 1);
        $this->assertDatabaseCount('sale_returns', 1);
        $this->assertDatabaseCount('customer_receipts', 1);
        $this->assertDatabaseHas('inventories', ['product_variant_id' => $variant->id, 'quantity' => 9]);
        $this->assertSame(0, (int) JournalLine::sum('debit_minor') - (int) JournalLine::sum('credit_minor'));
    }

    public function test_cash_return_rounding_is_separate_from_customer_credit_and_reverses_with_the_return(): void
    {
        $variant = $this->stock('10.35', '2', 2, 'ROUND-UP');
        $invoice = $this->sale($variant, ['rows' => [['product_variant_id' => $variant->id, 'quantity' => 2]]]);
        $data = $this->returnData($invoice, 1, ['refund_payments' => [['account_id' => $this->cash->id, 'amount' => '11']],
            'rounding' => ['mode' => 'up', 'confirmed' => true, 'customer_confirmed' => true]]);
        $return = app(ReturnSaleAction::class)->execute($invoice, $data, $this->owner);

        $this->assertSame(65, (int) $return->rounding_minor);
        $this->assertSame(1100, (int) $return->refund_minor);
        $this->assertSame(1100, (int) $return->credit_minor);
        $this->assertSame(65, $this->balance('cash_rounding_expense'));
        $this->assertSame(0, $this->balance('customer_credit'));
        $this->assertSame(0, (int) JournalLine::sum('debit_minor') - (int) JournalLine::sum('credit_minor'));

        app(ReverseSalesOperationAction::class)->saleReturn($return, ['reason' => 'عكس فرق التقريب بعد المراجعة', 'goods_confirmed' => true, 'funds_confirmed' => true], $this->owner);
        $this->assertSame(0, $this->balance('cash_rounding_expense'));
    }

    public function test_cash_rounding_rejects_non_cash_or_missing_customer_confirmation(): void
    {
        $variant = $this->stock('10.35', '2', 2, 'ROUND-BANK');
        $invoice = $this->sale($variant, ['rows' => [['product_variant_id' => $variant->id, 'quantity' => 2]]]);
        $bank = FinancialAccount::create(['name' => 'بنك التجربة', 'code' => 'ROUND-BANK', 'type' => 'bank', 'branch_id' => $this->branchId]);
        $this->expectException(ValidationException::class);
        app(ReturnSaleAction::class)->execute($invoice, $this->returnData($invoice, 1, ['refund_payments' => [['account_id' => $bank->id, 'amount' => '11', 'confirmed' => true]],
            'rounding' => ['mode' => 'up', 'confirmed' => true, 'customer_confirmed' => false]]), $this->owner);
    }

    public function test_exact_cash_return_does_not_require_rounding_confirmation(): void
    {
        $variant = $this->stock('10.35', '2', 2, 'ROUND-EXACT');
        $invoice = $this->sale($variant, ['rows' => [['product_variant_id' => $variant->id, 'quantity' => 2]]]);
        $return = app(ReturnSaleAction::class)->execute($invoice, $this->returnData($invoice, 1, [
            'refund_payments' => [['account_id' => $this->cash->id, 'amount' => '10.35']],
            'rounding' => ['mode' => 'none', 'confirmed' => false, 'customer_confirmed' => false],
        ]), $this->owner);

        $this->assertSame(0, (int) $return->rounding_minor);
        $this->assertSame(1035, (int) $return->refund_minor);
    }

    public function test_cash_return_rounding_down_records_income_without_creating_customer_credit(): void
    {
        $variant = $this->stock('10.35', '2', 2, 'ROUND-DOWN');
        $invoice = $this->sale($variant, ['rows' => [['product_variant_id' => $variant->id, 'quantity' => 2]]]);
        $return = app(ReturnSaleAction::class)->execute($invoice, $this->returnData($invoice, 1, [
            'refund_payments' => [['account_id' => $this->cash->id, 'amount' => '10']],
            'rounding' => ['mode' => 'down', 'confirmed' => true, 'customer_confirmed' => true],
        ]), $this->owner);

        $this->assertSame(-35, (int) $return->rounding_minor);
        $this->assertSame(-35, $this->balance('cash_rounding_income'));
        $this->assertSame(0, $this->balance('customer_credit'));
        $this->assertSame(0, (int) JournalLine::sum('debit_minor') - (int) JournalLine::sum('credit_minor'));
    }

    public function test_return_preview_accepts_arabic_amount_digits_without_rounding_customer_credit(): void
    {
        $variant = $this->stock('10.35', '2', 2, 'ROUND-ARABIC');
        $invoice = $this->sale($variant, ['rows' => [['product_variant_id' => $variant->id, 'quantity' => 2]]]);
        $data = $this->returnData($invoice, 1, ['refund_payments' => [['account_id' => $this->cash->id, 'amount' => '١٠٫٣٥']]]);

        $this->postJson(route('sales.returns.preview', $invoice), $data)
            ->assertOk()->assertJsonPath('refund', '10.35')->assertJsonPath('credit_remaining', '0.00');
    }

    public function test_returning_an_already_returned_unit_is_rejected(): void
    {
        $variant = $this->stock();
        $invoice = $this->sale($variant, ['rows' => [['product_variant_id' => $variant->id, 'quantity' => 1]]]);
        app(ReturnSaleAction::class)->execute($invoice, $this->returnData($invoice, 1), $this->owner);
        $this->expectException(ValidationException::class);
        app(ReturnSaleAction::class)->execute($invoice, $this->returnData($invoice, 1), $this->owner);
    }
}
