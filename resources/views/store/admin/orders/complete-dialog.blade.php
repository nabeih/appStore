@if($entry->status==='dispatched' && auth()->user()->can('store.orders.manage') && $canDeliver && $accountIssues===[])
<button type="button" class="btn btn-primary" onclick="document.getElementById('complete-order-{{ $entry->id }}').showModal()">إتمام التسليم والبيع والتحصيل</button>
<dialog id="complete-order-{{ $entry->id }}" class="store-order-dialog" aria-label="إتمام الطلب WEB-{{ $entry->id }}">
<form method="POST" action="{{ route($prefix.'complete',['order'=>$entry->id]+(request()->boolean('quick')?['quick'=>1]:[])) }}" class="commerce-form" data-order-complete data-total-minor="{{ $balances['agreed_total_minor'] }}" data-fee-minor="{{ (int)($entry->delivery_snapshot['courier_delivery_minor']??0) }}">
@csrf<input type="hidden" name="workflow" value="complete"><input type="hidden" name="operation_uuid" value="{{ old('operation_uuid',(string)\Illuminate\Support\Str::uuid()) }}"><input type="hidden" name="version" value="{{ $entry->version }}">
<header><h2>إتمام التسليم والبيع والتحصيل</h2><button type="button" class="btn btn-outline" onclick="this.closest('dialog').close()" aria-label="إغلاق">×</button></header>
<p>سجّل ما حدث فعلًا عند التسليم. يمكن ترك المقبوض صفرًا وتسجيله لاحقًا.</p>
<div class="store-order-action-summary"><p><span>قيمة البضاعة</span><strong>{{ $money::format($entry->products_minor) }}</strong></p><p><span>رسوم التوصيل</span><strong>{{ $money::format($entry->delivery_minor) }}</strong></p><p><span>إجمالي الطلب</span><strong>{{ $money::format($balances['agreed_total_minor']) }}</strong></p><p><span>أجرة المندوب المستحقة</span><strong>{{ $money::format((int)($entry->delivery_snapshot['courier_delivery_minor']??0)) }}</strong></p></div>
<label>المبلغ الذي قبضه الزبون فعليًا<input name="amount" value="{{ old('amount','0.00') }}" inputmode="decimal" pattern="[0-9]+([.][0-9]{1,2})?" required dir="ltr" data-complete-amount></label>
<p class="commerce-notice" data-complete-preview aria-live="polite"></p>
<label>من استلم المال؟<select name="received_by" data-complete-receiver><option value="store" @selected(old('received_by')==='store')>المحل</option><option value="courier" @selected(old('received_by')==='courier')>مندوب التوصيل</option></select></label>
<label data-complete-method-wrap>طريقة الدفع<select name="method" data-complete-method><option value="cash">نقد</option><option value="bank">تحويل بنكي</option><option value="wallet">محفظة إلكترونية</option></select></label>
<label data-complete-account-wrap>الحساب الذي وصل إليه المال<select name="account_id" data-complete-account><option value="">اختر الحساب</option>@foreach($accounts as $account)<option value="{{ $account->id }}" data-type="{{ $account->type }}">{{ $account->name }}</option>@endforeach</select></label>
<label data-complete-reference-wrap>مرجع التحويل<input name="reference" maxlength="100" value="{{ old('reference') }}"></label>
@can('store.courier_settle') @can('finance.expenses.pay')<label class="commerce-check" data-complete-offset-wrap><input type="checkbox" name="provider_offset" value="1" @checked(old('provider_offset'))> احتفظ المندوب بأجرته فعلًا من المبلغ الذي قبضه</label>@endcan @endcan
<label data-complete-remitted-wrap>المبلغ الذي سلّمه المندوب للمحل الآن<input name="remitted_amount" value="{{ old('remitted_amount','0.00') }}" inputmode="decimal" dir="ltr" pattern="[0-9]+([.][0-9]{1,2})?"></label>
<label data-complete-remit-account-wrap>الحساب الذي استلم التوريد<select name="remit_account_id"><option value="">اختر الحساب</option>@foreach($accounts as $account)<option value="{{ $account->id }}" data-type="{{ $account->type }}">{{ $account->name }}</option>@endforeach</select></label>
<label data-complete-remit-method-wrap>طريقة التوريد<select name="remit_method"><option value="cash">نقد</option><option value="bank">بنك</option><option value="wallet">محفظة</option></select></label>
<label class="commerce-check" data-complete-confirm-wrap><input type="checkbox" name="confirmed" value="1" @checked(old('confirmed'))> أؤكد أن القبض أو التوريد أو خصم الأجرة المبيّن حدث فعلًا</label>
<label>سبب الإجراء<textarea name="reason" required minlength="3" maxlength="500">{{ old('reason') }}</textarea></label>
<p class="commerce-muted">فاتورة البيع ومصروف التوصيل يثبتان عند التسليم؛ لا يظهر مبلغ بعهدة المندوب في صندوق المحل حتى يورّده.</p>
<button class="btn btn-primary" type="submit">تأكيد التسليم والعمليات الفعلية</button>
</form></dialog>
@push('scripts')<script src="{{ asset('assets/admin/js/pages/store/order-complete.js') }}" defer></script>@endpush
@if($errors->any() && old('workflow')==='complete')@push('scripts')<script>document.addEventListener('DOMContentLoaded',()=>document.getElementById('complete-order-{{ $entry->id }}')?.showModal());</script>@endpush @endif
@endif
