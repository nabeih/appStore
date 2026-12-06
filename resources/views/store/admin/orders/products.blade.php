<section class="commerce-card" aria-label="صور أصناف الطلب">
    <h2>القطع المطلوبة</h2>
    <div class="store-order-products">
        @foreach($entry->items as $item)
            @php($photo = $item->variant?->product?->images?->firstWhere('color_id', $item->variant?->color_id))
            <article>
                @if($photo)<img src="{{ $photo->thumbnail_url }}" alt="" width="72" height="82" loading="lazy">@endif
                <div><strong>{{ $item->product_name }}</strong><p>{{ $item->color_name }} / {{ $item->size_name }} · {{ $item->quantity }} قطعة</p></div>
            </article>
        @endforeach
    </div>
</section>
