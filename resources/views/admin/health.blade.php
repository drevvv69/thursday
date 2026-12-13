@extends('layouts.admin')
@section('title','Dashboard')
@section('heading','Dashboard')
@section('lead','')
@section('content')
@php($periodSuffix = $selectedPeriod !== null ? ' in '.strtolower($timeRanges[$selectedPeriod]) : '')
<div class="health-toolbar">
  <div class="health-live-status">
    <span class="health-live-indicator" aria-hidden="true"></span>
    <div class="health-status-copy">
      <span class="health-status-title">Live application and system status</span>
      <span class="health-status-caption">Application, database, storage and logs</span>
    </div>
  </div>
  <div class="health-controls">
    <span class="health-checked-at">
      <span class="health-checked-label">Last checked</span>
      <time datetime="{{ $lastChecked->timezone('Asia/Manila')->toIso8601String() }}">{{ $lastChecked->timezone('Asia/Manila')->format('d M Y, h:i A') }}</time>
    </span>
    <a href="{{ request()->fullUrl() }}" class="btn health-refresh">Refresh status</a>
  </div>
</div>
<form class="health-kpi-filters" method="GET" action="{{ route('admin.dashboard') }}">
  <label for="kpi-period">
    Time period
    <select class="form-select" id="kpi-period" name="period">
      <option value="">All time</option>
      @foreach($timeRanges as $value => $label)
        <option value="{{ $value }}" @selected($selectedPeriod === $value)>{{ $label }}</option>
      @endforeach
    </select>
  </label>
  <label for="kpi-user-status">
    Account status
    <select class="form-select" id="kpi-user-status" name="user_status">
      <option value="">All statuses</option>
      @foreach(['active' => 'Active', 'pending' => 'Pending Activation', 'inactive' => 'Inactive'] as $status => $label)
        <option value="{{ $status }}" @selected($selectedUserStatus === $status)>{{ $label }}</option>
      @endforeach
    </select>
  </label>
  <div class="health-kpi-filter-actions">
    <button type="submit" class="btn primary">Filter</button>
    <a class="btn" href="{{ route('admin.dashboard') }}">Reset</a>
  </div>
</form>
<div class="kpi-grid civic-kpi-grid civic-kpi-grid--four">
  <a class="card kpi-card kpi-card--primary civic-kpi civic-kpi-primary" href="{{ route('admin.members.index') }}">
    <div class="civic-kpi-copy">
      <h2 class="kpi-label civic-kpi-label">Total Users</h2>
      <div class="kpi-value civic-kpi-value">{{ $kpiMetricsAvailable ? number_format($totalUsers) : '—' }}</div>
    </div>
    <span class="civic-kpi-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M20 8v6m3-3h-6"/></svg></span>
  </a>
  <a class="card kpi-card civic-kpi civic-kpi-secondary" href="{{ route('admin.members.index', ['role' => 'citizen']) }}">
    <div class="civic-kpi-copy">
      <h2 class="kpi-label civic-kpi-label">Victoria Masterlist</h2>
      <div class="kpi-value civic-kpi-value">{{ $kpiMetricsAvailable ? number_format($citizenCount) : '—' }}</div>
    </div>
    <span class="civic-kpi-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><circle cx="9" cy="7" r="4"/><path d="M2 21v-2a4 4 0 0 1 4-4h6a4 4 0 0 1 4 4v2"/><path d="M17 11a4 4 0 1 0 0-8m5 18v-2a4 4 0 0 0-3-3.87"/></svg></span>
  </a>
  <a class="card kpi-card civic-kpi civic-kpi-secondary" href="{{ route('admin.members.index', ['role' => 'sb_member']) }}">
    <div class="civic-kpi-copy">
      <h2 class="kpi-label civic-kpi-label">SB Members</h2>
      <div class="kpi-value civic-kpi-value">{{ $kpiMetricsAvailable ? number_format($sbMemberCount) : '—' }}</div>
    </div>
    <span class="civic-kpi-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><circle cx="9" cy="7" r="4"/><path d="M2 21v-2a4 4 0 0 1 4-4h6a4 4 0 0 1 4 4v2"/><path d="M17 11a4 4 0 1 0 0-8m5 18v-2a4 4 0 0 0-3-3.87"/></svg></span>
  </a>
  <a class="card kpi-card civic-kpi civic-kpi-secondary" href="{{ route('staff.concerns.index') }}">
    <div class="civic-kpi-copy">
      <h2 class="kpi-label civic-kpi-label">Total Concerns</h2>
      <div class="kpi-value civic-kpi-value">{{ $kpiMetricsAvailable ? number_format($totalConcerns) : '—' }}</div>
    </div>
    <span class="civic-kpi-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M7 3h8l4 4v18H5V3h2Z"/><path d="M9 9h6M9 13h6M9 17h4"/></svg></span>
  </a>
</div>
<h2 class="admin-section-heading">System Health &amp; Diagnostics</h2>
<div class="grid-2 health-grid">
  <section class="card">
    <div class="health-card-heading">
      <h2>System storage</h2>
      <span class="pill {{ $storageStatus === 'Healthy' ? 'green' : ($storageStatus === 'Warning' ? 'warning' : 'red') }}">{{ $storageStatus }}</span>
    </div>
    <p class="muted small">Live capacity for the server volume containing application files.</p>
    <div class="act">
      <b>{{ number_format($usedStorage/1073741824,2) }} GB used of {{ number_format($totalStorage/1073741824,2) }} GB</b>
      <div class="password-meter" role="progressbar" aria-label="Server storage used" aria-valuemin="0" aria-valuemax="100" aria-valuenow="{{ (int) round($storagePercent) }}"><span style="width:{{ $storagePercent }}%;background:{{ $storagePercent >= 90 ? '#b42318' : ($storagePercent >= 80 ? '#8a5a00' : '#1f7a3d') }}"></span></div>
      <div class="muted small">{{ number_format($freeStorage/1073741824,2) }} GB free ({{ number_format($storagePercent,1) }}% used)</div>
    </div>
    <div class="top-rule"><b>Total photo storage used:</b> @if($photoUsed !== null){{ number_format($photoUsed/1048576,1) }} MB @else <span class="muted">Unavailable; photo storage could not be calculated.</span>@endif</div>
  </section>
  <section class="card">
    <div class="health-card-heading">
      <h2>Application</h2>
      <span class="pill green">Operational</span>
    </div>
    <p class="muted small">The application is responding to this dashboard request.</p>
    <div class="act">
      <div><b>PHP:</b> {{ PHP_VERSION }}</div>
      <div><b>Laravel:</b> {{ app()->version() }}</div>
      <div><b>Environment:</b> {{ app()->environment() }}</div>
    </div>
    <div class="top-rule muted small">Host uptime history is not collected by this application.</div>
  </section>
  <section class="card">
    <div class="health-card-heading">
      <h2>Database connectivity</h2>
      <span class="pill {{ $dbStatus === 'Connected' ? 'green' : ($dbStatus === 'Slow' ? 'warning' : 'red') }}">{{ $dbStatus }}</span>
    </div>
    <p class="muted small">Live database connection check.</p>
    <div class="act">
      <div><b>Response time:</b> {{ number_format($dbMs,1) }} ms</div>
      <div class="muted small">Checked at {{ $lastChecked->timezone('Asia/Manila')->format('h:i A') }}</div>
    </div>
  </section>
  <section class="card">
    <div class="health-card-heading">
      <h2>Application errors</h2>
      <span class="pill {{ $logStatus === 'Available' ? 'green' : ($logStatus === 'Partial' ? 'warning' : 'grey') }}">{{ $logStatus }}</span>
    </div>
    <p class="muted small">Error-level entries in the configured Laravel logs.</p>
    <div class="grid-2 act health-error-counts">
      <div><div class="num">{{ in_array($logStatus, ['Available', 'Partial'], true) ? $errors24h : '—' }}</div><div class="muted small">Last 24 hours</div></div>
      <div><div class="num">{{ in_array($logStatus, ['Available', 'Partial'], true) ? $errors7d : '—' }}</div><div class="muted small">Last 7 days</div></div>
    </div>
    @if($logStatus === 'Partial')
      <div class="muted small">Some log files could not be read; totals may be incomplete.</div>
    @endif
  </section>
</div>
@endsection