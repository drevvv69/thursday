@extends('layouts.citizen')
@section('title', 'Overview')
@section('crumb', 'Overview')

@section('content')
<div class="citizen-dashboard public-guest-dashboard">
  <section class="citizen-dashboard-hero" aria-labelledby="guest-dashboard-title">
    <div class="citizen-dashboard-hero-copy">
      <p class="citizen-dashboard-kicker"><span class="citizen-dashboard-kicker-dot" aria-hidden="true"></span><span>Municipality of Victoria · Citizen Portal</span></p>
      <h1 id="guest-dashboard-title">A better Victoria <span class="citizen-dashboard-hero-highlight">starts with you.</span></h1>
      <p class="citizen-dashboard-intro">Explore public concerns and municipal ordinances. Sign in when you’re ready to submit a concern or view your personal report updates.</p>
      <div class="citizen-dashboard-actions">
        <a class="btn citizen-dashboard-primary" href="{{ route('login', ['action' => 'submit-concern']) }}">Submit a concern <span aria-hidden="true">→</span></a>
        <a class="citizen-dashboard-secondary" href="{{ route('concerns.ordinances') }}">Browse ordinances <span aria-hidden="true">→</span></a>
      </div>
    </div>
  </section>

  <section class="dashboard-overview" aria-labelledby="guest-overview-title">
    <div class="dashboard-section-heading">
      <div>
        <p class="dashboard-eyebrow">Municipal overview</p>
        <h2 id="guest-overview-title">Public summary</h2>
      </div>
    </div>
    <div class="stats">
      <article class="card stat">
        <div class="lbl">Total Ordinances</div>
        <div class="num">{{ number_format($stats['ordinances']) }}</div>
        <div class="detail">Available in the public register</div>
      </article>
      <article class="card stat">
        <div class="lbl">Public Concerns</div>
        <div class="num">{{ number_format($stats['public_concerns']) }}</div>
        <div class="detail">Community reports recorded</div>
      </article>
    </div>
  </section>

</div>
@endsection
