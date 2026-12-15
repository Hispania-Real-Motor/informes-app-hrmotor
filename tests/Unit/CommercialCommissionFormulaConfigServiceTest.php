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
}
