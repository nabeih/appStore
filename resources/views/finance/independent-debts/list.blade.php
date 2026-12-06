@if($independentDebtsAvailable)
<section class="sale-panel">
    <div class="sale-header"><div><h2>مديونيات مستقلة مستحقة للمحل</h2><p class="sale-muted">تعرض مبالغ لنا منفصلة عن المشتريات والدفعات المقدمة والفواتير.</p></div>
    @can('finance.transition_review')
        @unless($party->trashed())<a class="btn btn-outline" href="{{ $createDebtUrl }}">تسجيل دين على {{ $partyType === 'supplier' ? 'المورد' : 'العميل' }}</a>@endunless
    @endcan
    </div>
    <p><x-money-flow :amount="$independentBalance" direction="in" label="المتبقي لنا" /></p>
    <table class="sale-table sale-mobile-table"><thead><tr><th>المستند</th><th>النوع والتاريخ</th><th>المبلغ</th><th>المقبوض</th><th>المتبقي لنا</th><th>الحالة</th></tr></thead><tbody>
    @forelse($independentDebts as $item)
        @php($itemCollected = (int) ($item->collected_minor ?? 0))
        <tr><td><a href="{{ route('finance.independent-debts.show', $item) }}">{{ $item->number }}</a><small>{{ $item->reference }}</small></td><td data-label="النوع والتاريخ">{{ $item->kind === 'opening' ? 'رصيد سابق' : 'تعويض مستقل' }}<small>{{ $item->posting_date->format('Y-m-d') }}</small></td><td data-label="المبلغ">{{ \App\Support\Sales\Money::format($item->amount_minor) }} ₪</td><td data-label="المقبوض">{{ \App\Support\Sales\Money::format($itemCollected) }} ₪</td><td data-label="المتبقي لنا"><x-money-flow :amount="$item->status === 'approved' ? max(0, $item->amount_minor - $itemCollected) : 0" direction="in" label="لنا" /></td><td data-label="الحالة">{{ ['draft' => 'مسودة', 'reviewed' => 'تمت معاينتها', 'approved' => 'معتمدة', 'reversed' => 'معكوسة'][$item->status] }}</td></tr>
    @empty<tr><td colspan="6">لا توجد مديونيات مستقلة مسجلة لهذه الجهة.</td></tr>@endforelse
    </tbody></table>
    <x-pagination :paginator="$independentDebts" />
</section>
@endif
