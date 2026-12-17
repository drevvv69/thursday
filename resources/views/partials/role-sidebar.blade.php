@php
    $menuItems = [];

    if (! $user) {
        $menuItems = [
            ['label' => 'Overview', 'route' => 'home', 'pattern' => 'home', 'icon' => 'dashboard', 'section' => 'Portal'],
            ['label' => 'Ordinances', 'route' => 'concerns.ordinances', 'pattern' => 'concerns.ordinances', 'icon' => 'ordinances', 'section' => 'Explore'],
            ['label' => 'Track a concern', 'route' => 'guest.track', 'pattern' => 'guest.track', 'icon' => 'concerns', 'section' => 'Explore'],
        ];
    } else {
        switch ($user->role) {
            case 'citizen':
                $menuItems = [
                    ['label' => 'My concerns', 'route' => 'citizen.dashboard', 'pattern' => 'citizen.dashboard', 'icon' => 'dashboard', 'section' => 'My portal'],
                    ['label' => 'Submit a concern', 'route' => 'concerns.create', 'pattern' => 'concerns.create', 'icon' => 'submit', 'section' => 'My portal'],
                    ['label' => 'Ordinances', 'route' => 'concerns.ordinances', 'pattern' => 'concerns.ordinance*', 'icon' => 'ordinances', 'section' => 'Explore'],
                    ['label' => 'Track a concern', 'route' => 'concerns.status', 'pattern' => 'concerns.status*', 'icon' => 'concerns', 'section' => 'Explore'],
                ];
                break;
            case 'staff':
            case 'sb_member':
                if ($user->role === 'sb_member' && $user->isEnvironmentCommitteeMember()) {
                    $menuItems = [
                        ['label' => 'Dashboard', 'route' => 'staff.dashboard', 'pattern' => 'staff.dashboard', 'icon' => 'dashboard', 'section' => 'Workspace'],
                        ['label' => 'Concerns', 'route' => 'staff.concerns.index', 'pattern' => 'staff.concerns.*', 'icon' => 'concerns', 'section' => 'Workspace'],
                        ['label' => 'Ordinances', 'route' => 'staff.ordinances.index', 'pattern' => 'staff.ordinances.*', 'icon' => 'ordinances', 'section' => 'Reports & resources'],
                        ['label' => 'Action Reports', 'route' => 'staff.reports', 'pattern' => 'staff.reports*', 'icon' => 'reports', 'section' => 'Reports & resources'],
                        ['label' => 'Violations Archive', 'route' => 'staff.violations.index', 'pattern' => 'staff.violations.*', 'icon' => 'archive', 'section' => 'Reports & resources'],
                    ];
                } else {
                    $menuItems = [
                        ['label' => 'Dashboard', 'route' => 'staff.dashboard', 'pattern' => 'staff.dashboard', 'icon' => 'dashboard', 'section' => 'Workspace'],
                        ['label' => 'Concerns', 'route' => 'staff.concerns.index', 'pattern' => 'staff.concerns.*', 'icon' => 'concerns', 'section' => 'Workspace'],
                        ['label' => 'Recurring & Memos', 'route' => 'staff.recurring', 'pattern' => 'staff.recurring*', 'icon' => 'recurring', 'section' => 'Reports & resources'],
                        ['label' => 'Action Reports', 'route' => 'staff.reports', 'pattern' => 'staff.reports*', 'icon' => 'reports', 'section' => 'Reports & resources'],
                        ['label' => 'Violations Archive', 'route' => 'staff.violations.index', 'pattern' => 'staff.violations.*', 'icon' => 'archive', 'section' => 'Reports & resources'],
                        ['label' => 'Ordinances', 'route' => 'staff.ordinances.index', 'pattern' => 'staff.ordinances.*', 'icon' => 'ordinances', 'section' => 'Reports & resources'],
                    ];
                }
                break;
            case 'admin':
                $menuItems = [
                    ['label' => 'Dashboard', 'route' => 'admin.dashboard', 'pattern' => 'admin.dashboard', 'icon' => 'dashboard', 'section' => 'Overview'],
                    ['label' => 'Audit trail & history', 'route' => 'admin.audit.index', 'pattern' => 'admin.audit.*', 'icon' => 'audit', 'section' => 'Management'],
                    ['label' => 'Accounts', 'route' => 'admin.members.index', 'pattern' => 'admin.members.*', 'icon' => 'users', 'section' => 'Management'],
                    ['label' => 'Barangay', 'route' => 'admin.barangays.index', 'pattern' => 'admin.barangays.*', 'icon' => 'barangay', 'section' => 'Management'],
                    ['label' => 'Ordinances', 'route' => 'concerns.ordinances', 'pattern' => 'concerns.ordinances', 'icon' => 'ordinances', 'section' => 'Management'],
                    ['label' => 'Violations Archive', 'route' => 'admin.violations.index', 'pattern' => 'admin.violations.*', 'icon' => 'archive', 'section' => 'Management'],
                ];
                break;
        }
    }
@endphp

<aside class="role-sidebar{{ $user && in_array($user->role, ['staff', 'sb_member'], true) ? ' has-role-profile' : '' }}" id="roleSidebar" aria-label="Main sidebar">
    <a class="role-sidebar-brand" href="{{ route($user?->homeRoute() ?? 'home') }}" aria-label="Municipality of Victoria home">
        @include('partials.seal')
        <span class="role-sidebar-brand-copy">
            <span class="role-sidebar-brand-title">Municipality of Victoria</span>
            <span class="role-sidebar-brand-subtitle">{{ $user ? 'ORIENTAL MINDORO, PHILIPPINES' : 'CITIZEN PORTAL · ORIENTAL MINDORO' }}</span>
        </span>
    </a>

    @if($user && in_array($user->role, ['staff', 'sb_member'], true))
      <section class="role-sidebar-profile" aria-label="Staff profile">
        <strong class="role-sidebar-profile-name">{{ $user->name }}</strong>
        <span class="role-sidebar-profile-role">{{ $user->isStaff() ? 'Municipal Staff' : $user->roleLabel() }}</span>
      </section>
    @endif

    <button class="role-sidebar-collapse" id="roleSidebarCollapse" type="button" aria-label="Collapse sidebar" aria-expanded="true" aria-controls="roleSidebar">
        <svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="m14.5 5-7 7 7 7"/></svg>
    </button>

    <nav class="role-sidebar-nav" aria-label="Main navigation">
        @php($lastSection = null)
        @foreach($menuItems as $item)
            @php($active = request()->routeIs($item['pattern']))
            @if(($item['section'] ?? null) !== $lastSection)
                <h2 class="role-sidebar-section-label">{{ $item['section'] ?? 'Navigation' }}</h2>
                @php($lastSection = $item['section'] ?? null)
            @endif
            <a class="role-sidebar-link{{ $active ? ' active' : '' }}"
               href="{{ route($item['route']) }}"
               data-sidebar-tooltip="{{ $item['label'] }}"
               data-bs-toggle="tooltip"
               data-bs-placement="right"
               aria-label="{{ $item['label'] }}"
               @if($active) aria-current="page" @endif>
                <span class="role-sidebar-icon">@include('partials.role-sidebar-icon', ['icon' => $item['icon']])</span>
                <span class="role-sidebar-label">{{ $item['label'] }}</span>
            </a>
        @endforeach
    </nav>

    <section class="role-sidebar-help" aria-label="Municipal Hall assistance">
        <div class="role-sidebar-help-copy">
            <strong class="role-sidebar-help-title">
                <svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><circle cx="12" cy="12" r="9"/><path d="M12 11v5m0-8h.01"/></svg>
                <span>Need assistance?</span>
            </strong>
            <p>Contact the Municipal Hall for portal support.</p>
        </div>
        <a class="role-sidebar-help-link" href="tel:0433984691" aria-label="Call Municipal Hall at 043-398-4691">
            <svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M5 4h3l2 5-2 1.5a15 15 0 0 0 5.5 5.5L15 14l5 2v3c0 1.1-.9 2-2 2C10 21 3 14 3 6c0-1.1.9-2 2-2Z"/></svg>
            <span class="role-sidebar-help-label">Call Municipal Hall</span>
        </a>
    </section>

</aside>

<button class="role-sidebar-backdrop" type="button" data-sidebar-backdrop aria-label="Close navigation" tabindex="-1" hidden></button>
