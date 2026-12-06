@extends('layouts.app')
@section('title', $partyType === 'supplier' ? 'تسجيل دين على المورد' : 'تسجيل دين على العميل')
@include('sales.partials.assets')
@section('content')
<div class="sale-page" dir="rtl">
    @php($backRoute = $partyType === 'supplier' ? route('suppliers.show', $party) : route('customers.show', $party))
    <header class="sale-header">
        <div><a href="{{ $backRoute }}">العودة إلى كشف الجهة</a>
            <h1>{{ $partyType === 'supplier' ? 'تسجيل دين على المورد' : 'تسجيل دين على العميل' }}: {{ $party->name }}</h1>
        </div>
    </header>
    <p class="sale-notice">سجّل هنا مبلغًا واضحًا مستحقًا للمحل فقط. لا تستخدمه لفاتورة شراء أو بيع أو مرتجع أو سلفة؛ لكل منها شاشة خاصة بها.</p>
    @php($today = \App\Support\Sales\OperationContext::today())
    @php($selectedKind = old('kind', 'compensation'))
    <form method="post" action="{{ route('finance.independent-debts.store') }}" class="sale-panel" data-independent-debt-form>
        @csrf
        @if($errors->any())
            <div class="validation-summary" data-validation-summary role="alert"><strong>لم تُحفظ المسودة. صحّح البيانات:</strong><ul>@foreach($errors->all() as $message)<li>{{ $message }}</li>@endforeach</ul></div>
        @endif
        <input type="hidden" name="client_uuid" value="{{ old('client_uuid', (string) \Illuminate\Support\Str::uuid()) }}">
        <input type="hidden" name="party_type" value="{{ $partyType }}">
        <input type="hidden" name="party_id" value="{{ $party->id }}">
        <div class="sale-grid">
            <label>الفرع الذي يسجل فيه المبلغ<select name="branch_id" required @error('branch_id') class="validation-invalid" aria-invalid="true" aria-describedby="field-error-branch_id" @enderror>@foreach($branches as $branch)<option value="{{ $branch->id }}" @selected((int) old('branch_id') === $branch->id)>{{ $branch->name }}</option>@endforeach</select><small>اختر اسم الفرع الذي يتابع هذا المبلغ.</small><x-field-error name="branch_id" /></label>
            <fieldset class="sale-wide" aria-describedby="independent-debt-kind-help"><legend>ما نوع المبلغ؟</legend><div class="independent-debt-kind-options"><label class="independent-debt-kind-card"><input type="radio" name="kind" value="compensation" @checked(old('kind', 'compensation') === 'compensation')><span><strong>مبلغ جديد مستحق للمحل</strong><small>تعويض موثق أو مبلغ جديد سيُسجل بتاريخ اليوم.</small></span></label><label class="independent-debt-kind-card"><input type="radio" name="kind" value="opening" @checked(old('kind') === 'opening')><span><strong>رصيد سابق قبل استخدام النظام</strong><small>مبلغ قديم يحتاج تواريخ الإثبات قبل اعتماده.</small></span></label></div><small id="independent-debt-kind-help">اختر الرصيد السابق فقط إذا كان موجودًا قبل بدء تسجيل الديون في النظام.</small><x-field-error name="kind" /></fieldset>
            <label>المبلغ ₪<input name="amount" inputmode="decimal" value="{{ old('amount') }}" required @error('amount') class="validation-invalid" aria-invalid="true" aria-describedby="field-error-amount" @enderror><x-field-error name="amount" /></label>
            <label>المرجع المؤيد<input name="reference" maxlength="150" value="{{ old('reference') }}" required @error('reference') class="validation-invalid" aria-invalid="true" aria-describedby="field-error-reference" @enderror><x-field-error name="reference" /></label>
            <label>لماذا هذا المبلغ مستحق لنا؟<input name="reason" maxlength="500" value="{{ old('reason') }}" required placeholder="مثال: تعويض عن بضاعة تالفة لدى الجهة" @error('reason') class="validation-invalid" aria-invalid="true" aria-describedby="field-error-reason" @enderror><x-field-error name="reason" /></label>
            <label class="sale-wide">ملاحظات<textarea name="notes" maxlength="2000" @error('notes') class="validation-invalid" aria-invalid="true" aria-describedby="field-error-notes" @enderror>{{ old('notes') }}</textarea><x-field-error name="notes" /></label>
        </div>
        <section class="sale-panel" data-independent-debt-section="compensation" @if($selectedKind !== 'compensation') hidden @endif>
            <h2>تاريخ التسجيل</h2><p>سيُسجل المبلغ الجديد بتاريخ اليوم: <strong><x-display-date :value="$today" /></strong>. لا يحرّك المخزون أو الصندوق؛ التحصيل الفعلي يُسجل لاحقًا من المستند.</p>
            <input type="hidden" name="origin_date" value="{{ old('origin_date', $today) }}" @disabled($selectedKind !== 'compensation')>
            <input type="hidden" name="posting_date" value="{{ old('posting_date', $today) }}" @disabled($selectedKind !== 'compensation')>
        </section>
        <section class="sale-panel" data-independent-debt-section="opening" @if($selectedKind !== 'opening') hidden @endif>
            <h2>تفاصيل الرصيد السابق</h2><p class="sale-muted">نحتاج هذه التواريخ لأن المبلغ موجود قبل استخدام النظام. لا تغيّرها لتسهيل الاعتماد؛ راجع مستندك الفعلي.</p>
            <div class="sale-grid"><label>متى نشأ الدين أصلًا؟<input type="date" name="origin_date" value="{{ old('origin_date') }}" @disabled($selectedKind !== 'opening') @error('origin_date') class="validation-invalid" aria-invalid="true" aria-describedby="field-error-origin_date" @enderror><x-field-error name="origin_date" /></label><label>متى بدأ النظام يتابع ديون هذه الجهة؟<input type="date" name="tracking_started_on" value="{{ old('tracking_started_on') }}" @disabled($selectedKind !== 'opening') @error('tracking_started_on') class="validation-invalid" aria-invalid="true" aria-describedby="field-error-tracking_started_on" @enderror><small>يجب أن يكون الدين أقدم من هذا التاريخ.</small><x-field-error name="tracking_started_on" /></label><label>تاريخ تسجيل القيد المحاسبي<input type="date" name="posting_date" value="{{ old('posting_date', $today) }}" @disabled($selectedKind !== 'opening') @error('posting_date') class="validation-invalid" aria-invalid="true" aria-describedby="field-error-posting_date" @enderror><small>يجب أن يكون ضمن فترة مالية مفتوحة.</small><x-field-error name="posting_date" /></label></div>
        </section>
        <button class="btn btn-primary" type="submit">حفظ المسودة للمعاينة</button>
    </form>
</div>
@endsection
@push('scripts')<script src="{{ asset('assets/admin/js/pages/finance/independent-debt-form.js') }}" defer></script>@endpush
