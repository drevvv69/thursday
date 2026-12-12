@extends('layouts.auth-split')
@section('title', 'Citizen registration')

@push('styles')
<style>
    .register-tabs{display:grid;grid-template-columns:1fr 1fr;gap:6px;margin:0 0 20px;padding:4px;border:1px solid #e2e8f0;border-radius:10px;background:#f8fafc}
    .register-tabs button{min-height:42px;padding:8px 10px;border:0;border-radius:7px;background:transparent;color:#475569;font:inherit;font-size:13px;font-weight:600;cursor:pointer}
    .register-tabs button[aria-selected="true"]{background:#0f172a;color:#fff}
    .register-panel[hidden]{display:none}
    .register-panel .split-field{margin-bottom:14px}
    .register-password-hint{margin:-5px 0 14px;color:#64748b;font-size:12px}
    .register-not-found{margin:0 0 16px;padding:12px;border:1px solid #fde68a;border-radius:8px;background:#fffbeb;color:#92400e;font-size:13px}
    .register-switch{display:block;width:100%;margin-top:8px;padding:0;border:0;background:none;color:#1652a0;font:inherit;font-weight:700;text-align:left;text-decoration:underline;cursor:pointer}
    .register-login-link{margin-top:16px;text-align:center}
    .password-checklist{display:grid;grid-template-columns:1fr 1fr;gap:4px 12px;margin:6px 0 14px;padding:0;list-style:none;color:#64748b;font-size:12px}
    .password-checklist [data-valid="true"]{color:#047857}
    @media(max-width:480px){.register-tabs{grid-template-columns:1fr}.register-tabs button{min-height:40px}}
</style>
@endpush

@section('content')
@php($activeRegisterTab = old('mode') === 'new' ? 'new' : 'activate')
<a class="split-back-link" href="{{ route('login') }}">← Back to Sign in</a>
<h1 class="split-heading">Citizen account</h1>
<p class="split-lead">Activate an existing resident record or submit a new registration for review.</p>

<div class="register-tabs" role="tablist" aria-label="Citizen account options">
    <button id="activate-tab" type="button" role="tab" aria-controls="activate-panel" aria-selected="{{ $activeRegisterTab === 'activate' ? 'true' : 'false' }}" data-register-tab="activate">Activate Resident Account</button>
    <button id="new-tab" type="button" role="tab" aria-controls="new-panel" aria-selected="{{ $activeRegisterTab === 'new' ? 'true' : 'false' }}" data-register-tab="new">New Citizen Registration</button>
</div>

<section id="activate-panel" class="register-panel" role="tabpanel" aria-labelledby="activate-tab" @if($activeRegisterTab !== 'activate') hidden @endif>
    @if(session('activation_already_claimed'))
        <div class="register-not-found" role="status">
            This resident record has already been claimed. <a href="{{ route('login') }}">Sign in</a> or use <a href="{{ route('password.request') }}">Forgot password?</a>.
        </div>
    @elseif(session('activation_not_found'))
        <div class="register-not-found" role="status">
            We couldn't match those details to an unclaimed Barangay RBI record.
            <button type="button" class="register-switch" data-register-tab="new">Continue with New Citizen Registration</button>
        </div>
    @endif
    @if($errors->any() && old('mode', 'activate') === 'activate')
        <div class="split-callout" role="alert">{{ $errors->first() }}</div>
    @endif
    <form method="POST" action="{{ route('register.submit') }}" novalidate data-server-validation>
        @csrf
        <input type="hidden" name="mode" value="activate">
        <div class="split-field">
            <label for="activate-first-name">First name *</label>
            <input id="activate-first-name" name="first_name" value="{{ old('first_name') }}" autocomplete="given-name" required>
        </div>
        <div class="split-field">
            <label for="activate-middle-name">Middle name</label>
            <input id="activate-middle-name" name="middle_name" value="{{ old('middle_name') }}" autocomplete="additional-name">
        </div>
        <div class="split-field">
            <label for="activate-last-name">Last name *</label>
            <input id="activate-last-name" name="last_name" value="{{ old('last_name') }}" autocomplete="family-name" required>
        </div>
        <p class="register-password-hint">Your name, barangay, and birthdate must match an unclaimed Barangay RBI Masterlist entry.</p>
        <div class="split-field">
            <label for="activate-barangay">Registered barangay *</label>
            <select id="activate-barangay" name="barangay_id" required>
                <option value="">Select your barangay</option>
                @foreach($barangays as $barangay)<option value="{{ $barangay->id }}" @selected((string)old('barangay_id') === (string)$barangay->id)>{{ $barangay->name }}</option>@endforeach
            </select>
        </div>
        <div class="split-field">
            <label for="birthdate">Birthdate</label>
            <input id="birthdate" type="date" name="birthdate" value="{{ old('birthdate') }}" max="{{ now()->subDay()->format('Y-m-d') }}" required>
            @error('birthdate')<div class="split-error">{{ $message }}</div>@enderror
        </div>
        <div class="split-field">
            <label for="activate-email">Email address *</label>
            <input id="activate-email" type="email" name="email" value="{{ old('email') }}" autocomplete="email" required>
            @error('email')<div class="split-error">{{ $message }}</div>@enderror
        </div>
        <div class="split-field">
            <label for="activate-password">Password *</label>
            <div class="password-wrap">
                <input id="activate-password" type="password" name="password" minlength="8" pattern="{{ \App\Support\PasswordPolicy::PATTERN }}" autocomplete="new-password" required>
                <button type="button" class="password-toggle" data-password-toggle="activate-password">Show</button>
            </div>
            <ul class="password-checklist" data-password-checklist="activate-password">
                <li data-rule="length">At least 8 characters</li><li data-rule="upper">One uppercase letter</li>
                <li data-rule="lower">One lowercase letter</li><li data-rule="number">One number</li>
                <li data-rule="symbol">One symbol</li>
            </ul>
            @error('password')<div class="split-error">{{ $message }}</div>@enderror
        </div>
        <div class="split-field">
            <label for="activate-password-confirmation">Confirm password</label>
            <div class="password-wrap">
                <input id="activate-password-confirmation" type="password" name="password_confirmation" minlength="8" autocomplete="new-password" required>
                <button type="button" class="password-toggle" data-password-toggle="activate-password-confirmation">Show</button>
            </div>
        </div>
        <button type="submit" class="split-btn split-btn-navy">Activate resident account</button>
    </form>
</section>

<section id="new-panel" class="register-panel" role="tabpanel" aria-labelledby="new-tab" @if($activeRegisterTab !== 'new') hidden @endif>
    @if($errors->any() && old('mode') === 'new')
        <div class="split-callout" role="alert">{{ $errors->first() }}</div>
    @endif
    <form method="POST" action="{{ route('register.submit') }}" novalidate data-server-validation>
        @csrf
        <input type="hidden" name="mode" value="new">
        <div class="split-field">
            <label for="new-first-name">First name *</label>
            <input id="new-first-name" name="first_name" value="{{ old('first_name') }}" autocomplete="given-name" required>
        </div>
        <div class="split-field">
            <label for="new-middle-name">Middle name</label>
            <input id="new-middle-name" name="middle_name" value="{{ old('middle_name') }}" autocomplete="additional-name">
        </div>
        <div class="split-field">
            <label for="new-last-name">Last name *</label>
            <input id="new-last-name" name="last_name" value="{{ old('last_name') }}" autocomplete="family-name" required>
        </div>
        <div class="split-field">
            <label for="new-barangay">Registered barangay *</label>
            <select id="new-barangay" name="barangay_id" required>
                <option value="">Select your barangay</option>
                @foreach($barangays as $barangay)<option value="{{ $barangay->id }}" @selected((string)old('barangay_id') === (string)$barangay->id)>{{ $barangay->name }}</option>@endforeach
            </select>
        </div>
        <div class="split-field">
            <label for="new-birthdate">Birthdate *</label>
            <input id="new-birthdate" type="date" name="birthdate" value="{{ old('birthdate') }}" max="{{ now()->subDay()->format('Y-m-d') }}" required>
        </div>
        <div class="split-field">
            <label for="new-email">Email address</label>
            <input id="new-email" type="email" name="email" value="{{ old('email') }}" autocomplete="email" required>
            @error('email')<div class="split-error">{{ $message }}</div>@enderror
        </div>
        <div class="split-field">
            <label for="new-password">Password *</label>
            <div class="password-wrap">
                <input id="new-password" type="password" name="password" minlength="8" pattern="{{ \App\Support\PasswordPolicy::PATTERN }}" autocomplete="new-password" required>
                <button type="button" class="password-toggle" data-password-toggle="new-password">Show</button>
            </div>
            @error('password')<div class="split-error">{{ $message }}</div>@enderror
            <ul class="password-checklist" data-password-checklist="new-password">
                <li data-rule="length">At least 8 characters</li><li data-rule="upper">One uppercase letter</li>
                <li data-rule="lower">One lowercase letter</li><li data-rule="number">One number</li>
                <li data-rule="symbol">One symbol</li>
            </ul>
        </div>
        <div class="split-field">
            <label for="new-password-confirmation">Confirm password</label>
            <div class="password-wrap">
                <input id="new-password-confirmation" type="password" name="password_confirmation" minlength="8" autocomplete="new-password" required>
                <button type="button" class="password-toggle" data-password-toggle="new-password-confirmation">Show</button>
            </div>
        </div>
        <div class="split-field">
            <label for="residency-proof">Residency proof (optional)</label>
            <input id="residency-proof" type="file" name="residency_proof" accept="image/jpeg,image/png">
            <div class="register-password-hint">Optional Barangay Certificate of Residency or government ID image. JPG/PNG, up to 5 MB. It is stored privately and deleted after the review decision.</div>
        </div>
        <p class="register-password-hint">Your email will be verified by a 6-digit code. Registration stays pending until Staff/Admin verifies your residency.</p>
        <button type="submit" class="split-btn split-btn-navy">Submit registration</button>
    </form>
</section>

<p class="register-login-link"><a class="split-link" href="{{ route('login') }}">Already have an account? Sign in</a></p>

<script>
    document.querySelectorAll('[data-register-tab]').forEach(function (button) {
        button.addEventListener('click', function () {
            var tab = button.dataset.registerTab;
            document.querySelectorAll('[data-register-tab][role="tab"]').forEach(function (tabButton) {
                tabButton.setAttribute('aria-selected', tabButton.dataset.registerTab === tab ? 'true' : 'false');
            });
            document.querySelectorAll('.register-panel').forEach(function (panel) {
                panel.hidden = panel.id !== (tab === 'activate' ? 'activate-panel' : 'new-panel');
            });
        });
    });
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
@endsection
