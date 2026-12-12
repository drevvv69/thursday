<?php

namespace App\Support;

use Dompdf\Dompdf;
use Dompdf\Options;

class SimpleReportPdf
{
    /**
     * @param array<int, array{label: string, width: int}> $columns
     * @param array<int, array<int, string>> $rows
     * @param array<int, string> $metadata
     */
    public static function render(string $title, array $columns, array $rows, array $metadata = []): string
    {
        $headers = implode('', array_map(
            fn (array $column) => '<th>'.e($column['label']).'</th>',
            $columns,
        ));
        $body = '';
        foreach ($rows as $row) {
            $body .= '<tr>';
            foreach ($columns as $index => $_column) {
                $value = trim((string) ($row[$index] ?? ''));
                $body .= '<td>'.($value === '' ? '-' : e($value)).'</td>';
            }
            $body .= '</tr>';
        }
        if ($body === '') {
            $body = '<tr><td colspan="'.count($columns).'">No records found.</td></tr>';
        }

        $exporter = auth()->user();
        $exportedAt = now()->format('Y-m-d H:i:s');
        $exporterLabel = $exporter
            ? $exporter->name.' ('.$exporter->roleLabel().')'
            : 'System';
        $integrityHash = ExportSecurity::integrityHash(json_encode([
            $title,
            $columns,
            $rows,
            $metadata,
            $exportedAt,
            $exporterLabel,
        ], JSON_UNESCAPED_SLASHES));
        $metadataHtml = implode('<br>', array_map(fn (string $line) => e($line), $metadata));
        $filterMetadata = array_values(array_filter(
            $metadata,
            fn (string $line) => ! str_starts_with($line, 'Generated:') && ! str_starts_with($line, 'Records:'),
        ));
        $filterText = $filterMetadata === [] ? 'All' : implode(' · ', $filterMetadata);
        $html = '<!doctype html><html><head><meta http-equiv="Content-Type" content="text/html; charset=utf-8">'
            .'<style>@page{size:A4 landscape;margin:10mm}body{font-family:"DejaVu Sans",sans-serif;font-size:8pt;color:#0f172a}'
            .'h1{font-size:15pt;margin:0 0 5px;color:#0f294a}.meta{font-size:8pt;color:#475569;margin-bottom:10px}'
            .'table{width:100%;border-collapse:collapse;table-layout:fixed}thead{display:table-header-group}'
            .'th{background:#0f294a;color:#fff;font-size:8pt;padding:7px 6px;text-align:left;overflow:visible}'
            .'td{padding:7px 6px;border-bottom:1px solid #cbd5e1;overflow-wrap:break-word;word-break:normal}'
            .'tr{page-break-inside:avoid;break-inside:avoid}tr:nth-child(even) td{background:#f8fafc}'
            .'footer{margin-top:10px;color:#64748b;font-size:7pt;text-align:right}</style></head><body>'
            .'<h1>'.e($title).'</h1><div class="meta">'.$metadataHtml.'</div>'
            .'<table><thead><tr>'.$headers.'</tr></thead><tbody>'.$body.'</tbody></table>'
            .'<footer>Generated: '.e($exportedAt).' · Exported by: '.e($exporterLabel).'<br>'
            .'Applied filters: '.e($filterText).'<br>'
            .'SHA-256 Integrity Hash: '.e($integrityHash).'</footer></body></html>';

        $options = new Options();
        $options->setDefaultFont('DejaVu Sans');
        $options->setIsRemoteEnabled(false);
        $dompdf = new Dompdf($options);
        $dompdf->loadHtml($html, 'UTF-8');
        $dompdf->setPaper('A4', 'landscape');
        $dompdf->render();
        ExportSecurity::encryptPdf($dompdf);

        return $dompdf->output();
    }
}
