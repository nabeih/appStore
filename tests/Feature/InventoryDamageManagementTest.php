<?php

namespace Tests\Feature;

use App\Actions\Finance\PostJournalAction;
use App\Actions\Inventory\ManageInventoryDamage;
use App\Actions\Sales\ReturnSaleAction;
use App\Models\Inventory;
use App\Models\JournalLine;
use App\Models\Supplier;
use App\Models\User;
use App\Support\Sales\OperationContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\Feature\Sales\SalesTestCase;

class InventoryDamageManagementTest extends SalesTestCase
{
    public function test_return_line_can_be_split_and_only_sound_goods_become_sellable(): void
    {
        $variant = $this->stock('35', '20', 10, 'RETURN-SPLIT');
        $invoice = $this->sale($variant, ['rows' => [['product_variant_id' => $variant->id, 'quantity' => 4]]]);
        $item = $invoice->items()->firstOrFail();

        $return = app(ReturnSaleAction::class)->execute($invoice, [
            'client_uuid' => (string) Str::uuid(), 'reason' => 'مرتجع بحالات مختلفة',
            'rows' => [
                ['sale_item_id' => $item->id, 'quantity' => 1, 'condition' => 'resellable'],
                ['sale_item_id' => $item->id, 'quantity' => 1, 'condition' => 'inspection', 'damage_reason' => 'تحتاج فحص الخياطة'],
                ['sale_item_id' => $item->id, 'quantity' => 1, 'condition' => 'damaged', 'damage_reason' => 'تمزق ظاهر', 'recoverable_value' => '5.00'],
            ],
        ], $this->owner);

        $stock = Inventory::where('branch_id', $this->branchId)->where('product_variant_id', $variant->id)->firstOrFail();
        $this->assertSame(7, (int) $stock->quantity);
        $this->assertSame(1, (int) $stock->quarantined_quantity);
        $this->assertSame(1, (int) $stock->damaged_quantity);
        $this->assertSame(500, (int) $stock->damaged_value_minor);
        $this->assertCount(3, $return->items);
        $this->assertDatabaseCount('inventory_damage_cases', 2);
        $this->assertSame(1500, $this->balance('inventory_loss'));
        $this->assertSame(0, (int) JournalLine::sum('debit_minor') - (int) JournalLine::sum('credit_minor'));
    }

    public function test_same_return_condition_cannot_be_submitted_twice_for_one_sale_line(): void
    {
        $variant = $this->stock('35', '20', 10, 'RETURN-DUPLICATE-CONDITION');
        $invoice = $this->sale($variant, ['rows' => [['product_variant_id' => $variant->id, 'quantity' => 4]]]);
        $item = $invoice->items()->firstOrFail();

        $this->expectException(ValidationException::class);
        app(ReturnSaleAction::class)->execute($invoice, [
            'client_uuid' => (string) Str::uuid(), 'reason' => 'اختبار منع الحالة المكررة',
            'rows' => [
                ['sale_item_id' => $item->id, 'quantity' => 1, 'condition' => 'resellable'],
                ['sale_item_id' => $item->id, 'quantity' => 1, 'condition' => 'resellable'],
            ],
        ], $this->owner);
    }

    public function test_storage_damage_then_disposal_records_total_cost_once_without_cash(): void
    {
        $variant = $this->stock('35', '20', 10, 'STORAGE-DAMAGE');
        $cashBefore = app(PostJournalAction::class)->balance($this->cash->id);
        $action = app(ManageInventoryDamage::class);
        $case = $action->store($this->storeData($variant->id, ['quantity' => 2, 'condition' => 'damaged', 'recoverable_value' => '10.00']), $this->owner);
        $eventData = $this->eventData(['action' => 'dispose', 'quantity' => 2]);
        $first = $action->process($case, $eventData, $this->owner);
        $replay = $action->process($case, $eventData, $this->owner);

        $this->assertTrue($first->is($replay));
        $this->assertSame(4000, $this->balance('inventory_loss'));
        $this->assertSame($cashBefore, app(PostJournalAction::class)->balance($this->cash->id));
        $this->assertDatabaseHas('inventories', ['product_variant_id' => $variant->id, 'quantity' => 8, 'damaged_quantity' => 0, 'damaged_value_minor' => 0]);
        $this->assertDatabaseCount('inventory_damage_events', 1);
        $this->assertSame(0, (int) JournalLine::sum('debit_minor') - (int) JournalLine::sum('credit_minor'));
    }

    public function test_inspection_can_be_impaired_and_restored_at_recoverable_value(): void
    {
        $variant = $this->stock('35', '20', 10, 'INSPECT-RESTORE');
        $action = app(ManageInventoryDamage::class);
        $case = $action->store($this->storeData($variant->id, ['quantity' => 2, 'condition' => 'inspection']), $this->owner);
        $action->process($case, $this->eventData(['action' => 'mark_damaged', 'quantity' => 2, 'recoverable_value' => '10.00']), $this->owner);
        $action->process($case->refresh(), $this->eventData(['action' => 'restore', 'quantity' => 2]), $this->owner);

        $stock = Inventory::where('product_variant_id', $variant->id)->firstOrFail();
        $this->assertSame(10, (int) $stock->quantity);
        $this->assertSame(17000, (int) $stock->value_minor);
        $this->assertSame(0, (int) $stock->quarantined_quantity);
        $this->assertSame(0, (int) $stock->damaged_quantity);
        $this->assertSame(3000, $this->balance('inventory_loss'));
        $this->assertSame(0, $this->balance('quarantine'));
        $this->assertSame(0, $this->balance('damaged_inventory'));
    }

    public function test_disposal_reversal_restores_isolated_stock_and_reverses_only_final_loss(): void
    {
        $variant = $this->stock('35', '20', 10, 'DISPOSE-REVERSE');
        $action = app(ManageInventoryDamage::class);
        $case = $action->store($this->storeData($variant->id, ['condition' => 'damaged', 'recoverable_value' => '5.00']), $this->owner);
        $event = $action->process($case, $this->eventData(['action' => 'dispose']), $this->owner);
        $action->reverse($event, ['client_uuid' => (string) Str::uuid(), 'transaction_date' => OperationContext::today(), 'reason' => 'إلغاء الإتلاف قبل خروج القطعة'], $this->owner);

        $this->assertDatabaseHas('inventories', ['product_variant_id' => $variant->id, 'damaged_quantity' => 1, 'damaged_value_minor' => 500]);
        $this->assertSame(1500, $this->balance('inventory_loss'));
        $this->assertSame(500, $this->balance('damaged_inventory'));
        $this->assertDatabaseHas('inventory_damage_events', ['reversal_of_id' => $event->id, 'action' => 'reverse']);
    }

    public function test_damage_routes_are_branch_scoped_and_require_permissions(): void
    {
        $variant = $this->stock('35', '20', 10, 'DAMAGE-PERMISSION');
        $case = app(ManageInventoryDamage::class)->store($this->storeData($variant->id), $this->owner);
        $other = User::factory()->create();

        $this->actingAs($other)->get(route('inventory.damage.index'))->assertForbidden();
        $this->actingAs($this->owner)->get(route('inventory.damage.index'))->assertOk()->assertSee('إدارة التالف')->assertSee((string) $case->id);
    }

    public function test_supplier_return_creates_receivable_without_cash_or_sellable_stock(): void
    {
        $variant = $this->stock('35', '20', 10, 'SUPPLIER-DAMAGE-RETURN');
        $supplier = Supplier::factory()->create();
        $cashBefore = app(PostJournalAction::class)->balance($this->cash->id);
        $action = app(ManageInventoryDamage::class);
        $case = $action->store($this->storeData($variant->id, ['condition' => 'inspection']), $this->owner);

        $action->process($case, $this->eventData(['action' => 'supplier_return', 'supplier_id' => $supplier->id]), $this->owner);

        $this->assertSame(2000, $this->balance('supplier_receivables'));
        $this->assertSame($cashBefore, app(PostJournalAction::class)->balance($this->cash->id));
        $this->assertDatabaseHas('inventories', ['product_variant_id' => $variant->id, 'quantity' => 9, 'quarantined_quantity' => 0]);
        $this->assertDatabaseHas('inventory_damage_events', ['action' => 'supplier_return', 'supplier_id' => $supplier->id]);
    }

    public function test_damage_processing_respects_closed_financial_period(): void
    {
        $variant = $this->stock('35', '20', 10, 'DAMAGE-CLOSED-PERIOD');
        DB::table('branches')->where('id', $this->branchId)->update(['financial_closed_through' => OperationContext::today()]);

        $this->expectException(ValidationException::class);
        app(ManageInventoryDamage::class)->store($this->storeData($variant->id), $this->owner);
    }

    private function storeData(int $variantId, array $changes = []): array
    {
        return array_replace(['client_uuid' => (string) Str::uuid(), 'branch_id' => $this->branchId, 'product_variant_id' => $variantId,
            'quantity' => 1, 'condition' => 'damaged', 'recoverable_value' => '5.00', 'transaction_date' => OperationContext::today(),
            'reason' => 'تلف أثناء العرض', 'notes' => 'توثيق اختبار معزول'], $changes);
    }

    private function eventData(array $changes = []): array
    {
        return array_replace(['client_uuid' => (string) Str::uuid(), 'action' => 'inspect', 'quantity' => 1,
            'transaction_date' => OperationContext::today(), 'reason' => 'قرار موثق بعد الفحص'], $changes);
    }
}
