@extends('layouts.auth-split')
@section('title', 'Sign in')

@section('content')
<a class="split-back-link" href="{{ route('home') }}">← Back to Public Portal</a>
<h1 class="split-heading">Sign in</h1>
<p class="split-lead">Enter your email address or Citizen ID and password.</p>

@if($showSubmitNotice)
    <div class="split-callout guest-submit-notice" role="status">
        Sign in or <a href="{{ route('citizen-id.recovery.form') }}">find your Citizen ID</a> to submit and track your report. After signing in, you’ll continue to the concern form.
    </div>
@endif

@if(session('status'))
    <div class="split-callout">{{ session('status') }}</div>
@endif

<form method="POST" action="{{ route('login.attempt') }}" novalidate data-server-validation>
    @csrf
    @if($showSubmitNotice)
        <input type="hidden" name="action" value="submit-concern">
    @endif

    <div class="split-field">
        <label for="identifier">Email address or Citizen ID *</label>
        <input id="identifier" type="text" name="identifier" value="{{ old('identifier') }}" required autofocus autocomplete="username" placeholder="you@example.com or VIC-2026-000001">
        @error('identifier')<div class="split-error">{{ $message }}</div>@enderror
        <a class="split-link citizen-id-recovery-link" href="{{ route('citizen-id.recovery.form') }}">
            Don't know your Citizen ID? Email it to me
        </a>
    </div>

    <div class="split-field">
        <label for="password">Password</label>
        <div class="password-wrap">
            <input id="password" type="password" name="password" required autocomplete="current-password" placeholder="Enter your password">
            <button type="button" class="password-toggle" data-password-toggle="password">Show</button>
        </div>
        @error('password')<div class="split-error">{{ $message }}</div>@enderror
    </div>

    <div class="split-meta-row">
        <label class="split-check" style="margin:0">
            <input type="checkbox" name="remember" value="1" @checked(old('remember'))>
            <span>Keep me signed in</span>
        </label>
        <a class="split-link" href="{{ route('password.request') }}">Forgot password?</a>
    </div>

    <button type="submit" class="split-btn split-btn-navy">Sign in</button>
</form>

@if(session('logged_out'))
<script>
    window.history.pushState(null, '', window.location.href);
    window.addEventListener('popstate', function () {
        window.history.pushState(null, '', window.location.href);
    });
</script>
@endif
@endsection
