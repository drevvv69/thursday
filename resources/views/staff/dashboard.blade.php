{{-- Community overview: key stats, filters, and focused visual reports. --}}
@extends('layouts.staff')
@section('title', 'Dashboard')
@section('heading', 'Dashboard')
@section('lead', 'Community overview: see where concerns are coming from and how many have an ordinance match.')
@section('crumb', 'Dashboard')
@section('heading-actions')
  <span class="muted small">Last updated: {{ now()->format('d M Y') }}</span>
@endsection

@push('head')
<link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" integrity="sha256-p4NxAoJBhIIN+hmNHrzRCf9tD/miZyoHS5obTRR9BMY=" crossorigin="">
@endpush

@section('content')
{{-- Key indicators --}}
<div class="kpi-grid stats dashboard-stats civic-kpi-grid civic-kpi-grid--five">
  <a class="kpi-card kpi-card--primary stat dashboard-stat civic-kpi civic-kpi-primary" href="{{ route('staff.concerns.index') }}" title="View all concerns">
    <div class="dashboard-stat-copy civic-kpi-copy">
      <span class="civic-kpi-label dashboard-kpi-label" style="display:block!important;visibility:visible!important;opacity:1!important;color:rgba(255,255,255,.85)!important;">Total concerns</span>
      <b class="civic-kpi-value">{{ number_format($total) }}</b>
      <span class="civic-kpi-trend">{{ number_format($todayCount) }} today</span>
    </div>
    <span class="civic-kpi-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M7 3h8l4 4v14H7z"/><path d="M15 3v5h5M4 7v14h3M10 12h6M10 16h6"/></svg></span>
  </a>
  <a class="kpi-card stat dashboard-stat civic-kpi civic-kpi-secondary" href="{{ route('staff.concerns.index',['status'=>'Reviewed']) }}" title="View reviewed concerns">
    <div class="dashboard-stat-copy civic-kpi-copy">
      <span class="civic-kpi-label dashboard-kpi-label">Matched</span>
      <b class="civic-kpi-value">{{ number_format($matched) }}</b>
    </div>
    <span class="civic-kpi-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="m5 12 4 4L19 6"/></svg></span>
  </a>
  <a class="kpi-card stat dashboard-stat civic-kpi civic-kpi-secondary" href="{{ route('staff.concerns.index',['status'=>'Needs review']) }}" title="View concerns needing review">
    <div class="dashboard-stat-copy civic-kpi-copy">
      <span class="civic-kpi-label dashboard-kpi-label">Pending</span>
      <b class="civic-kpi-value">{{ number_format($pending) }}</b>
    </div>
    <span class="civic-kpi-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><circle cx="12" cy="12" r="8"/><path d="M12 7v5l3 2"/></svg></span>
  </a>
  <a class="kpi-card stat dashboard-stat civic-kpi civic-kpi-secondary" href="{{ route('staff.recurring') }}" title="View recurring issues">
    <div class="dashboard-stat-copy civic-kpi-copy">
      <span class="civic-kpi-label dashboard-kpi-label">Recurring issues</span>
      <b class="civic-kpi-value">{{ $recurring }}</b>
    </div>
    <span class="civic-kpi-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M4 17 9 12l4 3 7-8"/><path d="M15 7h5v5"/></svg></span>
  </a>
  <a class="kpi-card stat dashboard-stat civic-kpi civic-kpi-secondary" href="{{ route('staff.ordinances.index') }}" title="View flagged ordinances">
    <div class="dashboard-stat-copy civic-kpi-copy">
      <span class="civic-kpi-label dashboard-kpi-label">Ordinances flagged</span>
      <b class="civic-kpi-value">{{ $flagged }}</b>
    </div>
    <span class="civic-kpi-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M6 3h9l4 4v14H6z"/><path d="M15 3v5h5M9 13h7M9 17h7"/></svg></span>
  </a>
</div>

{{-- Filters (the page reloads with the chosen values) --}}
<form class="filters sb-filter-bar card" id="filters" method="GET" action="{{ route('staff.dashboard') }}">
  <div><label for="fb">Barangay</label>
    <select class="form-select" id="fb" name="barangay"><option value="">All barangays</option>
      @foreach(collect(config('concerns.barangays'))->sort() as $b)<option value="{{ $b }}" @selected($barangay === $b)>{{ $b }}</option>@endforeach
    </select></div>
  <div><label for="fc">Category</label>
    <select class="form-select" id="fc" name="category"><option value="">All categories</option>
      @foreach(config('concerns.categories') as $k => $c)@if(($c['selectable'] ?? true) || $k === 'other')<option value="{{ $k }}" @selected($category === $k)>{{ $c['label'] }}</option>@endif @endforeach
    </select></div>
  <div><label for="fd">Date range</label>
    <select class="form-select" id="fd" name="period">
      <option value="today" @selected($period==='today')>Today</option>
      <option value="week" @selected($period==='week')>This week</option>
      <option value="month" @selected($period==='month')>This month</option>
      <option value="year" @selected($period==='year')>This year</option>
      <option value="all" @selected($period==='all')>All time</option>
    </select></div>
  <div class="btns"><button class="btn primary" type="submit">Filter</button><a class="btn outline" href="{{ route('staff.dashboard') }}">Reset</a></div>
</form>

<div class="dashboard-visual-grid">
  {{-- Interactive marker map: barangays and exact concern locations. --}}
  <section class="card dashboard-panel dashboard-panel-heatmap">
    <h2>Citizen-submitted concerns heatmap</h2>
    <p class="muted small">Markers show submitted concerns with saved coordinates. Barangay and category filters apply; the date range does not.</p>
    <div class="heat-wrap">
      <div class="map-tools map-toolbar">
        <div class="map-toggles" aria-label="Map layers">
          <label><input id="toggleHeatmap" type="checkbox" checked> Show heatmap</label>
          <label><input id="toggleRecurring" type="checkbox" checked> Show recurring issue markers</label>
        </div>
        <div class="map-legend" aria-label="Map legend">
          <div class="map-legend-row"><span class="heatmap-gradient" aria-hidden="true"></span><span><b>Heatmap intensity</b> · Low → High concentration of reports</span></div>
          <div class="map-legend-row"><span class="map-marker-swatch recurring" aria-hidden="true"></span><span><b>Recurring issue</b> · Reported across multiple months</span></div>
          <div class="map-legend-row"><span class="map-marker-swatch standard" aria-hidden="true"></span><span><b>Standard concern</b> · Blue / amber marker</span></div>
        </div>
      </div>
      <p class="muted small" id="mapStatus" role="status" aria-live="polite">Loading map markers...</p>
      <div class="map" id="overview-map" role="region" aria-label="Interactive map of concern locations" aria-live="polite"></div>
      <button class="btn" id="mapRetry" type="button" hidden>Retry map</button>
    </div>
  </section>

  <section class="card dashboard-panel dashboard-panel-coverage">
    <h2>Ordinance Match Coverage</h2>
    <p class="muted small">Coverage for the selected date range. Disapproved concerns are excluded.</p>
    <div class="dashboard-chart-box dashboard-coverage-chart">
      <canvas id="coverageChart" aria-label="Doughnut chart of ordinance match coverage" role="img"></canvas>
      <div class="dashboard-coverage-center" aria-hidden="true">
        <strong>{{ $matchRate }}%</strong>
        <span>Match Rate</span>
      </div>
    </div>
    <div class="dashboard-coverage-legend" aria-label="Match coverage counts">
      @foreach($coverage as $item)
        <div class="dashboard-coverage-legend-item">
          <span class="dashboard-coverage-legend-dot" aria-hidden="true"></span>
          <span>{{ $item['label'] }}</span>
          <strong>{{ number_format($item['count']) }}</strong>
        </div>
      @endforeach
    </div>
    <p class="muted small dashboard-chart-fallback" hidden>Chart could not load. Check your connection and retry.</p>
  </section>

  <section class="dashboard-report-grid" aria-label="Confirmed concern reports">
    <article class="card dashboard-report-chart-panel">
      <h2>Confirmed reports per barangay</h2>
      <p class="muted small">Top barangays for the selected date range. Barangay and category filters apply.</p>
      <div class="dashboard-report-chart-box">
        <canvas id="confirmedBarangayChart" aria-label="Horizontal bar chart of confirmed reports per barangay" role="img"></canvas>
      </div>
      <p class="muted small dashboard-chart-fallback" hidden>Chart could not load. Check your connection and retry.</p>
    </article>
    <article class="card dashboard-report-chart-panel">
      <h2>Monthly confirmed reports</h2>
      <p class="muted small">Confirmed reports by month in {{ $monthlyConfirmedChart['year'] }}. Barangay and category filters apply.</p>
      <div class="dashboard-report-chart-box">
        <canvas id="monthlyConfirmedChart" aria-label="Line chart of monthly confirmed reports" role="img"></canvas>
      </div>
      <p class="muted small dashboard-chart-fallback" hidden>Chart could not load. Check your connection and retry.</p>
    </article>
  </section>

  <section class="card dashboard-panel dashboard-panel-trend">
    <h2>Concerns Over Time (6-Month Trend)</h2>
    <p class="muted small">Monthly category breakdown across the last 6 months. Filtered by active barangay and category selections.</p>
    <div class="dashboard-chart-box">
      <canvas id="trendChart" aria-label="Six-month stacked bar chart of concerns by category" role="img"></canvas>
    </div>
    <p class="muted small dashboard-chart-fallback" hidden>Chart could not load. Check your connection and retry.</p>
  </section>

  <section class="card dashboard-panel dashboard-panel-top">
    <div class="dashboard-panel-heading">
      <div>
        <h2>Top Affected</h2>
        <p class="muted small">Most reported locations or categories for the selected filters.</p>
      </div>
      <div class="dashboard-chart-tabs" role="tablist" aria-label="Top affected chart view">
        <button class="dashboard-chart-tab active" type="button" role="tab" id="topBarangayTab" aria-selected="true" aria-controls="topAffectedChartPanel" data-top-chart-tab="barangay">By Barangay</button>
        <button class="dashboard-chart-tab" type="button" role="tab" id="topCategoryTab" aria-selected="false" aria-controls="topAffectedChartPanel" data-top-chart-tab="category" tabindex="-1">By Category</button>
      </div>
    </div>
    <div class="dashboard-chart-box" id="topAffectedChartPanel" role="tabpanel" aria-labelledby="topBarangayTab">
      <canvas id="topAffectedChart" aria-label="Horizontal bar chart of top affected barangays" role="img"></canvas>
    </div>
    <p class="muted small dashboard-chart-fallback" hidden>Chart could not load. Check your connection and retry.</p>
  </section>
</div>
@endsection

@push('scripts')
<script src="https://cdn.jsdelivr.net/npm/chart.js@4"></script>
<script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js" integrity="sha256-20nQCchB9co0qIjJZRGuk2/Z9VM+kNiyxNV1lvTlZBo=" crossorigin=""></script>
<script src="https://unpkg.com/leaflet.heat@0.2.0/dist/leaflet-heat.js"></script>
<script>
const LABELS = @json($labels);
const SERIES = @json($chart);
const COVERAGE = @json($coverage);
const TOP_BARANGAYS = @json($topBarangays);
const TOP_CATEGORIES = @json($topCategories);
const CONFIRMED_BY_BARANGAY = @json($confirmedBarangayChart);
const MONTHLY_CONFIRMED = @json($monthlyConfirmedChart);
const CIVIC_BLUE_PALETTE = {
  deepNavy: '#16324F',
  darkBlue: '#1E40AF',
  royalBlue: '#2563EB',
  mediumBlue: '#3B82F6',
  skyBlue: '#60A5FA',
  softBlue: '#93C5FD',
  paleBlue: '#BFDBFE',
  iceTint: '#DBEAFE',
  areaWash: 'rgba(37, 99, 235, 0.14)',
  gridLine: '#F1F5F9'
};
const CONCERN_CATEGORY_COLORS = {
  fire: '#DC2626',
  litter: '#D97706',
  dumping: '#7C3AED',
  collection: '#0D9488',
  flood: '#2563EB',
  health: '#059669',
  road: '#475569',
  other: '#94A3B8'
};
const COVERAGE_COLORS = [CIVIC_BLUE_PALETTE.deepNavy, CIVIC_BLUE_PALETTE.royalBlue, CIVIC_BLUE_PALETTE.softBlue];
const el = id => document.getElementById(id);

document.addEventListener("DOMContentLoaded", () => {
  const mapUrl = @json(route('map.data'))
    + "?barangay=" + encodeURIComponent(@json($barangay ?? ""))
    + "&category=" + encodeURIComponent(@json($category ?? ""));
  initOverviewMap(mapUrl, "overview-map");
});

/* ---- dashboard charts ---- */
if (!window.Chart) {
  document.querySelectorAll(".dashboard-chart-fallback").forEach(fallback => { fallback.hidden = false; });
} else {
  new Chart(el("confirmedBarangayChart"), {
    type: "bar",
    data: {
      labels: CONFIRMED_BY_BARANGAY.labels,
      datasets: [{
        label: "Confirmed reports",
        data: CONFIRMED_BY_BARANGAY.values,
        backgroundColor: CONFIRMED_BY_BARANGAY.values.map((_, index) => index === 0 ? CIVIC_BLUE_PALETTE.royalBlue : CIVIC_BLUE_PALETTE.deepNavy),
        borderRadius: 4,
        maxBarThickness: 30
      }]
    },
    options: {
      indexAxis: "y",
      responsive: true,
      maintainAspectRatio: false,
      scales: {
        x: { beginAtZero: true, ticks: { precision: 0 }, grid: { color: CIVIC_BLUE_PALETTE.gridLine } },
        y: { grid: { display: false } }
      },
      plugins: { legend: { display: false } }
    }
  });

  new Chart(el("monthlyConfirmedChart"), {
    type: "line",
    data: {
      labels: MONTHLY_CONFIRMED.labels,
      datasets: [{
        label: "Confirmed reports",
        data: MONTHLY_CONFIRMED.values,
        borderColor: CIVIC_BLUE_PALETTE.deepNavy,
        borderWidth: 2.5,
        backgroundColor: CIVIC_BLUE_PALETTE.areaWash,
        fill: true,
        tension: .28,
        pointRadius: 3,
        pointBackgroundColor: '#FFFFFF',
        pointBorderColor: CIVIC_BLUE_PALETTE.deepNavy
      }]
    },
    options: {
      responsive: true,
      maintainAspectRatio: false,
      scales: {
        y: { beginAtZero: true, ticks: { precision: 0 }, grid: { color: CIVIC_BLUE_PALETTE.gridLine } },
        x: { grid: { display: false } }
      },
      plugins: { legend: { display: false } }
    }
  });

  new Chart(el("coverageChart"), {
    type: "doughnut",
    data: {
      labels: COVERAGE.map(item => item.label),
      datasets: [{
        data: COVERAGE.map(item => item.count),
        backgroundColor: COVERAGE_COLORS,
        borderColor: "#fff",
        borderWidth: 3
      }]
    },
    options: {
      responsive: true,
      maintainAspectRatio: false,
      cutout: "68%",
      plugins: { legend: { display: false } }
    }
  });

  const trendMonthlyTotals = LABELS.map((label, index) =>
    SERIES.reduce((total, series) => total + Number(series.data[index] || 0), 0)
  );
  const trendMaxTotal = Math.max(0, ...trendMonthlyTotals);

  const trendTotalLabelsPlugin = {
    id: 'trendTotalLabels',
    afterDatasetsDraw(chart) {
      const { ctx } = chart;
      const datasets = chart.data.datasets;
      if (!datasets.length) return;

      ctx.save();
      ctx.font = '700 12px Inter, sans-serif';
      ctx.fillStyle = '#334155';
      ctx.textAlign = 'center';
      ctx.textBaseline = 'bottom';

      datasets[0].data.forEach((value, index) => {
        const total = trendMonthlyTotals[index];
        if (total <= 0) return;

        let topElement = null;
        for (let datasetIndex = datasets.length - 1; datasetIndex >= 0; datasetIndex--) {
          if (Number(datasets[datasetIndex].data[index] || 0) <= 0) continue;
          const meta = chart.getDatasetMeta(datasetIndex);
          if (!meta.hidden && meta.data[index]) {
            topElement = meta.data[index];
            break;
          }
        }
        if (!topElement) return;

        ctx.fillText(String(total), topElement.x, topElement.y - 7);
      });
      ctx.restore();
    }
  };

  new Chart(el("trendChart"), {
    type: "bar",
    data: {
      labels: LABELS,
      datasets: SERIES.map((series, index) => ({
        label: series.label,
        data: series.data,
        backgroundColor: CONCERN_CATEGORY_COLORS[series.key] || CONCERN_CATEGORY_COLORS.other,
        borderColor: '#FFFFFF',
        borderWidth: 1.5,
        barThickness: 36,
        maxBarThickness: 42,
        stack: "concerns"
      }))
    },
    plugins: [trendTotalLabelsPlugin],
    options: {
      responsive: true,
      maintainAspectRatio: false,
      scales: {
        x: { stacked: true, grid: { display: false } },
        y: {
          stacked: true,
          beginAtZero: true,
          suggestedMax: trendMaxTotal + 3,
          ticks: { precision: 0 },
          grid: { color: CIVIC_BLUE_PALETTE.gridLine },
          title: { display: true, text: "Concerns" }
        }
      },
      plugins: {
        legend: {
          position: "bottom",
          align: "start",
          usePointStyle: true,
          pointStyle: "circle",
          labels: {
            padding: 16,
            boxWidth: 10,
            boxHeight: 10,
            usePointStyle: true,
            pointStyle: "circle"
          }
        },
        tooltip: {
          filter: item => Number(item.raw) > 0,
          callbacks: {
            footer: items => {
              if (!items.length) return '';
              const index = items[0].dataIndex;
              return 'Monthly total: ' + trendMonthlyTotals[index];
            }
          }
        }
      }
    }
  });

  const topChartData = {
    barangay: TOP_BARANGAYS,
    category: TOP_CATEGORIES
  };
  const topChart = new Chart(el("topAffectedChart"), {
    type: "bar",
    data: {
      labels: topChartData.barangay.map(item => item.label),
      datasets: [{
        label: "Concerns",
        data: topChartData.barangay.map(item => item.total),
        backgroundColor: topChartData.barangay.map((_, index) => index === 0 ? CIVIC_BLUE_PALETTE.royalBlue : CIVIC_BLUE_PALETTE.deepNavy),
        borderRadius: 4,
        maxBarThickness: 32
      }]
    },
    options: {
      indexAxis: "y",
      responsive: true,
      maintainAspectRatio: false,
      scales: {
        x: { beginAtZero: true, ticks: { precision: 0 } },
        y: {
          grid: { display: false },
          ticks: {
            callback(value) {
              const label = this.getLabelForValue(value);
              return label.length > 24 ? label.slice(0, 21) + "…" : label;
            }
          }
        }
      },
      plugins: { legend: { display: false } }
    }
  });

  document.querySelectorAll("[data-top-chart-tab]").forEach(tab => {
    tab.addEventListener("click", () => {
      const selected = tab.dataset.topChartTab;
      document.querySelectorAll("[data-top-chart-tab]").forEach(item => {
        const active = item === tab;
        item.classList.toggle("active", active);
        item.setAttribute("aria-selected", active ? "true" : "false");
        item.tabIndex = active ? 0 : -1;
      });
      topChart.data.labels = topChartData[selected].map(item => item.label);
      topChart.data.datasets[0].data = topChartData[selected].map(item => item.total);
      topChart.data.datasets[0].label = selected === "barangay" ? "Concerns" : "Category reports";
      topChart.data.datasets[0].backgroundColor = topChartData[selected].map((_, index) =>
        index === 0 ? CIVIC_BLUE_PALETTE.royalBlue : CIVIC_BLUE_PALETTE.deepNavy
      );
      topChart.options.scales.y.ticks.callback = function (value) {
        const label = this.getLabelForValue(value);
        return label.length > 24 ? label.slice(0, 21) + "…" : label;
      };
      el("topAffectedChart").setAttribute(
        "aria-label",
        selected === "barangay" ? "Horizontal bar chart of top affected barangays" : "Horizontal bar chart of concerns by category"
      );
      el("topAffectedChartPanel").setAttribute("aria-labelledby", tab.id);
      topChart.update();
    });
  });
}
</script>
@endpush