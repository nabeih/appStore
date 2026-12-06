<?php

namespace App\Actions\Sales;

use App\Actions\Customers\RecordCustomerReceiptAction;
use App\Actions\Finance\ManageFinancialAccountsAction;
use App\Actions\Finance\PostJournalAction;
use App\Actions\Inventory\CorrectDocumentItemAction;
use App\Actions\Inventory\ManageInventoryDamage;
use App\Actions\Inventory\ProgressiveOperation;
use App\Actions\Inventory\StockLedger;
use App\Models\Branch;
use App\Models\Customer;
use App\Models\FinancialAccount;
use App\Models\SaleInvoice;
use App\Models\SaleItem;
use App\Models\SaleReturn;
use App\Models\User;
use App\Support\Sales\Money;
use App\Support\Sales\OperationContext;
use Illuminate\Validation\ValidationException;

class ReturnSaleAction
{
    public function __construct(private StockLedger $stock, private ManageFinancialAccountsAction $accounts, private PostJournalAction $journal) {}

    public function prepare(SaleInvoice $invoice, array $data, User $actor, bool $exchange = false): array
    {
        $branch = OperationContext::branch($actor, $invoice->branch_id, $exchange ? 'sales.exchange' : 'sales.return');
        $date = OperationContext::date($branch, $data['transaction_date'] ?? null);
        abort_unless($invoice->status === 'approved', 409, 'المرتجع يحتاج فاتورة بيع معتمدة. افتح الفاتورة الأصلية من فواتير المبيعات وراجع حالتها؛ لا تستخدم تصحيح المخزون لإرجاع قطعة مباعة.');
        app(ProgressiveOperation::class)->assertOriginalSale($invoice);
        $items = $invoice->items()->orderBy('id')->get()->keyBy('id');
        $rows = [];
        $selected = [];
        $selectedConditions = [];
        $historicalTotal = $cost = 0;
        foreach ($data['rows'] as $rowIndex => $input) {
            $item = $items->get($input['sale_item_id']);
            $quantity = (int) $input['quantity'];
            $alreadySelected = (int) ($selected[$item?->id ?? 0] ?? 0);
            if (! $item || $quantity <= 0 || $alreadySelected + $quantity > $item->quantity - $item->returned_quantity) {
                $this->fail('الكمية تتجاوز المتبقي القابل للإرجاع، أو أن السطر لا يخص الفاتورة.');
            }
            $selected[$item->id] = $alreadySelected + $quantity;
            if ($item->cost_minor === null || $item->unit_cost === null) {
                $this->fail('التكلفة التاريخية مفقودة لهذا السطر. يلزم مراجعتها؛ لن تستخدم تكلفة اليوم.');
            }
            $before = (int) $item->returned_quantity + $alreadySelected;
            $after = $before + $quantity;
            $net = Money::ratio((int) $item->net_minor, $after, $item->quantity) - Money::ratio((int) $item->net_minor, $before, $item->quantity);
            $effectiveCost = CorrectDocumentItemAction::saleCost($item);
            $rowCost = Money::ratio($effectiveCost, $after, $item->quantity) - Money::ratio($effectiveCost, $before, $item->quantity);
            $condition = $input['condition'];
            if (! in_array($condition, ['resellable', 'inspection', 'repair', 'damaged'], true)) {
                $this->fail('حدد حالة البضاعة المرتجعة.');
            }
            $conditionKey = $item->id.':'.$condition;
            if (isset($selectedConditions[$conditionKey])) {
                $this->fail('اجمع كمية الحالة الواحدة في سطر واحد؛ يمكن تقسيم البند بين حالات مختلفة فقط.');
            }
            $selectedConditions[$conditionKey] = true;
            if ($condition !== 'resellable' && blank($input['damage_reason'] ?? null)) {
                $this->fail('اكتب سبب عزل القطع غير السليمة حتى يمكن متابعتها ومعالجتها.');
            }
            $recoverable = $condition === 'damaged' && filled($input['recoverable_value'] ?? null)
                ? Money::minor($input['recoverable_value']) : $rowCost;
            if ($recoverable > $rowCost) {
                throw ValidationException::withMessages(["rows.{$rowIndex}.recoverable_value" => 'القيمة القابلة للاسترداد لا يمكن أن تتجاوز التكلفة التاريخية لهذا المرتجع ('.Money::format($rowCost).' ₪). اترك الحقل فارغًا لتقييمه لاحقًا في إدارة التالف.']);
            }
            $base = (int) $item->gross_minor - (int) $item->line_discount_minor;
            $rowBase = Money::ratio($base, $after, $item->quantity) - Money::ratio($base, $before, $item->quantity);
            $rows[] = ['item' => $item, 'quantity' => $quantity, 'condition' => $condition, 'net_minor' => $net,
                'base_minor' => $rowBase,
                'cost_minor' => $rowCost, 'recoverable_minor' => $recoverable,
                'damage_reason' => $input['damage_reason'] ?? null, 'condition_notes' => $input['condition_notes'] ?? null];
            $historicalTotal += $net;
            $cost += $rowCost;
        }
        if ($rows === []) {
            $this->fail('اختر قطعة واحدة على الأقل للإرجاع.');
        }
        $discount = $this->conditionalDiscount($invoice, $items->all(), $rows, $historicalTotal);
        $total = $discount['total'];
        if ($discount['recalculated']) {
            $allocations = Money::allocate($total, array_column($rows, 'base_minor'));
            foreach ($rows as $index => &$row) {
                $row['net_minor'] = $allocations[$index];
            }
            unset($row);
        }
        app(ProgressiveOperation::class)->assertStocks($invoice->branch_id, array_map(fn ($row) => $row['item']->product_variant_id, $rows));
        $customerId = $invoice->customer_id ?? ($data['customer_id'] ?? null);
        if ($customerId) {
            $customerId = Customer::findOrFail($customerId)->id;
        }
        if ($discount['recovered'] > 0 && ! $customerId) {
            $this->fail('فقدت البضاعة المتبقية شرط الخصم وأصبح فرق على الفاتورة. اختر عميلًا معرفًا لتسجيل الفرق ثم تحصيله بصورة موثقة.');
        }
        $debt = min($invoice->due_minor, $total);
        $credit = $total - $debt;
        $entitlement = $credit;
        $rounding = $this->rounding($data['rounding'] ?? [], $data['refund_payments'] ?? [], $credit, $exchange);
        $credit = Money::add($credit, $rounding['amount']);
        $refund = $this->accounts->payments($data['refund_payments'] ?? [], $invoice->branch_id, $credit);
        if ($rounding['amount'] !== 0 && $refund['paid'] !== $credit) {
            $this->fail('التقريب النقدي يقتضي رد المبلغ النقدي المعدّل كاملًا في العملية نفسها؛ استخدم الرد الجزئي أو الرصيد الدائن دون تقريب.');
        }
        if (! $exchange && ! $customerId && $credit > $refund['paid']) {
            $this->fail('للاحتفاظ بمبلغ لصالح العميل اختر عميلًا معرفًا، أو أعد له كامل المبلغ المستحق.');
        }
        if ($customerId && ($debt > 0 || $discount['recovered'] > 0 || $credit > $refund['paid'])) {
            app(ProgressiveOperation::class)->assertParty($invoice->branch_id, 'customer', $customerId);
        }

        return ['rows' => $rows, 'total' => $total, 'cost' => $cost, 'debt' => $debt, 'credit' => $credit, 'refund' => $refund,
            'discount_recovered' => $discount['recovered'], 'discount_snapshot' => $discount['snapshot'],
            'rounding' => $rounding, 'refund_entitlement' => $entitlement,
            'customer_id' => $customerId, 'date' => $date, 'due_after' => $invoice->due_minor - $debt + $discount['recovered']];
    }

    public function execute(SaleInvoice $invoice, array $data, User $actor, bool $exchange = false): SaleReturn
    {
        return OperationContext::run(function () use ($invoice, $data, $actor, $exchange): SaleReturn {
            OperationContext::ready();
            OperationContext::branch($actor, $invoice->branch_id, $exchange ? 'sales.exchange' : 'sales.return');
            $hash = OperationContext::hash([$invoice->id, $data]);
            if ($existing = SaleReturn::where('client_uuid', $data['client_uuid'])->first()) {
                return OperationContext::replay($existing, $hash);
            }
            $current = SaleInvoice::whereKey($invoice->id)->lockForUpdate()->firstOrFail();
            Branch::whereKey($current->branch_id)->lockForUpdate()->firstOrFail();
            $plan = $this->prepare($current, $data, $actor, $exchange);
            $this->accounts->assertFunds($plan['refund']['parts']);
            $return = SaleReturn::create(['client_uuid' => $data['client_uuid'], 'request_hash' => $hash, 'sale_invoice_id' => $current->id,
                'customer_id' => $plan['customer_id'], 'branch_id' => $current->branch_id, 'created_by' => $actor->id, 'approved_by' => $actor->id, 'status' => 'approved',
                'kind' => $data['kind'] ?? 'return', 'transaction_date' => $plan['date'], 'total_minor' => $plan['total'],
                'discount_recovered_minor' => $plan['discount_recovered'], 'discount_snapshot' => $plan['discount_snapshot'],
                'rounding_minor' => $plan['rounding']['amount'], 'rounding_snapshot' => $plan['rounding']['snapshot'],
                'cost_minor' => $plan['cost'], 'debt_reduction_minor' => $plan['debt'], 'refund_minor' => $plan['refund']['paid'],
                'credit_minor' => $plan['credit'], 'reason' => $data['reason']]);
            $positions = $this->stock->positions($current->branch_id, array_map(fn (array $row): int => $row['item']->product_variant_id, $plan['rows']), true);
            $this->stock->assertDate($current->branch_id, $positions->keys()->all(), $plan['date']);
            $lines = [];
            $dimensions = ['customer_id' => $return->customer_id, 'sale_invoice_id' => $current->id, 'sale_return_id' => $return->id];
            foreach ($plan['rows'] as $row) {
                $item = $row['item'];
                $attributes = $row;
                unset($attributes['item'], $attributes['base_minor']);
                $returnItem = $return->items()->create($attributes + ['sale_item_id' => $item->id]);
                $position = $positions->get($item->product_variant_id);
                if (! $position) {
                    $this->fail('سجل المخزون الأصلي مفقود. راجع بيانات الصنف قبل المرتجع.');
                }
                $bucket = match ($row['condition']) {
                    'resellable' => 'available', 'inspection', 'repair' => 'quarantine', 'damaged' => 'damaged'
                };
                $this->stock->move($position, $row['quantity'], $row['recoverable_minor'], $bucket, $returnItem, 'sale_return', $actor, $plan['date']);
                $item->increment('returned_quantity', $row['quantity']);
                $account = match ($row['condition']) {
                    'resellable' => 'inventory', 'inspection', 'repair' => 'quarantine', 'damaged' => 'damaged_inventory'
                };
                $lines[] = ['account' => $account, 'amount' => $row['recoverable_minor']] + $dimensions;
                if ($row['cost_minor'] > $row['recoverable_minor']) {
                    $lines[] = ['account' => 'inventory_loss', 'amount' => $row['cost_minor'] - $row['recoverable_minor']] + $dimensions;
                }
                app(ManageInventoryDamage::class)->registerReturn($returnItem, $actor, $row['damage_reason'] ?? $data['reason'], $row['condition_notes'] ?? null);
            }
            ManageFinancialAccountsAction::provision();
            $lines[] = ['account' => 'cogs', 'amount' => -$plan['cost']] + $dimensions;
            $lines[] = ['account' => 'sales_returns', 'amount' => $plan['total'] - $plan['discount_recovered']] + $dimensions;
            $lines[] = ['account' => 'receivables', 'amount' => -$plan['debt'] + $plan['discount_recovered'], 'customer_id' => $plan['customer_id'], 'sale_invoice_id' => $current->id];
            $lines[] = ['account' => 'customer_credit', 'amount' => -$plan['credit']] + $dimensions;
            if ($plan['rounding']['amount'] > 0) {
                $lines[] = ['account' => 'cash_rounding_expense', 'amount' => $plan['rounding']['amount']] + $dimensions;
            }
            if ($plan['rounding']['amount'] < 0) {
                $lines[] = ['account' => 'cash_rounding_income', 'amount' => $plan['rounding']['amount']] + $dimensions;
            }
            $this->journal->execute($return, 'return', $current->branch_id, $actor, $plan['date'], $lines, $return->number);
            $current->increment('returned_minor', $plan['total']);
            $current->increment('discount_recovered_minor', $plan['discount_recovered']);
            $current->increment('released_minor', $plan['credit']);
            if ($plan['refund']['paid'] > 0) {
                app(RecordCustomerReceiptAction::class)->post($return->customer_id, $current->branch_id, [], $plan['refund'], $actor, 'return', $return->id,
                    'refund', [['return' => $return, 'amount' => $plan['refund']['paid']]]);
            }
            OperationContext::audit($return, $actor, 'return.approved', $data['reason'], ['debt_reduction_minor' => $plan['debt'],
                'credit_created_minor' => $plan['credit'], 'discount_recovered_minor' => $plan['discount_recovered'],
                'discount_snapshot' => $plan['discount_snapshot'], 'rounding_minor' => $plan['rounding']['amount'],
                'rounding_snapshot' => $plan['rounding']['snapshot']]);

            return $return;
        });
    }

    /**
     * @param  array<int, SaleItem>  $items
     * @param  list<array<string, mixed>>  $rows
     * @return array{total: int, recovered: int, recalculated: bool, snapshot: array<string, int|bool>|null}
     */
    private function conditionalDiscount(SaleInvoice $invoice, array $items, array $rows, int $historicalTotal): array
    {
        $instructions = $invoice->discount_instructions['discount'] ?? [];
        $minimum = Money::minor($instructions['minimum_purchase'] ?? '0');
        if ($minimum === 0 || (int) $invoice->invoice_discount_minor === 0) {
            return ['total' => $historicalTotal, 'recovered' => 0, 'recalculated' => false, 'snapshot' => null];
        }

        $selected = collect($rows)->groupBy(fn (array $row): int => $row['item']->id)
            ->map(fn ($group): int => (int) $group->sum('quantity'));
        $basisAfter = 0;
        foreach ($items as $item) {
            $base = (int) $item->gross_minor - (int) $item->line_discount_minor;
            $returned = (int) $item->returned_quantity + (int) $selected->get($item->id, 0);
            $basisAfter += $base - Money::ratio($base, $returned, (int) $item->quantity);
        }
        $returnedBase = Money::sum(array_column($rows, 'base_minor'));
        $basisBefore = $basisAfter + $returnedBase;
        $eligibleAfter = $basisAfter >= $minimum;
        if ($eligibleAfter) {
            return ['total' => $historicalTotal, 'recovered' => 0, 'recalculated' => false,
                'snapshot' => ['minimum_purchase_minor' => $minimum, 'basis_before_minor' => $basisBefore,
                    'basis_after_minor' => $basisAfter, 'eligible_before' => true, 'eligible_after' => true,
                    'historical_return_minor' => $historicalTotal, 'financial_effect_minor' => $historicalTotal,
                    'discount_impact_minor' => 0]];
        }

        $previousEffect = (int) $invoice->returned_minor - (int) $invoice->discount_recovered_minor;
        $targetEffect = (int) $invoice->total_minor - $basisAfter;
        $effect = $targetEffect - $previousEffect;

        return ['total' => max(0, $effect), 'recovered' => max(0, -$effect), 'recalculated' => true,
            'snapshot' => ['minimum_purchase_minor' => $minimum, 'basis_before_minor' => $basisBefore,
                'basis_after_minor' => $basisAfter, 'eligible_before' => $basisBefore >= $minimum, 'eligible_after' => false,
                'historical_return_minor' => $historicalTotal, 'financial_effect_minor' => $effect,
                'discount_impact_minor' => $historicalTotal - $effect]];
    }

    /** @return array{amount:int,snapshot:array<string, int|string|bool>|null} */
    private function rounding(array $input, array $payments, int $credit, bool $exchange): array
    {
        $mode = $input['mode'] ?? 'none';
        if ($mode === 'none' || $credit === 0) {
            return ['amount' => 0, 'snapshot' => null];
        }
        if ($exchange || ! config('sales.cash_rounding_enabled')) {
            $this->fail('التقريب النقدي غير متاح لهذه التسوية.');
        }
        if (! ($input['confirmed'] ?? false) || ! ($input['customer_confirmed'] ?? false)) {
            $this->fail('أكّد اعتماد فرق التقريب وموافقة العميل قبل الاعتماد.');
        }
        if (count($payments) !== 1) {
            $this->fail('التقريب النقدي متاح لوسيلة نقدية واحدة فقط؛ لا يُطبّق على التحويلات أو المحافظ الإلكترونية.');
        }
        $accountId = (int) ($payments[0]['account_id'] ?? 0);
        $account = FinancialAccount::whereKey($accountId)->first();
        if (! $account || $account->type !== 'cash') {
            $this->fail('التقريب النقدي متاح للصندوق النقدي فقط، وليس للتحويل البنكي أو المحفظة الإلكترونية.');
        }
        $target = match ($mode) {
            'up' => (int) (ceil($credit / 100) * 100),
            'down' => (int) (floor($credit / 100) * 100),
            default => $this->fail('اختر طريقة تقريب نقدي صالحة.'),
        };
        $amount = $target - $credit;
        if ($amount === 0) {
            return ['amount' => 0, 'snapshot' => null];
        }
        if (abs($amount) > (int) config('sales.cash_rounding_limit_minor', 100)) {
            $this->fail('فرق التقريب يتجاوز الحد المسموح به للعملية.');
        }

        return ['amount' => $amount, 'snapshot' => ['mode' => $mode, 'entitlement_minor' => $credit,
            'cash_refund_minor' => $target, 'customer_confirmed' => true, 'account_id' => $account->id]];
    }

    private function fail(string $message): never
    {
        throw ValidationException::withMessages(['rows' => $message]);
    }
}
