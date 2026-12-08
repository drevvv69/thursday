@extends('layouts.citizen')
@section('title', 'Track a concern')
@section('crumb', 'Track a concern')
@section('crumb-parent', 'My concerns')
@section('crumb-parent-url', route('citizen.dashboard'))
@if($concern)
  @section('back-url', route('concerns.status'))
  @section('back-label', 'Back to recent concerns')
@endif

@section('content')
<div class="status-page">
  <div class="status-page-heading">
    <div>
      <h1>Track a concern</h1>
      <p>Enter a reference number to see its latest status and review progress.</p>
    </div>
    @if($concern)
      <button class="btn status-print no-print" type="button" onclick="window.print()">Print status</button>
    @endif
  </div>

  <form class="card status-search" method="GET" action="{{ route('concerns.status') }}">
    <label class="visually-hidden" for="refInput">Reference number</label>
    <input type="text" id="refInput" name="ref" value="{{ $ref }}" placeholder="Enter reference number" autocomplete="off">
    <button type="submit" class="btn primary">Check status</button>
  </form>

  @if($concern)
    @php
        $cats = config('concerns.categories');
        $submittedAt = $concern->submitted_at->timezone('Asia/Manila');
        $stages = [
            ['at' => $concern->submitted_at, 'name' => 'Received', 'done' => 'Report recorded', 'wait' => 'Awaiting receipt'],
            ['at' => $concern->analyzed_at, 'name' => 'Analyzed', 'done' => 'Details analyzed', 'wait' => 'Awaiting analysis'],
            ['at' => $concern->matched_at, 'name' => 'Matched', 'done' => 'Match found', 'wait' => 'Awaiting match'],
            ['at' => $concern->reviewed_at, 'name' => 'Reviewed', 'done' => 'Review complete', 'wait' => 'Awaiting staff review'],
        ];
        $last = $concern->lastStage();
        $summary = [
            0 => ['Awaiting analysis', 'Your report is recorded. No action is needed while analysis begins.'],
            1 => ['Awaiting ordinance matching', 'Analysis is complete. A local ordinance match is being checked.'],
            2 => ['Awaiting municipal staff review', 'A potential match was found and is waiting for staff review.'],
            3 => ['Review complete', 'Municipal staff have reviewed your concern.'],
        ][$last];
        if ($concern->decision === 'rejected') {
            $summary = ['Concern disapproved', $concern->rejection_reason ?: 'A reason was not provided.'];
        } elseif ($concern->decision === 'unmatched') {
            $summary = ['Unmatched', 'No ordinance match was found for this concern.'];
        }
        $badge = $concern->decision === 'rejected'
            ? ['Disapproved', 'rejected']
            : ($concern->decision === 'unmatched'
                ? ['Unmatched', 'gray']
                : ($last === 0 ? ['Received', 'received'] : ($last === 3 ? ['Reviewed', 'reviewed'] : ['Needs review', 'review'])));
        $violationActions = $concern->decision === 'rejected'
            ? $concern->userViolations()->pluck('action_taken')->filter()->unique()->values()->all()
            : [];
        $violationWarning = null;
        if (in_array('account_suspended', $violationActions, true)) {
            $violationWarning = 'Your account is suspended after this violation.';
        } elseif (in_array('7_day_cooldown', $violationActions, true)) {
            $violationWarning = 'A 7-day submission cooldown is active after this violation.';
        } elseif (in_array('warning', $violationActions, true)) {
            $violationWarning = 'A violation warning has been recorded for this submission.';
        }
        $reviewedBy = $concern->reviewedBy;
        $reviewOffice = $concern->assigned_to ?: implode(' • ', $concern->primaryReviewers());
        if ($reviewOffice === '' && $reviewedBy) {
            $reviewOffice = $reviewedBy->committeeAssignments
                ->pluck('name')
                ->filter()
                ->implode(' • ');
        }
    @endphp

    <div class="status-results">
      <section class="card status-progress-card" aria-labelledby="status-progress-title">
        <div class="status-card-heading">
          <div>
            <p class="status-eyebrow">Concern status</p>
            <h2 class="status-reference">{{ $concern->reference }}</h2>
          </div>
          <span class="badge {{ $badge[1] }}">{{ $badge[0] }}</span>
        </div>

        <h3 class="status-section-title" id="status-progress-title">Review progress</h3>
        <div class="progress">
          @foreach($stages as $i => $stage)
            @php
                $done = $i <= $last;
                $stepClass = $i < $last ? 'done' : ($i === $last ? 'current' : '');
                $stepDate = $stage['at'] ? $stage['at']->timezone('Asia/Manila') : null;
                $showStepDate = $done && $stepDate && $stepDate->toDateString() !== $submittedAt->toDateString();
            @endphp
            <div class="p-step {{ $stepClass }}">
              <div class="p-dot" aria-hidden="true">{{ $stepClass === 'done' ? '✓' : '' }}</div>
              <h4>{{ $stage['name'] }}</h4>
              <p>{{ $done ? $stage['done'] : $stage['wait'] }}</p>
              @if($showStepDate)
                <time datetime="{{ $stepDate->toDateString() }}">{{ $stepDate->format('M j') }}</time>
              @endif
            </div>
          @endforeach
        </div>

        <div class="status-banner {{ $concern->decision === 'rejected' ? 'rejected' : '' }}" role="{{ $concern->decision === 'rejected' ? 'alert' : 'status' }}">
          <b>{{ $summary[0] }}</b>
          <p>{{ $summary[1] }}</p>
          @if($violationWarning)
            <small><strong>Warning:</strong> {{ $violationWarning }}</small>
          @endif
          @if($concern->reviewed_at && $reviewedBy)
            <small><strong>{{ $concern->decision === 'rejected' ? 'Disapproved by:' : 'Reviewed by:' }}</strong> {{ $reviewedBy->name }} · {{ $reviewedBy->roleLabel() }}</small>
          @endif
          @if($concern->reviewed_at && $reviewOffice !== '')
            <small><strong>Office / Committee:</strong> {{ $reviewOffice }}</small>
          @endif
          @if($concern->reports_count > 1)
            <small>{{ $concern->reports_count }} residents also reported this concern.</small>
          @endif
        </div>
        <p class="status-footnote">Note: Ordinance matches are automated suggestions pending staff review.</p>
      </section>

      <aside class="card status-summary-card" aria-labelledby="submitted-concern-title">
        <div class="status-summary-heading">
          <h2 id="submitted-concern-title">Submitted concern</h2>
          <p>Submitted: {{ $submittedAt->format('M j, Y') }} • {{ $submittedAt->format('g:i A') }}</p>
        </div>
        <h3 class="status-summary-title">{{ $concern->title ?: 'Concern report' }}</h3>
        <p class="status-summary-description">{{ $concern->description }}</p>
        <div class="status-summary-field">
          <span>Barangay</span>
          <strong>{{ $concern->barangay }}</strong>
        </div>
        @if($concern->categoryKeys())
          <div class="chips status-categories">
            @foreach($concern->categoryKeys() as $key)
              @if(isset($cats[$key]))
                <span class="chip {{ $cats[$key]['cls'] }}">{{ $cats[$key]['label'] }}</span>
              @endif
            @endforeach
          </div>
        @endif
        @if($photoAvailable)
          <figure class="status-photo-preview">
            <img src="{{ route('concerns.photo', $concern) }}" alt="Attached photo for {{ $concern->reference }}" loading="lazy">
            <figcaption class="status-photo-badge">
              <svg viewBox="0 0 24 24" aria-hidden="true"><rect x="3" y="4" width="18" height="16" rx="2"/><circle cx="8.5" cy="9" r="1.5"/><path d="m21 15-5-5L5 20"/></svg>
              1 Photo attached
            </figcaption>
          </figure>
        @else
          <span class="status-photo-badge status-no-photo">No photo attached</span>
        @endif
      </aside>
    </div>
  @elseif($ref !== '')
    <div class="card not-found">
      <h2>We couldn't find that reference number</h2>
      <p>No concern of yours matches “{{ $ref }}”. Check for typos and make sure you entered the full number from your receipt.</p>
    </div>
  @endif

  @if(!$concern && $ref === '' && $mine->isEmpty())
    <div class="card dashboard-empty-state" role="status">
      <h2>No concerns yet</h2>
      <p>Your submitted concerns and their review progress will appear here.</p>
      <a class="btn primary" href="{{ route('concerns.create') }}">Submit your first concern</a>
    </div>
  @endif

  @if(!$concern && $mine->isNotEmpty())
    <section class="card mine">
      <h2>Your recent concerns</h2>
      @foreach($mine as $recentConcern)
        @php
            $recentStatus = $recentConcern->decision === 'rejected'
                ? ['Disapproved', 'rejected']
                : ($recentConcern->decision === 'unmatched'
                    ? ['Unmatched', 'gray']
                    : ($recentConcern->lastStage() === 0
                        ? ['Received', 'received']
                        : ($recentConcern->lastStage() === 3 ? ['Reviewed', 'reviewed'] : ['Needs review', 'review'])));
        @endphp
        <a class="row recent-concern-row" href="{{ route('concerns.status', ['ref' => $recentConcern->reference]) }}">
          <span class="recent-concern-main"><b>{{ $recentConcern->reference }}</b><span class="muted">{{ $recentConcern->barangay }}</span></span>
          <span class="badge {{ $recentStatus[1] }}">{{ $recentStatus[0] }}</span>
          <span class="muted recent-concern-date">{{ $recentConcern->submitted_at->format('j M Y') }}</span>
          <span class="recent-concern-view">View <span aria-hidden="true">→</span></span>
        </a>
      @endforeach
    </section>
  @endif

  @if(!$concern)
    <div class="actions no-print status-page-actions">
      <a class="btn" href="{{ route('concerns.create') }}">Submit another concern</a>
    </div>
  @endif
</div>
@endsection
