{{-- Recurring issue analysis: problems reported in several different months. --}}
@extends('layouts.staff')
@section('title', 'Recurring Issue Analysis')
@section('crumb', 'Recurring issue analysis')

@section('content')
@php
    $cats = config('concerns.categories');
    $o = ($selected && $selected['ordinance_id']) ? ($ordinances[$selected['ordinance_id']] ?? null) : null;
    $openGaps = $gaps->where('count', '>', 0);
@endphp
<div class="page-head">
  <div>
    <h1>Recurring issue analysis</h1>
    <p>Find problems that keep coming back, even where an ordinance already exists.</p>
  </div>
</div>

{{-- Needs your attention KPI summary cards --}}
<div class="attention-kpis attention-kpis-top" aria-label="Review queue and ordinance gap summary">
  <a class="attention-kpi due" href="{{ route('staff.concerns.index',['status'=>'Needs review']) }}" title="Concerns waiting 5 to 6 days">
    <span>Due soon</span><b>{{ $attention['due'] }}</b><small>Waiting 5–6 days</small>
  </a>
  <a class="attention-kpi overdue" href="{{ route('staff.concerns.index',['status'=>'Needs review']) }}" title="Concerns waiting 7 to 29 days">
    <span>Overdue</span><b>{{ $attention['overdue'] }}</b><small>Waiting 7–29 days</small>
  </a>
  <a class="attention-kpi critical" href="{{ route('staff.concerns.index',['status'=>'Needs review']) }}" title="Concerns waiting 30 days or more">
    <span>Critical</span><b>{{ $attention['critical'] }}</b><small>Waiting 30+ days</small>
  </a>
  <a class="attention-kpi gaps" href="{{ route('staff.concerns.index', ['status' => 'No ordinance found']) }}" title="View concerns with no ordinance match">
    <span>Ordinance gaps</span><b>{{ $openGaps->count() }}</b><small>Categories needing a match</small>
  </a>
</div>

<form class="filters card recurring-filters" method="GET" action="{{ route('staff.recurring') }}">
  <div><label for="fb">Barangay</label>
    <select class="form-select" id="fb" name="barangay"><option value="">All barangays</option>
      @foreach(collect(config('concerns.barangays'))->sort() as $b)<option value="{{ $b }}" @selected($barangay === $b)>{{ $b }}</option>@endforeach
    </select></div>
  <div><label for="fc">Category</label>
    <select class="form-select" id="fc" name="category"><option value="">All categories</option>
      @foreach($cats as $k => $c)@if(($c['selectable'] ?? true) || $k === 'other')<option value="{{ $k }}" @selected($category === $k)>{{ $c['label'] }}</option>@endif @endforeach
    </select></div>
  <div><label for="fd">Date range</label>
    <select class="form-select" id="fd" name="months"><option value="6" @selected($months === 6)>Last 6 months</option><option value="3" @selected($months === 3)>Last 3 months</option></select></div>
  <div class="btns"><button class="btn primary" type="submit">Apply</button></div>
</form>

<div class="recurring-layout">
  <section class="card flush recurring-issues" id="recurring-issues">
    <div class="recurring-section-heading">
      <h2>Issues recurring the longest</h2>
      <p class="muted small">Select a row to see details on the right.</p>
    </div>
    <div class="table-responsive table-wrap">
      <table class="table">
        <thead><tr><th>Description</th><th>Barangay</th><th>Category</th><th>First reported</th><th class="num">Times</th><th class="num">Months</th><th>Ordinance</th></tr></thead>
        <tbody>
        @forelse($issues as $r)
          @php $ro = $r['ordinance_id'] ? ($ordinances[$r['ordinance_id']] ?? null) : null; @endphp
          <tr class="clickable {{ $selected && $r['key'] === $selected['key'] ? 'sel' : '' }}"
              data-href="{{ route('staff.recurring', array_filter(['barangay' => $barangay, 'category' => $category, 'months' => $months, 'issue' => $r['key']])) }}"
              @if($selected && $r['key'] === $selected['key']) aria-current="true" @endif>
            <td><b>{{ $cats[$r['category']]['label'] }} concerns</b></td>
            <td>{{ $r['barangay'] }}</td>
            <td><div class="chips"><span class="chip {{ $cats[$r['category']]['cls'] }}">{{ $cats[$r['category']]['label'] }}</span></div></td>
            <td>{{ $r['first']->format('d M Y') }}</td>
            <td class="num">{{ $r['times'] }}</td><td class="num">{{ $r['span'] }}</td>
            <td>@if($ro)<a href="{{ route('staff.ordinances.show', $ro) }}">{{ $ro->number }}</a>@else<span class="muted">—</span>@endif</td>
          </tr>
        @empty
          <tr><td colspan="7" class="recurring-empty-row">No recurring issues match these filters.</td></tr>
        @endforelse
        </tbody>
      </table>
    </div>
  </section>

  <aside class="card recurring-details" id="recurring-details" aria-live="polite">
    <h2>Details</h2>
    @if($selected)
      <div class="eyebrow">Selected issue</div>
      <h3 class="recurring-detail-title">{{ $cats[$selected['category']]['label'] }} concerns</h3>
      <div class="mt">
        <div class="kv"><span>Barangay</span><b>{{ $selected['barangay'] }}</b></div>
        <div class="kv"><span>Category</span><b>{{ $cats[$selected['category']]['label'] }}</b></div>
        <div class="kv"><span>First reported</span><b>{{ $selected['first']->format('d M Y') }}</b></div>
        <div class="kv"><span>Last reported</span><b>{{ $selected['last']->format('d M Y') }}</b></div>
        <div class="kv"><span>Times reported</span><b>{{ $selected['times'] }}</b></div>
        <div class="kv"><span>Months recurring</span><b>{{ $selected['span'] }}</b></div>
        <div class="kv"><span>Linked ordinance</span><b>{{ $o ? $o->title : 'Not provided' }}</b></div>
      </div>
      <a class="btn outline block mt" href="{{ route('staff.concerns.index', ['barangay' => $selected['barangay'], 'category' => $selected['category']]) }}">View all reports</a>

      @if($o)
        <div class="callout amber recurring-guidance">
          <b>An ordinance exists, but the issue persists.</b>
          Check whether {{ $o->number }} is being enforced or needs review.
          @if($flags->has('review'))
            <p class="small mt">Flagged for review on {{ $flags['review']->updated_at->format('d M Y') }}{{ $flags['review']->user ? ' by '.$flags['review']->user->name : '' }}.</p>
          @endif
        </div>
        <div class="row gap recurring-actions">
          <form method="POST" action="{{ route('staff.recurring.flag') }}">@csrf
            <input type="hidden" name="type" value="review">
            <input type="hidden" name="barangay" value="{{ $selected['barangay'] }}">
            <input type="hidden" name="category" value="{{ $selected['category'] }}">
            <input type="hidden" name="ordinance_id" value="{{ $o->id }}">
            <button class="btn primary" type="submit">Flag for review</button>
          </form>
          <a class="btn outline" href="{{ route('staff.ordinances.show', $o) }}">Review ordinance</a>
        </div>
      @else
        <div class="callout recurring-guidance">
          <b>No ordinance covers this issue.</b>
          It has been reported in {{ $selected['span'] }} months with no matching ordinance on file.
          @if($flags->has('new_ordinance'))
            <p class="small mt">Noted as a possible new ordinance on {{ $flags['new_ordinance']->updated_at->format('d M Y') }}{{ $flags['new_ordinance']->user ? ' by '.$flags['new_ordinance']->user->name : '' }}.</p>
          @endif
        </div>
        <form class="recurring-actions" method="POST" action="{{ route('staff.recurring.flag') }}">@csrf
          <input type="hidden" name="type" value="new_ordinance">
          <input type="hidden" name="barangay" value="{{ $selected['barangay'] }}">
          <input type="hidden" name="category" value="{{ $selected['category'] }}">
          <button class="btn primary" type="submit">Suggest new ordinance</button>
        </form>
      @endif
    @else
      <div class="recurring-empty-state">
        <b>No issue selected</b>
        <span>Click a row to see details here.</span>
      </div>
    @endif
  </aside>
</div>

<div class="recurring-support">
  <details class="card recurring-support-panel">
    <summary>Monthly report trend</summary>
    <p class="muted small">Reports per month for the recurring issues in this view.</p>
    <div class="chart-box recurring-chart"><canvas id="chart" role="img" aria-label="Bar chart of reports per month"></canvas></div>
    <p class="muted small" id="chartFallback" hidden>The chart could not load (Chart.js needs an internet connection).</p>
  </details>

  <details class="card recurring-support-panel">
    <summary>Needs your attention</summary>
    <p class="muted small">Review reminders and ordinance gaps for the selected filters.</p>
    <div class="attention-details recurring-attention-details">
      <section class="attention-detail" id="review-reminders">
        <h3>Review queue by age</h3>
        @forelse($reminders as $reminder)
          @php
            $elapsedHours = (int) floor($reminder->submitted_at->diffInHours(now()));
            $ageDays = intdiv($elapsedHours, 24);
            $ageHours = $elapsedHours % 24;
            $ageText = ($ageDays > 0 ? $ageDays.' '.($ageDays === 1 ? 'day' : 'days').' ' : '').$ageHours.' '.($ageHours === 1 ? 'hr' : 'hrs');
          @endphp
          <div class="kv"><span><b>{{ $reminder->reference }}</b><br>{{ $ageText }} waiting</span>@unless($reminder->isEnvironmentRelated())<form method="POST" action="{{ route('staff.concerns.snooze',$reminder) }}">@csrf<button class="btn" type="submit">Snooze 1 day</button></form>@endunless</div>
        @empty
          <p class="muted small mt">No review reminders right now.</p>
        @endforelse
      </section>
      <section class="attention-detail" id="ordinance-gaps">
        <h3>Ordinance gaps</h3>
        @forelse($openGaps->take(5) as $gap)
          <div class="kv"><span><b>{{ $gap['label'] }}</b><br>{{ $gap['count'] }} concerns without a match</span><a class="btn outline" href="{{ route('staff.ordinances.index',['category'=>$gap['key']]) }}">View category</a></div>
        @empty
          <p class="muted small mt">No ordinance gaps found for the selected period.</p>
        @endforelse
      </section>
    </div>
  </details>
</div>
@endsection

@push('scripts')
<script src="https://cdn.jsdelivr.net/npm/chart.js@4"></script>
<script>
(() => {
  const chartCanvas = document.getElementById("chart");
  const chartPanel = chartCanvas && chartCanvas.closest("details");
  if (!chartCanvas || !window.Chart) {
    const fallback = document.getElementById("chartFallback");
    if (fallback) fallback.hidden = false;
    return;
  }

  const chart = new Chart(chartCanvas, {
    type: "bar",
    data: { labels: @json($labels), datasets: [{ label: "Reports", data: @json($chart), backgroundColor: "#0B2A5B" }] },
    options: { responsive: true, maintainAspectRatio: false, plugins: { legend: { display: false } },
      scales: { y: { beginAtZero: true, ticks: { precision: 0 }, title: { display: true, text: "Reports" } } } }
  });
  if (chartPanel) chartPanel.addEventListener("toggle", () => { if (chartPanel.open) chart.resize(); });
})();
</script>
@endpush
