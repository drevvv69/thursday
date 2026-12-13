@extends('layouts.staff')
@section('title', 'Action Reports')
@section('heading', 'Action Reports')
@section('lead', 'Explore community concerns and ordinance violations using the active filters.')
@section('crumb', 'Action Reports')

@push('head')
<style>
  .action-report-tabs{display:flex;gap:4px;width:max-content;max-width:100%;margin:0 0 18px;padding:5px;border:1px solid #e2e8f0;border-radius:12px;background:#fff}
  .action-report-tabs a{display:inline-flex;min-height:42px;align-items:center;padding:8px 18px;border-radius:8px;color:#334155;font-size:13px;font-weight:700;text-decoration:none}
  .action-report-tabs a[aria-current="page"]{background:#112e5b;color:#fff;box-shadow:0 3px 10px rgba(17,46,91,.12)}
  .action-report-filter-card{overflow:hidden;margin:0 0 18px;padding:0;border-radius:14px}
  .action-report-filter-header{padding:16px 20px 14px;border-bottom:1px solid #e2e8f0}
  .action-report-filter-header h2{margin:0;color:#112e5b;font-size:15px;font-weight:800}
  .action-report-filter-header p{margin:4px 0 0;color:#64748b;font-size:12px}
  .action-report-filter-form{display:grid!important;grid-template-columns:repeat(4,minmax(0,1fr));align-items:end;gap:14px 16px;margin:0;padding:18px 20px 20px;border:0;border-radius:0;background:transparent;box-shadow:none}
  .role-main .action-report-filter-form>div{min-width:0;max-width:none}
  .role-main .action-report-filter-form label{display:block;margin:0 0 7px;color:#475569;font-size:12px;font-weight:700}
  .role-main .action-report-filter-form input:not([type=hidden]),.role-main .action-report-filter-form select{box-sizing:border-box;width:100%;height:44px;min-height:44px;padding:8px 12px;border:1px solid #cbd5e1;border-radius:9px;background:#fff;color:#1e293b;font-size:13px}
  .role-main .action-report-filter-form select{padding-right:36px;cursor:pointer}
  .action-report-date-field{position:relative}
  .action-report-date-field input{padding-right:40px!important}
  .action-report-date-icon{position:absolute;right:12px;bottom:12px;width:18px;height:18px;pointer-events:none;color:#64748b}
  .action-report-filter-spacer{height:44px}
  .action-report-filter-actions{display:flex;height:44px;align-items:center;justify-content:flex-end;flex-wrap:nowrap;gap:10px;margin:0}
  .role-main .action-report-filter-actions .btn{display:inline-flex;width:96px;height:44px;min-height:44px;align-items:center;justify-content:center;padding:8px 14px;border-radius:9px;font-size:13px;font-weight:800}
  .action-report-kpi-value-text{font-size:1.15rem;line-height:1.15}
  .action-report-charts{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:16px;margin:0 0 18px}
  .action-report-chart-card{min-width:0;margin:0;padding:16px 18px;border:1px solid #e2e8f0;border-radius:14px;background:#fff}
  .action-report-chart-card h2{margin:0;color:#0f172a;font-size:14px;font-weight:800}
  .action-report-chart-list{display:grid;gap:10px;margin:14px 0 0;padding:0;list-style:none}
  .action-report-chart-list li{display:grid;grid-template-columns:minmax(0,1fr) minmax(55px,1.5fr) auto;align-items:center;gap:9px;min-width:0;color:#334155;font-size:11px}
  .action-report-chart-label{min-width:0;overflow-wrap:anywhere}
  .action-report-bar-track{height:9px;overflow:hidden;border-radius:999px;background:#e2e8f0}
  .action-report-bar-track span{display:block;height:100%;border-radius:inherit;background:#1d4ed8}
  .action-report-chart-list strong{min-width:24px;color:#0f172a;text-align:right;font-variant-numeric:tabular-nums}
  .action-report-chart-empty{grid-column:1/-1;color:#64748b!important}
  .action-report-card{overflow:hidden;margin:0;padding:0}
  .action-report-card-header{display:flex;align-items:center;justify-content:space-between;gap:12px;padding:14px 18px;border-bottom:1px solid #e2e8f0}
  .action-report-card-header h2{margin:0;color:#0f172a;font-size:15px}
  .action-report-card-header>div:first-child{min-width:0}
  .action-report-card-header .muted{display:block;margin-top:3px;font-size:11px}
  .action-report-table-wrap{width:100%;max-width:100%;overflow-x:auto;overflow-y:hidden}
  .action-report-table{width:100%;min-width:720px;margin:0;border-collapse:collapse;table-layout:fixed}
  .action-report-table th,.action-report-table td{min-width:0;padding:11px 10px;border-bottom:1px solid #f1f5f9;text-align:left;vertical-align:middle;font-size:12px;white-space:normal;overflow-wrap:anywhere}
  .action-report-table th{background:#f8fafc;color:#64748b;font-size:10px;font-weight:700;letter-spacing:.04em}
  .action-report-table td{color:#334155}
  .action-report-table tbody tr:last-child td{border-bottom:0}
  .action-report-date{white-space:nowrap!important;font-variant-numeric:tabular-nums}
  .action-report-category strong,.action-report-category span{display:block;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}
  .action-report-category span{margin-top:3px;color:#64748b;font-size:11px}
  .action-report-status{display:inline-flex;max-width:100%;align-items:center;padding:4px 8px;border:1px solid #e2e8f0;border-radius:999px;background:#f8fafc;color:#334155;font-size:10px;font-weight:700;white-space:nowrap}
  .action-report-status.green{border-color:#a7f3d0;background:#ecfdf5;color:#047857}
  .action-report-status.amber{border-color:#fde68a;background:#fffbeb;color:#b45309}
  .action-report-status.red{border-color:#fecdd3;background:#fff1f2;color:#be123c}
  .action-report-empty{padding:30px 16px!important;text-align:center!important;color:#64748b!important}
  .action-report-pagination{display:flex;align-items:center;gap:6px}
  .action-report-pagination button{padding:5px 9px;border:1px solid #cbd5e1;border-radius:6px;background:#fff;color:#334155;font-size:11px;cursor:pointer}
  .action-report-pagination button:disabled{opacity:.45;cursor:default}
  .action-report-pagination[hidden]{display:none}
  @media(max-width:1100px){
    .action-report-filter-form{grid-template-columns:repeat(2,minmax(0,1fr))}
  }
  @media(max-width:700px){
    .action-report-tabs{width:100%}
    .action-report-tabs a{flex:1;justify-content:center;padding-inline:8px}
    .action-report-filter-form{grid-template-columns:minmax(0,1fr)!important}
    .action-report-filter-actions{justify-content:stretch}
    .role-main .action-report-filter-actions .btn{flex:1;width:auto}
    .action-report-filter-spacer{display:none}
    .action-report-charts{grid-template-columns:minmax(0,1fr)}
    .action-report-card-header{align-items:flex-start;flex-direction:column}
    .action-report-table th,.action-report-table td{padding:8px 5px;font-size:10px}
    .action-report-table th{font-size:9px}
  }
</style>
@endpush

@section('content')
<nav class="action-report-tabs" aria-label="Report type">
  <a href="{{ route('staff.reports', ['tab' => 'concerns', 'barangay' => $filters['barangay'], 'month' => $filters['month'], 'year' => $filters['year'], 'start_date' => $filters['start_date'], 'end_date' => $filters['end_date']]) }}" @if($tab === 'concerns') aria-current="page" @endif>Community Concerns</a>
  <a href="{{ route('staff.reports', ['tab' => 'violations', 'barangay' => $filters['barangay'], 'month' => $filters['month'], 'year' => $filters['year'], 'start_date' => $filters['start_date'], 'end_date' => $filters['end_date']]) }}" @if($tab === 'violations') aria-current="page" @endif>Ordinance Violations</a>
</nav>

<section class="card flush action-report-filter-card" aria-label="Report filters">
  <header class="action-report-filter-header">
    <h2>Filters</h2>
    <p>Select criteria, then apply or reset the report filters.</p>
  </header>
  <form class="filters sb-filter-bar action-report-filter-form" method="GET" action="{{ route('staff.reports') }}">
    <input type="hidden" name="tab" value="{{ $tab }}">
    @if($tab === 'concerns')
      <div>
        <label for="report-barangay">Barangay</label>
        <select class="form-select" id="report-barangay" name="barangay">
          <option value="">All Barangays</option>
          @foreach($barangays as $barangay)<option value="{{ $barangay }}" @selected($filters['barangay'] === $barangay)>{{ $barangay }}</option>@endforeach
        </select>
      </div>
      <div>
        <label for="report-category">Category</label>
        <select class="form-select" id="report-category" name="category">
          <option value="">All Categories</option>
          @foreach($categories as $key => $category)
            @if($key !== 'other' || ($category['selectable'] ?? true))
              <option value="{{ $key }}" @selected($filters['category'] === $key)>{{ $category['label'] }}</option>
            @endif
          @endforeach
        </select>
      </div>
      <div>
        <label for="report-subcategory">Subcategory / Issue</label>
        <select class="form-select" id="report-subcategory" name="subcategory">
          <option value="">All Issues</option>
          <option value="drainage_of_waterways" @selected($filters['subcategory'] === 'drainage_of_waterways')>Drainage of Waterways</option>
        </select>
      </div>
      <div>
        <label for="report-status">Status</label>
        <select class="form-select" id="report-status" name="status">
          <option value="all" @selected($filters['status'] === 'all')>All</option>
          <option value="confirmed" @selected($filters['status'] === 'confirmed')>Confirmed / Approved</option>
          <option value="pending" @selected($filters['status'] === 'pending')>Pending</option>
          <option value="disapproved" @selected($filters['status'] === 'disapproved')>Disapproved</option>
        </select>
      </div>
    @else
      <div>
        <label for="report-ordinance">Ordinance</label>
        <select class="form-select" id="report-ordinance" name="ordinance">
          <option value="">All Ordinances</option>
          @foreach($ordinances as $ordinance)
            <option value="{{ $ordinance->id }}" @selected($filters['ordinance'] === (string) $ordinance->id)>{{ $ordinance->number }} · {{ \Illuminate\Support\Str::limit($ordinance->title, 70) }}</option>
          @endforeach
        </select>
      </div>
      <div>
        <label for="report-violation-barangay">Barangay</label>
        <select class="form-select" id="report-violation-barangay" name="barangay">
          <option value="">All Barangays</option>
          @foreach($barangays as $barangay)<option value="{{ $barangay }}" @selected($filters['barangay'] === $barangay)>{{ $barangay }}</option>@endforeach
        </select>
      </div>
      <div>
        <label for="report-strike-level">Strike Level</label>
        <select class="form-select" id="report-strike-level" name="strike_level">
          <option value="all" @selected($filters['strike_level'] === 'all')>All Offenses</option>
          <option value="1" @selected($filters['strike_level'] === '1')>1st Offense</option>
          <option value="2" @selected($filters['strike_level'] === '2')>2nd Offense</option>
          <option value="3" @selected($filters['strike_level'] === '3')>3rd+ Offense</option>
        </select>
      </div>
      <div class="action-report-filter-spacer" aria-hidden="true"></div>
    @endif
    <div>
      <label for="report-month">Month</label>
      <select class="form-select" id="report-month" name="month">
        <option value="">All Months</option>
        @foreach($months as $monthNumber => $monthName)
          <option value="{{ $monthNumber }}" @selected($filters['month'] === (string) $monthNumber)>{{ $monthName }}</option>
        @endforeach
      </select>
    </div>
    <div>
      <label for="report-year">Year</label>
      <select class="form-select" id="report-year" name="year">
        <option value="">All Years</option>
        @foreach($years as $year)
          <option value="{{ $year }}" @selected($filters['year'] === (string) $year)>{{ $year }}</option>
        @endforeach
      </select>
    </div>
    <div class="action-report-date-field">
      <label for="report-start-date">Date From</label>
      <input id="report-start-date" type="date" name="start_date" value="{{ $filters['start_date'] }}" aria-label="Date From">
    </div>
    <div class="action-report-date-field">
      <label for="report-end-date">Date To</label>
      <input id="report-end-date" type="date" name="end_date" value="{{ $filters['end_date'] }}" aria-label="Date To">
    </div>
    <div class="action-report-filter-spacer" aria-hidden="true"></div>
    <div class="action-report-filter-actions justify-content-end">
      <a class="btn outline" href="{{ route('staff.reports', ['tab' => $tab]) }}">Reset</a>
      <button class="btn primary" type="submit">Filter</button>
    </div>
  </form>
</section>

<section class="row g-3 shared-kpi-grid align-items-stretch" aria-label="Filtered report summary">
  @foreach($kpis as $kpi)
    <x-kpi-card :label="$kpi['label']" :value="$kpi['value']" :detail="$kpi['detail']" :primary="$loop->first" card-class="h-100" :value-class="$loop->last ? 'action-report-kpi-value-text' : ''">
      <x-slot:icon>
        @if($loop->index === 0)
          <svg viewBox="0 0 24 24"><path d="M7 3h8l4 4v14H7z"/><path d="M15 3v5h5M10 12h6M10 16h6"/></svg>
        @elseif($loop->index === 1)
          <svg viewBox="0 0 24 24"><path d="M4 19V5m0 14h16"/><path d="m7 15 4-4 3 2 5-6"/></svg>
        @elseif($loop->index === 2)
          <svg viewBox="0 0 24 24"><path d="M20 10c0 5-8 11-8 11S4 15 4 10a8 8 0 1 1 16 0Z"/><circle cx="12" cy="10" r="2.5"/></svg>
        @else
          <svg viewBox="0 0 24 24"><path d="M4 19V5m0 14h16"/><path d="M8 15v-3m4 3V7m4 8v-5"/></svg>
        @endif
      </x-slot:icon>
    </x-kpi-card>
  @endforeach
</section>

<section class="action-report-charts" aria-label="Charts for filtered reports">
  @foreach(['categories' => 'Top 8 Categories', 'barangays' => 'Top 8 Barangays'] as $chartKey => $chartTitle)
    <article class="action-report-chart-card">
      <h2>{{ $chartTitle }}</h2>
      <ol class="action-report-chart-list">
        @forelse($chartData[$chartKey] as $chartItem)
          <li>
            <span class="action-report-chart-label">{{ $chartItem['label'] }}</span>
            <span class="action-report-bar-track" aria-hidden="true"><span style="width: {{ $chartItem['percentage'] }}%"></span></span>
            <strong>{{ number_format($chartItem['count']) }}</strong>
          </li>
        @empty
          <li class="action-report-chart-empty">No records match the selected filters.</li>
        @endforelse
      </ol>
    </article>
  @endforeach
</section>

<section class="card flush action-report-card" aria-labelledby="report-results-title">
  <header class="action-report-card-header">
    <div>
      <h2 id="report-results-title">Table Format</h2>
      <span class="muted">{{ $tab === 'concerns' ? 'Community Concerns' : 'Ordinance Violations' }}</span>
      <span class="muted" title="{{ $filterSummary }}">{{ $filterSummary }}</span>
    </div>
    <x-data-toolbar
      :count="number_format($recordCount).' records'"
      :csv-url="route('staff.reports.export', array_merge($exportParams, ['format' => 'csv']))"
      :pdf-url="route('staff.reports.export', array_merge($exportParams, ['format' => 'pdf']))"
    />
  </header>
  <div class="table-responsive action-report-table-wrap">
    <table class="table victoria-table action-report-table" id="community-report-table">
      <caption class="visually-hidden">{{ $tab === 'concerns' ? 'Filtered community concerns' : 'Filtered ordinance violations' }}</caption>
      @if($tab === 'concerns')
        <colgroup><col style="width:18%"><col style="width:19%"><col style="width:31%"><col style="width:17%"><col style="width:15%"></colgroup>
        <thead><tr>
          <th scope="col">Date Reported</th>
          <th scope="col">Barangay</th>
          <th scope="col">Category &amp; Issue</th>
          <th scope="col">Status</th>
          <th scope="col">Date Resolved</th>
        </tr></thead>
      @else
        <colgroup><col style="width:15%"><col style="width:16%"><col style="width:23%"><col style="width:21%"><col style="width:13%"><col style="width:12%"></colgroup>
        <thead><tr>
          <th scope="col">Date Reported</th>
          <th scope="col">Barangay</th>
          <th scope="col">Category &amp; Issue</th>
          <th scope="col">Matched Ordinance</th>
          <th scope="col">Status</th>
          <th scope="col">Date Resolved</th>
        </tr></thead>
      @endif
      <tbody>
        @forelse($detailRows as $row)
          @php
            $submittedDate = $row['cells'][1] !== '-' ? \Illuminate\Support\Carbon::createFromFormat('Y-m-d', $row['cells'][1])->format('d M Y') : '-';
            $resolvedDate = $row['cells'][12] !== '-' ? \Illuminate\Support\Carbon::createFromFormat('Y-m-d', $row['cells'][12])->format('d M Y') : '-';
          @endphp
          <tr>
            <td class="action-report-date">{{ $submittedDate }}</td>
            <td>{{ $row['cells'][3] }}</td>
            <td class="action-report-category" title="{{ $row['cells'][5] }}{{ $row['cells'][6] !== '—' ? ' · '.$row['cells'][6] : '' }}">
              <strong>{{ $row['cells'][5] }}</strong>
              <span>{{ $row['cells'][6] }}</span>
            </td>
            @if($tab === 'violations')
              <td title="{{ $row['cells'][8] }}">{{ $row['cells'][8] }}</td>
            @endif
            <td>
              <span class="action-report-status {{ match(strtolower($row['cells'][9])) {
                'confirmed', 'approved', 'resolved', 'active', 'reviewed', 'cleared' => 'green',
                'pending', 'needs review' => 'amber',
                'disapproved', 'rejected', 'dismissed' => 'red',
                default => '',
              } }}">{{ $row['cells'][9] }}</span>
            </td>
            <td class="action-report-date">{{ $resolvedDate }}</td>
          </tr>
        @empty
          <tr><td class="action-report-empty" colspan="{{ $tab === 'concerns' ? 5 : 6 }}">No records match the selected filters.</td></tr>
        @endforelse
      </tbody>
    </table>
  </div>
  <footer class="action-report-card-header">
    <span class="muted" data-report-count-text>{{ number_format($recordCount) }} records</span>
    <div class="action-report-pagination" data-report-pagination hidden>
      <button type="button" data-report-page="previous" disabled>Previous</button>
      <span data-report-page-label>Page 1</span>
      <button type="button" data-report-page="next">Next</button>
    </div>
  </footer>
</section>
@endsection

@push('scripts')
<script>
document.addEventListener("DOMContentLoaded", function () {
  const tableBody = document.querySelector("#community-report-table tbody");
  const pagination = document.querySelector("[data-report-pagination]");
  if (!tableBody || !pagination) return;

  const rows = Array.from(tableBody.querySelectorAll("tr")).filter(row => !row.querySelector(".action-report-empty"));
  const pageSize = 25;
  const pageCount = Math.max(1, Math.ceil(rows.length / pageSize));
  const recordCount = document.querySelector("[data-report-count-text]");
  const pageLabel = pagination.querySelector("[data-report-page-label]");
  const previous = pagination.querySelector("[data-report-page='previous']");
  const next = pagination.querySelector("[data-report-page='next']");
  let page = 1;
  function renderPage() {
    rows.forEach((row, index) => { row.hidden = index < (page - 1) * pageSize || index >= page * pageSize; });
    if (recordCount) recordCount.textContent = new Intl.NumberFormat().format(rows.length) + " records";
    if (pageLabel) pageLabel.textContent = "Page " + page + " of " + pageCount;
    previous.disabled = page === 1;
    next.disabled = page === pageCount;
  }
  previous.addEventListener("click", () => { if (page > 1) { page--; renderPage(); } });
  next.addEventListener("click", () => { if (page < pageCount) { page++; renderPage(); } });
  pagination.hidden = rows.length <= pageSize;
  renderPage();
});
</script>
@endpush
