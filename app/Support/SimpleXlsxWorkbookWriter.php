<?php

namespace App\Support;

use Illuminate\Support\Facades\File;
use RuntimeException;
use ZipArchive;

class SimpleXlsxWorkbookWriter
{
    /**
     * @param array<int, array{
     *     name: string,
     *     title?: string,
     *     metadata?: array<int, array{label: string, value: string}>,
     *     headers: array<int, string>,
     *     rows: array<int, array<int, string|int|float|null>>,
     *     totals?: array<int, string|int|float|null>,
     *     column_formats?: array<int, string>,
     *     cell_formats?: array<int, array<int, string>>
     * }> $sheets
     */
    public function write(array $sheets): string
    {
        if (! class_exists(ZipArchive::class)) {
            throw new RuntimeException('El servidor no tiene disponible la extension ZIP necesaria para generar archivos XLSX.');
        }

        // Production containers may restrict the OS temporary directory. Laravel's
        // storage directory is the application-managed writable location.
        $directory = storage_path('app/exports');
        File::ensureDirectoryExists($directory);
        $path = $directory.DIRECTORY_SEPARATOR.'comisiones-'.bin2hex(random_bytes(12)).'.xlsx';

        $zip = new ZipArchive;

        if ($zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            @unlink($path);

            throw new RuntimeException('No se pudo crear el archivo XLSX.');
        }

        try {
            $safeSheets = $this->safeSheets($sheets);
            $zip->addFromString('[Content_Types].xml', $this->contentTypes(count($safeSheets)));
            $zip->addFromString('_rels/.rels', $this->rootRelationships());
            $zip->addFromString('xl/workbook.xml', $this->workbook($safeSheets));
            $zip->addFromString('xl/_rels/workbook.xml.rels', $this->workbookRelationships(count($safeSheets)));
            $zip->addFromString('xl/styles.xml', $this->styles());

            foreach ($safeSheets as $index => $sheet) {
                $zip->addFromString('xl/worksheets/sheet'.($index + 1).'.xml', $this->sheet($sheet));
            }
        } catch (\Throwable $exception) {
            $zip->close();
            @unlink($path);

            throw $exception;
        }

        $zip->close();

        return $path;
    }

    /** @param array<int, array<string, mixed>> $sheets */
    private function safeSheets(array $sheets): array
    {
        $names = [];

        return array_values(array_map(function (array $sheet) use (&$names): array {
            $baseName = trim(preg_replace('/[\\\\\\/:*?\[\]]/', ' ', (string) ($sheet['name'] ?? 'Hoja')) ?? 'Hoja');
            $baseName = mb_substr($baseName !== '' ? $baseName : 'Hoja', 0, 31);
            $name = $baseName;
            $suffix = 2;

            while (in_array($name, $names, true)) {
                $suffixLabel = ' '.$suffix;
                $name = mb_substr($baseName, 0, 31 - mb_strlen($suffixLabel)).$suffixLabel;
                $suffix++;
            }

            $names[] = $name;

            return [
                'name' => $name,
                'title' => (string) ($sheet['title'] ?? ''),
                'metadata' => collect($sheet['metadata'] ?? [])
                    ->filter(fn (mixed $metadata): bool => is_array($metadata))
                    ->map(fn (array $metadata): array => [
                        'label' => (string) ($metadata['label'] ?? ''),
                        'value' => (string) ($metadata['value'] ?? ''),
                    ])
                    ->values()
                    ->all(),
                'headers' => array_values($sheet['headers'] ?? []),
                'rows' => array_values($sheet['rows'] ?? []),
                'totals' => isset($sheet['totals']) && is_array($sheet['totals'])
                    ? array_values($sheet['totals'])
                    : null,
                'column_formats' => isset($sheet['column_formats']) && is_array($sheet['column_formats'])
                    ? $sheet['column_formats']
                    : [],
                'cell_formats' => isset($sheet['cell_formats']) && is_array($sheet['cell_formats'])
                    ? array_values($sheet['cell_formats'])
                    : [],
            ];
        }, $sheets));
    }

    private function contentTypes(int $sheetCount): string
    {
        $overrides = '';

        for ($index = 1; $index <= $sheetCount; $index++) {
            $overrides .= '<Override PartName="/xl/worksheets/sheet'.$index.'.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>';
        }

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            .'<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            .'<Default Extension="xml" ContentType="application/xml"/>'
            .'<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
            .'<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'
            .$overrides
            .'</Types>';
    }

    private function rootRelationships(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            .'<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
            .'</Relationships>';
    }

    /** @param array<int, array{name: string}> $sheets */
    private function workbook(array $sheets): string
    {
        $sheetXml = '';

        foreach ($sheets as $index => $sheet) {
            $sheetXml .= '<sheet name="'.$this->escape($sheet['name']).'" sheetId="'.($index + 1).'" r:id="rId'.($index + 1).'"/>';
        }

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            .'<bookViews><workbookView/></bookViews>'
            .'<sheets>'.$sheetXml.'</sheets>'
            .'</workbook>';
    }

    private function workbookRelationships(int $sheetCount): string
    {
        $relationships = '';

        for ($index = 1; $index <= $sheetCount; $index++) {
            $relationships .= '<Relationship Id="rId'.$index.'" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet'.$index.'.xml"/>';
        }

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            .$relationships
            .'<Relationship Id="rId'.($sheetCount + 1).'" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>'
            .'</Relationships>';
    }

    /** @param array<string, mixed> $sheet */
    private function sheet(array $sheet): string
    {
        $metadataRows = [];
        if (filled($sheet['title'] ?? null)) {
            $metadataRows[] = [true, [$sheet['title']]];
        }
        foreach ($sheet['metadata'] ?? [] as $metadata) {
            $metadataRows[] = [false, [$metadata['label'], $metadata['value']]];
        }

        $headerRow = count($metadataRows) + 1;
        $rows = [];
        foreach ($metadataRows as $index => [$isTitle, $values]) {
            $rows[] = $this->row($index + 1, $values, $isTitle);
        }
        $rows[] = $this->row($headerRow, $sheet['headers'], true);
        $columnCount = max(count($sheet['headers']), 1);
        $lastColumn = $this->columnName($columnCount);
        $dataLastRow = $headerRow + count($sheet['rows']);

        foreach ($sheet['rows'] as $index => $values) {
            $rows[] = $this->row(
                $index + $headerRow + 1,
                $values,
                false,
                $sheet['column_formats'] ?? [],
                $sheet['cell_formats'][$index] ?? [],
            );
        }

        if (is_array($sheet['totals'] ?? null)) {
            $totalsRow = $dataLastRow + 1;
            $rows[] = $this->row(
                $totalsRow,
                $sheet['totals'],
                false,
                $sheet['column_formats'] ?? [],
                [],
                true,
            );
        }

        $mergeCells = filled($sheet['title'] ?? null)
            ? '<mergeCells count="1"><mergeCell ref="A1:'.$lastColumn.'1"/></mergeCells>'
            : '';
        $lastSheetRow = $dataLastRow + (is_array($sheet['totals'] ?? null) ? 1 : 0);

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            .'<dimension ref="A1:'.$lastColumn.$lastSheetRow.'"/>'
            .'<sheetViews><sheetView workbookViewId="0"><pane ySplit="'.$headerRow.'" topLeftCell="A'.($headerRow + 1).'" activePane="bottomLeft" state="frozen"/></sheetView></sheetViews>'
            .'<sheetFormatPr defaultRowHeight="15"/>'
            .$this->columns($sheet)
            .'<sheetData>'.implode('', $rows).'</sheetData>'
            .'<autoFilter ref="A'.$headerRow.':'.$lastColumn.$dataLastRow.'"/>'
            .$mergeCells
            .'</worksheet>';
    }

    /** @param array<int, string|int|float|null> $values */
    private function row(
        int $rowNumber,
        array $values,
        bool $isHeader,
        array $columnFormats = [],
        array $cellFormats = [],
        bool $isTotal = false,
    ): string {
        $cells = '';

        foreach (array_values($values) as $index => $value) {
            $reference = $this->columnName($index + 1).$rowNumber;

            if (! $isHeader && (is_int($value) || is_float($value))) {
                $format = (string) ($cellFormats[$index] ?? $columnFormats[$index] ?? 'number');
                $style = match ($format) {
                    'currency' => 3,
                    'integer' => 4,
                    'decimal' => 5,
                    'currency_definitive' => 6,
                    'currency_pending' => 7,
                    'currency_reopened' => 8,
                    'currency_provisional' => 9,
                    'currency_operational' => 10,
                    'currency_partial' => 11,
                    'currency_authorized' => 12,
                    default => 2,
                };
                $decimals = $format === 'integer' ? 0 : 2;
                $cells .= '<c r="'.$reference.'" s="'.$style.'"><v>'.number_format((float) $value, $decimals, '.', '').'</v></c>';

                continue;
            }

            $style = ($isHeader || ($isTotal && $index === 0)) ? ' s="1"' : '';
            $cells .= '<c r="'.$reference.'"'.$style.' t="inlineStr"><is><t xml:space="preserve">'.$this->escape((string) ($value ?? '')).'</t></is></c>';
        }

        return '<row r="'.$rowNumber.'">'.$cells.'</row>';
    }

    private function styles(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            .'<numFmts count="8"><numFmt numFmtId="164" formatCode="#,##0.00 [$€-es-ES]"/><numFmt numFmtId="165" formatCode="#,##0.00 [$€-es-ES] &quot;· Definitivo&quot;"/><numFmt numFmtId="166" formatCode="#,##0.00 [$€-es-ES] &quot;· Pendiente de aprobación&quot;"/><numFmt numFmtId="167" formatCode="#,##0.00 [$€-es-ES] &quot;· Cálculo reabierto&quot;"/><numFmt numFmtId="168" formatCode="#,##0.00 [$€-es-ES] &quot;· Cálculo provisional&quot;"/><numFmt numFmtId="169" formatCode="#,##0.00 [$€-es-ES] &quot;· Operativo provisional&quot;"/><numFmt numFmtId="170" formatCode="#,##0.00 [$€-es-ES] &quot;· Estimación parcial · no aprobable&quot;"/><numFmt numFmtId="171" formatCode="#,##0.00 [$€-es-ES] &quot;· Autorizada históricamente&quot;"/></numFmts>'
            .'<fonts count="2"><font><sz val="11"/><name val="Calibri"/></font><font><b/><color rgb="FFFFFFFF"/><sz val="11"/><name val="Calibri"/></font></fonts>'
            .'<fills count="3"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill><fill><patternFill patternType="solid"><fgColor rgb="FF172033"/><bgColor indexed="64"/></patternFill></fill></fills>'
            .'<borders count="1"><border><left/><right/><top/><bottom/><diagonal/></border></borders>'
            .'<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
            .'<cellXfs count="13"><xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/><xf numFmtId="0" fontId="1" fillId="2" borderId="0" xfId="0" applyFont="1" applyFill="1"/><xf numFmtId="4" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1"/><xf numFmtId="164" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1"/><xf numFmtId="1" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1"/><xf numFmtId="4" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1"/><xf numFmtId="165" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1"/><xf numFmtId="166" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1"/><xf numFmtId="167" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1"/><xf numFmtId="168" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1"/><xf numFmtId="169" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1"/><xf numFmtId="170" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1"/><xf numFmtId="171" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1"/></cellXfs>'
            .'<cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles>'
            .'</styleSheet>';
    }

    /** @param array{headers: array<int, string>, rows: array<int, array<int, string|int|float|null>>} $sheet */
    private function columns(array $sheet): string
    {
        $columns = '';
        $columnCount = max(count($sheet['headers']), 1);

        for ($index = 0; $index < $columnCount; $index++) {
            $values = [($sheet['headers'][$index] ?? '')];
            foreach ($sheet['rows'] as $row) {
                $values[] = $row[$index] ?? '';
            }
            $width = collect($values)
                ->map(fn ($value): int => mb_strlen((string) ($value ?? '')))
                ->max() + 2;
            $width = min(max($width, 12), 42);
            $position = $index + 1;
            $columns .= '<col min="'.$position.'" max="'.$position.'" width="'.$width.'" customWidth="1"/>';
        }

        return '<cols>'.$columns.'</cols>';
    }

    private function columnName(int $index): string
    {
        $name = '';

        while ($index > 0) {
            $index--;
            $name = chr(65 + ($index % 26)).$name;
            $index = intdiv($index, 26);
        }

        return $name;
    }

    private function escape(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_XML1, 'UTF-8');
    }
}
