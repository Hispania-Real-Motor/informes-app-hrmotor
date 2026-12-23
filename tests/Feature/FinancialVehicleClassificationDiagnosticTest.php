<?php

namespace Tests\Feature;

use App\Models\SalesforceOpportunity;
use App\Services\Reports\FinancialCommissions\FinancialCommissionDashboardService;
use App\Services\Reports\FinancialCommissions\FinancialVehicleClassificationDiagnosticService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class FinancialVehicleClassificationDiagnosticTest extends TestCase
{
    use RefreshDatabase;

    public function test_diagnostic_read_only_reconcilia_family_financiacion_importes_y_beneficiario(): void
    {
        config()->set('commercial_commissions.financial_vehicle_classification.contract_verified', true);
        $before = SalesforceOpportunity::query()->count();
        SalesforceOpportunity::query()->create([
            'salesforce_id' => '006-diagnostic-vn',
            'name' => 'Diagnostico VN',
            'cv_signed_date' => '2026-12-15',
            'stage_name' => 'Contrato',
            'record_type_name' => 'Venta',
            'financial_zone' => 'Zona Carlos',
            'financial_vehicle_segment' => 'vn',
            'financial_financing_status' => 'financed',
            'importe_financiado' => 12000,
            'financial_commission' => 500,
            'financial_discount' => 40,
            'garantia_total' => 80,
            'raw_payload' => [
                'OPP_BUS_Vehiculo_de_interes__c' => '01t-diagnostic-vn',
                'OPP_BUS_Vehiculo_de_interes__r' => ['Name' => 'VN 1', 'Family' => 'Nuevo'],
            ],
        ]);
        SalesforceOpportunity::query()->create([
            'salesforce_id' => '006-diagnostic-vo',
            'name' => 'Diagnostico VO Cristina',
            'cv_signed_date' => '2026-12-16',
            'stage_name' => 'Contrato',
            'record_type_name' => 'Venta',
            'financial_zone' => 'Zona Cristina',
            'financial_vehicle_segment' => 'vo',
            'financial_financing_status' => 'not_financed',
            'importe_financiado' => 0,
            'financial_commission' => 300,
            'financial_discount' => 10,
            'garantia_total' => 20,
            'raw_payload' => [
                'OPP_BUS_Vehiculo_de_interes__c' => '01t-diagnostic-vo',
                'OPP_BUS_Vehiculo_de_interes__r' => ['Name' => 'VO 1', 'Family' => 'Ocasión'],
            ],
        ]);
        SalesforceOpportunity::query()->create([
            'salesforce_id' => '006-diagnostic-pending',
            'name' => 'Diagnostico pendiente',
            'cv_signed_date' => '2026-12-17',
            'stage_name' => 'Contrato',
            'record_type_name' => 'Venta',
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
            'stage_name' => 'Contrato',
            'record_type_name' => 'Venta',
            'financial_zone' => 'Zona Carlos',
            'financial_vehicle_segment' => 'vo',
            'financial_financing_status' => 'financed',
            'importe_financiado' => 2000,
            'financial_commission' => 100,
            'financial_discount' => 5,
            'garantia_total' => 10,
            'raw_payload' => [
                'OPP_BUS_Vehiculo_de_interes__c' => '01t-diagnostic-vo-carlos',
                'OPP_BUS_Vehiculo_de_interes__r' => ['Name' => 'VO 2', 'Family' => 'Seminuevo'],
            ],
        ]);

        $result = app(FinancialVehicleClassificationDiagnosticService::class)
            ->diagnose('2026-12-01', '2027-01-01');
        $dashboard = app(FinancialCommissionDashboardService::class)
            ->build('2026-12');

        $this->assertSame($before + 4, SalesforceOpportunity::query()->count());
        $this->assertSame(4, $result['operations_count']);
        $this->assertSame(4, $dashboard['diagnostics']['universe_operations_count']);
        $familyRows = collect($result['family_values'])->keyBy('family');
        $this->assertSame(1, $familyRows->get('Nuevo')['mapped_vn']);
        $this->assertSame(1, $familyRows->get('Ocasión')['mapped_vo']);
        $this->assertSame(1, $familyRows->get('[ausente]')['pending_classification']);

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

    public function test_diagnostic_aplica_la_fecha_efectiva_por_operacion_en_un_rango_que_cruza_diciembre(): void
    {
        SalesforceOpportunity::query()->create([
            'salesforce_id' => '006-diagnostic-november',
            'name' => 'Diagnostico noviembre',
            'cv_signed_date' => '2026-11-30',
            'stage_name' => 'Contrato',
            'record_type_name' => 'Venta',
            'financial_zone' => 'Zona Carlos',
            'financial_vehicle_segment' => null,
            'financial_financing_status' => null,
            'raw_payload' => [
                'OPP_BUS_Vehiculo_de_interes__c' => '01t-diagnostic-november',
                'OPP_BUS_Vehiculo_de_interes__r' => ['Name' => 'VN histórico', 'Family' => 'Nuevo'],
            ],
        ]);
        SalesforceOpportunity::query()->create([
            'salesforce_id' => '006-diagnostic-december',
            'name' => 'Diagnostico diciembre',
            'cv_signed_date' => '2026-12-01',
            'stage_name' => 'Contrato',
            'record_type_name' => 'Venta',
            'financial_zone' => 'Zona Carlos',
            'financial_vehicle_segment' => 'vn',
            'financial_financing_status' => 'financed',
            'importe_financiado' => 100,
            'raw_payload' => [
                'OPP_BUS_Vehiculo_de_interes__c' => '01t-diagnostic-december',
                'OPP_BUS_Vehiculo_de_interes__r' => ['Name' => 'VN vigente', 'Family' => 'Nuevo'],
            ],
        ]);

        $operations = collect(app(FinancialVehicleClassificationDiagnosticService::class)
            ->diagnose('2026-11-01', '2027-01-01')['operations'])
            ->keyBy('opportunity_id');

        $this->assertNull($operations->get('006-diagnostic-november')['financial_vehicle_segment']);
        $this->assertSame('vn', $operations->get('006-diagnostic-december')['financial_vehicle_segment']);
    }
}
