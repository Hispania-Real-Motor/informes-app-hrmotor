<?php

namespace Tests\Feature;

use App\Models\CommercialCommissionApprover;
use App\Models\CommercialCommissionClosure;
use App\Models\CommercialCommissionSnapshot;
use App\Models\ReportSyncRun;
use App\Models\ReportUser;
use App\Models\StoreManagerCommissionTarget;
use App\Services\Reports\CommercialCommissions\CommercialCommissionClosureService;
use App\Services\Reports\CommercialCommissions\CommercialCommissionDashboardService;
use App\Services\Reports\CommercialCommissions\CommercialCommissionFormulaConfigService;
use App\Services\Reports\CommercialCommissions\CommercialCommissionSourceReadinessService;
use App\Services\Reports\CommercialCommissions\StoreManagerCommissionTargetService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Mockery;
use PHPUnit\Framework\Attributes\DataProvider;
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
        CommercialCommissionApprover::query()->where('closure_scope', CommercialCommissionClosure::SCOPE_DELEGATIONS)->update([
            'report_user_id' => $director->id,
            'configured_at' => now(),
        ]);
        $fingerprint = $service->exceptionalDatasetFingerprint($dashboard);

        $closure = $service->prepareExceptionalDelegations(
            '2026-11',
            'Autorización extraordinaria documentada por Dirección Comercial.',
            'DIR-2026-11-EXC',
            $fingerprint,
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
        $this->assertSame(
            $fingerprint,
            $service->exceptionalDatasetFingerprint($snapshotBeforeApproval['delegations']),
            json_encode([$fingerprint, $service->exceptionalDatasetFingerprint($snapshotBeforeApproval['delegations'])], JSON_UNESCAPED_UNICODE),
        );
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
                $fingerprint,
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
                str_repeat('0', 64),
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
        $service = app(CommercialCommissionClosureService::class);

        try {
            app(CommercialCommissionClosureService::class)->prepareExceptionalDelegations(
                '2026-11',
                'Autorización extraordinaria documentada por Dirección Comercial.',
                'DIR-2026-11-BLOCK',
                $service->exceptionalDatasetFingerprint($dashboard),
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

    public function test_real_historical_incidents_allow_the_exceptional_35_delegation_flow_but_keep_ordinary_readiness_blocked(): void
    {
        CarbonImmutable::setTestNow('2026-12-19 10:00:00');
        $admin = $this->user(ReportUser::ROLE_ADMIN);
        $dashboard = $this->representativeProductionDashboard();
        $this->mockHistoricalAccreditationReadiness();
        $this->mockExceptionalDependenciesForRequests($dashboard);
        $service = app(CommercialCommissionClosureService::class);

        try {
            $service->prepare('2026-11', CommercialCommissionClosure::SCOPE_DELEGATIONS, $admin);
            $this->fail('El cierre ordinario debe seguir bloqueado por la readiness histórica no certificable.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('sources', $exception->errors());
        }

        $fingerprint = $service->exceptionalDatasetFingerprint($dashboard);
        $closure = $service->prepareExceptionalDelegations(
            '2026-11',
            'Autorización extraordinaria documentada por Dirección Comercial.',
            'DIR-2026-11-35-DELEGACIONES',
            $fingerprint,
            true,
            true,
            $admin,
        );

        $snapshot = $closure->snapshots()->firstOrFail()->payload;
        $rows = data_get($snapshot, 'delegations.delegation_rows', []);
        $accepted = data_get($snapshot, 'exceptional.accepted_amounts', []);
        $incidents = collect(data_get($snapshot, 'exceptional.original_incidents', []));
        $historicalMessages = $this->historicalAccreditationIssues();

        $this->assertSame(CommercialCommissionClosure::STATUS_PENDING_APPROVAL, $closure->status);
        $this->assertCount(35, $rows);
        $this->assertSame(35, $accepted['count']);
        $this->assertSame(16, collect($accepted['rows'])->where('category', 'calculated')->count());
        $this->assertSame(18, $accepted['provisional_count']);
        $this->assertSame(1780.0, (float) $accepted['total']);
        $this->assertSame([], $dashboard['delegation_global_issues']);
        $this->assertSame([], $incidents->where('type', 'global_reconciliation')->all());
        foreach ($historicalMessages as $message) {
            $this->assertTrue(
                $incidents->contains(fn (array $incident): bool => $incident['message'] === $message),
                'La incidencia histórica no se conservó: '.$message,
            );
        }

        $castellon = $incidents->where('delegation', 'Castellón')->where('type', 'authorized_castellon_exception')->first();
        $this->assertIsArray($castellon);
        $this->assertSame(
            0.0,
            (float) collect($accepted['rows'])->firstWhere('store_key', 'castellon')['visible_amount'],
        );
        $this->assertSame(true, data_get($closure->component_statuses, 'reviews'));
        $this->assertSame([], data_get($snapshot, 'delegations.delegation_global_issues'));
    }

    public function test_real_readiness_allows_only_authorized_local_messages_and_completes_the_http_flow(): void
    {
        CarbonImmutable::setTestNow('2026-12-19 10:00:00');
        $admin = $this->user(ReportUser::ROLE_ADMIN);
        $director = $this->user(ReportUser::ROLE_DIRECTOR);
        $dashboard = $this->representativeProductionDashboard();
        $operationalRows = collect($dashboard['delegation_rows'])
            ->whereIn('delegation_name', $this->productionOperationalDelegations())
            ->values();
        $this->assertCount(7, $operationalRows);
        $this->assertSame(4, $operationalRows->where('store_manager_operational_status', 'confirmed_closing')->count());
        $this->assertSame(3, $operationalRows->where('store_manager_operational_status', 'provisional_closing')->count());
        foreach (['store_manager_economic_issues', 'store_manager_membership_issues', 'store_manager_uncertainty_issues', 'store_manager_identity_issues', 'store_manager_global_issues'] as $field) {
            $this->assertTrue($operationalRows->every(fn (array $row): bool => ($row[$field] ?? []) === []));
        }
        $dashboard['delegation_rows'] = collect($dashboard['delegation_rows'])
            ->map(fn (array $row): array => [...$row, 'reviews_fetched_at' => now()->toIso8601String()])
            ->all();
        $this->seedRealNovemberReadiness($dashboard);
        $this->mockExceptionalDependenciesForRequests($dashboard);
        $this->app->instance(
            CommercialCommissionSourceReadinessService::class,
            new CommercialCommissionSourceReadinessService(app(CommercialCommissionFormulaConfigService::class)),
        );

        $readiness = app(CommercialCommissionSourceReadinessService::class)->inspect('delegations', '2026-11', $dashboard);
        $this->assertFalse($readiness['ready']);
        $this->assertCount(19, $readiness['local_pending_stores']);
        $this->assertCount(19, collect($readiness['blocking_details'])->where('type', 'local_store_manager'));
        $this->assertSame([], collect($readiness['blocking_details'])->where('type', 'source')->all());
        $this->assertSame([], $dashboard['delegation_global_issues']);
        $castellonReadinessDetail = collect($readiness['blocking_details'])
            ->first(fn (array $detail): bool => ($detail['type'] ?? null) === 'local_store_manager'
                && ($detail['delegation'] ?? null) === 'Castellón');
        $this->assertIsArray($castellonReadinessDetail);
        $this->assertSame(
            $dashboard['delegation_rows'][34]['store_manager_issues'],
            data_get($castellonReadinessDetail, 'underlying.store_manager_issues'),
        );

        $sourceBlockedDashboard = $dashboard;
        $sourceBlockedDashboard['delegation_rows'][0]['reviews_technical_status'] = 'remote_error';
        $sourceBlockedDashboard['delegation_rows'][0]['reviews_fetched_at'] = null;
        $sourceBlockedReadiness = app(CommercialCommissionSourceReadinessService::class)->inspect('delegations', '2026-11', $sourceBlockedDashboard);
        $this->assertFalse($sourceBlockedReadiness['ready']);
        $this->assertNotEmpty(collect($sourceBlockedReadiness['blocking_details'])->where('type', 'source')->where('component', 'reviews'));

        $service = app(CommercialCommissionClosureService::class);
        $fingerprint = $service->exceptionalDatasetFingerprint($dashboard);
        $adminPage = $this->actingAsReportUser($admin)
            ->get('/informes/comisiones-comerciales?month=2026-11&tab=delegations')
            ->assertOk()
            ->assertSee('Preparar excepcionalmente');
        $this->assertStringContainsString($fingerprint, $adminPage->getContent());
        $this->assertSame(1, substr_count($adminPage->getContent(), 'id="commission-management-title"'));
        $this->assertStringNotContainsString('exceptional-delegations-title', $adminPage->getContent());

        $this->actingAsReportUser($admin)
            ->post('/informes/comisiones-comerciales/closure/prepare-exceptional-delegations', [
                'month' => '2026-11',
                'authorization_reason' => 'Autorización extraordinaria validada con readiness real.',
                'authorization_reference' => 'DIR-2026-11-REAL-READINESS',
                'dataset_fingerprint' => $fingerprint,
                'accept_provisional_amounts' => '1',
                'accept_castellon' => '1',
            ])
            ->assertRedirect();

        $snapshot = CommercialCommissionSnapshot::query()->latest('id')->firstOrFail()->payload;
        $this->assertSame($fingerprint, data_get($snapshot, 'exceptional.dataset_fingerprint'));
        $this->assertSame($fingerprint, $service->exceptionalDatasetFingerprint(data_get($snapshot, 'delegations')));
        $acceptedTotal = data_get($snapshot, 'exceptional.accepted_amounts.total');
        $snapshotCastellon = collect(data_get($snapshot, 'delegations.delegation_rows', []))->firstWhere('store_manager_target_key', 'castellon');
        $this->assertSame(
            $dashboard['delegation_rows'][34]['store_manager_issues'],
            $snapshotCastellon['store_manager_issues'],
        );
        $snapshotProvisional = collect(data_get($snapshot, 'delegations.delegation_rows', []))->firstWhere('store_manager_target_key', 'synthetic-provisional-01');
        $this->assertSame(
            $dashboard['delegation_rows'][16]['store_manager_issues'],
            $snapshotProvisional['store_manager_issues'],
        );
        $snapshotOperationalRows = collect(data_get($snapshot, 'delegations.delegation_rows', []))
            ->whereIn('delegation_name', $this->productionOperationalDelegations())
            ->values();
        $this->assertCount(7, $snapshotOperationalRows);
        $this->assertTrue($snapshotOperationalRows->every(fn (array $row): bool => count($row['store_manager_operational_issues'] ?? []) === 1));
        $this->assertSame(
            $operationalRows->pluck('store_manager_operational_issues')->all(),
            $snapshotOperationalRows->pluck('store_manager_operational_issues')->all(),
        );

        $effectiveStatuses = $service->statuses('2026-11');
        $this->assertSame(CommercialCommissionClosure::STATUS_PENDING_APPROVAL, $effectiveStatuses['delegations']['effective_status']);
        $this->assertSame('Preparado excepcionalmente', $effectiveStatuses['delegations']['effective_status_label']);
        $this->assertSame(CommercialCommissionClosure::SCOPE_DELEGATIONS_EXCEPTIONAL, $effectiveStatuses['delegations']['effective_closure_scope']);

        CommercialCommissionApprover::query()->where('closure_scope', CommercialCommissionClosure::SCOPE_DELEGATIONS)->update([
            'report_user_id' => $director->id,
            'configured_at' => now(),
        ]);
        $this->actingAsReportUser($director)
            ->get('/informes/comisiones-comerciales?month=2026-11&tab=delegations')
            ->assertOk()
            ->assertSee('Snapshot congelado', false)
            ->assertSee('Aprobar excepcionalmente');

        $this->actingAsReportUser($director)
            ->post('/informes/comisiones-comerciales/closure/approve-exceptional-delegations', [
                'month' => '2026-11',
                'approval_reason' => 'Aprobación del snapshot extraordinario con readiness real.',
                'approval_reference' => 'DIR-2026-11-REAL-READINESS-APR',
                'accept_provisional_amounts' => '1',
                'accept_castellon' => '1',
            ])
            ->assertRedirect();

        $this->assertSame(
            CommercialCommissionClosure::STATUS_DEFINITIVE,
            CommercialCommissionClosure::query()
                ->where('closure_scope', CommercialCommissionClosure::SCOPE_DELEGATIONS_EXCEPTIONAL)
                ->value('status'),
        );
        $this->assertSame(
            (float) $acceptedTotal,
            (float) data_get(CommercialCommissionSnapshot::query()->latest('id')->firstOrFail()->payload, 'exceptional.accepted_amounts.total'),
        );
    }

    public function test_december_authorized_operational_flow_preserves_nulls_and_exports_the_frozen_amount(): void
    {
        CarbonImmutable::setTestNow('2027-01-19 10:00:00');
        $admin = $this->user(ReportUser::ROLE_ADMIN);
        $director = $this->user(ReportUser::ROLE_DIRECTOR);
        $dashboard = $this->decemberAuthorizedDashboard();
        $this->bindRealDecemberDashboard($dashboard);

        $readiness = app(CommercialCommissionSourceReadinessService::class)->inspect(
            'delegations',
            '2026-12',
            $dashboard,
        );
        $this->assertFalse($readiness['ready']);
        $this->assertSame(35, $readiness['local_pending_store_count']);
        $this->assertSame([], collect($readiness['blocking_details'])->where('type', 'source')->all());
        $this->assertSame([], $readiness['global_issues']);
        $this->assertSame(2, count($dashboard['delegation_rows'][16]['store_manager_operational_issues']));

        $service = app(CommercialCommissionClosureService::class);
        $fingerprint = $service->exceptionalDatasetFingerprint($dashboard);

        $this->actingAsReportUser($admin)
            ->post('/informes/comisiones-comerciales/closure/prepare', [
                'month' => '2026-12',
                'closure_scope' => CommercialCommissionClosure::SCOPE_DELEGATIONS,
            ])
            ->assertSessionHasErrors('sources');

        $this->actingAsReportUser($admin)
            ->get('/informes/comisiones-comerciales?month=2026-12&tab=delegations')
            ->assertOk()
            ->assertSee('Preparar excepcionalmente')
            ->assertSee('autorizar incidencia histórica', false)
            ->assertSee($fingerprint);

        $originalDashboard = $dashboard;
        $dashboard['delegation_rows'][0]['store_manager_operational_total'] = 31.0;
        $this->actingAsReportUser($admin)
            ->post('/informes/comisiones-comerciales/closure/prepare', [
                'month' => '2026-12',
                'closure_scope' => CommercialCommissionClosure::SCOPE_DELEGATIONS,
                'authorization_reason' => 'Autorización histórica de diciembre con evidencia operativa completa.',
                'authorization_reference' => 'DIR-2026-12-INTEGRITY',
                'dataset_fingerprint' => $fingerprint,
                'accept_historical_incidents' => '1',
            ])
            ->assertSessionHasErrors('dataset');
        $dashboard = $originalDashboard;
        $this->assertSame($fingerprint, $service->exceptionalDatasetFingerprint($dashboard));

        $this->actingAsReportUser($admin)
            ->post('/informes/comisiones-comerciales/closure/prepare', [
                'month' => '2026-12',
                'closure_scope' => CommercialCommissionClosure::SCOPE_DELEGATIONS,
                'authorization_reason' => 'Autorización histórica de diciembre con evidencia operativa completa.',
                'authorization_reference' => 'DIR-2026-12-INTEGRITY',
                'dataset_fingerprint' => $fingerprint,
                'accept_historical_incidents' => '1',
            ])
            ->assertSessionDoesntHaveErrors()
            ->assertRedirect();

        $closure = CommercialCommissionClosure::query()
            ->where(['month' => '2026-12', 'closure_scope' => CommercialCommissionClosure::SCOPE_DELEGATIONS])
            ->firstOrFail();
        $snapshot = $closure->snapshots()->where('version', $closure->snapshot_version)->firstOrFail();
        $rawPayload = $snapshot->payload;
        $rawRow = collect(data_get($rawPayload, 'delegations.delegation_rows', []))->firstWhere('store_manager_target_key', 'synthetic-provisional-01');
        $this->assertNull($rawRow['total_commission']);
        $this->assertSame('pending_source', $rawRow['store_manager_status']);
        $this->assertSame('pending', $rawRow['store_manager_history_status']);
        $this->assertSame(700.0, (float) data_get($rawPayload, 'delegations.closure_authorization.accepted_operational_total'));
        $this->assertSame(35, count(data_get($rawPayload, 'delegations.closure_authorization.accepted_operational_totals', [])));

        CommercialCommissionApprover::query()->where('closure_scope', CommercialCommissionClosure::SCOPE_DELEGATIONS)->update([
            'report_user_id' => $director->id,
            'configured_at' => now(),
        ]);
        $this->actingAsReportUser($director)
            ->get('/informes/comisiones-comerciales?month=2026-12&tab=delegations')
            ->assertOk()
            ->assertSee('Snapshot congelado', false)
            ->assertSee('Aprobar');

        $this->actingAsReportUser($director)
            ->post('/informes/comisiones-comerciales/closure/approve', [
                'month' => '2026-12',
                'closure_scope' => CommercialCommissionClosure::SCOPE_DELEGATIONS,
            ])
            ->assertRedirect();

        $closure->refresh();
        $this->assertSame(CommercialCommissionClosure::STATUS_DEFINITIVE, $closure->status);
        $displayPayload = app(CommercialCommissionClosureService::class)->definitiveSnapshot(
            '2026-12',
            CommercialCommissionClosure::SCOPE_DELEGATIONS,
        );
        $displayRow = collect(data_get($displayPayload, 'delegations.delegation_rows', []))->firstWhere('store_manager_target_key', 'synthetic-provisional-01');
        $this->assertNull($displayRow['total_commission']);
        $this->assertSame(20.0, (float) $displayRow['store_manager_display_total']);
        $this->assertSame('Autorizada históricamente', $displayRow['store_manager_display_status_label']);

        $dashboardMock = Mockery::mock(CommercialCommissionDashboardService::class);
        $dashboardMock->shouldNotReceive('build');
        $this->app->instance(CommercialCommissionDashboardService::class, $dashboardMock);
        $export = $this->actingAsReportUser($director)
            ->get('/informes/comisiones-comerciales/export/delegaciones.xlsx?month=2026-12')
            ->assertOk();
        $zip = new \ZipArchive;
        $this->assertTrue($zip->open($export->baseResponse->getFile()->getPathname()) === true);
        $sheet = (string) $zip->getFromName('xl/worksheets/sheet1.xml');
        $zip->close();
        $this->assertStringContainsString('Autorizada históricamente', $sheet);
        $this->assertStringContainsString('30', $sheet);
        $this->assertStringNotContainsString('999', $sheet);
        $this->assertSame(1, CommercialCommissionSnapshot::query()->count());
    }

    public function test_december_mixed_flow_authorizes_only_historical_rows_and_preserves_calculated_rows(): void
    {
        CarbonImmutable::setTestNow('2027-01-19 10:00:00');
        $admin = $this->user(ReportUser::ROLE_ADMIN);
        $director = $this->user(ReportUser::ROLE_DIRECTOR);
        $dashboard = $this->mixedDecemberDashboard();
        $this->bindRealDecemberDashboard($dashboard);

        $readiness = app(CommercialCommissionSourceReadinessService::class)->inspect(
            'delegations',
            '2026-12',
            $dashboard,
        );
        $this->assertFalse($readiness['ready']);
        $this->assertSame(19, $readiness['local_pending_store_count']);
        $this->assertCount(19, collect($readiness['blocking_details'])->where('type', 'local_store_manager'));
        $this->assertSame([], collect($readiness['blocking_details'])->where('type', 'source')->all());
        $this->assertSame([], $readiness['global_issues']);

        $service = app(CommercialCommissionClosureService::class);
        $fingerprint = $service->exceptionalDatasetFingerprint($dashboard);
        $this->actingAsReportUser($admin)
            ->post('/informes/comisiones-comerciales/closure/prepare', [
                'month' => '2026-12',
                'closure_scope' => CommercialCommissionClosure::SCOPE_DELEGATIONS,
            ])
            ->assertSessionHasErrors('sources');

        $this->actingAsReportUser($admin)
            ->post('/informes/comisiones-comerciales/closure/prepare', [
                'month' => '2026-12',
                'closure_scope' => CommercialCommissionClosure::SCOPE_DELEGATIONS,
                'authorization_reason' => 'Autorización histórica únicamente para las filas pendientes de diciembre.',
                'authorization_reference' => 'DIR-2026-12-MIXED',
                'dataset_fingerprint' => $fingerprint,
                'accept_historical_incidents' => '1',
            ])
            ->assertSessionDoesntHaveErrors()
            ->assertRedirect();

        $closure = CommercialCommissionClosure::query()
            ->where(['month' => '2026-12', 'closure_scope' => CommercialCommissionClosure::SCOPE_DELEGATIONS])
            ->firstOrFail();
        $snapshot = $closure->snapshots()->where('version', $closure->snapshot_version)->firstOrFail();
        $rawPayload = $snapshot->payload;
        $rawRows = collect(data_get($rawPayload, 'delegations.delegation_rows', []));
        $rawCalculated = $rawRows->firstWhere('store_manager_target_key', 'synthetic-calculated-01');
        $rawHistorical = $rawRows->firstWhere('store_manager_target_key', 'synthetic-provisional-01');

        $this->assertCount(35, $rawRows);
        $this->assertSame('calculated', $rawCalculated['store_manager_status']);
        $this->assertSame(20.0, (float) $rawCalculated['total_commission']);
        $this->assertNull($rawHistorical['total_commission']);
        $this->assertSame(19, count(data_get($rawPayload, 'delegations.closure_authorization.historical_store_keys', [])));
        $this->assertSame(19, count(data_get($rawPayload, 'delegations.closure_authorization.incidents', [])));
        $acceptedTotals = data_get($rawPayload, 'delegations.closure_authorization.accepted_totals', []);
        $this->assertSame(35, count($acceptedTotals));
        $this->assertSame(700.0, (float) data_get($rawPayload, 'delegations.closure_authorization.accepted_total'));
        $this->assertSame(700.0, (float) array_sum($acceptedTotals));
        $this->assertSame([], collect(data_get($rawPayload, 'delegations.closure_authorization.incidents', []))
            ->pluck('store_key')
            ->intersect($rawRows->take(16)->pluck('store_manager_target_key'))
            ->all());

        $this->assertDatabaseMissing('commercial_commission_closures', [
            'month' => '2026-11',
            'closure_scope' => CommercialCommissionClosure::SCOPE_DELEGATIONS_EXCEPTIONAL,
        ]);

        CommercialCommissionApprover::query()->where('closure_scope', CommercialCommissionClosure::SCOPE_DELEGATIONS)->update([
            'report_user_id' => $director->id,
            'configured_at' => now(),
        ]);
        $this->actingAsReportUser($director)
            ->post('/informes/comisiones-comerciales/closure/approve', [
                'month' => '2026-12',
                'closure_scope' => CommercialCommissionClosure::SCOPE_DELEGATIONS,
            ])
            ->assertRedirect();

        $displayPayload = app(CommercialCommissionClosureService::class)->definitiveSnapshot(
            '2026-12',
            CommercialCommissionClosure::SCOPE_DELEGATIONS,
        );
        $displayCalculated = collect(data_get($displayPayload, 'delegations.delegation_rows', []))
            ->firstWhere('store_manager_target_key', 'synthetic-calculated-01');
        $displayHistorical = collect(data_get($displayPayload, 'delegations.delegation_rows', []))
            ->firstWhere('store_manager_target_key', 'synthetic-provisional-01');
        $this->assertSame(20.0, (float) $displayCalculated['total_commission']);
        $this->assertSame('definitive', $displayCalculated['store_manager_display_status_code']);
        $this->assertNotSame('authorized_historical', $displayCalculated['store_manager_display_status_code']);
        $this->assertNull($displayHistorical['total_commission']);
        $this->assertSame(20.0, (float) $displayHistorical['store_manager_display_total']);
        $this->assertSame('Autorizada históricamente', $displayHistorical['store_manager_display_status_label']);

        $dashboardMock = Mockery::mock(CommercialCommissionDashboardService::class);
        $dashboardMock->shouldNotReceive('build');
        $this->app->instance(CommercialCommissionDashboardService::class, $dashboardMock);
        $export = $this->actingAsReportUser($director)
            ->get('/informes/comisiones-comerciales/export/delegaciones.xlsx?month=2026-12')
            ->assertOk();
        $zip = new \ZipArchive;
        $this->assertTrue($zip->open($export->baseResponse->getFile()->getPathname()) === true);
        $sheet = (string) $zip->getFromName('xl/worksheets/sheet1.xml');
        $zip->close();
        $this->assertStringContainsString('Autorizada históricamente', $sheet);
        $this->assertStringContainsString('20', $sheet);
        $this->assertStringNotContainsString('999', $sheet);
        $this->assertSame(1, CommercialCommissionSnapshot::query()->count());
    }

    public function test_december_mixed_flow_still_blocks_a_new_economic_incident(): void
    {
        CarbonImmutable::setTestNow('2027-01-19 10:00:00');
        $admin = $this->user(ReportUser::ROLE_ADMIN);
        $dashboard = $this->mixedDecemberDashboard();
        $dashboard['delegation_rows'][16]['store_manager_economic_issues'] = ['Financiación pendiente no autorizada.'];
        $dashboard['delegation_rows'][16]['store_manager_issues'] = [
            ...$dashboard['delegation_rows'][16]['store_manager_issues'],
            'Financiación pendiente no autorizada.',
        ];
        $this->bindRealDecemberDashboard($dashboard);
        $service = app(CommercialCommissionClosureService::class);

        $this->actingAsReportUser($admin)
            ->post('/informes/comisiones-comerciales/closure/prepare', [
                'month' => '2026-12',
                'closure_scope' => CommercialCommissionClosure::SCOPE_DELEGATIONS,
                'authorization_reason' => 'Intento de autorización con una incidencia económica nueva.',
                'authorization_reference' => 'DIR-2026-12-MIXED-BLOCKED',
                'dataset_fingerprint' => $service->exceptionalDatasetFingerprint($dashboard),
                'accept_historical_incidents' => '1',
            ])
            ->assertSessionHasErrors('authorization');

        $this->assertDatabaseCount('commercial_commission_closures', 0);
        $this->assertDatabaseCount('commercial_commission_snapshots', 0);
    }

    public function test_global_and_non_historical_economic_incidents_remain_blocking(): void
    {
        CarbonImmutable::setTestNow('2026-12-19 10:00:00');
        $admin = $this->user(ReportUser::ROLE_ADMIN);
        $dashboard = $this->delegationDashboard();
        $dashboard['delegation_rows'][0]['store_manager_economic_issues'] = ['Financiación no conciliada para la tienda.'];
        $dashboard['delegation_rows'][1]['store_manager_economic_issues'] = ['Garantía pendiente de verificación.'];
        $dashboard['delegation_global_issues'] = ['Conciliación global incompleta.'];
        $this->mockExceptionalDependenciesForRequests($dashboard);
        $service = app(CommercialCommissionClosureService::class);

        try {
            $service->prepareExceptionalDelegations(
                '2026-11',
                'Autorización extraordinaria documentada por Dirección Comercial.',
                'DIR-2026-11-BLOCKING',
                $service->exceptionalDatasetFingerprint($dashboard),
                true,
                true,
                $admin,
            );
            $this->fail('Las incidencias económicas y globales no autorizadas deben bloquear.');
        } catch (ValidationException $exception) {
            $errors = collect($exception->errors())->flatten()->all();
            $this->assertContains('Financiación no conciliada para la tienda.', $errors);
            $this->assertContains('Garantía pendiente de verificación.', $errors);
            $this->assertContains('Conciliación global incompleta.', $errors);
        }

        $this->assertDatabaseCount('commercial_commission_closures', 0);
    }

    public function test_castellon_requires_explicit_confirmation_even_with_production_aggregated_incidents(): void
    {
        CarbonImmutable::setTestNow('2026-12-19 10:00:00');
        $admin = $this->user(ReportUser::ROLE_ADMIN);
        $dashboard = $this->bindRealExceptionalDashboard($this->representativeProductionDashboard());
        $service = app(CommercialCommissionClosureService::class);

        try {
            $service->prepareExceptionalDelegations(
                '2026-11',
                'Autorización extraordinaria documentada por Dirección Comercial.',
                'DIR-2026-11-AGGREGATED-NO-CASTELLON',
                $service->exceptionalDatasetFingerprint($dashboard),
                true,
                false,
                $admin,
            );
            $this->fail('Castellón debe requerir una confirmación explícita aunque las incidencias agregadas estén autorizadas.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('accept_castellon', $exception->errors());
        }

        $this->assertDatabaseCount('commercial_commission_closures', 0);
    }

    #[DataProvider('unauthorizedProductionIssueScenarios')]
    public function test_production_aggregated_incidents_remain_fail_closed_when_not_structurally_authorized(string $scenario): void
    {
        CarbonImmutable::setTestNow('2026-12-19 10:00:00');
        $admin = $this->user(ReportUser::ROLE_ADMIN);
        $dashboard = $this->representativeProductionDashboard();
        $castellonIndex = 34;
        $provisionalIndex = 16;
        $unmirroredProvisionalIndex = 23;
        $unknownMessage = 'Mensaje agregado sin origen estructurado.';

        match ($scenario) {
            'economic' => $dashboard['delegation_rows'][$castellonIndex]['store_manager_economic_issues'][] = 'Financiación no conciliada para la tienda.',
            'identity' => $dashboard['delegation_rows'][$castellonIndex]['store_manager_identity_issues'][] = 'Identidad económica ambigua.',
            'membership' => $dashboard['delegation_rows'][$castellonIndex]['store_manager_membership_issues'][] = 'Pertenencia económica no autorizada.',
            'global' => $dashboard['delegation_rows'][$castellonIndex]['store_manager_global_issues'][] = 'Conciliación global local incompleta.',
            'operational' => $dashboard['delegation_rows'][$castellonIndex]['store_manager_operational_issues'][] = 'Incidencia operativa bloqueante.',
            'unknown_castellon' => $dashboard['delegation_rows'][$castellonIndex]['store_manager_issues'][] = $unknownMessage,
            'unknown_provisional' => $dashboard['delegation_rows'][$provisionalIndex]['store_manager_issues'][] = $unknownMessage,
            'unmirrored_historical' => $dashboard['delegation_rows'][$castellonIndex]['store_manager_issues'][] = $this->historicalAccreditationIssues()[3],
            'unmirrored_operational' => $dashboard['delegation_rows'][$unmirroredProvisionalIndex]['store_manager_operational_issues'][] = $this->authorizedOperationalIssueMessages()[0],
            'operational_missing_certification' => $dashboard['delegation_rows'][$unmirroredProvisionalIndex]['store_manager_operational_issues'][] = $this->authorizedOperationalIssueMessages()[0],
            'operational_missing_aggregated' => $dashboard['delegation_rows'][$unmirroredProvisionalIndex]['store_manager_operational_issues'][] = $this->authorizedOperationalIssueMessages()[0],
            default => throw new \InvalidArgumentException('Escenario no reconocido: '.$scenario),
        };
        if ($scenario === 'economic') {
            $dashboard['delegation_rows'][$castellonIndex]['store_manager_issues'][] = 'Financiación no conciliada para la tienda.';
        }
        if ($scenario === 'operational_missing_certification') {
            $dashboard['delegation_rows'][$unmirroredProvisionalIndex]['store_manager_operational_issues'][] = $this->authorizedOperationalIssueMessages()[0];
            $dashboard['delegation_rows'][$unmirroredProvisionalIndex]['store_manager_issues'][] = $this->authorizedOperationalIssueMessages()[0];
        }
        if ($scenario === 'operational_missing_aggregated') {
            $dashboard['delegation_rows'][$unmirroredProvisionalIndex]['store_manager_operational_issues'][] = $this->authorizedOperationalIssueMessages()[0];
            $dashboard['delegation_rows'][$unmirroredProvisionalIndex]['store_manager_certification_issues'][] = $this->authorizedOperationalIssueMessages()[0];
        }

        $dashboard = $this->bindRealExceptionalDashboard($dashboard);
        $service = app(CommercialCommissionClosureService::class);

        try {
            $service->prepareExceptionalDelegations(
                '2026-11',
                'Autorización extraordinaria documentada por Dirección Comercial.',
                'DIR-2026-11-AGGREGATED-BLOCK-'.$scenario,
                $service->exceptionalDatasetFingerprint($dashboard),
                true,
                true,
                $admin,
            );
            $this->fail('La incidencia no autorizada debe bloquear: '.$scenario);
        } catch (ValidationException $exception) {
            $this->assertNotEmpty($exception->errors(), 'Debe conservarse el bloqueo para '.$scenario.'.');
        }

        $this->assertDatabaseCount('commercial_commission_closures', 0);
    }

    /** @return array<string, array{0: string}> */
    public static function unauthorizedProductionIssueScenarios(): array
    {
        return [
            'economic' => ['economic'],
            'identity' => ['identity'],
            'membership' => ['membership'],
            'global' => ['global'],
            'operational' => ['operational'],
            'unknown castellon' => ['unknown_castellon'],
            'unknown provisional' => ['unknown_provisional'],
            'unmirrored historical' => ['unmirrored_historical'],
            'unmirrored operational' => ['unmirrored_operational'],
            'operational missing certification' => ['operational_missing_certification'],
            'operational missing aggregate' => ['operational_missing_aggregated'],
        ];
    }

    public function test_preparation_rejects_a_dataset_changed_between_display_and_post(): void
    {
        CarbonImmutable::setTestNow('2026-12-19 10:00:00');
        $admin = $this->user(ReportUser::ROLE_ADMIN);
        $currentDashboard = $this->delegationDashboard();
        $originalDashboard = $currentDashboard;
        $commercials = Mockery::mock(CommercialCommissionDashboardService::class);
        $commercials->shouldReceive('build')
            ->withAnyArgs()
            ->andReturnUsing(function () use (&$currentDashboard): array {
                return $currentDashboard;
            });
        $this->app->instance(CommercialCommissionDashboardService::class, $commercials);
        $targets = Mockery::mock(StoreManagerCommissionTargetService::class);
        $targets->shouldReceive('forMonth')->withAnyArgs()->andReturn($originalDashboard['store_manager_targets']);
        $this->app->instance(StoreManagerCommissionTargetService::class, $targets);
        $service = app(CommercialCommissionClosureService::class);
        $fingerprint = $service->exceptionalDatasetFingerprint($originalDashboard);
        $currentDashboard['delegation_rows'][0]['total_commission'] = 999.0;

        try {
            $service->prepareExceptionalDelegations(
                '2026-11',
                'Autorización extraordinaria documentada por Dirección Comercial.',
                'DIR-2026-11-FINGERPRINT',
                $fingerprint,
                true,
                true,
                $admin,
            );
            $this->fail('Un cambio económico entre la pantalla y el POST debe exigir una nueva revisión.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('dataset', $exception->errors());
        }

        $this->assertDatabaseCount('commercial_commission_closures', 0);
    }

    public function test_ordinary_and_exceptional_delegations_liquidations_cannot_coexist(): void
    {
        CarbonImmutable::setTestNow('2026-12-19 10:00:00');
        $admin = $this->user(ReportUser::ROLE_ADMIN);
        $dashboard = $this->delegationDashboard();
        $this->mockExceptionalDependenciesForRequests($dashboard);
        $service = app(CommercialCommissionClosureService::class);
        $fingerprint = $service->exceptionalDatasetFingerprint($dashboard);

        $ordinary = CommercialCommissionClosure::query()->create([
            'month' => '2026-11',
            'closure_scope' => CommercialCommissionClosure::SCOPE_DELEGATIONS,
            'status' => CommercialCommissionClosure::STATUS_PENDING_APPROVAL,
            'component_statuses' => ['sales' => true],
            'snapshot_version' => 1,
            'formula_version' => '2026-12-14.2',
            'data_cutoff_at' => now(),
        ]);

        try {
            $service->prepareExceptionalDelegations(
                '2026-11',
                'Autorización extraordinaria documentada por Dirección Comercial.',
                'DIR-2026-11-ORDINARY-FIRST',
                $fingerprint,
                true,
                true,
                $admin,
            );
            $this->fail('Una liquidación ordinaria existente debe impedir la extraordinaria.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('closure_scope', $exception->errors());
        }

        $this->assertDatabaseHas('commercial_commission_closures', ['id' => $ordinary->id]);
        $this->assertDatabaseCount('commercial_commission_closures', 1);
    }

    public function test_http_flow_binds_admin_preparation_and_director_approval_to_the_frozen_snapshot(): void
    {
        CarbonImmutable::setTestNow('2026-12-19 10:00:00');
        $admin = $this->user(ReportUser::ROLE_ADMIN);
        $director = $this->user(ReportUser::ROLE_DIRECTOR);
        $dashboard = $this->representativeProductionDashboard();
        $this->mockExceptionalDependenciesForRequests($dashboard);
        $service = app(CommercialCommissionClosureService::class);

        $adminPage = $this->actingAsReportUser($admin)
            ->get('/informes/comisiones-comerciales?month=2026-11&tab=delegations')
            ->assertOk()
            ->assertSee('Preparar excepcionalmente')
            ->assertSee('La confirmación queda vinculada a la huella del dataset mostrado', false);
        $fingerprint = $service->exceptionalDatasetFingerprint($dashboard);
        $this->assertStringContainsString($fingerprint, $adminPage->getContent());

        $this->actingAsReportUser($admin)
            ->post('/informes/comisiones-comerciales/closure/prepare-exceptional-delegations', [
                'month' => '2026-11',
                'authorization_reason' => 'Autorización extraordinaria documentada por Dirección Comercial.',
                'authorization_reference' => 'DIR-2026-11-HTTP',
                'dataset_fingerprint' => $fingerprint,
                'accept_provisional_amounts' => '1',
                'accept_castellon' => '1',
            ])
            ->assertRedirect();

        $acceptedBeforeApproval = data_get(
            CommercialCommissionSnapshot::query()->latest('id')->firstOrFail()->payload,
            'exceptional.accepted_amounts.total',
        );
        CommercialCommissionApprover::query()->where('closure_scope', CommercialCommissionClosure::SCOPE_DELEGATIONS)->update([
            'report_user_id' => $director->id,
            'configured_at' => now(),
        ]);

        $directorPage = $this->actingAsReportUser($director)
            ->get('/informes/comisiones-comerciales?month=2026-11&tab=delegations')
            ->assertOk()
            ->assertSee('Snapshot congelado', false)
            ->assertSee('Aprobar excepcionalmente');

        $this->actingAsReportUser($director)
            ->post('/informes/comisiones-comerciales/closure/approve-exceptional-delegations', [
                'month' => '2026-11',
                'approval_reason' => 'Aprobación extraordinaria revisada y aceptada por Dirección.',
                'approval_reference' => 'DIR-2026-11-HTTP-APR',
                'accept_provisional_amounts' => '1',
                'accept_castellon' => '1',
            ])
            ->assertRedirect();

        $this->assertSame(
            CommercialCommissionClosure::STATUS_DEFINITIVE,
            CommercialCommissionClosure::query()
                ->where('closure_scope', CommercialCommissionClosure::SCOPE_DELEGATIONS_EXCEPTIONAL)
                ->value('status'),
        );
        $this->assertSame(
            (float) $acceptedBeforeApproval,
            (float) data_get(CommercialCommissionSnapshot::query()->latest('id')->firstOrFail()->payload, 'exceptional.accepted_amounts.total'),
        );
        $this->assertStringContainsString('Aprobar excepcionalmente', $directorPage->getContent());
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
                str_repeat('0', 64),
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
                str_repeat('0', 64),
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
        $snapshotFingerprint = app(CommercialCommissionClosureService::class)->exceptionalDatasetFingerprint([
            'month' => '2026-11',
            'store_manager_targets' => [],
            'delegation_rows' => [$row],
        ]);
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
                    'dataset_fingerprint' => $snapshotFingerprint,
                ],
            ],
            'source_state' => [],
            'created_at' => now(),
        ]);
        $dashboard = Mockery::mock(CommercialCommissionDashboardService::class);
        $dashboard->shouldNotReceive('build');
        $this->app->instance(CommercialCommissionDashboardService::class, $dashboard);

        $export = $this->actingAsReportUser($admin)
            ->get('/informes/comisiones-comerciales/export/delegaciones.xlsx?month=2026-11')
            ->assertOk();
        $zip = new \ZipArchive;
        $this->assertTrue($zip->open($export->baseResponse->getFile()->getPathname()) === true);
        $sheet = (string) $zip->getFromName('xl/worksheets/sheet1.xml');
        $zip->close();
        $this->assertStringContainsString('Extraordinaria', $sheet);
        $this->assertStringContainsString('no certificación técnica', $sheet);
        $this->assertStringContainsString('50', $sheet);

        $commercialDashboard = Mockery::mock(CommercialCommissionDashboardService::class);
        $commercialDashboard->shouldReceive('build')->withAnyArgs()->andReturn([
            'month' => '2026-11',
            'month_label' => 'noviembre 2026',
            'ready' => true,
            'issues' => [],
            'warnings' => [],
            'summary_rows' => [],
            'delegation_rows' => [$row],
            'delegation_global_issues' => [],
        ]);
        $this->app->instance(CommercialCommissionDashboardService::class, $commercialDashboard);

        $callCenterDashboard = Mockery::mock('App\\Services\\Reports\\CallCenterCommissions\\CallCenterCommissionDashboardService');
        $callCenterDashboard->shouldReceive('build')->withAnyArgs()->andReturn(['summary_rows' => []]);
        $this->app->instance('App\\Services\\Reports\\CallCenterCommissions\\CallCenterCommissionDashboardService', $callCenterDashboard);

        $contactCenterDashboard = Mockery::mock('App\\Services\\Reports\\ContactCenterCommissions\\ContactCenterCommissionDashboardService');
        $contactCenterDashboard->shouldReceive('build')->withAnyArgs()->andReturn([
            'ready' => true,
            'summary_rows' => [[
                'agent_name' => 'Agente sintético',
                'salesforce_user_id' => '005synthetic',
                'salesforce_created_date' => '2026-01-01',
                'conversion_threshold' => null,
                'conversion_percent' => null,
                'delivery_incentive' => 0,
                'company_delivery_target' => 10,
                'company_compliance_percent' => 0,
                'company_bonus' => 0,
                'final_total' => 0,
                'certifiable' => true,
            ]],
            'responsible_contact_center' => [
                'company_delivery_target' => 10,
                'compliance_percent' => 0,
                'base_amount' => 0,
                'additional_deliveries' => 0,
                'additional_amount' => 0,
                'final_total' => 0,
                'certifiable' => true,
            ],
        ]);
        $this->app->instance('App\\Services\\Reports\\ContactCenterCommissions\\ContactCenterCommissionDashboardService', $contactCenterDashboard);

        $areaManagerDashboard = Mockery::mock('App\\Services\\Reports\\AreaManagerCommissions\\AreaManagerCommissionDashboardService');
        $areaManagerDashboard->shouldReceive('build')->withAnyArgs()->andReturn(['summary_rows' => []]);
        $this->app->instance('App\\Services\\Reports\\AreaManagerCommissions\\AreaManagerCommissionDashboardService', $areaManagerDashboard);

        $financialDashboard = Mockery::mock('App\\Services\\Reports\\FinancialCommissions\\FinancialCommissionDashboardService');
        $financialDashboard->shouldReceive('build')->withAnyArgs()->andReturn([
            'month' => '2026-11',
            'ready' => true,
            'issues' => [],
            'summary_rows' => [],
        ]);
        $this->app->instance('App\\Services\\Reports\\FinancialCommissions\\FinancialCommissionDashboardService', $financialDashboard);

        $fullExport = $this->actingAsReportUser($admin)
            ->get('/informes/comisiones-comerciales/export/comisiones.xlsx?month=2026-11')
            ->assertOk();
        $zip = new \ZipArchive;
        $this->assertTrue($zip->open($fullExport->baseResponse->getFile()->getPathname()) === true);
        $fullSheet = (string) $zip->getFromName('xl/worksheets/sheet2.xml');
        $zip->close();
        $this->assertStringContainsString('Extraordinaria', $fullSheet);
        $this->assertStringContainsString('no certificación técnica', $fullSheet);
        $this->assertStringContainsString('50', $fullSheet);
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

    /** @param array<string, mixed> $dashboard */
    private function mockExceptionalDependenciesForRequests(array $dashboard): void
    {
        $commercials = Mockery::mock(CommercialCommissionDashboardService::class);
        $commercials->shouldReceive('build')->withAnyArgs()->andReturn($dashboard);
        $this->app->instance(CommercialCommissionDashboardService::class, $commercials);

        $targets = Mockery::mock(StoreManagerCommissionTargetService::class);
        $targets->shouldReceive('forMonth')->withAnyArgs()->andReturn($dashboard['store_manager_targets']);
        $this->app->instance(StoreManagerCommissionTargetService::class, $targets);
    }

    private function mockHistoricalAccreditationReadiness(): void
    {
        $messages = $this->historicalAccreditationIssues();
        $readiness = Mockery::mock(CommercialCommissionSourceReadinessService::class);
        $readiness->shouldReceive('inspect')->withAnyArgs()->andReturnUsing(function () use ($messages): array {
            $components = [
                'sales' => ['label' => 'Ventas', 'status' => 'ready', 'blocking' => false],
                'store_manager_targets' => ['label' => 'Objetivos', 'status' => 'ready', 'blocking' => false],
                'reviews' => [
                    'label' => 'Reseñas',
                    'status' => 'blocked',
                    'blocking' => true,
                    'message' => $messages[0],
                ],
            ];

            return [
                'ready' => false,
                'components' => $components,
                'blocking' => $messages,
                'warnings' => [],
                'source_state' => $components,
            ];
        });
        $this->app->instance(CommercialCommissionSourceReadinessService::class, $readiness);
    }

    /** @param array<string, mixed> $dashboard */
    private function seedRealNovemberReadiness(array $dashboard): void
    {
        ReportSyncRun::query()->create([
            'dataset' => 'salesforce_opportunities',
            'source' => 'salesforce',
            'status' => 'completed',
            'period_start_at' => '2026-11-01 00:00:00',
            'period_end_at' => '2026-12-01 00:00:00',
            'started_at' => now()->subMinute(),
            'completed_at' => now(),
            'timezone' => config('app.timezone'),
            'stats' => ['queried' => 35, 'stored' => 35],
        ]);

        foreach ($dashboard['store_manager_targets'] as $target) {
            StoreManagerCommissionTarget::query()->create([
                'month' => '2026-11',
                'zone' => $target['zone'],
                'store_key' => $target['store_key'],
                'store_name' => $target['store_name'],
                'delivery_target' => $target['target_deliveries'],
                'purchase_target' => $target['target_purchases'],
                'source_sha256' => hash('sha256', (string) data_get($target, 'target_source.sha256')),
                'source_label' => (string) data_get($target, 'target_source.label', 'Fixture readiness real'),
                'source_type' => (string) data_get($target, 'target_source.type', StoreManagerCommissionTargetService::SOURCE_TYPE_IMPORTED),
                'source_month' => '2026-11',
            ]);
        }
    }

    /** @param array<string, mixed> $dashboard
     * @return array<string, mixed>
     */
    private function bindRealExceptionalDashboard(array $dashboard): array
    {
        $dashboard['delegation_rows'] = collect($dashboard['delegation_rows'] ?? [])
            ->map(fn (array $row): array => [...$row, 'reviews_fetched_at' => now()->toIso8601String()])
            ->all();
        $this->seedRealNovemberReadiness($dashboard);
        $this->mockExceptionalDependenciesForRequests($dashboard);
        $this->app->instance(
            CommercialCommissionSourceReadinessService::class,
            new CommercialCommissionSourceReadinessService(app(CommercialCommissionFormulaConfigService::class)),
        );
        $this->app->forgetInstance(CommercialCommissionClosureService::class);

        return $dashboard;
    }

    /** @param array<string, mixed> $dashboard */
    private function bindRealDecemberDashboard(array &$dashboard): void
    {
        $this->seedRealDecemberReadiness($dashboard);

        $commercials = Mockery::mock(CommercialCommissionDashboardService::class);
        $commercials->shouldReceive('build')
            ->withAnyArgs()
            ->andReturnUsing(function () use (&$dashboard): array {
                return $dashboard;
            });
        $this->app->instance(CommercialCommissionDashboardService::class, $commercials);
        $this->app->instance(
            CommercialCommissionSourceReadinessService::class,
            new CommercialCommissionSourceReadinessService(app(CommercialCommissionFormulaConfigService::class)),
        );
        $this->app->forgetInstance(StoreManagerCommissionTargetService::class);
        $this->app->forgetInstance(CommercialCommissionClosureService::class);
    }

    /** @param array<string, mixed> $dashboard */
    private function seedRealDecemberReadiness(array $dashboard): void
    {
        ReportSyncRun::query()->create([
            'dataset' => 'salesforce_opportunities',
            'source' => 'salesforce',
            'status' => 'completed',
            'period_start_at' => '2026-12-01 00:00:00',
            'period_end_at' => '2027-01-01 00:00:00',
            'started_at' => now()->subMinute(),
            'completed_at' => now(),
            'timezone' => config('app.timezone'),
            'stats' => ['queried' => 35, 'stored' => 35],
        ]);

        foreach ($dashboard['store_manager_targets'] as $target) {
            StoreManagerCommissionTarget::query()->create([
                'month' => '2026-12',
                'zone' => $target['zone'],
                'store_key' => $target['store_key'],
                'store_name' => $target['store_name'],
                'delivery_target' => $target['target_deliveries'],
                'purchase_target' => $target['target_purchases'],
                'source_sha256' => (string) data_get($target, 'target_source.sha256'),
                'source_label' => (string) data_get($target, 'target_source.label', 'Fixture readiness diciembre'),
                'source_type' => (string) data_get($target, 'target_source.type', StoreManagerCommissionTargetService::SOURCE_TYPE_IMPORTED),
                'source_month' => '2026-12',
            ]);
        }
    }

    /** @return array<string, mixed> */
    private function decemberAuthorizedDashboard(): array
    {
        $dashboard = $this->representativeProductionDashboard();
        $historicalIssue = 'Adscripción histórica del equipo no verificada para el periodo.';
        $operationalIssue = 'La confirmacion de cierre no acredita retrospectivamente la cobertura completa del mes.';
        $dashboard['month'] = '2026-12';
        $dashboard['month_label'] = 'diciembre de 2026';
        $dashboard['store_manager_targets'] = collect($dashboard['store_manager_targets'])
            ->map(function (array $target): array {
                $target['source_month'] = '2026-12';
                $target['target_deliveries'] = 11;
                $target['target_purchases'] = 6;
                $target['target_source']['source_month'] = '2026-12';

                return $target;
            })
            ->all();
        $dashboard['delegation_rows'] = collect($dashboard['delegation_rows'])
            ->values()
            ->map(function (array $row, int $index) use ($historicalIssue, $operationalIssue): array {
                $isOperationalRow = $index >= 16;
                $isCalculatedRow = ! $isOperationalRow;
                $issues = $isOperationalRow ? [$historicalIssue, $operationalIssue] : [$historicalIssue];

                return [
                    ...$row,
                    'reviews_fetched_at' => now()->toIso8601String(),
                    'store_manager_status' => 'pending_source',
                    'store_manager_status_code' => 'pending_historical_accreditation',
                    'store_manager_local_status_code' => 'pending_historical_accreditation',
                    'store_manager_operational_status' => $isCalculatedRow ? 'calculated' : 'provisional_closing',
                    'store_manager_economic_team_status' => 'populated',
                    'store_manager_history_status' => 'pending',
                    'team_roster_status' => 'pending',
                    'store_manager_certification_issues' => $issues,
                    'store_manager_issues' => $issues,
                    'store_manager_economic_issues' => [],
                    'store_manager_membership_issues' => [],
                    'store_manager_blocking_membership_issues' => [],
                    'store_manager_uncertainty_issues' => [],
                    'store_manager_blocking_uncertainty_issues' => [],
                    'store_manager_identity_issues' => [],
                    'store_manager_global_issues' => [],
                    'store_manager_operational_issues' => $isOperationalRow
                        ? [$operationalIssue, $operationalIssue]
                        : [],
                    'store_manager_operational_complete' => true,
                    'store_manager_operational_total' => 20.0,
                    'store_manager_salesforce_user_id' => '005DEC'.str_pad((string) ($index + 1), 9, '0', STR_PAD_LEFT),
                    'store_manager_identity_status' => 'resolved',
                    'store_manager_plan' => 'october_2026',
                    'target_deliveries' => 11,
                    'deliveries_count' => 11,
                    'individual_deliveries_count' => 11,
                    'shared_deliveries_count' => 0,
                    'target_purchases' => 6,
                    'purchases_count' => 6,
                    'store_deliveries_incentive' => 110.0,
                    'store_purchases_incentive' => 60.0,
                    'store_reviews_adjustment' => -150.0,
                    'reviews_count' => 0,
                    'reviews_average_rating' => null,
                    'reviews_technical_status' => 'available',
                    'team_components' => [],
                    'team_subtotals' => [],
                    'team_member_count' => 0,
                    'total_commission' => $isCalculatedRow ? 20.0 : null,
                    'total_bruto' => $isCalculatedRow ? 20.0 : null,
                    'total_final' => $isCalculatedRow ? 20.0 : null,
                    'total_commission_local_provisional' => $isCalculatedRow ? 20.0 : null,
                    'store_manager_partial_total' => 20.0,
                    'store_manager_partial_estimate_total' => null,
                ];
            })
            ->all();
        $dashboard['store_manager_target_keys'] = collect($dashboard['delegation_rows'])
            ->pluck('store_manager_target_key')
            ->values()
            ->all();
        $dashboard['issues'] = [];
        $dashboard['delegation_global_issues'] = [];

        return $dashboard;
    }

    /** @return array<string, mixed> */
    private function mixedDecemberDashboard(): array
    {
        $dashboard = $this->decemberAuthorizedDashboard();
        $dashboard['delegation_rows'] = collect($dashboard['delegation_rows'])
            ->values()
            ->map(function (array $row, int $index): array {
                if ($index >= 16) {
                    return $row;
                }

                return [
                    ...$row,
                    'store_manager_status' => 'calculated',
                    'store_manager_status_code' => 'calculated',
                    'store_manager_local_status' => 'calculated_provisional',
                    'store_manager_local_status_code' => 'calculated',
                    'store_manager_operational_status' => 'calculated',
                    'store_manager_history_status' => 'verified',
                    'team_roster_status' => 'verified',
                    'store_manager_certification_issues' => [],
                    'store_manager_issues' => [],
                    'store_manager_economic_issues' => [],
                    'store_manager_membership_issues' => [],
                    'store_manager_blocking_membership_issues' => [],
                    'store_manager_uncertainty_issues' => [],
                    'store_manager_blocking_uncertainty_issues' => [],
                    'store_manager_operational_issues' => [],
                    'store_manager_identity_issues' => [],
                    'store_manager_global_issues' => [],
                ];
            })
            ->all();

        return $dashboard;
    }

    /** @return array<int, string> */
    private function historicalAccreditationIssues(): array
    {
        return [
            'La adscripción del equipo contiene evidencia no verificada; cada intervalo debe quedar acreditado.',
            'El usuario Salesforce 005SYNTHETIC no tiene cobertura histórica verificada continua para el periodo.',
            'La confirmacion de cierre no acredita retrospectivamente la cobertura completa del mes.',
            'La asignacion provisional de cierre no acredita retrospectivamente la cobertura completa del mes.',
            'La adscripción histórica no contiene miembros verificables.',
            'Adscripción histórica del equipo no verificada para el periodo.',
        ];
    }

    /** @return array<int, string> */
    private function authorizedOperationalIssueMessages(): array
    {
        return [
            'La confirmacion de cierre no acredita retrospectivamente la cobertura completa del mes.',
            'La asignacion provisional de cierre no acredita retrospectivamente la cobertura completa del mes.',
        ];
    }

    /** @return array<int, string> */
    private function productionOperationalDelegations(): array
    {
        return [
            'Badalona',
            'Girona',
            'Lliçà de Vall',
            'Málaga Almacha',
            'Málaga Ortega',
            'Málaga Santa Bárbara',
            'Villalba',
        ];
    }

    /** @return array<string, mixed> */
    private function representativeProductionDashboard(): array
    {
        $targetSource = [
            'sha256' => 'synthetic-production-regression-targets',
            'label' => 'Objetivos sintéticos de regresión noviembre 2026',
            'type' => StoreManagerCommissionTargetService::SOURCE_TYPE_IMPORTED,
            'source_month' => '2026-11',
        ];
        $targets = [];
        $rows = [];
        $keys = [];
        for ($index = 1; $index <= 16; $index++) {
            $key = 'synthetic-calculated-'.str_pad((string) $index, 2, '0', STR_PAD_LEFT);
            $name = 'Delegación calculada '.str_pad((string) $index, 2, '0', STR_PAD_LEFT);
            $keys[] = $key;
            $targets[] = [
                'zone' => 'Sintética',
                'store_key' => $key,
                'store_name' => $name,
                'target_deliveries' => 10,
                'target_purchases' => 5,
                'target_source' => $targetSource,
            ];
            $rows[] = $this->syntheticDelegationRow($name, $key, [
                'store_manager_status' => 'calculated',
                'store_manager_status_code' => 'calculated',
                'store_manager_operational_status' => 'calculated',
                'store_manager_economic_team_status' => 'populated',
                'total_commission' => 100.0,
                'total_bruto' => 100.0,
                'total_final' => 100.0,
                'total_commission_local_provisional' => 100.0,
                'store_manager_operational_total' => 100.0,
            ]);
        }
        $historicalMessages = $this->historicalAccreditationIssues();
        $operationalMessages = $this->authorizedOperationalIssueMessages();
        $operationalDelegations = $this->productionOperationalDelegations();
        $castellonEmptyTeamIssue = 'Equipo económico vacío pendiente: no existe evidencia suficiente para justificar la ausencia de miembros económicos en el periodo.';
        for ($index = 1; $index <= 18; $index++) {
            $key = 'synthetic-provisional-'.str_pad((string) $index, 2, '0', STR_PAD_LEFT);
            $isProductionOperationalCase = $index <= count($operationalDelegations);
            $isProvisionalClosing = $isProductionOperationalCase && $index > 4;
            $name = $isProductionOperationalCase
                ? $operationalDelegations[$index - 1]
                : 'Delegación provisional '.str_pad((string) $index, 2, '0', STR_PAD_LEFT);
            $historicalIssue = $isProductionOperationalCase
                ? ($isProvisionalClosing ? $operationalMessages[1] : $operationalMessages[0])
                : $historicalMessages[($index - 1) % count($historicalMessages)];
            $operationalOverrides = $isProductionOperationalCase
                ? [
                    'store_manager_operational_status' => $isProvisionalClosing ? 'provisional_closing' : 'confirmed_closing',
                    'store_manager_closing_status' => $isProvisionalClosing ? 'provisional' : 'confirmed',
                    'store_manager_operational_source' => $isProvisionalClosing
                        ? 'business_provisional_closing_confirmation'
                        : 'business_closing_confirmation',
                    'store_manager_operational_provisional' => true,
                    'store_manager_operational_issues' => [$historicalIssue],
                ]
                : [];
            $keys[] = $key;
            $targets[] = [
                'zone' => 'Sintética',
                'store_key' => $key,
                'store_name' => $name,
                'target_deliveries' => 10,
                'target_purchases' => 5,
                'target_source' => $targetSource,
            ];
            $rows[] = $this->syntheticDelegationRow($name, $key, [
                'store_manager_status' => 'pending_source',
                'store_manager_status_code' => 'pending_historical_accreditation',
                'store_manager_operational_status' => 'estimated_provisional',
                'store_manager_economic_team_status' => 'populated',
                'store_manager_certification_issues' => [$historicalIssue],
                'store_manager_issues' => [$historicalIssue],
                'store_manager_operational_total' => 10.0,
                'total_commission_local_provisional' => 10.0,
                ...$operationalOverrides,
            ]);
        }
        $castellonKey = 'castellon';
        $targets[] = [
            'zone' => 'Levante',
            'store_key' => $castellonKey,
            'store_name' => 'Castellón',
            'target_deliveries' => 10,
            'target_purchases' => 5,
            'target_source' => $targetSource,
        ];
        $keys[] = $castellonKey;
        $rows[] = $this->syntheticDelegationRow('Castellón', $castellonKey, [
            'store_manager_status' => 'pending_source',
            'store_manager_status_code' => 'pending_economic',
            'store_manager_operational_status' => 'partial',
            'store_manager_economic_team_status' => 'empty_pending',
            'store_manager_economic_team_empty_reason' => $castellonEmptyTeamIssue,
            'store_manager_certification_issues' => array_slice($historicalMessages, 0, 3),
            'store_manager_economic_issues' => [$castellonEmptyTeamIssue],
            'store_manager_issues' => [...array_slice($historicalMessages, 0, 3), $castellonEmptyTeamIssue],
            'store_manager_partial_total' => -150.0,
            'store_manager_partial_estimate_total' => 0.0,
        ]);

        return [
            'month' => '2026-11',
            'month_label' => 'noviembre de 2026',
            'ready' => false,
            'issues' => [],
            'warnings' => [],
            'delegation_global_issues' => [],
            'store_manager_targets' => $targets,
            'store_manager_target_keys' => $keys,
            'summary_rows' => [],
            'diagnostics' => [
                'opportunities_total' => 0,
                'reviews_count' => 0,
                'sales_count' => 0,
                'purchases_count' => 0,
                'operations_count' => 0,
                'shared_sales_count' => 0,
                'store_manager_economic_reconciliation' => [
                    'issues_by_store' => [],
                    'unassigned_pending_rows' => [],
                ],
            ],
            'delegation_rows' => $rows,
        ];
    }

    /** @param array<string, mixed> $overrides
     * @return array<string, mixed>
     */
    private function syntheticDelegationRow(string $name, string $key, array $overrides = []): array
    {
        return array_replace([
            'delegation_name' => $name,
            'store_manager_name' => 'Jefe sintético '.$name,
            'store_manager_target_key' => $key,
            'target_deliveries' => 10,
            'deliveries_count' => 10,
            'individual_deliveries_count' => 10,
            'target_purchases' => 5,
            'purchases_count' => 5,
            'store_deliveries_incentive' => 0.0,
            'store_purchases_incentive' => 0.0,
            'store_reviews_adjustment' => 0.0,
            'reviews_count' => 0,
            'reviews_average_rating' => null,
            'reviews_technical_status' => 'available',
            'team_components' => [],
            'store_manager_issues' => [],
            'store_manager_status' => 'calculated',
            'store_manager_status_code' => 'calculated',
            'store_manager_operational_status' => 'calculated',
            'store_manager_economic_team_status' => 'populated',
            'store_manager_certification_issues' => [],
            'store_manager_economic_issues' => [],
            'store_manager_membership_issues' => [],
            'store_manager_blocking_membership_issues' => [],
            'store_manager_uncertainty_issues' => [],
            'store_manager_blocking_uncertainty_issues' => [],
            'store_manager_operational_issues' => [],
            'store_manager_identity_issues' => [],
            'store_manager_global_issues' => [],
            'store_manager_plan' => 'october_2026',
            'total_commission' => null,
            'total_bruto' => null,
            'total_final' => null,
            'total_commission_local_provisional' => null,
            'store_manager_operational_total' => null,
            'store_manager_partial_total' => null,
            'store_manager_partial_estimate_total' => null,
        ], $overrides);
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
            'month_label' => 'noviembre de 2026',
            'ready' => true,
            'issues' => [],
            'warnings' => [],
            'delegation_global_issues' => [],
            'store_manager_targets' => $targets,
            'store_manager_target_keys' => ['rivas', 'castellon'],
            'diagnostics' => [
                'opportunities_total' => 0,
                'reviews_count' => 0,
                'sales_count' => 0,
                'purchases_count' => 0,
                'operations_count' => 0,
                'shared_sales_count' => 0,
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
