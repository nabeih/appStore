@php($canManageOrder=auth()->user()->can('store.orders.manage'))
<button type="button" class="btn btn-primary btn-sm" data-order-quick="quick-order-{{ $entry->id }}" data-src="{{ route($routePrefix.'show',['order'=>$entry->id,'quick'=>1]) }}" title="فتح الإجراء التالي دون مغادرة القائمة">{{ ! $canManageOrder ? 'عرض الطلب' : match($entry->status){'new'=>'تأكيد الطلب','confirmed'=>'إرسال للتوصيل','dispatched'=>'إتمام الطلب','delivered','refused'=>(auth()->user()->can('sales.collect')||auth()->user()->can('store.courier_settle')?'القبض والتسوية':'مراجعة الطلب'),default=>'مراجعة الطلب'} }}</button>
<dialog id="quick-order-{{ $entry->id }}" class="store-order-quick-dialog" aria-label="إجراءات الطلب WEB-{{ $entry->id }}">
    <header><strong>الطلب WEB-{{ $entry->id }}</strong><button type="button" class="btn btn-outline" data-order-quick-close aria-label="إغلاق">×</button></header>
    <iframe title="إجراءات الطلب WEB-{{ $entry->id }}" loading="lazy"></iframe>
</dialog>
