<?php

namespace App\Services;

use RuntimeException;
use ZipArchive;

class HistoricalWorkbookReader
{
    /** @return array<int, string> */
    public function sheetNames(string $path): array
    {
        $archive = new ZipArchive;
        if ($archive->open($path) !== true) {
            throw new RuntimeException('The workbook archive cannot be opened.');
        }

        $xml = $archive->getFromName('xl/workbook.xml');
        $archive->close();
        if (! is_string($xml)) {
            throw new RuntimeException('The workbook manifest is missing.');
        }

        $workbook = simplexml_load_string($xml);
        if ($workbook === false) {
            throw new RuntimeException('The workbook manifest is invalid.');
        }

        $sheets = [];
        $workbook->registerXPathNamespace('s', 'http://schemas.openxmlformats.org/spreadsheetml/2006/main');
        foreach ($workbook->xpath('//s:sheet') ?: $workbook->sheets->sheet ?? [] as $sheet) {
            $sheets[] = (string) $sheet['name'];
        }

        return $sheets;
    }

    /** @return array{cells: array<string, array{value: float|string|null, formula: ?string}>, merged_cells: array<int, string>} */
    public function worksheet(string $path, string $sheetName): array
    {
        $archive = new ZipArchive;
        if ($archive->open($path) !== true) {
            throw new RuntimeException('The workbook archive cannot be opened.');
        }

        try {
            $workbook = $this->xml($archive, 'xl/workbook.xml');
            $relationships = $this->xml($archive, 'xl/_rels/workbook.xml.rels');
            $sharedStrings = $this->sharedStrings($archive);
            $dateStyles = $this->dateStyles($archive);
            $uses1904Dates = (string) ($workbook->workbookPr['date1904'] ?? '') === '1';
            $workbook->registerXPathNamespace('r', 'http://schemas.openxmlformats.org/officeDocument/2006/relationships');
            $workbook->registerXPathNamespace('s', 'http://schemas.openxmlformats.org/spreadsheetml/2006/main');
            $sheet = collect($workbook->xpath('//s:sheet') ?: $workbook->sheets->sheet ?? [])->first(fn ($sheet) => (string) $sheet['name'] === $sheetName);
            if ($sheet === null) {
                throw new RuntimeException('The requested worksheet is missing.');
            }
            $relationshipId = (string) $sheet->attributes('r', true)['id'];
            $relationships->registerXPathNamespace('p', 'http://schemas.openxmlformats.org/package/2006/relationships');
            $relationship = collect($relationships->xpath('//p:Relationship') ?: [])->first(fn ($relationship) => (string) $relationship['Id'] === $relationshipId);
            if ($relationship === null) {
                throw new RuntimeException('The worksheet relationship is missing.');
            }
            $worksheet = $this->xml($archive, 'xl/'.ltrim((string) $relationship['Target'], '/'));
            $cells = [];
            foreach ($worksheet->sheetData->row ?? [] as $row) {
                foreach ($row->c ?? [] as $cell) {
                    $reference = (string) $cell['r'];
                    $rawValue = (string) $cell->v;
                    $value = (string) $cell['t'] === 's' ? ($sharedStrings[(int) $rawValue] ?? null) : (is_numeric($rawValue) ? (float) $rawValue : $rawValue);
                    if (is_float($value) && isset($dateStyles[(int) ($cell['s'] ?? 0)])) {
                        $value = $this->excelDate($value, $uses1904Dates);
                    }
                    $cells[$reference] = ['value' => $value, 'formula' => isset($cell->f) ? (string) $cell->f : null];
                }
            }

            $worksheet->registerXPathNamespace('s', 'http://schemas.openxmlformats.org/spreadsheetml/2006/main');

            return ['cells' => $cells, 'merged_cells' => array_values(array_map(fn ($merge): string => (string) $merge['ref'], $worksheet->xpath('//s:mergeCell') ?: []))];
        } finally {
            $archive->close();
        }
    }

    private function xml(ZipArchive $archive, string $entry): \SimpleXMLElement
    {
        $xml = $archive->getFromName($entry);
        $parsed = is_string($xml) ? simplexml_load_string($xml) : false;
        if ($parsed === false) {
            throw new RuntimeException("The XLSX entry {$entry} is invalid.");
        }

        return $parsed;
    }

    /** @return array<int, string> */
    private function sharedStrings(ZipArchive $archive): array
    {
        $xml = $archive->getFromName('xl/sharedStrings.xml');
        if (! is_string($xml)) {
            return [];
        }
        $strings = simplexml_load_string($xml);

        if ($strings === false) {
            return [];
        }

        $strings->registerXPathNamespace('s', 'http://schemas.openxmlformats.org/spreadsheetml/2006/main');

        return array_map(function ($string): string {
            $string->registerXPathNamespace('s', 'http://schemas.openxmlformats.org/spreadsheetml/2006/main');

            return implode('', array_map('strval', $string->xpath('.//s:t') ?: []));
        }, $strings->xpath('//s:si') ?: []);
    }

    /** @return array<int, true> */
    private function dateStyles(ZipArchive $archive): array
    {
        $xml = $archive->getFromName('xl/styles.xml');
        $styles = is_string($xml) ? simplexml_load_string($xml) : false;
        if ($styles === false) {
            return [];
        }
        $styles->registerXPathNamespace('s', 'http://schemas.openxmlformats.org/spreadsheetml/2006/main');

        $customFormats = [];
        foreach ($styles->xpath('//s:numFmt') ?: [] as $format) {
            $customFormats[(int) $format['numFmtId']] = (string) $format['formatCode'];
        }

        $dateStyles = [];
        foreach ($styles->xpath('//s:cellXfs/s:xf') ?: [] as $index => $format) {
            $numberFormat = (int) ($format['numFmtId'] ?? 0);
            $code = $customFormats[$numberFormat] ?? '';
            if (in_array($numberFormat, range(14, 22), true) || preg_match('/[dmy]/i', $code) === 1) {
                $dateStyles[(int) $index] = true;
            }
        }

        return $dateStyles;
    }

    private function excelDate(float $serial, bool $uses1904Dates): string
    {
        $base = $uses1904Dates ? '1904-01-01' : '1899-12-30';

        return (new \DateTimeImmutable($base))->modify('+'.(int) floor($serial).' days')->format('Y-m-d');
    }
}
