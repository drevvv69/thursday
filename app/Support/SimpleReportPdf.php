<?php

namespace App\Support;

class SimpleReportPdf
{
    /**
     * @param array<int, array{label: string, width: int}> $columns
     * @param array<int, array<int, string>> $rows
     * @param array<int, string> $metadata
     */
    public static function render(string $title, array $columns, array $rows, array $metadata = []): string
    {
        $pageWidth = 792;
        $margin = 30;
        $tableWidth = $pageWidth - ($margin * 2);
        $columnWidths = self::columnWidths($columns, $tableWidth);
        $lineHeight = 10;
        $headerTop = 500 - (count($metadata) * 13);
        $bodyTop = $headerTop - 24;
        $bottom = 34;
        $maxLines = max(1, (int) floor(($bodyTop - $bottom - 8) / $lineHeight));
        $tableRows = [];

        foreach ($rows as $row) {
            $cells = [];
            foreach ($columns as $index => $column) {
                $text = self::clean((string) ($row[$index] ?? ''));
                $characters = max(8, (int) floor(($columnWidths[$index] - 8) / 4.3));
                $cells[] = $text === '' ? ['-'] : explode("\n", wordwrap($text, $characters, "\n", true));
            }
            $segments = max(1, (int) ceil(max(array_map('count', $cells)) / $maxLines));
            for ($segment = 0; $segment < $segments; $segment++) {
                $segmentCells = array_map(
                    fn (array $cell) => array_slice($cell, $segment * $maxLines, $maxLines),
                    $cells
                );
                $height = max(1, max(array_map('count', $segmentCells))) * $lineHeight + 8;
                $tableRows[] = ['cells' => $segmentCells, 'height' => $height];
            }
        }

        if ($tableRows === []) {
            $tableRows[] = ['cells' => [['No records found.']], 'height' => 24];
        }

        $pages = [[]];
        $pageIndex = 0;
        $cursor = $bodyTop;
        foreach ($tableRows as $row) {
            if ($cursor - $row['height'] < $bottom && $pages[$pageIndex] !== []) {
                $pages[] = [];
                $pageIndex++;
                $cursor = $bodyTop;
            }
            $pages[$pageIndex][] = $row;
            $cursor -= $row['height'];
        }

        $objects = [
            '<< /Type /Catalog /Pages 2 0 R >>',
            '<< /Type /Pages /Kids ['.implode(' ', array_map(
                fn ($index) => (5 + $index * 2).' 0 R',
                array_keys($pages)
            )).'] /Count '.count($pages).' >>',
            '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>',
            '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold >>',
        ];

        foreach ($pages as $pageIndex => $pageRows) {
            $content = "BT\n/F2 16 Tf\n1 0 0 1 {$margin} 574 Tm\n(".self::escape($title).") Tj\nET\n";
            $content .= "BT\n/F1 8 Tf\n1 0 0 1 700 578 Tm\n(".self::escape('Page '.($pageIndex + 1).' of '.count($pages)).") Tj\nET\n";
            $metadataY = 548;
            foreach ($metadata as $line) {
                $content .= "BT\n/F1 8 Tf\n1 0 0 1 {$margin} {$metadataY} Tm\n(".self::escape(self::clean($line)).") Tj\nET\n";
                $metadataY -= 13;
            }

            $content .= "0.059 0.161 0.290 rg\n{$margin} ".($headerTop - 24)." {$tableWidth} 24 re f\n";
            $content .= "1 1 1 rg\n";
            $content .= "0.78 G\n0.5 w\n{$margin} ".($headerTop - 24)." {$tableWidth} 24 re S\n";
            $x = $margin;
            foreach ($columns as $index => $column) {
                $content .= "BT\n/F2 8 Tf\n1 0 0 1 ".($x + 4).' '.($headerTop - 15)." Tm\n(".self::escape($column['label']).") Tj\nET\n";
                $x += $columnWidths[$index];
                if ($index < count($columns) - 1) {
                    $content .= "{$x} ".($headerTop - 24)." m {$x} {$headerTop} l S\n";
                }
            }

            $content .= "0.059 0.090 0.173 rg\n";
            $rowTop = $bodyTop;
            foreach ($pageRows as $index => $row) {
                $rowBottom = $rowTop - $row['height'];
                if ($index % 2 === 1) {
                    $content .= "0.97 0.98 0.99 rg\n{$margin} {$rowBottom} {$tableWidth} {$row['height']} re f\n";
                }
                $content .= "0.82 G\n0.5 w\n{$margin} {$rowBottom} {$tableWidth} {$row['height']} re S\n";
                $x = $margin;
                foreach ($row['cells'] as $columnIndex => $cellLines) {
                    if ($columnIndex > 0) {
                        $content .= "{$x} {$rowBottom} m {$x} {$rowTop} l S\n";
                    }
                    $y = $rowTop - 13;
                    foreach ($cellLines as $line) {
                        $content .= "BT\n/F1 8 Tf\n1 0 0 1 ".($x + 4)." {$y} Tm\n(".self::escape($line).") Tj\nET\n";
                        $y -= $lineHeight;
                    }
                    $x += $columnWidths[$columnIndex];
                }
                $rowTop = $rowBottom;
            }

            $pageObject = 5 + $pageIndex * 2;
            $streamObject = $pageObject + 1;
            $objects[] = "<< /Type /Page /Parent 2 0 R /MediaBox [0 0 {$pageWidth} 612] /Resources << /Font << /F1 3 0 R /F2 4 0 R >> >> /Contents {$streamObject} 0 R >>";
            $objects[] = "<< /Length ".strlen($content)." >>\nstream\n".$content."\nendstream";
        }

        $pdf = "%PDF-1.4\n";
        $offsets = [0];
        foreach ($objects as $index => $object) {
            $offsets[] = strlen($pdf);
            $pdf .= ($index + 1)." 0 obj\n".$object."\nendobj\n";
        }
        $xref = strlen($pdf);
        $pdf .= "xref\n0 ".(count($objects) + 1)."\n0000000000 65535 f \n";
        for ($index = 1; $index <= count($objects); $index++) {
            $pdf .= sprintf("%010d 00000 n \n", $offsets[$index]);
        }
        $pdf .= "trailer\n<< /Size ".(count($objects) + 1)." /Root 1 0 R >>\n";
        $pdf .= "startxref\n".$xref."\n%%EOF";

        return $pdf;
    }

    private static function columnWidths(array $columns, int $tableWidth): array
    {
        $requestedTotal = array_sum(array_column($columns, 'width'));
        $widths = [];
        $used = 0;
        foreach ($columns as $index => $column) {
            $width = $index === count($columns) - 1
                ? $tableWidth - $used
                : (int) floor($tableWidth * $column['width'] / max(1, $requestedTotal));
            $widths[] = $width;
            $used += $width;
        }

        return $widths;
    }

    private static function clean(string $value): string
    {
        $value = preg_replace('/\s+/', ' ', trim($value)) ?: '';

        return preg_replace('/[^\x20-\x7E]/', '', $value) ?: '';
    }

    private static function escape(string $value): string
    {
        return str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], $value);
    }
}
