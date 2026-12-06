<section class="card product-gallery-manager" data-gallery-manager
    data-list-url="{{ route('catalog.product-images.index', $product) }}"
    data-upload-url="{{ route('catalog.product-images.store', $product) }}"
    data-image-base="{{ url('catalog/products/'.$product->id.'/color-images') }}">
    <h2>صور المنتج حسب اللون</h2>
    <p class="sale-muted">أضف عدة صور للون الواحد. تظهر الصورة الرئيسية في قوائم المتجر والكاشير، ويمكن تغيير الترتيب دون المساس بالصور الأخرى.</p>
    <form data-gallery-upload>
        <label>اللون
            <select name="color_id" required>
                @foreach($product->variants->unique('color_id') as $variant)
                    <option value="{{ $variant->color_id }}">{{ $variant->color->name }}</option>
                @endforeach
            </select>
        </label>
        <label>الصور الجديدة
            <input type="file" name="images" accept="image/jpeg,image/png,image/webp" multiple required>
        </label>
        <div data-gallery-preview class="product-gallery-preview" aria-live="polite"></div>
        <button class="btn btn-primary" type="submit">رفع الصور</button>
    </form>
    <p data-gallery-feedback role="status" aria-live="polite"></p>
    <div data-gallery-list class="product-gallery-list"></div>
</section>
