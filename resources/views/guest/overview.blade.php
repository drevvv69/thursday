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

  <section class="card dashboard-recent" aria-labelledby="guest-recent-concerns-title">
    <div class="card-head">
      <div>
        <p class="dashboard-eyebrow">Community activity</p>
        <h2 id="guest-recent-concerns-title">Recent public concerns</h2>
      </div>
      <a class="btn" href="{{ route('guest.track') }}">View public tracker</a>
    </div>
    <p class="guest-public-privacy-note">For privacy, public listings omit reporter names, report references, descriptions, and street addresses.</p>
    @if($recentConcerns->isEmpty())
      <div class="dashboard-empty-state" role="status">
        <h3>No public concerns yet</h3>
        <p>Community concern updates will appear here when reports are recorded.</p>
      </div>
    @else
      <div class="table-wrap">
        <table class="dtable responsive-table guest-public-table">
          <caption>Recent anonymized public concerns</caption>
          <thead>
            <tr>
              <th scope="col">CONCERN TYPE</th>
              <th scope="col">BARANGAY</th>
              <th scope="col">REPORTED</th>
              <th scope="col">STATUS</th>
            </tr>
          </thead>
          <tbody>
            @foreach($recentConcerns as $concern)
              @include('guest.partials.concern-row', ['concern' => $concern])
            @endforeach
          </tbody>
        </table>
      </div>
    @endif
  </section>
</div>
@endsection
