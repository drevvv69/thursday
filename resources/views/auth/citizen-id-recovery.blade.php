@extends('layouts.auth-split')
@section('title', 'Find your Citizen ID')
@section('auth-body-class', 'citizen-id-lookup-body')
@section('auth-card-class', 'citizen-id-lookup-card')

@section('content')
<a class="split-back-link" href="{{ route('login') }}">← Back to sign in</a>
<p class="split-eyebrow">CITIZEN ACCOUNT LOOKUP</p>
<h1 class="split-heading">Don't know your Citizen ID?</h1>
<p class="split-lead">Enter your personal details below. We'll email your Citizen ID to you.</p>

@if(session('citizen_id_recovery_status'))
    <div class="split-callout citizen-id-recovery-success" role="status">{{ session('citizen_id_recovery_status') }}</div>
@endif

@if($errors->citizenIdRecovery->any())
    <div class="citizen-id-recovery-errors" role="alert">
        @foreach($errors->citizenIdRecovery->all() as $error)
            <div>{{ $error }}</div>
        @endforeach
    </div>
@endif

<form method="POST" action="{{ route('citizen-id.recovery') }}" novalidate data-server-validation>
    @csrf
    <div class="split-grid-2 citizen-id-lookup-grid">
        <div class="split-field">
            <label for="first_name">First name *</label>
            <input id="first_name" type="text" name="first_name" value="{{ old('first_name') }}" autocomplete="given-name" required>
            @error('first_name', 'citizenIdRecovery')<div class="split-error">{{ $message }}</div>@enderror
        </div>
        <div class="split-field">
            <label for="last_name">Last name *</label>
            <input id="last_name" type="text" name="last_name" value="{{ old('last_name') }}" autocomplete="family-name" required>
            @error('last_name', 'citizenIdRecovery')<div class="split-error">{{ $message }}</div>@enderror
        </div>
    </div>

    <div class="split-grid-2 citizen-id-lookup-grid">
        <div class="split-field">
            <label for="birthdate">Birthdate *</label>
            <input id="birthdate" type="date" name="birthdate" value="{{ old('birthdate') }}" autocomplete="bday" required>
            @error('birthdate', 'citizenIdRecovery')<div class="split-error">{{ $message }}</div>@enderror
        </div>
        <div class="split-field">
            <label for="barangay">Registered Barangay *</label>
            <select class="form-select" id="barangay" name="barangay" required>
                <option value="">Select barangay</option>
                @foreach($barangays as $barangay)
                    <option value="{{ $barangay }}" @selected(old('barangay') === $barangay)>{{ $barangay }}</option>
                @endforeach
            </select>
            @error('barangay', 'citizenIdRecovery')<div class="split-error">{{ $message }}</div>@enderror
        </div>
    </div>

    <div class="split-field">
        <label for="recovery-email">Email address *</label>
        <input id="recovery-email" type="email" name="email" value="{{ old('email') }}" autocomplete="email" required placeholder="you@example.com">
        @error('email', 'citizenIdRecovery')<div class="split-error">{{ $message }}</div>@enderror
    </div>

    <div class="split-callout">
        Not in the masterlist yet? Visit your Barangay or Municipal Hall.
    </div>

    <button type="submit" class="split-btn split-btn-navy">Email my Citizen ID</button>
</form>

<p class="split-footnote citizen-id-lookup-footnote">For your privacy, we won't confirm whether an account exists.</p>
@endsection
