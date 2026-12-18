<?php

namespace Tests\Unit;

use App\Support\SimpleXlsxWorkbookWriter;
use Tests\TestCase;
use ZipArchive;

class SimpleXlsxWorkbookWriterTest extends TestCase
{
    public function test_generates_a_workbook_with_one_sheet_per_commission_block(): void
    {
        $path = app(SimpleXlsxWorkbookWriter::class)->write([
            [
                'name' => 'Comerciales',
                'headers' => ['Comercial', 'Comision final'],
                'rows' => [['Javier', 120.50]],
            ],
            [
                'name' => 'Area Managers',
                'headers' => ['Area Manager', 'Comision final'],
                'rows' => [['Oscar', 48.20]],
            ],
        ]);

        try {
            $zip = new ZipArchive;

            $this->assertTrue($zip->open($path) === true);
            $this->assertNotFalse($zip->locateName('xl/worksheets/sheet1.xml'));
            $this->assertNotFalse($zip->locateName('xl/worksheets/sheet2.xml'));
            $workbook = (string) $zip->getFromName('xl/workbook.xml');
            $this->assertStringContainsString('<bookViews><workbookView/></bookViews>', $workbook);
            $this->assertStringContainsString('Oscar', (string) $zip->getFromName('xl/worksheets/sheet2.xml'));
            $sheet = (string) $zip->getFromName('xl/worksheets/sheet1.xml');
            $this->assertStringContainsString('<dimension ref="A1:B2"/>', $sheet);
            $this->assertStringContainsString('state="frozen"', $sheet);
            $this->assertStringContainsString('<autoFilter ref="A1:B2"/>', $sheet);
            $zip->close();
        } finally {
            @unlink($path);
        }
    }

    public function test_supports_an_executive_sheet_with_metadata_typed_columns_and_totals(): void
    {
        $path = app(SimpleXlsxWorkbookWriter::class)->write([[
            'name' => 'Delegaciones',
            'title' => 'Comisiones de Delegaciones',
            'metadata' => [
                ['label' => 'Periodo seleccionado', 'value' => '2026-11'],
                ['label' => 'Estado', 'value' => 'Pendiente de aprobación'],
            ],
            'headers' => ['Tienda', 'Incentivo', 'Ventas', 'Media'],
            'rows' => [['Rivas', 120.5, 17, 4.75]],
            'totals' => ['Subtotal conocido', 120.5, 17, null],
            'column_formats' => [1 => 'currency', 2 => 'integer', 3 => 'decimal'],
            'cell_formats' => [[1 => 'currency_operational']],
        ]]);

        try {
            $zip = new ZipArchive;

            $this->assertTrue($zip->open($path) === true);
            $sheet = (string) $zip->getFromName('xl/worksheets/sheet1.xml');
            $styles = (string) $zip->getFromName('xl/styles.xml');
            $zip->close();

            $this->assertStringContainsString('Comisiones de Delegaciones', $sheet);
            $this->assertStringContainsString('Periodo seleccionado', $sheet);
            $this->assertStringContainsString('Pendiente de aprobación', $sheet);
            $this->assertStringContainsString('ySplit="4"', $sheet);
            $this->assertStringContainsString('topLeftCell="A5"', $sheet);
            $this->assertStringContainsString('<dimension ref="A1:D6"/>', $sheet);
            $this->assertStringContainsString('<autoFilter ref="A4:D5"/>', $sheet);
            $this->assertLessThan(strpos($sheet, '<mergeCells'), strpos($sheet, '<autoFilter'));
            $this->assertStringContainsString('<v>120.50</v>', $sheet);
            $this->assertStringContainsString('<v>17</v>', $sheet);
            $this->assertStringContainsString('s="10"><v>120.50</v>', $sheet);
            $this->assertStringContainsString('Operativo provisional', $styles);
            $this->assertStringContainsString('numFmtId="164"', $styles);
            $this->assertStringContainsString('<cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles>', $styles);
        } finally {
            @unlink($path);
        }
    }

    public function test_keeps_zero_and_negative_currency_values_as_numeric_cells(): void
    {
        $path = app(SimpleXlsxWorkbookWriter::class)->write([[
            'name' => 'Delegaciones',
            'headers' => ['Tienda', 'Total'],
            'rows' => [
                ['Castellón', 0.0],
                ['Rivas', -150.0],
            ],
            'totals' => ['Importe visible', 0.0],
            'column_formats' => [1 => 'currency_partial'],
            'cell_formats' => [
                [1 => 'currency_partial'],
                [1 => 'currency_partial'],
            ],
        ]]);

        try {
            $zip = new ZipArchive;
            $this->assertTrue($zip->open($path) === true);
            $sheet = (string) $zip->getFromName('xl/worksheets/sheet1.xml');
            $styles = (string) $zip->getFromName('xl/styles.xml');
            $zip->close();

            $this->assertStringContainsString('<c r="B2" s="11"><v>0.00</v></c>', $sheet);
            $this->assertStringContainsString('<c r="B3" s="11"><v>-150.00</v></c>', $sheet);
            $this->assertStringContainsString('<c r="B4" s="11"><v>0.00</v></c>', $sheet);
            $this->assertStringNotContainsString('t="d"', $sheet);
            $this->assertStringContainsString('Estimación parcial · no aprobable', $styles);
        } finally {
            @unlink($path);
        }
    }
}
