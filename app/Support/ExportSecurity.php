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
            $filterParts[] = $key.'='.($value === '' ? 'All' : (string) $value);
        }
        $filterText = $filterParts === [] ? 'All filters' : implode('; ', $filterParts);
        AuditLogger::security(
            'Exported '.$format,
            'Module: '.$module.'; Filters: '.$filterText.'; Records: '.$recordCount.'; SHA-256: '.self::integrityHash($content),
        );
    }
}
