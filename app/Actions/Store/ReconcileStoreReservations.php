<?php

namespace App\Actions\Store;

use App\Models\JournalEntry;
use App\Models\SaleInvoice;
use App\Models\SaleItem;
use App\Models\StoreOrder;
use App\Models\User;
use App\Support\Sales\OperationContext;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class ReconcileStoreReservations
{
    /** @return Collection<int, array{order: StoreOrder, state: string, reason: string}> */
    public function issues(User $actor, ?int $branchId = null): Collection
    {
        return app(StoreContext::class)->orders($actor)
            ->when($branchId !== null, fn ($query) => $query->where('branch_id', $branchId))
            ->where(fn ($query) => $query->whereIn('status', ['new', 'cancelled', 'delivered'])
                ->orWhere(fn ($returned) => $returned->where('status', 'refused')->whereNotNull('returned_at')))
            ->whereHas('reservations', fn ($query) => $query->whereNull('released_at'))
            ->with(['reservations' => fn ($query) => $query->whereNull('released_at'), 'items', 'invoice'])
            ->orderBy('id')->limit(100)->get()
            ->map(function (StoreOrder $order): array {
                [$state, $reason] = $this->classify($order);

                return compact('order', 'state', 'reason');
            })->filter(fn (array $row): bool => $row['state'] !== 'active')->values();
    }

    public function release(StoreOrder $order, User $actor, string $reason): int
    {
        return OperationContext::run(function () use ($order, $actor, $reason): int {
            OperationContext::branch($actor, $order->branch_id, 'store.orders.manage');
            $current = app(StoreContext::class)->orders($actor)->whereKey($order->id)->lockForUpdate()->firstOrFail();
            $current->load(['reservations' => fn ($query) => $query->whereNull('released_at')->lockForUpdate(), 'items', 'invoice']);
            abort_unless($current->reservations->isNotEmpty(), 409, 'لم يعد لهذا الطلب حجز مفتوح؛ حدّث تقرير المراجعة.');
            [$state, $explanation] = $this->classify($current);
            abort_unless($state === 'releasable', 409, $explanation);
            $count = $current->reservations->count();
            $current->reservations()->whereNull('released_at')->update(['released_at' => now(), 'state' => 'corrected']);
            OperationContext::audit($current, $actor, 'store_order.reservations_reconciled', $reason,
                ['reservation_ids' => $current->reservations->pluck('id')->all(), 'evidence' => $explanation]);

            return $count;
        });
    }

    /** @return array{string, string} */
    private function classify(StoreOrder $order): array
    {
        foreach ($order->reservations as $reservation) {
            $item = $order->items->firstWhere('product_variant_id', $reservation->product_variant_id);
            if (! $item || (int) $reservation->branch_id !== (int) $order->branch_id
                || (int) $reservation->quantity !== (int) $item->quantity) {
                return ['review', 'الحجز لا يطابق فرع الطلب أو صنفه وكميته؛ يلزم فحص يدوي.'];
            }
        }
        if (in_array($order->status, ['confirmed', 'dispatched', 'return_pending'], true)
            || ($order->status === 'refused' && $order->returned_at === null)) {
            return ['active', 'الطلب أو البضاعة العائدة ما زالا قيد المتابعة؛ يُحفظ الحجز.'];
        }
        if ($order->status === 'delivered') {
            $invoice = $order->invoice;
            if (! $invoice || $invoice->status !== 'approved' || (int) $invoice->branch_id !== (int) $order->branch_id
                || (string) $invoice->client_uuid !== (string) $order->sale_uuid
                || ! JournalEntry::where('source_type', SaleInvoice::class)->where('source_id', $invoice->id)->where('event', 'sale')->exists()) {
                return ['review', 'الطلب مسلّم لكن فاتورة البيع المعتمدة غير متطابقة؛ يلزم فحص يدوي.'];
            }
            foreach ($order->reservations as $reservation) {
                $saleItem = SaleItem::where('sale_invoice_id', $invoice->id)
                    ->where('product_variant_id', $reservation->product_variant_id)->first();
                if (! $saleItem) {
                    return ['review', 'بند الفاتورة المقابل للحجز مفقود؛ يلزم فحص يدوي.'];
                }
                $movements = DB::table('stock_movements')->where('source_type', SaleItem::class)
                    ->where('source_id', $saleItem->id)->where('branch_id', $reservation->branch_id)
                    ->where('product_variant_id', $reservation->product_variant_id)->where('movement_type', 'sale')
                    ->where('stock_bucket', 'available')->get(['quantity_change', 'value_change_minor']);
                if ((int) $saleItem->quantity !== (int) $reservation->quantity || $movements->count() !== 1
                    || (int) $movements->first()->quantity_change !== -(int) $reservation->quantity
                    || (int) $movements->first()->value_change_minor !== -(int) $saleItem->cost_minor) {
                    return ['review', 'كمية الحجز لا تطابق بند الفاتورة وحركة الصرف؛ يلزم فحص يدوي.'];
                }
            }

            return ['releasable', 'فاتورة البيع وحركات الصرف معتمدتان؛ بقي الحجز مفتوحًا فقط.'];
        }
        if (in_array($order->status, ['cancelled', 'refused'], true)
            && ($order->status !== 'refused' || $order->returned_at !== null)
            && $order->sale_invoice_id === null && ! SaleInvoice::where('client_uuid', $order->sale_uuid)->exists()) {
            return ['releasable', 'الطلب منتهٍ والبضاعة عادت إن كانت خرجت، ولا توجد فاتورة بيع له.'];
        }

        return ['review', 'حالة الطلب أو دليل البيع لا يكفيان لتحرير الحجز تلقائيًا.'];
    }
}
