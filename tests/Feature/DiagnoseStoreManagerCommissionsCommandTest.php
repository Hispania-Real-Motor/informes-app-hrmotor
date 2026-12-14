<?php

namespace Tests\Feature;

use App\Services\Reports\CommercialCommissions\CommercialCommissionClosureService;
use App\Services\Reports\CommercialCommissions\CommercialCommissionDashboardService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery;
use Tests\TestCase;

class DiagnoseStoreManagerCommissionsCommandTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        Mockery::close();
        parent::tearDown();
    }

    public function test_command_emits_a_compact_read_only_store_diagnostic_without_materializing_targets(): void
    {
        $dashboard = Mockery::mock(CommercialCommissionDashboardService::class);
        $dashboard->shouldReceive('build')
            ->once()
            ->with('2026-11', false, true, false, false)
            ->andReturn([
                'month' => '2026-11',
                'ready' => false,
                'delegation_global_issues' => ['Compra pendiente'],
                'delegation_rows' => [[
                    'delegation_name' => 'A Coruña',
                    'store_manager_name' => 'Jefe cierre',
                    'store_manager_manager_operational_status' => 'verified_closing',
                    'store_manager_operational_source' => 'historical_closing_evidence',
                    'store_manager_operational_provisional' => false,
                    'store_manager_rotation_history_status' => 'partial',
                    'store_manager_alert' => 'Rotación auditada',
                    'deliveries_count' => 3,
                    'shared_deliveries_count' => 1,
                    'objective_reached' => false,
                    'objective_status' => 'not_applicable',
                    'objective_status_label' => 'Objetivo no aplicable',
                    'team_operational_member_count' => 2,
                    'team_operational_verified_member_count' => 2,
                    'team_provisional_member_count' => 0,
                    'team_external_participant_count' => 1,
                    'team_unresolved_participant_count' => 0,
                    'team_external_participants' => [
                        'USER-BILBAO' => [
                            'salesforce_user_id' => 'USER-BILBAO',
                            'member_name' => 'Comercial Bilbao',
                            'classification' => 'external_participant',
                            'economic_role' => 'secondary',
                            'owner_shared_deliveries' => 0,
                            'physical_shared_deliveries' => 1,
                            'pending_decision' => null,
                        ],
                    ],
                    'store_manager_partial_total' => 120.0,
                    'store_manager_partial_estimate_total' => 120.0,
                    'store_manager_operational_total' => null,
                    'total_commission' => null,
                    'reviews_technical_status' => 'remote_error',
                    'reviews_technical_reason' => 'remote_http_error',
                    'reviews_mapping_location' => 'HR Motor || Badajoz',
                    'reviews_remote_status' => 404,
                    'reviews_fetched_at' => null,
                    'reviews_count' => null,
                    'reviews_average_rating' => null,
                    'store_manager_display_status_code' => 'partial',
                    'store_manager_certification_issues' => [],
                    'store_manager_economic_issues' => ['Falta la reseña'],
                    'store_manager_membership_issues' => ['Atribución pendiente'],
                    'store_manager_blocking_membership_issues' => ['Atribución pendiente'],
                    'store_manager_uncertainty_issues' => [],
                    'store_manager_blocking_uncertainty_issues' => [],
                    'store_manager_global_issues' => ['Compra pendiente'],
                    'store_manager_created_date_exclusions' => [[
                        'salesforce_user_id' => 'USER-LATE',
                        'created_date' => '2026-12-01T09:00:00+00:00',
                        'period_end' => '2026-11-30',
                        'source' => 'salesforce.User.CreatedDate',
                        'reason' => 'created_after_period_without_period_evidence',
                        'historical_evidence_present' => false,
                    ]],
                    'store_manager_subtotal_pending_causes' => [
                        'USER-TEAM' => ['Falta la reseña'],
                    ],
                ]],
                'diagnostics' => [
                    'store_manager_delivery_reconciliation' => [
                        'target_missing_count' => 1,
                        'identity_error_count' => 0,
                        'target_missing_rows' => [['opportunity_id' => 'DELIVERY-SANTA', 'issue_category' => 'target_missing']],
                        'identity_error_rows' => [],
                    ],
                    'store_manager_economic_reconciliation' => [
                        'ready' => false,
                        'status_counts' => ['identity_unknown' => 1],
                        'pending_rows' => [['operation_id' => 'DELIVERY-UNKNOWN', 'status' => 'identity_unknown']],
                    ],
                ],
            ]);
        $this->app->instance(CommercialCommissionDashboardService::class, $dashboard);

        $closure = Mockery::mock(CommercialCommissionClosureService::class);
        $closure->shouldReceive('status')->once()->andReturn(['status' => 'provisional']);
        $this->app->instance(CommercialCommissionClosureService::class, $closure);

        $this->artisan('commissions:diagnose-store-manager', ['month' => '2026-11'])
            ->expectsOutputToContain('"read_only":true')
            ->expectsOutputToContain('"external_shared":1')
            ->expectsOutputToContain('"closure_status":"provisional"')
            ->expectsOutputToContain('"issues_by_category"')
            ->expectsOutputToContain('"created_date_exclusion_count":1')
            ->expectsOutputToContain('"operational_blocker_causes"')
            ->expectsOutputToContain('"partial_estimate":120')
            ->expectsOutputToContain('"objective":{"status":"not_applicable"')
            ->expectsOutputToContain('"technical_status":"remote_error"')
            ->expectsOutputToContain('"target_missing_count":1')
            ->expectsOutputToContain('"economic_reconciliation"')
            ->expectsOutputToContain('"identity_unknown":1')
            ->assertExitCode(0);
    }

    public function test_command_rejects_an_invalid_month(): void
    {
        $this->artisan('commissions:diagnose-store-manager', ['month' => 'noviembre'])
            ->expectsOutput('El mes debe tener formato YYYY-MM.')
            ->assertExitCode(2);
    }

    public function test_command_can_add_a_read_only_owner_universe_reconciliation(): void
    {
        $dashboard = Mockery::mock(CommercialCommissionDashboardService::class);
        $dashboard->shouldReceive('build')
            ->once()
            ->with('2026-11', false, true, false, false)
            ->andReturn([
                'month' => '2026-11',
                'ready' => true,
                'delegation_global_issues' => [],
                'delegation_rows' => [],
                'diagnostics' => [],
            ]);
        $dashboard->shouldReceive('reconcileStoreManagerOwnerDeliveries')
            ->once()
            ->with('2026-11', 'USER-TEAM')
            ->andReturn([
                'read_only' => true,
                'month' => '2026-11',
                'owner_id' => 'USER-TEAM',
                'counts' => ['commercial_individual_deliveries' => 12, 'physical_deliveries' => 12],
                'discrepancies' => [],
            ]);
        $this->app->instance(CommercialCommissionDashboardService::class, $dashboard);

        $closure = Mockery::mock(CommercialCommissionClosureService::class);
        $closure->shouldReceive('status')->once()->andReturn(['status' => 'provisional']);
        $this->app->instance(CommercialCommissionClosureService::class, $closure);

        $this->artisan('commissions:diagnose-store-manager', [
            'month' => '2026-11',
            '--owner' => 'USER-TEAM',
        ])
            ->expectsOutputToContain('"owner_delivery_reconciliation"')
            ->expectsOutputToContain('"commercial_individual_deliveries":12')
            ->assertExitCode(0);
    }
}
