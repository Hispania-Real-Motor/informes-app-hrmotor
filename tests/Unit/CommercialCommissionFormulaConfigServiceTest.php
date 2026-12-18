<?php

namespace Tests\Unit;

use App\Services\Reports\CommercialCommissions\CommercialCommissionFormulaConfigService;
use Carbon\CarbonImmutable;
use Tests\TestCase;

class CommercialCommissionFormulaConfigServiceTest extends TestCase
{
    public function test_accredited_store_manager_delegation_ids_and_aliases_have_independent_canonical_identities(): void
    {
        $config = app(CommercialCommissionFormulaConfigService::class);

        $this->assertSame(
            'rivas',
            $config->canonicalStoreManagerDelegationKey('a007R000010UF74QAG', 'HR Motor Rivas-Vaciamadrid'),
        );
        $this->assertSame(
            'malaga-ortega',
            $config->canonicalStoreManagerDelegationKey('a00Qx00000L8Pv7IAN', 'HR Motor Málaga'),
        );
        $this->assertSame(
            'malaga-almacha',
            $config->canonicalStoreManagerDelegationKey('a00Qx00000L8GpIIAR', 'HR Motor Málaga Centro'),
        );
        $this->assertSame(
            'malaga-santa-barbara',
            $config->canonicalStoreManagerDelegationKey('a00Qx00000O8EqQIAM', 'HR Motor Málaga Santa Bárbara'),
        );
        $this->assertSame('ambiguous', $config->storeManagerDelegationIdentity(null, 'Malga')['status']);
        $this->assertNull($config->canonicalStoreManagerDelegationKey(null, 'Malga'));
    }

    public function test_reviews_aliases_are_mapped_without_merging_physical_identities(): void
    {
        $config = app(CommercialCommissionFormulaConfigService::class);

        $this->assertSame('HR Motor || Málaga Centro', $config->googleReviewsLocationForDelegation('Málaga Almacha'));
        $this->assertSame('HR Motor || Málaga', $config->googleReviewsLocationForDelegation('Málaga Ortega'));
        $this->assertSame('HR Motor || Málaga Santa Barbara', $config->googleReviewsLocationForDelegation('Málaga Santa Bárbara'));
        $this->assertSame('HR Motor || Málaga', $config->googleReviewsLocationForDelegation('Málaga'));
        $this->assertSame('HR Motor || Málaga Centro', $config->googleReviewsLocationForDelegation('Málaga Centro'));
    }

    public function test_confirmed_economic_exceptions_are_bounded_by_their_effective_period(): void
    {
        $config = app(CommercialCommissionFormulaConfigService::class);
        $november = CarbonImmutable::parse('2026-11-01');

        $jimmy = $config->commercialEconomicExceptionFor('005Qx00000IwzFHIAZ', $november);
        $this->assertSame('economic_attribution', $jimmy['type']);
        $this->assertSame('villarreal', $jimmy['delegation_key']);
        $this->assertNull($config->commercialEconomicExceptionFor('005Qx00000IwzFHIAZ', '2026-10'));
        $this->assertNull($config->commercialEconomicExceptionFor('005Qx00000IwzFHIAZ', '2026-12'));

        foreach (['005Qx00000CWerRIAT', '005Qx00000Ia0K5IAJ'] as $omarId) {
            $this->assertSame(
                'eligibility_exclusion',
                $config->commercialEconomicExceptionFor($omarId, $november)['type'],
            );
            $this->assertNull($config->commercialEconomicExceptionFor($omarId, '2026-10'));
        }

        foreach (['005Qx00000HnPLGIA3', '005Qx00000IRQQfIAP'] as $marianId) {
            $this->assertSame(
                'eligibility_exclusion',
                $config->commercialEconomicExceptionFor($marianId, '2026-10')['type'],
            );
            $this->assertNull($config->commercialEconomicExceptionFor($marianId, '2026-09'));
        }
    }

    public function test_ernesto_accounts_are_equivalent_only_for_november_and_names_do_not_create_equivalence(): void
    {
        $config = app(CommercialCommissionFormulaConfigService::class);
        $primary = '005Qx00000L0XPhIAN';
        $secondary = '005Qx00000IjVTaIAN';

        $this->assertSame($primary, $config->commercialEconomicIdentityId($primary, '2026-11'));
        $this->assertSame($primary, $config->commercialEconomicIdentityId($secondary, '2026-11'));
        $this->assertSame(
            [$primary, $secondary],
            $config->commercialEconomicIdentityAccountIds($secondary, '2026-11'),
        );
        $this->assertSame($secondary, $config->commercialEconomicIdentityId($secondary, '2026-10'));
        $this->assertSame('unrelated-user', $config->commercialEconomicIdentityId('unrelated-user', '2026-11'));
    }

    public function test_authorized_opportunity_exclusion_requires_exact_id_period_and_scope(): void
    {
        $config = app(CommercialCommissionFormulaConfigService::class);
        $opportunityId = '006Qx00000cB9q6IAC';

        foreach (['commercials', 'delegations', 'area_manager'] as $scope) {
            $exclusion = $config->commercialOpportunityExclusionFor($opportunityId, '2026-11', $scope);

            $this->assertNotNull($exclusion);
            $this->assertSame($opportunityId, $exclusion['salesforce_id']);
            $this->assertSame($scope, $exclusion['scope']);
            $this->assertSame('authorized_test_operation', $exclusion['code']);
        }

        $this->assertSame([], $config->commercialOpportunityExclusionIdsForMonth('2026-10', 'delegations'));
        $this->assertSame([], $config->commercialOpportunityExclusionIdsForMonth('2026-12', 'delegations'));
        $this->assertNull($config->commercialOpportunityExclusionFor('006Qx00000cB9q6IAA', '2026-11', 'delegations'));
        $this->assertNull($config->commercialOpportunityExclusionFor('0000abc Abarth 595 (pruebas)', '2026-11', 'delegations'));
        $this->assertNull($config->commercialOpportunityExclusionFor($opportunityId, '2026-11', 'stock'));
    }

    public function test_previous_formula_version_is_compatible_only_when_the_bounded_exclusion_cannot_affect_the_candidate(): void
    {
        $config = app(CommercialCommissionFormulaConfigService::class);

        $this->assertTrue($config->isEconomicFormulaVersionCompatibleForMonth(
            CommercialCommissionFormulaConfigService::VERSION,
            '2026-11',
            'commercials',
        ));
        $this->assertFalse($config->isEconomicFormulaVersionCompatibleForMonth(
            '2026-12-14.1',
            '2026-11',
            'commercials',
        ));
        $this->assertFalse($config->isEconomicFormulaVersionCompatibleForMonth(
            '2026-12-14.1',
            '2026-11',
            'delegations',
        ));
        $this->assertFalse($config->isEconomicFormulaVersionCompatibleForMonth(
            '2026-12-14.1',
            '2026-11',
            'area_manager',
        ));
        $this->assertTrue($config->isEconomicFormulaVersionCompatibleForMonth(
            '2026-12-14.1',
            '2026-10',
            'commercials',
        ));
        $this->assertTrue($config->isEconomicFormulaVersionCompatibleForMonth(
            '2026-12-14.1',
            '2026-12',
            'delegations',
        ));
        $this->assertTrue($config->isEconomicFormulaVersionCompatibleForMonth(
            '2026-12-14.1',
            '2026-11',
            'financials',
        ));
        $this->assertFalse($config->isEconomicFormulaVersionCompatibleForMonth(
            'synthetic-test',
            '2026-10',
            'commercials',
        ));
    }
}
