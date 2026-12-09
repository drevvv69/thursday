{{-- Shared frame for admin pages. --}}
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'Administration') · Municipality of Victoria</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <script src="{{ asset('js/theme.js') }}"></script>
    <link rel="stylesheet" href="{{ asset('css/admin.css') }}">
    <link rel="stylesheet" href="{{ asset('css/base.css') }}">
    <link rel="stylesheet" href="{{ asset('css/legal.css') }}">
    <link rel="stylesheet" href="{{ asset('css/role-sidebar.css') }}">
    @stack('head')
    @include('partials.role-sidebar-state')
    <script src="{{ asset('js/ui.js') }}" defer></script>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js" integrity="sha384-YvpcrYf0tY3lHB60NNkmXc5s9fDVZLESaAA55NDzOxhy9GkcIdslK1eN7N6jIeHz" crossorigin="anonymous" defer></script>
    <script src="{{ asset('js/role-sidebar.js') }}" defer></script>
</head>
<body>
<a class="skip-link" href="#main-content">Skip to main content</a>
@php($u = auth()->user())
<div class="role-app" data-role-app>
    @include('partials.role-sidebar', ['user' => $u])
    <div class="role-workspace">
        <header class="role-utility-bar admin-utility-bar">
            <div class="role-header-left">
                <button class="role-menu-toggle" id="roleSidebarMobileToggle" type="button" aria-label="Open navigation" aria-expanded="false" aria-controls="roleSidebar">☰</button>
                @include('partials.role-breadcrumb', ['user' => $u])
            </div>
            <div class="topbar-actions">
                @include('partials.notification-menu')
                @include('partials.account-menu', ['accountUser' => $u])
            </div>
        </header>

        <main class="main role-main admin-main{{ request()->routeIs('admin.dashboard') ? ' admin-dashboard-main' : '' }}" id="main-content">
            @if(trim($__env->yieldContent('back-url')) !== '')
                <x-back-link :href="trim($__env->yieldContent('back-url'))" :label="trim($__env->yieldContent('back-label')) ?: 'Back'" class="role-page-back" />
            @endif
            @unless(request()->routeIs('account.settings'))
                <div class="page-heading-row">
                    <div class="page-heading-copy">
                        <h1>@yield('heading')</h1>
                        @if(trim($__env->yieldContent('lead')) !== '')
                            <p class="lead">@yield('lead')</p>
                        @endif
                    </div>
                    @yield('heading-actions')
                </div>
            @endunless

            @if(session('status'))
                <div class="flash ok" role="status">{{ session('status') }}</div>
            @endif
            @if($errors->has('members'))
                <div class="flash err" role="alert">{{ $errors->first('members') }}</div>
            @endif

            @yield('content')
        </main>
    </div>
</div>
@stack('scripts')
</body>
</html>
