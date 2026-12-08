@extends($user->isAdmin() ? 'layouts.admin' : ($user->isSbMember() ? 'layouts.staff' : 'layouts.citizen'))
@section('title', 'Account Settings')
@section('heading', 'Account Settings')
@section('lead', 'Manage your password, contact details, and account access.')
@php
  $settingsDashboard = route($user->homeRoute());
  $settingsParent = $user->role === 'citizen' ? 'My concerns' : 'Dashboard';
  $settingsBackUrl = request()->headers->has('referer')
      ? url()->previous($settingsDashboard)
      : $settingsDashboard;
  $settingsBackHost = parse_url($settingsBackUrl, PHP_URL_HOST);
  if (($settingsBackHost !== null && $settingsBackHost !== request()->getHost())
      || parse_url($settingsBackUrl, PHP_URL_PATH) === request()->getPathInfo()) {
      $settingsBackUrl = $settingsDashboard;
  }
@endphp
@section('crumb-parent', $settingsParent)
@section('crumb-parent-url', $settingsDashboard)
@section('back-url', $settingsBackUrl)
@section('back-label', 'Back')

@section('content')
@php($pendingContact = session('account_contact_pending', []))
<style>
  .settings-container{max-width:64rem;margin:0 auto}
  .settings-page-heading{margin:0 0 8px}
  .settings-page-title{font-size:1.5rem;line-height:1.2;margin:0;color:#0B1E46}
  .settings-page-lead{color:#64748b;margin:0 0 1.5rem}
  .settings-card{display:grid;grid-template-columns:minmax(0,1fr) minmax(0,2fr);gap:1.5rem;background:linear-gradient(135deg,var(--card,#fff) 0%,var(--blue-bg,#e4eef9) 100%);border:1px solid #e5e7eb;border-radius:.75rem;box-shadow:0 1px 2px rgba(15,23,42,.06);padding:1.5rem;margin-bottom:1.5rem}
  .settings-card-danger{border-color:#fecaca;background:linear-gradient(135deg,var(--red-bg,#fdf1f0) 0%,var(--card,#fff) 100%)}
  .settings-card-aside{display:flex;flex-direction:column;justify-content:space-between;gap:1rem}
  .settings-card-title{font-size:1rem;font-weight:700;color:#0B1E46;margin:0 0 .4rem;border-left:3px solid #c9a227;padding-left:.6rem}
  .settings-card-danger .settings-card-title{color:#b91c1c}
  .settings-description{font-size:.875rem;line-height:1.5;color:#64748b;margin:0}
  .settings-last-updated{font-size:.75rem;color:#64748b;margin:0}
  .settings-fields-three,.settings-fields-two{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:1rem}
  .settings-fields-two{grid-template-columns:repeat(2,minmax(0,1fr))}
  .settings-field label{display:block;font-size:.875rem;font-weight:500;color:#334155;margin-bottom:.4rem}
  .settings-contact-column .settings-field label{min-height:1.3rem}
  .settings-input{display:block;width:100%;border:1px solid #cbd5e1;border-radius:.5rem;padding:.5rem .875rem;font-size:.875rem;color:#0f172a;background:#fff}
  .settings-input:focus{outline:none;border-color:#0B1E46;box-shadow:0 0 0 2px rgba(11,30,70,.18)}
  .settings-help{font-size:.75rem;color:#64748b;margin:.75rem 0 1rem}
  .settings-footnote{font-size:.75rem;color:#64748b;margin:.85rem 0 0}
  .settings-actions{display:flex;align-items:center;gap:.75rem;flex-wrap:wrap}
  .settings-button{display:inline-flex;justify-content:center;align-items:center;border:1px solid transparent;border-radius:.5rem;padding:.5rem 1rem;font-size:.875rem;font-weight:500;cursor:pointer;text-decoration:none}
  .settings-button-primary{background:#0B1E46;color:#fff}
  .settings-button-primary:hover{background:#1e293b}
  .settings-button-outline{background:#fff;border-color:#cbd5e1;color:#0B1E46}
  .settings-button-outline:hover{background:#f8fafc}
  .settings-button-danger{background:#dc2626;color:#fff}
  .settings-button-danger:hover{background:#b91c1c}
  .settings-contact-column{min-width:0}
  .settings-send-row{display:flex;justify-content:flex-end;margin-top:.65rem}
  .settings-verify{margin-top:1rem;padding-top:1rem;border-top:1px solid #e5e7eb}
  .settings-error{font-size:.75rem;color:#b91c1c;margin:.35rem 0 0}
  .settings-flash{background:#ecfdf5;border:1px solid #a7f3d0;color:#065f46;padding:.75rem 1rem;border-radius:.5rem;margin:0 0 1rem}
  .settings-deactivate-form{display:grid;grid-template-columns:minmax(0,1fr) auto;gap:1rem;align-items:end}
  @media(max-width:767px){
    .settings-page-title{font-size:1.3rem}
    .settings-card{grid-template-columns:1fr;padding:1.25rem}
    .settings-card-aside{gap:.65rem}
    .settings-fields-three,.settings-fields-two{grid-template-columns:1fr}
    .settings-deactivate-form{grid-template-columns:1fr}
    .settings-deactivate-form .settings-button{justify-self:start}
  }
</style>

<div class="settings-container">
    <div class="settings-page-heading">
      <h1 class="settings-page-title">Account Settings</h1>
    </div>
    <p class="settings-page-lead">Manage your password, contact details, and account access.</p>
  @if(! $user->isAdmin() && ! $user->isSbMember())
    @if(session('status'))
      <div class="settings-flash" role="status">{{ session('status') }}</div>
    @endif
  @endif

  <section class="settings-card">
    <div class="settings-card-aside">
      <div>
        <h2 class="settings-card-title">Personal Details</h2>
        <p class="settings-description">Update the name and username shown on your account.</p>
      </div>
    </div>
    <div>
      <form method="POST" action="{{ route('account.settings.profile') }}">
        @csrf
        @method('PUT')
        <div class="settings-fields-two">
          <div class="settings-field">
            <label for="account_name">Name</label>
            <input class="settings-input" id="account_name" type="text" name="name" maxlength="120" value="{{ old('name', $user->name) }}" required>
            @error('name')<p class="settings-error" role="alert">{{ $message }}</p>@enderror
          </div>
          <div class="settings-field">
            <label for="account_username">Username</label>
            <input class="settings-input" id="account_username" type="text" name="username" maxlength="60" pattern="[A-Za-z0-9._-]+" value="{{ old('username', $user->username) }}" required>
            @error('username')<p class="settings-error" role="alert">{{ $message }}</p>@enderror
          </div>
        </div>
        <p class="settings-help">Usernames may contain letters, numbers, periods, underscores, and hyphens.</p>
        <button type="submit" class="settings-button settings-button-primary">Save personal details</button>
      </form>
    </div>
  </section>

  <section class="settings-card">
    <div class="settings-card-aside">
      <div>
        <h2 class="settings-card-title">Change Password</h2>
        <p class="settings-description">Update your password regularly to keep your account secure.</p>
      </div>
      <p class="settings-last-updated">
        {{ $user->password_changed_at ? 'Last updated '.$user->password_changed_at->diffForHumans() : 'Last updated: never' }}
      </p>
    </div>
    <div>
      <form method="POST" action="{{ route('account.settings.update') }}">
        @csrf
        @method('PUT')
        <div class="settings-fields-three">
          <div class="settings-field">
            <label for="current_password">Current password</label>
            <input class="settings-input" id="current_password" type="password" name="current_password" autocomplete="current-password" required>
            @error('current_password')<p class="settings-error" role="alert">{{ $message }}</p>@enderror
          </div>
          <div class="settings-field">
            <label for="password">New password</label>
            <input class="settings-input" id="password" type="password" name="password" minlength="8" autocomplete="new-password" required placeholder="{{ \App\Support\PasswordPolicy::PLACEHOLDER }}" pattern="{{ \App\Support\PasswordPolicy::PATTERN }}" title="{{ \App\Support\PasswordPolicy::TITLE }}">
            @error('password')<p class="settings-error" role="alert">{{ $message }}</p>@enderror
          </div>
          <div class="settings-field">
            <label for="password_confirmation">Confirm new password</label>
            <input class="settings-input" id="password_confirmation" type="password" name="password_confirmation" minlength="8" autocomplete="new-password" required placeholder="Re-enter your new password">
          </div>
        </div>
        <p class="settings-help">Use at least 8 characters, including letters, numbers and a special character (e.g. @ # $ !).</p>
        <button type="submit" class="settings-button settings-button-primary">Update password</button>
        <p class="settings-footnote">Changing your password will sign you out of other sessions.</p>
      </form>
    </div>
  </section>

  <section class="settings-card">
    <div class="settings-card-aside">
      <div>
        <h2 class="settings-card-title">Contact &amp; Mobile Number</h2>
        <p class="settings-description">Update your registered email or phone number. Requires OTP verification.</p>
        <p class="settings-help">Mobile verification codes are sent to your current account email.</p>
      </div>
    </div>
    <div>
      <div class="settings-fields-two">
        <div class="settings-contact-column">
          <form method="POST" action="{{ route('account.settings.contact.send') }}">
            @csrf
            <input type="hidden" name="type" value="email">
            <div class="settings-field">
              <label for="contact_email">Email Address</label>
              <input class="settings-input" id="contact_email" type="email" name="value" maxlength="190"
                     value="{{ old('type') === 'email' ? old('value', ($pendingContact['type'] ?? null) === 'email' ? $pendingContact['value'] : $user->email) : (($pendingContact['type'] ?? null) === 'email' ? $pendingContact['value'] : $user->email) }}" required>
              @error('value')@if(old('type') === 'email')<p class="settings-error" role="alert">{{ $message }}</p>@endif @enderror
            </div>
            <div class="settings-send-row">
              <button type="submit" class="settings-button settings-button-outline">Send OTP</button>
            </div>
          </form>
          @if(($pendingContact['type'] ?? null) === 'email')
            <form class="settings-verify" method="POST" action="{{ route('account.settings.contact.verify') }}">
              @csrf
              <div class="settings-field">
                <label for="email_otp">Verification code</label>
                <input class="settings-input" id="email_otp" type="text" name="otp" inputmode="numeric" pattern="[0-9]{6}" maxlength="6" autocomplete="one-time-code" required>
              </div>
              @error('otp')<p class="settings-error" role="alert">{{ $message }}</p>@enderror
              @error('email')<p class="settings-error" role="alert">{{ $message }}</p>@enderror
              <div class="settings-send-row">
                <button type="submit" class="settings-button settings-button-primary">Verify &amp; Save</button>
              </div>
            </form>
          @endif
        </div>

        <div class="settings-contact-column">
          <form method="POST" action="{{ route('account.settings.contact.send') }}">
            @csrf
            <input type="hidden" name="type" value="mobile">
            <div class="settings-field">
              <label for="contact_mobile">Mobile Number</label>
              <input class="settings-input" id="contact_mobile" type="tel" name="value" maxlength="32"
                     placeholder="e.g. +639123456789"
                     value="{{ old('type') === 'mobile' ? old('value', ($pendingContact['type'] ?? null) === 'mobile' ? $pendingContact['value'] : $user->mobile) : (($pendingContact['type'] ?? null) === 'mobile' ? $pendingContact['value'] : $user->mobile) }}" required>
              @error('value')@if(old('type') === 'mobile')<p class="settings-error" role="alert">{{ $message }}</p>@endif @enderror
            </div>
            <div class="settings-send-row">
              <button type="submit" class="settings-button settings-button-outline">Send OTP</button>
            </div>
          </form>
          @if(($pendingContact['type'] ?? null) === 'mobile')
            <form class="settings-verify" method="POST" action="{{ route('account.settings.contact.verify') }}">
              @csrf
              <div class="settings-field">
                <label for="mobile_otp">Verification code</label>
                <input class="settings-input" id="mobile_otp" type="text" name="otp" inputmode="numeric" pattern="[0-9]{6}" maxlength="6" autocomplete="one-time-code" required>
              </div>
              @error('otp')<p class="settings-error" role="alert">{{ $message }}</p>@enderror
              @error('mobile')<p class="settings-error" role="alert">{{ $message }}</p>@enderror
              <div class="settings-send-row">
                <button type="submit" class="settings-button settings-button-primary">Verify &amp; Save</button>
              </div>
            </form>
          @endif
        </div>
      </div>
      @if($errors->has('otp') && empty($pendingContact))
        <p class="settings-error" role="alert">{{ $errors->first('otp') }}</p>
      @endif
    </div>
  </section>

  <section class="settings-card settings-card-danger">
    <div class="settings-card-aside">
      <div>
        <h2 class="settings-card-title">Deactivate Account</h2>
        <p class="settings-description">Deactivating your account will disable login access. Your submitted concerns will remain for public records.</p>
      </div>
    </div>
    <form class="settings-deactivate-form" method="POST" action="{{ route('account.settings.deactivate') }}">
      @csrf
      @method('DELETE')
      <div class="settings-field">
        <label for="deactivate_password">To confirm, please enter your password</label>
        <input class="settings-input" id="deactivate_password" type="password" name="deactivation_password" autocomplete="current-password" required>
        @error('deactivation_password')<p class="settings-error" role="alert">{{ $message }}</p>@enderror
      </div>
      <button type="submit" class="settings-button settings-button-danger">Deactivate Account</button>
    </form>
  </section>
</div>
@endsection
