@extends('layouts.auth-split')
@section('title', 'Set your new password')
@section('auth-card-class', 'force-password-card')

@push('styles')
<style>
    .force-password-card { max-width: 480px; }
    .force-password-card .split-field { margin-bottom: 12px; }
    .force-password-card .password-wrap input { padding-right: 2.75rem; }
    .force-password-rules {
        display: grid;
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: 4px 12px;
        margin: 6px 0 12px;
        padding: 0;
        list-style: none;
        color: #64748b;
        font-size: 12px;
    }
    .force-password-rules [data-valid="true"] { color: #047857; }
</style>
@endpush

@section('content')
<p class="split-eyebrow">ACCOUNT SETUP</p>
<h1 class="split-heading">Set a permanent password</h1>
<p class="split-lead">Your temporary password is for first sign-in only. Choose a new password to finish setting up your account.</p>

<form method="POST" action="{{ route('password.force.update') }}" novalidate data-server-validation>
    @csrf
    <div class="split-field">
        <label for="password">New Password *</label>
        <div class="password-wrap">
            <input id="password" type="password" name="password" minlength="8" required autofocus autocomplete="new-password" placeholder="{{ \App\Support\PasswordPolicy::PLACEHOLDER }}" pattern="{{ \App\Support\PasswordPolicy::PATTERN }}" title="{{ \App\Support\PasswordPolicy::TITLE }}" style="padding-right: 2.75rem">
            <button type="button" class="password-toggle" data-password-toggle="password">Show</button>
        </div>
        <ul class="force-password-rules" data-password-rules="password" aria-live="polite">
            <li data-rule="length">At least 8 characters</li>
            <li data-rule="upper">One uppercase letter</li>
            <li data-rule="lower">One lowercase letter</li>
            <li data-rule="number">One number</li>
            <li data-rule="symbol">One symbol</li>
        </ul>
        @error('password')<div class="split-error">{{ $message }}</div>@enderror
    </div>

    <div class="split-field">
        <label for="password_confirmation">Confirm New Password *</label>
        <div class="password-wrap">
            <input id="password_confirmation" type="password" name="password_confirmation" minlength="8" required autocomplete="new-password" placeholder="Re-enter your new password" style="padding-right: 2.75rem">
            <button type="button" class="password-toggle" data-password-toggle="password_confirmation">Show</button>
        </div>
    </div>

    <button type="submit" class="split-btn split-btn-navy">Save New Password &amp; Continue</button>
</form>

<form method="POST" action="{{ route('logout') }}" class="split-center-note" style="margin-top:12px" novalidate data-server-validation>
    @csrf
    <button type="submit" class="split-inline-action">Sign out</button>
</form>

<script>
document.querySelectorAll('[data-password-rules]').forEach(function (list) {
    var input = document.getElementById(list.dataset.passwordRules);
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
@endsection
