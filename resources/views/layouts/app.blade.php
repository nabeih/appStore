<!DOCTYPE html>
<html lang="ar" dir="rtl">

<head>
    <meta charset="UTF-8">
    <meta name="robots" content="noindex,nofollow">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">

    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="can-manage-catalog" content="{{ auth()->user()?->can('inventory.manage_catalog') ? '1' : '0' }}">
    <title>@yield('title', 'نظام إدارة المتجر')</title>

    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.rtl.min.css" rel="stylesheet">

    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">

    <link href="https://fonts.googleapis.com/css2?family=Cairo:wght@400;600;700;800;900&display=swap" rel="stylesheet">

    <link rel="stylesheet" href="{{ asset('assets/admin/css/style.css') }}">

    <link rel="stylesheet" href="{{ asset('assets/admin/css/catalog/color-dot.css') }}">

    <link rel="stylesheet" href="{{ asset('assets/admin/css/pages/auth/session.css') }}">
    <link rel="stylesheet" href="{{ asset('assets/admin/css/navigation.css') }}">
    <link rel="stylesheet" href="{{ asset('assets/admin/css/search.css') }}">
    <link rel="stylesheet" href="{{ asset('assets/admin/css/pages/catalog/fabric-swatches.css') }}">
    <link rel="stylesheet" href="{{ asset('assets/admin/css/pages/search/products.css') }}">
    <link rel="stylesheet" href="{{ asset('assets/admin/css/pages/store/commerce.css') }}">
    @stack('styles')
    <link rel="stylesheet" href="{{ asset('assets/admin/css/mobile-documents.css') }}">
    <link rel="stylesheet" href="{{ asset('assets/admin/css/guidance.css') }}">
    <link rel="stylesheet" href="{{ asset('assets/admin/css/date-picker.css') }}">
    <x-validation-feedback />
</head>

<body class="laravel-admin">

    <div id="appScreen">


        <div class="sidebar-overlay" id="sidebarOverlay"></div>

        @if(request()->routeIs('store.admin.*'))
            @include('store.admin.sidebar')
        @else
            @include('partials.sidebar')
        @endif

        <main class="main-content">

            @include('partials.topbar')

            @include('guidance.widget')

            @yield('content')

        </main>
    </div>

    @include('search.partials.scanner')
    @include('search.partials.visual-scanner')
    <div class="toast-container" id="toastContainer"></div>

    <script src="{{ asset('assets/admin/js/pages/auth/session.js') }}" defer></script>
    <script src="{{ asset('assets/admin/js/layout.js') }}" defer></script>
    <script src="{{ asset('assets/admin/js/guidance.js') }}" defer></script>
    <script src="{{ asset('assets/admin/js/navigation.js') }}" defer></script>
    <script src="{{ asset('assets/admin/js/search.js') }}" defer></script>
    <script src="{{ asset('assets/admin/js/pages/catalog/fabric-swatches.js') }}" defer></script>
    <script src="{{ asset('assets/admin/js/pages/search/recognition.js') }}" defer></script>
    <script src="{{ asset('assets/admin/js/pages/search/products.js') }}" defer></script>
    <script src="{{ asset('assets/admin/js/pages/search/visual.js') }}" defer></script>
    <script src="{{ asset('assets/admin/js/pages/store/alerts.js') }}" defer></script>
    <script src="{{ asset('assets/admin/js/date-picker.js') }}" defer></script>
    @stack('scripts')
</body>

</html>
