<!doctype html>
<html lang="en">
<head>
  <meta http-equiv="Content-Type" content="text/html; charset=utf-8"/>
  <title>{{ $reportTitle }}</title>
  <style>
    @page { margin: 28px 30px; }
    body { color:#1e293b; font-family:'DejaVu Sans',sans-serif; font-size:9px; }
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
    .report-table th,.report-table td { border:0; vertical-align:top; }
    .report-table td { overflow-wrap:break-word; }
    thead th { background-color:#0f294a; color:#ffffff; font-weight:700; font-size:10px; padding:8px 10px; text-align:left; }
    tbody td { color:#0f172a; background-color:#ffffff; font-size:10px; padding:7px 10px; border-bottom:1px solid #cbd5e1; }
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
    $pdfHeaders = $detailHeaders ?? $headers;
    $pdfRows = $detailRows ?? $tableRows;
  @endphp
  <table class="report-table">
    <thead><tr>@foreach($pdfHeaders as $header)<th>{{ $header }}</th>@endforeach</tr></thead>
    <tbody>
      @forelse($pdfRows as $row)
        <tr>@foreach($row['cells'] as $cell)<td>{{ filled($cell) ? $cell : '-' }}</td>@endforeach</tr>
      @empty
        <tr><td class="empty" colspan="{{ count($pdfHeaders) }}">No records matched the selected filters.</td></tr>
      @endforelse
    </tbody>
  </table>
  <p class="footer">Municipality of Victoria · Action Reports</p>
</body>
</html>
