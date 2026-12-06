<section class="shop-product-gallery" aria-label="صور المنتج حسب اللون" data-product-gallery>
    <div class="shop-main-photos" data-gallery-stage>
        @forelse($entry->product->variants->unique('color_id') as $variant)
            @php($photos = $entry->product->images->where('color_id', $variant->color_id)->values())
            @forelse($photos as $photo)
                <figure data-color-photo="{{ $variant->color_id }}" data-gallery-photo="{{ $photo->id }}" @if(!$loop->first || !$loop->parent->first) hidden @endif>
                    <button type="button" class="shop-gallery-zoom" data-gallery-zoom-open aria-label="تكبير الصورة">
                        <img src="{{ $loop->parent->first && $loop->first ? $photo->optimized_url : $photo->thumbnail_url }}" data-optimized="{{ $photo->optimized_url }}" alt="{{ $entry->product->name }} — {{ $variant->color->name }}، صورة {{ $loop->iteration }}" width="1200" height="1200" @if(!$loop->parent->first || !$loop->first) loading="lazy" @endif decoding="async">
                    </button>
                    <figcaption>{{ $variant->color->name }} · {{ $loop->iteration }} / {{ $photos->count() }}</figcaption>
                </figure>
            @empty
                @if(!$entry->product->image_path)<figure data-color-photo="{{ $variant->color_id }}" @if(!$loop->first) hidden @endif><div class="live-placeholder">لا توجد صورة لهذا اللون بعد</div></figure>@endif
            @endforelse
            @if($entry->product->image_path)
                <figure data-color-photo="{{ $variant->color_id }}" data-gallery-photo="original-{{ $variant->color_id }}" hidden>
                    <button type="button" class="shop-gallery-zoom" data-gallery-zoom-open aria-label="تكبير الصورة الأصلية">
                        <img src="{{ Storage::disk('public')->url($entry->product->image_path) }}" alt="{{ $entry->product->name }} — الصورة الأصلية" width="1200" height="1200" loading="lazy" decoding="async">
                    </button>
                    <figcaption>الصورة الأصلية للمنتج</figcaption>
                </figure>
            @endif
        @empty
            <div class="live-placeholder">الصور تتوفر قريبًا</div>
        @endforelse
    </div>
    <div class="shop-photo-thumbs" aria-label="اختر صورة المنتج">
        @foreach($entry->product->variants->unique('color_id') as $variant)
            @foreach($entry->product->images->where('color_id', $variant->color_id) as $photo)
                <button type="button" data-gallery-image="{{ $photo->id }}" data-gallery-color="{{ $variant->color_id }}" aria-label="{{ $variant->color->name }}، صورة {{ $loop->iteration }}" aria-pressed="{{ $loop->parent->first && $loop->first ? 'true' : 'false' }}" @if(!$loop->parent->first) hidden @endif>
                    <img src="{{ $photo->thumbnail_url }}" alt="" width="80" height="80" loading="lazy">
                </button>
            @endforeach
            @if($entry->product->image_path)
                <button type="button" data-gallery-image="original-{{ $variant->color_id }}" data-gallery-color="{{ $variant->color_id }}" aria-label="{{ $variant->color->name }}، الصورة الأصلية" aria-pressed="false" @if(!$loop->first) hidden @endif>
                    <img src="{{ Storage::disk('public')->url($entry->product->image_path) }}" alt="" width="80" height="80" loading="lazy">
                </button>
            @endif
        @endforeach
    </div>
    <p class="shop-gallery-hint">اسحب الصورة للتنقل، واضغط عليها للتكبير.</p>
    <dialog class="shop-gallery-dialog" data-gallery-dialog aria-label="الصورة المكبرة">
        <button type="button" data-gallery-close aria-label="إغلاق الصورة المكبرة">×</button>
        <button type="button" data-gallery-prev aria-label="الصورة السابقة">‹</button>
        <img data-gallery-large alt="" width="1200" height="1200">
        <button type="button" data-gallery-next aria-label="الصورة التالية">›</button>
    </dialog>
</section>
