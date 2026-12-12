@extends('layouts.auth-split')
@section('title', 'Verify your email')

@section('content')
<a class="split-back-link" href="{{ route('register') }}">← Back to registration</a>
<p class="split-eyebrow">CITIZEN REGISTRATION · EMAIL VERIFICATION</p>
<h1 class="split-heading">Verify your email</h1>
<p class="split-lead">
    Enter the 6-digit code sent to <strong>{{ $email }}</strong>.
    @if($mode === 'activate')
        A valid code activates your matched resident account.
    @else
        A valid code submits your registration for residency review.
    @endif
</p>

@if(session('status'))
    <div class="split-callout" role="status">{{ session('status') }}</div>
@endif

<form method="POST" action="{{ route('register.verify') }}" novalidate data-server-validation>
    @csrf
    <div class="split-field">
        <label for="otp">6-digit verification code *</label>
        <input id="otp" class="split-otp-box" type="text" name="otp" inputmode="numeric" maxlength="6" pattern="[0-9]{6}" autocomplete="one-time-code" required autofocus placeholder="000000">
        <div class="split-hint">The code expires in 10 minutes. A maximum of 5 incorrect attempts is allowed.</div>
        @error('otp')<div class="split-error">{{ $message }}</div>@enderror
    </div>
    <button type="submit" class="split-btn split-btn-navy">Verify email</button>
</form>

<form method="POST" action="{{ route('register.resend') }}" class="split-center-note" style="margin-top:16px">
    @csrf
    <span>Didn't receive the code? </span>
    <button type="submit" class="split-inline-action">Resend code</button>
</form>
@endsection
@push('scripts')
<script>
document.getElementById('otp')?.addEventListener('input', function () {
    this.value = this.value.replace(/\D+/g, '').slice(0, 6);
});
</script>
@endpush
