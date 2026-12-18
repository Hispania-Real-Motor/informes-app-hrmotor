<?php

namespace Tests\Feature;

use App\Models\CommercialCommissionClosure;
use App\Models\CommercialCommissionSnapshot;
use App\Models\ReportUser;
use App\Services\Reports\CommercialCommissions\CommercialCommissionClosureService;
use App\Services\Reports\CommercialCommissions\CommercialCommissionDashboardService;
use App\Services\Reports\CommercialCommissions\CommercialCommissionSourceReadinessService;
use App\Services\Reports\CommercialCommissions\StoreManagerCommissionTargetService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Mockery;
use Tests\TestCase;

class ExceptionalDelegationsClosureTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $readiness = Mockery::mock(CommercialCommissionSourceReadinessService::class);
        $readiness->shouldReceive('inspect')->andReturnUsing(function (string $scope, string $month): array {
            $components = [
                'sales' => ['label' => 'Ventas', 'status' => 'ready', 'blocking' => false],
                'store_manager_targets' => ['label' => 'Objetivos', 'status' => 'ready', 'blocking' => false],
                'reviews' => ['label' => 'Reseñas', 'status' => 'ready', 'blocking' => false],
            ];

            return [
                'ready' => true,
                'components' => $components,
                'blocking' => [],
                'warnings' => [],
                'source_state' => $components,
            ];
        });
        $this->app->instance(CommercialCommissionSourceReadinessService::class, $readiness);
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    public function test_preparation_is_limited_to_november_and_creates_an_independent_immutable_snapshot(): void
    {
        CarbonImmutable::setTestNow('2026-12-19 10:00:00');
        $admin = $this->user(ReportUser::ROLE_ADMIN);
        $director = $this->user(ReportUser::ROLE_DIRECTOR);
        $dashboard = $this->delegationDashboard();
        $this->mockExceptionalDependencies($dashboard);
        $service = app(CommercialCommissionClosureService::class);

        $closure = $service->prepareExceptionalDelegations(
            '2026-11',
            'Autorización extraordinaria documentada por Dirección Comercial.',
            'DIR-2026-11-EXC',
            true,
            true,
            $admin,
        );

        $this->assertSame(
            CommercialCommissionClosure::SCOPE_DELEGATIONS_EXCEPTIONAL,
            $closure->closure_scope,
        );
        $this->assertSame(CommercialCommissionClosure::STATUS_PENDING_APPROVAL, $closure->status);
        $this->assertDatabaseMissing('commercial_commission_closures', [
            'month' => '2026-11',
            'closure_scope' => CommercialCommissionClosure::SCOPE_DELEGATIONS,
        ]);
        $this->assertEquals(
            100.0,
            data_get($closure->snapshots()->firstOrFail()->payload, 'exceptional.accepted_amounts.total'),
        );
        $this->assertNull(data_get($closure->snapshots()->firstOrFail()->payload, 'delegations.delegation_rows.1.total_commission'));
        $this->assertEquals(
            0.0,
            data_get($closure->snapshots()->firstOrFail()->payload, 'exceptional.accepted_amounts.rows.1.visible_amount'),
        );
        $this->assertDatabaseHas('commercial_commission_closure_events', [
            'closure_id' => $closure->id,
            'action' => 'exceptional_prepared',
            'report_user_id' => $admin->id,
        ]);

        $snapshotBeforeApproval = $closure->snapshots()->firstOrFail()->payload;
        $approved = $service->approveExceptionalDelegations(
            '2026-11',
            'Aprobación extraordinaria revisada y aceptada por Dirección.',
            'DIR-2026-11-APR',
            true,
            true,
            $director,
        );

        $this->assertSame(CommercialCommissionClosure::STATUS_DEFINITIVE, $approved->status);
        $this->assertSame(
            $snapshotBeforeApproval,
            $approved->snapshots()->firstOrFail()->payload,
            'La aprobación no debe mutar el snapshot original.',
        );
        $this->assertDatabaseHas('commercial_commission_closure_events', [
            'closure_id' => $approved->id,
            'action' => 'exceptional_approved',
            'report_user_id' => $director->id,
        ]);

        try {
            $service->prepareExceptionalDelegations(
                '2026-11',
                'Intento de sobrescritura de snapshot existente.',
                'DIR-2026-11-RETRY',
                true,
                true,
                $admin,
            );
            $this->fail('Una preparación extraordinaria existente debe ser inmutable.');
        } catch (ValidationException $exception) {
            $this->assertStringContainsString('inmutable', $exception->getMessage());
        }

        try {
            $service->prepareExceptionalDelegations(
                '2026-10',
                'Periodo fuera del alcance extraordinario.',
                'DIR-2026-10',
                true,
                true,
                $admin,
            );
            $this->fail('Octubre no debe aceptar la preparación extraordinaria.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('month', $exception->errors());
        }
    }

    public function test_unresolved_economic_incident_blocks_exception_without_deleting_the_original_evidence(): void
    {
        CarbonImmutable::setTestNow('2026-12-19 10:00:00');
        $admin = $this->user(ReportUser::ROLE_ADMIN);
        $dashboard = $this->delegationDashboard();
        $dashboard['delegation_rows'][0]['store_manager_economic_issues'] = ['Financiación pendiente no autorizada.'];
        $this->mockExceptionalDependencies($dashboard);

        try {
            app(CommercialCommissionClosureService::class)->prepareExceptionalDelegations(
                '2026-11',
                'Autorización extraordinaria documentada por Dirección Comercial.',
                'DIR-2026-11-BLOCK',
                true,
                true,
                $admin,
            );
            $this->fail('Una incidencia económica no autorizada debía bloquear.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('exceptional', $exception->errors());
        }

        $this->assertDatabaseCount('commercial_commission_closures', 0);
        $this->assertDatabaseCount('commercial_commission_closure_events', 0);
    }

    public function test_exceptional_preparation_requires_both_explicit_confirmations_and_stays_outside_ordinary_scopes(): void
    {
        CarbonImmutable::setTestNow('2026-12-19 10:00:00');
        $admin = $this->user(ReportUser::ROLE_ADMIN);
        $service = app(CommercialCommissionClosureService::class);

        $this->assertNotContains(
            CommercialCommissionClosure::SCOPE_DELEGATIONS_EXCEPTIONAL,
            CommercialCommissionClosure::CLOSABLE_SCOPES,
        );
        $this->assertNotContains(
            CommercialCommissionClosure::SCOPE_DELEGATIONS_EXCEPTIONAL,
            $service->availableScopes('2026-11'),
        );

        try {
            $service->prepareExceptionalDelegations(
                '2026-11',
                'Falta la confirmación extraordinaria completa.',
                'DIR-2026-11-CONF',
                false,
                true,
                $admin,
            );
            $this->fail('La aceptación provisional debe ser explícita.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('accept_provisional_amounts', $exception->errors());
        }

        try {
            $service->prepareExceptionalDelegations(
                '2026-11',
                'Falta la confirmación específica de Castellón.',
                'DIR-2026-11-CAST',
                true,
                false,
                $admin,
            );
            $this->fail('La confirmación de Castellón debe ser explícita.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('accept_castellon', $exception->errors());
        }

        $this->assertDatabaseCount('commercial_commission_closures', 0);
    }

    public function test_delegations_export_uses_the_exceptional_snapshot_without_rebuilding_live_data(): void
    {
        CarbonImmutable::setTestNow('2026-12-19 10:00:00');
        $admin = $this->user(ReportUser::ROLE_ADMIN);
        $row = [
            'delegation_name' => 'Rivas',
            'store_manager_name' => 'Jefe Rivas',
            'store_manager_plan' => 'october_2026',
            'target_deliveries' => 10,
            'deliveries_count' => 10,
            'individual_deliveries_count' => 10,
            'target_purchases' => 5,
            'purchases_count' => 5,
            'store_deliveries_incentive' => 20.0,
            'store_purchases_incentive' => 10.0,
            'store_reviews_adjustment' => 20.0,
            'reviews_count' => 3,
            'reviews_average_rating' => 5.0,
            'total_commission' => 50.0,
            'store_manager_partial_total' => null,
        ];
        $originalAmounts = [
            'total_commission' => 50.0,
            'total_bruto' => null,
            'total_final' => null,
            'total_commission_local_provisional' => null,
            'store_manager_operational_total' => null,
            'store_manager_partial_total' => null,
            'store_manager_partial_estimate_total' => null,
        ];
        $closure = CommercialCommissionClosure::query()->create([
            'month' => '2026-11',
            'closure_scope' => CommercialCommissionClosure::SCOPE_DELEGATIONS_EXCEPTIONAL,
            'status' => CommercialCommissionClosure::STATUS_PENDING_APPROVAL,
            'component_statuses' => ['sales' => true, 'store_manager_targets' => true, 'reviews' => true],
            'snapshot_version' => 1,
            'formula_version' => '2026-12-14.2',
            'data_cutoff_at' => now(),
        ]);
        CommercialCommissionSnapshot::query()->create([
            'closure_id' => $closure->id,
            'month' => '2026-11',
            'version' => 1,
            'formula_version' => '2026-12-14.2',
            'data_cutoff_at' => now(),
            'payload' => [
                'delegations' => [
                    'month' => '2026-11',
                    'delegation_rows' => [$row],
                ],
                'exceptional' => [
                    'mode' => CommercialCommissionClosureService::EXCEPTIONAL_SETTLEMENT_MODE,
                    'month' => '2026-11',
                    'accepted_amounts' => [
                        'rows' => [[
                            'store_key' => 'rivas',
                            'delegation' => 'Rivas',
                            'category' => 'calculated',
                            'visible_amount' => 50.0,
                            'source_field' => 'total_commission',
                            'original_amounts' => $originalAmounts,
                        ]],
                        'total' => 50.0,
                    ],
                    'proposed_visible_total' => 50.0,
                ],
            ],
            'source_state' => [],
            'created_at' => now(),
        ]);
        $dashboard = Mockery::mock(CommercialCommissionDashboardService::class);
        $dashboard->shouldNotReceive('build');
        $this->app->instance(CommercialCommissionDashboardService::class, $dashboard);

        $this->actingAsReportUser($admin)
            ->get('/informes/comisiones-comerciales/export/delegaciones.xlsx?month=2026-11')
            ->assertOk();
    }

    public function test_http_actions_keep_admin_preparation_director_approval_and_november_scope_restricted(): void
    {
        CarbonImmutable::setTestNow('2026-12-19 10:00:00');
        $admin = $this->user(ReportUser::ROLE_ADMIN);
        $director = $this->user(ReportUser::ROLE_DIRECTOR);
        $auditor = $this->user(ReportUser::ROLE_COMMISSION_AUDITOR);

        $this->actingAsReportUser($director)
            ->post('/informes/comisiones-comerciales/closure/prepare-exceptional-delegations', [
                'month' => '2026-11',
                'authorization_reason' => 'No autorizado',
                'authorization_reference' => 'NO',
                'accept_provisional_amounts' => '1',
                'accept_castellon' => '1',
            ])
            ->assertForbidden();

        $this->actingAsReportUser($admin)
            ->post('/informes/comisiones-comerciales/closure/prepare-exceptional-delegations', [
                'month' => '2026-12',
                'authorization_reason' => 'Periodo no autorizado para esta acción.',
                'authorization_reference' => 'DEC-2026',
                'accept_provisional_amounts' => '1',
                'accept_castellon' => '1',
            ])
            ->assertSessionHasErrors('month');

        $this->actingAsReportUser($auditor)
            ->post('/informes/comisiones-comerciales/closure/approve-exceptional-delegations', [
                'month' => '2026-11',
                'approval_reason' => 'Aprobación no autorizada.',
                'approval_reference' => 'NO',
                'accept_provisional_amounts' => '1',
                'accept_castellon' => '1',
            ])
            ->assertForbidden();
    }

    /** @param array<string, mixed> $dashboard */
    private function mockExceptionalDependencies(array $dashboard): void
    {
        $commercials = Mockery::mock(CommercialCommissionDashboardService::class);
        $commercials->shouldReceive('build')
            ->once()
            ->with('2026-11', false, true, false, false)
            ->andReturn($dashboard);
        $this->app->instance(CommercialCommissionDashboardService::class, $commercials);

        $targets = Mockery::mock(StoreManagerCommissionTargetService::class);
        $targets->shouldReceive('forMonth')->andReturn($dashboard['store_manager_targets']);
        $this->app->instance(StoreManagerCommissionTargetService::class, $targets);
    }

    /** @return array<string, mixed> */
    private function delegationDashboard(): array
    {
        $targetSource = [
            'sha256' => 'synthetic-targets',
            'label' => 'Objetivos noviembre 2026 de prueba',
            'type' => StoreManagerCommissionTargetService::SOURCE_TYPE_IMPORTED,
            'source_month' => '2026-11',
        ];
        $targets = [
            [
                'zone' => 'Norte',
                'store_key' => 'rivas',
                'store_name' => 'Rivas',
                'target_deliveries' => 10,
                'target_purchases' => 5,
                'target_source' => $targetSource,
            ],
            [
                'zone' => 'Levante',
                'store_key' => 'castellon',
                'store_name' => 'Castellón',
                'target_deliveries' => 10,
                'target_purchases' => 5,
                'target_source' => $targetSource,
            ],
        ];

        return [
            'month' => '2026-11',
            'ready' => true,
            'issues' => [],
            'warnings' => [],
            'delegation_global_issues' => [],
            'store_manager_targets' => $targets,
            'store_manager_target_keys' => ['rivas', 'castellon'],
            'diagnostics' => [
                'store_manager_economic_reconciliation' => [
                    'issues_by_store' => [],
                    'unassigned_pending_rows' => [],
                ],
            ],
            'delegation_rows' => [
                [
                    'delegation_name' => 'Rivas',
                    'store_manager_target_key' => 'rivas',
                    'store_manager_status' => 'calculated',
                    'store_manager_status_code' => 'calculated',
                    'store_manager_operational_status' => 'estimated_provisional',
                    'store_manager_economic_team_status' => 'populated',
                    'store_manager_certification_issues' => [],
                    'store_manager_economic_issues' => [],
                    'store_manager_membership_issues' => [],
                    'store_manager_blocking_membership_issues' => [],
                    'store_manager_uncertainty_issues' => [],
                    'store_manager_blocking_uncertainty_issues' => [],
                    'store_manager_identity_issues' => [],
                    'store_manager_global_issues' => [],
                    'total_commission' => 100.0,
                    'total_bruto' => 100.0,
                    'total_final' => 100.0,
                    'total_commission_local_provisional' => 100.0,
                    'store_manager_operational_total' => 100.0,
                    'store_manager_partial_total' => 100.0,
                    'store_manager_partial_estimate_total' => null,
                ],
                [
                    'delegation_name' => 'Castellón',
                    'store_manager_target_key' => 'castellon',
                    'store_manager_status' => 'pending_source',
                    'store_manager_status_code' => 'pending_economic',
                    'store_manager_operational_status' => 'partial',
                    'store_manager_economic_team_status' => 'empty_pending',
                    'store_manager_economic_team_empty_reason' => 'Equipo económico vacío pendiente: no existe evidencia suficiente para justificar la ausencia de miembros económicos en el periodo.',
                    'store_manager_certification_issues' => [],
                    'store_manager_economic_issues' => ['Equipo económico vacío pendiente: no existe evidencia suficiente para justificar la ausencia de miembros económicos en el periodo.'],
                    'store_manager_membership_issues' => [],
                    'store_manager_blocking_membership_issues' => [],
                    'store_manager_uncertainty_issues' => [],
                    'store_manager_blocking_uncertainty_issues' => [],
                    'store_manager_identity_issues' => [],
                    'store_manager_global_issues' => [],
                    'total_commission' => null,
                    'total_bruto' => null,
                    'total_final' => null,
                    'total_commission_local_provisional' => null,
                    'store_manager_operational_total' => null,
                    'store_manager_partial_total' => -150.0,
                    'store_manager_partial_estimate_total' => 0.0,
                ],
            ],
        ];
    }

    private function user(string $role): ReportUser
    {
        return ReportUser::query()->create([
            'name' => ucfirst($role),
            'email' => $role.'-'.uniqid().'@example.com',
            'password' => 'secret123',
            'role' => $role,
            'is_active' => true,
        ]);
    }

    private function actingAsReportUser(ReportUser $user): static
    {
        config()->set('services.informes_auth.enabled', true);

        return $this->withSession([
            'informes_authenticated' => true,
            'report_user_id' => $user->id,
            'report_user_email' => $user->email,
            'report_user_role' => $user->role,
        ]);
    }
}
