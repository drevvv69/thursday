<!doctype html>
<html lang="en">
<head>
  <meta http-equiv="Content-Type" content="text/html; charset=utf-8"/>
  <title>{{ $reportTitle }}</title>
  <style>
    @page { size:A4 landscape; margin:10mm; }
    body { color:#1e293b; font-family:'DejaVu Sans',sans-serif; font-size:8pt; }
    .masthead { border-bottom:2px solid #0f2942; margin-bottom:16px; padding-bottom:9px; text-align:center; }
    .masthead h1 { color:#0f2942; font-size:15px; margin:0 0 3px; }
    .masthead p { color:#475569; font-size:9px; margin:0; }
    h2 { color:#0f2942; font-size:13px; margin:0 0 8px; }
    .meta { color:#475569; line-height:1.55; margin:0 0 12px; }
    .kpis { border-collapse:separate; border-spacing:5px; margin:0 -5px 12px; table-layout:fixed; width:calc(100% + 10px); }
    .kpis td { background:#f1f5f9; border:1px solid #e2e8f0; padding:8px; vertical-align:top; width:25%; }
    .kpi-label { color:#64748b; display:block; font-size:8px; font-weight:bold; margin-bottom:5px; }
    .kpi-value { color:#0f2942; display:block; font-size:12px; font-weight:bold; }
    .kpi-detail { color:#64748b; display:block; font-size:7px; margin-top:3px; }
    .report-table { border-collapse:collapse; table-layout:fixed; width:100%; }
    .report-table col:nth-child(1){width:11%}
    .report-table col:nth-child(2){width:9%}
    .report-table col:nth-child(3){width:11%}
    .report-table col:nth-child(4){width:14%}
    .report-table col:nth-child(5){width:15%}
    .report-table col:nth-child(6){width:22%}
    .report-table col:nth-child(7){width:10%}
    .report-table col:nth-child(8){width:8%}
    .report-table th,.report-table td { border:0; vertical-align:top; }
    .report-table td { overflow-wrap:break-word; word-break:normal; }
    .report-table th { overflow:visible; white-space:normal; overflow-wrap:break-word; word-break:normal; }
    .report-table .fixed-field { white-space:nowrap; }
    thead { display:table-header-group; }
    thead th { background-color:#0f294a; color:#ffffff; font-weight:700; font-size:8pt; padding:8px 6px; text-align:left; }
    tbody tr { page-break-inside:avoid; break-inside:avoid; }
    tbody td { color:#0f172a; background-color:#ffffff; font-size:8pt; padding:7px 6px; border-bottom:1px solid #cbd5e1; }
    tbody tr:nth-child(even) td { background-color:#f8fafc; }
    .empty { color:#64748b; padding:18px!important; text-align:center; }
    .footer { color:#64748b; font-size:7px; margin-top:12px; text-align:right; }
  </style>
</head>
<body>
  <header class="masthead">
    <h1>Municipality of Victoria</h1>
    <p>Oriental Mindoro, Philippines · Office of the Sangguniang Bayan</p>
  </header>
  <h2>{{ $reportTitle }}</h2>
  <p class="meta"><strong>Applied filters:</strong> {{ $filterSummary }}<br><strong>Generated:</strong> {{ $generatedAt }} · <strong>Matching records:</strong> {{ number_format($recordCount) }}</p>

  <table class="kpis" aria-label="Report summary">
    <tr>
      @foreach($kpis as $kpi)
        <td>
          <span class="kpi-label">{{ $kpi['label'] }}</span>
          <span class="kpi-value">{{ $kpi['value'] }}</span>
          <span class="kpi-detail">{{ $kpi['detail'] }}</span>
        </td>
      @endforeach
    </tr>
  </table>

  @php
    $pdfHeaders = $pdfHeaders ?? $detailHeaders ?? $headers;
    $pdfRows = $pdfRows ?? $detailRows ?? $tableRows;
  @endphp
  <table class="report-table">
    <colgroup>
      <col><col><col><col><col><col><col><col>
    </colgroup>
    <thead><tr>@foreach($pdfHeaders as $header)<th>{{ $header }}</th>@endforeach</tr></thead>
    <tbody>
      @forelse($pdfRows as $row)
        <tr>@foreach($row['cells'] as $cell)<td class="{{ in_array($loop->index, [0,1,7], true) ? 'fixed-field' : '' }}">{!! filled($cell) ? nl2br(e($cell)) : '-' !!}</td>@endforeach</tr>
      @empty
        <tr><td class="empty" colspan="{{ count($pdfHeaders) }}">No records matched the selected filters.</td></tr>
      @endforelse
    </tbody>
  </table>
  <p class="footer">Municipality of Victoria · Action Reports · Generated {{ $generatedAt }} · Exported by {{ auth()->user()?->name }} ({{ auth()->user()?->roleLabel() }}) · Applied filters: {{ $filterSummary }} · SHA-256 {{ $pdfIntegrityHash }}</p>
</body>
</html>
