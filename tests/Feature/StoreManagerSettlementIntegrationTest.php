<?php

namespace Tests\Feature;

use App\Models\CommercialCommissionClosure;
use App\Models\CommercialCommissionRosterMember;
use App\Models\CommercialCommissionSnapshot;
use App\Models\HrEmploymentDate;
use App\Models\ReportUser;
use App\Models\SalesforceDelegationManagerHistory;
use App\Models\SalesforceOpportunity;
use App\Models\SalesforceUser;
use App\Models\StoreManagerCommissionTarget;
use App\Services\Reports\CommercialCommissions\CommercialCommissionClosureService;
use App\Services\Reports\CommercialCommissions\CommercialCommissionDashboardService;
use App\Services\Reports\CommercialCommissions\CommercialCommissionDelegationReviewsService;
use App\Services\Reports\CommercialCommissions\CommercialCommissionFormulaConfigService;
use App\Services\Reports\CommercialCommissions\StoreManagerCommissionTargetService;
use App\Services\Reports\CommercialCommissions\StoreManagerTeamRosterService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Mockery;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class StoreManagerSettlementIntegrationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['commercial_commissions.salesforce_employment_date_field' => 'TEST_EMPLOYMENT_START__c']);
    }

    protected function tearDown(): void
    {
        Mockery::close();
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    public function test_dashboard_calculates_the_complete_northern_store_settlement(): void
    {
        CarbonImmutable::setTestNow('2026-11-19 12:00:00');
        $this->seedStoreManagerFixture();
        config(['commercial_commissions.salesforce_employment_date_field' => 'CreatedDate']);

        $payload = app(CommercialCommissionDashboardService::class)->build('2026-10', false, true, false);
        $row = collect($payload['delegation_rows'])->firstWhere('delegation_name', 'Norte Test');
        $this->assertNotNull($row);
        $this->assertSame('calculated', $row['store_manager_status']);
        $this->assertSame(100.0, $row['store_deliveries_incentive']);
        $this->assertSame(100.0, $row['store_purchases_incentive']);
        $this->assertSame(150.0, $row['store_reviews_adjustment']);
        $this->assertSame(120.0, data_get($row, 'team_components.TEAM-1.delivery_incentive'));
        $this->assertSame(100.0, data_get($row, 'team_components.TEAM-1.financing'));
        $this->assertSame(60.0, data_get($row, 'team_components.TEAM-1.guarantee'));
        $this->assertSame(280.0, data_get($row, 'team_components.TEAM-1.subtotal'));
        $this->assertSame(630.0, $row['total_commission']);
        $this->assertSame('legacy_hr_employment_dates', data_get($row, 'team_components.TEAM-1.employment_date_source'));
        $this->assertNull(data_get($row, 'team_components.TEAM-1.employment_date_field'));
    }

    public function test_november_unknown_seniority_does_not_block_zero_penalty_when_a_kpi_is_fulfilled(): void
    {
        CarbonImmutable::setTestNow('2026-12-19 12:00:00');
        $this->seedStoreManagerFixture();
        $this->moveFixtureToNovember();
        SalesforceUser::query()->where('salesforce_id', 'TEAM-1')->update([
            'employment_date' => '2026-07-31',
            'employment_date_field' => 'TEST_EMPLOYMENT_START__c',
            'employment_date_source' => 'salesforce.User.TEST_EMPLOYMENT_START__c',
            'employment_date_evidence_status' => 'discovery_ambiguous',
        ]);

        $payload = app(CommercialCommissionDashboardService::class)->build('2026-11', false, true, false);
        $row = collect($payload['delegation_rows'])->firstWhere('delegation_name', 'Norte Test');

        $this->assertSame('calculated', $row['store_manager_status']);
        $this->assertSame('calculated', $row['store_manager_status_code']);
        $this->assertSame(0.0, data_get($row, 'team_components.TEAM-1.penalty'));
        $this->assertSame('pending_kpi_fulfilled', data_get($row, 'team_components.TEAM-1.employment_status'));
        $this->assertSame(630.0, $row['total_commission']);
        $this->assertStringNotContainsString('Antigüedad laboral pendiente', implode(' ', $row['store_manager_issues']));
        $this->assertSame([], $payload['delegation_global_issues']);
    }

    public function test_november_uses_authorized_created_date_for_the_three_kpi_penalty_rule(): void
    {
        CarbonImmutable::setTestNow('2026-12-19 12:00:00');
        $this->seedStoreManagerFixture();
        $this->moveFixtureToNovember();
        config(['commercial_commissions.salesforce_employment_date_field' => 'CreatedDate']);
        SalesforceUser::query()->where('salesforce_id', 'TEAM-1')->update([
            'employment_date' => '2026-07-31',
            'employment_date_field' => 'CreatedDate',
            'employment_date_source' => 'salesforce.User.CreatedDate',
            'employment_date_evidence_status' => 'approved',
        ]);
        SalesforceOpportunity::query()->where('owner_id', 'TEAM-1')->update([
            'financial_commission' => 0.0,
            'garantia_total' => 0.0,
        ]);

        $payload = app(CommercialCommissionDashboardService::class)->build('2026-11', false, true, false);
        $row = collect($payload['delegation_rows'])->firstWhere('delegation_name', 'Norte Test');
        $this->assertSame('calculated', $row['store_manager_status']);
        $this->assertSame('CreatedDate', data_get($row, 'team_components.TEAM-1.employment_date_field'));
        $this->assertSame('salesforce.User.CreatedDate', data_get($row, 'team_components.TEAM-1.employment_date_source'));
        $this->assertSame(0.0, data_get($row, 'team_components.TEAM-1.penalty'));
        $this->assertSame('fulfilled', data_get($row, 'team_components.TEAM-1.penalty_kpi_status.individual_deliveries'));
    }

    public function test_future_employment_date_remains_pending_and_never_generates_a_penalty(): void
    {
        CarbonImmutable::setTestNow('2026-12-19 12:00:00');
        $this->seedStoreManagerFixture();
        $this->moveFixtureToNovember();
        config(['commercial_commissions.salesforce_employment_date_field' => 'CreatedDate']);
        SalesforceUser::query()->where('salesforce_id', 'TEAM-1')->update([
            'employment_date' => '2026-12-15',
            'employment_date_field' => 'CreatedDate',
            'employment_date_source' => 'salesforce.User.CreatedDate',
            'employment_date_evidence_status' => 'approved',
        ]);

        $payload = app(CommercialCommissionDashboardService::class)->build('2026-11', false, true, false);
        $row = collect($payload['delegation_rows'])->firstWhere('delegation_name', 'Norte Test');

        $this->assertSame('pending_source', $row['store_manager_status']);
        $this->assertSame('pending_employment', $row['store_manager_status_code']);
        $this->assertSame('pending_future', data_get($row, 'team_components.TEAM-1.employment_status'));
        $this->assertNull(data_get($row, 'team_components.TEAM-1.penalty'));
        $this->assertNull($row['total_commission']);
    }

    public function test_november_created_date_after_close_excludes_a_current_candidate_without_period_evidence(): void
    {
        CarbonImmutable::setTestNow('2026-12-19 12:00:00');
        $this->seedStoreManagerFixture();
        $this->moveFixtureToNovember();
        config(['commercial_commissions.salesforce_employment_date_field' => 'CreatedDate']);
        $lateUser = SalesforceUser::query()->create([
            'salesforce_id' => 'TEAM-LATE-NOVEMBER',
            'name' => 'Comercial creado después del cierre',
            'created_date' => '2026-12-01 09:00:00',
            'employment_date' => '2026-12-01',
            'employment_date_field' => 'CreatedDate',
            'employment_date_source' => 'salesforce.User.CreatedDate',
            'employment_date_evidence_status' => 'approved',
            'profile_name' => 'Compra/Venta',
            'user_delegation' => 'Norte Test',
            'is_active' => true,
        ]);

        $result = app(StoreManagerTeamRosterService::class)->resolveOperational(
            CarbonImmutable::parse('2026-11-01'),
            ['Norte Test'],
            collect([$lateUser]),
        )['norte-test'];

        $this->assertArrayNotHasKey('TEAM-LATE-NOVEMBER', $result['operational_members']);
        $this->assertSame(1, $result['created_date_exclusion_count']);
        $this->assertSame('created_after_period_without_period_evidence', $result['excluded_current_members'][0]['reason']);
        $this->assertFalse($result['excluded_current_members'][0]['historical_evidence_present']);
        $this->assertSame([], $result['operational_issues']);
    }

    public function test_november_created_date_after_close_with_period_operation_remains_a_review_incident_without_penalty(): void
    {
        CarbonImmutable::setTestNow('2026-12-19 12:00:00');
        $this->seedStoreManagerFixture();
        $this->moveFixtureToNovember();
        config(['commercial_commissions.salesforce_employment_date_field' => 'CreatedDate']);
        SalesforceUser::query()->where('salesforce_id', 'TEAM-1')->update([
            'created_date' => '2026-12-01 09:00:00',
            'employment_date' => '2026-12-01',
            'employment_date_field' => 'CreatedDate',
            'employment_date_source' => 'salesforce.User.CreatedDate',
            'employment_date_evidence_status' => 'approved',
            'profile_name' => 'Compra/Venta',
            'user_delegation' => 'Norte Test',
        ]);

        $payload = app(CommercialCommissionDashboardService::class)->build('2026-11', false, true, false);
        $row = collect($payload['delegation_rows'])->firstWhere('delegation_name', 'Norte Test');

        $this->assertArrayNotHasKey('TEAM-1', $row['team_components']);
        $this->assertSame('created_after_period_with_historical_evidence', $row['store_manager_created_date_exclusions'][0]['reason']);
        $this->assertTrue($row['store_manager_created_date_exclusions'][0]['historical_evidence_present']);
        $this->assertArrayNotHasKey('TEAM-1', $row['team_unresolved_participants']);
        $this->assertStringContainsString('CreatedDate aprobado', implode(' ', $row['store_manager_certification_issues']));
        $this->assertStringNotContainsString('No se puede determinar la pertenencia económica', implode(' ', $row['store_manager_economic_issues']));
    }

    public function test_partial_history_with_compatible_current_assignment_covers_the_operational_gap_provisionally(): void
    {
        CarbonImmutable::setTestNow('2026-11-19 12:00:00');
        $this->seedStoreManagerFixture();
        CommercialCommissionRosterMember::query()->where('salesforce_user_id', 'TEAM-1')->update([
            'coverage_to' => '2026-10-15 00:00:00',
        ]);
        SalesforceUser::query()->where('salesforce_id', 'TEAM-1')->update([
            'profile_name' => 'Compra/Venta',
            'user_delegation' => 'Norte Test',
            'created_date' => '2025-01-01 09:00:00',
        ]);
        SalesforceOpportunity::query()->create([
            'salesforce_id' => 'DELIVERY-COMPATIBLE-GAP',
            'name' => 'Entrega en hueco de adscripción compatible',
            'stage_name' => 'Cerrada ganada',
            'record_type_name' => 'Venta',
            'owner_id' => 'TEAM-1',
            'owner_name' => 'Comercial fixture',
            'owner_is_active' => true,
            'delivery_store' => 'HR Motor Norte Test',
            'garantia_total' => 350.0,
            'financial_commission' => 900.0,
            'cv_signed' => true,
            'cv_signed_date' => '2026-10-20',
        ]);

        $payload = app(CommercialCommissionDashboardService::class)->build('2026-10', false, true, false);
        $row = collect($payload['delegation_rows'])->firstWhere('delegation_name', 'Norte Test');

        $this->assertSame('current_salesforce_assignment_compatible_historical_gap', data_get($row, 'team_components.TEAM-1.operational_source'));
        $this->assertTrue(data_get($row, 'team_components.TEAM-1.operational_coverage_fallback', false));
        $this->assertNotNull($row['store_manager_operational_total']);
        $this->assertStringNotContainsString('DELIVERY-COMPATIBLE-GAP', implode(' ', $row['store_manager_economic_issues']));
        $this->assertNull($row['total_commission']);
    }

    public function test_partial_history_with_contradictory_current_assignment_does_not_cover_the_gap(): void
    {
        CarbonImmutable::setTestNow('2026-11-19 12:00:00');
        $this->seedStoreManagerFixture();
        CommercialCommissionRosterMember::query()->where('salesforce_user_id', 'TEAM-1')->update([
            'coverage_to' => '2026-10-15 00:00:00',
        ]);
        SalesforceUser::query()->where('salesforce_id', 'TEAM-1')->update([
            'profile_name' => 'Compra/Venta',
            'user_delegation' => 'Bilbao',
        ]);
        SalesforceOpportunity::query()->create([
            'salesforce_id' => 'DELIVERY-CONTRADICTORY-GAP',
            'name' => 'Entrega en hueco con adscripción contradictoria',
            'stage_name' => 'Cerrada ganada',
            'record_type_name' => 'Venta',
            'owner_id' => 'TEAM-1',
            'owner_name' => 'Comercial fixture',
            'owner_is_active' => true,
            'delivery_store' => 'HR Motor Norte Test',
            'garantia_total' => 350.0,
            'financial_commission' => 900.0,
            'cv_signed' => true,
            'cv_signed_date' => '2026-10-20',
        ]);

        $payload = app(CommercialCommissionDashboardService::class)->build('2026-10', false, true, false);
        $row = collect($payload['delegation_rows'])->firstWhere('delegation_name', 'Norte Test');

        $this->assertSame('salesforce_observation', data_get($row, 'team_components.TEAM-1.operational_source'));
        $this->assertFalse(data_get($row, 'team_components.TEAM-1.operational_coverage_fallback', false));
        $this->assertNull(data_get($row, 'team_components.TEAM-1.subtotal'));
        $this->assertStringContainsString('DELIVERY-CONTRADICTORY-GAP', implode(' ', $row['store_manager_economic_issues']));
    }

    public function test_november_applies_one_penalty_after_more_than_three_natural_months(): void
    {
        CarbonImmutable::setTestNow('2026-12-19 12:00:00');
        $this->seedStoreManagerFixture();
        $this->moveFixtureToNovember();
        SalesforceUser::query()->where('salesforce_id', 'TEAM-1')->update([
            'employment_date' => '2026-07-31',
            'employment_date_field' => 'TEST_EMPLOYMENT_START__c',
            'employment_date_source' => 'salesforce.User.TEST_EMPLOYMENT_START__c',
            'employment_date_evidence_status' => 'approved',
        ]);
        SalesforceOpportunity::query()->where('salesforce_id', 'DELIVERY-10')->delete();
        SalesforceOpportunity::query()->where('owner_id', 'TEAM-1')->update([
            'financial_commission' => 0.0,
            'garantia_total' => 0.0,
        ]);

        $payload = app(CommercialCommissionDashboardService::class)->build('2026-11', false, true, false);
        $row = collect($payload['delegation_rows'])->firstWhere('delegation_name', 'Norte Test');

        $this->assertSame('calculated', $row['store_manager_status']);
        $this->assertSame(100.0, data_get($row, 'team_components.TEAM-1.penalty'));
        $this->assertSame(-100.0, data_get($row, 'team_components.TEAM-1.subtotal'));
        $this->assertSame(204.0, $row['total_commission']);
    }

    public function test_economic_owner_universe_keeps_deliveries_outside_physical_store_and_reconciles_them(): void
    {
        CarbonImmutable::setTestNow('2026-12-19 12:00:00');
        $this->seedStoreManagerFixture();
        $this->moveFixtureToNovember();
        config(['commercial_commissions.salesforce_employment_date_field' => 'CreatedDate']);
        SalesforceUser::query()->where('salesforce_id', 'TEAM-1')->update([
            'user_delegation' => 'Norte Test',
            'employment_date' => '2026-01-01',
            'employment_date_field' => 'CreatedDate',
            'employment_date_source' => 'salesforce.User.CreatedDate',
            'employment_date_evidence_status' => 'approved',
        ]);
        StoreManagerCommissionTarget::query()->create([
            'month' => '2026-11',
            'zone' => 'Norte',
            'store_key' => 'rivas-test',
            'store_name' => 'Rivas Test',
            'delivery_target' => 1,
            'purchase_target' => 1,
            'source_sha256' => hash('sha256', 'fixture-rivas'),
            'source_label' => 'fixture de conciliación',
        ]);
        foreach (['OUTSIDE-1', 'OUTSIDE-2'] as $opportunityId) {
            SalesforceOpportunity::query()->create([
                'salesforce_id' => $opportunityId,
                'name' => 'Entrega fuera del equipo '.$opportunityId,
                'stage_name' => 'Cerrada ganada',
                'record_type_name' => 'Venta',
                'owner_id' => 'TEAM-1',
                'owner_name' => 'Comercial fixture',
                'owner_is_active' => true,
                'owner_delegation' => 'Norte Test',
                'delivery_store' => 'HR Motor Rivas Test',
                'garantia_total' => 350.0,
                'financial_commission' => 900.0,
                'cv_signed' => true,
                'cv_signed_date' => '2026-11-15',
            ]);
        }

        $payload = app(CommercialCommissionDashboardService::class)->build('2026-11', false, true, false);
        $norte = collect($payload['delegation_rows'])->firstWhere('delegation_name', 'Norte Test');
        $rivas = collect($payload['delegation_rows'])->firstWhere('delegation_name', 'Rivas Test');
        $diagnostic = app(CommercialCommissionDashboardService::class)
            ->reconcileStoreManagerOwnerDeliveries('2026-11', 'TEAM-1');

        $this->assertSame(10, $norte['deliveries_count']);
        $this->assertSame(10, $norte['individual_deliveries_count']);
        $this->assertSame(12, data_get($norte, 'team_components.TEAM-1.individual_deliveries'));
        $this->assertSame(12, data_get($norte, 'team_components.TEAM-1.economic_operations'));
        $this->assertSame(200.0, data_get($norte, 'team_components.TEAM-1.delivery_incentive'));
        $this->assertSame(10800.0, data_get($norte, 'team_components.TEAM-1.financial_commission_base'));
        $this->assertSame(4200.0, data_get($norte, 'team_components.TEAM-1.guarantee_total_base'));
        $this->assertSame(2, $rivas['deliveries_count']);
        $this->assertSame(12, $diagnostic['counts']['commercial_individual_deliveries']);
        $this->assertSame(12, $diagnostic['counts']['physical_deliveries']);
        $this->assertContains('OUTSIDE-1', $diagnostic['physical_delivery_ids']);
        $outside = collect($diagnostic['commercial_operations'])->firstWhere('opportunity_id', 'OUTSIDE-1');
        $this->assertSame('rivas-test', $outside['physical_store_key']);
        $this->assertFalse($outside['owner_physical_store_match']);
        $this->assertTrue(collect($diagnostic['discrepancies'])->contains(
            fn (array $discrepancy): bool => $discrepancy['opportunity_id'] === 'OUTSIDE-1'
                && $discrepancy['type'] === 'economic_owner_delivery_attributed_to_another_physical_store'
        ));
    }

    public function test_unresolved_economic_owner_remains_in_read_only_reconciliation_and_blocks_only_its_store(): void
    {
        CarbonImmutable::setTestNow('2026-12-19 12:00:00');
        $this->seedStoreManagerFixture();
        $this->moveFixtureToNovember();
        SalesforceOpportunity::query()->create([
            'salesforce_id' => 'UNKNOWN-ECONOMIC-OWNER-1',
            'name' => 'Entrega con propietario no resuelto',
            'stage_name' => 'Cerrada ganada',
            'record_type_name' => 'Venta',
            'owner_id' => 'UNKNOWN-ECONOMIC-OWNER',
            'owner_name' => 'Propietario no resuelto',
            'owner_is_active' => true,
            'delivery_store' => 'HR Motor Norte Test',
            'garantia_total' => 350.0,
            'financial_commission' => 900.0,
            'cv_signed' => true,
            'cv_signed_date' => '2026-11-15',
        ]);

        $payload = app(CommercialCommissionDashboardService::class)->build('2026-11', false, true, false);
        $row = collect($payload['delegation_rows'])->firstWhere('delegation_name', 'Norte Test');
        $diagnostic = collect($payload['diagnostics']['store_manager_economic_reconciliation']['rows'])
            ->firstWhere('operation_id', 'UNKNOWN-ECONOMIC-OWNER-1');

        $this->assertSame('identity_unknown', $diagnostic['status']);
        $this->assertSame(['norte-test'], $diagnostic['physical_store_keys']);
        $this->assertNull($row['total_commission']);
        $this->assertStringContainsString('identity_unknown', implode(' ', $row['store_manager_economic_issues']));
    }

    public function test_november_exactly_three_natural_months_has_no_penalty_even_when_minimums_fail(): void
    {
        CarbonImmutable::setTestNow('2026-12-19 12:00:00');
        $this->seedStoreManagerFixture();
        $this->moveFixtureToNovember();
        SalesforceUser::query()->where('salesforce_id', 'TEAM-1')->update([
            'employment_date' => '2026-08-31',
            'employment_date_field' => 'TEST_EMPLOYMENT_START__c',
            'employment_date_source' => 'salesforce.User.TEST_EMPLOYMENT_START__c',
            'employment_date_evidence_status' => 'approved',
        ]);
        SalesforceOpportunity::query()->where('owner_id', 'TEAM-1')->update([
            'financial_commission' => 0.0,
            'garantia_total' => 0.0,
        ]);

        $payload = app(CommercialCommissionDashboardService::class)->build('2026-11', false, true, false);
        $row = collect($payload['delegation_rows'])->firstWhere('delegation_name', 'Norte Test');

        $this->assertSame('calculated', $row['store_manager_status']);
        $this->assertSame(0.0, data_get($row, 'team_components.TEAM-1.penalty'));
        $this->assertSame(120.0, data_get($row, 'team_components.TEAM-1.subtotal'));
        $this->assertSame(470.0, $row['total_commission']);
    }

    #[DataProvider('novemberSingleFulfilledPenaltyKpis')]
    public function test_november_ordinary_penalty_is_zero_when_any_kpi_is_fulfilled(string $fulfilledKpi): void
    {
        CarbonImmutable::setTestNow('2026-12-19 12:00:00');
        $this->seedStoreManagerFixture();
        $this->moveFixtureToNovember();
        config(['commercial_commissions.salesforce_employment_date_field' => 'CreatedDate']);
        SalesforceUser::query()->where('salesforce_id', 'TEAM-1')->update([
            'employment_date' => '2026-01-01',
            'employment_date_field' => 'CreatedDate',
            'employment_date_source' => 'salesforce.User.CreatedDate',
            'employment_date_evidence_status' => 'approved',
        ]);

        if ($fulfilledKpi !== 'individual_deliveries') {
            SalesforceOpportunity::query()->where('salesforce_id', 'DELIVERY-10')->delete();
        }
        SalesforceOpportunity::query()->where('owner_id', 'TEAM-1')->update([
            'financial_commission' => $fulfilledKpi === 'financing' ? 1000.0 : 0.0,
            'garantia_total' => $fulfilledKpi === 'guarantee' ? 400.0 : 0.0,
        ]);

        $payload = app(CommercialCommissionDashboardService::class)->build('2026-11', false, true, false);
        $row = collect($payload['delegation_rows'])->firstWhere('delegation_name', 'Norte Test');

        $this->assertSame(0.0, data_get($row, 'team_components.TEAM-1.penalty'));
        $this->assertSame('fulfilled', data_get($row, 'team_components.TEAM-1.penalty_kpi_status.'.$fulfilledKpi));
        $this->assertSame('calculated', data_get($row, 'team_components.TEAM-1.penalty_status'));
    }

    public static function novemberSingleFulfilledPenaltyKpis(): array
    {
        return [
            'deliveries' => ['individual_deliveries'],
            'financing' => ['financing'],
            'guarantees' => ['guarantee'],
        ];
    }

    public function test_november_penalty_remains_pending_when_no_kpi_is_fulfilled_and_a_minimum_is_unknown(): void
    {
        CarbonImmutable::setTestNow('2026-12-19 12:00:00');
        $this->seedStoreManagerFixture();
        $this->moveFixtureToNovember();
        config(['commercial_commissions.salesforce_employment_date_field' => 'CreatedDate']);
        SalesforceUser::query()->where('salesforce_id', 'TEAM-1')->update([
            'employment_date' => '2026-01-01',
            'employment_date_field' => 'CreatedDate',
            'employment_date_source' => 'salesforce.User.CreatedDate',
            'employment_date_evidence_status' => 'approved',
        ]);
        SalesforceOpportunity::query()->where('salesforce_id', 'DELIVERY-10')->delete();
        SalesforceOpportunity::query()->where('owner_id', 'TEAM-1')->update([
            'financial_commission' => 0.0,
            'garantia_total' => null,
            'raw_payload' => [],
        ]);

        $payload = app(CommercialCommissionDashboardService::class)->build('2026-11', false, true, false);
        $row = collect($payload['delegation_rows'])->firstWhere('delegation_name', 'Norte Test');

        $this->assertNull(data_get($row, 'team_components.TEAM-1.penalty'));
        $this->assertSame('pending', data_get($row, 'team_components.TEAM-1.penalty_status'));
        $this->assertSame('unknown', data_get($row, 'team_components.TEAM-1.penalty_kpi_status.guarantee'));
        $this->assertStringContainsString('no hay un KPI cumplido', data_get($row, 'team_components.TEAM-1.penalty_pending_reason'));
    }

    public function test_november_three_failed_kpis_with_unknown_seniority_remain_pending(): void
    {
        CarbonImmutable::setTestNow('2026-12-19 12:00:00');
        $this->seedStoreManagerFixture();
        $this->moveFixtureToNovember();
        config(['commercial_commissions.salesforce_employment_date_field' => 'CreatedDate']);
        SalesforceUser::query()->where('salesforce_id', 'TEAM-1')->update([
            'employment_date' => null,
            'employment_date_field' => null,
            'employment_date_source' => null,
            'employment_date_evidence_status' => 'approved_missing_value',
        ]);
        SalesforceOpportunity::query()->where('salesforce_id', 'DELIVERY-10')->delete();
        SalesforceOpportunity::query()->where('owner_id', 'TEAM-1')->update([
            'financial_commission' => 0.0,
            'garantia_total' => 0.0,
            'raw_payload' => [],
        ]);

        $payload = app(CommercialCommissionDashboardService::class)->build('2026-11', false, true, false);
        $row = collect($payload['delegation_rows'])->firstWhere('delegation_name', 'Norte Test');

        $this->assertNull(data_get($row, 'team_components.TEAM-1.penalty'));
        $this->assertSame('pending', data_get($row, 'team_components.TEAM-1.penalty_status'));
        $this->assertSame('failed', data_get($row, 'team_components.TEAM-1.penalty_kpi_status.individual_deliveries'));
        $this->assertSame('failed', data_get($row, 'team_components.TEAM-1.penalty_kpi_status.financing'));
        $this->assertSame('failed', data_get($row, 'team_components.TEAM-1.penalty_kpi_status.guarantee'));
        $this->assertStringContainsString('Antigüedad laboral pendiente', implode(' ', $row['store_manager_economic_issues']));
    }

    public function test_november_appraiser_is_exempt_without_employment_date_and_keeps_positive_sales(): void
    {
        CarbonImmutable::setTestNow('2026-12-19 12:00:00');
        $this->seedStoreManagerFixture();
        $this->moveFixtureToNovember();
        SalesforceUser::query()->where('salesforce_id', 'TEAM-1')->update([
            'commission_appraiser' => true,
            'employment_date' => null,
            'employment_date_field' => null,
            'employment_date_source' => null,
            'employment_date_evidence_status' => 'approved_missing_value',
        ]);
        SalesforceOpportunity::query()->where('owner_id', 'TEAM-1')->update([
            'financial_commission' => 0.0,
            'garantia_total' => 0.0,
        ]);

        $payload = app(CommercialCommissionDashboardService::class)->build('2026-11', false, true, false);
        $row = collect($payload['delegation_rows'])->firstWhere('delegation_name', 'Norte Test');

        $this->assertSame('calculated', $row['store_manager_status']);
        $this->assertTrue(data_get($row, 'team_components.TEAM-1.is_appraiser'));
        $this->assertSame('exempt', data_get($row, 'team_components.TEAM-1.employment_status'));
        $this->assertSame(0.0, data_get($row, 'team_components.TEAM-1.penalty'));
        $this->assertSame(120.0, data_get($row, 'team_components.TEAM-1.subtotal'));
    }

    public function test_palma_mallorca_variants_are_deduplicated_and_receive_the_purchase_incentive(): void
    {
        CarbonImmutable::setTestNow('2026-12-19 12:00:00');
        StoreManagerCommissionTarget::query()->create([
            'month' => '2026-11',
            'zone' => 'Sur',
            'store_key' => 'palma',
            'store_name' => 'Palma',
            'delivery_target' => 32,
            'purchase_target' => 20,
            'source_sha256' => hash('sha256', 'fixture-palma'),
            'source_label' => 'fixture de integración',
        ]);
        foreach (range(1, 22) as $index) {
            $delegationName = ['Mallorca', 'HR Motor Mallorca', 'Palma', 'Palma de Mallorca'][$index % 4];
            SalesforceOpportunity::query()->create([
                'salesforce_id' => 'PALMA-PURCHASE-'.$index,
                'name' => 'Compra Palma '.$index,
                'stage_name' => 'Cerrada ganada',
                'record_type_name' => 'Tasacion',
                'owner_id' => 'PURCHASE-OWNER',
                'owner_is_active' => true,
                'purchase_appraisal_id' => 'PALMA-APPRAISAL-'.$index,
                'purchase_delegation_id' => 'STORE-PALMA-1',
                'purchase_delegation_name' => $delegationName,
                'cv_signed' => true,
                'cv_signed_date' => '2026-11-15',
            ]);
        }

        $payload = app(CommercialCommissionDashboardService::class)->build('2026-11', false, true, false);
        $row = collect($payload['delegation_rows'])->firstWhere('delegation_name', 'Palma');
        $diagnostic = app(CommercialCommissionDashboardService::class)->reconcileStoreManagerPurchases('2026-11', 'Palma', 22);

        $this->assertNotNull($row);
        $this->assertSame(22, $row['purchases_count']);
        $this->assertSame(230.0, $row['store_purchases_incentive']);
        $this->assertSame(22, $diagnostic['eligible_unique_count']);
        $this->assertSame(0, $diagnostic['difference_to_expected']);
        $this->assertSame([], $payload['delegation_global_issues']);
    }

    public function test_same_physical_purchase_id_and_canonical_palma_key_is_not_a_conflict(): void
    {
        StoreManagerCommissionTarget::query()->create([
            'month' => '2026-11',
            'zone' => 'Sur',
            'store_key' => 'palma',
            'store_name' => 'Palma',
            'delivery_target' => 32,
            'purchase_target' => 20,
            'source_sha256' => hash('sha256', 'fixture-palma-same-id'),
            'source_label' => 'fixture de integración',
        ]);
        foreach (['Mallorca', 'Palma'] as $index => $delegationName) {
            SalesforceOpportunity::query()->create([
                'salesforce_id' => 'PALMA-SAME-ID-'.$index,
                'name' => 'Compra Palma misma tasación '.$index,
                'stage_name' => 'Cerrada ganada',
                'record_type_name' => 'Tasacion',
                'owner_id' => 'PURCHASE-OWNER',
                'owner_is_active' => true,
                'purchase_appraisal_id' => 'PALMA-SAME-APPRAISAL',
                'purchase_delegation_id' => 'a00Qx000000P1LM',
                'purchase_delegation_name' => $delegationName,
                'cv_signed' => true,
                'cv_signed_date' => '2026-11-15',
            ]);
        }

        $payload = app(CommercialCommissionDashboardService::class)->build('2026-11', false, true, false);
        $row = collect($payload['delegation_rows'])->firstWhere('delegation_name', 'Palma');
        $diagnostic = app(CommercialCommissionDashboardService::class)->reconcileStoreManagerPurchases('2026-11', 'Palma', 1);

        $this->assertSame(1, $row['purchases_count']);
        $this->assertSame(1, $diagnostic['eligible_unique_count']);
        $this->assertSame(1, $diagnostic['duplicate_appraisal_count']);
        $this->assertSame(0, $diagnostic['conflicting_appraisal_count']);
        $this->assertSame(0, $diagnostic['unknown_delegation_count']);
    }

    public function test_valid_purchase_plus_ambiguous_malga_is_pending_on_both_surfaces(): void
    {
        CarbonImmutable::setTestNow('2026-12-19 12:00:00');
        StoreManagerCommissionTarget::query()->create([
            'month' => '2026-11',
            'zone' => 'Sur',
            'store_key' => 'palma',
            'store_name' => 'Palma',
            'delivery_target' => 32,
            'purchase_target' => 20,
            'source_sha256' => hash('sha256', 'fixture-palma-malga'),
            'source_label' => 'fixture de integración',
        ]);
        foreach ([
            ['id' => 'PURCHASE-MALGA-VALID', 'name' => 'Palma'],
            ['id' => 'PURCHASE-MALGA-AMBIGUOUS', 'name' => 'Malga'],
        ] as $purchase) {
            SalesforceOpportunity::query()->create([
                'salesforce_id' => $purchase['id'],
                'name' => 'Compra Palma con evidencia ambigua',
                'stage_name' => 'Cerrada ganada',
                'record_type_name' => 'Tasacion',
                'owner_id' => 'PURCHASE-OWNER',
                'owner_is_active' => true,
                'purchase_appraisal_id' => 'PALMA-MALGA-APPRAISAL',
                'purchase_delegation_id' => 'STORE-PALMA-1',
                'purchase_delegation_name' => $purchase['name'],
                'cv_signed' => true,
                'cv_signed_date' => '2026-11-15',
            ]);
        }

        $payload = app(CommercialCommissionDashboardService::class)->build('2026-11', false, true, false);
        $row = collect($payload['delegation_rows'])->firstWhere('delegation_name', 'Palma');
        $diagnostic = app(CommercialCommissionDashboardService::class)->reconcileStoreManagerPurchases('2026-11', 'Palma');
        $evidenceIds = collect($diagnostic['unresolved_evidence']['PALMA-MALGA-APPRAISAL'] ?? [])
            ->pluck('salesforce_id')
            ->all();

        $this->assertSame(0, $row['purchases_count']);
        $this->assertSame($row['purchases_count'], $diagnostic['eligible_unique_count']);
        $this->assertSame(0, data_get($payload, 'diagnostics.store_manager_purchase_reconciliation.eligible_unique_by_store.palma'));
        $this->assertSame(1, $diagnostic['unresolved_appraisal_count']);
        $this->assertEqualsCanonicalizing([
            'PURCHASE-MALGA-VALID',
            'PURCHASE-MALGA-AMBIGUOUS',
        ], $evidenceIds);
        $this->assertFalse($payload['ready']);
        $this->assertNull($row['total_commission']);
        $this->assertStringContainsString('ambigua', mb_strtolower(implode(' ', $payload['delegation_global_issues'])));
    }

    public function test_twenty_three_palma_purchases_remain_untouched_by_physical_delegation_mapping(): void
    {
        CarbonImmutable::setTestNow('2026-12-19 12:00:00');
        StoreManagerCommissionTarget::query()->create([
            'month' => '2026-11',
            'zone' => 'Sur',
            'store_key' => 'palma',
            'store_name' => 'Palma',
            'delivery_target' => 32,
            'purchase_target' => 20,
            'source_sha256' => hash('sha256', 'fixture-palma-23'),
            'source_label' => 'fixture de integración',
        ]);
        foreach (range(1, 23) as $index) {
            SalesforceOpportunity::query()->create([
                'salesforce_id' => 'PALMA-23-PURCHASE-'.$index,
                'name' => 'Compra Palma '.$index,
                'stage_name' => 'Cerrada ganada',
                'record_type_name' => 'Tasacion',
                'owner_id' => 'PURCHASE-OWNER',
                'purchase_appraisal_id' => 'PALMA-23-APPRAISAL-'.$index,
                'purchase_delegation_id' => 'a00Qx000000P1LM',
                'purchase_delegation_name' => ['Palma', 'Mallorca', 'Palma de Mallorca'][$index % 3],
                'cv_signed' => true,
                'cv_signed_date' => '2026-11-15',
            ]);
        }

        $payload = app(CommercialCommissionDashboardService::class)->build('2026-11', false, true, false);
        $row = collect($payload['delegation_rows'])->firstWhere('delegation_name', 'Palma');
        $diagnostic = app(CommercialCommissionDashboardService::class)->reconcileStoreManagerPurchases('2026-11', 'Palma');

        $this->assertSame(23, $row['purchases_count']);
        $this->assertSame(23, $diagnostic['eligible_unique_count']);
        $this->assertSame(23, $payload['diagnostics']['store_manager_purchase_reconciliation']['eligible_unique_by_store']['palma']);
        $this->assertSame([], $payload['delegation_global_issues']);
    }

    public function test_historical_target_accepts_unregistered_eighteen_character_salesforce_physical_id(): void
    {
        CarbonImmutable::setTestNow('2026-12-19 12:00:00');
        StoreManagerCommissionTarget::query()->create([
            'month' => '2026-11',
            'zone' => 'Norte',
            'store_key' => 'pamplona',
            'store_name' => 'Pamplona',
            'delivery_target' => 32,
            'purchase_target' => 20,
            'source_sha256' => hash('sha256', 'fixture-pamplona-salesforce-id'),
            'source_label' => 'fixture de integración',
        ]);
        foreach (['HISTORICAL-PAMPLONA-1', 'HISTORICAL-PAMPLONA-2'] as $index => $salesforceId) {
            SalesforceOpportunity::query()->create([
                'salesforce_id' => $salesforceId,
                'name' => 'Compra Pamplona histórica '.$index,
                'stage_name' => 'Cerrada ganada',
                'record_type_name' => 'Tasacion',
                'owner_id' => 'PURCHASE-OWNER',
                'owner_is_active' => true,
                'purchase_appraisal_id' => 'PAMPLONA-APPRAISAL-'.$index,
                'purchase_delegation_id' => 'a00Qx000000PAMPLN0',
                'purchase_delegation_name' => 'Pamplona',
                'cv_signed' => true,
                'cv_signed_date' => '2026-11-15',
            ]);
        }

        $service = app(StoreManagerCommissionTargetService::class);
        $resolution = $service->resolvePhysicalStore(
            'a00Qx000000PAMPLN0',
            'Pamplona',
            ['pamplona'],
        );
        $payload = app(CommercialCommissionDashboardService::class)->build('2026-11', false, true, false);
        $row = collect($payload['delegation_rows'])->firstWhere('delegation_name', 'Pamplona');
        $diagnostic = app(CommercialCommissionDashboardService::class)->reconcileStoreManagerPurchases('2026-11', 'Pamplona');

        $this->assertSame('matched', $resolution['status']);
        $this->assertSame('authorized_historical_physical_name', $resolution['matched_by']);
        $this->assertSame('pamplona', $resolution['store_key']);
        $this->assertSame('a00Qx000000PAMPLN0', $resolution['physical_delegation_id']);
        $this->assertSame(2, $row['purchases_count']);
        $this->assertSame($row['purchases_count'], $diagnostic['eligible_unique_count']);
        $this->assertSame(2, $payload['diagnostics']['store_manager_purchase_reconciliation']['eligible_unique_by_store']['pamplona']);
        $this->assertSame([], $payload['delegation_global_issues']);
    }

    public function test_confirmed_physical_delegations_map_to_distinct_store_manager_targets(): void
    {
        CarbonImmutable::setTestNow('2026-12-19 12:00:00');
        foreach ([
            ['key' => 'rivas', 'name' => 'Rivas', 'id' => 'a007R000010UF74QAG', 'source' => 'HR Motor Rivas-Vaciamadrid'],
            ['key' => 'malaga-ortega', 'name' => 'Málaga Ortega', 'id' => 'a00Qx00000L8PV7IAN', 'source' => 'HR Motor Málaga'],
            ['key' => 'malaga-almacha', 'name' => 'Málaga Almacha', 'id' => 'a00Qx00000L8gpIIAR', 'source' => 'HR Motor Málaga Centro'],
            ['key' => 'malaga-santa-barbara', 'name' => 'Málaga Santa Bárbara', 'id' => 'a00Qx00000o8EQqIAM', 'source' => 'HR Motor Málaga Santa Bárbara'],
        ] as $index => $store) {
            StoreManagerCommissionTarget::query()->create([
                'month' => '2026-11',
                'zone' => $store['key'] === 'rivas' ? 'Madrid' : 'Sur',
                'store_key' => $store['key'],
                'store_name' => $store['name'],
                'delivery_target' => 10,
                'purchase_target' => 10,
                'source_sha256' => hash('sha256', 'fixture-'.$store['key']),
                'source_label' => 'fixture de integración',
            ]);
            SalesforceOpportunity::query()->create([
                'salesforce_id' => 'PHYSICAL-STORE-'.$index,
                'name' => 'Compra física '.$store['name'],
                'stage_name' => 'Cerrada ganada',
                'record_type_name' => 'Tasacion',
                'owner_id' => 'PURCHASE-OWNER',
                'purchase_appraisal_id' => 'PHYSICAL-APPRAISAL-'.$index,
                'purchase_delegation_id' => $store['id'],
                'purchase_delegation_name' => $store['source'],
                'cv_signed' => true,
                'cv_signed_date' => '2026-11-15',
            ]);
        }

        $service = app(StoreManagerCommissionTargetService::class);
        $this->assertSame('rivas', $service->resolvePhysicalStore(null, 'hr motor RIVAS-vaciamadrid')['store_key']);
        $this->assertSame('malaga-ortega', $service->resolvePhysicalStore(null, 'mÁlAgA')['store_key']);
        $this->assertSame('malaga-almacha', $service->resolvePhysicalStore(null, 'Málaga Centro')['store_key']);
        $this->assertSame('malaga-santa-barbara', $service->resolvePhysicalStore(null, 'malaga santa barbara')['store_key']);
        $this->assertSame('malaga-santa-barbara', $service->resolvePhysicalStore('a00Qx00000o8EQqIAM', 'Malga')['store_key']);
        $this->assertSame('contradiction', $service->resolvePhysicalStore('a007R000010UF74QAG', 'Málaga Centro')['status']);
        $this->assertSame('unknown', $service->resolvePhysicalStore('a00Qx00000zzzzzzzz', 'Málaga Centro')['status']);
        $this->assertSame('unknown', $service->resolvePhysicalStore(
            'a00Qx000000P1LM',
            'Málaga Centro',
            ['malaga-almacha'],
        )['status']);
        $this->assertSame('unknown', $service->resolvePhysicalStore('a00Qx000000P1LM', 'Palma')['status']);
        $this->assertSame('matched', $service->resolvePhysicalStore('a00Qx000000P1LM', 'Palma', ['palma'])['status']);
        $this->assertSame('ambiguous', $service->resolvePhysicalStore(null, 'HR Motor Malga')['status']);

        $payload = app(CommercialCommissionDashboardService::class)->build('2026-11', false, true, false);
        $counts = collect($payload['delegation_rows'])
            ->mapWithKeys(fn (array $row): array => [$row['store_manager_target_key'] => $row['purchases_count']])
            ->all();

        $this->assertEqualsCanonicalizing([
            'rivas' => 1,
            'malaga-ortega' => 1,
            'malaga-almacha' => 1,
            'malaga-santa-barbara' => 1,
        ], $counts);
        $this->assertSame([], $payload['delegation_global_issues']);
    }

    public function test_malga_delivery_remains_ambiguous_and_is_not_attributed(): void
    {
        CarbonImmutable::setTestNow('2026-11-19 12:00:00');
        $this->seedStoreManagerFixture();
        SalesforceOpportunity::query()->create([
            'salesforce_id' => 'DELIVERY-MALGA',
            'name' => 'Entrega con tienda Malga',
            'stage_name' => 'Cerrada ganada',
            'record_type_name' => 'Venta',
            'owner_id' => 'TEAM-1',
            'owner_name' => 'Comercial fixture',
            'owner_is_active' => true,
            'delivery_store' => 'HR Motor Malga',
            'owner_delegation' => 'Norte Test',
            'report_owner_delegation' => 'Norte Test',
            'garantia_total' => 350.0,
            'financial_commission' => 900.0,
            'cv_signed' => true,
            'cv_signed_date' => '2026-10-29',
        ]);

        $payload = app(CommercialCommissionDashboardService::class)->build('2026-10', false, true, false);
        $row = collect($payload['delegation_rows'])->firstWhere('delegation_name', 'Norte Test');
        $diagnostic = app(CommercialCommissionDashboardService::class)->reconcileStoreManagerDeliveries('2026-10');
        $pending = collect($diagnostic['pending_rows'])->firstWhere('opportunity_id', 'DELIVERY-MALGA');

        $this->assertSame(10, $row['deliveries_count']);
        $this->assertStringContainsString('DELIVERY-MALGA', implode(' ', $payload['delegation_global_issues']));
        $this->assertStringContainsString('ambigua', implode(' ', $payload['delegation_global_issues']));
        $this->assertSame('ambiguous', $pending['resolution_status']);
        $this->assertSame('Norte Test', $pending['available_physical_delegation_evidence']['owner_delegation']);
        $this->assertStringContainsString('ambigua', $pending['reason']);
        $this->artisan('commissions:reconcile-store-manager-deliveries', ['month' => '2026-10'])
            ->assertFailed();
    }

    public function test_missing_delivery_store_diagnostic_preserves_owner_evidence_without_using_it_as_fallback(): void
    {
        CarbonImmutable::setTestNow('2026-11-19 12:00:00');
        $this->seedStoreManagerFixture();
        SalesforceOpportunity::query()->create([
            'salesforce_id' => 'DELIVERY-MISSING-STORE',
            'name' => 'Entrega sin tienda física',
            'stage_name' => 'Cerrada ganada',
            'record_type_name' => 'Venta',
            'owner_id' => 'TEAM-1',
            'owner_name' => 'Comercial fixture',
            'owner_is_active' => true,
            'delivery_store' => null,
            'owner_delegation' => 'Norte Test',
            'report_owner_delegation' => 'Otra delegación',
            'garantia_total' => 350.0,
            'financial_commission' => 900.0,
            'cv_signed' => true,
            'cv_signed_date' => '2026-10-29',
        ]);

        $payload = app(CommercialCommissionDashboardService::class)->build('2026-10', false, true, false);
        $diagnostic = app(CommercialCommissionDashboardService::class)->reconcileStoreManagerDeliveries('2026-10');
        $pending = collect($diagnostic['pending_rows'])->firstWhere('opportunity_id', 'DELIVERY-MISSING-STORE');

        $this->assertStringContainsString('DELIVERY-MISSING-STORE', implode(' ', $payload['delegation_global_issues']));
        $this->assertSame('missing', $pending['resolution_status']);
        $this->assertNull($pending['original_store']);
        $this->assertSame('Norte Test', $pending['available_physical_delegation_evidence']['owner_delegation']);
        $this->assertSame('Otra delegación', $pending['available_physical_delegation_evidence']['report_owner_delegation']);
        $this->assertStringContainsString('no sustituyen', implode(' ', $pending['possible_sync_inconsistencies']));
    }

    public function test_malaga_santa_barbara_without_authorized_objectives_stays_pending_without_a_zero_row(): void
    {
        CarbonImmutable::setTestNow('2026-11-19 12:00:00');
        $this->seedStoreManagerFixture();
        SalesforceOpportunity::query()->create([
            'salesforce_id' => 'PURCHASE-SANTA-BARBARA-PENDING',
            'name' => 'Compra Málaga Santa Bárbara pendiente',
            'stage_name' => 'Cerrada ganada',
            'record_type_name' => 'Tasacion',
            'owner_id' => 'PURCHASE-OWNER',
            'purchase_appraisal_id' => 'APPRAISAL-SANTA-BARBARA-PENDING',
            'purchase_delegation_id' => 'a00Qx00000o8EQqIAM',
            'purchase_delegation_name' => 'HR Motor Málaga Santa Bárbara',
            'cv_signed' => true,
            'cv_signed_date' => '2026-10-15',
        ]);
        SalesforceOpportunity::query()->create([
            'salesforce_id' => 'DELIVERY-SANTA-BARBARA-PENDING',
            'name' => 'Entrega Málaga Santa Bárbara pendiente',
            'stage_name' => 'Cerrada ganada',
            'record_type_name' => 'Venta',
            'owner_id' => 'TEAM-1',
            'owner_name' => 'Comercial fixture',
            'owner_is_active' => true,
            'delivery_store' => 'Málaga Santa Bárbara',
            'garantia_total' => 350.0,
            'financial_commission' => 900.0,
            'cv_signed' => true,
            'cv_signed_date' => '2026-10-15',
        ]);

        $payload = app(CommercialCommissionDashboardService::class)->build('2026-10', false, true, false);
        $deliveryDiagnostic = $payload['diagnostics']['store_manager_delivery_reconciliation'];
        $pendingDelivery = collect($deliveryDiagnostic['target_missing_rows'])->firstWhere('opportunity_id', 'DELIVERY-SANTA-BARBARA-PENDING');

        $this->assertNull(collect($payload['delegation_rows'])->firstWhere('delegation_name', 'Málaga Santa Bárbara'));
        $this->assertStringContainsString('Málaga Santa Bárbara', implode(' ', $payload['delegation_global_issues']));
        $this->assertStringContainsString('objetivo autorizado', implode(' ', $payload['delegation_global_issues']));
        $this->assertSame('target_missing', $pendingDelivery['issue_category']);
        $this->assertSame('malaga-santa-barbara', $pendingDelivery['resolved_store_key']);
        $this->assertSame(1, $deliveryDiagnostic['target_missing_count']);
    }

    public function test_malaga_santa_barbara_transient_zero_objectives_are_not_applicable_and_keep_physical_purchases(): void
    {
        CarbonImmutable::setTestNow('2026-12-19 12:00:00');
        $this->seedStoreManagerFixture();
        StoreManagerCommissionTarget::query()->create([
            'month' => '2026-11',
            'zone' => 'Sur',
            'store_key' => 'malaga-santa-barbara',
            'store_name' => 'Málaga Santa Bárbara',
            'delivery_target' => 0,
            'purchase_target' => 0,
            'source_sha256' => hash('sha256', 'fixture-santa-transient'),
            'source_label' => 'Alta administrativa de objetivos Store Manager — objetivo no aplicable transitorio',
            'source_type' => StoreManagerCommissionTargetService::SOURCE_TYPE_TRANSIENT_NOT_APPLICABLE,
        ]);
        SalesforceOpportunity::query()->create([
            'salesforce_id' => 'PURCHASE-SANTA-TRANSIENT',
            'name' => 'Compra Málaga Santa Bárbara con objetivo no aplicable',
            'stage_name' => 'Cerrada ganada',
            'record_type_name' => 'Tasacion',
            'owner_id' => 'PURCHASE-OWNER',
            'purchase_appraisal_id' => 'APPRAISAL-SANTA-TRANSIENT',
            'purchase_delegation_id' => 'a00Qx00000o8EQqIAM',
            'purchase_delegation_name' => 'HR Motor Málaga Santa Bárbara',
            'cv_signed' => true,
            'cv_signed_date' => '2026-11-15',
        ]);
        $reviews = Mockery::mock(CommercialCommissionDelegationReviewsService::class);
        $reviews->shouldReceive('forMonthAndDelegations')->zeroOrMoreTimes()->andReturn([
            'Norte Test' => [
                'reviews_count' => 1,
                'average_rating' => 4.2,
                'technical_status' => 'available',
                'fetched_at' => now()->toIso8601String(),
            ],
            'Málaga Santa Bárbara' => [
                'reviews_count' => 1,
                'average_rating' => 4.2,
                'technical_status' => 'available',
                'mapping_location' => 'HR Motor || Málaga Santa Barbara',
                'fetched_at' => now()->toIso8601String(),
            ],
        ]);
        $this->app->instance(CommercialCommissionDelegationReviewsService::class, $reviews);

        $payload = app(CommercialCommissionDashboardService::class)->build('2026-11', false, true, false);
        $row = collect($payload['delegation_rows'])->firstWhere('delegation_name', 'Málaga Santa Bárbara');

        $this->assertNotNull($row);
        $this->assertSame('not_applicable', $row['store_manager_target_status']);
        $this->assertFalse($row['objective_reached']);
        $this->assertSame('not_applicable', $row['objective_status']);
        $this->assertSame('Objetivo no aplicable', $row['objective_status_label']);
        $this->assertSame('not_applicable', $row['store_deliveries_incentive_status']);
        $this->assertSame('not_applicable', $row['store_purchases_incentive_status']);
        $this->assertSame(0.0, $row['store_deliveries_incentive']);
        $this->assertSame(0.0, $row['store_purchases_incentive']);
        $this->assertSame(1, $row['purchases_count']);
        $this->assertSame([], $payload['diagnostics']['store_manager_delivery_reconciliation']['target_missing_rows']);
    }

    public function test_purchase_without_physical_delegation_id_is_not_counted(): void
    {
        CarbonImmutable::setTestNow('2026-11-19 12:00:00');
        $this->seedStoreManagerFixture();
        SalesforceOpportunity::query()->create([
            'salesforce_id' => 'PURCHASE-MISSING-PHYSICAL-ID',
            'name' => 'Tasación sin ID físico',
            'stage_name' => 'Cerrada ganada',
            'record_type_name' => 'Tasacion',
            'owner_id' => 'PURCHASE-OWNER',
            'purchase_appraisal_id' => 'APPRAISAL-MISSING-PHYSICAL-ID',
            'purchase_delegation_id' => null,
            'purchase_delegation_name' => 'Norte Test',
            'cv_signed' => true,
            'cv_signed_date' => '2026-10-15',
        ]);

        $payload = app(CommercialCommissionDashboardService::class)->build('2026-10', false, true, false);
        $row = collect($payload['delegation_rows'])->firstWhere('delegation_name', 'Norte Test');

        $this->assertSame(10, $row['purchases_count']);
        $this->assertStringContainsString('PURCHASE-MISSING-PHYSICAL-ID', implode(' ', $payload['delegation_global_issues']));
        $this->assertStringContainsString('identificador de tasación o delegación física', implode(' ', $payload['delegation_global_issues']));
    }

    #[DataProvider('incompletePhysicalPurchaseCases')]
    public function test_valid_purchase_plus_incomplete_physical_evidence_is_excluded_from_dashboard_and_diagnostic(
        ?string $delegationId,
        ?string $delegationName,
        string $suffix,
    ): void {
        CarbonImmutable::setTestNow('2026-12-19 12:00:00');
        $this->seedStoreManagerFixture();
        $this->moveFixtureToNovember();
        SalesforceOpportunity::query()->create([
            'salesforce_id' => 'PURCHASE-INCOMPLETE-'.$suffix,
            'name' => 'Tasación con evidencia física incompleta',
            'stage_name' => 'Cerrada ganada',
            'record_type_name' => 'Tasacion',
            'owner_id' => 'PURCHASE-OWNER',
            'owner_is_active' => true,
            'purchase_appraisal_id' => 'APPRAISAL-1',
            'purchase_delegation_id' => $delegationId,
            'purchase_delegation_name' => $delegationName,
            'cv_signed' => true,
            'cv_signed_date' => '2026-11-15',
        ]);

        $payload = app(CommercialCommissionDashboardService::class)->build('2026-11', false, true, false);
        $row = collect($payload['delegation_rows'])->firstWhere('delegation_name', 'Norte Test');
        $diagnostic = app(CommercialCommissionDashboardService::class)->reconcileStoreManagerPurchases('2026-11', 'Norte Test');
        $purchaseDiagnostics = $payload['diagnostics']['store_manager_purchase_reconciliation'];
        $evidenceIds = collect($diagnostic['unresolved_evidence']['APPRAISAL-1'] ?? [])
            ->pluck('salesforce_id')
            ->all();

        $this->assertSame(9, $row['purchases_count']);
        $this->assertSame($row['purchases_count'], $diagnostic['eligible_unique_count']);
        $this->assertSame($row['purchases_count'], $purchaseDiagnostics['eligible_unique_by_store']['norte-test']);
        $this->assertSame(1, $diagnostic['unresolved_appraisal_count']);
        $this->assertSame($diagnostic['unresolved_appraisal_count'], $purchaseDiagnostics['unresolved_appraisal_count']);
        $this->assertEqualsCanonicalizing([
            'PURCHASE-1',
            'PURCHASE-INCOMPLETE-'.$suffix,
        ], $evidenceIds);
        $this->assertEqualsCanonicalizing($evidenceIds, collect($purchaseDiagnostics['unresolved_evidence']['APPRAISAL-1'] ?? [])
            ->pluck('salesforce_id')
            ->all());
        $this->assertFalse($payload['ready']);
        $this->assertSame('pending_reconciliation', $row['store_manager_status_code']);
        $this->assertNull($row['total_commission']);
        $this->assertStringContainsString('APPRAISAL-1', implode(' ', $payload['delegation_global_issues']));
        $this->assertStringContainsString('PURCHASE-INCOMPLETE-'.$suffix, implode(' ', $payload['delegation_global_issues']));
    }

    /** @return array<string, array{?string, ?string, string}> */
    public static function incompletePhysicalPurchaseCases(): array
    {
        return [
            'missing physical delegation name' => ['STORE-NORTE-1', null, 'NAME'],
            'missing physical delegation id' => [null, 'Norte Test', 'ID'],
        ];
    }

    public function test_known_physical_id_and_different_known_name_are_pending_with_auditable_evidence(): void
    {
        CarbonImmutable::setTestNow('2026-12-19 12:00:00');
        $this->seedStoreManagerFixture();
        $this->moveFixtureToNovember();
        SalesforceOpportunity::query()->create([
            'salesforce_id' => 'PURCHASE-PHYSICAL-CONTRADICTION',
            'name' => 'Tasación con contradicción física',
            'stage_name' => 'Cerrada ganada',
            'record_type_name' => 'Tasacion',
            'owner_id' => 'PURCHASE-OWNER',
            'owner_is_active' => true,
            'purchase_appraisal_id' => 'APPRAISAL-PHYSICAL-CONTRADICTION',
            'purchase_delegation_id' => 'a007R000010UF74QAG',
            'purchase_delegation_name' => 'HR Motor Málaga Centro',
            'cv_signed' => true,
            'cv_signed_date' => '2026-11-15',
        ]);

        $resolution = app(StoreManagerCommissionTargetService::class)->resolvePhysicalStore(
            'a007R000010UF74QAG',
            'HR Motor Málaga Centro',
        );
        $payload = app(CommercialCommissionDashboardService::class)->build('2026-11', false, true, false);
        $row = collect($payload['delegation_rows'])->firstWhere('delegation_name', 'Norte Test');
        $diagnostic = app(CommercialCommissionDashboardService::class)->reconcileStoreManagerPurchases('2026-11', 'Norte Test');
        $evidence = $diagnostic['unresolved_evidence']['APPRAISAL-PHYSICAL-CONTRADICTION'][0] ?? [];

        $this->assertSame('contradiction', $resolution['status']);
        $this->assertNull($resolution['store_key']);
        $this->assertSame('a007R000010UF74QAG', $resolution['physical_delegation_id']);
        $this->assertSame('HR Motor Málaga Centro', $resolution['physical_delegation_name']);
        $this->assertSame(10, $row['purchases_count']);
        $this->assertSame($row['purchases_count'], $diagnostic['eligible_unique_count']);
        $this->assertSame(1, $diagnostic['unresolved_appraisal_count']);
        $this->assertSame('a007R000010UF74QAG', $evidence['purchase_delegation_id']);
        $this->assertSame('HR Motor Málaga Centro', $evidence['purchase_delegation_name']);
        $this->assertSame('contradiction', $evidence['physical_resolution_status']);
        $this->assertStringContainsString('contradicción', mb_strtolower($evidence['physical_resolution_reason']));
        $this->assertFalse($payload['ready']);
        $this->assertSame('pending_reconciliation', $row['store_manager_status_code']);
        $this->assertNull($row['total_commission']);
        $this->assertStringContainsString('contradicción', mb_strtolower(implode(' ', $payload['delegation_global_issues'])));
        $this->assertStringContainsString('a007R000010UF74QAG', implode(' ', $payload['delegation_global_issues']));
        $this->assertStringContainsString('HR Motor Málaga Centro', implode(' ', $payload['delegation_global_issues']));
    }

    public function test_same_appraisal_with_different_physical_ids_is_a_conflict(): void
    {
        StoreManagerCommissionTarget::query()->create([
            'month' => '2026-11',
            'zone' => 'Sur',
            'store_key' => 'palma',
            'store_name' => 'Palma',
            'delivery_target' => 32,
            'purchase_target' => 20,
            'source_sha256' => hash('sha256', 'fixture-palma-different-id'),
            'source_label' => 'fixture de integración',
        ]);
        foreach (['a00Qx000000P1LM', 'a00Qx000000P2LM'] as $index => $delegationId) {
            SalesforceOpportunity::query()->create([
                'salesforce_id' => 'PALMA-DIFFERENT-ID-'.$index,
                'name' => 'Compra Palma conflicto '.$index,
                'stage_name' => 'Cerrada ganada',
                'record_type_name' => 'Tasacion',
                'owner_id' => 'PURCHASE-OWNER',
                'owner_is_active' => true,
                'purchase_appraisal_id' => 'PALMA-CONFLICT-APPRAISAL',
                'purchase_delegation_id' => $delegationId,
                'purchase_delegation_name' => 'Palma',
                'cv_signed' => true,
                'cv_signed_date' => '2026-11-15',
            ]);
        }

        $diagnostic = app(CommercialCommissionDashboardService::class)->reconcileStoreManagerPurchases('2026-11', 'Palma', 1);

        $this->assertSame(0, $diagnostic['eligible_unique_count']);
        $this->assertSame(1, $diagnostic['conflicting_appraisal_count']);
    }

    public function test_cross_store_physical_conflict_blocks_dashboard_and_palma_diagnostic(): void
    {
        CarbonImmutable::setTestNow('2026-12-19 12:00:00');
        $this->seedStoreManagerFixture();
        $this->moveFixtureToNovember();
        StoreManagerCommissionTarget::query()->create([
            'month' => '2026-11',
            'zone' => 'Sur',
            'store_key' => 'palma',
            'store_name' => 'Palma',
            'delivery_target' => 32,
            'purchase_target' => 20,
            'source_sha256' => hash('sha256', 'fixture-cross-store-palma'),
            'source_label' => 'fixture de integración',
        ]);
        foreach ([
            ['id' => 'PURCHASE-CROSS-STORE-PALMA', 'delegation_id' => 'STORE-PALMA-1', 'delegation_name' => 'Palma'],
            ['id' => 'PURCHASE-CROSS-STORE-NORTE', 'delegation_id' => 'STORE-NORTE-2', 'delegation_name' => 'Norte Test'],
        ] as $purchase) {
            SalesforceOpportunity::query()->create([
                'salesforce_id' => $purchase['id'],
                'name' => 'Tasación con atribución cruzada',
                'stage_name' => 'Cerrada ganada',
                'record_type_name' => 'Tasacion',
                'owner_id' => 'PURCHASE-OWNER',
                'owner_is_active' => true,
                'purchase_appraisal_id' => 'CROSS-STORE-APPRAISAL',
                'purchase_delegation_id' => $purchase['delegation_id'],
                'purchase_delegation_name' => $purchase['delegation_name'],
                'cv_signed' => true,
                'cv_signed_date' => '2026-11-15',
            ]);
        }

        $payload = app(CommercialCommissionDashboardService::class)->build('2026-11', false, true, false);
        $norteRow = collect($payload['delegation_rows'])->firstWhere('delegation_name', 'Norte Test');
        $palmaRow = collect($payload['delegation_rows'])->firstWhere('delegation_name', 'Palma');
        $diagnostic = app(CommercialCommissionDashboardService::class)->reconcileStoreManagerPurchases('2026-11', 'Palma');
        $evidenceIds = collect($diagnostic['conflict_evidence']['CROSS-STORE-APPRAISAL'] ?? [])
            ->pluck('salesforce_id')
            ->all();

        $this->assertSame(10, $norteRow['purchases_count']);
        $this->assertSame(0, $palmaRow['purchases_count']);
        $this->assertStringContainsString('CROSS-STORE-APPRAISAL', implode(' ', $norteRow['store_manager_issues']));
        $this->assertStringContainsString('CROSS-STORE-APPRAISAL', implode(' ', $palmaRow['store_manager_issues']));
        $this->assertStringContainsString('CROSS-STORE-APPRAISAL', implode(' ', $payload['delegation_global_issues']));
        $this->assertEqualsCanonicalizing(['PURCHASE-CROSS-STORE-PALMA', 'PURCHASE-CROSS-STORE-NORTE'], $evidenceIds);
        $this->assertSame(1, $diagnostic['conflicting_appraisal_count']);
        $this->assertSame(0, $diagnostic['eligible_unique_count']);
        $this->assertEqualsCanonicalizing($evidenceIds, collect($palmaRow['purchase_conflict_evidence']['CROSS-STORE-APPRAISAL'] ?? [])
            ->pluck('salesforce_id')
            ->all());
    }

    public function test_diagnostic_separa_otra_tienda_configurada_de_una_delegacion_desconocida(): void
    {
        foreach ([['norte', 'Norte'], ['palma', 'Palma']] as [$storeKey, $storeName]) {
            StoreManagerCommissionTarget::query()->create([
                'month' => '2026-11',
                'zone' => 'Sur',
                'store_key' => $storeKey,
                'store_name' => $storeName,
                'delivery_target' => 32,
                'purchase_target' => 20,
                'source_sha256' => hash('sha256', 'fixture-other-'.$storeKey),
                'source_label' => 'fixture de integración',
            ]);
        }
        SalesforceOpportunity::query()->create([
            'salesforce_id' => 'PURCHASE-OTHER-STORE',
            'name' => 'Compra otra tienda',
            'stage_name' => 'Cerrada ganada',
            'record_type_name' => 'Tasacion',
            'owner_id' => 'PURCHASE-OWNER',
            'owner_is_active' => true,
            'purchase_appraisal_id' => 'APPRAISAL-OTHER-STORE',
            'purchase_delegation_id' => 'STORE-NORTE-1',
            'purchase_delegation_name' => 'Norte',
            'cv_signed' => true,
            'cv_signed_date' => '2026-11-15',
        ]);

        $diagnostic = app(CommercialCommissionDashboardService::class)->reconcileStoreManagerPurchases('2026-11', 'Palma');

        $this->assertSame(1, $diagnostic['other_delegation_count']);
        $this->assertSame(0, $diagnostic['unknown_delegation_count']);
        $this->assertSame('other_configured_delegation', $diagnostic['other_delegation'][0]['classification']);
    }

    public function test_verified_store_volume_incentives_remain_visible_while_another_source_is_pending(): void
    {
        CarbonImmutable::setTestNow('2026-11-19 12:00:00');
        $this->seedStoreManagerFixture();
        $reviews = Mockery::mock(CommercialCommissionDelegationReviewsService::class);
        $reviews->shouldReceive('forMonthAndDelegations')->once()->andReturn([
            'Norte Test' => [
                'reviews_count' => 0,
                'average_rating' => null,
                'technical_status' => 'not_configured',
                'fetched_at' => null,
            ],
        ]);
        $this->app->instance(CommercialCommissionDelegationReviewsService::class, $reviews);

        $payload = app(CommercialCommissionDashboardService::class)->build('2026-10', false, true, false);
        $row = collect($payload['delegation_rows'])->firstWhere('delegation_name', 'Norte Test');

        $this->assertSame('pending_source', $row['store_manager_status']);
        $this->assertSame(100.0, $row['store_deliveries_incentive']);
        $this->assertSame('calculated', $row['store_deliveries_incentive_status']);
        $this->assertSame(100.0, $row['store_purchases_incentive']);
        $this->assertSame('calculated', $row['store_purchases_incentive_status']);
        $this->assertSame(480.0, $row['store_manager_partial_total']);
        $this->assertSame(480.0, $row['store_manager_partial_estimate_total']);
        $this->assertNull($row['total_commission']);
    }

    public function test_negative_partial_subtotal_is_preserved_for_audit_but_visible_estimate_is_zero(): void
    {
        CarbonImmutable::setTestNow('2026-11-19 12:00:00');
        $this->seedStoreManagerFixture();
        SalesforceOpportunity::query()->delete();
        $reviews = Mockery::mock(CommercialCommissionDelegationReviewsService::class);
        $reviews->shouldReceive('forMonthAndDelegations')->zeroOrMoreTimes()->andReturn([
            'Norte Test' => [
                'reviews_count' => 0,
                'average_rating' => null,
                'technical_status' => 'not_configured',
                'technical_reason' => 'integration_credentials_or_endpoint_missing',
                'mapping_location' => 'HR Motor || Norte Test',
                'remote_status' => null,
                'fetched_at' => null,
            ],
        ]);
        $this->app->instance(CommercialCommissionDelegationReviewsService::class, $reviews);

        $payload = app(CommercialCommissionDashboardService::class)->build('2026-10', false, true, false);
        $row = collect($payload['delegation_rows'])->firstWhere('delegation_name', 'Norte Test');

        $this->assertSame('partial', $row['store_manager_operational_status']);
        $this->assertSame(-100.0, $row['store_manager_partial_total']);
        $this->assertSame(0.0, $row['store_manager_partial_estimate_total']);
        $this->assertNull($row['store_manager_operational_total']);
        $this->assertNull($row['total_commission']);
    }

    public function test_dashboard_uses_financial_commission_instead_of_financed_capital(): void
    {
        CarbonImmutable::setTestNow('2026-11-19 12:00:00');
        $this->seedStoreManagerFixture();
        SalesforceOpportunity::query()->where('owner_id', 'TEAM-1')->update(['financial_commission' => 800.0]);

        $payload = app(CommercialCommissionDashboardService::class)->build('2026-10', false, true, false);
        $row = collect($payload['delegation_rows'])->firstWhere('delegation_name', 'Norte Test');

        $this->assertNotNull($row);
        $this->assertSame(0.0, data_get($row, 'team_components.TEAM-1.financing'));
        $this->assertSame(180.0, data_get($row, 'team_components.TEAM-1.subtotal'));
        $this->assertSame(530.0, $row['total_commission']);
    }

    public function test_verified_manager_is_exempt_without_an_hr_date(): void
    {
        CarbonImmutable::setTestNow('2026-11-19 12:00:00');
        $this->seedStoreManagerFixture();
        HrEmploymentDate::query()->where('salesforce_user_id', 'TEAM-1')->delete();
        SalesforceDelegationManagerHistory::query()->where('source_key', 'fixture-manager')->update([
            'manager_salesforce_user_id' => 'TEAM-1',
        ]);

        $payload = app(CommercialCommissionDashboardService::class)->build('2026-10', false, true, false);
        $row = collect($payload['delegation_rows'])->firstWhere('delegation_name', 'Norte Test');

        $this->assertSame('calculated', $row['store_manager_status']);
        $this->assertSame(0.0, data_get($row, 'team_components.TEAM-1.penalty'));
        $this->assertSame(280.0, data_get($row, 'team_components.TEAM-1.subtotal'));
    }

    public function test_verified_closing_manager_without_full_month_coverage_keeps_economic_attribution(): void
    {
        CarbonImmutable::setTestNow('2026-11-19 12:00:00');
        $this->seedStoreManagerFixture();
        SalesforceDelegationManagerHistory::query()->where('source_key', 'fixture-manager')->update([
            'coverage_from' => '2026-10-15 00:00:00',
        ]);

        $payload = app(CommercialCommissionDashboardService::class)->build('2026-10', false, true, false);
        $row = collect($payload['delegation_rows'])->firstWhere('delegation_name', 'Norte Test');

        $this->assertSame('calculated', $row['store_manager_status']);
        $this->assertSame('verified', $row['store_manager_history_status']);
        $this->assertSame('partial', $row['store_manager_rotation_history_status']);
        $this->assertSame(630.0, $row['total_commission']);
        $this->assertStringNotContainsString('Historial del responsable de tienda no verificable', implode(' ', $row['store_manager_issues']));
    }

    public function test_closing_manager_owns_the_month_after_a_verified_rotation_without_blocking_the_row(): void
    {
        CarbonImmutable::setTestNow('2026-11-19 12:00:00');
        $this->seedStoreManagerFixture();
        HrEmploymentDate::query()->where('salesforce_user_id', 'TEAM-1')->delete();
        SalesforceDelegationManagerHistory::query()->where('source_key', 'fixture-manager')->update([
            'manager_salesforce_user_id' => 'MANAGER-OLD',
            'manager_name' => 'Jefe anterior',
            'coverage_to' => '2026-10-15 00:00:00',
        ]);
        SalesforceDelegationManagerHistory::query()->create([
            'source_key' => 'fixture-manager-closing',
            'delegation_salesforce_id' => 'STORE-NORTE-1',
            'delegation_name' => 'Norte Test',
            'delegation_key' => 'norte-test',
            'manager_salesforce_user_id' => 'TEAM-1',
            'manager_name' => 'Comercial fixture',
            'effective_at' => '2026-10-15 00:00:00',
            'coverage_from' => '2026-10-15 00:00:00',
            'coverage_to' => '2026-11-01 00:00:00',
            'observed_at' => '2026-10-31 23:59:00',
            'source' => 'fixture',
            'history_verified' => true,
        ]);

        $payload = app(CommercialCommissionDashboardService::class)->build('2026-10', false, true, false);
        $row = collect($payload['delegation_rows'])->firstWhere('delegation_name', 'Norte Test');

        $this->assertSame('TEAM-1', $row['store_manager_salesforce_user_id']);
        $this->assertSame(2, $row['store_manager_distinct_count']);
        $this->assertSame('calculated', $row['store_manager_status']);
        $this->assertNotNull($row['store_manager_alert']);
        $this->assertSame(0.0, data_get($row, 'team_components.TEAM-1.penalty'));
        $this->assertSame(630.0, $row['total_commission']);
    }

    public function test_juan_pablo_uses_the_authorized_november_economic_destination_without_moving_physical_deliveries(): void
    {
        CarbonImmutable::setTestNow('2026-12-19 12:00:00');
        $this->seedStoreManagerFixture();
        $this->moveFixtureToNovember();
        config(['commercial_commissions.salesforce_employment_date_field' => 'CreatedDate']);

        foreach ([
            ['key' => 'malaga-almacha', 'name' => 'Málaga Almacha'],
            ['key' => 'malaga-santa-barbara', 'name' => 'Málaga Santa Bárbara'],
        ] as $target) {
            StoreManagerCommissionTarget::query()->create([
                'month' => '2026-11',
                'zone' => 'Sur',
                'store_key' => $target['key'],
                'store_name' => $target['name'],
                'delivery_target' => 0,
                'purchase_target' => 0,
                'source_sha256' => hash('sha256', 'fixture-'.$target['key']),
                'source_label' => 'fixture de excepción económica autorizada',
            ]);
        }

        SalesforceUser::query()->create([
            'salesforce_id' => '005Qx00000FZT3JIAX',
            'name' => 'Juan Pablo Vasquez',
            'profile_name' => 'Comerciales Partner Community',
            'user_delegation' => 'HR MOTOR MALAGA SANTA BARBARA',
            'is_active' => true,
            'created_date' => '2026-02-20 09:00:00',
            'employment_date' => '2026-02-20',
            'employment_date_field' => 'CreatedDate',
            'employment_date_source' => 'salesforce.User.CreatedDate',
            'employment_date_evidence_status' => 'approved',
        ]);
        CommercialCommissionRosterMember::query()->create([
            'month' => '2026-11',
            'delegation_key' => 'malaga-almacha',
            'delegation_name' => 'Málaga Almacha',
            'salesforce_user_id' => '005Qx00000FZT3JIAX',
            'member_name' => 'Juan Pablo Vasquez',
            'coverage_from' => '2026-11-01 00:00:00',
            'coverage_to' => '2026-12-01 00:00:00',
            'source' => 'salesforce_user_observation',
            'evidence_reference' => 'fixture-juan-observation',
            'recorded_by' => 'integration-test',
            'history_verified' => false,
        ]);

        foreach ([
            ['id' => 'JUAN-IND-NORTE', 'store' => 'HR Motor Norte Test', 'date' => '2026-11-10', 'shared' => null],
            ['id' => 'JUAN-IND-ALMACHA', 'store' => 'HR Motor Málaga Almacha', 'date' => '2026-11-25', 'shared' => null],
            ['id' => 'JUAN-SHARED-OWNER', 'store' => 'HR Motor Málaga Santa Bárbara', 'date' => '2026-11-26', 'shared' => 'TEAM-1'],
        ] as $operation) {
            SalesforceOpportunity::query()->create([
                'salesforce_id' => $operation['id'],
                'name' => $operation['id'],
                'stage_name' => 'Cerrada ganada',
                'record_type_name' => 'Venta',
                'owner_id' => '005Qx00000FZT3JIAX',
                'owner_name' => 'Juan Pablo Vasquez',
                'owner_is_active' => true,
                'shared_delivery_id' => $operation['shared'],
                'shared_delivery_name' => $operation['shared'] === null ? null : 'Comercial fixture',
                'delivery_store' => $operation['store'],
                'garantia_total' => 3500.0,
                'financial_commission' => 9000.0,
                'cv_signed' => true,
                'cv_signed_date' => $operation['date'],
            ]);
        }

        $payload = app(CommercialCommissionDashboardService::class)->build('2026-11', false, true, false);
        $santa = collect($payload['delegation_rows'])->firstWhere('delegation_name', 'Málaga Santa Bárbara');
        $almacha = collect($payload['delegation_rows'])->firstWhere('delegation_name', 'Málaga Almacha');
        $norte = collect($payload['delegation_rows'])->firstWhere('delegation_name', 'Norte Test');
        $juanComponent = data_get($santa, 'team_components.005Qx00000FZT3JIAX');
        $reconciliation = collect(data_get($payload, 'diagnostics.store_manager_economic_reconciliation.rows', []))
            ->where('owner_id', '005Qx00000FZT3JIAX');

        $this->assertNotNull($juanComponent);
        $this->assertSame(3, $juanComponent['economic_operations']);
        $this->assertSame(2, $juanComponent['individual_deliveries']);
        $this->assertSame(1, $juanComponent['owner_shared_deliveries']);
        $this->assertSame(27000.0, $juanComponent['financial_commission_base']);
        $this->assertSame(10500.0, $juanComponent['guarantee_total_base']);
        $this->assertSame('economic_attribution_exception', $juanComponent['economic_attribution_status']);
        $this->assertFalse($juanComponent['economic_attribution_pending']);
        $this->assertSame('malaga-santa-barbara', data_get($juanComponent, 'economic_exception.delegation_key'));
        $this->assertFalse($juanComponent['is_roster_verified']);
        $this->assertContains('norte-test', $juanComponent['physical_delivery_store_keys']);
        $this->assertContains('malaga-almacha', $juanComponent['physical_delivery_store_keys']);
        $this->assertContains('malaga-santa-barbara', $juanComponent['physical_delivery_store_keys']);
        $this->assertArrayNotHasKey('005Qx00000FZT3JIAX', $almacha['team_components']);
        $this->assertArrayNotHasKey('005Qx00000FZT3JIAX', $norte['team_components']);
        $this->assertSame(11, $norte['deliveries_count']);
        $this->assertSame(1, $almacha['deliveries_count']);
        $this->assertSame(1, $santa['deliveries_count']);
        $this->assertSame(3, $reconciliation->count());
        $this->assertTrue($reconciliation->every(fn (array $row): bool => $row['status'] === 'economic_attribution_exception'
            && $row['material_pending'] === false
            && data_get($row, 'economic_exception.delegation_key') === 'malaga-santa-barbara'));
        $this->assertSame('salesforce_user_observation', CommercialCommissionRosterMember::query()
            ->where('salesforce_user_id', '005Qx00000FZT3JIAX')
            ->value('source'));
        $this->assertFalse((bool) CommercialCommissionRosterMember::query()
            ->where('salesforce_user_id', '005Qx00000FZT3JIAX')
            ->value('history_verified'));
        $this->assertSame([], $payload['delegation_global_issues']);
    }

    public function test_marian_is_excluded_from_economic_outputs_from_october_while_physical_operations_remain_visible(): void
    {
        CarbonImmutable::setTestNow('2026-11-19 12:00:00');
        StoreManagerCommissionTarget::query()->create([
            'month' => '2026-10',
            'zone' => 'Levante',
            'store_key' => 'paterna',
            'store_name' => 'Paterna',
            'delivery_target' => 1,
            'purchase_target' => 1,
            'source_sha256' => hash('sha256', 'fixture-marian-paterna'),
            'source_label' => 'fixture de baja laboral',
        ]);
        SalesforceUser::query()->create([
            'salesforce_id' => '005Qx00000HnPLGIA3',
            'name' => 'Marian.comunidad Andrei Turdean',
            'profile_name' => 'Compra/Venta',
            'user_delegation' => 'Paterna',
            'is_active' => false,
            'employment_date_evidence_status' => 'approved_missing_value',
        ]);
        CommercialCommissionRosterMember::query()->create([
            'month' => '2026-10',
            'delegation_key' => 'paterna',
            'delegation_name' => 'Paterna',
            'salesforce_user_id' => '005Qx00000HnPLGIA3',
            'member_name' => 'Marian.comunidad Andrei Turdean',
            'coverage_from' => '2026-10-01 00:00:00',
            'coverage_to' => '2026-11-10 00:00:00',
            'source' => 'fixture-unverified-roster',
            'evidence_reference' => 'fixture-marian-unverified',
            'recorded_by' => 'integration-test',
            'history_verified' => false,
        ]);
        SalesforceOpportunity::query()->create([
            'salesforce_id' => 'MARIAN-PHYSICAL-OCTOBER',
            'name' => 'Operación física Marian octubre',
            'stage_name' => 'Cerrada ganada',
            'record_type_name' => 'Venta',
            'owner_id' => '005Qx00000HnPLGIA3',
            'owner_name' => 'Marian.comunidad Andrei Turdean',
            'owner_is_active' => false,
            'delivery_store' => 'Paterna',
            'garantia_total' => 350.0,
            'financial_commission' => 900.0,
            'cv_signed' => true,
            'cv_signed_date' => '2026-10-10',
        ]);
        $reviews = Mockery::mock(CommercialCommissionDelegationReviewsService::class);
        $reviews->shouldReceive('forMonthAndDelegations')->zeroOrMoreTimes()->andReturn([
            'Paterna' => [
                'reviews_count' => 1,
                'average_rating' => 4.2,
                'technical_status' => 'available',
                'fetched_at' => now()->toIso8601String(),
            ],
        ]);
        $this->app->instance(CommercialCommissionDelegationReviewsService::class, $reviews);

        $payload = app(CommercialCommissionDashboardService::class)->build('2026-10', true, true, false);
        $row = collect($payload['delegation_rows'])->firstWhere('delegation_name', 'Paterna');
        $reconciliation = collect(data_get($payload, 'diagnostics.store_manager_economic_reconciliation.rows', []))
            ->firstWhere('owner_id', '005Qx00000HnPLGIA3');

        $this->assertSame(1, $row['deliveries_count']);
        $this->assertArrayNotHasKey('005Qx00000HnPLGIA3', $row['team_components']);
        $this->assertNull(collect($payload['summary_rows'])->firstWhere('commercial_id', '005Qx00000HnPLGIA3'));
        $this->assertSame('owner_not_eligible', $reconciliation['status']);
        $this->assertSame('eligibility_exclusion', data_get($reconciliation, 'economic_exception.type'));
        $this->assertFalse($reconciliation['material_pending']);
    }

    public function test_economic_attribution_exception_without_authorized_destination_remains_pending(): void
    {
        CarbonImmutable::setTestNow('2026-12-19 12:00:00');
        $this->seedStoreManagerFixture();
        $this->moveFixtureToNovember();
        config(['commercial_commissions.salesforce_employment_date_field' => 'CreatedDate']);
        SalesforceUser::query()->create([
            'salesforce_id' => '005Qx00000FZT3JIAX',
            'name' => 'Juan Pablo Vasquez',
            'profile_name' => 'Comerciales Partner Community',
            'user_delegation' => 'HR MOTOR MALAGA SANTA BARBARA',
            'is_active' => true,
            'created_date' => '2026-02-20 09:00:00',
            'employment_date' => '2026-02-20',
            'employment_date_field' => 'CreatedDate',
            'employment_date_source' => 'salesforce.User.CreatedDate',
            'employment_date_evidence_status' => 'approved',
        ]);
        SalesforceOpportunity::query()->create([
            'salesforce_id' => 'JUAN-NO-DESTINATION',
            'name' => 'Operación con destino no autorizado',
            'stage_name' => 'Cerrada ganada',
            'record_type_name' => 'Venta',
            'owner_id' => '005Qx00000FZT3JIAX',
            'owner_name' => 'Juan Pablo Vasquez',
            'owner_is_active' => true,
            'delivery_store' => 'HR Motor Norte Test',
            'garantia_total' => 350.0,
            'financial_commission' => 900.0,
            'cv_signed' => true,
            'cv_signed_date' => '2026-11-15',
        ]);

        $payload = app(CommercialCommissionDashboardService::class)->build('2026-11', false, true, false);
        $row = collect($payload['delegation_rows'])->firstWhere('delegation_name', 'Norte Test');
        $reconciliation = collect(data_get($payload, 'diagnostics.store_manager_economic_reconciliation.rows', []))
            ->firstWhere('operation_id', 'JUAN-NO-DESTINATION');

        $this->assertSame('economic_exception_not_applied', $reconciliation['status']);
        $this->assertTrue($reconciliation['material_pending']);
        $this->assertFalse($reconciliation['economic_exception_authorized']);
        $this->assertStringContainsString('destino', $reconciliation['reason']);
        $this->assertStringContainsString('economic_exception_not_applied', implode(' ', $row['store_manager_economic_issues']));
    }

    public function test_antonio_luis_formador_is_excluded_from_economic_outputs_without_losing_physical_or_october_history(): void
    {
        CarbonImmutable::setTestNow('2026-12-19 12:00:00');
        $this->seedStoreManagerFixture();
        $this->moveFixtureToNovember();
        config(['commercial_commissions.salesforce_employment_date_field' => 'CreatedDate']);

        SalesforceUser::query()->create([
            'salesforce_id' => '005Qx00000CXrufIAD',
            'name' => 'Antonio Luis Domínguez',
            'profile_name' => 'Comerciales Partner Community',
            'user_delegation' => 'Norte Test',
            'is_active' => true,
            'created_date' => '2025-01-01 09:00:00',
            'employment_date' => '2025-01-01',
            'employment_date_field' => 'CreatedDate',
            'employment_date_source' => 'salesforce.User.CreatedDate',
            'employment_date_evidence_status' => 'approved',
        ]);
        CommercialCommissionRosterMember::query()->create([
            'month' => '2026-11',
            'delegation_key' => 'norte-test',
            'delegation_name' => 'Norte Test',
            'salesforce_user_id' => '005Qx00000CXrufIAD',
            'member_name' => 'Antonio Luis Domínguez',
            'coverage_from' => '2026-11-01 00:00:00',
            'coverage_to' => '2026-12-01 00:00:00',
            'source' => 'fixture-verified-roster',
            'evidence_reference' => 'fixture-antonio-roster',
            'recorded_by' => 'integration-test',
            'history_verified' => true,
        ]);
        SalesforceOpportunity::query()->create([
            'salesforce_id' => 'ANTONIO-NOVEMBER-1',
            'name' => 'Operación de formador noviembre',
            'stage_name' => 'Cerrada ganada',
            'record_type_name' => 'Venta',
            'owner_id' => '005Qx00000CXrufIAD',
            'owner_name' => 'Antonio Luis Domínguez',
            'owner_is_active' => true,
            'delivery_store' => 'HR Motor Norte Test',
            'garantia_total' => 3500.0,
            'financial_commission' => 9000.0,
            'cv_signed' => true,
            'cv_signed_date' => '2026-11-15',
        ]);
        SalesforceUser::query()->create([
            'salesforce_id' => 'UNRELATED-FORMADOR',
            'name' => 'Formador no configurado',
            'profile_name' => 'Comerciales Partner Community',
            'user_delegation' => 'Norte Test',
            'is_active' => true,
            'created_date' => '2025-01-01 09:00:00',
            'employment_date' => '2025-01-01',
            'employment_date_field' => 'CreatedDate',
            'employment_date_source' => 'salesforce.User.CreatedDate',
            'employment_date_evidence_status' => 'approved',
        ]);
        CommercialCommissionRosterMember::query()->create([
            'month' => '2026-11',
            'delegation_key' => 'norte-test',
            'delegation_name' => 'Norte Test',
            'salesforce_user_id' => 'UNRELATED-FORMADOR',
            'member_name' => 'Formador no configurado',
            'coverage_from' => '2026-11-01 00:00:00',
            'coverage_to' => '2026-12-01 00:00:00',
            'source' => 'fixture-verified-roster',
            'evidence_reference' => 'fixture-unrelated-formador-roster',
            'recorded_by' => 'integration-test',
            'history_verified' => true,
        ]);
        SalesforceOpportunity::query()->create([
            'salesforce_id' => 'UNRELATED-FORMADOR-NOVEMBER-1',
            'name' => 'Operación de formador no configurado',
            'stage_name' => 'Cerrada ganada',
            'record_type_name' => 'Venta',
            'owner_id' => 'UNRELATED-FORMADOR',
            'owner_name' => 'Formador no configurado',
            'owner_is_active' => true,
            'delivery_store' => 'HR Motor Norte Test',
            'garantia_total' => 3500.0,
            'financial_commission' => 9000.0,
            'cv_signed' => true,
            'cv_signed_date' => '2026-11-16',
        ]);

        $november = app(CommercialCommissionDashboardService::class)->build('2026-11', true, true, false);
        $novemberRow = collect($november['delegation_rows'])->firstWhere('delegation_name', 'Norte Test');
        $novemberReconciliation = collect(data_get($november, 'diagnostics.store_manager_economic_reconciliation.rows', []))
            ->firstWhere('owner_id', '005Qx00000CXrufIAD');

        $this->assertSame(12, $novemberRow['deliveries_count']);
        $this->assertArrayNotHasKey('005Qx00000CXrufIAD', $novemberRow['team_components']);
        $this->assertArrayHasKey('UNRELATED-FORMADOR', $novemberRow['team_components']);
        $this->assertNull(collect($november['summary_rows'])->firstWhere('commercial_id', '005Qx00000CXrufIAD'));
        $this->assertNotNull(collect($november['summary_rows'])->firstWhere('commercial_id', 'UNRELATED-FORMADOR'));
        $this->assertSame('owner_not_eligible', $novemberReconciliation['status']);
        $this->assertSame('eligibility_exclusion', data_get($novemberReconciliation, 'economic_exception.type'));
        $this->assertStringContainsString('Formador', $novemberReconciliation['reason']);
        $this->assertFalse($novemberReconciliation['material_pending']);
        $this->assertStringNotContainsString('Formador', implode(' ', $novemberRow['store_manager_economic_issues']));
        $this->assertSame([], $november['delegation_global_issues']);

        CommercialCommissionRosterMember::query()->create([
            'month' => '2026-10',
            'delegation_key' => 'norte-test',
            'delegation_name' => 'Norte Test',
            'salesforce_user_id' => '005Qx00000CXrufIAD',
            'member_name' => 'Antonio Luis Domínguez',
            'coverage_from' => '2026-10-01 00:00:00',
            'coverage_to' => '2026-11-01 00:00:00',
            'source' => 'fixture-verified-roster',
            'evidence_reference' => 'fixture-antonio-october-roster',
            'recorded_by' => 'integration-test',
            'history_verified' => true,
        ]);
        HrEmploymentDate::query()->create([
            'salesforce_user_id' => '005Qx00000CXrufIAD',
            'corporate_email' => 'antonio@example.test',
            'effective_date' => '2025-01-01',
            'source_label' => 'fixture',
            'source_reference' => 'fixture-antonio-october-hr',
        ]);
        StoreManagerCommissionTarget::query()->where('store_key', 'norte-test')->update(['month' => '2026-10']);
        SalesforceOpportunity::query()->create([
            'salesforce_id' => 'ANTONIO-OCTOBER-1',
            'name' => 'Operación de formador octubre',
            'stage_name' => 'Cerrada ganada',
            'record_type_name' => 'Venta',
            'owner_id' => '005Qx00000CXrufIAD',
            'owner_name' => 'Antonio Luis Domínguez',
            'owner_is_active' => true,
            'delivery_store' => 'HR Motor Norte Test',
            'garantia_total' => 3500.0,
            'financial_commission' => 9000.0,
            'cv_signed' => true,
            'cv_signed_date' => '2026-10-20',
        ]);

        $october = app(CommercialCommissionDashboardService::class)->build('2026-10', true, true, false);
        $this->assertNotNull(collect($october['summary_rows'])->firstWhere('commercial_id', '005Qx00000CXrufIAD'));
        $octoberRow = collect($october['delegation_rows'])->firstWhere('delegation_name', 'Norte Test');
        $this->assertArrayHasKey('005Qx00000CXrufIAD', $octoberRow['team_components']);
    }

    public function test_shared_delivery_between_different_delegations_does_not_enter_the_physical_store_team(): void
    {
        CarbonImmutable::setTestNow('2026-11-19 12:00:00');
        $this->seedStoreManagerFixture();
        SalesforceUser::query()->where('salesforce_id', 'TEAM-2')->update([
            'user_delegation' => 'Bilbao',
        ]);
        SalesforceOpportunity::query()->create([
            'salesforce_id' => 'DELIVERY-SHARED-CROSS-DELEGATION',
            'name' => 'Entrega compartida entre delegaciones',
            'stage_name' => 'Cerrada ganada',
            'record_type_name' => 'Venta',
            'owner_id' => 'TEAM-1',
            'owner_name' => 'Comercial fixture',
            'owner_is_active' => true,
            'shared_delivery_id' => 'TEAM-2',
            'shared_delivery_name' => 'Comercial compartido',
            'delivery_store' => 'HR Motor Norte Test',
            'garantia_total' => 350.0,
            'financial_commission' => 900.0,
            'cv_signed' => true,
            'cv_signed_date' => '2026-10-29',
        ]);

        $payload = app(CommercialCommissionDashboardService::class)->build('2026-10', false, true, false);
        $row = collect($payload['delegation_rows'])->firstWhere('delegation_name', 'Norte Test');

        $this->assertSame(11, $row['deliveries_count']);
        $this->assertSame(10, $row['individual_deliveries_count']);
        $this->assertSame(1, $row['shared_deliveries_count']);
        $this->assertSame('calculated', $row['store_manager_display_status_code']);
        $this->assertSame('Calculada', $row['store_manager_display_status_label']);
        $this->assertArrayNotHasKey('TEAM-2', $row['team_components']);
        $this->assertSame(1, $row['team_external_participant_count']);
        $this->assertSame('external_participant', data_get($row, 'team_external_participants.TEAM-2.classification'));
        $this->assertSame(0, $row['team_unresolved_participant_count']);
        $this->assertStringNotContainsString('TEAM-2', implode(' ', $row['store_manager_issues']));
        $this->assertSame(9900.0, data_get($row, 'team_components.TEAM-1.financial_commission_base'));
        $this->assertSame(3850.0, data_get($row, 'team_components.TEAM-1.guarantee_total_base'));
        $this->assertSame(657.5, $row['total_commission']);
    }

    public function test_external_shared_owner_is_not_added_to_the_physical_team_or_blocked_by_interdelegation_distribution(): void
    {
        CarbonImmutable::setTestNow('2026-11-19 12:00:00');
        $this->seedStoreManagerFixture();
        SalesforceUser::query()->create([
            'salesforce_id' => 'EXTERNAL-OWNER',
            'name' => 'Propietario externo',
            'user_delegation' => 'Bilbao',
            'is_active' => true,
            'employment_date_evidence_status' => 'approved_missing_value',
        ]);
        SalesforceOpportunity::query()->create([
            'salesforce_id' => 'DELIVERY-SHARED-EXTERNAL-OWNER',
            'name' => 'Compartida con propietario externo',
            'stage_name' => 'Cerrada ganada',
            'record_type_name' => 'Venta',
            'owner_id' => 'EXTERNAL-OWNER',
            'owner_name' => 'Propietario externo',
            'owner_is_active' => true,
            'shared_delivery_id' => 'TEAM-1',
            'shared_delivery_name' => 'Comercial fixture',
            'delivery_store' => 'HR Motor Norte Test',
            'garantia_total' => 3500.0,
            'financial_commission' => 9000.0,
            'cv_signed' => true,
            'cv_signed_date' => '2026-10-29',
        ]);

        $payload = app(CommercialCommissionDashboardService::class)->build('2026-10', false, true, false);
        $row = collect($payload['delegation_rows'])->firstWhere('delegation_name', 'Norte Test');
        $participant = data_get($row, 'team_external_participants.EXTERNAL-OWNER');

        $this->assertArrayNotHasKey('EXTERNAL-OWNER', $row['team_components']);
        $this->assertSame('owner', $participant['economic_role']);
        $this->assertSame(1, $participant['owner_shared_deliveries']);
        $this->assertNull($participant['pending_decision']);
        $this->assertSame(0.0, $participant['penalty_applied']);
        $this->assertStringNotContainsString('reparto interdelegación', implode(' ', $row['store_manager_economic_issues']));
        $this->assertNotNull($row['total_commission']);
    }

    public function test_shared_owner_financing_and_guarantee_follow_the_economic_team_when_physical_store_differs(): void
    {
        CarbonImmutable::setTestNow('2026-11-19 12:00:00');
        $this->seedStoreManagerFixture();
        $this->addSecondRosterMember();
        StoreManagerCommissionTarget::query()->create([
            'month' => '2026-10',
            'zone' => 'Norte',
            'store_key' => 'bilbao-test',
            'store_name' => 'Bilbao Test',
            'delivery_target' => 1,
            'purchase_target' => 1,
            'source_sha256' => hash('sha256', 'fixture-bilbao-cross-store'),
            'source_label' => 'fixture de entrega compartida interdelegación',
        ]);
        SalesforceOpportunity::query()->create([
            'salesforce_id' => 'DELIVERY-SHARED-OWNER-OTHER-STORE',
            'name' => 'Compartida propia entregada en otra tienda',
            'stage_name' => 'Cerrada ganada',
            'record_type_name' => 'Venta',
            'owner_id' => 'TEAM-1',
            'owner_name' => 'Comercial fixture',
            'owner_is_active' => true,
            'shared_delivery_id' => 'TEAM-2',
            'shared_delivery_name' => 'Comercial compartido',
            'delivery_store' => 'Bilbao Test',
            'garantia_total' => 350.0,
            'financial_commission' => 900.0,
            'cv_signed' => true,
            'cv_signed_date' => '2026-10-29',
        ]);

        $payload = app(CommercialCommissionDashboardService::class)->build('2026-10', false, true, false);
        $norte = collect($payload['delegation_rows'])->firstWhere('delegation_name', 'Norte Test');
        $bilbao = collect($payload['delegation_rows'])->firstWhere('delegation_name', 'Bilbao Test');

        $this->assertSame(10, $norte['individual_deliveries_count']);
        $this->assertSame(11, data_get($norte, 'team_components.TEAM-1.economic_operations'));
        $this->assertSame(1, data_get($norte, 'team_components.TEAM-1.owner_shared_deliveries'));
        $this->assertSame(9900.0, data_get($norte, 'team_components.TEAM-1.financial_commission_base'));
        $this->assertSame(3850.0, data_get($norte, 'team_components.TEAM-1.guarantee_total_base'));
        $this->assertSame(0.0, data_get($norte, 'team_components.TEAM-1.penalty'));
        $this->assertSame('economic_team_attributed', data_get($norte, 'team_components.TEAM-1.economic_attribution_status'));
        $this->assertFalse(data_get($norte, 'team_components.TEAM-1.economic_attribution_pending'));
        $this->assertSame(1, $bilbao['shared_deliveries_count']);
        $this->assertStringNotContainsString('reparto interdelegación', implode(' ', $bilbao['store_manager_economic_issues']));
    }

    public function test_owner_with_nine_individual_and_two_shared_deliveries_reaches_financial_kpis_without_individual_delivery_credit(): void
    {
        CarbonImmutable::setTestNow('2026-10-19 12:00:00');
        $this->seedStoreManagerFixture();
        $this->addSecondRosterMember();
        StoreManagerCommissionTarget::query()->create([
            'month' => '2026-10',
            'zone' => 'Norte',
            'store_key' => 'bilbao-test',
            'store_name' => 'Bilbao Test',
            'delivery_target' => 1,
            'purchase_target' => 1,
            'source_sha256' => hash('sha256', 'fixture-bilbao-novice-owner'),
            'source_label' => 'fixture de nueve individuales y dos compartidas',
        ]);
        SalesforceOpportunity::query()->where('salesforce_id', 'DELIVERY-10')->delete();

        foreach (range(1, 2) as $index) {
            SalesforceOpportunity::query()->create([
                'salesforce_id' => 'SHARED-OWNER-TEST-'.$index,
                'name' => 'Compartida propia '.$index,
                'stage_name' => 'Cerrada ganada',
                'record_type_name' => 'Venta',
                'owner_id' => 'TEAM-1',
                'owner_name' => 'Comercial fixture',
                'owner_is_active' => true,
                'shared_delivery_id' => 'TEAM-2',
                'shared_delivery_name' => 'Comercial compartido',
                'delivery_store' => 'Bilbao Test',
                'garantia_total' => 350.0,
                'financial_commission' => 900.0,
                'cv_signed' => true,
                'cv_signed_date' => '2026-10-29',
            ]);
        }

        $payload = app(CommercialCommissionDashboardService::class)->build('2026-10', false, true, false);
        $norte = collect($payload['delegation_rows'])->firstWhere('delegation_name', 'Norte Test');

        $this->assertSame(9, $norte['deliveries_count']);
        $this->assertSame(9, $norte['individual_deliveries_count']);
        $this->assertSame(9, data_get($norte, 'team_components.TEAM-1.individual_deliveries'));
        $this->assertSame(11, data_get($norte, 'team_components.TEAM-1.owner_total_deliveries'));
        $this->assertSame(9, data_get($norte, 'team_components.TEAM-1.computable_individual_deliveries'));
        $this->assertSame(2, data_get($norte, 'team_components.TEAM-1.own_shared_deliveries'));
        $this->assertSame(2, data_get($norte, 'team_components.TEAM-1.owner_shared_deliveries'));
        $this->assertSame(11, data_get($norte, 'team_components.TEAM-1.economic_operations'));
        $this->assertSame(9900.0, data_get($norte, 'team_components.TEAM-1.financial_commission_base'));
        $this->assertSame(3850.0, data_get($norte, 'team_components.TEAM-1.guarantee_total_base'));
        $this->assertSame(0.0, data_get($norte, 'team_components.TEAM-1.penalty'));
        $this->assertSame('fulfilled', data_get($norte, 'team_components.TEAM-1.penalty_kpi_status.financing'));
        $this->assertSame('fulfilled', data_get($norte, 'team_components.TEAM-1.penalty_kpi_status.guarantee'));
        $this->assertSame('failed', data_get($norte, 'team_components.TEAM-1.penalty_kpi_status.individual_deliveries'));
    }

    public function test_november_owner_shared_deliveries_are_computable_for_the_owner_without_crediting_the_secondary(): void
    {
        CarbonImmutable::setTestNow('2026-12-19 12:00:00');
        $this->seedStoreManagerFixture();
        $this->moveFixtureToNovember();
        $this->addSecondRosterMember();
        CommercialCommissionRosterMember::query()->where('salesforce_user_id', 'TEAM-2')->update([
            'month' => '2026-11',
            'coverage_from' => '2026-11-01 00:00:00',
            'coverage_to' => '2026-12-01 00:00:00',
        ]);

        foreach (range(1, 7) as $index) {
            SalesforceOpportunity::query()->create([
                'salesforce_id' => 'NOV-SHARED-OWNER-'.$index,
                'name' => 'Entrega propia compartida '.$index,
                'stage_name' => 'Cerrada ganada',
                'record_type_name' => 'Venta',
                'owner_id' => 'TEAM-1',
                'owner_name' => 'Comercial fixture',
                'owner_is_active' => true,
                'shared_delivery_id' => 'TEAM-2',
                'shared_delivery_name' => 'Comercial compartido',
                'delivery_store' => 'HR Motor Norte Test',
                'garantia_total' => 350.0,
                'financial_commission' => 900.0,
                'cv_signed' => true,
                'cv_signed_date' => '2026-11-10',
            ]);
        }

        $payload = app(CommercialCommissionDashboardService::class)->build('2026-11', false, true, false);
        $row = collect($payload['delegation_rows'])->firstWhere('delegation_name', 'Norte Test');
        $owner = data_get($row, 'team_components.TEAM-1');
        $secondary = data_get($row, 'team_components.TEAM-2');

        $this->assertSame(17, $row['deliveries_count']);
        $this->assertSame(10, $row['individual_deliveries_count']);
        $this->assertSame(7, $row['shared_deliveries_count']);
        $this->assertSame(10, $owner['own_non_shared_deliveries']);
        $this->assertSame(7, $owner['own_shared_deliveries']);
        $this->assertSame(17, $owner['owner_total_deliveries']);
        $this->assertSame(17, $owner['computable_individual_deliveries']);
        $this->assertSame(17, $owner['monthly_computable_deliveries']);
        $this->assertSame(300.0, $owner['delivery_incentive']);
        $this->assertSame('fulfilled', $owner['penalty_kpi_status']['individual_deliveries']);
        $this->assertTrue($owner['owner_shared_delivery_credit_enabled']);
        $this->assertFalse($owner['shared_deliveries_excluded_from_individual_counter']);
        $this->assertSame(0, $secondary['computable_individual_deliveries']);
        $this->assertSame(0.0, $secondary['delivery_incentive']);
    }

    public function test_november_shared_owner_deliveries_can_complete_the_eleven_delivery_kpi(): void
    {
        CarbonImmutable::setTestNow('2026-12-19 12:00:00');
        $this->seedStoreManagerFixture();
        $this->moveFixtureToNovember();
        $this->addSecondRosterMember();
        CommercialCommissionRosterMember::query()->where('salesforce_user_id', 'TEAM-2')->update([
            'month' => '2026-11',
            'coverage_from' => '2026-11-01 00:00:00',
            'coverage_to' => '2026-12-01 00:00:00',
        ]);
        SalesforceOpportunity::query()->whereIn('salesforce_id', ['DELIVERY-9', 'DELIVERY-10'])->delete();

        foreach (range(1, 3) as $index) {
            SalesforceOpportunity::query()->create([
                'salesforce_id' => 'NOV-SHARED-KPI-'.$index,
                'name' => 'Entrega compartida KPI '.$index,
                'stage_name' => 'Cerrada ganada',
                'record_type_name' => 'Venta',
                'owner_id' => 'TEAM-1',
                'owner_name' => 'Comercial fixture',
                'owner_is_active' => true,
                'shared_delivery_id' => 'TEAM-2',
                'shared_delivery_name' => 'Comercial compartido',
                'delivery_store' => 'HR Motor Norte Test',
                'garantia_total' => 350.0,
                'financial_commission' => 900.0,
                'cv_signed' => true,
                'cv_signed_date' => '2026-11-10',
            ]);
        }

        $payload = app(CommercialCommissionDashboardService::class)->build('2026-11', false, true, false);
        $row = collect($payload['delegation_rows'])->firstWhere('delegation_name', 'Norte Test');
        $owner = data_get($row, 'team_components.TEAM-1');

        $this->assertSame(11, $row['deliveries_count']);
        $this->assertSame(8, $row['individual_deliveries_count']);
        $this->assertSame(3, $row['shared_deliveries_count']);
        $this->assertSame(8, $owner['own_non_shared_deliveries']);
        $this->assertSame(3, $owner['own_shared_deliveries']);
        $this->assertSame(11, $owner['computable_individual_deliveries']);
        $this->assertSame(120.0, $owner['delivery_incentive']);
        $this->assertSame('fulfilled', $owner['penalty_kpi_status']['individual_deliveries']);
        $this->assertSame(0.0, $owner['penalty']);
        $this->assertSame(0, data_get($row, 'team_components.TEAM-2.computable_individual_deliveries'));
    }

    public function test_a_coruna_keeps_zero_operational_total_with_two_external_shared_participants(): void
    {
        CarbonImmutable::setTestNow('2026-11-19 12:00:00');
        StoreManagerCommissionTarget::query()->create([
            'month' => '2026-11',
            'zone' => 'Norte',
            'store_key' => 'a-coruna',
            'store_name' => 'A Coruña',
            'delivery_target' => 1,
            'purchase_target' => 1,
            'source_sha256' => hash('sha256', 'fixture-a-coruna'),
            'source_label' => 'fixture de aceptación',
        ]);
        SalesforceUser::query()->create([
            'salesforce_id' => 'A-CORUNA-OWNER',
            'name' => 'Responsable A Coruña',
            'user_delegation' => 'A Coruña',
            'is_active' => true,
            'commission_appraiser' => true,
            'employment_date_evidence_status' => 'approved_missing_value',
        ]);
        SalesforceUser::query()->create([
            'salesforce_id' => 'EXTERNAL-BILBAO',
            'name' => 'Comercial Bilbao',
            'user_delegation' => 'Bilbao',
            'is_active' => true,
            'employment_date_evidence_status' => 'approved_missing_value',
        ]);
        SalesforceUser::query()->create([
            'salesforce_id' => 'EXTERNAL-SEVILLA',
            'name' => 'Comercial Sevilla',
            'user_delegation' => 'Sevilla',
            'is_active' => true,
            'employment_date_evidence_status' => 'approved_missing_value',
        ]);
        SalesforceDelegationManagerHistory::query()->create([
            'source_key' => 'fixture-a-coruna-manager',
            'delegation_salesforce_id' => 'STORE-A-CORUNA',
            'delegation_name' => 'A Coruña',
            'delegation_key' => 'a-coruna',
            'manager_salesforce_user_id' => 'A-CORUNA-OWNER',
            'manager_name' => 'Responsable A Coruña',
            'effective_at' => '2026-11-01 00:00:00',
            'coverage_from' => '2026-11-01 00:00:00',
            'coverage_to' => '2026-12-01 00:00:00',
            'observed_at' => '2026-11-30 23:59:00',
            'source' => 'fixture',
            'history_verified' => true,
        ]);
        CommercialCommissionRosterMember::query()->create([
            'month' => '2026-11',
            'delegation_key' => 'a-coruna',
            'delegation_name' => 'A Coruña',
            'salesforce_user_id' => 'A-CORUNA-OWNER',
            'member_name' => 'Responsable A Coruña',
            'coverage_from' => '2026-11-01 00:00:00',
            'coverage_to' => '2026-12-01 00:00:00',
            'source' => 'fixture',
            'evidence_reference' => 'fixture-a-coruna-roster',
            'recorded_by' => 'integration-test',
            'history_verified' => true,
        ]);
        foreach ([['EXTERNAL-BILBAO', 'Comercial Bilbao'], ['EXTERNAL-SEVILLA', 'Comercial Sevilla']] as [$userId, $name]) {
            SalesforceOpportunity::query()->create([
                'salesforce_id' => 'DELIVERY-A-CORUNA-'.$userId,
                'name' => 'Entrega compartida externa '.$name,
                'stage_name' => 'Cerrada ganada',
                'record_type_name' => 'Venta',
                'owner_id' => 'A-CORUNA-OWNER',
                'owner_name' => 'Responsable A Coruña',
                'owner_is_active' => true,
                'shared_delivery_id' => $userId,
                'shared_delivery_name' => $name,
                'delivery_store' => 'A Coruña',
                'garantia_total' => 350.0,
                'financial_commission' => 900.0,
                'cv_signed' => true,
                'cv_signed_date' => '2026-11-29',
            ]);
        }
        $reviews = Mockery::mock(CommercialCommissionDelegationReviewsService::class);
        $reviews->shouldReceive('forMonthAndDelegations')->zeroOrMoreTimes()->andReturn([
            'A Coruña' => [
                'reviews_count' => 0,
                'average_rating' => null,
                'technical_status' => 'available',
                'fetched_at' => now()->toIso8601String(),
            ],
        ]);
        $this->app->instance(CommercialCommissionDelegationReviewsService::class, $reviews);

        $payload = app(CommercialCommissionDashboardService::class)->build('2026-11', false, true, false);
        $row = collect($payload['delegation_rows'])->firstWhere('delegation_name', 'A Coruña');

        $this->assertSame(2, $row['deliveries_count']);
        $this->assertSame(0, $row['individual_deliveries_count']);
        $this->assertSame(2, $row['team_external_participant_count']);
        $this->assertSame(0, $row['team_unresolved_participant_count']);
        $this->assertSame(0.0, $row['store_manager_operational_total']);
        $this->assertSame(0.0, $row['total_commission']);
        $this->assertSame(0.0, data_get($row, 'team_components.A-CORUNA-OWNER.subtotal'));
        $this->assertSame(0.0, data_get($row, 'team_components.A-CORUNA-OWNER.penalty'));
    }

    public function test_badajoz_remote_review_error_uses_the_authorized_neutral_closed_delegation_exception(): void
    {
        CarbonImmutable::setTestNow('2026-12-19 12:00:00');
        $this->seedBadajozStoreManagerFixture();
        $reviews = Mockery::mock(CommercialCommissionDelegationReviewsService::class);
        $reviews->shouldReceive('forMonthAndDelegations')->zeroOrMoreTimes()->andReturn([
            'Badajoz' => [
                'reviews_count' => null,
                'average_rating' => null,
                'technical_status' => 'remote_error',
                'technical_reason' => 'remote_http_error',
                'mapping_location' => 'HR Motor || Badajoz',
                'remote_status' => 404,
                'fetched_at' => null,
            ],
        ]);
        $this->app->instance(CommercialCommissionDelegationReviewsService::class, $reviews);

        $payload = app(CommercialCommissionDashboardService::class)->build('2026-11', false, true, false);
        $row = collect($payload['delegation_rows'])->firstWhere('delegation_name', 'Badajoz');

        $this->assertSame('calculated', $row['store_manager_status']);
        $this->assertSame('remote_error', $row['reviews_technical_status']);
        $this->assertSame('remote_http_error', $row['reviews_technical_reason']);
        $this->assertSame(404, $row['reviews_remote_status']);
        $this->assertSame('not_applicable', $row['reviews_economic_status']);
        $this->assertTrue($row['reviews_exception_applied']);
        $this->assertSame('closed_delegation', $row['reviews_exception_code']);
        $this->assertSame('No aplicable — delegación cerrada', $row['reviews_exception_label']);
        $this->assertSame(0.0, $row['store_reviews_adjustment']);
        $this->assertNull($row['reviews_count']);
        $this->assertStringNotContainsString('Reseñas de tienda pendientes', implode(' ', $row['store_manager_issues']));
        $this->assertNotNull($row['total_commission']);
    }

    public function test_badajoz_valid_reviews_keep_the_normal_economic_formula(): void
    {
        CarbonImmutable::setTestNow('2026-12-19 12:00:00');
        $this->seedBadajozStoreManagerFixture();
        $reviews = Mockery::mock(CommercialCommissionDelegationReviewsService::class);
        $reviews->shouldReceive('forMonthAndDelegations')->zeroOrMoreTimes()->andReturn([
            'Badajoz' => [
                'reviews_count' => 0,
                'average_rating' => null,
                'technical_status' => 'available',
                'technical_reason' => 'valid_zero_or_nonzero_response',
                'mapping_location' => 'HR Motor || Badajoz',
                'remote_status' => 200,
                'fetched_at' => now()->toIso8601String(),
            ],
        ]);
        $this->app->instance(CommercialCommissionDelegationReviewsService::class, $reviews);

        $payload = app(CommercialCommissionDashboardService::class)->build('2026-11', false, true, false);
        $row = collect($payload['delegation_rows'])->firstWhere('delegation_name', 'Badajoz');

        $this->assertSame('calculated', $row['store_manager_status']);
        $this->assertSame('available', $row['reviews_technical_status']);
        $this->assertSame('available', $row['reviews_economic_status']);
        $this->assertFalse($row['reviews_exception_applied']);
        $this->assertSame(-150.0, $row['store_reviews_adjustment']);
        $this->assertNull($row['reviews_exception_label']);
    }

    #[DataProvider('unresolvedSharedParticipantDelegations')]
    public function test_shared_delivery_with_unknown_or_ambiguous_delegation_is_not_external(
        ?string $delegation,
    ): void {
        CarbonImmutable::setTestNow('2026-11-19 12:00:00');
        $this->seedStoreManagerFixture();
        SalesforceUser::query()->where('salesforce_id', 'TEAM-2')->update([
            'user_delegation' => $delegation,
        ]);
        SalesforceOpportunity::query()->create([
            'salesforce_id' => 'DELIVERY-SHARED-UNKNOWN-MEMBERSHIP',
            'name' => 'Entrega compartida sin adscripción resoluble',
            'stage_name' => 'Cerrada ganada',
            'record_type_name' => 'Venta',
            'owner_id' => 'TEAM-1',
            'owner_name' => 'Comercial fixture',
            'owner_is_active' => true,
            'shared_delivery_id' => 'TEAM-2',
            'shared_delivery_name' => 'Comercial sin adscripción',
            'delivery_store' => 'HR Motor Norte Test',
            'garantia_total' => 350.0,
            'financial_commission' => 900.0,
            'cv_signed' => true,
            'cv_signed_date' => '2026-10-29',
        ]);

        $payload = app(CommercialCommissionDashboardService::class)->build('2026-10', false, true, false);
        $row = collect($payload['delegation_rows'])->firstWhere('delegation_name', 'Norte Test');

        $this->assertArrayNotHasKey('TEAM-2', $row['team_components']);
        $this->assertSame(0, $row['team_external_participant_count']);
        $this->assertSame(1, $row['team_unresolved_participant_count']);
        $this->assertSame('membership_unknown', data_get($row, 'team_unresolved_participants.TEAM-2.classification'));
        $this->assertSame(0.0, data_get($row, 'team_unresolved_participants.TEAM-2.penalty_applied'));
        $this->assertStringContainsString('participante compartido TEAM-2', implode(' ', $row['store_manager_uncertainty_issues']));
    }

    public static function unresolvedSharedParticipantDelegations(): array
    {
        return [
            'null' => [null],
            'empty' => [''],
            'unknown' => ['Delegación desconocida'],
            'ambiguous' => ['Delegación ambigua'],
        ];
    }

    public function test_provisional_roster_interval_does_not_become_verified_from_another_interval(): void
    {
        CarbonImmutable::setTestNow('2026-11-19 12:00:00');
        $this->seedStoreManagerFixture();
        CommercialCommissionRosterMember::query()
            ->where('salesforce_user_id', 'TEAM-1')
            ->update(['coverage_to' => '2026-10-15 00:00:00']);
        CommercialCommissionRosterMember::query()->create([
            'month' => '2026-10',
            'delegation_key' => 'norte-test',
            'delegation_name' => 'Norte Test',
            'salesforce_user_id' => 'TEAM-1',
            'member_name' => 'Comercial fixture',
            'coverage_from' => '2026-10-15 00:00:00',
            'coverage_to' => '2026-11-01 00:00:00',
            'source' => 'salesforce_observation',
            'evidence_reference' => 'fixture-roster-provisional-tail',
            'recorded_by' => 'integration-test',
            'history_verified' => false,
        ]);

        $payload = app(CommercialCommissionDashboardService::class)->build('2026-10', false, true, false);
        $row = collect($payload['delegation_rows'])->firstWhere('delegation_name', 'Norte Test');

        $this->assertSame('pending', $row['team_roster_status']);
        $this->assertSame('provisional', data_get($row, 'team_components.TEAM-1.assignment_status'));
        $this->assertFalse(data_get($row, 'team_components.TEAM-1.is_roster_verified'));
        $this->assertNotNull($row['store_manager_operational_total']);
        $this->assertNull($row['total_commission']);
        $this->assertStringContainsString('cobertura histórica verificada continua', implode(' ', $row['store_manager_certification_issues']));
    }

    public function test_provisional_component_keeps_observed_deliveries_diagnostic_but_displays_effective_calculated_deliveries(): void
    {
        CarbonImmutable::setTestNow('2026-11-19 12:00:00');
        $this->seedStoreManagerFixture();
        CommercialCommissionRosterMember::query()
            ->where('salesforce_user_id', 'TEAM-1')
            ->update(['coverage_to' => '2026-10-05 00:00:00']);
        CommercialCommissionRosterMember::query()->create([
            'month' => '2026-10',
            'delegation_key' => 'norte-test',
            'delegation_name' => 'Norte Test',
            'salesforce_user_id' => 'TEAM-1',
            'member_name' => 'Comercial fixture',
            'coverage_from' => '2026-10-15 00:00:00',
            'coverage_to' => '2026-11-01 00:00:00',
            'source' => 'salesforce_observation',
            'evidence_reference' => 'fixture-roster-provisional-gap',
            'recorded_by' => 'integration-test',
            'history_verified' => false,
        ]);

        $payload = app(CommercialCommissionDashboardService::class)->build('2026-10', false, true, false);
        $component = data_get(
            collect($payload['delegation_rows'])->firstWhere('delegation_name', 'Norte Test'),
            'team_components.TEAM-1',
        );

        $this->assertSame(10, $component['observed_individual_deliveries']);
        $this->assertSame(0, $component['individual_deliveries']);
        $this->assertSame(10, $component['monthly_individual_deliveries']);
    }

    public function test_first_three_natural_months_zero_penalty_does_not_require_financing_or_guarantees(): void
    {
        CarbonImmutable::setTestNow('2026-12-19 12:00:00');
        $this->seedStoreManagerFixture();
        $this->moveFixtureToNovember();
        config(['commercial_commissions.salesforce_employment_date_field' => 'CreatedDate']);
        SalesforceUser::query()->where('salesforce_id', 'TEAM-1')->update([
            'employment_date' => '2026-09-01',
            'employment_date_field' => 'CreatedDate',
            'employment_date_source' => 'salesforce.User.CreatedDate',
            'employment_date_evidence_status' => 'approved',
        ]);
        SalesforceOpportunity::query()->where('owner_id', 'TEAM-1')->update([
            'financial_commission' => null,
            'garantia_total' => null,
        ]);

        $payload = app(CommercialCommissionDashboardService::class)->build('2026-11', false, true, false);
        $row = collect($payload['delegation_rows'])->firstWhere('delegation_name', 'Norte Test');

        $this->assertSame(0.0, data_get($row, 'team_components.TEAM-1.penalty'));
        $this->assertSame('calculated', data_get($row, 'team_components.TEAM-1.penalty_status'));
        $this->assertNull(data_get($row, 'team_components.TEAM-1.subtotal'));
        $this->assertSame('partial', $row['store_manager_operational_status']);
        $this->assertStringContainsString('Comisión financiera pendiente', implode(' ', $row['store_manager_economic_issues']));
    }

    public function test_known_minimum_failure_does_not_penalize_when_deliveries_are_fulfilled_and_another_minimum_is_missing(): void
    {
        CarbonImmutable::setTestNow('2026-12-19 12:00:00');
        $this->seedStoreManagerFixture();
        $this->moveFixtureToNovember();
        config(['commercial_commissions.salesforce_employment_date_field' => 'CreatedDate']);
        SalesforceUser::query()->where('salesforce_id', 'TEAM-1')->update([
            'employment_date' => '2026-07-01',
            'employment_date_field' => 'CreatedDate',
            'employment_date_source' => 'salesforce.User.CreatedDate',
            'employment_date_evidence_status' => 'approved',
        ]);
        SalesforceOpportunity::query()->where('owner_id', 'TEAM-1')->update([
            'financial_commission' => 0.0,
            'garantia_total' => null,
        ]);

        $payload = app(CommercialCommissionDashboardService::class)->build('2026-11', false, true, false);
        $row = collect($payload['delegation_rows'])->firstWhere('delegation_name', 'Norte Test');

        $this->assertSame(0.0, data_get($row, 'team_components.TEAM-1.penalty'));
        $this->assertSame('calculated', data_get($row, 'team_components.TEAM-1.penalty_status'));
        $this->assertNull(data_get($row, 'team_components.TEAM-1.subtotal'));
        $this->assertSame('field_not_retrieved', data_get($row, 'team_components.TEAM-1.guarantee_data_status'));
        $this->assertStringContainsString('Garantías pendientes', implode(' ', $row['store_manager_economic_issues']));
    }

    public function test_salesforce_null_guarantee_is_a_valid_zero_for_store_manager_commissions(): void
    {
        CarbonImmutable::setTestNow('2026-11-19 12:00:00');
        $this->seedStoreManagerFixture();
        SalesforceOpportunity::query()->where('owner_id', 'TEAM-1')->update([
            'garantia_total' => null,
            'raw_payload' => ['Garant_a_Total__c' => null],
        ]);

        $payload = app(CommercialCommissionDashboardService::class)->build('2026-10', false, true, false);
        $row = collect($payload['delegation_rows'])->firstWhere('delegation_name', 'Norte Test');

        $this->assertSame('salesforce_null', data_get($row, 'team_components.TEAM-1.guarantee_data_status'));
        $this->assertSame('salesforce_null', data_get($row, 'store_manager_economic_data_diagnostics.TEAM-1.guarantee_total.status'));
        $this->assertSame(0.0, data_get($row, 'team_components.TEAM-1.guarantee'));
        $this->assertSame(220.0, data_get($row, 'team_components.TEAM-1.subtotal'));
        $this->assertSame('calculated', $row['store_manager_status']);
        $this->assertSame(570.0, $row['total_commission']);
        $this->assertStringNotContainsString('Garantías pendientes', implode(' ', $row['store_manager_economic_issues']));
    }

    public function test_real_zero_guarantee_has_the_same_store_manager_economic_value(): void
    {
        CarbonImmutable::setTestNow('2026-11-19 12:00:00');
        $this->seedStoreManagerFixture();
        SalesforceOpportunity::query()->where('owner_id', 'TEAM-1')->update([
            'garantia_total' => 0.0,
            'raw_payload' => ['Garant_a_Total__c' => 0.0],
        ]);

        $payload = app(CommercialCommissionDashboardService::class)->build('2026-10', false, true, false);
        $row = collect($payload['delegation_rows'])->firstWhere('delegation_name', 'Norte Test');

        $this->assertSame('available_zero', data_get($row, 'team_components.TEAM-1.guarantee_data_status'));
        $this->assertSame(0.0, data_get($row, 'team_components.TEAM-1.guarantee'));
        $this->assertSame(220.0, data_get($row, 'team_components.TEAM-1.subtotal'));
        $this->assertSame(570.0, $row['total_commission']);
    }

    public function test_roster_member_without_deliveries_remains_in_the_team_breakdown(): void
    {
        CarbonImmutable::setTestNow('2026-11-19 12:00:00');
        $this->seedStoreManagerFixture();
        CommercialCommissionRosterMember::query()->create([
            'month' => '2026-10',
            'delegation_key' => 'norte-test',
            'delegation_name' => 'Norte Test',
            'salesforce_user_id' => 'TEAM-2',
            'member_name' => 'Comercial compartido',
            'coverage_from' => '2026-10-01 00:00:00',
            'coverage_to' => '2026-11-01 00:00:00',
            'source' => 'fixture',
            'evidence_reference' => 'fixture-roster-no-deliveries',
            'recorded_by' => 'integration-test',
            'history_verified' => true,
        ]);
        HrEmploymentDate::query()->create([
            'salesforce_user_id' => 'TEAM-2',
            'corporate_email' => 'fixture-two@example.test',
            'effective_date' => '2026-01-01',
            'source_label' => 'fixture',
            'source_reference' => 'fixture-hr-two',
        ]);

        $payload = app(CommercialCommissionDashboardService::class)->build('2026-10', false, true, false);
        $row = collect($payload['delegation_rows'])->firstWhere('delegation_name', 'Norte Test');

        $this->assertArrayHasKey('TEAM-2', $row['team_components']);
        $this->assertSame(0, data_get($row, 'team_components.TEAM-2.deliveries'));
        $this->assertSame(-100.0, data_get($row, 'team_components.TEAM-2.subtotal'));
        $this->assertSame(530.0, $row['total_commission']);
    }

    public function test_shared_delivery_is_attributed_to_the_secondary_roster_member_without_losing_the_primary(): void
    {
        CarbonImmutable::setTestNow('2026-11-19 12:00:00');
        $this->seedStoreManagerFixture();
        SalesforceOpportunity::query()->where('owner_id', 'TEAM-1')->update([
            'financial_commission' => 0.0,
            'garantia_total' => 0.0,
        ]);
        CommercialCommissionRosterMember::query()->create([
            'month' => '2026-10',
            'delegation_key' => 'norte-test',
            'delegation_name' => 'Norte Test',
            'salesforce_user_id' => 'TEAM-2',
            'member_name' => 'Comercial compartido',
            'coverage_from' => '2026-10-01 00:00:00',
            'coverage_to' => '2026-11-01 00:00:00',
            'source' => 'fixture',
            'evidence_reference' => 'fixture-roster-shared',
            'recorded_by' => 'integration-test',
            'history_verified' => true,
        ]);
        HrEmploymentDate::query()->create([
            'salesforce_user_id' => 'TEAM-2',
            'corporate_email' => 'fixture-shared@example.test',
            'effective_date' => '2026-01-01',
            'source_label' => 'fixture',
            'source_reference' => 'fixture-hr-shared',
        ]);
        SalesforceOpportunity::query()->create([
            'salesforce_id' => 'DELIVERY-SHARED',
            'name' => 'Entrega compartida',
            'stage_name' => 'Cerrada ganada',
            'record_type_name' => 'Venta',
            'owner_id' => 'TEAM-1',
            'owner_name' => 'Comercial fixture',
            'owner_is_active' => true,
            'shared_delivery_id' => 'TEAM-2',
            'shared_delivery_name' => 'Comercial compartido',
            'delivery_store' => 'HR Motor Norte Test',
            'garantia_total' => 3500.0,
            'financial_commission' => 9000.0,
            'cv_signed' => true,
            'cv_signed_date' => '2026-10-29',
        ]);

        $payload = app(CommercialCommissionDashboardService::class)->build('2026-10', false, true, false);
        $row = collect($payload['delegation_rows'])->firstWhere('delegation_name', 'Norte Test');

        $this->assertSame(2, $row['team_member_count']);
        $this->assertSame(0, data_get($row, 'team_components.TEAM-2.deliveries'));
        $this->assertSame(0, data_get($row, 'team_components.TEAM-2.primary_deliveries'));
        $this->assertSame(1, data_get($row, 'team_components.TEAM-2.shared_deliveries'));
        $this->assertSame(0.0, data_get($row, 'team_components.TEAM-2.delivery_incentive'));
        $this->assertSame(0.0, data_get($row, 'team_components.TEAM-2.financing'));
        $this->assertSame(0.0, data_get($row, 'team_components.TEAM-2.guarantee'));
        $this->assertSame(-100.0, data_get($row, 'team_components.TEAM-2.subtotal'));
        $this->assertSame(1, data_get($row, 'team_components.TEAM-1.owner_shared_deliveries'));
        $this->assertSame(9000.0, data_get($row, 'team_components.TEAM-1.financial_commission_base'));
        $this->assertSame(3500.0, data_get($row, 'team_components.TEAM-1.guarantee_total_base'));
        $this->assertSame(100.0, data_get($row, 'team_components.TEAM-1.financing'));
        $this->assertSame(60.0, data_get($row, 'team_components.TEAM-1.guarantee'));
    }

    public function test_shared_owner_salesforce_null_guarantee_is_zero_and_secondary_receives_no_economic_value(): void
    {
        CarbonImmutable::setTestNow('2026-11-19 12:00:00');
        $this->seedStoreManagerFixture();
        $this->addSecondRosterMember();
        SalesforceOpportunity::query()->where('owner_id', 'TEAM-1')->update([
            'garantia_total' => 0.0,
            'raw_payload' => ['Garant_a_Total__c' => 0.0, 'Comisi_n_Financiera__c' => 900.0],
        ]);
        SalesforceOpportunity::query()->create([
            'salesforce_id' => 'DELIVERY-SHARED-NULL-GUARANTEE',
            'name' => 'Compartida con garantía Salesforce nula',
            'stage_name' => 'Cerrada ganada',
            'record_type_name' => 'Venta',
            'owner_id' => 'TEAM-1',
            'owner_name' => 'Comercial fixture',
            'shared_delivery_id' => 'TEAM-2',
            'shared_delivery_name' => 'Comercial compartido',
            'delivery_store' => 'HR Motor Norte Test',
            'garantia_total' => null,
            'financial_commission' => 9000.0,
            'raw_payload' => ['Garant_a_Total__c' => null, 'Comisi_n_Financiera__c' => 9000.0],
            'cv_signed' => true,
            'cv_signed_date' => '2026-10-29',
        ]);

        $payload = app(CommercialCommissionDashboardService::class)->build('2026-10', false, true, false);
        $row = collect($payload['delegation_rows'])->firstWhere('delegation_name', 'Norte Test');

        $this->assertSame('salesforce_null', data_get($row, 'team_components.TEAM-1.guarantee_data_status'));
        $this->assertSame(0.0, data_get($row, 'team_components.TEAM-1.guarantee_total_base'));
        $this->assertSame(0.0, data_get($row, 'team_components.TEAM-2.guarantee_total_base'));
        $this->assertSame(0.0, data_get($row, 'team_components.TEAM-2.guarantee'));
        $this->assertStringNotContainsString('Garantías pendientes', implode(' ', $row['store_manager_economic_issues']));
    }

    public function test_unknown_shared_owner_financing_is_not_converted_to_zero_and_secondary_stays_at_zero(): void
    {
        CarbonImmutable::setTestNow('2026-11-19 12:00:00');
        $this->seedStoreManagerFixture();
        $this->addSecondRosterMember();
        SalesforceOpportunity::query()->where('owner_id', 'TEAM-1')->update([
            'financial_commission' => 0.0,
            'garantia_total' => 0.0,
            'raw_payload' => ['Garant_a_Total__c' => 0.0, 'Comisi_n_Financiera__c' => 0.0],
        ]);
        SalesforceOpportunity::query()->create([
            'salesforce_id' => 'DELIVERY-SHARED-UNKNOWN-FINANCING',
            'name' => 'Compartida con financiación desconocida',
            'stage_name' => 'Cerrada ganada',
            'record_type_name' => 'Venta',
            'owner_id' => 'TEAM-1',
            'owner_name' => 'Comercial fixture',
            'shared_delivery_id' => 'TEAM-2',
            'shared_delivery_name' => 'Comercial compartido',
            'delivery_store' => 'HR Motor Norte Test',
            'garantia_total' => 3500.0,
            'financial_commission' => null,
            'raw_payload' => ['Garant_a_Total__c' => 3500.0],
            'cv_signed' => true,
            'cv_signed_date' => '2026-10-29',
        ]);

        $payload = app(CommercialCommissionDashboardService::class)->build('2026-10', false, true, false);
        $row = collect($payload['delegation_rows'])->firstWhere('delegation_name', 'Norte Test');

        $this->assertSame('field_not_retrieved', data_get($row, 'team_components.TEAM-1.financial_data_status'));
        $this->assertNull(data_get($row, 'team_components.TEAM-1.financial_commission_base'));
        $this->assertSame(3500.0, data_get($row, 'team_components.TEAM-1.guarantee_total_base'));
        $this->assertNull(data_get($row, 'team_components.TEAM-1.financing'));
        $this->assertSame(0.0, data_get($row, 'team_components.TEAM-2.financing'));
        $this->assertSame(0.0, data_get($row, 'team_components.TEAM-2.guarantee'));
    }

    public function test_duplicate_opportunity_id_is_counted_once_for_physical_and_owner_economic_bases(): void
    {
        CarbonImmutable::setTestNow('2026-11-19 12:00:00');
        $this->seedStoreManagerFixture();
        $duplicate = SalesforceOpportunity::query()->where('salesforce_id', 'DELIVERY-1')->first()->toArray();
        unset($duplicate['id'], $duplicate['created_at'], $duplicate['updated_at']);
        $duplicate['created_at'] = now();
        $duplicate['updated_at'] = now();
        $duplicate['cv_signed_date'] = CarbonImmutable::parse($duplicate['cv_signed_date'])->format('Y-m-d H:i:s');
        SalesforceOpportunity::query()->upsert(
            [$duplicate],
            ['salesforce_id'],
            ['name', 'financial_commission', 'garantia_total', 'updated_at'],
        );

        $payload = app(CommercialCommissionDashboardService::class)->build('2026-10', false, true, false);
        $row = collect($payload['delegation_rows'])->firstWhere('delegation_name', 'Norte Test');

        $this->assertSame(10, $row['deliveries_count']);
        $this->assertSame(10, $row['individual_deliveries_count']);
        $this->assertSame(10, data_get($row, 'team_components.TEAM-1.economic_operations'));
        $this->assertSame(9000.0, data_get($row, 'team_components.TEAM-1.financial_commission_base'));
        $this->assertSame(3500.0, data_get($row, 'team_components.TEAM-1.guarantee_total_base'));
    }

    public function test_authorized_test_opportunity_is_excluded_from_november_economic_and_physical_universes_by_exact_id(): void
    {
        CarbonImmutable::setTestNow('2026-12-19 12:00:00');
        $this->seedStoreManagerFixture();
        $this->moveFixtureToNovember();
        SalesforceOpportunity::query()->create([
            'salesforce_id' => '006Qx00000cB9q6IAC',
            'name' => '0000abc Abarth 595 (pruebas)',
            'stage_name' => 'Cerrada ganada',
            'record_type_name' => 'Venta',
            'owner_id' => 'TEAM-1',
            'owner_name' => 'Comercial fixture',
            'owner_is_active' => true,
            'delivery_store' => null,
            'garantia_total' => null,
            'financial_commission' => null,
            'cv_signed' => true,
            'cv_signed_date' => '2026-11-15',
        ]);

        $payload = app(CommercialCommissionDashboardService::class)->build('2026-11', false, true, false);
        $row = collect($payload['delegation_rows'])->firstWhere('delegation_name', 'Norte Test');
        $deliveryDiagnostic = $payload['diagnostics']['store_manager_delivery_reconciliation'];
        $appliedExclusions = collect(data_get($payload, 'diagnostics.economic_exclusions.applied', []));

        $this->assertSame(10, $row['deliveries_count']);
        $this->assertNotContains('006Qx00000cB9q6IAC', collect($deliveryDiagnostic['pending_rows'])->pluck('opportunity_id')->all());
        $this->assertTrue($appliedExclusions->contains(fn (array $item): bool => $item['salesforce_id'] === '006Qx00000cB9q6IAC'));
    }

    public function test_same_name_test_operation_without_authorized_id_remains_a_physical_incident(): void
    {
        CarbonImmutable::setTestNow('2026-12-19 12:00:00');
        $this->seedStoreManagerFixture();
        $this->moveFixtureToNovember();
        SalesforceOpportunity::query()->create([
            'salesforce_id' => '006Qx00000cB9q6IAA',
            'name' => '0000abc Abarth 595 (pruebas)',
            'stage_name' => 'Cerrada ganada',
            'record_type_name' => 'Venta',
            'owner_id' => 'TEAM-1',
            'owner_name' => 'Comercial fixture',
            'owner_is_active' => true,
            'delivery_store' => null,
            'cv_signed' => true,
            'cv_signed_date' => '2026-11-15',
        ]);

        $payload = app(CommercialCommissionDashboardService::class)->build('2026-11', false, true, false);
        $pendingIds = collect(data_get($payload, 'diagnostics.store_manager_delivery_reconciliation.pending_rows', []))
            ->pluck('opportunity_id')
            ->all();

        $this->assertContains('006Qx00000cB9q6IAA', $pendingIds);
        $this->assertFalse(collect(data_get($payload, 'diagnostics.economic_exclusions.applied', []))
            ->contains(fn (array $item): bool => $item['salesforce_id'] === '006Qx00000cB9q6IAA'));
    }

    public function test_shared_delivery_is_physical_only_and_cannot_reach_the_individual_minimum(): void
    {
        CarbonImmutable::setTestNow('2026-11-19 12:00:00');
        $this->seedStoreManagerFixture();
        $this->addSecondRosterMember();
        SalesforceOpportunity::query()->where('salesforce_id', 'DELIVERY-10')->delete();
        SalesforceOpportunity::query()->create([
            'salesforce_id' => 'DELIVERY-SHARED-ONLY',
            'name' => 'Entrega compartida única',
            'stage_name' => 'Cerrada ganada',
            'record_type_name' => 'Venta',
            'owner_id' => 'TEAM-1',
            'owner_name' => 'Comercial fixture',
            'shared_delivery_id' => 'TEAM-2',
            'shared_delivery_name' => 'Comercial compartido',
            'delivery_store' => 'HR Motor Norte Test',
            'garantia_total' => 350.0,
            'financial_commission' => 900.0,
            'cv_signed' => true,
            'cv_signed_date' => '2026-10-29',
        ]);

        $payload = app(CommercialCommissionDashboardService::class)->build('2026-10', false, true, false);
        $row = collect($payload['delegation_rows'])->firstWhere('delegation_name', 'Norte Test');

        $this->assertSame(10, $row['deliveries_count']);
        $this->assertSame(9, $row['individual_deliveries_count']);
        $this->assertSame(1, $row['shared_deliveries_count']);
        $this->assertSame(9, data_get($row, 'team_components.TEAM-1.deliveries'));
        $this->assertSame(1, data_get($row, 'team_components.TEAM-1.shared_deliveries'));
        $this->assertSame(0.0, data_get($row, 'team_components.TEAM-1.delivery_incentive'));
        $this->assertSame(100.0, data_get($row, 'team_components.TEAM-1.financing'));
        $this->assertSame(60.0, data_get($row, 'team_components.TEAM-1.guarantee'));
        $this->assertSame(0.0, data_get($row, 'team_components.TEAM-1.penalty'));
        $this->assertSame(160.0, data_get($row, 'team_components.TEAM-1.subtotal'));
        $this->assertSame(0, data_get($row, 'team_components.TEAM-2.deliveries'));
        $this->assertSame(1, data_get($row, 'team_components.TEAM-2.shared_deliveries'));
        $this->assertSame(0.0, data_get($row, 'team_components.TEAM-2.financing'));
        $this->assertSame(0.0, data_get($row, 'team_components.TEAM-2.guarantee'));
        $this->assertSame(100.0, data_get($row, 'team_components.TEAM-2.penalty'));
        $this->assertSame(-100.0, data_get($row, 'team_components.TEAM-2.subtotal'));
        $this->assertSame(410.0, $row['total_commission']);
    }

    public function test_ten_shared_deliveries_do_not_create_individual_delivery_incentives_but_owner_gets_economic_bases(): void
    {
        CarbonImmutable::setTestNow('2026-11-19 12:00:00');
        $this->seedStoreManagerFixture();
        $this->addSecondRosterMember();
        SalesforceOpportunity::query()->where('record_type_name', 'Venta')->delete();

        foreach (range(1, 10) as $index) {
            SalesforceOpportunity::query()->create([
                'salesforce_id' => 'SHARED-ONLY-'.$index,
                'name' => 'Entrega compartida '.$index,
                'stage_name' => 'Cerrada ganada',
                'record_type_name' => 'Venta',
                'owner_id' => 'TEAM-1',
                'owner_name' => 'Comercial fixture',
                'shared_delivery_id' => 'TEAM-2',
                'shared_delivery_name' => 'Comercial compartido',
                'delivery_store' => 'HR Motor Norte Test',
                'garantia_total' => 350.0,
                'financial_commission' => 900.0,
                'cv_signed' => true,
                'cv_signed_date' => '2026-10-29',
            ]);
        }

        $payload = app(CommercialCommissionDashboardService::class)->build('2026-10', false, true, false);
        $row = collect($payload['delegation_rows'])->firstWhere('delegation_name', 'Norte Test');

        $this->assertSame(10, $row['deliveries_count']);
        $this->assertSame(0, $row['individual_deliveries_count']);
        $this->assertSame(10, $row['shared_deliveries_count']);
        $this->assertSame(0, data_get($row, 'team_components.TEAM-1.deliveries'));
        $this->assertSame(0, data_get($row, 'team_components.TEAM-2.deliveries'));
        $this->assertSame(10, data_get($row, 'team_components.TEAM-1.shared_deliveries'));
        $this->assertSame(10, data_get($row, 'team_components.TEAM-2.shared_deliveries'));
        $this->assertSame(100.0, data_get($row, 'team_components.TEAM-1.financing'));
        $this->assertSame(60.0, data_get($row, 'team_components.TEAM-1.guarantee'));
        $this->assertSame(0.0, data_get($row, 'team_components.TEAM-2.financing'));
        $this->assertSame(0.0, data_get($row, 'team_components.TEAM-2.guarantee'));
        $this->assertSame(0.0, data_get($row, 'team_components.TEAM-1.penalty'));
        $this->assertSame(160.0, data_get($row, 'team_components.TEAM-1.subtotal'));
        $this->assertSame(100.0, data_get($row, 'team_components.TEAM-2.penalty'));
        $this->assertSame(-100.0, data_get($row, 'team_components.TEAM-2.subtotal'));
        $this->assertSame(410.0, $row['total_commission']);
    }

    public function test_current_assignment_without_history_is_only_a_provisional_operational_estimate(): void
    {
        CarbonImmutable::setTestNow('2026-11-19 12:00:00');
        $this->seedStoreManagerFixture();
        $user = SalesforceUser::query()->create([
            'salesforce_id' => 'TEAM-CURRENT-ONLY',
            'name' => 'Comercial sin historial',
            'profile_name' => 'Compra/Venta',
            'user_delegation' => 'Sin historial',
            'is_active' => true,
            'employment_date_evidence_status' => 'approved_missing_value',
        ]);

        $result = app(StoreManagerTeamRosterService::class)->resolveOperational(
            CarbonImmutable::parse('2026-10-01'),
            ['Sin historial'],
            collect([$user->salesforce_id => $user]),
        )['sin-historial'];

        $this->assertSame('provisional', $result['operational_status']);
        $this->assertSame('provisional_current_assignment', $result['operational_members']['TEAM-CURRENT-ONLY']['operational_status']);
        $this->assertSame('current_salesforce_assignment', $result['operational_members']['TEAM-CURRENT-ONLY']['operational_source']);
        $this->assertTrue($result['operational_members']['TEAM-CURRENT-ONLY']['operational_provisional']);
        $this->assertSame([], $result['members']);
        $this->assertSame([], $result['observed_members']);
    }

    public function test_consecutive_transfer_intervals_are_valid_and_not_a_roster_conflict(): void
    {
        CarbonImmutable::setTestNow('2026-12-19 12:00:00');
        $this->seedStoreManagerFixture();
        $user = SalesforceUser::query()->create([
            'salesforce_id' => 'TEAM-TRANSFER-NOV',
            'name' => 'Comercial transferido',
            'profile_name' => 'Compra/Venta',
            'user_delegation' => 'Santander',
            'is_active' => true,
            'employment_date_evidence_status' => 'approved_missing_value',
        ]);
        foreach ([
            [
                'delegation_key' => 'bilbao',
                'delegation_name' => 'Bilbao',
                'coverage_from' => '2026-11-01 00:00:00',
                'coverage_to' => '2026-11-16 00:00:00',
                'evidence_reference' => 'fixture-transfer-bilbao',
            ],
            [
                'delegation_key' => 'santander',
                'delegation_name' => 'Santander',
                'coverage_from' => '2026-11-16 00:00:00',
                'coverage_to' => '2026-12-01 00:00:00',
                'evidence_reference' => 'fixture-transfer-santander',
            ],
        ] as $assignment) {
            CommercialCommissionRosterMember::query()->create([
                'month' => '2026-11',
                ...$assignment,
                'salesforce_user_id' => $user->salesforce_id,
                'member_name' => $user->name,
                'source' => 'fixture',
                'recorded_by' => 'integration-test',
                'history_verified' => true,
            ]);
        }

        $result = app(StoreManagerTeamRosterService::class)->resolveOperational(
            CarbonImmutable::parse('2026-11-01'),
            ['Bilbao', 'Santander'],
            collect([$user->salesforce_id => $user]),
        );

        foreach (['bilbao', 'santander'] as $delegationKey) {
            $member = $result[$delegationKey]['operational_members']['TEAM-TRANSFER-NOV'];
            $this->assertFalse($member['coverage_conflict']);
            $this->assertSame('verified', $result[$delegationKey]['status']);
            $this->assertSame('verified_roster', $member['operational_source']);
            $this->assertSame('period_via_temporal_transfer', $member['coverage_scope']);
            $this->assertStringNotContainsString('solapadas', implode(' ', $result[$delegationKey]['issues']));
        }
    }

    public function test_transferred_commercial_with_one_physical_delivery_store_requires_manual_economic_review(): void
    {
        CarbonImmutable::setTestNow('2026-11-19 12:00:00');
        $this->seedStoreManagerFixture();
        StoreManagerCommissionTarget::query()->create([
            'month' => '2026-10',
            'zone' => 'Norte',
            'store_key' => 'bilbao-test',
            'store_name' => 'Bilbao Test',
            'delivery_target' => 10,
            'purchase_target' => 10,
            'source_sha256' => hash('sha256', 'fixture-transfer-one-store'),
            'source_label' => 'fixture de transferencia en una tienda física',
        ]);
        CommercialCommissionRosterMember::query()
            ->where('salesforce_user_id', 'TEAM-1')
            ->where('delegation_key', 'norte-test')
            ->update(['coverage_to' => '2026-10-16 00:00:00']);
        CommercialCommissionRosterMember::query()->create([
            'month' => '2026-10',
            'delegation_key' => 'bilbao-test',
            'delegation_name' => 'Bilbao Test',
            'salesforce_user_id' => 'TEAM-1',
            'member_name' => 'Comercial fixture',
            'coverage_from' => '2026-10-16 00:00:00',
            'coverage_to' => '2026-11-01 00:00:00',
            'source' => 'fixture',
            'evidence_reference' => 'fixture-transfer-one-store',
            'recorded_by' => 'integration-test',
            'history_verified' => true,
        ]);

        $payload = app(CommercialCommissionDashboardService::class)->build('2026-10', false, true, false);
        $row = collect($payload['delegation_rows'])->firstWhere('delegation_name', 'Norte Test');
        $component = data_get($row, 'team_components.TEAM-1');

        $this->assertSame('transfer_manual_review', $component['economic_attribution_status']);
        $this->assertTrue($component['economic_attribution_pending']);
        $this->assertSame(10, $component['individual_deliveries']);
        $this->assertSame(120.0, $component['theoretical_monthly_delivery_incentive']);
        $this->assertNull($component['subtotal']);
        $this->assertStringContainsString('transferencia temporal', implode(' ', $row['store_manager_economic_issues']));
        $this->assertSame(10, $payload['diagnostics']['store_manager_economic_reconciliation']['status_counts']['transfer_manual_review']);
    }

    public function test_november_transferred_commercial_theoretical_incentive_includes_owner_shared_deliveries(): void
    {
        CarbonImmutable::setTestNow('2026-12-19 12:00:00');
        $this->seedStoreManagerFixture();
        $this->moveFixtureToNovember();
        StoreManagerCommissionTarget::query()->create([
            'month' => '2026-11',
            'zone' => 'Norte',
            'store_key' => 'bilbao-test',
            'store_name' => 'Bilbao Test',
            'delivery_target' => 1,
            'purchase_target' => 1,
            'source_sha256' => hash('sha256', 'fixture-transfer-november-shared'),
            'source_label' => 'fixture de transferencia con compartidas propias',
        ]);
        SalesforceUser::query()->create([
            'salesforce_id' => 'TRANSFER-SECONDARY-NOV',
            'name' => 'Participante secundario externo',
            'profile_name' => 'Compra/Venta',
            'user_delegation' => 'Norte Test',
            'is_active' => true,
            'employment_date_evidence_status' => 'approved_missing_value',
        ]);
        CommercialCommissionRosterMember::query()
            ->where('salesforce_user_id', 'TEAM-1')
            ->where('delegation_key', 'norte-test')
            ->update(['coverage_to' => '2026-11-16 00:00:00']);
        CommercialCommissionRosterMember::query()->create([
            'month' => '2026-11',
            'delegation_key' => 'bilbao-test',
            'delegation_name' => 'Bilbao Test',
            'salesforce_user_id' => 'TEAM-1',
            'member_name' => 'Comercial fixture',
            'coverage_from' => '2026-11-16 00:00:00',
            'coverage_to' => '2026-12-01 00:00:00',
            'source' => 'fixture',
            'evidence_reference' => 'fixture-transfer-november-shared',
            'recorded_by' => 'integration-test',
            'history_verified' => true,
        ]);
        foreach (range(1, 3) as $index) {
            SalesforceOpportunity::query()->create([
                'salesforce_id' => 'TRANSFER-NOV-SHARED-'.$index,
                'name' => 'Transferencia compartida propia '.$index,
                'stage_name' => 'Cerrada ganada',
                'record_type_name' => 'Venta',
                'owner_id' => 'TEAM-1',
                'owner_name' => 'Comercial fixture',
                'owner_is_active' => true,
                'shared_delivery_id' => 'TRANSFER-SECONDARY-NOV',
                'shared_delivery_name' => 'Participante secundario externo',
                'delivery_store' => 'HR Motor Bilbao Test',
                'garantia_total' => 350.0,
                'financial_commission' => 900.0,
                'cv_signed' => true,
                'cv_signed_date' => '2026-11-20',
            ]);
        }

        $payload = app(CommercialCommissionDashboardService::class)->build('2026-11', false, true, false);
        $row = collect($payload['delegation_rows'])->firstWhere('delegation_name', 'Bilbao Test');
        $component = data_get($row, 'team_components.TEAM-1');

        $this->assertSame('transfer_manual_review', $component['economic_attribution_status']);
        $this->assertSame(10, $component['own_non_shared_deliveries']);
        $this->assertSame(3, $component['own_shared_deliveries']);
        $this->assertSame(13, $component['computable_individual_deliveries']);
        $this->assertSame(13, $component['monthly_computable_deliveries']);
        $this->assertSame(220.0, $component['theoretical_monthly_delivery_incentive']);
    }

    public function test_transferred_commercial_does_not_receive_two_independent_monthly_penalties(): void
    {
        CarbonImmutable::setTestNow('2026-11-19 12:00:00');
        $this->seedStoreManagerFixture();
        SalesforceOpportunity::query()->delete();
        foreach ([
            ['store_key' => 'bilbao-test', 'store_name' => 'Bilbao Test'],
            ['store_key' => 'santander-test', 'store_name' => 'Santander Test'],
        ] as $target) {
            StoreManagerCommissionTarget::query()->create([
                'month' => '2026-10',
                'zone' => 'Norte',
                'store_key' => $target['store_key'],
                'store_name' => $target['store_name'],
                'delivery_target' => 10,
                'purchase_target' => 10,
                'source_sha256' => hash('sha256', $target['store_key']),
                'source_label' => 'fixture de transferencia',
            ]);
        }
        $user = SalesforceUser::query()->create([
            'salesforce_id' => 'TEAM-TRANSFER-ECON',
            'name' => 'Comercial transferido económico',
            'profile_name' => 'Compra/Venta',
            'user_delegation' => 'Santander Test',
            'is_active' => true,
            'employment_date_evidence_status' => 'approved_missing_value',
        ]);
        HrEmploymentDate::query()->create([
            'salesforce_user_id' => $user->salesforce_id,
            'corporate_email' => 'transfer-economic@example.test',
            'effective_date' => '2026-01-01',
            'source_label' => 'fixture',
            'source_reference' => 'fixture-transfer-economic',
        ]);
        foreach ([
            ['delegation_key' => 'bilbao-test', 'delegation_name' => 'Bilbao Test', 'coverage_from' => '2026-10-01 00:00:00', 'coverage_to' => '2026-10-16 00:00:00'],
            ['delegation_key' => 'santander-test', 'delegation_name' => 'Santander Test', 'coverage_from' => '2026-10-16 00:00:00', 'coverage_to' => '2026-11-01 00:00:00'],
        ] as $assignment) {
            CommercialCommissionRosterMember::query()->create([
                'month' => '2026-10',
                ...$assignment,
                'salesforce_user_id' => $user->salesforce_id,
                'member_name' => $user->name,
                'source' => 'fixture',
                'evidence_reference' => 'fixture-transfer-economic',
                'recorded_by' => 'integration-test',
                'history_verified' => true,
            ]);
        }
        foreach (range(1, 12) as $index) {
            $delivery = [
                'salesforce_id' => 'TRANSFER-DELIVERY-'.$index,
                'delivery_store' => $index <= 6 ? 'Bilbao Test' : 'Santander Test',
                'cv_signed_date' => $index <= 6 ? '2026-10-10' : '2026-10-20',
            ];
            SalesforceOpportunity::query()->create([
                ...$delivery,
                'name' => $delivery['salesforce_id'],
                'stage_name' => 'Cerrada ganada',
                'record_type_name' => 'Venta',
                'owner_id' => $user->salesforce_id,
                'owner_name' => $user->name,
                'owner_is_active' => true,
                'garantia_total' => 0.0,
                'financial_commission' => 0.0,
                'cv_signed' => true,
            ]);
        }
        $reviews = Mockery::mock(CommercialCommissionDelegationReviewsService::class);
        $reviews->shouldReceive('forMonthAndDelegations')->zeroOrMoreTimes()->andReturn([
            'Norte Test' => ['reviews_count' => 1, 'average_rating' => 4.2, 'technical_status' => 'available', 'fetched_at' => now()->toIso8601String()],
            'Bilbao Test' => ['reviews_count' => 1, 'average_rating' => 4.2, 'technical_status' => 'available', 'fetched_at' => now()->toIso8601String()],
            'Santander Test' => ['reviews_count' => 1, 'average_rating' => 4.2, 'technical_status' => 'available', 'fetched_at' => now()->toIso8601String()],
        ]);
        $this->app->instance(CommercialCommissionDelegationReviewsService::class, $reviews);

        $payload = app(CommercialCommissionDashboardService::class)->build('2026-10', false, true, false);

        foreach (['Bilbao Test', 'Santander Test'] as $delegationName) {
            $row = collect($payload['delegation_rows'])->firstWhere('delegation_name', $delegationName);
            $this->assertNotNull($row);
            $this->assertSame(12, data_get($row, 'team_components.TEAM-TRANSFER-ECON.individual_deliveries'));
            $this->assertSame(12, data_get($row, 'team_components.TEAM-TRANSFER-ECON.monthly_individual_deliveries'));
            $this->assertSame(200.0, data_get($row, 'team_components.TEAM-TRANSFER-ECON.theoretical_monthly_delivery_incentive'));
            $this->assertSame('transfer_manual_review', data_get($row, 'team_components.TEAM-TRANSFER-ECON.economic_attribution_status'));
            // The confirmed penalty order makes a fulfilled individual KPI
            // neutral even while the transfer keeps the monthly subtotal
            // pending for manual attribution.
            $this->assertSame(0.0, data_get($row, 'team_components.TEAM-TRANSFER-ECON.penalty'));
            $this->assertNull(data_get($row, 'team_components.TEAM-TRANSFER-ECON.subtotal'));
            $this->assertStringContainsString('transferencia temporal', implode(' ', $row['store_manager_economic_issues']));
            $this->assertNull($row['store_manager_operational_total']);
        }
        $unaffected = collect($payload['delegation_rows'])->firstWhere('delegation_name', 'Norte Test');
        $this->assertNotNull($unaffected);
        $this->assertStringNotContainsString('transferencia temporal', implode(' ', $unaffected['store_manager_economic_issues']));
        $reconciliation = $payload['diagnostics']['store_manager_economic_reconciliation'];
        $this->assertSame(12, $reconciliation['status_counts']['transfer_manual_review']);
        $this->assertFalse($reconciliation['ready']);
    }

    public function test_roster_coverage_excludes_operations_outside_the_verified_interval(): void
    {
        CarbonImmutable::setTestNow('2026-11-19 12:00:00');
        $this->seedStoreManagerFixture();
        CommercialCommissionRosterMember::query()
            ->where('salesforce_user_id', 'TEAM-1')
            ->update(['coverage_from' => '2026-10-20 00:00:00']);
        SalesforceOpportunity::query()->create([
            'salesforce_id' => 'DELIVERY-IN-COVERAGE',
            'name' => 'Entrega dentro de vigencia',
            'stage_name' => 'Cerrada ganada',
            'record_type_name' => 'Venta',
            'owner_id' => 'TEAM-1',
            'owner_name' => 'Comercial fixture',
            'delivery_store' => 'HR Motor Norte Test',
            'garantia_total' => 350.0,
            'financial_commission' => 900.0,
            'cv_signed' => true,
            'cv_signed_date' => '2026-10-25',
        ]);

        $payload = app(CommercialCommissionDashboardService::class)->build('2026-10', false, true, false);
        $row = collect($payload['delegation_rows'])->firstWhere('delegation_name', 'Norte Test');

        $this->assertSame('pending_source', $row['store_manager_status']);
        $this->assertSame(1, data_get($row, 'team_components.TEAM-1.deliveries'));
        $this->assertNull(data_get($row, 'team_components.TEAM-1.subtotal'));
        $this->assertStringContainsString('DELIVERY-1', implode(' ', $row['store_manager_issues']));
        $this->assertStringContainsString('vigencia', implode(' ', $row['store_manager_issues']));
    }

    public function test_overlapping_roster_assignments_block_the_affected_store_component(): void
    {
        CarbonImmutable::setTestNow('2026-11-19 12:00:00');
        $this->seedStoreManagerFixture();
        CommercialCommissionRosterMember::query()->create([
            'month' => '2026-10',
            'delegation_key' => 'otra-tienda',
            'delegation_name' => 'Otra tienda',
            'salesforce_user_id' => 'TEAM-1',
            'member_name' => 'Comercial fixture',
            'coverage_from' => '2026-10-15 00:00:00',
            'coverage_to' => '2026-10-25 00:00:00',
            'source' => 'fixture',
            'evidence_reference' => 'fixture-roster-conflict',
            'recorded_by' => 'integration-test',
            'history_verified' => true,
        ]);

        $payload = app(CommercialCommissionDashboardService::class)->build('2026-10', false, true, false);
        $row = collect($payload['delegation_rows'])->firstWhere('delegation_name', 'Norte Test');

        $this->assertSame('pending_source', $row['store_manager_status']);
        $this->assertNull(data_get($row, 'team_components.TEAM-1.subtotal'));
        $this->assertStringContainsString('solapadas', implode(' ', $row['store_manager_issues']));
        $reconciliation = collect($payload['diagnostics']['store_manager_economic_reconciliation']['rows'])
            ->firstWhere('operation_id', 'DELIVERY-1');
        $this->assertSame('double_attribution_risk', $reconciliation['status']);
    }

    public function test_sale_in_a_later_month_does_not_make_a_second_purchase_for_the_store_plan(): void
    {
        CarbonImmutable::setTestNow('2026-11-19 12:00:00');
        $this->seedStoreManagerFixture();
        SalesforceOpportunity::query()->create([
            'salesforce_id' => 'SALE-FROM-APPRAISAL',
            'name' => 'Venta posterior de tasación',
            'stage_name' => 'Cerrada ganada',
            'record_type_name' => 'Venta',
            'owner_id' => 'TEAM-1',
            'owner_name' => 'Comercial fixture',
            'purchase_appraisal_id' => 'APPRAISAL-1',
            'delivery_store' => 'HR Motor Norte Test',
            'cv_signed' => true,
            'cv_signed_date' => '2026-11-03',
        ]);

        $payload = app(CommercialCommissionDashboardService::class)->build('2026-10', false, true, false);
        $row = collect($payload['delegation_rows'])->firstWhere('delegation_name', 'Norte Test');

        $this->assertSame('calculated', $row['store_manager_status']);
        $this->assertSame(10, $row['purchases_count']);
        $this->assertNotNull($row['total_commission']);
        $this->assertStringNotContainsString('APPRAISAL-1 aparece firmada en más de un mes', implode(' ', $row['store_manager_issues']));
    }

    public function test_review_payload_outside_the_source_range_remains_pending(): void
    {
        CarbonImmutable::setTestNow('2026-11-19 12:00:00');
        $this->seedStoreManagerFixture();
        $reviews = Mockery::mock(CommercialCommissionDelegationReviewsService::class);
        $reviews->shouldReceive('forMonthAndDelegations')->once()->andReturn([
            'Norte Test' => [
                'reviews_count' => 1,
                'average_rating' => 6.0,
                'technical_status' => 'available',
                'fetched_at' => now()->toIso8601String(),
            ],
        ]);
        $this->app->instance(CommercialCommissionDelegationReviewsService::class, $reviews);

        $payload = app(CommercialCommissionDashboardService::class)->build('2026-10', false, true, false);
        $row = collect($payload['delegation_rows'])->firstWhere('delegation_name', 'Norte Test');

        $this->assertSame('pending_source', $row['store_manager_status']);
        $this->assertNull($row['store_reviews_adjustment']);
        $this->assertStringContainsString('Payload de reseñas incoherente', implode(' ', $row['store_manager_issues']));
    }

    public function test_delivery_without_a_salesforce_owner_blocks_team_attribution(): void
    {
        CarbonImmutable::setTestNow('2026-11-19 12:00:00');
        $this->seedStoreManagerFixture();
        SalesforceOpportunity::query()->where('salesforce_id', 'DELIVERY-1')->update(['owner_id' => null]);

        $payload = app(CommercialCommissionDashboardService::class)->build('2026-10', false, true, false);
        $row = collect($payload['delegation_rows'])->firstWhere('delegation_name', 'Norte Test');

        $this->assertSame('pending_source', $row['store_manager_status']);
        $this->assertStringContainsString('DELIVERY-1', implode(' ', $row['store_manager_issues']));
        $this->assertStringContainsString('propietario Salesforce', implode(' ', $row['store_manager_issues']));
    }

    public function test_confirmed_noneligible_owner_counts_only_for_physical_volume_without_joining_the_team(): void
    {
        CarbonImmutable::setTestNow('2026-11-19 12:00:00');
        $this->seedStoreManagerFixture();
        SalesforceUser::query()->create([
            'salesforce_id' => 'NONELIGIBLE-OWNER',
            'name' => 'Usuario administrativo',
            'profile_name' => 'System Administrator',
            'user_delegation' => 'Norte Test',
            'is_active' => true,
        ]);
        SalesforceOpportunity::query()->create([
            'salesforce_id' => 'DELIVERY-NONELIGIBLE-OWNER',
            'name' => 'Entrega de propietario no elegible',
            'stage_name' => 'Cerrada ganada',
            'record_type_name' => 'Venta',
            'owner_id' => 'NONELIGIBLE-OWNER',
            'owner_name' => 'Usuario administrativo',
            'owner_is_active' => true,
            'delivery_store' => 'HR Motor Norte Test',
            'garantia_total' => 350.0,
            'financial_commission' => 900.0,
            'cv_signed' => true,
            'cv_signed_date' => '2026-10-29',
        ]);

        $payload = app(CommercialCommissionDashboardService::class)->build('2026-10', false, true, false);
        $row = collect($payload['delegation_rows'])->firstWhere('delegation_name', 'Norte Test');

        $this->assertSame(11, $row['deliveries_count']);
        $this->assertSame(10, data_get($row, 'team_components.TEAM-1.individual_deliveries'));
        $this->assertArrayNotHasKey('NONELIGIBLE-OWNER', $row['team_components']);
        $this->assertSame('calculated', $row['store_manager_status']);
        $this->assertStringNotContainsString('NONELIGIBLE-OWNER', implode(' ', $row['store_manager_issues']));
    }

    public function test_unknown_delivery_store_is_blocking_and_is_not_attributed_to_the_owner_store(): void
    {
        CarbonImmutable::setTestNow('2026-11-19 12:00:00');
        $this->seedStoreManagerFixture();
        SalesforceOpportunity::query()->create([
            'salesforce_id' => 'DELIVERY-UNKNOWN-STORE',
            'name' => 'Entrega con tienda desconocida',
            'stage_name' => 'Cerrada ganada',
            'record_type_name' => 'Venta',
            'owner_id' => 'TEAM-1',
            'owner_name' => 'Comercial fixture',
            'owner_is_active' => true,
            'delivery_store' => 'HR Motor Tienda Fantasma',
            'garantia_total' => 350.0,
            'financial_commission' => 900.0,
            'cv_signed' => true,
            'cv_signed_date' => '2026-10-29',
        ]);

        $payload = app(CommercialCommissionDashboardService::class)->build('2026-10', false, true, false);
        $row = collect($payload['delegation_rows'])->firstWhere('delegation_name', 'Norte Test');

        $this->assertSame(10, $row['deliveries_count']);
        $this->assertSame('pending_source', $row['store_manager_status']);
        $this->assertNull($row['total_commission']);
        $this->assertSame('pending_reconciliation', $row['store_manager_status_code']);
        $this->assertStringNotContainsString('DELIVERY-UNKNOWN-STORE', implode(' ', $row['store_manager_issues']));
        $this->assertStringContainsString('DELIVERY-UNKNOWN-STORE', implode(' ', $payload['delegation_global_issues']));
        $this->assertStringContainsString('desconocida', implode(' ', $payload['delegation_global_issues']));
    }

    public function test_ambiguous_delivery_store_is_blocking_and_is_not_attributed_to_either_target(): void
    {
        CarbonImmutable::setTestNow('2026-11-19 12:00:00');
        $this->seedStoreManagerFixture();
        StoreManagerCommissionTarget::query()->create([
            'month' => '2026-10',
            'zone' => 'Norte',
            'store_key' => 'norte-test-duplicate',
            'store_name' => 'Norte Test',
            'delivery_target' => 10,
            'purchase_target' => 10,
            'source_sha256' => hash('sha256', 'fixture-duplicate'),
            'source_label' => 'fixture de integración',
        ]);

        $payload = app(CommercialCommissionDashboardService::class)->build('2026-10', false, true, false);
        $rows = collect($payload['delegation_rows'])->filter(fn (array $row): bool => str_starts_with($row['store_manager_target_key'], 'norte-test'));

        $this->assertCount(2, $rows);
        $this->assertTrue($rows->every(fn (array $row): bool => $row['deliveries_count'] === 0
            && $row['store_manager_status'] === 'pending_source'
            && $row['store_manager_status_code'] === 'pending_reconciliation'
            && ! str_contains(implode(' ', $row['store_manager_issues']), 'ambigua')));
        $this->assertStringContainsString('ambigua', implode(' ', $payload['delegation_global_issues']));
    }

    public function test_intraday_roster_start_does_not_cover_the_boundary_date_but_covers_the_next_date(): void
    {
        CarbonImmutable::setTestNow('2026-11-19 12:00:00');
        $this->seedStoreManagerFixture();
        CommercialCommissionRosterMember::query()
            ->where('salesforce_user_id', 'TEAM-1')
            ->update(['coverage_from' => '2026-10-20 18:00:00']);
        foreach ([
            ['id' => 'DELIVERY-INTRADAY-20', 'date' => '2026-10-20'],
            ['id' => 'DELIVERY-INTRADAY-21', 'date' => '2026-10-21'],
        ] as $delivery) {
            SalesforceOpportunity::query()->create([
                'salesforce_id' => $delivery['id'],
                'name' => 'Entrega '.$delivery['date'],
                'stage_name' => 'Cerrada ganada',
                'record_type_name' => 'Venta',
                'owner_id' => 'TEAM-1',
                'owner_name' => 'Comercial fixture',
                'owner_is_active' => true,
                'delivery_store' => 'HR Motor Norte Test',
                'garantia_total' => 350.0,
                'financial_commission' => 900.0,
                'cv_signed' => true,
                'cv_signed_date' => $delivery['date'],
            ]);
        }

        $payload = app(CommercialCommissionDashboardService::class)->build('2026-10', false, true, false);
        $row = collect($payload['delegation_rows'])->firstWhere('delegation_name', 'Norte Test');

        $this->assertSame('pending_source', $row['store_manager_status']);
        $this->assertSame(1, data_get($row, 'team_components.TEAM-1.primary_deliveries'));
        $this->assertStringContainsString('DELIVERY-INTRADAY-20', implode(' ', $row['store_manager_issues']));
        $this->assertStringNotContainsString('DELIVERY-INTRADAY-21 queda fuera', implode(' ', $row['store_manager_issues']));
    }

    public function test_unknown_store_zone_blocks_the_economic_total_without_default_minimums(): void
    {
        CarbonImmutable::setTestNow('2026-11-19 12:00:00');
        $this->seedStoreManagerFixture();
        StoreManagerCommissionTarget::query()->where('store_key', 'norte-test')->update(['zone' => 'Zona no reconocida']);

        $payload = app(CommercialCommissionDashboardService::class)->build('2026-10', false, true, false);
        $row = collect($payload['delegation_rows'])->firstWhere('delegation_name', 'Norte Test');

        $this->assertSame('pending_source', $row['store_manager_status']);
        $this->assertNull($row['total_commission']);
        $this->assertStringContainsString('Zona de tienda ausente o no reconocida', implode(' ', $row['store_manager_issues']));
    }

    public function test_conflicting_physical_delegation_ids_do_not_count_a_purchase_twice(): void
    {
        CarbonImmutable::setTestNow('2026-11-19 12:00:00');
        $this->seedStoreManagerFixture();
        SalesforceOpportunity::query()->create([
            'salesforce_id' => 'PURCHASE-CONFLICT',
            'name' => 'Tasación duplicada',
            'stage_name' => 'Cerrada ganada',
            'record_type_name' => 'Tasacion',
            'owner_id' => 'PURCHASE-OWNER',
            'owner_is_active' => true,
            'purchase_appraisal_id' => 'APPRAISAL-1',
            'purchase_delegation_id' => 'STORE-NORTE-CONFLICT',
            'purchase_delegation_name' => 'Norte Test',
            'cv_signed' => true,
            'cv_signed_date' => '2026-10-22',
        ]);

        $payload = app(CommercialCommissionDashboardService::class)->build('2026-10', false, true, false);
        $row = collect($payload['delegation_rows'])->firstWhere('delegation_name', 'Norte Test');

        $this->assertSame(9, $row['purchases_count']);
        $this->assertSame('pending_source', $row['store_manager_status']);
        $this->assertStringContainsString('APPRAISAL-1', implode(' ', $row['store_manager_issues']));
        $this->assertNull($row['total_commission']);
    }

    public function test_purchase_appraisal_signed_in_another_month_is_pending(): void
    {
        CarbonImmutable::setTestNow('2026-11-19 12:00:00');
        $this->seedStoreManagerFixture();
        SalesforceOpportunity::query()->create([
            'salesforce_id' => 'PURCHASE-CROSS-MONTH',
            'name' => 'Tasación repetida en otro mes',
            'stage_name' => 'Cerrada ganada',
            'record_type_name' => 'Tasacion',
            'owner_id' => 'PURCHASE-OWNER',
            'owner_is_active' => true,
            'purchase_appraisal_id' => 'APPRAISAL-1',
            'purchase_delegation_id' => 'STORE-NORTE-1',
            'purchase_delegation_name' => 'Norte Test',
            'cv_signed' => true,
            'cv_signed_date' => '2026-09-30',
        ]);

        $payload = app(CommercialCommissionDashboardService::class)->build('2026-10', false, true, false);
        $row = collect($payload['delegation_rows'])->firstWhere('delegation_name', 'Norte Test');

        $this->assertSame(9, $row['purchases_count']);
        $this->assertSame('pending_source', $row['store_manager_status']);
        $this->assertSame('pending_reconciliation', $row['store_manager_status_code']);
        $this->assertStringNotContainsString('más de un mes', implode(' ', $row['store_manager_issues']));
        $this->assertStringContainsString('más de un mes', implode(' ', $payload['delegation_global_issues']));
        $this->assertNull($row['total_commission']);
    }

    public function test_correct_october_candidate_passes_target_authorization_validation_without_approving(): void
    {
        $reference = $this->seedApprovedOctoberTargets();
        $dashboard = $this->storeManagerCandidateDashboard($reference['targets']);

        $this->invokeStoreManagerCandidateValidation($dashboard);
        $this->assertTrue(true);
    }

    public function test_closure_candidate_rejects_global_delegation_issues(): void
    {
        $reference = $this->seedApprovedOctoberTargets();
        $dashboard = $this->storeManagerCandidateDashboard($reference['targets']);
        $dashboard['delegation_global_issues'] = ['Compra física pendiente: APPRAISAL-1 carece de evidencia.'];

        $this->expectException(ValidationException::class);
        $this->invokeStoreManagerCandidateValidation($dashboard);
    }

    public function test_october_candidate_is_rejected_when_the_approved_reference_is_unavailable(): void
    {
        $reference = $this->seedApprovedOctoberTargets();
        $targetService = Mockery::mock(StoreManagerCommissionTargetService::class);
        $targetService->shouldReceive('forMonth')->once()->with('2026-10')->andReturn($reference['targets']);
        $targetService->shouldReceive('approvedReferenceForMonth')->once()->with('2026-10')->andReturn(null);
        $this->app->instance(StoreManagerCommissionTargetService::class, $targetService);

        $this->expectException(ValidationException::class);
        $this->invokeStoreManagerCandidateValidation($this->storeManagerCandidateDashboard($reference['targets']));
    }

    public function test_candidate_with_available_reviews_but_missing_frozen_metrics_is_rejected(): void
    {
        $reference = $this->seedApprovedOctoberTargets();

        $this->expectException(ValidationException::class);
        $this->invokeStoreManagerCandidateValidation(
            $this->storeManagerCandidateDashboard($reference['targets'], null, null, 0.0),
        );
    }

    public function test_candidate_does_not_round_the_review_average_before_applying_the_threshold(): void
    {
        $reference = $this->seedApprovedOctoberTargets();

        $this->expectException(ValidationException::class);
        $this->invokeStoreManagerCandidateValidation(
            $this->storeManagerCandidateDashboard($reference['targets'], 1, 3.995, 150.0),
        );
    }

    #[DataProvider('validStoreManagerReviewSnapshots')]
    public function test_valid_frozen_review_snapshots_are_accepted(
        int $reviewsCount,
        ?float $averageRating,
        float $reviewAdjustment,
    ): void {
        $reference = $this->seedApprovedOctoberTargets();

        $this->invokeStoreManagerCandidateValidation(
            $this->storeManagerCandidateDashboard($reference['targets'], $reviewsCount, $averageRating, $reviewAdjustment),
        );
        $this->assertTrue(true);
    }

    /** @return array<string, array{int, ?float, float}> */
    public static function validStoreManagerReviewSnapshots(): array
    {
        return [
            'high rating' => [1, 4.2, 150.0],
            'below threshold without rounding' => [1, 3.995, -150.0],
            'verified zero reviews' => [0, null, -150.0],
        ];
    }

    public function test_tampered_snapshot_replacing_an_authorized_store_is_rejected(): void
    {
        $reference = $this->seedApprovedOctoberTargets();
        $targets = $reference['targets'];
        $targets[0]['store_key'] = 'fake-authorized-store';
        $targets[0]['store_name'] = 'Tienda no autorizada';

        $this->expectException(ValidationException::class);
        $this->invokeStoreManagerCandidateValidation($this->storeManagerCandidateDashboard($targets));
    }

    public function test_tampered_snapshot_with_altered_targets_is_rejected_even_when_rows_are_recalculated(): void
    {
        $reference = $this->seedApprovedOctoberTargets();
        $targets = $reference['targets'];
        $targets[0]['target_deliveries']++;
        $targets[0]['target_purchases']++;

        $this->expectException(ValidationException::class);
        $this->invokeStoreManagerCandidateValidation($this->storeManagerCandidateDashboard($targets));
    }

    public function test_november_closure_accepts_only_the_authorized_badajoz_review_exception(): void
    {
        StoreManagerCommissionTarget::query()->create([
            'month' => '2026-11',
            'zone' => 'Sur',
            'store_key' => 'badajoz',
            'store_name' => 'Badajoz',
            'delivery_target' => 1,
            'purchase_target' => 1,
            'source_sha256' => hash('sha256', 'fixture-badajoz-closure'),
            'source_label' => 'fixture de cierre',
        ]);
        $targets = app(StoreManagerCommissionTargetService::class)->forMonth('2026-11');
        $dashboard = $this->storeManagerCandidateDashboard($targets, null, null, 0.0);
        $dashboard['delegation_rows'][0] = [
            ...$dashboard['delegation_rows'][0],
            'reviews_technical_status' => 'remote_error',
            'reviews_technical_reason' => 'remote_http_error',
            'reviews_mapping_location' => 'HR Motor || Badajoz',
            'reviews_remote_status' => 404,
            'reviews_fetched_at' => null,
            'reviews_economic_status' => 'not_applicable',
            'reviews_exception_applied' => true,
            'reviews_exception_code' => 'closed_delegation',
            'reviews_exception_label' => 'No aplicable — delegación cerrada',
            'reviews_count' => null,
            'reviews_average_rating' => null,
            'store_reviews_adjustment' => 0.0,
            'total_commission' => 0.0,
        ];

        $this->invokeStoreManagerCandidateValidation($dashboard, '2026-11');

        $dashboard['delegation_rows'][0]['reviews_exception_code'] = 'unauthorized_exception';
        $this->expectException(ValidationException::class);
        $this->invokeStoreManagerCandidateValidation($dashboard, '2026-11');
    }

    public function test_closure_rejects_a_snapshot_with_a_contradictory_total(): void
    {
        CarbonImmutable::setTestNow('2026-11-19 12:00:00');
        $admin = ReportUser::query()->create([
            'name' => 'Settlement admin',
            'email' => 'settlement-admin@example.test',
            'password' => 'secret',
            'role' => ReportUser::ROLE_ADMIN,
            'is_active' => true,
            'employment_date_evidence_status' => 'approved_missing_value',
        ]);
        $row = [
            'store_manager_plan' => 'october_2026',
            'store_manager_status' => 'calculated',
            'store_manager_issues' => [],
            'reviews_technical_status' => 'available',
            'reviews_fetched_at' => now()->toIso8601String(),
            'store_manager_history_status' => 'verified',
            'store_deliveries_incentive' => 100.0,
            'store_purchases_incentive' => 100.0,
            'store_reviews_adjustment' => 150.0,
            'team_subtotals' => [280.0],
            'total_commission' => 650.0,
        ];
        $closure = CommercialCommissionClosure::query()->create([
            'month' => '2026-10',
            'closure_scope' => CommercialCommissionClosure::SCOPE_DELEGATIONS,
            'status' => CommercialCommissionClosure::STATUS_PENDING_APPROVAL,
            'component_statuses' => array_fill_keys(array_keys(app(CommercialCommissionClosureService::class)->requiredComponents('delegations', '2026-10')), true),
            'snapshot_version' => 1,
            'formula_version' => '2026-10-store-manager',
            'data_cutoff_at' => now(),
        ]);
        CommercialCommissionSnapshot::query()->create([
            'closure_id' => $closure->id,
            'month' => '2026-10',
            'version' => 1,
            'formula_version' => '2026-10-store-manager',
            'data_cutoff_at' => now(),
            'payload' => ['delegations' => ['delegation_rows' => array_fill(0, 34, $row)]],
            'source_state' => ['fixture' => true],
            'created_by' => $admin->id,
        ]);

        $this->expectException(ValidationException::class);
        app(CommercialCommissionClosureService::class)->approve('2026-10', 'delegations', $admin);
    }

    public function test_closure_rejects_subtotals_that_do_not_match_their_team_member(): void
    {
        CarbonImmutable::setTestNow('2026-11-19 12:00:00');
        $admin = ReportUser::query()->create([
            'name' => 'Settlement admin',
            'email' => 'settlement-subtotals@example.test',
            'password' => 'secret',
            'role' => ReportUser::ROLE_ADMIN,
            'is_active' => true,
        ]);
        $row = [
            'delegation_name' => 'Store 1',
            'store_manager_target_key' => 'store-1',
            'store_manager_plan' => 'october_2026',
            'store_manager_status' => 'calculated',
            'store_manager_issues' => [],
            'reviews_technical_status' => 'available',
            'reviews_fetched_at' => now()->toIso8601String(),
            'store_manager_history_status' => 'verified',
            'team_roster_status' => 'verified',
            'team_member_count' => 1,
            'target_deliveries' => 10,
            'target_purchases' => 10,
            'deliveries_count' => 10,
            'individual_deliveries_count' => 10,
            'shared_deliveries_count' => 0,
            'purchases_count' => 10,
            'store_deliveries_incentive' => 100.0,
            'store_purchases_incentive' => 100.0,
            'store_reviews_adjustment' => 150.0,
            'team_components' => [
                'TEAM-1' => [
                    'delivery_incentive' => 120.0,
                    'financing' => 100.0,
                    'guarantee' => 60.0,
                    'penalty' => 0.0,
                    'subtotal' => 280.0,
                ],
            ],
            'team_subtotals' => ['TEAM-1' => 999.0],
            'total_commission' => 1349.0,
        ];
        $rows = array_map(fn (int $index): array => [
            ...$row,
            'delegation_name' => 'Store '.$index,
            'store_manager_target_key' => 'store-'.$index,
        ], range(1, 34));
        $closure = CommercialCommissionClosure::query()->create([
            'month' => '2026-10',
            'closure_scope' => CommercialCommissionClosure::SCOPE_DELEGATIONS,
            'status' => CommercialCommissionClosure::STATUS_PENDING_APPROVAL,
            'component_statuses' => array_fill_keys(array_keys(app(CommercialCommissionClosureService::class)->requiredComponents('delegations', '2026-10')), true),
            'snapshot_version' => 1,
            'formula_version' => CommercialCommissionFormulaConfigService::VERSION,
            'data_cutoff_at' => now(),
        ]);
        CommercialCommissionSnapshot::query()->create([
            'closure_id' => $closure->id,
            'month' => '2026-10',
            'version' => 1,
            'formula_version' => CommercialCommissionFormulaConfigService::VERSION,
            'data_cutoff_at' => now(),
            'payload' => [
                'delegations' => [
                    'delegation_rows' => $rows,
                    'store_manager_target_keys' => array_map(fn (int $index): string => 'store-'.$index, range(1, 34)),
                ],
            ],
            'source_state' => ['fixture' => true],
            'created_by' => $admin->id,
        ]);

        $this->expectException(ValidationException::class);
        app(CommercialCommissionClosureService::class)->approve('2026-10', 'delegations', $admin);
    }

    public function test_santiago_current_malaga_assignment_resolves_to_malaga_ortega_without_a_nominative_exception(): void
    {
        CarbonImmutable::setTestNow('2026-12-19 12:00:00');
        config(['commercial_commissions.salesforce_employment_date_field' => 'CreatedDate']);
        $santiagoId = '005Qx00000CtyMPIAZ';
        $this->seedIdentityTarget('malaga-ortega', 'Málaga Ortega', 'MANAGER-MALAGA-ORTEGA');
        SalesforceUser::query()->create([
            'salesforce_id' => $santiagoId,
            'name' => 'Santiago Menendez Braford',
            'profile_name' => 'Comerciales Partner Community',
            'user_delegation' => 'HR MOTOR MALAGA',
            'is_active' => true,
            'created_date' => '2024-01-01 09:00:00',
            'employment_date' => '2024-01-01',
            'employment_date_field' => 'CreatedDate',
            'employment_date_source' => 'salesforce.User.CreatedDate',
            'employment_date_evidence_status' => 'approved',
        ]);
        SalesforceOpportunity::query()->create([
            'salesforce_id' => 'SANTIAGO-MALAGA-1',
            'name' => 'Entrega Santiago',
            'stage_name' => 'Cerrada ganada',
            'record_type_name' => 'Venta',
            'owner_id' => $santiagoId,
            'owner_name' => 'Santiago Menendez Braford',
            'owner_is_active' => true,
            'delivery_store' => 'HR Motor Málaga',
            'garantia_total' => 5000.0,
            'financial_commission' => 12000.0,
            'cv_signed' => true,
            'cv_signed_date' => '2026-11-10',
        ]);
        $this->mockIdentityReviews(['Málaga Ortega']);

        $payload = app(CommercialCommissionDashboardService::class)->build('2026-11', false, true, false, false);
        $row = collect($payload['delegation_rows'])->firstWhere('delegation_name', 'Málaga Ortega');

        $this->assertArrayHasKey($santiagoId, $row['team_components']);
        $this->assertSame(1, data_get($row, 'team_components.'.$santiagoId.'.economic_operations'));
        $this->assertNotContains('economic_membership_unknown', collect(data_get($payload, 'diagnostics.store_manager_economic_reconciliation.status_counts', []))->keys()->all());
        $this->assertSame('malaga-ortega', $row['store_manager_target_key']);
    }

    public function test_jimmy_authorized_attribution_keeps_physical_stores_separate_and_moves_economics_to_villareal(): void
    {
        CarbonImmutable::setTestNow('2026-12-19 12:00:00');
        config(['commercial_commissions.salesforce_employment_date_field' => 'CreatedDate']);
        $jimmyId = '005Qx00000IwzFHIAZ';
        $this->seedIdentityTarget('castellon', 'Castellón', 'MANAGER-CASTELLON');
        $this->seedIdentityTarget('villareal', 'Villarreal', 'MANAGER-VILLAREAL');
        SalesforceUser::query()->create([
            'salesforce_id' => $jimmyId,
            'name' => 'Jimmy Alvarado',
            'profile_name' => 'Compra/Venta',
            'user_delegation' => 'Castellón',
            'is_active' => true,
            'created_date' => '2024-01-01 09:00:00',
            'employment_date' => '2024-01-01',
            'employment_date_field' => 'CreatedDate',
            'employment_date_source' => 'salesforce.User.CreatedDate',
            'employment_date_evidence_status' => 'approved',
        ]);
        foreach ([['JIMMY-PHYSICAL-CAST', 'Castellón'], ['JIMMY-PHYSICAL-VILL', 'Villarreal']] as [$id, $store]) {
            SalesforceOpportunity::query()->create([
                'salesforce_id' => $id,
                'name' => 'Entrega Jimmy '.$store,
                'stage_name' => 'Cerrada ganada',
                'record_type_name' => 'Venta',
                'owner_id' => $jimmyId,
                'owner_name' => 'Jimmy Alvarado',
                'owner_is_active' => true,
                'delivery_store' => 'HR Motor '.$store,
                'garantia_total' => 5000.0,
                'financial_commission' => 12000.0,
                'cv_signed' => true,
                'cv_signed_date' => '2026-11-10',
            ]);
        }
        $this->mockIdentityReviews(['Castellón', 'Villarreal']);

        $payload = app(CommercialCommissionDashboardService::class)->build('2026-11', false, true, false, false);
        $castellon = collect($payload['delegation_rows'])->firstWhere('delegation_name', 'Castellón');
        $villareal = collect($payload['delegation_rows'])->firstWhere('delegation_name', 'Villarreal');
        $component = data_get($villareal, 'team_components.'.$jimmyId);
        $reconciliation = collect(data_get($payload, 'diagnostics.store_manager_economic_reconciliation.rows', []))
            ->where('economic_identity_representative_id', $jimmyId)
            ->values();

        $this->assertSame(1, $castellon['deliveries_count']);
        $this->assertSame(1, $villareal['deliveries_count']);
        $this->assertNotNull($component);
        $this->assertSame('economic_attribution_exception', $component['economic_attribution_status']);
        $this->assertSame(2, $component['economic_operations']);
        $this->assertSame(['castellon', 'villareal'], $component['physical_delivery_store_keys']);
        $this->assertCount(2, $reconciliation);
        $this->assertTrue($reconciliation->every(fn (array $row): bool => $row['status'] === 'economic_attribution_exception'));
        $this->assertTrue($reconciliation->every(fn (array $row): bool => $row['physical_store_keys'] !== []));
        $this->assertArrayNotHasKey($jimmyId, $castellon['team_components']);
        $this->assertSame('empty_justified', $castellon['store_manager_economic_team_status']);
        $this->assertSame(0.0, $castellon['store_manager_economic_team_subtotal']);
        $this->assertSame('estimated_provisional', $castellon['store_manager_operational_status']);
        $this->assertTrue($castellon['store_manager_operational_complete']);
        $this->assertNotNull($castellon['store_manager_operational_total']);
        $this->assertFalse($castellon['store_manager_local_status'] === 'calculated');
    }

    public function test_ernesto_equivalent_accounts_are_one_manager_exempt_economic_identity_and_are_deduplicated_by_opportunity(): void
    {
        CarbonImmutable::setTestNow('2026-12-19 12:00:00');
        config(['commercial_commissions.salesforce_employment_date_field' => 'CreatedDate']);
        $primaryId = '005Qx00000L0XPhIAN';
        $secondaryId = '005Qx00000IjVTaIAN';
        $this->seedIdentityTarget('rivas', 'Rivas', $primaryId, 'Ernesto Sánchez');
        foreach ([
            [$primaryId, 'Ernesto Sánchez', true, 'Compra/Venta'],
            [$secondaryId, 'Ernesto Sanchez Comunidad', false, 'Comerciales Partner Community'],
        ] as [$id, $name, $active, $profile]) {
            $attributes = [
                'name' => $name,
                'profile_name' => $profile,
                'user_delegation' => 'Rivas',
                'is_active' => $active,
                'created_date' => '2024-01-01 09:00:00',
                'employment_date' => '2024-01-01',
                'employment_date_field' => 'CreatedDate',
                'employment_date_source' => 'salesforce.User.CreatedDate',
                'employment_date_evidence_status' => 'approved',
            ];
            if ($id === $primaryId) {
                SalesforceUser::query()->where('salesforce_id', $id)->update($attributes);
            } else {
                SalesforceUser::query()->create(['salesforce_id' => $id, ...$attributes]);
            }
            $this->seedIdentityRosterMember($id, $name);
        }
        foreach (range(1, 15) as $index) {
            $ownerId = $index <= 8 ? $primaryId : $secondaryId;
            $id = 'ERNESTO-'.$index;
            SalesforceOpportunity::query()->create([
                'salesforce_id' => $id,
                'name' => 'Entrega Ernesto '.$id.' '.$ownerId,
                'stage_name' => 'Cerrada ganada',
                'record_type_name' => 'Venta',
                'owner_id' => $ownerId,
                'owner_name' => $ownerId === $primaryId ? 'Ernesto Sánchez' : 'Ernesto Sanchez Comunidad',
                'owner_is_active' => $ownerId === $primaryId,
                'delivery_store' => 'HR Motor Rivas',
                'garantia_total' => 5000.0,
                'financial_commission' => 12000.0,
                'cv_signed' => true,
                'cv_signed_date' => '2026-11-10',
            ]);
        }
        $this->mockIdentityReviews(['Rivas']);

        $payload = app(CommercialCommissionDashboardService::class)->build('2026-11', true, true, false, false);
        $row = collect($payload['delegation_rows'])->firstWhere('delegation_name', 'Rivas');
        $component = data_get($row, 'team_components.'.$primaryId);
        $summaryRows = collect($payload['summary_rows'] ?? []);

        $this->assertNotNull($component);
        $this->assertArrayNotHasKey($secondaryId, $row['team_components']);
        $this->assertSame([$primaryId, $secondaryId], $component['economic_identity_account_ids']);
        $this->assertSame('economic_attribution_exception', $component['economic_attribution_status']);
        $this->assertSame(15, $component['economic_operations']);
        $this->assertCount(15, array_unique($component['economic_operation_ids']));
        $this->assertSame(15, $component['deliveries']);
        $this->assertSame(0.0, $component['penalty']);
        $this->assertSame('exempt', $component['employment_status']);
        $this->assertSame('rivas', $component['economic_exception']['delegation_key']);
        $this->assertCount(1, $summaryRows->where('commercial_id', $primaryId));
        $this->assertCount(0, $summaryRows->where('commercial_id', $secondaryId));
        $this->assertSame(15, $summaryRows->firstWhere('commercial_id', $primaryId)['deliveries_count']);
    }

    public function test_confirmed_omar_and_marian_exclusions_do_not_enter_the_economic_roster(): void
    {
        $users = collect([
            SalesforceUser::query()->create([
                'salesforce_id' => '005Qx00000CWerRIAT',
                'name' => 'Omar Pitarch',
                'profile_name' => 'Compra/Venta',
                'user_delegation' => 'Rivas',
                'is_active' => true,
            ]),
            SalesforceUser::query()->create([
                'salesforce_id' => '005Qx00000Ia0K5IAJ',
                'name' => 'Omar Pitarch',
                'profile_name' => 'Comerciales Partner Community',
                'user_delegation' => 'Rivas',
                'is_active' => true,
            ]),
            SalesforceUser::query()->create([
                'salesforce_id' => '005Qx00000HnPLGIA3',
                'name' => 'Marian Andrei Turdean',
                'profile_name' => 'Compra/Venta',
                'user_delegation' => 'Fontellas',
                'is_active' => true,
            ]),
            SalesforceUser::query()->create([
                'salesforce_id' => '005Qx00000IRQQfIAP',
                'name' => 'Marian Andrei',
                'profile_name' => 'Comerciales Partner Community',
                'user_delegation' => 'Fontellas',
                'is_active' => true,
            ]),
        ]);

        $result = app(StoreManagerTeamRosterService::class)->resolveOperational(
            CarbonImmutable::parse('2026-11-01'),
            ['Rivas', 'Fontellas'],
            $users,
        );

        foreach (['rivas', 'fontellas'] as $delegationKey) {
            $this->assertArrayNotHasKey('005Qx00000CWerRIAT', $result[$delegationKey]['operational_members']);
            $this->assertArrayNotHasKey('005Qx00000Ia0K5IAJ', $result[$delegationKey]['operational_members']);
            $this->assertArrayNotHasKey('005Qx00000HnPLGIA3', $result[$delegationKey]['operational_members']);
            $this->assertArrayNotHasKey('005Qx00000IRQQfIAP', $result[$delegationKey]['operational_members']);
        }
    }

    private function seedIdentityTarget(
        string $storeKey,
        string $storeName,
        string $managerId,
        string $managerName = 'Jefe de tienda fixture',
    ): void {
        // Salesforce user IDs are stored in 18-character fields in production;
        // keep synthetic identities within that same schema contract for strict
        // MySQL/MariaDB runs.
        $managerId = substr($managerId, 0, 18);

        StoreManagerCommissionTarget::query()->create([
            'month' => '2026-11',
            'zone' => in_array($storeKey, ['castellon', 'villareal'], true) ? 'Levante' : 'Madrid',
            'store_key' => $storeKey,
            'store_name' => $storeName,
            'delivery_target' => 1,
            'purchase_target' => 1,
            'source_sha256' => hash('sha256', 'identity-'.$storeKey),
            'source_label' => 'fixture de identidad económica',
        ]);
        SalesforceUser::query()->create([
            'salesforce_id' => $managerId,
            'name' => $managerName,
            'profile_name' => 'Jefe de tienda',
            'user_delegation' => $storeName,
            'is_active' => true,
        ]);
        SalesforceDelegationManagerHistory::query()->create([
            'source_key' => 'identity-manager-'.$storeKey,
            'delegation_salesforce_id' => substr('STORE-'.$storeKey, 0, 18),
            'delegation_name' => $storeName,
            'delegation_key' => $storeKey,
            'manager_salesforce_user_id' => $managerId,
            'manager_name' => $managerName,
            'effective_at' => '2026-11-01 00:00:00',
            'coverage_from' => '2026-11-01 00:00:00',
            'coverage_to' => '2026-12-01 00:00:00',
            'observed_at' => '2026-11-30 23:59:00',
            'source' => 'fixture',
            'history_verified' => true,
        ]);
    }

    private function seedIdentityRosterMember(string $userId, string $name): void
    {
        CommercialCommissionRosterMember::query()->create([
            'month' => '2026-11',
            'delegation_key' => 'rivas',
            'delegation_name' => 'Rivas',
            'salesforce_user_id' => $userId,
            'member_name' => $name,
            'coverage_from' => '2026-11-01 00:00:00',
            'coverage_to' => '2026-12-01 00:00:00',
            'source' => 'fixture',
            'evidence_reference' => 'fixture-identity-roster-'.$userId,
            'recorded_by' => 'integration-test',
            'history_verified' => true,
        ]);
    }

    private function mockIdentityReviews(array $storeNames): void
    {
        $reviews = Mockery::mock(CommercialCommissionDelegationReviewsService::class);
        $reviews->shouldReceive('forMonthAndDelegations')->zeroOrMoreTimes()->andReturn(
            collect($storeNames)->mapWithKeys(fn (string $storeName): array => [$storeName => [
                'reviews_count' => 0,
                'average_rating' => null,
                'technical_status' => 'available',
                'fetched_at' => now()->toIso8601String(),
            ]])->all(),
        );
        $this->app->instance(CommercialCommissionDelegationReviewsService::class, $reviews);
    }

    private function seedStoreManagerFixture(): void
    {
        SalesforceUser::query()->create([
            'salesforce_id' => 'TEAM-1',
            'name' => 'Comercial fixture',
            'is_active' => true,
            'employment_date_evidence_status' => 'approved_missing_value',
        ]);
        SalesforceUser::query()->create([
            'salesforce_id' => 'TEAM-2',
            'name' => 'Comercial compartido',
            'is_active' => true,
            'employment_date_evidence_status' => 'approved_missing_value',
        ]);
        StoreManagerCommissionTarget::query()->create([
            'month' => '2026-10',
            'zone' => 'Norte',
            'store_key' => 'norte-test',
            'store_name' => 'Norte Test',
            'delivery_target' => 10,
            'purchase_target' => 10,
            'source_sha256' => hash('sha256', 'fixture'),
            'source_label' => 'fixture de integración',
        ]);

        foreach (range(1, 10) as $index) {
            SalesforceOpportunity::query()->create([
                'salesforce_id' => 'DELIVERY-'.$index,
                'name' => 'Entrega '.$index,
                'stage_name' => 'Cerrada ganada',
                'record_type_name' => 'Venta',
                'owner_id' => 'TEAM-1',
                'owner_name' => 'Comercial fixture',
                'owner_is_active' => true,
                'delivery_store' => 'HR Motor Norte Test',
                'garantia_total' => 350.0,
                'financial_commission' => 900.0,
                'importe_financiado' => 30000.0,
                'cv_signed' => true,
                'cv_signed_date' => '2026-10-10',
            ]);
            SalesforceOpportunity::query()->create([
                'salesforce_id' => 'PURCHASE-'.$index,
                'name' => 'Tasación '.$index,
                'stage_name' => 'Cerrada ganada',
                'record_type_name' => 'Tasacion',
                'owner_id' => 'PURCHASE-OWNER',
                'owner_is_active' => true,
                'purchase_appraisal_id' => 'APPRAISAL-'.$index,
                'purchase_delegation_id' => 'STORE-NORTE-1',
                'purchase_delegation_name' => 'Norte Test',
                'cv_signed' => true,
                'cv_signed_date' => '2026-10-21',
            ]);
        }

        HrEmploymentDate::query()->create([
            'salesforce_user_id' => 'TEAM-1',
            'corporate_email' => 'fixture@example.test',
            'effective_date' => '2026-01-01',
            'source_label' => 'fixture',
            'source_reference' => 'fixture-hr',
        ]);
        SalesforceDelegationManagerHistory::query()->create([
            'source_key' => 'fixture-manager',
            'delegation_salesforce_id' => 'STORE-NORTE-1',
            'delegation_name' => 'Norte Test',
            'delegation_key' => 'norte-test',
            'manager_salesforce_user_id' => 'MANAGER-1',
            'manager_name' => 'Jefe fixture',
            'effective_at' => '2026-10-01 00:00:00',
            'coverage_from' => '2026-10-01 00:00:00',
            'coverage_to' => '2026-11-01 00:00:00',
            'observed_at' => '2026-10-31 23:59:00',
            'source' => 'fixture',
            'history_verified' => true,
        ]);
        CommercialCommissionRosterMember::query()->create([
            'month' => '2026-10',
            'delegation_key' => 'norte-test',
            'delegation_name' => 'Norte Test',
            'salesforce_user_id' => 'TEAM-1',
            'member_name' => 'Comercial fixture',
            'coverage_from' => '2026-10-01 00:00:00',
            'coverage_to' => '2026-11-01 00:00:00',
            'source' => 'fixture',
            'evidence_reference' => 'fixture-roster',
            'recorded_by' => 'integration-test',
            'history_verified' => true,
        ]);

        $reviews = Mockery::mock(CommercialCommissionDelegationReviewsService::class);
        $reviews->shouldReceive('forMonthAndDelegations')->zeroOrMoreTimes()->andReturn([
            'Norte Test' => [
                'reviews_count' => 1,
                'average_rating' => 4.2,
                'technical_status' => 'available',
                'fetched_at' => now()->toIso8601String(),
            ],
        ]);
        $this->app->instance(CommercialCommissionDelegationReviewsService::class, $reviews);
    }

    private function seedBadajozStoreManagerFixture(): void
    {
        config(['commercial_commissions.salesforce_employment_date_field' => 'CreatedDate']);
        StoreManagerCommissionTarget::query()->create([
            'month' => '2026-11',
            'zone' => 'Sur',
            'store_key' => 'badajoz',
            'store_name' => 'Badajoz',
            'delivery_target' => 1,
            'purchase_target' => 1,
            'source_sha256' => hash('sha256', 'fixture-badajoz'),
            'source_label' => 'fixture de integración',
        ]);
        SalesforceUser::query()->create([
            'salesforce_id' => 'BADAJOZ-OWNER',
            'name' => 'Comercial Badajoz',
            'created_date' => '2025-01-01 09:00:00',
            'employment_date' => '2026-01-01',
            'employment_date_field' => 'CreatedDate',
            'employment_date_source' => 'salesforce.User.CreatedDate',
            'employment_date_evidence_status' => 'approved',
            'profile_name' => 'Compra/Venta',
            'user_delegation' => 'Badajoz',
            'is_active' => true,
        ]);
        SalesforceUser::query()->create([
            'salesforce_id' => 'BADAJOZ-MANAGER',
            'name' => 'Jefe Badajoz',
            'user_delegation' => 'Badajoz',
            'is_active' => true,
            'employment_date_evidence_status' => 'approved_missing_value',
        ]);
        SalesforceDelegationManagerHistory::query()->create([
            'source_key' => 'fixture-badajoz-manager',
            'delegation_salesforce_id' => 'STORE-BADAJOZ-1',
            'delegation_name' => 'Badajoz',
            'delegation_key' => 'badajoz',
            'manager_salesforce_user_id' => 'BADAJOZ-MANAGER',
            'manager_name' => 'Jefe Badajoz',
            'effective_at' => '2026-11-01 00:00:00',
            'coverage_from' => '2026-11-01 00:00:00',
            'coverage_to' => '2026-12-01 00:00:00',
            'observed_at' => '2026-11-30 23:59:00',
            'source' => 'fixture',
            'history_verified' => true,
        ]);
        CommercialCommissionRosterMember::query()->create([
            'month' => '2026-11',
            'delegation_key' => 'badajoz',
            'delegation_name' => 'Badajoz',
            'salesforce_user_id' => 'BADAJOZ-OWNER',
            'member_name' => 'Comercial Badajoz',
            'coverage_from' => '2026-11-01 00:00:00',
            'coverage_to' => '2026-12-01 00:00:00',
            'source' => 'fixture',
            'evidence_reference' => 'fixture-badajoz-roster',
            'recorded_by' => 'integration-test',
            'history_verified' => true,
        ]);
        SalesforceOpportunity::query()->create([
            'salesforce_id' => 'BADAJOZ-DELIVERY-1',
            'name' => 'Entrega Badajoz',
            'stage_name' => 'Cerrada ganada',
            'record_type_name' => 'Venta',
            'owner_id' => 'BADAJOZ-OWNER',
            'owner_name' => 'Comercial Badajoz',
            'owner_is_active' => true,
            'delivery_store' => 'HR Motor Badajoz',
            'garantia_total' => 3500.0,
            'financial_commission' => 9000.0,
            'cv_signed' => true,
            'cv_signed_date' => '2026-11-10',
        ]);
        SalesforceOpportunity::query()->create([
            'salesforce_id' => 'BADAJOZ-PURCHASE-1',
            'name' => 'Tasación Badajoz',
            'stage_name' => 'Cerrada ganada',
            'record_type_name' => 'Tasacion',
            'owner_id' => 'BADAJOZ-OWNER',
            'owner_name' => 'Comercial Badajoz',
            'owner_is_active' => true,
            'purchase_appraisal_id' => 'BADAJOZ-APPRAISAL-1',
            'purchase_delegation_id' => 'STORE-BADAJOZ-1',
            'purchase_delegation_name' => 'Badajoz',
            'cv_signed' => true,
            'cv_signed_date' => '2026-11-12',
        ]);
    }

    private function moveFixtureToNovember(): void
    {
        StoreManagerCommissionTarget::query()->where('store_key', 'norte-test')->update(['month' => '2026-11']);
        SalesforceOpportunity::query()->update(['cv_signed_date' => '2026-11-10']);
        CommercialCommissionRosterMember::query()->where('salesforce_user_id', 'TEAM-1')->update([
            'month' => '2026-11',
            'coverage_from' => '2026-11-01 00:00:00',
            'coverage_to' => '2026-12-01 00:00:00',
        ]);
        SalesforceDelegationManagerHistory::query()->where('source_key', 'fixture-manager')->update([
            'coverage_from' => '2026-11-01 00:00:00',
            'coverage_to' => '2026-12-01 00:00:00',
            'effective_at' => '2026-11-01 00:00:00',
            'observed_at' => '2026-11-30 23:59:00',
        ]);
    }

    private function addSecondRosterMember(): void
    {
        CommercialCommissionRosterMember::query()->create([
            'month' => '2026-10',
            'delegation_key' => 'norte-test',
            'delegation_name' => 'Norte Test',
            'salesforce_user_id' => 'TEAM-2',
            'member_name' => 'Comercial compartido',
            'coverage_from' => '2026-10-01 00:00:00',
            'coverage_to' => '2026-11-01 00:00:00',
            'source' => 'fixture',
            'evidence_reference' => 'fixture-roster-shared',
            'recorded_by' => 'integration-test',
            'history_verified' => true,
        ]);
        HrEmploymentDate::query()->create([
            'salesforce_user_id' => 'TEAM-2',
            'corporate_email' => 'fixture-two@example.test',
            'effective_date' => '2026-01-01',
            'source_label' => 'fixture',
            'source_reference' => 'fixture-hr-two',
        ]);
    }

    /** @return array<string, mixed> */
    private function seedApprovedOctoberTargets(): array
    {
        $reference = app(StoreManagerCommissionTargetService::class)->approvedReferenceForMonth('2026-10');
        $this->assertNotNull($reference);

        foreach ($reference['targets'] as $target) {
            StoreManagerCommissionTarget::query()->create([
                'month' => '2026-10',
                'zone' => $target['zone'],
                'store_key' => $target['store_key'],
                'store_name' => $target['store_name'],
                'delivery_target' => $target['target_deliveries'],
                'purchase_target' => $target['target_purchases'],
                'source_sha256' => $target['target_source']['sha256'],
                'source_label' => $target['target_source']['label'],
            ]);
        }

        return $reference;
    }

    /** @param array<int, array<string, mixed>> $targets
     * @return array<string, mixed>
     */
    private function storeManagerCandidateDashboard(
        array $targets,
        ?int $reviewsCount = 1,
        ?float $averageRating = 4.2,
        float $reviewAdjustment = 150.0,
    ): array {
        $rows = array_map(fn (array $target): array => [
            'delegation_name' => $target['store_name'],
            'store_manager_target_key' => $target['store_key'],
            'store_manager_plan' => 'october_2026',
            'store_manager_status' => 'calculated',
            'store_manager_issues' => [],
            'reviews_technical_status' => 'available',
            'reviews_fetched_at' => now()->toIso8601String(),
            'store_manager_history_status' => 'verified',
            'team_roster_status' => 'verified',
            'team_member_count' => 0,
            'target_deliveries' => $target['target_deliveries'],
            'target_purchases' => $target['target_purchases'],
            'reviews_count' => $reviewsCount,
            'reviews_average_rating' => $averageRating,
            'deliveries_count' => 0,
            'individual_deliveries_count' => 0,
            'shared_deliveries_count' => 0,
            'purchases_count' => 0,
            'store_deliveries_incentive' => 0.0,
            'store_purchases_incentive' => 0.0,
            'store_reviews_adjustment' => $reviewAdjustment,
            'team_components' => [],
            'team_subtotals' => [],
            'total_commission' => max(0.0, $reviewAdjustment),
        ], $targets);

        return [
            'delegation_rows' => $rows,
            'store_manager_targets' => $targets,
            'store_manager_target_keys' => array_column($targets, 'store_key'),
        ];
    }

    /** @param array<string, mixed> $dashboard */
    private function invokeStoreManagerCandidateValidation(array $dashboard, string $month = '2026-10'): void
    {
        $method = new \ReflectionMethod(CommercialCommissionClosureService::class, 'assertStoreManagerDashboardEconomicIntegrity');
        $method->setAccessible(true);
        $method->invoke(
            app(CommercialCommissionClosureService::class),
            $dashboard,
            $month,
            CommercialCommissionFormulaConfigService::VERSION,
        );
    }
}
