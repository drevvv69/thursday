@php
    $categories = config('concerns.categories');
    $categoryLabels = collect($concern->categoryKeys())
        ->map(fn ($key) => $categories[$key]['label'] ?? ucfirst($key));
    $detailTitle = $concern->getAttribute('title') ?: $categoryLabels->first() ?: 'Concern report';
    $primaryReviewers = $concern->primaryReviewers();
    $staffStatus = $concern->staffStatus();
    $isEnvironmentConcern = $concern->isEnvironmentRelated();
    $canDecide = ! $isEnvironmentConcern || auth()->user()->isEnvironmentCommitteeMember();
    $mapLocation = trim((string) $concern->location) ?: 'Near '.$concern->barangay;
    $coordinates = $concern->latitude !== null && $concern->longitude !== null
        ? number_format((float) $concern->latitude, 4, '.', '').', '.number_format((float) $concern->longitude, 4, '.', '')
        : null;
    if ($coordinates) {
        $mapLocation = preg_replace('/\s*\(map pin:\s*[-\d.]+\s*,\s*[-\d.]+\)\s*$/i', '', $mapLocation);
    }
    $reviewerLabels = collect($primaryReviewers)->map(fn ($reviewer) => str_contains($reviewer, 'MENRO')
        ? 'MENRO'
        : (str_starts_with($reviewer, 'Committee on Environmental Protection')
            ? 'Committee on Environmental Protection'
            : $reviewer));
@endphp



<section class="card staff-detail-card">
  <div class="staff-detail-topline">
    <h2 class="staff-detail-info-heading">Concern information</h2>
    <span class="staff-detail-status {{ $staffStatus[1] }}">{{ $staffStatus[0] }}</span>
  </div>

  <h2 class="staff-detail-title">{{ $detailTitle }}</h2>
  <div class="staff-detail-metadata">
    <p>Submitted on {{ $concern->submitted_at->format('M j, Y') }} <span aria-hidden="true">•</span> Concern Barangay: {{ $concern->barangay }}</p>
    <p>Submitted by: {{ $concern->user?->name ?: 'Account unavailable' }} <span aria-hidden="true">•</span> Registered barangay: {{ $concern->registered_barangay ?: ($concern->user?->barangay?->name ?: 'Not recorded') }}</p>
  </div>
  @if($concern->assigned_to)
    <p class="staff-detail-assignment">Assigned to: {{ $concern->assigned_to }}</p>
  @endif

  <div class="staff-detail-facts">
    <div class="staff-detail-fact">
      <span class="staff-detail-label">Category</span>
      <span class="staff-detail-value">{{ $categoryLabels->implode(' • ') }}</span>
    </div>
    <div class="staff-detail-fact">
      <span class="staff-detail-label">Map Pin</span>
      <span class="staff-detail-value">{{ $mapLocation }}{{ $coordinates ? ' ('.$coordinates.')' : '' }}</span>
    </div>
    <div class="staff-detail-fact">
      <span class="staff-detail-label">Primary Reviewers</span>
      <span class="staff-detail-value" title="{{ implode('; ', $primaryReviewers) }}">{{ $reviewerLabels->isNotEmpty() ? $reviewerLabels->implode(' • ') : 'Not assigned' }}</span>
    </div>
  </div>

  @if($isEnvironmentConcern)
    <div class="staff-detail-permission {{ $canDecide ? 'is-allowed' : 'is-restricted' }}" role="status">
      @if($canDecide)
        You are assigned to the Environment Committee and may approve or disapprove this concern.
      @else
        View only: only SB members assigned to the Environment Committee may approve or disapprove this concern.
      @endif
    </div>
  @endif
</section>
