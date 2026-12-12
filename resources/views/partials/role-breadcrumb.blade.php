@php
    $breadcrumbHomeRoute = $user?->homeRoute() ?? 'home';
    $breadcrumbPage = html_entity_decode(trim($__env->yieldContent('crumb')), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    if ($breadcrumbPage === '') {
        $breadcrumbPage = trim($__env->yieldContent('heading'));
    }
    if ($breadcrumbPage === '') {
        $breadcrumbPage = trim($__env->yieldContent('title'));
    }
    if ($breadcrumbPage === '') {
        $breadcrumbPage = 'Dashboard';
    }
    $breadcrumbParent = trim($__env->yieldContent('crumb-parent'));
    $breadcrumbParentUrl = trim($__env->yieldContent('crumb-parent-url'));
@endphp
<nav class="role-breadcrumb" aria-label="Breadcrumb">
    <a class="role-breadcrumb-home" href="{{ route($breadcrumbHomeRoute) }}">Municipality of Victoria</a>
    <span class="role-breadcrumb-home-separator" aria-hidden="true">/</span>
    @if($breadcrumbParent !== '' && $breadcrumbParentUrl !== '')
        <a href="{{ $breadcrumbParentUrl }}">{{ $breadcrumbParent }}</a>
        <span aria-hidden="true">/</span>
    @endif
    <span class="role-breadcrumb-current" aria-current="page">{{ $breadcrumbPage }}</span>
</nav>
