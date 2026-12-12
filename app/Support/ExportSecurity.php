<?php

namespace App\Support;

use App\Services\AuditLogger;
use Dompdf\Dompdf;

final class ExportSecurity
{
    public static function csvSafe(string $value): string
    {
        return preg_match('/^[\s]*[=+\-@]/', $value) === 1 ? "'".$value : $value;
    }

    public static function renderCsv(array $headers, iterable $rows, bool $utf8Bom = false): string
    {
        $output = fopen('php://temp', 'w+');
        if ($output === false) {
            throw new \RuntimeException('Unable to create the CSV export.');
        }

        try {
            if ($utf8Bom && fwrite($output, "\xEF\xBB\xBF") === false) {
                throw new \RuntimeException('Unable to write the CSV UTF-8 signature.');
            }

            $writeRow = static function (array $row) use ($output): void {
                $values = array_map(
                    fn ($value) => self::csvSafe((string) ($value ?? '')),
                    $row,
                );
                if (fputcsv($output, $values, ',', '"', '') === false) {
                    throw new \RuntimeException('Unable to write a CSV export row.');
                }
            };

            if (fputcsv($output, $headers, ',', '"', '') === false) {
                throw new \RuntimeException('Unable to write the CSV export headers.');
            }
            foreach ($rows as $row) {
                $writeRow($row);
            }

            rewind($output);
            $csv = stream_get_contents($output);
            if ($csv === false) {
                throw new \RuntimeException('Unable to read the CSV export.');
            }

            return $csv;
        } finally {
            fclose($output);
        }
    }

    public static function integrityHash(string $content): string
    {
        return hash('sha256', $content);
    }

    public static function encryptPdf(Dompdf $dompdf): void
    {
        $ownerPassword = hash('sha256', (string) config('app.key').'municipal-pdf-owner');
        $dompdf->getCanvas()->get_cpdf()->setEncryption('', $ownerPassword, ['print']);
    }

    public static function audit(string $format, string $module, array $filters, int $recordCount, string $content): void
    {
        $filterParts = [];
        foreach ($filters as $key => $value) {
            $filterValue = is_scalar($value) || $value === null
                ? (string) $value
                : json_encode($value, JSON_UNESCAPED_SLASHES);
            $filterParts[] = $key.'='.($filterValue === '' ? 'All' : $filterValue);
        }
        $filterText = $filterParts === [] ? 'All filters' : implode('; ', $filterParts);
        AuditLogger::security(
            'Exported '.$format,
            'Module: '.$module.'; Filters: '.$filterText.'; Records: '.$recordCount.'; SHA-256: '.self::integrityHash($content),
        );
    }
}
