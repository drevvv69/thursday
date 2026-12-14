@extends('layouts.auth-split')
@section('title', 'Activate account')
@section('auth-card-class', 'activation-card')

@push('styles')
<style>
    .activation-card { --vic-navy: #0B2A5B; --vic-navy-hover: #081F45; }
    .activation-card .split-heading { color: #0B2A5B; }
</style>
@endpush

@section('content')
<a class="split-back-link" href="{{ route('login') }}">Back to sign in</a>
<h1 class="split-heading">Activate your account</h1>
<p class="split-lead">Enter the 6-digit code sent to {{ $maskedEmail }}, then choose your permanent password.</p>

@if(session('status'))
    <div class="split-callout">{{ session('status') }}</div>
@endif

<form method="POST" action="{{ route('activation.verify') }}" novalidate data-server-validation>
    @csrf
    <div class="split-field">
        <label for="email">Registered email address *</label>
        <input id="email" type="email" name="email" value="{{ old('email', $email) }}" autocomplete="email" required>
        @error('email')<div class="split-error">{{ $message }}</div>@enderror
    </div>
    <div class="split-field">
        <label for="otp">6-digit email code *</label>
        <input id="otp" class="split-otp-box" type="text" name="otp" inputmode="numeric" maxlength="6" pattern="[0-9]{6}" required autofocus autocomplete="one-time-code" placeholder="000000">
        @error('otp')<div class="split-error">{{ $message }}</div>@enderror
    </div>
    <div class="split-field">
        <label for="password">New password *</label>
        <div class="password-wrap">
            <input id="password" type="password" name="password" minlength="8" required autocomplete="new-password" placeholder="{{ \App\Support\PasswordPolicy::PLACEHOLDER }}" pattern="{{ \App\Support\PasswordPolicy::PATTERN }}" title="{{ \App\Support\PasswordPolicy::TITLE }}">
            <button type="button" class="password-toggle" data-password-toggle="password">Show</button>
        </div>
        @error('password')<div class="split-error">{{ $message }}</div>@enderror
    </div>
    <div class="split-field">
        <label for="password_confirmation">Confirm new password *</label>
        <div class="password-wrap">
            <input id="password_confirmation" type="password" name="password_confirmation" minlength="8" required autocomplete="new-password" placeholder="Re-enter your new password">
            <button type="button" class="password-toggle" data-password-toggle="password_confirmation">Show</button>
        </div>
    </div>
    <button type="submit" class="split-btn split-btn-navy">Verify code &amp; activate account</button>
</form>

<form method="POST" action="{{ route('activation.resend') }}" class="split-center-note">
    @csrf
    <input type="hidden" name="email" value="{{ old('email', $email) }}">
    <button type="submit" class="split-inline-action">Resend code</button>
</form>
@endsection
