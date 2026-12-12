<div class="match-breakdown" aria-label="Match score breakdown">
  @forelse($breakdown->filter(fn ($criterion) => ($criterion['points'] ?? 0) > 0) as $criterion)
    <span class="match-breakdown-pill">
      <span>{{ $criterion['label'] }}@if($criterion['keywords']) ({{ implode(', ', $criterion['keywords']) }})@endif</span>
      <strong>+{{ $criterion['points'] }}%</strong>
    </span>
  @empty
    <span class="muted small">Detailed breakdown unavailable for this saved match.</span>
  @endforelse
</div>
