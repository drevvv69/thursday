@php
    $currentStrikes = (int) $concern->current_strikes_count;
    $bestMatch = $concern->matches
        ->sortByDesc('score')
        ->first(fn ($match) => $match->ordinance?->isMatchingEligible());
    $matchedOrdinance = $concern->matchedOrdinance?->isMatchingEligible()
        ? $concern->matchedOrdinance
        : ($bestMatch?->ordinance?->isMatchingEligible() ? $bestMatch->ordinance : null);
    $confidenceClass = match ($bestMatch?->confidence) {
        'high' => 'triage-confidence--high',
        'medium' => 'triage-confidence--moderate',
        'low' => 'triage-confidence--low',
        default => null,
    };
    $eo6Urgency = $concern->eo6_deadline_at === null
        ? 'unknown'
        : ($concern->eo6_deadline_at->isPast()
            ? 'overdue'
            : ($concern->eo6_deadline_at->lte(now()->addHours(24)) ? 'nearing' : 'on-track'));
    $quickOffice = collect($concern->primaryReviewers())
        ->merge([
            'Municipal Engineering Office',
            'Municipal Health Office',
            'Municipal Disaster Risk Reduction and Management Office',
            'Barangay Captain of '.$concern->barangay,
        ])
        ->unique()
        ->values()
        ->first() ?: 'Municipal Engineering Office';
@endphp
<tr class="triage-row triage-row--{{ $eo6Urgency }}">
  <td class="triage-ticket-cell">
    <div class="triage-ticket-layout">
      @if($concern->photo_path)
        <button type="button" class="triage-photo-button" data-triage-photo-url="{{ route('admin.concerns.photo', $concern) }}" aria-label="Open full-size evidence photo">
          <img class="triage-photo-thumb" src="{{ route('admin.concerns.photo', $concern) }}" alt="Photo evidence for {{ $concern->reference }}" loading="lazy">
        </button>
      @else
        <span class="triage-no-photo" aria-label="No photo">
          <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 7h3l1.5-2h7L17 7h3v12H4z"/><circle cx="12" cy="13" r="3.5"/></svg>
        </span>
      @endif
      <div class="triage-ticket-copy">
        <strong class="triage-reference">{{ $concern->reference }}</strong>
        <span class="triage-subtext">{{ $concern->submitted_at?->timezone('Asia/Manila')->format('d M Y, h:i A') }}</span>
      </div>
    </div>
  </td>
  <td class="triage-concern-cell">
    <strong class="triage-title" title="{{ $concern->title }}">{{ $concern->title ?: 'Concern report' }}</strong>
    @php
      $categoryKey = $concern->categoryKeys()[0] ?? null;
      $categoryLabel = $categoryKey
        ? config('concerns.categories.'.$categoryKey.'.label', ucfirst($categoryKey))
        : 'Uncategorized';
    @endphp
    <span class="triage-subtext triage-concern-meta">{{ $concern->incidentBarangay?->name ?: $concern->barangay }} · {{ $categoryLabel }}</span>
    <span class="triage-citizen-line">
      <span>By {{ $concern->user?->name ?: 'Unknown citizen' }}</span>
      @if($currentStrikes >= 1)
        <span class="badge {{ $currentStrikes >= 3 ? 'text-bg-danger' : 'text-bg-warning' }}">{{ $currentStrikes }}/3 strikes</span>
      @endif
    </span>
  </td>
  <td class="triage-ordinance-cell">
    @if($bestMatch)
      <span class="triage-title">{{ $bestMatch->ordinance->displayLabel() }}</span>
      <span class="triage-confidence {{ $confidenceClass }}">WSM {{ $bestMatch->percent }}% · {{ ucfirst($bestMatch->confidence) }}</span>
      @if($matchedOrdinance && $matchedOrdinance->id !== $bestMatch->ordinance_id)
        <span class="triage-subtext">Staff-selected: {{ $matchedOrdinance->displayLabel() }}</span>
      @endif
    @elseif($matchedOrdinance)
      <span class="triage-title">{{ $matchedOrdinance->displayLabel() }}</span>
      <span class="triage-subtext">Staff-selected · no WSM suggestion</span>
    @else
      <span class="triage-pending-match">{{ $concern->analyzed_at ? 'No qualifying WSM match' : 'Pending WSM match' }}</span>
    @endif
  </td>
  <td class="triage-status-cell">
    <div class="triage-status-stack">
    @if($concern->triage_status === 'pending_review' && $concern->eo6_deadline_at)
      <span class="triage-sla-pill triage-sla-pill--{{ $eo6Urgency }}">
        {{ $eo6Urgency === 'overdue' ? 'Overdue' : ($eo6Urgency === 'nearing' ? 'Due within 24h' : 'Within 72h SLA') }}
      </span>
    @elseif($concern->triage_status !== 'pending_review')
      <span class="triage-sla-pill triage-sla-pill--complete">Initial triage complete</span>
    @else
      <span class="triage-sla-pill triage-sla-pill--unknown">SLA not set</span>
    @endif
    <span class="badge {{ match($concern->triage_status) {
      'pending_review' => 'text-bg-warning',
      'in_progress' => 'text-bg-primary',
      'duplicate' => 'text-bg-info',
      'rejected' => 'text-bg-danger',
      'resolved' => 'text-bg-success',
      default => 'text-bg-secondary',
    } }}">{{ str_replace('_', ' ', ucfirst($concern->triage_status)) }}</span>
    </div>
  </td>
  <td class="triage-action-cell">
    <div class="triage-quick-actions">
      @if($concern->triage_status === 'pending_review' && $matchedOrdinance)
        <form method="POST" action="{{ route('admin.concerns.endorse', $concern) }}" class="triage-quick-approve-form">
          @csrf
          <input type="hidden" name="sla_tier_days" value="7">
          <input type="hidden" name="assigned_to" value="{{ $quickOffice }}">
          <input type="hidden" name="matched_ordinance_id" value="{{ $matchedOrdinance->id }}">
          <button class="btn btn-sm triage-approve-btn" type="submit">Approve</button>
        </form>
      @endif
      <button class="btn btn-sm btn-outline-primary triage-inspect-btn" type="button" data-bs-toggle="modal" data-bs-target="#triage-{{ $concern->id }}">Inspect</button>
    </div>
  </td>
</tr>
