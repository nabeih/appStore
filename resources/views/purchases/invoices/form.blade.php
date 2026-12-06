@extends('layouts.app')
@section('title', $invoice ? 'تعديل مسودة شراء' : 'فاتورة شراء جديدة')
@push('styles')
    <link rel="stylesheet" href="{{ asset('assets/admin/css/pages/purchases/invoices.css') }}">
@endpush
@section('content')
    <x-catalog.color-image-assets />
    <div class="screen active trade-page" id="purchase-editor">
        <header class="trade-heading">
            <div><a href="{{ route('purchases.invoices.index') }}">فواتير الشراء</a>
                <h1 class="section-title">{{ $invoice ? 'تعديل ' . $invoice->number : 'فاتورة شراء جديدة' }}</h1>
                <p class="section-subtitle">احفظ المسودة ثم راجعها واعتمدها لاستلام البضاعة.</p>
            </div><span class="trade-status draft">مسودة</span>
        </header>
        <noscript>
            <p class="trade-errors">فعّل JavaScript لإدخال أصناف الفاتورة وحسابها.</p>
        </noscript>
        <div class="trade-errors" id="purchase-errors" role="alert" tabindex="-1" hidden></div>
        <form id="purchase-form"
            action="{{ $invoice ? route('purchases.invoices.update', $invoice) : route('purchases.invoices.store') }}"
            method="post">@csrf
            <section class="card trade-panel">
                <h2>1. بيانات الفاتورة</h2>
                <div class="trade-grid">
                    <div class="trade-supplier-field">
                        <div class="trade-field-heading"><label for="supplier-search">المورد</label><button type="button"
                                class="btn btn-outline" id="add-supplier">+ مورد جديد</button></div>
                        <div class="trade-search"><input data-validation-field="supplier_id" id="supplier-search"
                                autocomplete="off" maxlength="100" placeholder="ابحث بالاسم أو الهاتف"
                                value="{{ $state['supplier_name'] }}" required><span id="supplier-results"
                                class="trade-results" hidden></span></div><small id="supplier-selection"
                            class="trade-muted">{{ $state['supplier_id'] ? 'تم اختيار المورد' : 'اختر موردًا من نتائج البحث' }}</small>
                    </div><label>الفرع<select data-validation-field="branch_id" id="purchase-branch" required>
                            @foreach ($branches as $branch)
                                <option value="{{ $branch->id }}" @selected($state['branch_id'] === $branch->id)
                                    @disabled(!$branch->is_active)>
                                    {{ $branch->name }}{{ !$branch->is_active ? ' (غير فعال)' : '' }}</option>
                            @endforeach
                        </select>
                    </label><label>تاريخ الفاتورة<input data-validation-field="invoice_date" type="date"
                            id="purchase-date" value="{{ $state['invoice_date'] }}" max="{{ now()->toDateString() }}"
                            required></label><label class="trade-full">رقم فاتورة المورد (اختياري)<input
                            data-validation-field="supplier_invoice_number" id="supplier-invoice-number" maxlength="100"
                            value="{{ $state['supplier_invoice_number'] }}"></label>
                </div>
            </section>
            <section class="card trade-panel trade-spaced">
                <header class="trade-heading">
                    <h2>2. أصناف الفاتورة</h2>
                    @can('inventory.manage_catalog')
                        <button type="button" class="btn btn-outline" id="add-product">+ منتج جديد</button>
                    @endcan
                </header>
                <div class="trade-search"><label for="product-search">البحث بالاسم أو الكود / الباركود</label><input
                        id="product-search" type="search" autocomplete="off" maxlength="100"
                        placeholder="ابحث واختر اللون والمقاس...">
                    <div id="product-results" class="trade-results" hidden></div>
                </div>
                <p class="trade-muted">اختر المنتج لعرض ألوانه ومقاساته، أو أضف تركيبات جديدة للمنتج نفسه. تعريف الأصناف
                    وحفظ المسودة لا يزيدان المخزون؛ الاستلام عند اعتماد الفاتورة فقط.</p>
                <p id="purchase-line-notice" class="purchase-line-notice" role="status" hidden></p>
                <div class="table-responsive">
                    <table class="purchase-lines" role="table" aria-label="أصناف فاتورة الشراء">
                        <thead>
                            <tr>
                                <th>الصنف</th>
                                <th>اللون / المقاس</th>
                                <th>الكمية</th>
                                <th>تكلفة الوحدة ₪</th>
                                <th>المجموع ₪</th>
                                <th></th>
                            </tr>
                        </thead>
                        <tbody id="purchase-rows"></tbody>
                    </table>
                </div>
                <section id="purchase-color-images-section" hidden>
                    <h3 class="os-lines-title">صور ألوان المنتجات</h3>
                    <p class="color-images-help">صورة واحدة لكل منتج ولون، مشتركة بين مقاساته. تُحفظ الصور في دليل المنتجات
                        عند رفعها.</p>
                    <div id="purchase-color-images" class="color-images-grid"></div>
                </section>
            </section>
            <section class="card trade-panel trade-spaced">
                <h2>ملخص الفاتورة والسداد</h2>
                <div class="trade-grid"><label>الدفعة عند الاعتماد بتاريخ اليوم ₪<input
                            data-validation-field="initial_payment" id="initial-payment" type="text" inputmode="decimal"
                            value="{{ $state['initial_payment'] }}" required></label><label>حساب الدفع الفعلي<select
                            data-validation-field="payment_details.account_id" id="payment-account">
                            <option value="">اختر عند وجود دفعة</option>
                            @foreach ($accounts as $account)
                                <option value="{{ $account->id }}" data-branch="{{ $account->branch_id }}"
                                    @selected(($state['payment_details']['account_id'] ?? '') == $account->id)>{{ $account->name }}</option>
                            @endforeach
                        </select>
                    </label><label><input data-validation-field="payment_details.confirmed" id="payment-confirmed"
                            type="checkbox" @checked($state['payment_details']['confirmed'] ?? false)> أؤكد التحويل في البنك أو المحفظة</label><label
                        hidden>طريقة الدفع<select data-validation-field="payment_method" id="payment-method">
                            @foreach ($methods as $key => $label)
                                <option value="{{ $key }}" @selected($state['payment_method'] === $key)>{{ $label }}
                                </option>
                            @endforeach
                        </select>
                    </label></div>
                <p class="trade-muted">أدخل صفرًا للشراء الآجل. يمكن تسديد المتبقي لاحقًا من صفحة الفاتورة.</p>
                <label>ملاحظات
                    <textarea data-validation-field="notes" id="purchase-notes" maxlength="2000" rows="2">{{ $state['notes'] }}</textarea>
                </label>
                <div class="trade-summary" aria-live="polite"><span>المنتجات: <strong
                            id="preview-products">0</strong></span><span>القطع: <strong
                            id="preview-quantity">—</strong></span><span>الإجمالي: <strong id="preview-total">—</strong>
                        ₪</span><span>المدفوع عند الاعتماد: <strong id="preview-paid">—</strong> ₪</span><span>المتبقي:
                        <strong id="preview-remaining">—</strong> ₪</span><small id="preview-status">أضف الأصناف لحساب
                        الإجمالي.</small></div>
                <footer class="trade-actions purchase-save-actions"><button type="submit" class="btn btn-primary"
                        id="save-purchase">حفظ ومراجعة المسودة</button><a class="btn btn-outline"
                        href="{{ route('purchases.invoices.index') }}">رجوع</a></footer>
            </section>
        </form>
        <dialog id="purchase-variants-dialog" class="trade-dialog purchase-variants-dialog"
            aria-labelledby="purchase-variants-title">
            <form id="purchase-variants-form">
                <header>
                    <div>
                        <h2 id="purchase-variants-title">ألوان ومقاسات المنتج</h2>
                        <p class="trade-muted" id="purchase-variants-code"></p>
                    </div><button type="button" data-close-dialog aria-label="إغلاق">✕</button>
                </header>
                <div class="trade-panel">
                    <p class="trade-muted">اختر التركيبات المطلوبة وحدد كمية وتكلفة كل سطر. التركيبة الواحدة تظهر مرة واحدة
                        في الفاتورة.</p>
                    <p id="purchase-variants-error" class="trade-errors" role="alert" hidden></p>
                   <div class="trade-grid purchase-bulk-fields"
     data-purchase-bulk="variants">

    <label>
        كمية لكل تركيبة محددة
        <input data-bulk-field="quantity"
               type="number" min="1" step="1"
               placeholder="اتركه فارغًا لعدم التغيير">
    </label>

    <label>
        تكلفة الوحدة لكل تركيبة ₪
        <input data-bulk-field="unit_cost"
               type="text" inputmode="decimal"
               placeholder="اتركه فارغًا لعدم التغيير">
    </label>

    <button type="button"
            class="btn btn-outline"
            data-apply-bulk>
        تطبيق على التركيبات المحددة
    </button>

</div>
                    <div class="table-responsive">
                        <table class="purchase-lines">
                            <thead>
                                <tr>
                                    <th>اختيار</th>
                                    <th>اللون / المقاس</th>
                                    <th>SKU</th>
                                    <th>الكمية</th>
                                    <th>تكلفة الوحدة ₪</th>
                                </tr>
                            </thead>
                            <tbody id="purchase-variants-rows"></tbody>
                        </table>
                    </div>
                </div>
                <footer><button type="submit" class="btn btn-primary" id="purchase-add-variants" disabled>إضافة المحدد
                        للفاتورة</button>
                    @can('inventory.manage_catalog')
                        <button type="button" class="btn btn-outline" id="purchase-extend-product" disabled>+ إضافة لون أو
                            مقاس لهذا المنتج</button>
                    @endcan
                    <button type="button" class="btn btn-outline" data-close-dialog>
                        إلغاء</button>
                </footer>
            </form>
        </dialog>
        <dialog id="supplier-dialog" class="trade-dialog">
            <form method="post" id="quick-supplier-form" action="{{ route('suppliers.store') }}">
                <header>
                    <h2>مورد جديد</h2><button type="button" data-close-dialog aria-label="إغلاق">✕</button>
                </header>
                <div class="trade-errors" data-dialog-errors role="alert" hidden></div>
                <div class="trade-panel">@include('suppliers.partials.fields', ['supplier' => null])</div>
                <footer><button type="submit" class="btn btn-primary">حفظ واختيار المورد</button><button type="button"
                        class="btn btn-outline" data-close-dialog>إلغاء</button></footer>
            </form>
        </dialog>
        <dialog id="product-dialog" class="trade-dialog">
            <form id="quick-product-form">
                <header>
                    <h2 id="product-dialog-title">منتج جديد</h2><button type="button" data-close-dialog
                        aria-label="إغلاق">✕</button>
                </header>
                <div class="trade-errors" data-dialog-errors role="alert" hidden></div>
                <div class="trade-panel">
                    <div class="trade-grid"><label class="trade-full">اسم المنتج<input data-validation-field="name"
                                id="new-product-name" maxlength="200" required></label><label>الكود (اختياري)<input
                                data-validation-field="code" id="new-product-code" maxlength="50" dir="ltr"
                                pattern="[A-Za-z0-9_-]+"><small>يُولّد تلقائيًا عند تركه
                                فارغًا.</small></label><label>التصنيف<select data-validation-field="category_id"
                                id="new-product-category" required></select></label><label class="trade-full">سعر البيع
                            للأصناف الجديدة ₪<input data-validation-field="selling_price" id="new-product-price"
                                type="text" inputmode="decimal" value="0.00" required></label>
                        @if (\App\Support\Access\AccessPermissions::canManageMinimumPrices(auth()->user()))
                            <label>الحد الأدنى للأصناف الجديدة ₪<input data-validation-field="minimum_selling_price"
                                    id="new-product-minimum" type="text" inputmode="decimal"
                                    placeholder="اختياري"></label>
                        @endif
                        <label>الألوان <button type="button" class="purchase-inline-link" data-add-attribute="color">+
                                تعريف لون</button><select data-validation-field="colors.*" id="new-product-colors"
                                multiple size="5" required></select></label><label>المقاسات <button type="button"
                                class="purchase-inline-link" data-add-attribute="size">+ تعريف مقاس</button><select
                                data-validation-field="sizes.*" id="new-product-sizes" multiple size="5"
                                required></select></label>
                    </div>
                    <section data-validation-scope id="purchase-attribute-editor" class="purchase-attribute-editor"
                        hidden>
                        <h3 id="purchase-attribute-title"></h3>
                        <div class="trade-grid"><label>الاسم<input data-validation-field="name"
                                    id="purchase-attribute-name" maxlength="100"></label><label>الكود<input
                                    data-validation-field="code" id="purchase-attribute-code" dir="ltr"
                                    maxlength="20" placeholder="BLK / M"></label><label
                                id="purchase-attribute-hex-label">درجة اللون<input data-validation-field="hex_code"
                                    id="purchase-attribute-hex" type="color" value="#4f46e5"></label></div><button
                            type="button" class="btn btn-outline" id="purchase-attribute-save">حفظ
                            واختيار</button><button type="button" class="btn btn-outline"
                            id="purchase-attribute-cancel">إلغاء</button>
                        <p id="purchase-attribute-error" class="trade-errors" role="alert" hidden></p>
                    </section>
                    <section class="purchase-matrix">
                        <h3>تركيبات اللون والمقاس</h3>
                        <p class="trade-muted">اختر عدة ألوان ومقاسات، ثم حدد كمية وتكلفة كل تركيبة لهذه الفاتورة. سعر
                            البيع أعلاه يخص التركيبات الجديدة فقط.</p>
                       <div class="trade-grid purchase-bulk-fields"
     data-purchase-bulk="product">

    <label>
        الكمية لكل تركيبة
        <input data-bulk-field="quantity"
               type="number" min="1" step="1"
               placeholder="اتركه فارغًا لعدم التغيير">
    </label>

    <label>
        تكلفة الوحدة ₪
        <input data-bulk-field="unit_cost"
               type="text" inputmode="decimal"
               placeholder="اتركه فارغًا لعدم التغيير">
    </label>

    <label>
        سعر البيع ₪
        <input data-bulk-field="selling_price"
               type="text" inputmode="decimal"
               placeholder="للأصناف الجديدة فقط">
    </label>

    @if(\App\Support\Access\AccessPermissions::canManageMinimumPrices(auth()->user()))
        <label>
            الحد الأدنى لسعر البيع ₪
            <input data-bulk-field="minimum_selling_price"
                   type="text" inputmode="decimal"
                   placeholder="اختياري">
        </label>
    @endif

    <button type="button"
            class="btn btn-outline"
            data-apply-bulk>
        تطبيق على جميع التركيبات
    </button>

</div>
                        <div class="table-responsive">
                            <table class="purchase-lines">
                                <thead>
                                    <tr>
                                        <th>اللون / المقاس</th>
                                        <th>الحالة</th>
                                        <th>الكمية</th>
                                        <th>تكلفة الوحدة ₪</th>
                                    </tr>
                                </thead>
                                <tbody id="new-product-combinations"></tbody>
                            </table>
                        </div>
                    </section>
                    <section id="new-product-images-section" hidden>
                        <h3 class="os-lines-title">صور الألوان</h3>
                        <div id="new-product-images" class="color-images-grid"></div>
                        <p class="color-images-help">اختر صورة واحدة لكل لون. تستخدمها جميع المقاسات، بحد أقصى 4 ميجابايت
                            للصورة.</p>
                    </section>
                    <p class="trade-muted">يمكن اختيار عدة ألوان ومقاسات لإنشاء مجموعاتها معًا. أسعار الأصناف الموجودة تبقى
                        كما هي.</p><a href="{{ route('catalog.attributes.index') }}" target="_blank"
                        rel="noopener">إدارة الألوان والمقاسات والتصنيفات</a>
                </div>
                <footer><button type="submit" class="btn btn-primary">حفظ وإضافة للفاتورة</button><button type="button"
                        class="btn btn-outline" data-close-dialog>إلغاء</button></footer>
            </form>
        </dialog>
    </div>
@endsection
@push('scripts')
    <script type="application/json" id="purchase-config">{!! json_encode(['state'=>$state,'saveMethod'=>$invoice ? 'PUT':'POST','previewUrl'=>route('purchases.invoices.preview'),'productsUrl'=>route('purchases.products.index'),'productStoreUrl'=>route('purchases.products.store'),'suppliersUrl'=>route('purchases.suppliers.search'),'optionsUrl'=>route('purchases.products.options'),'variantsUrl'=>route('purchases.products.variants',['product'=>'__PRODUCT__']),'colorStoreUrl'=>route('catalog.attributes.colors.store'),'sizeStoreUrl'=>route('catalog.attributes.sizes.store'),'canManageCatalog'=>auth()->user()->can('inventory.manage_catalog'),'csrf'=>csrf_token()], JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT) !!}</script>
    <script src="{{ asset('assets/admin/js/pages/purchases/editor.js') }}" defer></script>
@endpush
