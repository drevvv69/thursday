<section class="card staff-detail-card concern-decision-summary is-{{ $statusTone }}">
  <h2>{{ $isEnvironmentConcern ? 'Concern decision' : 'Staff decision' }}</h2>
  @if($isResolved)
    <div class="concern-decision-status">
      <strong>Resolved</strong>
      <span>DATE RESOLVED</span>
      @if($concern->resolved_at)
        <time datetime="{{ $concern->resolved_at->toDateString() }}">{{ $concern->resolved_at->format('d M Y') }}</time>
      @else
        <span class="concern-resolution-date-unavailable">Not recorded</span>
      @endif
    </div>
  @elseif($isDisapproved)
    <div class="concern-decision-status">
      <strong>Disapproved</strong>
      <p><b>Rejection reason:</b> {{ $concern->rejection_reason ?: 'No rejection reason recorded.' }}</p>
      @if($strikeApplied && $strikeCount > 0)
        <span class="concern-decision-strike">Strike count: {{ $strikeCount }}</span>
      @endif
    </div>
  @elseif($isReviewed)
    <div class="concern-decision-status">
      <strong>{{ $isEnvironmentConcern ? 'Concern approved and endorsed' : 'Match confirmed and endorsed' }}</strong>
      @if($concern->matchedOrdinance)
        <p>{{ $concern->matchedOrdinance->displayLabel() }}</p>
      @endif
      <div class="concern-sla-details">
        @if(in_array((int) $concern->sla_tier_days, [3, 7, 20], true))
          <span class="concern-sla-pill">RA 11032 SLA target: {{ (int) $concern->sla_tier_days }} working days</span>
        @else
          <span class="concern-sla-pill">RA 11032 SLA target: Not recorded</span>
        @endif
        <span>Due {{ $concern->ra11032_deadline_at?->format('d M Y') ?? 'date not recorded' }}</span>
      </div>
    </div>
  @else
    <div class="concern-decision-status">
      <strong>{{ $displayStatus }}</strong>
      <p>{{ $displayStatus === 'No ordinance found' ? 'No ordinance candidate was identified; manual review is required.' : 'Awaiting MENRO field triage and review.' }}</p>
    </div>
  @endif
</section>
