@extends('layouts.auth-split')
@section('title', 'Citizen registration')
@section('auth-body-class', 'register-page')
@section('auth-card-class', 'register-card')

@push('styles')
<style>
    .register-page .split-auth-shell{min-height:100vh;height:100vh;overflow:hidden}
    .register-page .split-auth-main{height:100vh;padding:20px 24px;overflow:hidden}
    .register-page .split-auth-container{max-width:540px;padding:24px 28px}
    .register-page .split-auth-footer{display:none}
    .register-page .split-back-link{margin-bottom:6px;font-size:12.5px}
    .register-page .split-heading{font-size:22px;margin-bottom:3px}
    .register-page .split-lead{margin:0 0 10px;font-size:12.5px;line-height:1.35}
    .register-tabs{display:grid;grid-template-columns:1fr 1fr;gap:5px;margin:0 0 12px;padding:3px;border:1px solid #e2e8f0;border-radius:9px;background:#f8fafc}
    .register-tabs button{min-height:38px;padding:7px 8px;border:0;border-radius:6px;background:transparent;color:#475569;font:inherit;font-size:12.5px;font-weight:600;cursor:pointer}
    .register-tabs button[aria-selected="true"]{background:#0f172a;color:#fff}
    .register-panel[hidden]{display:none}
    .register-grid{display:grid;gap:10px}
    .register-grid--names{grid-template-columns:1fr .85fr 1fr .55fr}
    .register-grid--two{grid-template-columns:1fr 1fr}
    .register-panel .split-field{min-width:0;margin:0}
    .register-panel .split-field label{margin-bottom:4px;font-size:12.5px}
    .register-page .register-panel .split-field input:not([type="hidden"]):not([type="checkbox"]):not([type="radio"]),
    .register-page .register-panel .split-field select{height:38px;min-height:38px;padding:7px 11px;font-size:13.5px}
    .register-page .register-panel .split-field input[type="file"]{height:38px;padding:6px 8px;font-size:12px}
    .register-password-hint{margin:5px 0 0;color:#64748b;font-size:11.5px;line-height:1.25}
    .register-name-helper{margin:6px 0 0;color:#64748b;font-size:12px;line-height:1.35}
    .register-section{margin-top:10px}
    .register-section--email{margin-top:10px}
    .register-section--verification{margin-top:10px}
    .register-not-found{margin:0 0 16px;padding:12px;border:1px solid #fde68a;border-radius:8px;background:#fffbeb;color:#92400e;font-size:13px}
    .register-switch{display:block;width:100%;margin-top:8px;padding:0;border:0;background:none;color:#1652a0;font:inherit;font-weight:700;text-align:left;text-decoration:underline;cursor:pointer}
    .register-login-link{margin:10px 0 0;text-align:center;font-size:12px}
    .register-footer{display:flex;justify-content:center;align-items:center;gap:8px;margin:8px 0 0;color:#64748b;font-size:12px}
    .register-footer a{color:#475569;text-decoration:none}
    .register-footer a:hover{text-decoration:underline}
    .password-checklist{display:flex;flex-wrap:wrap;gap:5px 12px;margin:7px 0 0;padding:0;list-style:none;color:#64748b;font-size:11px}
    .password-checklist li::before{content:"○ ";font-weight:700}
    .password-checklist [data-valid="true"]{color:#047857}
    .password-checklist [data-valid="true"]::before{content:"✓ "}
    .register-submit{height:40px;margin-top:10px}
    @media(max-width:767.98px){
        .register-page .split-auth-shell{height:auto;min-height:100vh;overflow:visible}
        .register-page .split-auth-main{height:auto;overflow:visible}
        .register-grid--names,.register-grid--two{grid-template-columns:1fr}
        .register-tabs{grid-template-columns:1fr}
    }
    @media(max-height:760px) and (min-width:768px){
        .register-page .split-auth-main{padding-top:10px;padding-bottom:10px}
        .register-page .split-auth-container{padding:18px 24px}
        .register-page .split-lead{margin-bottom:7px}
        .register-tabs{margin-bottom:8px}
        .register-section,.register-section--email,.register-section--verification{margin-top:7px}
        .register-submit{margin-top:7px}
    }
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
    <form method="POST" action="{{ route('register.submit') }}" enctype="multipart/form-data" novalidate data-server-validation>
        @csrf
        <input type="hidden" name="mode" value="activate">
        <div class="register-grid register-grid--names">
            <div class="split-field">
                <label for="activate-first-name">First name *</label>
                <input id="activate-first-name" name="first_name" value="{{ old('first_name') }}" autocomplete="given-name" placeholder="e.g., Juan Carlos" data-legal-name required>
            </div>
            <div class="split-field">
                <label for="activate-middle-name">Middle name</label>
                <input id="activate-middle-name" name="middle_name" value="{{ old('middle_name') }}" autocomplete="additional-name" placeholder="e.g., Reyes (Optional)" data-legal-name>
            </div>
            <div class="split-field">
                <label for="activate-last-name">Last name *</label>
                <input id="activate-last-name" name="last_name" value="{{ old('last_name') }}" autocomplete="family-name" placeholder="e.g., Dela Cruz" data-legal-name required>
            </div>
            <div class="split-field">
                <label for="activate-suffix">Suffix</label>
                <select class="form-select" id="activate-suffix" name="suffix">
                    <option value="" @selected(old('suffix') === '')>None</option>
                    @foreach(['Jr.', 'Sr.', 'II', 'III', 'IV'] as $suffix)
                        <option value="{{ $suffix }}" @selected(old('suffix') === $suffix)>{{ $suffix }}</option>
                    @endforeach
                </select>
            </div>
        </div>
        <p class="register-name-helper">Enter your full legal name as shown on your PSA Birth Certificate or Valid ID. Spell out middle names completely (no initials).</p>
        <div class="register-grid register-grid--two register-section">
            <div class="split-field">
                <label for="activate-barangay">Registered barangay *</label>
                <select class="form-select" id="activate-barangay" name="barangay_id" required>
                    <option value="">Select your barangay</option>
                    @foreach($barangays as $barangay)<option value="{{ $barangay->id }}" @selected((string)old('barangay_id') === (string)$barangay->id)>{{ $barangay->name }}</option>@endforeach
                </select>
            </div>
            <div class="split-field">
                <label for="birthdate">Birthdate *</label>
                <input id="birthdate" type="date" name="birthdate" value="{{ old('birthdate') }}" max="{{ now()->subDay()->format('Y-m-d') }}" required>
                @error('birthdate')<div class="split-error">{{ $message }}</div>@enderror
            </div>
        </div>
        <div class="split-field register-section--email">
            <label for="activate-email">Email address *</label>
            <input id="activate-email" type="email" name="email" value="{{ old('email') }}" autocomplete="email" required>
            @error('email')<div class="split-error">{{ $message }}</div>@enderror
        </div>
        <div class="register-grid register-grid--two register-section">
            <div class="split-field">
                <label for="activate-password">Password *</label>
                <div class="password-wrap">
                    <input id="activate-password" type="password" name="password" minlength="8" pattern="{{ \App\Support\PasswordPolicy::PATTERN }}" autocomplete="new-password" required>
                    <button type="button" class="password-toggle" data-password-toggle="activate-password">Show</button>
                </div>
                @error('password')<div class="split-error">{{ $message }}</div>@enderror
            </div>
            <div class="split-field">
                <label for="activate-password-confirmation">Confirm password *</label>
                <div class="password-wrap">
                    <input id="activate-password-confirmation" type="password" name="password_confirmation" minlength="8" autocomplete="new-password" required>
                    <button type="button" class="password-toggle" data-password-toggle="activate-password-confirmation">Show</button>
                </div>
            </div>
        </div>
        <ul class="password-checklist" data-password-checklist="activate-password">
            <li data-rule="length">8+ chars</li><li data-rule="upper">Uppercase</li>
            <li data-rule="lower">Lowercase</li><li data-rule="number">Number</li>
            <li data-rule="symbol">Symbol</li>
        </ul>
        <button type="submit" class="split-btn split-btn-navy register-submit">Activate resident account</button>
    </form>
</section>

<section id="new-panel" class="register-panel" role="tabpanel" aria-labelledby="new-tab" @if($activeRegisterTab !== 'new') hidden @endif>
    @if($errors->any() && old('mode') === 'new')
        <div class="split-callout" role="alert">{{ $errors->first() }}</div>
    @endif
    <form method="POST" action="{{ route('register.submit') }}" enctype="multipart/form-data" novalidate data-server-validation>
        @csrf
        <input type="hidden" name="mode" value="new">
        <div class="register-grid register-grid--names">
            <div class="split-field">
                <label for="new-first-name">First name *</label>
                <input id="new-first-name" name="first_name" value="{{ old('first_name') }}" autocomplete="given-name" placeholder="e.g., Juan Carlos" data-legal-name required>
            </div>
            <div class="split-field">
                <label for="new-middle-name">Middle name</label>
                <input id="new-middle-name" name="middle_name" value="{{ old('middle_name') }}" autocomplete="additional-name" placeholder="e.g., Reyes (Optional)" data-legal-name>
            </div>
            <div class="split-field">
                <label for="new-last-name">Last name *</label>
                <input id="new-last-name" name="last_name" value="{{ old('last_name') }}" autocomplete="family-name" placeholder="e.g., Dela Cruz" data-legal-name required>
            </div>
            <div class="split-field">
                <label for="new-suffix">Suffix</label>
                <select class="form-select" id="new-suffix" name="suffix">
                    <option value="" @selected(old('suffix') === '')>None</option>
                    @foreach(['Jr.', 'Sr.', 'II', 'III', 'IV'] as $suffix)
                        <option value="{{ $suffix }}" @selected(old('suffix') === $suffix)>{{ $suffix }}</option>
                    @endforeach
                </select>
            </div>
        </div>
        <p class="register-name-helper">Enter your full legal name as shown on your PSA Birth Certificate or Valid ID. Spell out middle names completely (no initials).</p>
        <div class="register-grid register-grid--two register-section">
            <div class="split-field">
                <label for="new-barangay">Registered barangay *</label>
                <select class="form-select" id="new-barangay" name="barangay_id" required>
                    <option value="">Select your barangay</option>
                    @foreach($barangays as $barangay)<option value="{{ $barangay->id }}" @selected((string)old('barangay_id') === (string)$barangay->id)>{{ $barangay->name }}</option>@endforeach
                </select>
            </div>
            <div class="split-field">
                <label for="new-birthdate">Birthdate *</label>
                <input id="new-birthdate" type="date" name="birthdate" value="{{ old('birthdate') }}" max="{{ now()->subDay()->format('Y-m-d') }}" required>
            </div>
        </div>
        <div class="split-field register-section--email">
            <label for="new-email">Email address *</label>
            <input id="new-email" type="email" name="email" value="{{ old('email') }}" autocomplete="email" required>
            @error('email')<div class="split-error">{{ $message }}</div>@enderror
        </div>
        <div class="register-section--verification">
            <div class="split-field">
                <label for="residency-proof">Residency proof (ID / Brgy. Cert) *</label>
                <input id="residency-proof" type="file" name="residency_proof" accept="image/jpeg,image/png" required>
                @error('residency_proof')<div class="split-error">{{ $message }}</div>@enderror
            </div>
        </div>
        <div class="register-grid register-grid--two register-section">
            <div class="split-field">
                <label for="new-password">Password *</label>
                <div class="password-wrap">
                    <input id="new-password" type="password" name="password" minlength="8" pattern="{{ \App\Support\PasswordPolicy::PATTERN }}" autocomplete="new-password" required>
                    <button type="button" class="password-toggle" data-password-toggle="new-password">Show</button>
                </div>
                @error('password')<div class="split-error">{{ $message }}</div>@enderror
            </div>
            <div class="split-field">
                <label for="new-password-confirmation">Confirm password *</label>
                <div class="password-wrap">
                    <input id="new-password-confirmation" type="password" name="password_confirmation" minlength="8" autocomplete="new-password" required>
                    <button type="button" class="password-toggle" data-password-toggle="new-password-confirmation">Show</button>
                </div>
            </div>
        </div>
        <ul class="password-checklist" data-password-checklist="new-password">
            <li data-rule="length">8+ chars</li><li data-rule="upper">Uppercase</li>
            <li data-rule="lower">Lowercase</li><li data-rule="number">Number</li>
            <li data-rule="symbol">Symbol</li>
        </ul>
        <button type="submit" class="split-btn split-btn-navy register-submit">Submit registration</button>
    </form>
</section>

<div class="register-footer">
    <a href="{{ route('login') }}">Already have an account? Sign in</a>
    <span aria-hidden="true">•</span>
    <a href="{{ route('privacy.show') }}" data-legal-dialog="privacy-dialog">Privacy policy</a>
    <span aria-hidden="true">•</span>
    <a href="{{ route('terms.show') }}" data-legal-dialog="terms-dialog">Terms of use</a>
</div>

<script>
    document.querySelectorAll('[data-register-tab]').forEach(function (button) {
        button.addEventListener('click', function () {
            var tab = button.dataset.registerTab;
            document.querySelectorAll('[data-register-tab][role="tab"]').forEach(function (tabButton) {
                tabButton.setAttribute('aria-selected', tabButton.dataset.registerTab === tab ? 'true' : 'false');
            });
            document.querySelectorAll('[data-legal-name]').forEach(function (input) {
                input.addEventListener('input', function () {
                    input.value = input.value.replace(/[^\p{L}\s'-]/gu, '');
                });
                input.addEventListener('blur', function () {
                    input.value = input.value.trim().replace(/\s+/g, ' ');
                });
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
