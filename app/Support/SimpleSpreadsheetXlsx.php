<?php

namespace App\Support;

use RuntimeException;
use DOMDocument;
use PharData;

class SimpleSpreadsheetXlsx
{
    /**
     * @return array<int, array<int, string>>
     */
    public static function readFirstWorksheet(string $path): array
    {
        $archive = new PharData($path);
        $sheetPath = 'xl/worksheets/sheet1.xml';
        if (! isset($archive[$sheetPath])) {
            throw new RuntimeException('The workbook does not contain a readable first worksheet.');
        }

        $sheetEntry = $archive[$sheetPath];
        if ($sheetEntry->getSize() > 4 * 1024 * 1024) {
            throw new RuntimeException('The worksheet is too large to import.');
        }
        $sheetXml = $sheetEntry->getContent();

        $sharedStrings = [];
        if (isset($archive['xl/sharedStrings.xml'])) {
            $stringsEntry = $archive['xl/sharedStrings.xml'];
            if ($stringsEntry->getSize() > 4 * 1024 * 1024) {
                throw new RuntimeException('The workbook shared strings are too large to import.');
            }
            $stringsXml = $stringsEntry->getContent();
            $stringsDocument = self::parseXml($stringsXml);
            foreach ($stringsDocument->getElementsByTagNameNS(
                'http://schemas.openxmlformats.org/spreadsheetml/2006/main',
                'si',
            ) as $string) {
                $text = '';
                foreach ($string->getElementsByTagNameNS(
                    'http://schemas.openxmlformats.org/spreadsheetml/2006/main',
                    't',
                ) as $part) {
                    $text .= $part->textContent;
                }
                $sharedStrings[] = $text;
            }
        }

        $document = self::parseXml($sheetXml);
        $rows = [];
        foreach ($document->getElementsByTagNameNS(
            'http://schemas.openxmlformats.org/spreadsheetml/2006/main',
            'row',
        ) as $rowNode) {
            $row = [];
            foreach ($rowNode->getElementsByTagNameNS(
                'http://schemas.openxmlformats.org/spreadsheetml/2006/main',
                'c',
            ) as $cell) {
                $reference = $cell->getAttribute('r');
                if (! preg_match('/^([A-Z]+)/', $reference, $match)) {
                    continue;
                }
                $column = self::columnIndex($match[1]);
                $valueNodes = $cell->getElementsByTagNameNS(
                    'http://schemas.openxmlformats.org/spreadsheetml/2006/main',
                    $cell->getAttribute('t') === 'inlineStr' ? 't' : 'v',
                );
                $value = $valueNodes->length ? $valueNodes->item(0)->textContent : '';
                if ($cell->getAttribute('t') === 's') {
                    $value = $sharedStrings[(int) $value] ?? '';
                }
                $row[$column] = $value;
            }
            if ($row !== []) {
                ksort($row);
                $rows[] = array_values(array_replace(array_fill(0, max(array_keys($row)) + 1, ''), $row));
            }
        }

        return $rows;
    }

    /**
     * @param array<int, string> $headers
     * @param array<int, array<int, scalar|null>> $rows
     */
    public static function render(string $sheetName, array $headers, array $rows): string
    {
        $files = [
            '[Content_Types].xml' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
                .'<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
                .'<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
                .'<Default Extension="xml" ContentType="application/xml"/>'
                .'<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
                .'<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>'
                .'<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'
                .'</Types>',
            '_rels/.rels' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
                .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
                .'<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
                .'</Relationships>',
        ];
        $safeSheetName = htmlspecialchars(mb_substr($sheetName, 0, 31), ENT_QUOTES | ENT_XML1 | ENT_SUBSTITUTE, 'UTF-8');
        $files['xl/workbook.xml'] = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
                .'<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
                .'<sheets><sheet name="'.$safeSheetName.'" sheetId="1" r:id="rId1"/></sheets></workbook>';
        $files['xl/_rels/workbook.xml.rels'] = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
                .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
                .'<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>'
                .'<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>'
                .'</Relationships>';
        $files['xl/styles.xml'] = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
                .'<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
                .'<fonts count="2"><font><sz val="11"/><name val="Calibri"/></font><font><b/><color rgb="FFFFFFFF"/><sz val="11"/><name val="Calibri"/></font></fonts>'
                .'<fills count="3"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill><fill><patternFill patternType="solid"><fgColor rgb="FF0F2942"/><bgColor indexed="64"/></patternFill></fill></fills>'
                .'<borders count="1"><border><left/><right/><top/><bottom/><diagonal/></border></borders>'
                .'<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
                .'<cellXfs count="2"><xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/><xf numFmtId="0" fontId="1" fillId="2" borderId="0" xfId="0" applyFont="1" applyFill="1"/></cellXfs>'
                .'<cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles></styleSheet>';

        $allRows = array_merge([$headers], $rows);
        $sheet = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            .'<sheetViews><sheetView workbookViewId="0"><pane ySplit="1" topLeftCell="A2" activePane="bottomLeft" state="frozen"/></sheetView></sheetViews>'
            .'<sheetData>';
        foreach ($allRows as $rowIndex => $row) {
            $number = $rowIndex + 1;
            $sheet .= '<row r="'.$number.'">';
            foreach (array_values($row) as $columnIndex => $value) {
                $reference = self::columnName($columnIndex + 1).$number;
                $text = htmlspecialchars((string) ($value ?? ''), ENT_QUOTES | ENT_XML1 | ENT_SUBSTITUTE, 'UTF-8');
                $style = $rowIndex === 0 ? ' s="1"' : '';
                $sheet .= '<c r="'.$reference.'" t="inlineStr"'.$style.'><is><t xml:space="preserve">'.$text.'</t></is></c>';
            }
            $sheet .= '</row>';
        }
        $files['xl/worksheets/sheet1.xml'] = $sheet.'</sheetData></worksheet>';

        return self::zip($files);
    }

    private static function zip(array $files): string
    {
        $archive = '';
        $directory = '';
        foreach ($files as $name => $contents) {
            $nameLength = strlen($name);
            $size = strlen($contents);
            $checksum = (int) sprintf('%u', crc32($contents));
            $offset = strlen($archive);
            $archive .= pack('VvvvvvVVVvv', 0x04034b50, 20, 0, 0, 0, 0, $checksum, $size, $size, $nameLength, 0)
                .$name.$contents;
            $directory .= pack('VvvvvvvVVVvvvvvVV', 0x02014b50, 20, 20, 0, 0, 0, 0, $checksum, $size, $size, $nameLength, 0, 0, 0, 0, 0, $offset)
                .$name;
        }
        $directoryOffset = strlen($archive);
        $directorySize = strlen($directory);
        $fileCount = count($files);

        return $archive.$directory.pack('VvvvvVVv', 0x06054b50, 0, 0, $fileCount, $fileCount, $directorySize, $directoryOffset, 0);
    }

    private static function columnName(int $column): string
    {
        $name = '';
        while ($column > 0) {
            $remainder = ($column - 1) % 26;
            $name = chr(65 + $remainder).$name;
            $column = intdiv($column - 1, 26);
        }

        return $name;
    }

    private static function columnIndex(string $column): int
    {
        $index = 0;
        foreach (str_split($column) as $letter) {
            $index = ($index * 26) + ord($letter) - 64;
        }

        return $index - 1;
    }

    private static function parseXml(string $xml): DOMDocument
    {
        $document = new DOMDocument();
        $previousErrorMode = libxml_use_internal_errors(true);
        try {
            if (! $document->loadXML($xml, LIBXML_NONET | LIBXML_NOBLANKS)) {
                throw new RuntimeException('The workbook contains invalid XML.');
            }
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previousErrorMode);
        }

        return $document;
    }
}
