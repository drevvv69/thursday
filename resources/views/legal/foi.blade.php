@extends('layouts.legal')
@section('title', "People's Freedom of Information Manual")

@section('content')
<div class="legal-copy">
    <h1>Municipality of Victoria — People's Freedom of Information Manual</h1>
    <p class="legal-intro">This page explains how to access public records and submit a Freedom of Information (FOI) request to the Municipality of Victoria.</p>

    <h2>Public access to regulatory ordinances</h2>
    <p>Victoria Regulatory Ordinances available through the portal can be browsed on the <a href="{{ route('concerns.ordinances') }}">Ordinances page</a>. Other government records may be requested through the Municipal FOI Receiving Office.</p>

    <h2>How to request a record</h2>
    <ol>
        <li>Submit a request to the Municipal FOI Receiving Office and clearly describe the record you are seeking.</li>
        <li>Provide contact information so the office can acknowledge the request or ask for clarification.</li>
        <li>The standard response period is 15 working days from receipt under Executive Order No. 2 (s. 2016). If an extension or an FOI exception applies, the office will notify you as required by the applicable rules.</li>
    </ol>
    <p><strong>Municipal FOI Receiving Office:</strong> <a href="tel:0433984691">(043) 398-4691</a><br>Municipal Hall, Victoria, Oriental Mindoro</p>

    <h2>Privacy and protected information</h2>
    <p>Public access to an ordinance does not automatically make personal information in a concern report public. Reporter identities, account and contact details, and uploaded photographs are handled under the Data Privacy Act of 2012 (Republic Act No. 10173). The office will review requested records and may redact or withhold protected personal information where disclosure is restricted by the Act or applicable FOI exceptions, while considering access to any reasonably separable public portions.</p>
</div>
@endsection
