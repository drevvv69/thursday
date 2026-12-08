@extends($user->isAdmin() ? 'layouts.admin' : ($user->isSbMember() ? 'layouts.staff' : 'layouts.citizen'))
@section('title', 'My Profile')
@section('heading', 'My Profile')
@section('lead', 'View your account details.')
@section('crumb-parent', 'Account Settings')
@section('crumb-parent-url', route('account.settings'))
@section('back-url', route('account.settings'))
@section('back-label', 'Back to account settings')

@section('content')
@unless($user->isAdmin())
<h1 class="account-page-title">My Profile</h1>
<p class="lead">View your account details.</p>
@endunless
<section class="card account-profile-card">
  <div class="account-profile-heading">
    <span class="account-avatar account-avatar-large" aria-hidden="true">{{ collect(preg_split('/\s+/', trim($user->name)))->filter()->take(2)->map(fn ($part) => mb_strtoupper(mb_substr($part, 0, 1)))->implode('') ?: 'U' }}</span>
    <div>
      <h2>{{ $user->name }}</h2>
      <span class="account-role">{{ $user->roleLabel() }}</span>
    </div>
  </div>
  <dl class="account-profile-details">
    @unless($user->isAdmin())
      <div>
        <dt>{{ $user->isSbMember() ? 'Employee / Official ID' : 'Citizen ID Number' }}</dt>
        <dd>{{ $user->id_number ?: 'Not provided' }}</dd>
      </div>
    @endunless
    <div><dt>Username</dt><dd>{{ $user->username ?: 'Not provided' }}</dd></div>
    <div><dt>Email</dt><dd>{{ $user->email ?: 'Not provided' }}</dd></div>
    @unless($user->isAdmin())
      <div>
        <dt>Birthdate</dt>
        <dd>{{ $user->birthdate ? \Carbon\Carbon::parse($user->birthdate)->format('F d, Y') : 'Not provided' }}</dd>
      </div>
      <div>
        <dt>Registered Barangay</dt>
        <dd>{{ $user->barangay?->name ?: ($user->isSbMember() ? 'Municipality-Wide (SB / Staff)' : 'Not provided') }}</dd>
      </div>
    @endunless
    @if($user->role === 'citizen')
      <div><dt>PhilSys Number (PSN)</dt><dd>{{ $user->psn ?: 'Not provided' }}</dd></div>
    @endif
    @if($user->mobile !== null && trim($user->mobile) !== '')
      <div><dt>Mobile</dt><dd>{{ $user->mobile }}</dd></div>
    @endif
    <div><dt>Account status</dt><dd>{{ ucfirst($user->status ?: ($user->is_active ? 'active' : 'deactivated')) }}</dd></div>
  </dl>
</section>
@endsection