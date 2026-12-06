@extends(request()->boolean('quick') ? 'store.admin.orders.embed' : 'layouts.app')
@section('title','تفاصيل الطلب WEB-'.$entry->id)
@section('content')
@php($prefix=request()->routeIs('store.admin.*')?'store.admin.orders.':'store.orders.')
@php($money=\App\Support\Sales\Money::class)
@php($minimumQuote=json_decode($errors->first('minimum_quote'),true))
<div class="screen active commerce-page"><header class="commerce-header"><div><a href="{{ route($prefix.'index') }}">طلبات الموقع /</a><h1>الطلب WEB-{{ $entry->id }}</h1><p>{{ $entry->customer_name }} · <bdi>{{ $entry->phone }}</bdi> · {{ $entry->delivery_snapshot['zone'] }}</p>@include('store.admin.orders.contact-actions',['entry'=>$entry,'storeName'=>$storeName])</div><span class="commerce-badge">حالة الطلب: {{ $entry->status_label }}</span></header>
@include('store.admin.feedback')
@php($discountMinor=(int)$entry->items->sum('discount_minor'))
@php($deliveryState=match($entry->status){'delivered'=>'تم التسليم للزبون','refused','return_pending'=>'لم يستلم الزبون','cancelled'=>'أُلغي الطلب',default=>'لم يُسجّل التسليم بعد'})
@php($collectionState=match($entry->collection_state){'paid'=>'مكتمل','partial'=>'جزئي',default=>'لم يبدأ'})
@php($settlementState=in_array($entry->status,['delivered','refused'],true)?match($balances['settlement_status']){'settled'=>'مكتملة','pending'=>'بانتظار تسوية المزوّد',default=>'تحتاج مراجعة'}:'لم تبدأ')
<section class="commerce-card store-order-overview" aria-label="ملخص حالة الطلب ومبالغه">
    <h2>أين وصل الطلب؟</h2>
    <div class="store-order-state-grid">
        <p><span>الطلب</span><strong>{{ $entry->status_label }}</strong></p>
        <p><span>التسليم</span><strong>{{ $deliveryState }}</strong></p>
        <p><span>فاتورة البيع</span><strong>{{ $entry->invoice?->status==='approved'?'معتمدة':'لم تُنشأ' }}</strong></p>
        <p><span>التحصيل من الزبون</span><strong>{{ $collectionState }}</strong></p>
        @can('finance.view')<p><span>تسوية مزوّد التوصيل</span><strong>{{ $settlementState }}</strong></p>@endcan
    </div>
    <div class="store-order-money-grid">
        <p><span>قيمة المنتجات</span><strong>{{ $money::format((int)$entry->products_minor+$discountMinor) }}</strong></p>
        <p><span>الخصومات</span><strong>{{ $money::format($discountMinor) }}</strong></p>
        <p><span>رسوم التوصيل</span><strong>{{ $money::format($entry->delivery_minor) }}</strong></p>
        <p><span>إجمالي الطلب</span><strong>{{ $money::format($balances['agreed_total_minor']) }}</strong></p>
        <p><span>المقبوض من الزبون</span><strong>{{ $money::format($balances['collected_minor']) }}</strong></p>
        <p><span>المتبقي</span><strong>{{ $money::format($balances['due_minor']) }}</strong></p>
        @can('finance.view')<p><span>من المقبوض ما زال لدى المزوّد</span><strong>{{ $money::format($balances['held_minor']) }}</strong></p>@endcan
    </div>
    <p class="commerce-muted">قد يكون المبلغ مقبوضًا من الزبون لكنه ما زال بعهدة مزوّد التوصيل؛ لا يظهر في صندوق المحل حتى يُورّد فعليًا.</p>
</section>
@php($steps=[['new','استلام الطلب'],['confirmed','تأكيد وحجز البضاعة'],['dispatched','خروج للتوصيل'],['delivered','تم التسليم']])
@php($timelineStatus=in_array($entry->status,['refused','return_pending'],true)?'dispatched':$entry->status)
<section class="commerce-card store-order-progress" aria-label="مراحل الطلب"><h2>مراحل الطلب</h2><ol>@foreach($steps as [$step,$label])@php($stepIndex=array_search($step,array_column($steps,0),true))@php($currentIndex=array_search($timelineStatus,array_column($steps,0),true))<li class="{{ in_array($entry->status,['refused','return_pending'],true) && $step==='delivered'?'is-stopped':($currentIndex!==false && $stepIndex<=$currentIndex?'is-done':'') }}"><span>{{ $label }}</span></li>@endforeach</ol>
@if($entry->status==='refused')<p class="commerce-notice">رفض العميل الاستلام. رسوم الرفض المستحقة: {{ $money::format($balances['fee_remaining_minor']) }}. سجّل ما تم تحصيله فعلًا وفق السياسة، ثم أكد عودة البضاعة عند وصولها للمحل.</p>@elseif($entry->status==='return_pending')<p class="commerce-notice">الطلب مرفوض؛ بقي تأكيد عودة البضاعة فعليًا إلى المحل.</p>@elseif($entry->status==='cancelled')<p class="commerce-muted">أُلغي الطلب.</p>@endif</section>
@include('store.admin.orders.products')
<div class="commerce-columns"><section class="commerce-card"><h2>العميل والتوصيل</h2><p>{{ $entry->address }}</p><p>{{ $entry->notes }}</p><p>مزوّد الخدمة: {{ $entry->courier_name ?? 'لم يحدد بعد' }}</p><p>البضاعة خرجت: {{ $entry->dispatched_at?->format('Y-m-d H:i') ?? 'لا' }} · عادت فعليًا: {{ $entry->returned_at?->format('Y-m-d H:i') ?? 'لم تُسجل عودة' }}</p>
<h2>الأصناف</h2><div class="table-responsive"><table><thead><tr><th>الصنف</th><th>الكمية</th><th>سعر الوحدة</th><th>الخصم</th><th>الصافي</th></tr></thead><tbody>@foreach($entry->items as $item)<tr><td>{{ $item->product_name }}<br>{{ $item->color_name }} / {{ $item->size_name }}<br><bdi>{{ $item->sku }}</bdi></td><td>{{ $item->quantity }}</td><td>{{ $money::format($item->unit_price_minor) }}</td><td>{{ $money::format($item->discount_minor) }}</td><td>{{ $money::format($item->net_minor) }}</td></tr>@endforeach</tbody></table></div>
<div class="commerce-totals"><p>صافي المنتجات <strong>{{ $money::format($entry->products_minor) }}</strong></p><p>رسوم المنطقة الأصلية <strong>{{ $money::format($entry->original_delivery_minor) }}</strong></p><p>رسوم التوصيل عند التسليم <strong>{{ $money::format($entry->delivery_minor) }}</strong></p><p>إجمالي الطلب المتفق عليه <strong>{{ $money::format($balances['agreed_total_minor']) }}</strong></p><p>رسوم مستحقة مرحّلة <strong>{{ $money::format($entry->fee_due_minor) }}</strong></p><p>رسوم محصلة <strong>{{ $money::format($entry->fee_paid_minor) }}</strong></p><p>المتبقي من الرسوم المرحّلة <strong>{{ $money::format($balances['fee_remaining_minor']) }}</strong></p><p>إجمالي المتبقي بعد الترحيل <strong>{{ $money::format($balances['due_minor']) }}</strong></p><p>إجمالي المقبوض من الزبون <strong>{{ $money::format($balances['collected_minor']) }}</strong></p></div>
@can('finance.view')<h2>مزوّد التوصيل — منفصل عن إيراد الرسوم</h2><p>أجرة مستحقة: {{ $entry->courier_due_minor===null?'لم يُرحّل مصروفها بعد':$money::format($entry->courier_due_minor) }} · المسدّد له: {{ $money::format($balances['provider_paid_minor']) }}</p><p>المتبقي للمزوّد من مستند المصروف: {{ $balances['provider_due_minor']===null?'غير معتمد بعد':$money::format($balances['provider_due_minor']) }} · النقد المحصّل بعهدته: {{ $money::format($balances['held_minor']) }}</p><p>حالة مستند المصروف: {{ $balances['provider_expense_status']??'لا يوجد مستند بعد' }} · التسوية: {{ ['pending'=>'بانتظار التسوية','settled'=>'تمت التسوية','needs_review'=>'تحتاج مراجعة'][$balances['settlement_status']] }}</p>@if($entry->courier_expense_id)<a href="{{ route('finance.expenses.show',$entry->courier_expense_id) }}">مستند مصروف المزوّد</a>@endif @endcan
@if($entry->sale_invoice_id)@can('sales.view')<p><a class="btn btn-outline" href="{{ route('sales.invoices.show',$entry->sale_invoice_id) }}">فاتورة البيع · المرتجع بعد التسليم من مسار المبيعات</a></p>@endcan @endif
<details><summary>السياسة التي وافق عليها العميل وقت الطلب</summary><p class="commerce-pre">{{ $entry->accepted_policy }}</p><small>{{ $entry->policy_accepted_at->format('Y-m-d H:i') }}</small></details>
<h2>سجل التغييرات</h2>@foreach($entry->events as $event)<p>{{ $event->created_at->format('Y-m-d H:i') }} · {{ \App\Models\StoreOrder::STATUS_LABELS[$event->from_status]??'—' }} ← {{ \App\Models\StoreOrder::STATUS_LABELS[$event->to_status]??$event->to_status }} · {{ $event->reason }}</p>@endforeach</section>
<aside class="commerce-card">@can('store.orders.manage')<h2>معالجة الطلب</h2><p class="commerce-muted">الحجز يمنع بيعه في الكاشير. الإلغاء بعد الخروج لا يحرره حتى تأكيد العودة الفعلية.</p>
<div class="store-order-action-summary" aria-label="ملخص إتمام الطلب"><p><span>البضاعة بعد الخصم</span><strong>{{ $money::format($entry->products_minor) }}</strong></p><p><span>رسوم التوصيل على الزبون</span><strong>{{ $money::format($entry->delivery_minor) }}</strong></p><p><span>إجمالي الطلب</span><strong>{{ $money::format($balances['agreed_total_minor']) }}</strong></p><p><span>المقبوض من الزبون</span><strong>{{ $money::format($balances['collected_minor']) }}</strong></p><p><span>المتبقي على الزبون</span><strong>{{ $money::format($balances['due_minor']) }}</strong></p>@can('finance.view')<p><span>أجرة مزوّد التوصيل</span><strong>{{ $entry->courier_due_minor===null?'تُثبت عند التسليم':$money::format($entry->courier_due_minor) }}</strong></p><p><span>المبلغ الذي ما زال لدى المزوّد</span><strong>{{ $money::format($balances['held_minor']) }}</strong></p>@endcan</div>
<p class="commerce-notice">الخطوة التالية: {{ match(true){
    $entry->status==='new'=>'تأكيد الطلب وحجز البضاعة.',
    $entry->status==='confirmed'=>'تحديد مزوّد التوصيل ثم إخراج البضاعة.',
    $entry->status==='dispatched'=>'بعد معرفة نتيجة التوصيل، سجّل التسليم والبيع أو رفض الاستلام.',
    $entry->status==='return_pending'||($entry->status==='refused'&&!$entry->returned_at)=>'تأكيد عودة البضاعة عند وصولها للمحل.',
    in_array($entry->status,['delivered','refused'],true)&&$balances['due_minor']>0=>'تسجيل ما قُبض فعلًا من الزبون.',
    $balances['held_minor']>0=>'تسجيل ما ورّده مزوّد التوصيل للمحل.',
    ($balances['provider_due_minor']??0)>0=>'تسوية أجرة مزوّد التوصيل المستحقة.',
    $entry->status==='delivered'=>'اكتملت خطوات البيع والتحصيل والتسوية المسجلة لهذا الطلب.',
    default=>'لا توجد خطوة تشغيلية متاحة لهذا الطلب.'} }}</p>
@php($courierExpensePermissions=auth()->user()->can('finance.expenses.manage') && auth()->user()->can('finance.expenses.approve'))
@php($canDeliver=auth()->user()->can('sales.sell') && (((int)($entry->delivery_snapshot['courier_delivery_minor']??0)===0) || $courierExpensePermissions))
@php($canRefuse=((int)($entry->delivery_snapshot['courier_refusal_minor']??0)===0) || $courierExpensePermissions)
@if($entry->status==='dispatched' && !$canDeliver)<p class="commerce-notice danger">إتمام التسليم والبيع يحتاج صلاحية إتمام البيع، وكذلك صلاحيتَي إدارة المصروفات واعتمادها إذا كانت للمزوّد أجرة. اطلب من المالك مراجعة صلاحياتك.</p>@endif
@if($entry->status==='dispatched' && !$canRefuse)<p class="commerce-notice danger">إثبات رفض الاستلام يحتاج صلاحيتَي إدارة المصروفات واعتمادها عند وجود أجرة للمزوّد.</p>@endif
@if($entry->status==='confirmed' && !isset($entry->delivery_snapshot['courier_delivery_minor'],$entry->delivery_snapshot['courier_refusal_minor']))<p class="commerce-notice danger">أجرة مزوّد التوصيل للتسليم والرفض غير محددة في هذا الطلب؛ يلزم مراجعة إعدادات التوصيل قبل إخراجه.</p>@endif
@if($accountIssues!==[])<div class="commerce-notice danger" role="alert">حسابات طلبات الموقع غير جاهزة. اطلب من مسؤول النظام تهيئتها قبل إرسال البضاعة أو تسجيل التسليم؛ لا يلزم إنشاء حساب يدويًا.@can('finance.view')<ul>@foreach($accountIssues as $issue)<li>{{ $issue }}</li>@endforeach</ul>@endcan</div>@endif
<form method="POST" action="{{ route($prefix.'transition',['order'=>$entry->id]+(request()->boolean('quick')?['quick'=>1]:[])) }}" class="commerce-form" data-order-transition>@csrf<input type="hidden" name="operation_uuid" value="{{ old('kind')?(string)\Illuminate\Support\Str::uuid():old('operation_uuid',(string)\Illuminate\Support\Str::uuid()) }}"><input type="hidden" name="version" value="{{ $entry->version }}">
@if($minimumQuote)
<input type="hidden" name="below_minimum_confirmation" value="{{ $minimumQuote['token'] ?? '' }}">
<p>بعض الأصناف أقل من الحد الأدنى. راجعها ثم اختر التسليم وأكد التجاوز مجددًا.</p>
<ul>@foreach($minimumQuote['items'] ?? [] as $item)<li>{{ $item['name'] }} — {{ $item['color'] }} / {{ $item['size'] }} — صافي القطعة {{ $item['effective_unit'] }} — الحد {{ $item['minimum_unit'] }}</li>@endforeach</ul>
@endif
@php($availableActions=match($entry->status){'new'=>['confirm'=>'تأكيد وحجز','cancel'=>'إلغاء الطلب'],'confirmed'=>['dispatch'=>'إخراج للتوصيل','cancel'=>'إلغاء الطلب'],'dispatched'=>['deliver'=>'تسليم وربط فاتورة البيع','refuse'=>'رفض الاستلام وإثبات الرسوم','cancel'=>'إلغاء الطلب'],'refused','return_pending'=>$entry->returned_at?[]:['return_received'=>'تأكيد استلام البضاعة العائدة'],default=>[]})
@if(! $canDeliver)@php($availableActions=array_diff_key($availableActions,['deliver'=>true]))@endif
@if(! $canRefuse)@php($availableActions=array_diff_key($availableActions,['refuse'=>true]))@endif
@if($accountIssues!==[])@php($availableActions=array_diff_key($availableActions,['dispatch'=>true,'deliver'=>true,'refuse'=>true]))@endif
@if($entry->status==='confirmed' && !isset($entry->delivery_snapshot['courier_delivery_minor'],$entry->delivery_snapshot['courier_refusal_minor']))@php($availableActions=array_diff_key($availableActions,['dispatch'=>true]))@endif
<fieldset class="store-order-action-choices"><legend>اختر الخطوة التي حدثت فعليًا</legend>@foreach($availableActions as $value=>$label)<label><input type="radio" name="action" value="{{ $value }}" data-transition-action required @checked(old('action')===$value)><span>{{ $label }}</span></label>@endforeach</fieldset>
@error('account')<div class="commerce-notice danger" role="alert"><p>{{ $message }}</p>@can('finance.view')@can('sales.view_cost')<a href="{{ route('finance.chart.index') }}">مراجعة شجرة الحسابات</a>@endcan @endcan</div>@enderror
@if($entry->status==='confirmed')<label data-transition-courier-wrap>اسم مزوّد التوصيل<input name="courier_name" maxlength="150" value="{{ old('courier_name',$entry->courier_name) }}" data-transition-courier></label>@endif
<label>سبب الإجراء<textarea name="reason" required minlength="3" maxlength="500">{{ old('kind')?'':old('reason') }}</textarea></label>
@if($minimumQuote)<label class="commerce-check" data-transition-minimum-wrap><input type="checkbox" name="below_minimum_confirmed" value="1" @checked(old('below_minimum_confirmed'))> أؤكد بيع الأصناف المعروضة أعلاه تحت الحد الأدنى بعد مراجعتها.</label>@endif
<button class="btn btn-primary" @disabled($availableActions===[])>اعتماد الإجراء المحدد</button></form>
@if($entry->status==='dispatched')<p class="commerce-muted">تأكيد التسليم ينشئ فاتورة البيع، ثم يمكنك تسجيل المبلغ المقبوض فعلًا من الزبون. لا يُضاف مبلغ بعهدة المزوّد إلى صندوق المحل قبل توريده.</p>@endif
@include('store.admin.orders.complete-dialog')
@php($paymentOptions=[])
@if(in_array($entry->status,['delivered','refused'],true))
    @can('sales.collect') @if($balances['due_minor']>0) @php($paymentOptions['collect']='تحصيل من الزبون') @endif @endcan
    @can('store.courier_settle') @if($balances['held_minor']>0) @php($paymentOptions['remit']='توريد النقد الذي استلمه المزوّد للمحل') @endif @endcan
    @can('store.courier_settle') @can('finance.expenses.pay') @if(($balances['provider_due_minor']??0)>0) @php($paymentOptions['provider_pay']='سداد أجرة مزوّد التوصيل') @endif @endcan @endcan
    @can('store.courier_settle') @can('finance.expenses.pay') @if($balances['held_minor']>0 && ($balances['provider_due_minor']??0)>0) @php($paymentOptions['provider_offset']='خصم أجرة المزوّد من المبلغ الذي قبضه فعلًا') @endif @endcan @endcan
@endif
@if(in_array($entry->status,['delivered','refused'],true) && $paymentOptions!==[])
<h2>القبض والتسوية</h2><p class="commerce-muted">سجّل المبلغ بعد حدوثه فعليًا. اختر المحل إذا استلم المبلغ مباشرة، أو المزوّد إذا استلمه نقدًا نيابةً عن المحل.</p>
@if($balances['held_minor']>0 && ($balances['provider_due_minor']??0)>0)<p class="commerce-notice">إذا احتفظ مزوّد التوصيل بأجرته من المبلغ الذي قبضه، فلا تسجل توريدًا أو صرفًا نقديًا لم يحدث. المقاصة بين عهدته وأجرته تحتاج إجراءً ماليًا معتمدًا مستقلًا.</p>@endif
<form method="POST" action="{{ route($prefix.'payment',['order'=>$entry->id]+(request()->boolean('quick')?['quick'=>1]:[])) }}" class="commerce-form" data-order-payment>@csrf<input type="hidden" name="operation_uuid" value="{{ old('action')?(string)\Illuminate\Support\Str::uuid():old('operation_uuid',(string)\Illuminate\Support\Str::uuid()) }}">
<label>ماذا حدث للأموال؟<select name="kind" data-payment-kind required>@foreach($paymentOptions as $value=>$label)<option value="{{ $value }}" @selected(old('kind')===$value)>{{ $label }}</option>@endforeach</select></label>
<label data-received-by-wrap>من استلم من الزبون؟<select name="received_by" data-received-by><option value="store" @selected(old('received_by','store')==='store')>المحل مباشرة</option><option value="courier" @selected(old('received_by')==='courier')>مزوّد التوصيل — نقدًا</option></select></label>
<label data-payment-method-wrap>طريقة الدفع<select name="method" data-payment-method required><option value="cash" @selected(old('method','cash')==='cash')>نقد</option><option value="bank" @selected(old('method')==='bank')>بنك</option><option value="wallet" @selected(old('method')==='wallet')>محفظة إلكترونية</option><option value="offset" @selected(old('method')==='offset')>مقاصة من عهدة المزوّد</option></select></label>
<label data-payment-account-wrap>حساب المحل<select name="account_id" data-payment-account><option value="">اختر الحساب</option>@foreach($accounts as $account)<option value="{{ $account->id }}" data-type="{{ $account->type }}" @selected((string)old('account_id')===(string)$account->id)>{{ $account->name }}</option>@endforeach</select></label>
<label>المبلغ <input name="amount" inputmode="decimal" required pattern="[0-9]+([.][0-9]{1,2})?" value="{{ old('amount') }}" dir="ltr"></label><label data-payment-reference-wrap>مرجع التحويل<input name="reference" maxlength="100" value="{{ old('reference') }}"></label><label>سبب العملية<textarea name="reason" required minlength="3" maxlength="500">{{ old('action')?'':old('reason') }}</textarea></label><label class="commerce-check" data-payment-confirm-wrap><input type="checkbox" name="confirmed" value="1" @checked(old('confirmed'))> <span data-payment-confirm-text>أؤكد حصول التحويل أو التسليم فعليًا</span></label><p class="commerce-notice danger" data-payment-feedback hidden role="alert"></p><button class="btn btn-success" data-payment-submit>تسجيل العملية</button></form>
@elseif(in_array($entry->status,['delivered','refused'],true) && ($balances['due_minor']>0 || $balances['held_minor']>0 || ($balances['provider_due_minor']??0)>0))
<p class="commerce-notice">توجد مبالغ أو تسويات معلّقة، لكن صلاحيات حسابك لا تتيح تسجيلها. اطلب من المالك مراجعة صلاحيات التحصيل وتسوية مزوّد التوصيل.</p>
@elseif(!in_array($entry->status,['delivered','refused'],true))
<section class="commerce-card"><h2>التحصيل غير متاح بعد</h2><p>الخطوة المطلوبة الآن: {{ match($entry->status){'new'=>'تأكيد الطلب وحجز البضاعة.','confirmed'=>'تحديد مزوّد التوصيل ثم إخراج الطلب.','dispatched'=>'تسجيل التسليم أو رفض الاستلام بعد معرفة النتيجة الفعلية.',default=>'راجع حالة الطلب الحالية.'} }}</p></section>
@endif @endcan
<h2>حركات التحصيل والتسوية</h2>@forelse($entry->payments as $payment)<p>{{ ['collect'=>'قبض من الزبون','remit'=>'توريد عهدة','provider_pay'=>'سداد أجرة المزوّد','provider_offset'=>'مقاصة أجرة المزوّد من عهدته'][$payment->kind]??'حركة تحتاج مراجعة' }} · {{ $payment->received_by==='store'?'المحل':'مزوّد التوصيل' }} · {{ ['cash'=>'نقد','bank'=>'بنك','wallet'=>'محفظة','offset'=>'مقاصة غير نقدية'][$payment->method]??'طريقة غير موثقة في السجل القديم' }} · {{ $money::format($payment->amount_minor) }}</p>@empty<p>لا توجد حركات.</p>@endforelse
</aside></div></div>
@push('scripts')<script src="{{ asset('assets/admin/js/pages/store/order-payment.js') }}" defer></script>@endpush
@endsection
