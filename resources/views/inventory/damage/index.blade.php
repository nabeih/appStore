@extends('layouts.app')
@section('title','إدارة التالف والإتلاف')
@include('sales.partials.assets')
@section('content')
<div class="sale-page">
    <header class="sale-header"><div><h1>إدارة التالف والبضاعة المعزولة</h1><p class="sale-muted">القطع هنا غير متاحة للكاشير أو المتجر حتى اعتماد إعادتها للمخزون.</p></div><a class="btn btn-outline" href="{{ route('inventory.index') }}">العودة للمخزون</a></header>
    @if(session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif
    @if($errors->any())<div class="alert alert-danger" role="alert"><strong>تعذر حفظ العملية:</strong><ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif

    @can('inventory.correct_setup')
    <details class="sale-panel"><summary><strong>تسجيل تلف أثناء التخزين أو العرض</strong></summary>
        <form method="post" action="{{ route('inventory.damage.store') }}" class="sale-grid">@csrf
            <input type="hidden" name="client_uuid" value="{{ (string) \Illuminate\Support\Str::uuid() }}">
            <label>الصنف والفرع<select name="product_variant_id" required><option value="">اختر الصنف</option>@foreach($stocks as $stock)<option value="{{ $stock->product_variant_id }}" data-branch="{{ $stock->branch_id }}">{{ $stock->productVariant->product->name }} — {{ $stock->productVariant->color->name }} / {{ $stock->productVariant->size->name }} — {{ $stock->branch->name }} (متاح {{ $stock->quantity }})</option>@endforeach</select></label>
            <label>الفرع<select name="branch_id" required>@foreach($branches as $branch)<option value="{{ $branch->id }}">{{ $branch->name }}</option>@endforeach</select></label>
            <label>الكمية<input name="quantity" type="number" min="1" step="1" required></label>
            <label>الحالة<select name="condition" required><option value="inspection">تحتاج فحصًا</option><option value="repair">تحتاج إصلاحًا</option><option value="damaged">تالفة</option></select></label>
            <label>القيمة القابلة للاسترداد ₪<input name="recoverable_value" inputmode="decimal" dir="ltr" value="0.00"><small>تظهر للتالف فقط، وهي قيمة متوقعة للقطعة بعد التلف.</small></label>
            <label>تاريخ العملية<input name="transaction_date" type="date" value="{{ now()->toDateString() }}" required></label>
            <label>سبب التلف<input name="reason" maxlength="500" required></label>
            <label>ملاحظات<textarea name="notes" maxlength="2000" rows="2"></textarea></label>
            <div><button class="btn btn-primary">عزل القطع وتوثيقها</button></div>
        </form>
    </details>
    @endcan

    <section class="sale-panel"><h2>تقرير البضاعة التالفة وخسائرها</h2>
        <form method="get" class="sale-grid"><label>الفرع<select name="branch_id"><option value="">كل الفروع المسموحة</option>@foreach($branches as $branch)<option value="{{ $branch->id }}" @selected(request('branch_id')==$branch->id)>{{ $branch->name }}</option>@endforeach</select></label><label>الحالة<select name="status"><option value="">كل الحالات</option>@foreach(['pending'=>'بانتظار الفحص','inspected'=>'فُحصت','repairing'=>'قيد الإصلاح','damaged'=>'تالفة','closed'=>'أغلقت','reversed'=>'معكوسة'] as $value=>$label)<option value="{{ $value }}" @selected(request('status')===$value)>{{ $label }}</option>@endforeach</select></label><div><button class="btn btn-outline">تطبيق الفلاتر</button></div></form>
        <div class="sale-scroll"><table class="sale-table sale-mobile-table"><thead><tr><th>المصدر</th><th>الصنف</th><th>الفرع</th><th>الحالة</th><th>المتبقي</th><th>القيمة الدفترية</th><th>السبب</th><th>المعالجة</th></tr></thead><tbody>
        @forelse($cases as $case)<tr id="damage-case-{{ $case->id }}"><td>{{ $case->origin === 'sale_return' ? 'مرتجع '.($case->saleReturnItem?->saleReturn?->number ?? '') : 'تلف تخزين/عرض' }}</td><td>{{ $case->variant->product->name }}<small>{{ $case->variant->color->name }} / {{ $case->variant->size->name }}</small></td><td>{{ $case->branch->name }}</td><td>{{ ['pending'=>'بانتظار الفحص','inspected'=>'فُحصت','repairing'=>'قيد الإصلاح','damaged'=>'تالفة','closed'=>'أغلقت','reversed'=>'معكوسة'][$case->status] ?? $case->status }}</td><td>{{ $case->remaining_quantity }} من {{ $case->initial_quantity }}</td><td dir="ltr">{{ \App\Support\Sales\Money::format($case->carrying_value_minor) }} ₪</td><td>{{ $case->reason }}</td><td>
            @if($case->remaining_quantity > 0 && $case->status !== 'reversed')<details><summary>اختيار إجراء</summary><form method="post" action="{{ route('inventory.damage.process',$case) }}">@csrf<input type="hidden" name="client_uuid" value="{{ (string) \Illuminate\Support\Str::uuid() }}"><label>الإجراء<select name="action" required><option value="inspect">توثيق الفحص</option><option value="repair">إرسال للإصلاح</option><option value="mark_damaged">تأكيد التلف</option><option value="restore">إعادة للمخزون السليم</option><option value="dispose">إتلاف نهائي</option><option value="supplier_return">إرجاع للمورد</option></select></label><label>الكمية<input name="quantity" type="number" min="1" max="{{ $case->remaining_quantity }}" value="{{ $case->remaining_quantity }}" required></label><label>القيمة القابلة للاسترداد ₪<input name="recoverable_value" inputmode="decimal" dir="ltr" value="0.00"></label><label>المورد<select name="supplier_id"><option value="">عند الإرجاع للمورد فقط</option>@foreach($suppliers as $supplier)<option value="{{ $supplier->id }}">{{ $supplier->name }}</option>@endforeach</select></label><label>التاريخ<input type="date" name="transaction_date" value="{{ now()->toDateString() }}" required></label><label>سبب القرار<input name="reason" required maxlength="500"></label><label>ملاحظات<textarea name="notes" maxlength="2000"></textarea></label><button class="btn btn-primary btn-sm">معاينة البيانات واعتماد الإجراء</button></form></details>@else — @endif
            @if($case->events->isNotEmpty())
                <details><summary>سجل المعالجة</summary>
                    @php($latestEventId = $case->events->max('id'))
                    @foreach($case->events->sortByDesc('id') as $event)
                        <div><strong>{{ $event->action }}</strong> — {{ $event->quantity }} قطعة — {{ $event->transaction_date?->format('d/m/Y') }}</div>
                        @if($event->id === $latestEventId && ! $event->reversal_of_id && ! $case->events->contains('reversal_of_id', $event->id) && ! in_array($event->action, ['inspect', 'repair'], true))
                            @can('finance.reverse')
                                <form method="post" action="{{ route('inventory.damage.reverse', $event) }}">@csrf
                                    <input type="hidden" name="client_uuid" value="{{ (string) \Illuminate\Support\Str::uuid() }}">
                                    <input type="hidden" name="transaction_date" value="{{ now()->toDateString() }}">
                                    <label>سبب العكس<input name="reason" required maxlength="500"></label>
                                    <button class="btn btn-outline btn-sm">عكس آخر معالجة</button>
                                </form>
                            @endcan
                        @endif
                    @endforeach
                </details>
            @endif
        </td></tr>@empty<tr><td colspan="8">لا توجد بضاعة تالفة أو معزولة ضمن الفلاتر الحالية.</td></tr>@endforelse
        </tbody></table></div>{{ $cases->links() }}
    </section>
</div>
@endsection
