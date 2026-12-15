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

    public function test_command_filters_by_delegation_and_keeps_the_opportunity_id_in_economic_reconciliation(): void
    {
        $dashboard = Mockery::mock(CommercialCommissionDashboardService::class);
        $dashboard->shouldReceive('build')
            ->once()
            ->with('2026-11', false, true, false, false)
            ->andReturn([
                'month' => '2026-11',
                'ready' => false,
                'delegation_global_issues' => ['Incidencia común'],
                'delegation_rows' => [
                    [
                        'delegation_name' => 'Rivas',
                        'store_manager_target_key' => 'rivas',
                        'store_manager_salesforce_user_id' => '005Qx00000L0XPhIAN',
                        'store_manager_name' => 'Ernesto Sánchez',
                        'store_manager_operational_status' => 'partial',
                        'store_manager_operational_total' => null,
                        'store_manager_economic_issues' => ['Operación pendiente'],
                        'team_components' => [
                            '005Qx00000L0XPhIAN' => [
                                'salesforce_user_id' => '005Qx00000L0XPhIAN',
                                'member_name' => 'Ernesto Sánchez',
                                'economic_identity_representative_id' => '005Qx00000L0XPhIAN',
                                'economic_identity_account_ids' => ['005Qx00000L0XPhIAN', '005Qx00000IjVTaIAN'],
                            ],
                        ],
                    ],
                    [
                        'delegation_name' => 'Sevilla',
                        'store_manager_target_key' => 'sevilla',
                        'store_manager_operational_status' => 'calculated',
                        'team_components' => [
                            'USER-SEVILLA' => [
                                'salesforce_user_id' => 'USER-SEVILLA',
                                'economic_identity_representative_id' => 'USER-SEVILLA',
                                'economic_identity_account_ids' => ['USER-SEVILLA'],
                            ],
                        ],
                    ],
                ],
                'diagnostics' => [
                    'store_manager_economic_reconciliation' => [
                        'rows' => [
                            ['operation_id' => 'OP-RIVAS', 'owner_id' => '005Qx00000L0XPhIAN', 'status' => 'economic_membership_unknown'],
                            ['operation_id' => 'OP-SEVILLA', 'owner_id' => 'USER-SEVILLA', 'status' => 'economic_membership_unknown'],
                        ],
                        'pending_rows' => [
                            ['operation_id' => 'OP-RIVAS', 'owner_id' => '005Qx00000L0XPhIAN', 'status' => 'economic_membership_unknown'],
                            ['operation_id' => 'OP-SEVILLA', 'owner_id' => 'USER-SEVILLA', 'status' => 'economic_membership_unknown'],
                        ],
                    ],
                ],
            ]);
        $this->app->instance(CommercialCommissionDashboardService::class, $dashboard);

        $closure = Mockery::mock(CommercialCommissionClosureService::class);
        $closure->shouldReceive('status')->once()->andReturn(['status' => 'provisional']);
        $this->app->instance(CommercialCommissionClosureService::class, $closure);

        $this->artisan('commissions:diagnose-store-manager', [
            'month' => '2026-11',
            '--delegation' => ['Rivas'],
            '--identity' => ['005Qx00000IjVTaIAN'],
            '--pending-economic' => true,
        ])
            ->expectsOutputToContain('"stores":1')
            ->expectsOutputToContain('"opportunity_id":"OP-RIVAS"')
            ->doesntExpectOutputToContain('OP-SEVILLA')
            ->expectsOutputToContain('"global_issue_count":1')
            ->assertExitCode(0);
    }

    public function test_command_can_emit_global_incidents_without_repeating_store_rows(): void
    {
        $dashboard = Mockery::mock(CommercialCommissionDashboardService::class);
        $dashboard->shouldReceive('build')
            ->once()
            ->with('2026-11', false, true, false, false)
            ->andReturn([
                'month' => '2026-11',
                'ready' => false,
                'delegation_global_issues' => ['Incidencia común'],
                'delegation_rows' => [
                    ['delegation_name' => 'Rivas', 'store_manager_global_issues' => ['Incidencia común']],
                    ['delegation_name' => 'Sevilla', 'store_manager_global_issues' => ['Incidencia común']],
                ],
                'diagnostics' => [
                    'store_manager_economic_reconciliation' => [
                        'rows' => [
                            ['operation_id' => 'OP-RIVAS', 'owner_id' => 'OWNER-RIVAS'],
                            ['operation_id' => 'OP-SEVILLA', 'owner_id' => 'OWNER-SEVILLA'],
                        ],
                    ],
                ],
            ]);
        $this->app->instance(CommercialCommissionDashboardService::class, $dashboard);

        $closure = Mockery::mock(CommercialCommissionClosureService::class);
        $closure->shouldReceive('status')->once()->andReturn(['status' => 'provisional']);
        $this->app->instance(CommercialCommissionClosureService::class, $closure);

        $this->artisan('commissions:diagnose-store-manager', [
            'month' => '2026-11',
            '--global-incidents' => true,
        ])
            ->expectsOutputToContain('"global_incidents":["Incidencia común"]')
            ->expectsOutputToContain('"stores":0')
            ->doesntExpectOutputToContain('OP-RIVAS')
            ->doesntExpectOutputToContain('OP-SEVILLA')
            ->assertExitCode(0);
    }

    public function test_team_member_and_identity_conflict_filters_scope_the_compact_economic_projection(): void
    {
        $dashboard = Mockery::mock(CommercialCommissionDashboardService::class);
        $dashboard->shouldReceive('build')
            ->once()
            ->with('2026-11', false, true, false, false)
            ->andReturn([
                'month' => '2026-11',
                'ready' => false,
                'delegation_global_issues' => [],
                'delegation_rows' => [
                    [
                        'delegation_name' => 'Rivas',
                        'store_manager_target_key' => 'rivas',
                        'store_manager_identity_status' => 'conflict',
                        'store_manager_identity_issues' => ['Adscripción económica contradictoria'],
                        'team_components' => [
                            'TEAM-RIVAS' => [
                                'salesforce_user_id' => 'TEAM-RIVAS',
                                'member_name' => 'Comercial Rivas',
                                'economic_identity_representative_id' => 'TEAM-RIVAS',
                                'economic_identity_account_ids' => ['TEAM-RIVAS'],
                            ],
                        ],
                    ],
                    [
                        'delegation_name' => 'Sevilla',
                        'store_manager_target_key' => 'sevilla',
                        'store_manager_identity_status' => 'verified',
                        'team_components' => [
                            'TEAM-SEVILLA' => [
                                'salesforce_user_id' => 'TEAM-SEVILLA',
                                'member_name' => 'Comercial Sevilla',
                                'economic_identity_representative_id' => 'TEAM-SEVILLA',
                                'economic_identity_account_ids' => ['TEAM-SEVILLA'],
                            ],
                        ],
                    ],
                ],
                'diagnostics' => [
                    'store_manager_economic_reconciliation' => [
                        'rows' => [
                            [
                                'operation_id' => 'OP-RIVAS',
                                'owner_id' => 'TEAM-RIVAS',
                                'status' => 'double_attribution_risk',
                                'physical_store_keys' => ['rivas'],
                            ],
                            [
                                'operation_id' => 'OP-SEVILLA',
                                'owner_id' => 'TEAM-SEVILLA',
                                'status' => 'economic_team_attributed',
                                'physical_store_keys' => ['sevilla'],
                            ],
                        ],
                    ],
                ],
            ]);
        $this->app->instance(CommercialCommissionDashboardService::class, $dashboard);

        $closure = Mockery::mock(CommercialCommissionClosureService::class);
        $closure->shouldReceive('status')->once()->andReturn(['status' => 'provisional']);
        $this->app->instance(CommercialCommissionClosureService::class, $closure);

        $this->artisan('commissions:diagnose-store-manager', [
            'month' => '2026-11',
            '--team-member' => ['TEAM-RIVAS'],
            '--identity-conflicts' => true,
        ])
            ->expectsOutputToContain('"stores":1')
            ->expectsOutputToContain('"operation_id":"OP-RIVAS"')
            ->doesntExpectOutputToContain('OP-SEVILLA')
            ->expectsOutputToContain('"source_economic_operations_count":1')
            ->assertExitCode(0);
    }

    public function test_owner_filter_scopes_rows_and_economic_reconciliation_to_the_requested_identity(): void
    {
        $dashboard = Mockery::mock(CommercialCommissionDashboardService::class);
        $dashboard->shouldReceive('build')
            ->once()
            ->with('2026-11', false, true, false, false)
            ->andReturn([
                'month' => '2026-11',
                'ready' => true,
                'delegation_global_issues' => [],
                'delegation_rows' => [
                    [
                        'delegation_name' => 'Rivas',
                        'store_manager_target_key' => 'rivas',
                        'team_components' => [
                            'OWNER-RIVAS' => [
                                'salesforce_user_id' => 'OWNER-RIVAS',
                                'economic_identity_representative_id' => 'OWNER-RIVAS',
                                'economic_identity_account_ids' => ['OWNER-RIVAS'],
                            ],
                        ],
                    ],
                    [
                        'delegation_name' => 'Sevilla',
                        'store_manager_target_key' => 'sevilla',
                        'team_components' => [
                            'OWNER-SEVILLA' => [
                                'salesforce_user_id' => 'OWNER-SEVILLA',
                                'economic_identity_representative_id' => 'OWNER-SEVILLA',
                                'economic_identity_account_ids' => ['OWNER-SEVILLA'],
                            ],
                        ],
                    ],
                ],
                'diagnostics' => [
                    'store_manager_economic_reconciliation' => [
                        'rows' => [
                            [
                                'operation_id' => 'OP-RIVAS',
                                'owner_id' => 'OWNER-RIVAS',
                                'status' => 'economic_team_attributed',
                                'physical_store_keys' => ['rivas'],
                            ],
                            [
                                'operation_id' => 'OP-SEVILLA',
                                'owner_id' => 'OWNER-SEVILLA',
                                'status' => 'economic_team_attributed',
                                'physical_store_keys' => ['sevilla'],
                            ],
                        ],
                    ],
                ],
            ]);
        $dashboard->shouldReceive('reconcileStoreManagerOwnerDeliveries')
            ->once()
            ->with('2026-11', 'OWNER-RIVAS')
            ->andReturn(['read_only' => true, 'owner_id' => 'OWNER-RIVAS']);
        $this->app->instance(CommercialCommissionDashboardService::class, $dashboard);

        $closure = Mockery::mock(CommercialCommissionClosureService::class);
        $closure->shouldReceive('status')->once()->andReturn(['status' => 'provisional']);
        $this->app->instance(CommercialCommissionClosureService::class, $closure);

        $this->artisan('commissions:diagnose-store-manager', [
            'month' => '2026-11',
            '--owner' => 'OWNER-RIVAS',
        ])
            ->expectsOutputToContain('"stores":1')
            ->expectsOutputToContain('"operation_id":"OP-RIVAS"')
            ->doesntExpectOutputToContain('OP-SEVILLA')
            ->expectsOutputToContain('"owner_delivery_reconciliation"')
            ->assertExitCode(0);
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
