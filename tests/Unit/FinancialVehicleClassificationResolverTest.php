<?php

namespace Tests\Unit;

use App\Services\Reports\FinancialCommissions\FinancialVehicleClassificationResolver;
use Tests\TestCase;

class FinancialVehicleClassificationResolverTest extends TestCase
{
    public function test_resolves_only_the_verified_family_contract_and_keeps_empty_family_explicit(): void
    {
        $resolver = app(FinancialVehicleClassificationResolver::class);

        $cases = [
            [
                'payload' => ['OPP_BUS_Vehiculo_de_interes__c' => '01t-vn', 'OPP_BUS_Vehiculo_de_interes__r' => ['Name' => 'VN', 'Family' => ' Nuevo ']],
                'segment' => 'vn',
                'reason' => FinancialVehicleClassificationResolver::REASON_VN_NUEVO,
            ],
            [
                'payload' => ['OPP_BUS_Vehiculo_de_interes__c' => '01t-ocasion', 'OPP_BUS_Vehiculo_de_interes__r' => ['Name' => 'VO', 'Family' => 'ocasión']],
                'segment' => 'vo',
                'reason' => FinancialVehicleClassificationResolver::REASON_VO_OCASION,
            ],
            [
                'payload' => ['OPP_BUS_Vehiculo_de_interes__c' => '01t-seminuevo', 'OPP_BUS_Vehiculo_de_interes__r' => ['Name' => 'VO', 'Family' => 'SEMINUEVO']],
                'segment' => 'vo',
                'reason' => FinancialVehicleClassificationResolver::REASON_VO_SEMINUEVO,
            ],
            [
                'payload' => ['OPP_BUS_Vehiculo_de_interes__c' => '01t-empty', 'OPP_BUS_Vehiculo_de_interes__r' => ['Name' => 'VO', 'Family' => null]],
                'segment' => 'vo',
                'reason' => FinancialVehicleClassificationResolver::REASON_VO_EMPTY_FAMILY,
            ],
            [
                'payload' => ['OPP_BUS_Vehiculo_de_interes__c' => '01t-moto', 'OPP_BUS_Vehiculo_de_interes__r' => ['Name' => 'Moto', 'Family' => 'Moto']],
                'segment' => null,
                'reason' => FinancialVehicleClassificationResolver::REASON_PENDING_FAMILY,
            ],
            [
                'payload' => [],
                'segment' => null,
                'reason' => FinancialVehicleClassificationResolver::REASON_NO_VEHICLE,
            ],
            [
                'payload' => ['OPP_BUS_Vehiculo_de_interes__c' => '01t-incomplete', 'OPP_BUS_Vehiculo_de_interes__r' => ['Name' => 'Sin Family']],
                'segment' => null,
                'reason' => FinancialVehicleClassificationResolver::REASON_PENDING_FAMILY,
            ],
        ];

        foreach ($cases as $case) {
            $evidence = $resolver->evidence($case['payload']);

            $this->assertSame($case['segment'], $evidence['segment']);
            $this->assertSame($case['reason'], $evidence['reason']);
        }
    }

    public function test_financing_status_uses_only_importe_financiado_and_preserves_invalid_as_pending(): void
    {
        $resolver = app(FinancialVehicleClassificationResolver::class);

        $this->assertSame('financed', $resolver->financingStatus('0.01'));
        $this->assertSame('not_financed', $resolver->financingStatus(0));
        $this->assertNull($resolver->financingStatus(null));
        $this->assertNull($resolver->financingStatus(-1));
        $this->assertNull($resolver->financingStatus('not-a-number'));
    }

    public function test_empty_family_can_be_disabled_without_falling_back_to_another_heuristic(): void
    {
        config()->set('commercial_commissions.financial_vehicle_classification.empty_family_maps_to_vo', false);

        $evidence = app(FinancialVehicleClassificationResolver::class)->evidence([
            'OPP_BUS_Vehiculo_de_interes__c' => '01t-empty-disabled',
            'OPP_BUS_Vehiculo_de_interes__r' => ['Name' => 'VO', 'Family' => ''],
        ]);

        $this->assertNull($evidence['segment']);
        $this->assertSame(FinancialVehicleClassificationResolver::REASON_PENDING_FAMILY, $evidence['reason']);
    }
}
