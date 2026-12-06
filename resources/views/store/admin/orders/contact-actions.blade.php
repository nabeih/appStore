@php
    $phone = preg_replace('/[\s().-]+/u', '', (string) $entry->phone);
    $validTel = preg_match('/^\+?[0-9]{6,15}$/', $phone) === 1;
    $international = str_starts_with($phone, '+') ? substr($phone, 1) : (str_starts_with($phone, '00') ? substr($phone, 2) : null);
    $validWhatsapp = $international !== null && preg_match('/^[1-9][0-9]{7,14}$/', $international) === 1;
    $message = ['مرحبًا '.$entry->customer_name.'،', 'معك '.($storeName ?: 'المتجر').'.', 'بخصوص الطلب WEB-'.$entry->id.' ('.$entry->status_label.').', 'الأصناف:'];
    foreach ($entry->items as $item) {
        $message[] = $item->product_name.' — '.$item->color_name.' / '.$item->size_name.' × '.$item->quantity.' — '.\App\Support\Sales\Money::format($item->net_minor).' ₪';
    }
    $message[] = 'رسوم التوصيل: '.\App\Support\Sales\Money::format($entry->delivery_minor).' ₪';
    $message[] = 'الإجمالي: '.\App\Support\Sales\Money::format((int) $entry->products_minor + (int) $entry->delivery_minor).' ₪';
@endphp
<span class="store-order-contact-actions">
    @if($validWhatsapp)<a class="btn btn-outline btn-sm" href="https://wa.me/{{ $international }}?text={{ rawurlencode(implode("\n", $message)) }}" target="_blank" rel="noopener noreferrer" title="فتح رسالة واتساب قابلة للتعديل" aria-label="مراسلة زبون الطلب WEB-{{ $entry->id }} عبر واتساب"><i class="fa-brands fa-whatsapp" aria-hidden="true"></i></a>@else<button class="btn btn-outline btn-sm" type="button" disabled title="واتساب يحتاج رقمًا دوليًا موثقًا" aria-label="واتساب غير متاح لهذا الرقم"><i class="fa-brands fa-whatsapp" aria-hidden="true"></i></button>@endif
    @if($validTel)<a class="btn btn-outline btn-sm" href="tel:{{ $phone }}" title="الاتصال بالزبون" aria-label="الاتصال بزبون الطلب WEB-{{ $entry->id }}"><i class="fa-solid fa-phone" aria-hidden="true"></i></a>@else<button class="btn btn-outline btn-sm" type="button" disabled title="رقم الهاتف غير صالح" aria-label="الاتصال غير متاح لهذا الرقم"><i class="fa-solid fa-phone" aria-hidden="true"></i></button>@endif
</span>
