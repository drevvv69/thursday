{{-- One concern with candidate ordinances: compare the text, then confirm, disapprove or reassign. --}}
@extends('layouts.staff')
@section('title', 'Concern Details')
@section('heading', $concern->reference)
@section('lead', 'Review concern information, supporting evidence, ordinance matches, and decision history.')
@section('crumb', 'Concern detail')
@section('crumb-parent', 'Assigned Concerns')
@section('crumb-parent-url', route('staff.concerns.index'))
@section('back-url', route('staff.concerns.index'))
@section('back-label', 'Back to assigned concerns')

@section('content')
@php
    $sel = $selected['match'];
    $hits = $selected['hits'];
    $isResolved = $concern->resolved_at !== null || $concern->triage_status === 'resolved';
    $isDisapproved = $concern->decision === 'rejected';
    $isReviewed = $concern->decision === 'confirmed' && ! $isResolved;
    $isFinalized = $concern->reviewed_at !== null || $isResolved
        || in_array($concern->decision, ['confirmed', 'rejected', 'unmatched'], true);
    $isStaffDecisionMaker = auth()->user()?->isStaff() && $canDecide;
    $displayStatus = $isResolved
        ? 'Resolved'
        : ($isDisapproved ? 'Disapproved' : ($isReviewed ? 'Reviewed' : $concern->staffStatus()[0]));
    $statusTone = match ($displayStatus) {
        'Reviewed' => 'reviewed',
        'Resolved' => 'resolved',
        'Disapproved' => 'disapproved',
        default => 'pending',
    };
    $isDecisionTabDefault = $isStaffDecisionMaker && $isReviewed;
    $showResolveCard = (bool) ($isStaffDecisionMaker && $isReviewed);
    $strikeCount = (int) ($concern->user?->violation_count ?? 0);
    $strikeApplied = $concern->userViolations->contains(fn ($violation) => $violation->status !== 'dismissed');
    $isEnvironmentConcern = $concern->isEnvironmentRelated();
    $defaultAssignedOffice = in_array($concern->assigned_to, $endorsementOffices, true)
        ? $concern->assigned_to
        : ($endorsementOffices[0] ?? '');
    $defaultSlaTier = in_array((int) $concern->sla_tier_days, [3, 7, 20], true)
        ? (int) $concern->sla_tier_days
        : 7;
@endphp
<div class="staff-concern-detail-layout">
  <div class="staff-concern-main-column">
    @include('staff.concerns.partials.detail-overview', [
        'concern' => $concern,
        'photoAvailable' => $photoAvailable,
    ])
    <div class="staff-concern-tabs" data-tabs data-initial="{{ $isDecisionTabDefault ? 'decision' : 'ordinances' }}">
      <div class="tabs" role="tablist" aria-label="Concern review sections">
        <button type="button" data-tab="ordinances" role="tab" aria-controls="concern-ordinances" aria-selected="{{ $isDecisionTabDefault ? 'false' : 'true' }}">Ordinances</button>
        <button type="button" data-tab="decision" role="tab" aria-controls="concern-decision" aria-selected="{{ $isDecisionTabDefault ? 'true' : 'false' }}">Decision</button>
      </div>
      <section class="card staff-detail-card staff-detail-ordinances {{ $concern->matchedOrdinance || $concern->decision === 'confirmed' ? 'has-ordinance' : 'no-ordinance' }}" data-panel="ordinances" id="concern-ordinances" role="tabpanel" @if($isDecisionTabDefault) hidden @endif>
        <h2>Suggested ordinances</h2>
        <p class="muted small">Select an ordinance to compare its relevant section with this concern.</p>
        <div class="staff-detail-candidates">
          @foreach($cands as $c)
            @php
              $m = $c['match'];
              $confidenceClass = match ($m->confidence) {
                  'high' => 'green',
                  'medium' => 'amber',
                  default => 'gray',
              };
            @endphp
            <a class="cand {{ $m->ordinance_id === $sel->ordinance_id ? 'selected' : '' }}" href="{{ route('staff.concerns.show', [$concern, 'o' => $m->ordinance_id]) }}">
              <h3>{{ $m->ordinance->title }}</h3>
              <div class="muted small">{{ $m->ordinance->number }}</div>
              <div class="pct" aria-label="{{ $m->percent }}% match, {{ ucfirst($m->confidence) }} confidence">
                <div class="bar" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="{{ $m->percent }}"><i style="width:{{ $m->percent }}%"></i></div>
                <strong>{{ $m->percent }}% Match</strong>
                <span class="badge {{ $confidenceClass }}">{{ ucfirst($m->confidence) }}</span>
              </div>
              @include('staff.concerns.partials.match-breakdown', ['breakdown' => $c['breakdown']])
            </a>
          @endforeach
        </div>
        <section class="staff-detail-comparison" aria-labelledby="ordinance-comparison-title">
          <h3 id="ordinance-comparison-title">Ordinance comparison</h3>
          @if($section)
            <div class="eyebrow mt">Section {{ $section['n'] }}: {{ $section['title'] }} · {{ $sel->ordinance->title }}</div>
            <div class="section-text">{!! \App\Support\Highlight::words($section['text'], $hits) !!}</div>
          @else
            <p class="muted mt">No specific section was identified for this ordinance.</p>
          @endif
          <div class="callout">
            <b>Why this match was suggested ({{ $sel->percent }}%)</b>
            @include('staff.concerns.partials.match-breakdown', ['breakdown' => $selected['breakdown']])
            This weighted rule-based suggestion is for review; staff should read the section and decide whether it fits.
          </div>
        </section>
      </section>
      <div data-panel="decision" id="concern-decision" role="tabpanel" @unless($isDecisionTabDefault) hidden @endunless>
        @include('staff.concerns.partials.decision-summary', [
            'concern' => $concern,
            'isEnvironmentConcern' => $isEnvironmentConcern,
            'isResolved' => $isResolved,
            'isDisapproved' => $isDisapproved,
            'isReviewed' => $isReviewed,
            'displayStatus' => $displayStatus,
            'statusTone' => $statusTone,
            'strikeApplied' => $strikeApplied,
            'strikeCount' => $strikeCount,
        ])
        @if($canDecide && ! $isFinalized)
          <section class="card staff-detail-card">
            <h2>Review decision</h2>
            <form method="POST" action="{{ route('staff.concerns.decide', $concern) }}">
              @csrf
              <input type="hidden" name="ordinance_id" value="{{ $sel->ordinance_id }}">
              <div class="decision-routing-grid">
                <div>
                  <label for="decision-assigned-to">Target office *</label>
                  <select class="form-select" id="decision-assigned-to" name="assigned_to" required>
                    @foreach($endorsementOffices as $office)
                      <option value="{{ $office }}" @selected(old('assigned_to', $defaultAssignedOffice) === $office)>{{ $office }}</option>
                    @endforeach
                  </select>
                  @error('assigned_to')<div class="error" role="alert">{{ $message }}</div>@enderror
                </div>
                <div>
                  <label for="decision-sla-tier">Resolution target *</label>
                  <select class="form-select" id="decision-sla-tier" name="sla_tier_days" required>
                    @foreach([3, 7, 20] as $days)
                      <option value="{{ $days }}" @selected((int) old('sla_tier_days', $defaultSlaTier) === $days)>{{ $days }} working days</option>
                    @endforeach
                  </select>
                  @error('sla_tier_days')<div class="error" role="alert">{{ $message }}</div>@enderror
                </div>
              </div>
              <label for="note">Message *</label>
              <textarea id="note" name="note" maxlength="500" required placeholder="Add a message for the activity log">{{ old('note') }}</textarea>
              @error('decision')<div class="error" role="alert">{{ $message }}</div>@enderror
              <div class="staff-detail-actions">
                <button class="btn primary" type="submit" name="action" value="confirm">{{ $isEnvironmentConcern ? 'Approve concern' : 'Confirm match' }}</button>
                <button class="btn danger" type="button" data-open="disapproveConcern">Disapprove concern</button>
                @unless($isEnvironmentConcern)<button class="btn outline" type="button" data-open="reassign">Reassign</button>@endunless
              </div>
            </form>
          </section>
        @else
          <p class="muted mt">{{ $isReviewed && $isStaffDecisionMaker ? 'The decision is finalized. Record the verified field outcome below.' : ($isFinalized ? 'This decision is finalized and the audit record is read-only.' : 'This concern can be viewed but not edited from your account.') }}</p>
        @endif
      </div>
    </div>
  </div>
  <div class="staff-concern-evidence-column">
    @include('staff.concerns.partials.detail-evidence', ['concern' => $concern, 'photoAvailable' => $photoAvailable, 'hits' => $hits])
    @unless($showResolveCard)
      @include('staff.concerns.partials.activity-timeline-card', ['concern' => $concern])
    @endunless
  </div>
</div>
@if($showResolveCard)
  <div class="staff-concern-resolution-row">
    @include('staff.concerns.partials.resolve-card', ['concern' => $concern])
    @include('staff.concerns.partials.activity-timeline-card', ['concern' => $concern])
  </div>
@endif
@endsection

@push('modals')
@if($canDecide && ! $isFinalized)
  @include('staff.concerns.partials.disapprove-modal', ['concern' => $concern])
@endif
{{-- Reassign pop-up --}}
@if($canDecide && ! $isFinalized && ! $isEnvironmentConcern)
<div class="modal-back {{ $errors->hasAny(['assigned_to', 'reason']) ? 'open' : '' }}" id="reassign" role="dialog" aria-modal="true" aria-labelledby="rTitle">
  <form class="modal" method="POST" action="{{ route('staff.concerns.reassign', $concern) }}">
    @csrf
    <div class="modal-head"><h2 id="rTitle">Reassign concern</h2><button type="button" data-close aria-label="Close">×</button></div>
    <div class="callout"><b>Current assignment</b>{{ $concern->assigned_to ?: 'Not yet assigned (Municipal Planning and Development Office handles it by default).' }}</div>

    <label for="rTo">Assign to</label>
    <select class="form-select" id="rTo" name="assigned_to">@foreach($offices as $o)<option @selected(old('assigned_to') === $o)>{{ $o }}</option>@endforeach</select>

    <label for="rWhy">Reason for reassignment *</label>
    <textarea id="rWhy" name="reason" maxlength="500" placeholder="Why should this concern go to another office?">{{ old('reason') }}</textarea>

    <div class="callout mt" style="font-size:11px">The new office will see this reason in the activity log. The citizen's status page does not change.</div>
    <div class="modal-actions">
      <button class="btn" type="button" data-close>Cancel</button>
      <button class="btn primary" type="submit">Confirm reassignment</button>
    </div>
  </form>
</div>
@endif
@endpush
