@extends('layouts.staff')
@section('title', 'Action Reports')
@section('heading', 'Action Reports')
@section('lead', 'Review community concerns, decisions, recurring issues, and related ordinances.')
@section('crumb', 'Action Reports')
@section('heading-actions')
  <div class="row gap">
    <button type="button" class="btn" onclick="window.print()">Print</button>
    <button type="button" class="btn primary" id="exportCsv">Export CSV</button>
  </div>
@endsection
@push('head')
  <style>
    .reports-table{width:100%;min-width:0;table-layout:fixed}
    .table-wrap.reports-table-wrap{width:100%;min-width:0;max-width:100%;overflow:visible}
    .reports-table th,.reports-table td{padding:10px 12px;font-size:13px;text-align:left;vertical-align:middle;white-space:normal;overflow-wrap:anywhere}
    .reports-table th{color:var(--muted);font-size:11px;letter-spacing:.04em}
    .reports-table .report-reference-link{color:#0b2a5b;font-weight:700;overflow-wrap:anywhere}
    .reports-table .report-reference-link:hover{text-decoration:underline}
    .reports-table .report-decision .badge{max-width:100%;padding-right:5px;padding-left:5px;font-size:10px}
    .reports-table .report-flag{min-width:0}
    .report-flag-list{display:flex;width:100%;min-width:0;flex-direction:column;align-items:flex-start;gap:4px}
    .report-flag-badge{display:inline-block;max-width:100%;padding:2px 8px;border:1px solid #e2e8f0;border-radius:6px;background:#f1f5f9;color:#334155;font-size:12px;font-weight:500;line-height:1.35;white-space:normal;overflow-wrap:break-word;word-break:normal}
    .report-print-location{display:none}
    .reports-mobile-cards{display:none}
    .reports-mobile-card{min-width:0;padding:14px;border:1px solid var(--line);border-radius:8px;background:var(--card)}
    .reports-mobile-card-heading{display:flex;align-items:flex-start;justify-content:space-between;flex-wrap:wrap;gap:8px;margin-bottom:10px}
    .reports-mobile-reference{color:#0b2a5b;font-size:13px;font-weight:700;overflow-wrap:anywhere}
    .reports-mobile-fields{display:grid;gap:10px;margin:0}
    .reports-mobile-field{display:grid;grid-template-columns:82px minmax(0,1fr);align-items:start;gap:8px;min-width:0}
    .reports-mobile-field dt{color:var(--muted);font-size:11px;font-weight:700}
    .reports-mobile-field dd{min-width:0;margin:0;color:var(--ink);font-size:12px;overflow-wrap:anywhere}
    .reports-mobile-field .report-flag-list{align-items:flex-start}
    @media(max-width:767.98px){
      .table-wrap.reports-table-wrap{display:none}
      .reports-mobile-cards{display:grid;gap:10px}
    }
    .reports-table-help{margin:0;padding:10px 16px;border-bottom:1px solid var(--line);color:var(--muted);font-size:11px}
    @media print{
      @page{size:landscape;margin:8mm}
      .skip-link,.role-topbar,.role-utility-bar,.system-footer,
      .sb-page-heading-actions,.reports-date-filter,.reports-table-help{display:none!important}
      .role-main{width:100%!important;max-width:none!important;margin:0!important;padding:0!important}
      .sb-page-header{display:block!important;margin:0 0 8px!important;padding:0!important}
      .sb-page-header h1{font-size:18pt!important}
      .sb-page-header p{margin:4px 0!important;font-size:9pt!important}
      .reports-table-card{overflow:visible!important;border:0!important;box-shadow:none!important}
      .table-wrap.reports-table-wrap{display:block!important;width:100%!important;overflow:visible!important}
      .reports-mobile-cards{display:none!important}
      #reportsTable{display:table!important;width:100%!important;min-width:0!important;table-layout:fixed;font-size:7pt}
      #reportsTable thead{display:table-header-group}
      #reportsTable th,
      #reportsTable td{position:static!important;padding:3pt!important;font-size:7pt!important;white-space:normal!important;overflow-wrap:anywhere}
      #reportsTable tr{break-inside:avoid}
      #reportsTable .report-print-location{display:block!important;margin-top:3pt;padding-top:2pt;border-top:1px solid #999}
      #reportsTable a{color:#000!important;text-decoration:none!important}
      #reportsTable .badge{border:1px solid #999;background:#fff!important;color:#000!important}
    }
  </style>
@endpush
@section('content')
  <form class="filters sb-filter-bar card reports-date-filter" method="GET">
    <div>
      <label for="rp">Date range</label>
      <select id="rp" name="period">
        <option value="today" @selected($period === 'today')>Today</option>
        <option value="week" @selected($period === 'week')>This week</option>
        <option value="month" @selected($period === 'month')>This month</option>
        <option value="year" @selected($period === 'year')>This year</option>
        <option value="all" @selected($period === 'all')>All time</option>
      </select>
    </div>
    <div class="btns">
      <button type="submit" class="btn primary">Apply</button>
      <a class="btn" href="{{ route('staff.reports') }}">Reset</a>
    </div>
  </form>
  <section class="card flush reports-table-card">
    <div class="table-card-header">
      <h2>Action reports</h2>
      <p class="muted small" id="reports-table-help">{{ $rows->count() }} records · Print and CSV include location details.</p>
    </div>
    <div class="table-wrap reports-table-wrap" role="region" aria-label="Staff report table" aria-describedby="reports-table-help" tabindex="0">
      <table class="table reports-table" data-sortable id="reportsTable">
        <caption>Action report summary</caption>
        <colgroup>
          <col style="width:16%">
          <col style="width:14%">
          <col style="width:26%">
          <col style="width:14%">
          <col style="width:30%">
        </colgroup>
        <thead>
          <tr>
            <th scope="col" class="whitespace-nowrap">REFERENCE</th>
            <th scope="col" class="whitespace-nowrap">BARANGAY</th>
            <th scope="col">CATEGORIES</th>
            <th scope="col" class="whitespace-nowrap">DECISION</th>
            <th scope="col">FLAG TYPE</th>
          </tr>
        </thead>
        <tbody>
          @forelse($rows as $row)
            @php
              $flagTypes = $row['flag_type'] === 'NONE' ? [] : explode(', ', $row['flag_type']);
            @endphp
            <tr class="report-data-row" data-export-location="{{ $row['location'] }}">
              <td class="report-reference" data-export-value="{{ $row['reference'] }}">
                <a class="report-reference-link" href="{{ route('staff.concerns.show', $row['reference']) }}">{{ $row['reference'] }}</a>
              </td>
              <td class="report-barangay" data-export-value="{{ $row['barangay'] }}">{{ $row['barangay'] }}</td>
              <td class="report-categories" data-export-value="{{ $row['categories'] }}">{{ $row['categories'] }}</td>
              <td class="report-decision" data-export-value="{{ ucfirst(strtolower($row['decision']['label'])) }}">
                <span class="badge table-status-badge {{ $row['decision']['class'] }}">{{ ucfirst(strtolower($row['decision']['label'])) }}</span>
              </td>
              <td class="report-flag" data-export-value="{{ $row['flag_type'] === 'NONE' ? '—' : $row['flag_type'] }}">
                @if($flagTypes === [])
                  <span class="muted" aria-label="No flag">—</span>
                @else
                  <div class="report-flag-list">
                    @foreach($flagTypes as $flagType)
                      <span class="report-flag-badge inline-block rounded-md px-2 py-0.5 text-xs font-medium bg-slate-100 text-slate-700 border border-slate-200 leading-snug">{{ $flagType }}</span>
                    @endforeach
                  </div>
                @endif
                <span class="report-print-location"><strong>Location:</strong> {{ $row['location'] }}</span>
              </td>
            </tr>
          @empty
            <tr class="report-empty"><td colspan="5" class="empty">No concerns found for this date range.</td></tr>
          @endforelse
        </tbody>
      </table>
    </div>
    <div class="reports-mobile-cards" aria-label="Action report cards">
      @forelse($rows as $row)
        @php
          $flagTypes = $row['flag_type'] === 'NONE' ? [] : explode(', ', $row['flag_type']);
        @endphp
        <article class="reports-mobile-card">
          <div class="reports-mobile-card-heading">
            <a class="reports-mobile-reference" href="{{ route('staff.concerns.show', $row['reference']) }}">{{ $row['reference'] }}</a>
            <span class="badge table-status-badge {{ $row['decision']['class'] }}">{{ ucfirst(strtolower($row['decision']['label'])) }}</span>
          </div>
          <dl class="reports-mobile-fields">
            <div class="reports-mobile-field"><dt>Barangay</dt><dd>{{ $row['barangay'] }}</dd></div>
            <div class="reports-mobile-field"><dt>Categories</dt><dd>{{ $row['categories'] }}</dd></div>
            <div class="reports-mobile-field">
              <dt>Flag type</dt>
              <dd>
                @if($flagTypes === [])
                  <span class="muted">—</span>
                @else
                  <span class="report-flag-list">
                    @foreach($flagTypes as $flagType)
                      <span class="report-flag-badge">{{ $flagType }}</span>
                    @endforeach
                  </span>
                @endif
              </dd>
            </div>
          </dl>
        </article>
      @empty
        <p class="empty">No concerns found for this date range.</p>
      @endforelse
    </div>
  </section>
@endsection
@push('scripts')
  <script>
    document.getElementById("exportCsv").addEventListener("click", () => {
      const table = document.getElementById("reportsTable");
      const cleanCell = value => value.replace(/[\r\n]+/g, " ").replace(/[▲▼]/g, "").trim();
      const csvRow = values => values.map(value => '"' + cleanCell(value).replace(/"/g, '""') + '"').join(",");
      const headers = ["REFERENCE", "BARANGAY", "CATEGORIES", "DECISION", "FLAG TYPE", "LOCATION"];
      const rows = [...table.tBodies[0].querySelectorAll(".report-data-row")];
      const lines = [csvRow(headers), ...rows.map(row => {
        const values = [...row.cells].map(cell => cell.dataset.exportValue || cell.textContent);
        values.push(row.dataset.exportLocation || "—");
        return csvRow(values);
      })];
      const blob = new Blob(["\uFEFF" + lines.join("\r\n")], { type: "text/csv;charset=utf-8" });
      const link = document.createElement("a");
      link.href = URL.createObjectURL(blob);
      link.download = "legislative-concern-summary-report.csv";
      link.click();
      setTimeout(() => URL.revokeObjectURL(link.href), 0);
      window.UI?.announce("Legislative and concern summary CSV exported.");
    });
  </script>
@endpush
