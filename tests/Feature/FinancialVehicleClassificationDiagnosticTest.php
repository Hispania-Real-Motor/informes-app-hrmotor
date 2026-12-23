<?php

namespace Tests\Feature;

use App\Models\SalesforceOpportunity;
use App\Services\Reports\FinancialCommissions\FinancialVehicleClassificationDiagnosticService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class FinancialVehicleClassificationDiagnosticTest extends TestCase
{
    use RefreshDatabase;

    public function test_diagnostic_read_only_reconcilia_family_financiacion_importes_y_beneficiario(): void
    {
        $before = SalesforceOpportunity::query()->count();
        SalesforceOpportunity::query()->create([
            'salesforce_id' => '006-diagnostic-vn',
            'name' => 'Diagnostico VN',
            'cv_signed_date' => '2026-12-15',
            'financial_zone' => 'Zona Carlos',
            'financial_vehicle_segment' => 'vn',
            'financial_financing_status' => 'financed',
            'importe_financiado' => 12000,
            'financial_commission' => 500,
            'financial_discount' => 40,
            'garantia_total' => 80,
            'raw_payload' => [
                'OPP_BUS_Vehiculo_de_interes__r' => ['Family' => 'Nuevo'],
            ],
        ]);
        SalesforceOpportunity::query()->create([
            'salesforce_id' => '006-diagnostic-vo',
            'name' => 'Diagnostico VO Cristina',
            'cv_signed_date' => '2026-12-16',
            'financial_zone' => 'Zona Cristina',
            'financial_vehicle_segment' => 'vo',
            'financial_financing_status' => 'not_financed',
            'importe_financiado' => 0,
            'financial_commission' => 300,
            'financial_discount' => 10,
            'garantia_total' => 20,
            'raw_payload' => [
                'OPP_BUS_Vehiculo_de_interes__r' => ['Family' => 'Valor VO pendiente de verificacion'],
            ],
        ]);
        SalesforceOpportunity::query()->create([
            'salesforce_id' => '006-diagnostic-pending',
            'name' => 'Diagnostico pendiente',
            'cv_signed_date' => '2026-12-17',
            'financial_zone' => 'Zona Cristina',
            'importe_financiado' => null,
            'financial_commission' => null,
            'financial_discount' => null,
            'garantia_total' => null,
            'raw_payload' => [],
        ]);
        SalesforceOpportunity::query()->create([
            'salesforce_id' => '006-diagnostic-vo-carlos',
            'name' => 'Diagnostico VO Carlos',
            'cv_signed_date' => '2026-12-18',
            'financial_zone' => 'Zona Carlos',
            'financial_vehicle_segment' => 'vo',
            'financial_financing_status' => 'financed',
            'importe_financiado' => 2000,
            'financial_commission' => 100,
            'financial_discount' => 5,
            'garantia_total' => 10,
            'raw_payload' => [
                'OPP_BUS_Vehiculo_de_interes__r' => ['Family' => 'Valor VO no verificado'],
            ],
        ]);

        $result = app(FinancialVehicleClassificationDiagnosticService::class)
            ->diagnose('2026-12-01', '2027-01-01');

        $this->assertSame($before + 4, SalesforceOpportunity::query()->count());
        $this->assertSame(4, $result['operations_count']);
        $familyRows = collect($result['family_values'])->keyBy('family');
        $this->assertSame(1, $familyRows->get('Nuevo')['mapped_vn']);
        $this->assertSame(1, $familyRows->get('Valor VO pendiente de verificacion')['mapped_vo']);
        $this->assertSame(1, $familyRows->get('[null/ausente]')['pending_classification']);

        $statusRows = collect($result['financing_statuses'])->keyBy('status');
        $this->assertSame(2, $statusRows->get('financed')['operations_count']);
        $this->assertSame(1, $statusRows->get('not_financed')['operations_count']);
        $this->assertSame(1, $statusRows->get('[pendiente]')['operations_count']);
        $this->assertSame(14000.0, $result['totals']['importe_financiado']);
        $this->assertSame(900.0, $result['totals']['financial_commission']);
        $this->assertSame(55.0, $result['totals']['financial_discount']);
        $this->assertSame(110.0, $result['totals']['garantia_total']);

        $operations = collect($result['operations'])->keyBy('opportunity_id');
        $this->assertSame('Denisse Aguirre', $operations->get('006-diagnostic-vn')['effective_beneficiary']);
        $this->assertSame('resolved', $operations->get('006-diagnostic-vn')['effective_beneficiary_status']);
        $this->assertSame('Denisse Aguirre', $operations->get('006-diagnostic-vo')['effective_beneficiary']);
        $this->assertSame('Carlos', $operations->get('006-diagnostic-vo-carlos')['effective_beneficiary']);
        $this->assertSame('original_zone', $operations->get('006-diagnostic-vo-carlos')['effective_beneficiary_status']);
        $this->assertSame('pendiente', $operations->get('006-diagnostic-pending')['effective_beneficiary_status']);
    }
}
