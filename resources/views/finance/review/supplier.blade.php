@extends('layouts.app')
@section('title', 'مطابقة المورد '.$supplier->name)
@include('sales.partials.assets')
@section('content')
<div class="sale-page">
    <h1>مطابقة المورد: {{ $supplier->name }}</h1>
    <form class="sale-panel sale-filters" method="get">
        <label>الفرع<select name="branch_id">@foreach($branches as $branch)<option value="{{ $branch->id }}" @selected($branchId === $branch->id)>{{ $branch->name }}</option>@endforeach</select></label>
        <button class="btn btn-outline">عرض</button>
    </form>
    <p class="sale-notice">تُعرض ذمة المورد الدائنة والمبالغ المستحقة للمحل بصورة منفصلة، دون مقاصة أو ترحيل تلقائي.</p>
    <section class="sale-panel">
        <h2>مبالغ علينا للمورد</h2>
        <p><x-money-flow :amount="$reconciliation['operational_minor']" direction="out" label="المستحق التشغيلي للمورد" /></p>
        <p><x-money-flow :amount="$reconciliation['ledger_minor']" direction="out" label="رصيد دفتر ذمم الموردين" /></p>
        <p>فرق المطابقة: {{ \App\Support\Sales\Money::format($reconciliation['difference_minor']) }} ₪</p>
        <p>فواتير تختلف دفعاتها عن السندات: {{ implode(', ', $reconciliation['payment_cache_drift']) ?: 'لا يوجد' }}</p>
        <p>تسويات تختلف دفعاتها عن السندات: {{ implode(', ', $reconciliation['settlement_payment_cache_drift'] ?? []) ?: 'لا يوجد' }}</p>
    </section>
    <section class="sale-panel">
        <h2>مبالغ لنا على المورد</h2>
        <p><x-money-flow :amount="$reconciliation['receivable_operational_minor']" direction="in" label="المتبقي التشغيلي لنا" /></p>
        <p><x-money-flow :amount="$reconciliation['receivable_ledger_minor']" direction="in" label="رصيد دفتر ذمم الموردين المدينة" /></p>
        <p>فرق المطابقة: {{ \App\Support\Sales\Money::format($reconciliation['receivable_difference_minor']) }} ₪</p>
    </section>
    <section class="sale-panel">
        <h2>حركات الذمة الدائنة — علينا</h2>
        <table class="sale-table sale-mobile-table"><thead><tr><th>القيد / التاريخ</th><th>الوصف</th><th>مدين</th><th>دائن</th></tr></thead><tbody>
        @forelse($entries as $line)<tr><td>{{ $line->entry->number }}<small>{{ $line->entry->transaction_date->format('Y-m-d') }}</small></td><td data-label="الوصف">{{ $line->entry->description }}</td><td data-label="مدين"><x-money-flow :amount="$line->debit_minor" direction="neutral" label="مدين" /></td><td data-label="دائن"><x-money-flow :amount="$line->credit_minor" direction="neutral" label="دائن" /></td></tr>
        @empty<tr><td colspan="4">لا توجد حركات.</td></tr>@endforelse
        </tbody></table><x-pagination :paginator="$entries" />
    </section>
    <section class="sale-panel">
        <h2>حركات الذمة المدينة — لنا</h2>
        <table class="sale-table sale-mobile-table"><thead><tr><th>القيد / التاريخ</th><th>الوصف</th><th>مدين</th><th>دائن</th></tr></thead><tbody>
        @forelse($receivableEntries as $line)<tr><td>{{ $line->entry->number }}<small>{{ $line->entry->transaction_date->format('Y-m-d') }}</small></td><td data-label="الوصف">{{ $line->entry->description }}</td><td data-label="مدين"><x-money-flow :amount="$line->debit_minor" direction="neutral" label="مدين" /></td><td data-label="دائن"><x-money-flow :amount="$line->credit_minor" direction="neutral" label="دائن" /></td></tr>
        @empty<tr><td colspan="4">لا توجد مديونيات مستقلة على المورد.</td></tr>@endforelse
        </tbody></table><x-pagination :paginator="$receivableEntries" />
    </section>
</div>
@endsection
