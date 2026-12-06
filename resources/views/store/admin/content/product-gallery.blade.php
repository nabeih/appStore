<section class="commerce-card store-listing-gallery" data-store-gallery
    data-route-template="{{ route('catalog.product-images.index', ['product' => '__PRODUCT__']) }}"
    data-upload-template="{{ route('catalog.product-images.store', ['product' => '__PRODUCT__']) }}"
    data-image-label="{{ $product?->name ?? 'المنتج' }}">
    <h2>صور المنتج على الموقع</h2>
    <p class="commerce-muted">الصورة الأصلية محفوظة للمخزون والكاشير. أضف صور العرض الإلكتروني حسب اللون؛ تُحسّن الصور عند رفعها ولا تستبدل الصور السابقة.</p>
    <div data-store-gallery-original class="store-listing-original">
        @if($product?->image_path)
            <figure><img src="{{ Storage::disk('public')->url($product->image_path) }}" alt="الصورة الأصلية للمنتج"><figcaption>الصورة الأصلية للمنتج</figcaption></figure>
        @else
            <p class="commerce-muted">لا توجد صورة أصلية محفوظة لهذا المنتج.</p>
        @endif
    </div>
    <div data-store-gallery-controls @if(!$product) hidden @endif>
        <label class="store-gallery-color-label">صور اللون
            <select data-store-gallery-color class="store-gallery-color-state" aria-hidden="true" tabindex="-1">
                @foreach($product?->variants?->unique('color_id') ?? [] as $variant)
                    <option value="{{ $variant->color_id }}" data-hex="{{ $variant->color?->display_hex ?? '#94a3b8' }}">{{ $variant->color?->name }}</option>
                @endforeach
            </select>
        </label>
        <div data-store-gallery-colors class="store-gallery-colors" role="group" aria-label="اختر لون الصور"></div>
        <label class="store-gallery-dropzone" data-store-gallery-dropzone>
            <input type="file" data-store-gallery-files accept="image/jpeg,image/png,image/webp" multiple aria-describedby="store-gallery-help">
            <span class="store-gallery-drop-icon" aria-hidden="true">＋</span>
            <strong>اسحب الصور إلى هنا أو اخترها من جهازك</strong>
            <small id="store-gallery-help">يمكنك رفع عدة صور للون المحدد. الصور السابقة تبقى محفوظة.</small>
        </label>
        <div data-store-gallery-preview class="product-gallery-preview" aria-live="polite"></div>
        <div class="store-gallery-upload-row">
            <button class="btn btn-primary" type="button" data-store-gallery-upload disabled>رفع الصور المحددة</button>
            <progress data-store-gallery-progress max="100" value="0" hidden aria-label="تقدم رفع الصور"></progress>
            <span data-store-gallery-progress-label aria-live="polite"></span>
        </div>
        <p data-store-gallery-feedback role="status" aria-live="polite"></p>
        <div data-store-gallery-list class="product-gallery-grid"></div>
    </div>
    <p data-store-gallery-empty class="commerce-muted" @if($product) hidden @endif>اختر منتجًا من المخزون لعرض صورته وألوانه وإدارة صور الموقع.</p>
    <dialog class="store-gallery-viewer" data-store-gallery-viewer aria-label="تكبير صورة المنتج">
        <button type="button" class="store-gallery-viewer-close" data-store-gallery-viewer-close aria-label="إغلاق الصورة المكبرة">×</button>
        <img data-store-gallery-viewer-image alt="صورة المنتج المكبرة">
    </dialog>
</section>
