<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title') · Municipality of Victoria</title>
    <script src="{{ asset('js/theme.js') }}"></script>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600&family=Plus+Jakarta+Sans:wght@600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="{{ asset('css/base.css') }}">
    <link rel="stylesheet" href="{{ asset('css/auth-split.css') }}">
    <link rel="stylesheet" href="{{ asset('css/legal.css') }}">
    @stack('styles')
    <link rel="stylesheet" href="{{ asset('css/ux-system.css') }}">
</head>
<body class="split-auth-body @yield('auth-body-class')">
<div class="split-auth-shell">
    <aside class="split-auth-aside" style="--hero-bg: url('{{ asset('images/auth-side-panel.jpg') }}')">
        <div class="split-aside-brand">
            @include('partials.seal')
            <div>
                <div class="split-aside-title">Municipality of <span>VICTORIA</span></div>
                <div class="split-aside-sub">Oriental Mindoro, Philippines</div>
            </div>
        </div>
        <div class="split-aside-hero">
            <p class="split-aside-badge">A better way to serve Victoria</p>
            <h1 class="split-aside-heading">Municipal Waste Management and Sanitation Concern Monitoring &amp; Rule-Based Ordinance Recommendation System</h1>
            <div class="split-aside-divider" aria-hidden="true"></div>
        </div>
    </aside>

    <main class="split-auth-main">
        <div class="split-auth-container @yield('auth-card-class')">
            @yield('content')
        </div>

        <footer class="split-auth-footer">
            <a href="{{ route('privacy.show') }}" data-legal-dialog="privacy-dialog">Privacy policy</a>
            <span aria-hidden="true">•</span>
            <a href="{{ route('terms.show') }}" data-legal-dialog="terms-dialog">Terms of use</a>
            <span aria-hidden="true">•</span>
            <a href="{{ route('foi.show') }}">FOI Manual</a>
        </footer>
    </main>
</div>
@include('partials.legal-dialogs')
<script src="{{ asset('js/ui.js') }}"></script>
@stack('scripts')
</body>
</html>