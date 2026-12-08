<a class="account-menu-profile" href="{{ route('account.profile') }}" aria-label="View your profile">
  <span class="account-avatar" aria-hidden="true">{{ $accountInitials ?: 'U' }}</span>
  <span class="account-menu-identity">
    <strong>{{ $accountUser->name }}</strong>
    <span class="account-role">{{ $accountUser->roleLabel() }}</span>
    <span class="account-email">{{ $accountUser->email ?: $accountUser->mobile }}</span>
  </span>
</a>
<form class="account-menu-signout" method="POST" action="{{ route('logout') }}">
  @csrf
  <button type="submit">
    <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M10 17l5-5-5-5M15 12H3m8-8h8a2 2 0 0 1 2 2v12a2 2 0 0 1-2 2h-8"/></svg>
    <span>Log out</span>
  </button>
</form>
