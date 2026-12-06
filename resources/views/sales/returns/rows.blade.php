<div class="return-toolbar" role="toolbar" aria-label="أدوات اختيار المرتجع">
    <button type="button" class="btn btn-outline btn-sm" id="return-select-all">تحديد كل القطع السليمة</button>
    <span class="sale-muted" id="return-selection-summary" aria-live="polite">لم تُحدد قطع بعد.</span>
</div>
<div class="return-items">
@foreach($invoice->items as $item)
    @php($available = $item->quantity - $item->returned_quantity)
    @php($imageUrl = $item->image_path ? \Illuminate\Support\Facades\Storage::disk('public')->url($item->image_path) : null)
    <article class="return-item" data-return-item="{{ $item->id }}" data-available="{{ $available }}">
        <div class="return-item-summary">
            <label class="return-select">
                <input type="checkbox" data-return-selected @disabled($available <= 0) aria-label="تحديد {{ $item->product_name }}">
                <span class="return-checkmark" aria-hidden="true"></span>
            </label>
            @if($imageUrl)
                <img class="return-product-image" src="{{ $imageUrl }}" alt="{{ $item->product_name }}" loading="lazy">
            @else
                <div class="return-product-placeholder" aria-hidden="true">لا صورة</div>
            @endif
            <div class="return-product-info">
                <strong>{{ $item->product_name }}</strong>
                <small>{{ $item->color_name }} / {{ $item->size_name }} · {{ $item->sku }}</small>
                <small>السعر: <b dir="ltr">{{ \App\Support\Sales\Money::format((int) $item->net_minor) }} ₪</b> · القابل للإرجاع: {{ $available }}</small>
            </div>
            <span class="return-selected-badge" data-return-badge hidden>محدد</span>
        </div>
        <div class="return-item-details" data-return-details hidden>
            <div class="return-detail-grid">
                <label>الحالة
                    <select data-return-condition aria-label="حالة {{ $item->product_name }}" disabled>
                        <option value="resellable">سليمة</option>
                        <option value="damaged">تالفة</option>
                        <option value="inspection">تحتاج فحصًا</option>
                        <option value="repair">تحتاج إصلاحًا</option>
                    </select>
                </label>
                <label>الكمية
                    <input type="number" data-return-simple-quantity min="1" max="{{ $available }}" value="1" step="1" disabled aria-label="كمية {{ $item->product_name }}">
                </label>
            </div>
            <label class="return-split-toggle sale-check"><input type="checkbox" data-return-split disabled> تقسيم الكمية بين حالات مختلفة</label>
            <div class="return-split-fields" data-return-split-fields hidden>
                @foreach(['resellable'=>'سليمة','damaged'=>'تالفة','inspection'=>'تحتاج فحصًا','repair'=>'تحتاج إصلاحًا'] as $condition => $label)
                    <label>{{ $label }}<input type="number" data-return-condition-quantity data-condition="{{ $condition }}" min="0" max="{{ $available }}" value="0" step="1" disabled></label>
                @endforeach
            </div>
            <details class="return-advanced">
                <summary>تفاصيل إضافية</summary>
                <div class="return-detail-grid">
                    <label data-return-damage-fields hidden>سبب التلف أو الفحص
                        <input data-return-damage-reason maxlength="500" disabled>
                    </label>
                    <label data-return-damage-fields hidden>ملاحظات
                        <textarea data-return-condition-notes maxlength="2000" rows="2" disabled></textarea>
                    </label>
                    @if($canReviewCost ?? false)
                        <label data-return-recoverable-field hidden>القيمة القابلة للاسترداد للتالف ₪
                            <input data-return-recoverable data-validation-field inputmode="decimal" dir="ltr" value="" placeholder="اختياري — الحد الأقصى يوضحه النظام" disabled>
                            <small>اتركه فارغًا لتقييم القيمة لاحقًا من إدارة التالف.</small>
                        </label>
                    @else
                        <p data-return-recoverable-field hidden class="sale-muted">سيُحفظ التالف بالتكلفة التاريخية، ويُستكمل تقييم قيمته من إدارة التالف.</p>
                    @endif
                </div>
            </details>
        </div>
    </article>
@endforeach
</div>
