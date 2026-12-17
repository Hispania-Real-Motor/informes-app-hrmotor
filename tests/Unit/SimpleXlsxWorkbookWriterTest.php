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
            $this->assertStringContainsString('Oscar', (string) $zip->getFromName('xl/worksheets/sheet2.xml'));
            $this->assertStringContainsString('state="frozen"', (string) $zip->getFromName('xl/worksheets/sheet1.xml'));
            $this->assertStringContainsString('<autoFilter ref="A1:B2"/>', (string) $zip->getFromName('xl/worksheets/sheet1.xml'));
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
            $this->assertStringContainsString('<autoFilter ref="A4:D5"/>', $sheet);
            $this->assertStringContainsString('<v>120.50</v>', $sheet);
            $this->assertStringContainsString('<v>17</v>', $sheet);
            $this->assertStringContainsString('s="10"><v>120.50</v>', $sheet);
            $this->assertStringContainsString('Operativo provisional', $styles);
            $this->assertStringContainsString('numFmtId="164"', $styles);
        } finally {
            @unlink($path);
        }
    }
}
