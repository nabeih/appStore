<?php

namespace App\Actions\Inventory;

use App\Actions\Finance\ManageFinancialAccountsAction;
use App\Actions\Finance\PostJournalAction;
use App\Models\InventoryDamageCase;
use App\Models\InventoryDamageEvent;
use App\Models\JournalEntry;
use App\Models\ProductVariant;
use App\Models\SaleReturnItem;
use App\Models\Supplier;
use App\Models\User;
use App\Support\Sales\Money;
use App\Support\Sales\OperationContext;
use Illuminate\Validation\ValidationException;

class ManageInventoryDamage
{
    public function __construct(private StockLedger $stock, private PostJournalAction $journal) {}

    public function registerReturn(SaleReturnItem $item, User $actor, string $reason, ?string $notes = null): ?InventoryDamageCase
    {
        if ($item->condition === 'resellable') {
            return null;
        }
        $bucket = $item->condition === 'damaged' ? 'damaged' : 'quarantine';

        return InventoryDamageCase::firstOrCreate(['sale_return_item_id' => $item->id], [
            'client_uuid' => (string) str()->uuid(),
            'request_hash' => OperationContext::hash([$item->id, $item->condition, $item->quantity, $item->cost_minor, $item->recoverable_minor]),
            'branch_id' => $item->saleReturn->branch_id, 'product_variant_id' => $item->saleItem->product_variant_id,
            'origin' => 'sale_return', 'status' => $item->condition === 'repair' ? 'repairing' : 'pending', 'stock_bucket' => $bucket,
            'initial_quantity' => $item->quantity, 'remaining_quantity' => $item->quantity, 'initial_cost_minor' => $item->cost_minor,
            'carrying_value_minor' => $item->recoverable_minor, 'recoverable_value_minor' => $item->recoverable_minor,
            'reason' => $reason, 'notes' => $notes, 'created_by' => $actor->id,
        ]);
    }

    public function store(array $data, User $actor): InventoryDamageCase
    {
        return OperationContext::run(function () use ($data, $actor): InventoryDamageCase {
            $branch = OperationContext::branch($actor, (int) $data['branch_id'], 'inventory.correct_setup');
            $date = OperationContext::date($branch, $data['transaction_date'] ?? null);
            $hash = OperationContext::hash($data);
            if ($existing = InventoryDamageCase::where('client_uuid', $data['client_uuid'])->first()) {
                return OperationContext::replay($existing, $hash);
            }
            $variant = ProductVariant::findOrFail($data['product_variant_id']);
            $position = $this->stock->positions($branch->id, [$variant->id], true)->get($variant->id);
            if (! $position) {
                $this->fail('لا يوجد رصيد لهذا اللون والمقاس في الفرع.');
            }
            $quantity = (int) $data['quantity'];
            $cost = $this->stock->cost($position, $quantity);
            $condition = $data['condition'];
            $recoverable = $condition === 'damaged' ? Money::minor($data['recoverable_value'] ?? '0') : $cost;
            if ($recoverable > $cost) {
                $this->fail('القيمة القابلة للاسترداد لا يمكن أن تتجاوز تكلفة البضاعة.');
            }
            $bucket = $condition === 'damaged' ? 'damaged' : 'quarantine';
            $case = InventoryDamageCase::create([
                'client_uuid' => $data['client_uuid'], 'request_hash' => $hash, 'branch_id' => $branch->id,
                'product_variant_id' => $variant->id, 'origin' => 'storage', 'status' => $condition === 'repair' ? 'repairing' : 'pending',
                'stock_bucket' => $bucket, 'initial_quantity' => $quantity, 'remaining_quantity' => $quantity,
                'initial_cost_minor' => $cost, 'carrying_value_minor' => $recoverable, 'recoverable_value_minor' => $recoverable,
                'reason' => trim($data['reason']), 'notes' => $data['notes'] ?? null, 'created_by' => $actor->id,
            ]);
            $this->stock->assertDate($branch->id, [$variant->id], $date);
            $this->stock->move($position, -$quantity, -$cost, 'available', $case, 'damage_isolation_out', $actor, $date);
            $this->stock->move($position, $quantity, $recoverable, $bucket, $case, 'damage_isolation_in', $actor, $date);
            $target = $bucket === 'damaged' ? 'damaged_inventory' : 'quarantine';
            $lines = [['account' => 'inventory', 'amount' => -$cost], ['account' => $target, 'amount' => $recoverable]];
            if ($cost > $recoverable) {
                $lines[] = ['account' => 'inventory_loss', 'amount' => $cost - $recoverable];
            }
            $this->provision();
            $this->journal->execute($case, 'isolated', $branch->id, $actor, $date, $lines, 'عزل بضاعة غير قابلة للبيع');
            OperationContext::audit($case, $actor, 'inventory.damage_isolated', $data['reason'], ['quantity' => $quantity, 'cost_minor' => $cost, 'recoverable_minor' => $recoverable]);

            return $case;
        });
    }

    public function process(InventoryDamageCase $case, array $data, User $actor): InventoryDamageEvent
    {
        return OperationContext::run(function () use ($case, $data, $actor): InventoryDamageEvent {
            $current = InventoryDamageCase::whereKey($case->id)->lockForUpdate()->firstOrFail();
            $branch = OperationContext::branch($actor, $current->branch_id, 'inventory.correct_setup');
            $date = OperationContext::date($branch, $data['transaction_date'] ?? null);
            $hash = OperationContext::hash([$current->id, $data]);
            if ($existing = InventoryDamageEvent::where('client_uuid', $data['client_uuid'])->first()) {
                return OperationContext::replay($existing, $hash);
            }
            $quantity = (int) $data['quantity'];
            if ($current->status === 'closed' || $quantity <= 0 || $quantity > $current->remaining_quantity) {
                $this->fail('الكمية المطلوب معالجتها تتجاوز الكمية المتبقية في سجل التالف.');
            }
            $action = $data['action'];
            if ($action === 'mark_damaged' && $current->stock_bucket !== 'quarantine') {
                $this->fail('تأكيد التلف متاح للبضاعة قيد الفحص فقط؛ التالف مثبت بالفعل.');
            }
            if (in_array($action, ['inspect', 'repair', 'mark_damaged'], true) && $quantity !== $current->remaining_quantity) {
                $this->fail('تغيير حالة الفحص أو الإصلاح يطبق على الكمية المتبقية كاملة؛ افصل الكمية في سجل مستقل عند الحاجة.');
            }
            $position = $this->stock->positions($current->branch_id, [$current->product_variant_id], true)->get($current->product_variant_id);
            $this->stock->assertDate($current->branch_id, [$current->product_variant_id], $date);
            $cost = Money::ratio($current->carrying_value_minor, $quantity, $current->remaining_quantity);
            $recoverable = $action === 'mark_damaged' ? Money::minor($data['recoverable_value'] ?? '0') : $cost;
            if ($recoverable > $cost) {
                $this->fail('القيمة القابلة للاسترداد لا يمكن أن تتجاوز القيمة الدفترية للقطع.');
            }
            $toBucket = match ($action) {
                'mark_damaged' => 'damaged', 'restore' => 'available', default => null,
            };
            $event = InventoryDamageEvent::create([
                'client_uuid' => $data['client_uuid'], 'request_hash' => $hash, 'inventory_damage_case_id' => $current->id,
                'action' => $action, 'supplier_id' => $action === 'supplier_return' ? (int) $data['supplier_id'] : null,
                'quantity' => $quantity, 'cost_minor' => $cost, 'recoverable_minor' => $recoverable,
                'from_bucket' => in_array($action, ['inspect', 'repair'], true) ? null : $current->stock_bucket, 'to_bucket' => $toBucket,
                'transaction_date' => $date, 'reason' => trim($data['reason']), 'notes' => $data['notes'] ?? null, 'created_by' => $actor->id,
            ]);
            if (in_array($action, ['inspect', 'repair'], true)) {
                $current->update(['status' => $action === 'repair' ? 'repairing' : 'inspected', 'version' => $current->version + 1]);
                OperationContext::audit($event, $actor, 'inventory.damage_'.$action, $data['reason']);

                return $event;
            }
            $this->stock->move($position, -$quantity, -$cost, $current->stock_bucket, $event, 'damage_'.$action.'_out', $actor, $date);
            $fromAccount = $current->stock_bucket === 'damaged' ? 'damaged_inventory' : 'quarantine';
            $lines = [['account' => $fromAccount, 'amount' => -$cost]];
            if ($action === 'mark_damaged') {
                $this->stock->move($position, $quantity, $recoverable, 'damaged', $event, 'damage_'.$action.'_in', $actor, $date);
                $lines[] = ['account' => 'damaged_inventory', 'amount' => $recoverable];
                if ($cost > $recoverable) {
                    $lines[] = ['account' => 'inventory_loss', 'amount' => $cost - $recoverable];
                }
                $current->update(['stock_bucket' => 'damaged', 'carrying_value_minor' => $recoverable,
                    'recoverable_value_minor' => $recoverable, 'status' => 'damaged', 'version' => $current->version + 1]);
            } else {
                if ($action === 'restore') {
                    $this->stock->move($position, $quantity, $cost, 'available', $event, 'damage_'.$action.'_in', $actor, $date);
                    $lines[] = ['account' => 'inventory', 'amount' => $cost];
                } elseif ($action === 'dispose') {
                    $lines[] = ['account' => 'inventory_loss', 'amount' => $cost];
                } elseif ($action === 'supplier_return') {
                    $supplier = Supplier::findOrFail($data['supplier_id'] ?? 0);
                    $lines[] = ['account' => 'supplier_receivables', 'amount' => $cost, 'supplier_id' => $supplier->id];
                }
                $remaining = $current->remaining_quantity - $quantity;
                $current->update(['remaining_quantity' => $remaining, 'carrying_value_minor' => $current->carrying_value_minor - $cost,
                    'recoverable_value_minor' => min($current->recoverable_value_minor, $current->carrying_value_minor - $cost),
                    'status' => $remaining === 0 ? 'closed' : $current->status, 'version' => $current->version + 1]);
            }
            $this->provision();
            $this->journal->execute($event, $action, $current->branch_id, $actor, $date, $lines, 'معالجة بضاعة تالفة: '.$action);
            OperationContext::audit($event, $actor, 'inventory.damage_'.$action, $data['reason'], ['quantity' => $quantity, 'cost_minor' => $cost]);

            return $event;
        });
    }

    public function reverse(InventoryDamageEvent $event, array $data, User $actor): InventoryDamageEvent
    {
        return OperationContext::run(function () use ($event, $data, $actor): InventoryDamageEvent {
            $current = InventoryDamageEvent::whereKey($event->id)->lockForUpdate()->firstOrFail();
            $case = InventoryDamageCase::whereKey($current->inventory_damage_case_id)->lockForUpdate()->firstOrFail();
            $branch = OperationContext::branch($actor, $case->branch_id, 'inventory.correct_setup');
            $date = OperationContext::date($branch, $data['transaction_date'] ?? null);
            if ($existing = InventoryDamageEvent::where('reversal_of_id', $current->id)->first()) {
                return $existing;
            }
            if ($case->events()->where('id', '>', $current->id)->exists() || in_array($current->action, ['inspect', 'repair', 'reverse'], true)) {
                $this->fail('يمكن عكس آخر معالجة مخزنية أو مالية فقط؛ الفحص والإصلاح يوثقان الحالة دون حركة قابلة للعكس.');
            }
            $position = $this->stock->positions($case->branch_id, [$case->product_variant_id], true)->get($case->product_variant_id);
            $this->stock->assertDate($case->branch_id, [$case->product_variant_id], $date);
            if ($current->to_bucket) {
                $this->stock->move($position, -$current->quantity, -$current->recoverable_minor, $current->to_bucket, $current, 'damage_reversal_out', $actor, $date);
            }
            if ($current->from_bucket) {
                $this->stock->move($position, $current->quantity, $current->cost_minor, $current->from_bucket, $current, 'damage_reversal_in', $actor, $date);
            }
            $entry = JournalEntry::where('source_type', $current->getMorphClass())->where('source_id', $current->id)->where('event', $current->action)->first();
            if ($entry) {
                $this->journal->reverse($entry, $actor, $data['reason'], $date);
            }
            $reversal = InventoryDamageEvent::create([
                'client_uuid' => $data['client_uuid'], 'request_hash' => OperationContext::hash([$current->id, $data]),
                'inventory_damage_case_id' => $case->id, 'action' => 'reverse', 'quantity' => $current->quantity,
                'cost_minor' => $current->cost_minor, 'recoverable_minor' => $current->recoverable_minor,
                'from_bucket' => $current->to_bucket, 'to_bucket' => $current->from_bucket, 'transaction_date' => $date,
                'reason' => $data['reason'], 'notes' => $data['notes'] ?? null, 'created_by' => $actor->id, 'reversal_of_id' => $current->id,
            ]);
            $isTerminal = in_array($current->action, ['restore', 'dispose', 'supplier_return'], true);
            $isImpairment = $current->action === 'mark_damaged';
            $case->update([
                'remaining_quantity' => $case->remaining_quantity + ($isTerminal ? $current->quantity : 0),
                'carrying_value_minor' => $isImpairment ? $current->cost_minor : $case->carrying_value_minor + ($isTerminal ? $current->cost_minor : 0),
                'recoverable_value_minor' => $isImpairment ? $current->cost_minor : $case->recoverable_value_minor + ($isTerminal ? $current->cost_minor : 0),
                'stock_bucket' => $current->from_bucket ?? $case->stock_bucket,
                'status' => ($current->from_bucket ?? $case->stock_bucket) === 'damaged' ? 'damaged' : 'pending',
                'version' => $case->version + 1,
            ]);
            OperationContext::audit($reversal, $actor, 'inventory.damage_reversed', $data['reason'], ['event_id' => $current->id]);

            return $reversal;
        });
    }

    private function provision(): void
    {
        ManageFinancialAccountsAction::provision();
    }

    private function fail(string $message): never
    {
        throw ValidationException::withMessages(['damage' => $message]);
    }
}
