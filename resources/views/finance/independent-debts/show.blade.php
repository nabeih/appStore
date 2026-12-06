@extends('layouts.app')
@section('title', 'مديونية مستقلة '.$debt->number)
@include('sales.partials.assets')
@section('content')
@php
    $party = $debt->supplier ?? $debt->customer;
    $partyUrl = $debt->supplier_id ? route('suppliers.show', $party) : route('customers.show', $party);
    $statuses = ['draft' => 'مسودة', 'reviewed' => 'تمت معاينتها', 'approved' => 'معتمدة', 'reversed' => 'معكوسة'];
    $kinds = ['opening' => 'رصيد سابق غير مسجل', 'compensation' => 'تعويض مستقل مستحق'];
@endphp
<div class="sale-page" dir="rtl">
    <header class="sale-header"><div><a href="{{ $partyUrl }}">كشف {{ $debt->supplier_id ? 'المورد' : 'العميل' }}</a><h1>{{ $debt->number }} — {{ $party->name }}</h1><p>{{ $statuses[$debt->status] }} · {{ $debt->branch->name }}</p></div><button type="button" class="btn btn-outline" data-print-document>طباعة</button></header>
    @if(session('success'))<p class="sale-notice" role="status">{{ session('success') }}</p>@endif
    @if($errors->any())<div class="sale-errors" role="alert">@foreach($errors->all() as $message)<p>{{ $message }}</p>@endforeach</div>@endif
    <div class="sale-summary-grid">
        <div class="sale-panel"><small>المبلغ المستحق لنا</small><strong><x-money-flow :amount="$debt->amount_minor" direction="in" label="لنا" /></strong></div>
        <div class="sale-panel"><small>المقبوض فعليًا</small><strong><x-money-flow :amount="$collected" direction="in" label="وارد" /></strong></div>
        <div class="sale-panel"><small>المتبقي لنا</small><strong><x-money-flow :amount="$debt->status === 'approved' ? $remaining : 0" direction="in" label="لنا" /></strong></div>
    </div>
    <section class="sale-panel">
        <h2>بيانات المديونية</h2>
        <p>النوع: {{ $kinds[$debt->kind] }} · نشأت في {{ $debt->origin_date->format('Y-m-d') }} · تاريخ القيد {{ $debt->posting_date->format('Y-m-d') }}</p>
        @if($debt->tracking_started_on)<p>بداية التتبع: {{ $debt->tracking_started_on->format('Y-m-d') }}</p>@endif
        <p>المرجع: {{ $debt->reference }} · السبب: {{ $debt->reason }}</p>
        @if($debt->notes)<p>{{ $debt->notes }}</p>@endif
        <p class="sale-muted">اعتماد المستند يثبت الذمة فقط. لا يغيّر المخزون أو الصندوق. التحصيل وحده يسجل مالًا واردًا.</p>
        @if($debt->status === 'draft')
            @can('finance.transition_review')
                <form method="post" action="{{ route('finance.independent-debts.review', $debt) }}">@csrf<button class="btn btn-primary">معاينة الأثر المحاسبي</button></form>
            @endcan
        @elseif($debt->status === 'reviewed')
            <p class="sale-notice">الأثر: مدين {{ $debt->supplier_id ? 'ذمم مدينة للموردين' : 'ذمم العملاء' }}، ودائن {{ $debt->kind === 'opening' ? 'الأرصدة الافتتاحية' : 'إيرادات التعويضات' }} بالقيمة نفسها.</p>
            @can('finance.transition_review')
                <form method="post" action="{{ route('finance.independent-debts.approve', $debt) }}">@csrf<input type="hidden" name="revision" value="{{ $debt->approval_scope }}"><label class="sale-check"><input type="checkbox" name="confirmed" value="1" required> راجعت المرجع وأؤكد أن المديونية مستقلة وغير مسجلة في فاتورة أو مرتجع أو سلفة أو تصحيح آخر.</label><button class="btn btn-primary">اعتماد المديونية</button></form>
            @endcan
        @endif
    </section>
    @if($debt->status === 'approved' && $remaining > 0)
        @can('finance.treasury.manage')
        <form method="post" action="{{ route('finance.independent-debts.collect', $debt) }}" class="sale-panel">
            @csrf
            <h2>تسجيل تحصيل فعلي</h2>
            <input type="hidden" name="client_uuid" value="{{ old('client_uuid', (string) \Illuminate\Support\Str::uuid()) }}">
            <div class="sale-grid">
                <label>المبلغ ₪<input name="amount" inputmode="decimal" value="{{ old('amount') }}" required></label>
                <label>حساب الاستلام<select name="account_id" required>@foreach($accounts as $account)<option value="{{ $account->id }}">{{ $account->name }} #{{ $account->id }}</option>@endforeach</select></label>
                <label>تاريخ التحصيل<input type="date" name="collection_date" value="{{ old('collection_date', \App\Support\Sales\OperationContext::today()) }}" required></label>
                <label>المرجع<input name="reference" maxlength="150" value="{{ old('reference') }}"></label>
                <label class="sale-wide">سبب التحصيل<input name="reason" maxlength="500" value="{{ old('reason') }}" required></label>
            </div>
            <label class="sale-check"><input type="checkbox" name="confirmed" value="1"> أؤكد وصول المبلغ فعليًا عند اختيار بنك أو محفظة.</label>
            <button class="btn btn-success">تسجيل التحصيل</button>
        </form>
        @endcan
    @endif
    <section class="sale-panel">
        <h2>التحصيلات</h2>
        <table class="sale-table sale-mobile-table"><thead><tr><th>السند / التاريخ</th><th>الحساب</th><th>المبلغ</th><th>الحالة والإجراء</th></tr></thead><tbody>
        @forelse($debt->collections as $collection)
            <tr><td>{{ $collection->number }}<small>{{ $collection->collection_date->format('Y-m-d') }}</small></td><td data-label="الحساب">{{ $collection->account?->name }}</td><td data-label="المبلغ"><x-money-flow :amount="$collection->amount_minor" direction="in" label="مقبوض" /></td><td data-label="الحالة">{{ $collection->status === 'approved' ? 'معتمد' : 'معكوس' }} @if($collection->status === 'approved') @can('finance.reverse')<form method="post" action="{{ route('finance.independent-debt-collections.reverse', $collection) }}">@csrf<label>سبب العكس<input name="reason" minlength="3" maxlength="1000" required></label><button class="btn btn-outline">عكس التحصيل</button></form>@endcan @endif</td></tr>
        @empty<tr><td colspan="4">لا توجد تحصيلات؛ تسجيل المديونية وحده لا يحرك الصندوق.</td></tr>@endforelse
        </tbody></table>
    </section>
    @if($debt->status === 'approved')
        @can('finance.reverse')
        <form method="post" action="{{ route('finance.independent-debts.reverse', $debt) }}" class="sale-panel">
            @csrf
            <h2>عكس المديونية</h2><p>يجب عكس التحصيلات المعتمدة أولًا. يبقى المستند والقيد الأصليان محفوظين.</p>
            <label>سبب العكس<input name="reason" minlength="3" maxlength="1000" required></label>
            <button class="btn btn-outline" @disabled($collected > 0)>عكس المستند رسميًا</button>
        </form>
        @endcan
    @endif
</div>
@endsection
