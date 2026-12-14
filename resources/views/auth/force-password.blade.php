@extends('layouts.auth-split')
@section('title', 'Set your new password')

@push('styles')
<style>
.password-checklist{display:grid;grid-template-columns:1fr 1fr;gap:4px 12px;margin:6px 0 14px;padding:0;list-style:none;color:#64748b;font-size:12px}
.password-checklist [data-valid="true"]{color:#047857}
</style>
@endpush

@section('content')
<p class="split-eyebrow">ACCOUNT SETUP</p>
<h1 class="split-heading">Set your new password</h1>
<p class="split-lead">Choose a password for future sign-ins.</p>

<div class="split-callout">
    <strong>Password change required</strong>
    Complete this step to finish activating your account and access its features.
</div>

<form method="POST" action="{{ route('password.force.legacy.update') }}" novalidate data-server-validation>
    @csrf
    <div class="split-field">
        <label for="password">New password *</label>
        <div class="password-wrap">
            <input id="password" type="password" name="password" minlength="8" required autofocus placeholder="{{ \App\Support\PasswordPolicy::PLACEHOLDER }}" pattern="{{ \App\Support\PasswordPolicy::PATTERN }}" title="{{ \App\Support\PasswordPolicy::TITLE }}">
            <button type="button" class="password-toggle" data-password-toggle="password">Show</button>
        </div>
        <ul class="password-checklist" data-password-checklist="password">
            <li data-rule="length">At least 8 characters</li><li data-rule="upper">One uppercase letter</li>
            <li data-rule="lower">One lowercase letter</li><li data-rule="number">One number</li>
            <li data-rule="symbol">One symbol</li>
        </ul>
        @error('password')<div class="split-error">{{ $message }}</div>@enderror
    </div>

    <div class="split-field">
        <label for="password_confirmation">Confirm new password</label>
        <div class="password-wrap">
            <input id="password_confirmation" type="password" name="password_confirmation" minlength="8" required placeholder="Re-enter your new password">
            <button type="button" class="password-toggle" data-password-toggle="password_confirmation">Show</button>
        </div>
    </div>

    <div class="split-hint" style="margin-bottom:18px">
        <strong style="display:block;color:#374151;margin-bottom:2px">For a stronger password</strong>
        Use at least 8 characters, including uppercase and lowercase letters, a number, and a symbol.<br>
        Your new password must be different from the temporary password.
    </div>

    <button type="submit" class="split-btn split-btn-gold">Save password &amp; continue</button>
</form>

<script>
document.querySelectorAll('[data-password-checklist]').forEach(function (list) {
    var input = document.getElementById(list.dataset.passwordChecklist);
    if (!input) return;
    var update = function () {
        var value = input.value;
        var checks = {
            length: value.length >= 8,
            upper: /[A-Z]/.test(value),
            lower: /[a-z]/.test(value),
            number: /[0-9]/.test(value),
            symbol: /[^A-Za-z0-9]/.test(value)
        };
        Object.keys(checks).forEach(function (rule) {
            list.querySelector('[data-rule="' + rule + '"]').dataset.valid = String(checks[rule]);
        });
    };
    input.addEventListener('input', update);
    update();
});
</script>

<p class="split-center-note">Your new password will be used for future sign-ins.</p>
<form method="POST" action="{{ route('logout') }}" class="split-center-note" style="margin-top:8px" novalidate data-server-validation>
    @csrf
    <button type="submit" class="split-inline-action">Sign out</button>
</form>
@endsection
