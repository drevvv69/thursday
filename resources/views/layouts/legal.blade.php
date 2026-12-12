<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="color-scheme" content="light">
    <title>@yield('title') · Municipality of Victoria</title>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="{{ asset('css/legal.css') }}">
</head>
<body class="legal-page">
    <header class="legal-site-header">
        <a class="legal-brand" href="{{ route(auth()->user()?->homeRoute() ?? 'login') }}">
            <span class="legal-brand-mark" aria-hidden="true">V</span>
            <span>Municipality of <strong>Victoria</strong><small>Oriental Mindoro, Philippines</small></span>
        </a>
        <nav class="legal-navigation" aria-label="Legal pages">
            <a href="{{ route('terms.show') }}">Terms of Use</a>
            <a href="{{ route('privacy.show') }}">Privacy Policy</a>
            <a class="legal-nav-cta" href="{{ route('login') }}">Sign in</a>
        </nav>
    </header>
    <main class="legal-main">
        <article class="legal-card">
            <p class="legal-eyebrow">MUNICIPAL WASTE MANAGEMENT &amp; SANITATION</p>
            @yield('content')
        </article>
    </main>
    <footer class="legal-site-footer">Municipality of Victoria · Oriental Mindoro</footer>
</body>
</html>
