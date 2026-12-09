@extends('layouts.citizen')
@section('title', 'Track a concern')
@section('crumb', 'Track a concern')
@section('main-container-class', 'guest-track-main-inner')

@section('content')
<div class="guest-track-page">
  <header class="guest-track-header">
    <h1 id="guest-tracker-title">Track a concern</h1>
    <p>Enter your unique reference number to track the status of your submitted report.</p>
  </header>

  <section class="card guest-track-search-card" aria-labelledby="guest-tracker-title">
    <form class="guest-concern-lookup-form guest-track-search-form" method="POST" action="{{ route('guest.track-concern') }}">
      @csrf
      <label class="visually-hidden" for="guest-track-reference">Reference Number</label>
      <div class="guest-track-input-wrap">
        <svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><circle cx="10.8" cy="10.8" r="6.8"/><path d="m16 16 4.5 4.5"/></svg>
        <input id="guest-track-reference" type="text" name="reference" value="{{ $trackingReference ?: old('reference') }}" placeholder="Enter Reference Number" maxlength="20" autocomplete="off" required>
      </div>
      <button class="btn primary" type="submit">Track</button>
    </form>
    @error('reference')
      <p class="guest-concern-feedback guest-concern-feedback-error" role="alert">{{ $message }}</p>
    @enderror
    <p class="guest-concern-help">Need to file a new report? <a href="{{ route('login', ['action' => 'submit-concern']) }}">Submit a Concern</a></p>
  </section>

  @if($trackingAttempted && $trackedConcern)
    @php
      $categories = config('concerns.categories', []);
      $categoryLabels = collect($trackedConcern->categories ?: [])
          ->map(fn ($category) => $categories[$category]['label'] ?? ucfirst(str_replace('_', ' ', (string) $category)))
          ->all();
      $publicStatus = match ($trackedConcern->decision) {
          'rejected' => 'Disapproved',
          'unmatched' => 'Unmatched',
          'confirmed' => 'Confirmed',
          default => $trackedConcern->statusLabel(),
      };
      $statusClass = match ($trackedConcern->decision) {
          'rejected' => 'rejected',
          'unmatched' => 'gray',
          'confirmed' => 'reviewed',
          default => $trackedConcern->statusClass(),
      };
      $reviewRemark = match ($trackedConcern->decision) {
          'rejected' => 'The report was not approved. Sign in as the report owner to view private remarks.',
          'unmatched' => 'Municipal staff did not confirm an ordinance match.',
          'confirmed' => 'Municipal staff confirmed the ordinance match.',
          default => $trackedConcern->reviewed_at ? 'Municipal staff completed the review.' : 'Municipal review is pending.',
      };
      $timeline = collect([
          ['label' => 'Report received', 'at' => $trackedConcern->submitted_at, 'note' => 'Your report was received.'],
          ['label' => 'Initial analysis', 'at' => $trackedConcern->analyzed_at, 'note' => 'Initial analysis was completed.'],
          ['label' => 'Ordinance matching', 'at' => $trackedConcern->matched_at, 'note' => 'Ordinance matching was updated.'],
          ['label' => 'Staff review', 'at' => $trackedConcern->reviewed_at, 'note' => $reviewRemark],
          ['label' => 'Resolved', 'at' => $trackedConcern->resolved_at, 'note' => 'The concern was marked resolved.'],
      ])->filter(fn ($event) => $event['at'] !== null)->values();
    @endphp
    <div class="guest-concern-result" role="status" aria-live="polite">
      <div class="guest-concern-result-heading">
        <div>
          <p class="dashboard-eyebrow">Concern status</p>
          <h2>{{ $trackedConcern->reference }}</h2>
        </div>
        <span class="badge {{ $statusClass }}">{{ $publicStatus }}</span>
      </div>
      <dl class="guest-concern-result-details">
        <div>
          <dt>Category</dt>
          <dd>{{ $categoryLabels ? implode(', ', $categoryLabels) : 'Not provided' }}</dd>
        </div>
        <div>
          <dt>Barangay</dt>
          <dd>{{ $trackedConcern->barangay }}</dd>
        </div>
        <div>
          <dt>Date submitted</dt>
          <dd>{{ $trackedConcern->submitted_at?->timezone('Asia/Manila')->format('M j, Y g:i A') ?? 'Not available' }}</dd>
        </div>
      </dl>
      @if($trackedConcern->matchedOrdinance)
        <div class="guest-concern-matched-ordinance">
          <h3>Matched ordinance</h3>
          <a href="{{ route('concerns.ordinance', $trackedConcern->matchedOrdinance) }}">
            {{ $trackedConcern->matchedOrdinance->number }} — {{ $trackedConcern->matchedOrdinance->title }}
          </a>
        </div>
      @endif
      <section class="guest-concern-timeline" aria-labelledby="guest-concern-timeline-title">
        <h3 id="guest-concern-timeline-title">Status timeline</h3>
        @if($timeline->isEmpty())
          <p class="muted small">No status updates are available yet.</p>
        @else
          <ol>
            @foreach($timeline as $event)
              <li>
                <span class="guest-concern-timeline-marker" aria-hidden="true"></span>
                <div>
                  <strong>{{ $event['label'] }}</strong>
                  <p>{{ $event['note'] }}</p>
                  <time datetime="{{ $event['at']->toIso8601String() }}">{{ $event['at']->timezone('Asia/Manila')->format('M j, Y g:i A') }}</time>
                </div>
              </li>
            @endforeach
          </ol>
        @endif
      </section>
      <p class="guest-concern-private-note">Reporter details and private review remarks are not shown here. Sign in as the report owner to view your full report.</p>
    </div>
  @elseif($trackingAttempted)
    <div class="guest-concern-feedback guest-concern-feedback-error guest-concern-not-found" role="alert">
      No concern found with that Reference Number. Please check your code and try again.
    </div>
  @endif
</div>
@endsection
