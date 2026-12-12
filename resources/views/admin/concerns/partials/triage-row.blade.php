@php
    $currentStrikes = (int) $concern->current_strikes_count;
    $bestMatch = $concern->matches
        ->sortByDesc('score')
        ->first(fn ($match) => $match->ordinance?->isMatchingEligible());
    $matchedOrdinance = $concern->matchedOrdinance?->isMatchingEligible()
        ? $concern->matchedOrdinance
        : ($bestMatch?->ordinance?->isMatchingEligible() ? $bestMatch->ordinance : null);
    $eo6Urgency = $concern->eo6_deadline_at === null
        ? 'unknown'
        : ($concern->eo6_deadline_at->isPast()
            ? 'overdue'
            : ($concern->eo6_deadline_at->lte(now()->addHours(24)) ? 'nearing' : 'on-track'));
@endphp
<tr class="triage-row triage-row--{{ $eo6Urgency }}">
  <td><input type="checkbox" class="form-check-input" data-triage-select value="{{ $concern->id }}" data-reference="{{ $concern->reference }}" aria-label="Select ticket {{ $concern->reference }}" @disabled(!in_array($concern->triage_status, ['pending_review', 'in_progress'], true))></td>
  <td>
    <strong class="triage-reference">{{ $concern->reference }}</strong>
    <span class="triage-subtext">{{ $concern->submitted_at?->timezone('Asia/Manila')->format('d M Y, h:i A') }} PHT</span>
  </td>
  <td>
    @if($concern->photo_path)
      <img class="triage-photo-thumb" src="{{ route('admin.concerns.photo', $concern) }}" alt="Photo evidence for {{ $concern->reference }}" loading="lazy">
    @else
      <span class="triage-no-photo">No photo</span>
    @endif
  </td>
  <td>
    <strong class="triage-title" title="{{ $concern->title }}">{{ $concern->title ?: 'Concern report' }}</strong>
    <span class="triage-subtext">{{ $concern->incidentBarangay?->name ?: $concern->barangay }}</span>
    @foreach($concern->categoryKeys() as $key)
      <span class="badge text-bg-light">{{ config('concerns.categories.'.$key.'.label', ucfirst($key)) }}</span>
    @endforeach
  </td>
  <td>
    @if($matchedOrdinance)
      <span class="triage-title">{{ $matchedOrdinance->displayLabel() }}</span>
      @if($bestMatch)
        @php
          $confidenceClass = $bestMatch->percent >= 75
            ? 'triage-confidence--high'
            : ($bestMatch->percent >= 50 ? 'triage-confidence--moderate' : 'triage-confidence--low');
        @endphp
        <span class="triage-confidence {{ $confidenceClass }}">WSM {{ $bestMatch->percent }}%</span>
      @endif
    @else
      <span class="text-secondary">No match yet</span>
    @endif
  </td>
  <td>
    <span>{{ $concern->user?->name ?: 'Unknown citizen' }}</span>
    @if($concern->user?->isVerifiedCitizen())
      <span class="badge text-bg-success">Verified</span>
    @else
      <span class="badge text-bg-warning">Review account</span>
    @endif
    @if($currentStrikes >= 1)
      <span class="badge {{ $currentStrikes >= 3 ? 'text-bg-danger' : 'text-bg-warning' }}">
        {{ $currentStrikes }}/3 strikes
      </span>
    @endif
  </td>
  <td>
    @if($concern->triage_status === 'pending_review' && $concern->eo6_deadline_at)
      <span class="eo6-countdown" data-deadline="{{ $concern->eo6_deadline_at->toIso8601String() }}">—</span>
      <span class="triage-subtext">{{ $eo6Urgency === 'overdue' ? 'Overdue' : ($eo6Urgency === 'nearing' ? 'Due within 24h' : '72-hour response') }}</span>
    @elseif($concern->triage_status !== 'pending_review')
      <span class="badge text-bg-success">Initial triage complete</span>
    @else
      <span class="text-secondary">Not set</span>
    @endif
    @if($concern->ra11032_deadline_at)
      <span class="triage-subtext">Resolution: {{ $concern->ra11032_deadline_at->timezone('Asia/Manila')->format('d M Y') }} ({{ $concern->sla_tier_days }} working days)</span>
    @endif
  </td>
  <td>
    <span class="badge {{ match($concern->triage_status) {
      'pending_review' => 'text-bg-warning',
      'in_progress' => 'text-bg-primary',
      'duplicate' => 'text-bg-info',
      'rejected' => 'text-bg-danger',
      'resolved' => 'text-bg-success',
      default => 'text-bg-secondary',
    } }}">{{ str_replace('_', ' ', ucfirst($concern->triage_status)) }}</span>
    @if($concern->masterTicket)
      <span class="triage-subtext">Master: {{ $concern->masterTicket->reference }}</span>
    @endif
    <button class="btn btn-sm btn-outline-primary mt-2" type="button" data-bs-toggle="modal" data-bs-target="#triage-{{ $concern->id }}">Inspect</button>
  </td>
</tr>
