<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>@yield('title') – Municipality of Victoria</title>
<script src="{{ asset('js/theme.js') }}"></script>
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;800&display=swap" rel="stylesheet">
<link rel="stylesheet" href="{{ asset('css/citizen.css') }}">
<link rel="stylesheet" href="{{ asset('css/base.css') }}">
<link rel="stylesheet" href="{{ asset('css/legal.css') }}">
<link rel="stylesheet" href="{{ asset('css/role-sidebar.css') }}">
<link rel="stylesheet" href="{{ asset('css/portal-mobile.css') }}">
@stack('head')
<link rel="stylesheet" href="{{ asset('css/ux-system.css') }}">
@include('partials.role-sidebar-state')
<script src="{{ asset('js/ui.js') }}" defer></script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js" integrity="sha384-YvpcrYf0tY3lHB60NNkmXc5s9fDVZLESaAA55NDzOxhy9GkcIdslK1eN7N6jIeHz" crossorigin="anonymous" defer></script>
<script src="{{ asset('js/role-sidebar.js') }}" defer></script>
</head>
@php
    $u = auth()->user();
    $isSuspendedCitizen = $u?->role === 'citizen' && $u->status === \App\Models\User::STATUS_SUSPENDED;
    $isGuestTrackingPage = request()->routeIs('guest.track', 'guest.track-concern');
@endphp
<body class="citizen-portal{{ $isSuspendedCitizen ? ' citizen-portal--suspended' : '' }}">
<a class="skip-link" href="#main-content">Skip to main content</a>
<div class="role-app" data-role-app>
  @unless($isSuspendedCitizen)
    @include('partials.role-sidebar', ['user' => $u])
  @endunless
  <div class="role-workspace{{ $isGuestTrackingPage ? ' guest-track-workspace' : '' }}">
    @unless($isSuspendedCitizen)
      <header class="role-utility-bar">
        <div class="role-header-left">
          <button class="role-menu-toggle" id="roleSidebarMobileToggle" type="button" aria-label="Open navigation" aria-expanded="false" aria-controls="roleSidebar">☰</button>
          @include('partials.role-breadcrumb', ['user' => $u])
        </div>
        <div class="topbar-actions">
          @auth
          @include('partials.notification-menu')
          @include('partials.account-menu', ['accountUser' => $u, 'accountMenuClass' => 'mobile-account-menu-hidden'])
          @else
          <a class="btn primary role-guest-sign-in" href="/login">Sign in</a>
          @endauth
        </div>
      </header>
    @endunless

    <div class="main-wrap{{ $isGuestTrackingPage ? ' guest-track-main-wrap' : '' }}">
      <main class="main role-main" id="main-content">
        <div class="role-main-inner @yield('main-container-class')">
          @if(trim($__env->yieldContent('back-url')) !== '')
            <x-back-link :href="trim($__env->yieldContent('back-url'))" :label="trim($__env->yieldContent('back-label')) ?: 'Back'" class="role-page-back" />
          @endif
          @yield('content')
        </div>
      </main>
    </div>
    @include('partials.system-footer', ['footerClass' => 'citizen-system-footer'])
  </div>
</div>
@if(session('logged_out'))
<script>
    window.history.pushState(null, '', window.location.href);
    window.addEventListener('popstate', function () {
        window.history.pushState(null, '', window.location.href);
    });
</script>
@endif
@stack('scripts')
</body>
</html>
