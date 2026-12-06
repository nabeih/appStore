@extends('layouts.app')
@section('title', 'كشف حساب المورد')
@push('styles')
    <link rel="stylesheet" href="{{ asset('assets/admin/css/pages/purchases/invoices.css') }}">
@endpush
@section('content')
    <div class="screen active trade-page">
        <header class="trade-heading">
            <div><a href="{{ route('suppliers.index') }}">الموردون</a>
                <h1 class="section-title">{{ $supplier->name }}</h1>
                <p class="section-subtitle">{{ $supplier->trashed() ? 'مورد مؤرشف — السجل محفوظ' : 'كشف حساب المورد' }}</p>
            </div><button type="button" class="btn btn-outline" data-print>طباعة الكشف</button>
        </header>
        @if (session('success'))
            <p class="trade-success" role="status">{{ session('success') }}</p>
            @endif @if ($errors->any())
                <p class="trade-errors" role="alert">{{ $errors->first() }}</p>
            @endif
            @include('suppliers.partials.debts')
            @include('finance.independent-debts.list', [
                'party' => $supplier,
                'partyType' => 'supplier',
                'createDebtUrl' => route('suppliers.independent-debts.create', $supplier),
            ])
            @can('finance.view')
                <p><a class="btn btn-outline" href="{{ route('finance.suppliers.show', $supplier) }}">مطابقة كشف المورد بالدفتر
                        الموحد</a></p>
            @endcan
            <div class="trade-totals">
                <div class="card"><small>المشتريات المعتمدة ₪</small><strong>{{ $purchases }}</strong></div>
                <div class="card"><small>إجمالي المسدد ₪</small><strong>{{ $paid }}</strong></div>
                <div class="card"><small>المستحق للمورد ₪</small><strong><x-money-flow
    :amount="\App\Support\Sales\Money::minor($balance)"
    direction="out"
    label="مبلغ مستحق للمورد" /></strong></div>
            </div>
            <div class="trade-columns">
                @can('purchases.manage')
                    <aside class="card trade-panel">
                        <h2>بيانات المورد</h2>
                        @if ($supplier->trashed())
                            <p>{{ $supplier->phone1 }}<br>{{ $supplier->address }}</p>
                            <form action="{{ route('suppliers.restore', $supplier) }}" method="post">@csrf<button
                                class="btn btn-primary" type="submit">استعادة المورد</button></form>@else<form
                                method="post" action="{{ route('suppliers.update', $supplier) }}">@csrf @method('PUT')
                                @include('suppliers.partials.fields')<button class="btn btn-primary" type="submit">حفظ البيانات</button>
                            </form>
                            <form class="trade-archive" method="post" action="{{ route('suppliers.archive', $supplier) }}">
                                @csrf @method('DELETE')<p class="trade-muted">الأرشفة تحفظ السجل وتتاح بعد سداد جميع المستحقات.
                                </p><button class="btn btn-outline" type="submit">أرشفة المورد</button></form>
                        @endif
                    </aside>
                @endcan
                <div data-search-region="supplier-history">
                    <p class="module-search-help">المجاميع لكامل السجل المسموح؛ البحث يصفّي الجداول فقط.</p>
                    <section class="card">
                        <div class="trade-panel">
                            <h2>فواتير المورد</h2>
                            <form method="get" class="module-search-form" data-module-search><label>بحث في الفواتير<input
                                        name="invoices_q" type="search" value="{{ $filters['invoices_q'] ?? '' }}"
                                        maxlength="100" placeholder="الرقم أو المنتج أو SKU"></label><button
                                    class="btn btn-outline">بحث</button><button class="btn btn-outline" type="button"
                                    data-search-clear>مسح البحث</button></form>
                        </div>
                        <div class="table-responsive">
                            <table>
                                <thead>
                                    <tr>
                                        <th>الرقم</th>
                                        <th>التاريخ</th>
                                        <th>الحالة</th>
                                        <th>الإجمالي ₪</th>
                                        <th>المتبقي ₪</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @forelse($entries as $entry)
                                        <tr>
                                            <td><a
                                                    href="{{ route('purchases.invoices.show', $entry) }}">{{ $entry->number }}</a>
                                            </td>
                                            <td>{{ $entry->invoice_date->format('Y/m/d') }}</td>
                                            <td>{{ ['draft' => 'مسودة', 'approved' => 'معتمدة', 'cancelled' => 'ملغاة'][$entry->status] }}
                                            </td>
                                            <td>{{ $entry->total_amount }}</td>
                                            <td>{{ $entry->status === 'approved' ? $entry->remaining_amount : '—' }}</td>
                                    </tr>@empty<tr>
                                            <td colspan="5" class="trade-empty">لا توجد فواتير.</td>
                                        </tr>
                                    @endforelse
                                </tbody>
                            </table>
                        </div>@include('purchases.invoices.partials.pagination')
                    </section>
                    <section class="card trade-spaced">
                        <div class="trade-panel">
                            <h2>الدفعات المسجلة</h2>
                            <form method="get" class="module-search-form" data-module-search
                                data-page-key="payments_page"><label>بحث في الدفعات<input name="payments_q" type="search"
                                        value="{{ $filters['payments_q'] ?? '' }}" maxlength="100"
                                        placeholder="مرجع الدفعة أو رقم الفاتورة"></label><label>من تاريخ<input
                                        name="from" type="date"
                                        value="{{ $filters['from'] ?? '' }}"></label><label>إلى تاريخ<input name="to"
                                        type="date" value="{{ $filters['to'] ?? '' }}"></label><button
                                    class="btn btn-outline">بحث</button><button class="btn btn-outline" type="button"
                                    data-search-clear>مسح البحث</button></form>
                        </div>
                        <div class="table-responsive">
                            <table>
                                <thead>
                                    <tr>
                                        <th>التاريخ</th>
                                        <th>الفاتورة</th>
                                        <th>المبلغ ₪</th>
                                        <th>الطريقة</th>
                                        <th>المرجع</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @forelse($payments as $payment)
                                        <tr id="supplier-payment-{{ $payment->id }}">
                                            <td>{{ $payment->payment_date->format('Y/m/d') }}</td>
                                            <td>
                                                @if ($payment->supplier_debt_settlement_id)
                                                    <a
                                                    href="{{ route('suppliers.debts.show', $payment->supplier_debt_settlement_id) }}">{{ $payment->settlement?->number }}</a>@else<a
                                                        href="{{ route('purchases.invoices.show', $payment->purchase_invoice_id) }}">{{ $payment->invoice?->number }}</a>
                                                @endif
                                            </td>
                                            <td>{{ $payment->amount }}
                                                {{ $payment->status === 'reversed' ? '(معكوس)' : '' }}</td>
                                            <td>{{ $methods[$payment->method] }}</td>
                                            <td>{{ $payment->reference ?? '—' }}</td>
                                    </tr>@empty<tr>
                                            <td colspan="5" class="trade-empty">لا توجد دفعات.</td>
                                        </tr>
                                    @endforelse
                                </tbody>
                            </table>
                        </div>@include('purchases.invoices.partials.pagination', ['entries' => $payments])
                    </section>
                </div>
            </div>
    </div>
@endsection
@push('scripts')
    <script src="{{ asset('assets/admin/js/pages/purchases/document.js') }}" defer></script>
@endpush
