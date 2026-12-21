<?php

namespace Tests\Feature;

use App\Models\CommercialCommissionClosure;
use App\Models\CommercialCommissionClosureEvent;
use App\Models\CommercialCommissionSnapshot;
use App\Models\ReportUser;
use App\Models\SalesforceDelegationManagerHistory;
use App\Services\Reports\AreaManagerCommissions\AreaManagerCommissionDashboardService;
use App\Services\Reports\CallCenterCommissions\CallCenterCommissionDashboardService;
use App\Services\Reports\CommercialCommissions\CommercialCommissionClosureService;
use App\Services\Reports\CommercialCommissions\CommercialCommissionDashboardService;
use App\Services\Reports\CommercialCommissions\CommercialCommissionFormulaConfigService;
use App\Services\Reports\CommercialCommissions\CommercialCommissionSourceReadinessService;
use App\Services\Reports\CommercialCommissions\CommissionMonthResolver;
use App\Services\Reports\ContactCenterCommissions\ContactCenterCommissionDashboardService;
use App\Services\Reports\FinancialCommissions\FinancialCommissionDashboardService;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Mockery;
use Tests\TestCase;

class CommissionMonthClosureTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $readiness = Mockery::mock(CommercialCommissionSourceReadinessService::class);
        $readiness->shouldReceive('inspect')->andReturnUsing(function (string $scope, string $month): array {
            $components = collect(app(CommercialCommissionClosureService::class)->requiredComponents($scope, $month))
                ->keys()
                ->mapWithKeys(fn (string $key): array => [$key => [
                    'label' => $key, 'status' => 'ready', 'blocking' => false,
                    'updated_at' => now()->toIso8601String(), 'checked_at' => now()->toIso8601String(), 'message' => 'Fuente de prueba lista.',
                ]])->all();

            return ['ready' => true, 'components' => $components, 'blocking' => [], 'warnings' => [], 'source_state' => $components];
        });
        $this->app->instance(CommercialCommissionSourceReadinessService::class, $readiness);
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    public function test_todas_las_pestanas_respetan_el_mismo_mes_incluido_el_actual(): void
    {
        CarbonImmutable::setTestNow('2026-08-05 10:00:00');

        foreach (['2026-08', '2026-06', '2026-05'] as $month) {
            $resolved = app(CommissionMonthResolver::class)->resolve($month)->format('Y-m');
            $this->assertSame($month, $resolved);
            $this->assertSame($month, app(CommercialCommissionDashboardService::class)->build($month, false, false, false)['month']);
            $this->assertSame($month, app(CallCenterCommissionDashboardService::class)->build($month, includeDetails: false)['month']);
            $this->assertSame($month, app(ContactCenterCommissionDashboardService::class)->build($month, includeDetails: false)['month']);
            $this->assertSame($month, app(AreaManagerCommissionDashboardService::class)->build($month)['month']);
            $this->assertSame($month, app(FinancialCommissionDashboardService::class)->build($month)['month']);
        }
    }

    public function test_matriz_http_mantiene_mes_y_conciliacion_en_las_seis_pestanas(): void
    {
        CarbonImmutable::setTestNow('2026-08-05 10:00:00');

        foreach (['summary', 'delegations', 'call-center', 'contact-center', 'area-manager', 'financials'] as $tab) {
            $response = $this->get('/informes/comisiones-comerciales?month=2026-06&tab='.$tab)
                ->assertOk()
                ->assertSee('value="2026-06"', false);

            if ($tab === 'delegations') {
                $response->assertDontSee('Conciliacion del universo');
            } else {
                $response->assertSee('Conciliacion del universo');
            }
        }
    }

    public function test_gestion_unificada_expone_un_fila_por_bloque_y_el_financiero_definitivo_a_administracion(): void
    {
        $service = app(CommercialCommissionClosureService::class);
        $overview = $service->managementOverview('2026-07', true);

        $this->assertSame(
            CommercialCommissionClosure::CLOSABLE_SCOPES,
            array_column($overview, 'scope'),
        );
        $this->assertCount(count(CommercialCommissionClosure::CLOSABLE_SCOPES), $overview);
        $this->assertSame(
            count($overview),
            count(array_unique(array_column($overview, 'scope'))),
        );

        $admin = $this->user(ReportUser::ROLE_ADMIN);
        $closure = CommercialCommissionClosure::query()->create([
            'month' => '2026-07',
            'closure_scope' => CommercialCommissionClosure::SCOPE_FINANCIALS,
            'status' => CommercialCommissionClosure::STATUS_DEFINITIVE,
            'component_statuses' => ['sales' => true, 'incentives' => true],
            'issues' => [],
            'formula_version' => CommercialCommissionFormulaConfigService::VERSION,
            'data_cutoff_at' => now(),
            'approved_by' => $admin->id,
            'approved_at' => now(),
            'snapshot_version' => 1,
        ]);
        CommercialCommissionSnapshot::query()->create([
            'closure_id' => $closure->id,
            'month' => '2026-07',
            'version' => 1,
            'formula_version' => CommercialCommissionFormulaConfigService::VERSION,
            'data_cutoff_at' => now(),
            'payload' => [
                'financials' => [
                    'summary_rows' => [['final_commission' => 275.50]],
                ],
            ],
            'source_state' => ['sales' => 'verified', 'incentives' => 'verified'],
            'created_by' => $admin->id,
            'created_at' => now(),
        ]);

        $financial = collect($service->managementOverview('2026-07', true))
            ->firstWhere('scope', CommercialCommissionClosure::SCOPE_FINANCIALS);

        $this->assertSame(CommercialCommissionClosure::STATUS_DEFINITIVE, $financial['status']['status']);
        $this->assertSame(275.50, $financial['final_total']);
        $this->assertFalse($financial['can_approve']);
        $this->assertTrue($financial['formula_compatible']);
        $this->assertSame('Admin', $financial['status']['approved_by']['name']);
    }

    public function test_gestion_unificada_solo_habilita_aprobar_con_snapshot_candidato_integro_y_compatible(): void
    {
        $service = app(CommercialCommissionClosureService::class);
        $scope = CommercialCommissionClosure::SCOPE_FINANCIALS;
        $components = array_fill_keys(array_keys($service->requiredComponents($scope, '2026-07')), true);
        $delegationScope = CommercialCommissionClosure::SCOPE_DELEGATIONS;
        $delegationComponents = array_fill_keys(array_keys($service->requiredComponents($delegationScope, '2026-08')), true);

        $missing = $this->closureWithSnapshot(
            '2026-07',
            $scope,
            CommercialCommissionClosure::STATUS_PENDING_APPROVAL,
            null,
        );
        $missing->update(['component_statuses' => $components, 'formula_version' => CommercialCommissionFormulaConfigService::VERSION]);
        $missingOverview = collect($service->managementOverview('2026-07', true))
            ->firstWhere('scope', $scope);
        $this->assertFalse($missingOverview['candidate_snapshot_exists']);
        $this->assertFalse($missingOverview['candidate_ready']);
        $this->assertFalse($missingOverview['can_approve']);
        $this->assertStringContainsString('No existe el snapshot candidato', $missingOverview['candidate_blocking_message']);

        $incompatible = $this->closureWithSnapshot(
            '2026-08',
            $delegationScope,
            CommercialCommissionClosure::STATUS_PENDING_APPROVAL,
            ['delegations' => ['delegation_rows' => []]],
        );
        $incompatible->update(['component_statuses' => $delegationComponents, 'formula_version' => 'synthetic-test']);
        $incompatible->snapshots()->firstOrFail()->update(['formula_version' => 'synthetic-test']);
        $incompatibleOverview = collect($service->managementOverview('2026-08', true))
            ->firstWhere('scope', $delegationScope);
        $this->assertTrue($incompatibleOverview['candidate_snapshot_exists']);
        $this->assertFalse($incompatibleOverview['formula_compatible']);
        $this->assertFalse($incompatibleOverview['candidate_ready']);
        $this->assertFalse($incompatibleOverview['can_approve']);

        $valid = $this->closureWithSnapshot(
            '2026-09',
            $scope,
            CommercialCommissionClosure::STATUS_PENDING_APPROVAL,
            ['financials' => $this->financialDashboard('2026-09', 125.0, 'valid')],
        );
        $valid->update(['component_statuses' => $components, 'formula_version' => CommercialCommissionFormulaConfigService::VERSION]);
        $valid->snapshots()->firstOrFail()->update(['formula_version' => CommercialCommissionFormulaConfigService::VERSION]);
        $validOverview = collect($service->managementOverview('2026-09', true, [$scope]))
            ->firstWhere('scope', $scope);
        $this->assertTrue($validOverview['candidate_snapshot_exists']);
        $this->assertTrue($validOverview['required_components_ready']);
        $this->assertTrue($validOverview['formula_compatible']);
        $this->assertTrue($validOverview['candidate_integrity_valid']);
        $this->assertTrue($validOverview['candidate_ready']);
        $this->assertTrue($validOverview['approval_permission']);
        $this->assertTrue($validOverview['can_approve']);
    }

    public function test_formula_compatibility_follows_the_server_contract_by_scope(): void
    {
        $service = app(CommercialCommissionClosureService::class);
        $month = '2026-07';
        $fixtures = [
            CommercialCommissionClosure::SCOPE_FINANCIALS => [
                'financials' => $this->financialDashboard($month, 100.0, 'historical-financials'),
            ],
            CommercialCommissionClosure::SCOPE_CALL_CENTER => [
                'call_center' => [
                    'summary_rows' => [['final_total' => 80.0]],
                ],
            ],
            CommercialCommissionClosure::SCOPE_CONTACT_CENTER => [
                'contact_center' => [
                    'summary_rows' => [['final_total' => 60.0]],
                    'responsible_contact_center' => ['final_total' => 20.0],
                ],
            ],
        ];

        foreach ($fixtures as $scope => $payload) {
            $closure = $this->closureWithSnapshot($month, $scope, CommercialCommissionClosure::STATUS_PENDING_APPROVAL, $payload);
            $closure->update([
                'component_statuses' => array_fill_keys(array_keys($service->requiredComponents($scope, $month)), true),
            ]);
        }

        $overview = collect($service->managementOverview($month, true));
        foreach (array_keys($fixtures) as $scope) {
            $row = $overview->firstWhere('scope', $scope);
            $this->assertTrue($row['formula_compatible'], $scope);
            $this->assertTrue($row['candidate_ready'], $scope);
        }
    }

    public function test_invalid_candidate_uses_live_readiness_while_preserving_snapshot_amounts(): void
    {
        CarbonImmutable::setTestNow('2026-08-05 10:00:00');
        $admin = $this->user(ReportUser::ROLE_ADMIN);
        $scope = CommercialCommissionClosure::SCOPE_FINANCIALS;
        $service = app(CommercialCommissionClosureService::class);
        $closure = $this->closureWithSnapshot(
            '2026-07',
            $scope,
            CommercialCommissionClosure::STATUS_PENDING_APPROVAL,
            ['financials' => $this->financialDashboard('2026-07', 100.0, 'frozen-candidate')],
        );
        $componentStatuses = array_fill_keys(array_keys($service->requiredComponents($scope, '2026-07')), true);
        $componentStatuses['sales'] = false;
        $closure->update(['component_statuses' => $componentStatuses]);

        $live = $this->financialDashboard('2026-07', 900.0, 'live-current');
        $financials = Mockery::mock(FinancialCommissionDashboardService::class);
        $financials->shouldReceive('build')->once()->with('2026-07')->andReturn($live);
        $this->app->instance(FinancialCommissionDashboardService::class, $financials);
        $readiness = Mockery::mock(CommercialCommissionSourceReadinessService::class);
        $readiness->shouldReceive('inspect')->once()->with($scope, '2026-07', $live)->andReturn([
            'ready' => true,
            'components' => [],
            'blocking' => [],
            'warnings' => [],
            'source_state' => [],
            'presentation_status_label' => 'Fuentes live verificadas',
        ]);
        $this->app->instance(CommercialCommissionSourceReadinessService::class, $readiness);

        $response = $this->actingAsReportUser($admin)
            ->get('/informes/comisiones-comerciales?month=2026-07&tab=financials')
            ->assertOk()
            ->assertViewHas('financialDashboard', fn (array $dashboard): bool => (float) data_get($dashboard, 'summary_rows.0.final_commission') === 100.0)
            ->assertSee('Preparar de nuevo Financieros');

        $overview = collect($response->viewData('commissionManagementOverview'))->firstWhere('scope', $scope);
        $this->assertFalse($overview['candidate_ready']);
        $this->assertTrue($overview['readiness']['ready']);
    }

    public function test_valid_candidate_keeps_snapshot_when_live_readiness_is_blocked(): void
    {
        CarbonImmutable::setTestNow('2026-08-05 10:00:00');
        $admin = $this->user(ReportUser::ROLE_ADMIN);
        $scope = CommercialCommissionClosure::SCOPE_FINANCIALS;
        $service = app(CommercialCommissionClosureService::class);
        $closure = $this->closureWithSnapshot(
            '2026-07',
            $scope,
            CommercialCommissionClosure::STATUS_PENDING_APPROVAL,
            ['financials' => $this->financialDashboard('2026-07', 100.0, 'frozen-candidate')],
        );
        $closure->update([
            'component_statuses' => array_fill_keys(array_keys($service->requiredComponents($scope, '2026-07')), true),
        ]);

        $live = $this->financialDashboard('2026-07', 900.0, 'live-blocked');
        $financials = Mockery::mock(FinancialCommissionDashboardService::class);
        $financials->shouldReceive('build')->once()->with('2026-07')->andReturn($live);
        $this->app->instance(FinancialCommissionDashboardService::class, $financials);
        $readiness = Mockery::mock(CommercialCommissionSourceReadinessService::class);
        $readiness->shouldReceive('inspect')->once()->with($scope, '2026-07', $live)->andReturn([
            'ready' => false,
            'components' => [],
            'blocking' => ['Fuente live bloqueada'],
            'warnings' => [],
            'source_state' => [],
            'presentation_status_label' => 'Fuentes pendientes',
        ]);
        $this->app->instance(CommercialCommissionSourceReadinessService::class, $readiness);

        $response = $this->actingAsReportUser($admin)
            ->get('/informes/comisiones-comerciales?month=2026-07&tab=financials')
            ->assertOk()
            ->assertViewHas('financialDashboard', fn (array $dashboard): bool => (float) data_get($dashboard, 'summary_rows.0.final_commission') === 100.0)
            ->assertSee('Fuente live bloqueada')
            ->assertDontSee('Preparar de nuevo Financieros');

        $overview = collect($response->viewData('commissionManagementOverview'))->firstWhere('scope', $scope);
        $this->assertTrue($overview['candidate_ready']);
        $this->assertFalse($overview['readiness']['ready']);
    }

    public function test_call_center_custom_range_blocks_repreparation_of_invalid_candidate(): void
    {
        CarbonImmutable::setTestNow('2026-08-05 10:00:00');
        $admin = $this->user(ReportUser::ROLE_ADMIN);
        $scope = CommercialCommissionClosure::SCOPE_CALL_CENTER;
        $service = app(CommercialCommissionClosureService::class);
        $closure = $this->closureWithSnapshot(
            '2026-07',
            $scope,
            CommercialCommissionClosure::STATUS_PENDING_APPROVAL,
            ['call_center' => $this->callCenterDashboard('2026-07', 100.0, 'frozen-candidate')],
        );
        $componentStatuses = array_fill_keys(array_keys($service->requiredComponents($scope, '2026-07')), true);
        $componentStatuses['sales'] = false;
        $closure->update(['component_statuses' => $componentStatuses]);

        $live = $this->callCenterDashboard('2026-07', 900.0, 'live-current');
        $callCenter = Mockery::mock(CallCenterCommissionDashboardService::class);
        $callCenter->shouldReceive('build')->once()->andReturn($live);
        $this->app->instance(CallCenterCommissionDashboardService::class, $callCenter);
        $readiness = Mockery::mock(CommercialCommissionSourceReadinessService::class);
        $readiness->shouldReceive('inspect')->once()->with($scope, '2026-07', $live)->andReturn([
            'ready' => true,
            'components' => [],
            'blocking' => [],
            'warnings' => [],
            'source_state' => [],
        ]);
        $this->app->instance(CommercialCommissionSourceReadinessService::class, $readiness);

        $response = $this->actingAsReportUser($admin)->get(
            '/informes/comisiones-comerciales?month=2026-07&tab=call-center&call_center_contract_from=2026-07-10&call_center_contract_to=2026-07-20',
        )->assertOk()->assertSee('Restablece el rango mensual para preparar');

        $dom = new \DOMDocument;
        @$dom->loadHTML($response->getContent());
        $xpath = new \DOMXPath($dom);
        $prepareForms = $xpath->query('//form[@action="'.route('reports.commercial-commissions.closure.prepare').'"]');
        $scopes = [];
        foreach ($prepareForms as $form) {
            $scopes[] = $xpath->query('.//input[@name="closure_scope"]', $form)->item(0)?->getAttribute('value');
        }
        $this->assertNotContains($scope, $scopes);
    }

    public function test_call_center_custom_range_blocks_normal_preparation(): void
    {
        CarbonImmutable::setTestNow('2026-08-05 10:00:00');
        $admin = $this->user(ReportUser::ROLE_ADMIN);
        $scope = CommercialCommissionClosure::SCOPE_CALL_CENTER;
        $live = $this->callCenterDashboard('2026-07', 900.0, 'live-current');
        $callCenter = Mockery::mock(CallCenterCommissionDashboardService::class);
        $callCenter->shouldReceive('build')->twice()->andReturn($live);
        $this->app->instance(CallCenterCommissionDashboardService::class, $callCenter);
        $readiness = Mockery::mock(CommercialCommissionSourceReadinessService::class);
        $readiness->shouldReceive('inspect')->once()->with($scope, '2026-07', $live)->andReturn([
            'ready' => true,
            'components' => [],
            'blocking' => [],
            'warnings' => [],
            'source_state' => [],
        ]);
        $this->app->instance(CommercialCommissionSourceReadinessService::class, $readiness);

        $response = $this->actingAsReportUser($admin)->get(
            '/informes/comisiones-comerciales?month=2026-07&tab=call-center&call_center_contract_from=2026-07-10&call_center_contract_to=2026-07-20',
        )->assertOk()->assertSee('Restablece el rango mensual para preparar');

        $this->assertStringNotContainsString(
            'name="closure_scope" value="'.$scope.'"',
            $response->getContent(),
        );
    }

    public function test_mes_actual_es_provisional_y_no_puede_cerrarse(): void
    {
        CarbonImmutable::setTestNow('2026-08-05 10:00:00');
        $admin = $this->user(ReportUser::ROLE_ADMIN);
        $this->assertSame('provisional', app(CommercialCommissionClosureService::class)->status('2026-08')['status']);

        $this->actingAsReportUser($admin)
            ->post('/informes/comisiones-comerciales/closure/prepare', $this->closurePayload('2026-08'))
            ->assertSessionHasErrors('month');

        $this->assertDatabaseMissing('commercial_commission_closures', ['month' => '2026-08']);
    }

    public function test_administrador_prepara_y_direccion_aprueba_fotografia_definitiva_auditable(): void
    {
        CarbonImmutable::setTestNow('2026-08-05 10:00:00');
        $director = $this->user(ReportUser::ROLE_DIRECTOR);
        $admin = $this->user(ReportUser::ROLE_ADMIN);
        ReportUser::query()->create([
            'name' => 'Manager Norte',
            'email' => 'manager-norte@example.com',
            'password' => 'secret123',
            'role' => ReportUser::ROLE_AREA_MANAGER,
            'area_zone' => 'north',
            'is_active' => true,
        ]);

        $response = $this->actingAsReportUser($admin)
            ->post('/informes/comisiones-comerciales/closure/prepare', $this->closurePayload('2026-06'));
        $response->assertRedirect();
        $response->assertSessionHasNoErrors();
        $this->assertNotSame('/informes/leads', parse_url((string) $response->headers->get('Location'), PHP_URL_PATH));
        $this->assertDatabaseHas('commercial_commission_closures', [
            'month' => '2026-06',
            'status' => CommercialCommissionClosure::STATUS_PENDING_APPROVAL,
        ]);

        $this->actingAsReportUser($director)
            ->post('/informes/comisiones-comerciales/closure/approve', ['month' => '2026-06', 'closure_scope' => CommercialCommissionClosure::SCOPE_COMMERCIALS])
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('commercial_commission_closures', [
            'month' => '2026-06',
            'status' => CommercialCommissionClosure::STATUS_DEFINITIVE,
            'approved_by' => $director->id,
            'snapshot_version' => 1,
        ]);
        $this->assertSame(1, CommercialCommissionSnapshot::query()->where('month', '2026-06')->count());
        $this->assertSame(
            '2026-06',
            data_get(CommercialCommissionSnapshot::query()->where('month', '2026-06')->firstOrFail()->payload, 'commercials.month')
        );
        $this->assertSame(['prepared', 'approved'], CommercialCommissionClosureEvent::query()->orderBy('id')->pluck('action')->all());
    }

    public function test_cierre_comercial_rechaza_representante_y_cuenta_secundaria_simultaneos(): void
    {
        CarbonImmutable::setTestNow('2026-08-05 10:00:00');
        $admin = $this->user(ReportUser::ROLE_ADMIN);
        $components = array_fill_keys(CommercialCommissionClosureService::REQUIRED_COMPONENTS, true);
        $closure = $this->closureWithSnapshot(
            '2026-06',
            CommercialCommissionClosure::SCOPE_COMMERCIALS,
            CommercialCommissionClosure::STATUS_PENDING_APPROVAL,
            [
                'commercials' => [
                    'summary_rows' => [
                        [
                            'commercial_id' => '005-REPRESENTATIVE',
                            'economic_identity_representative_id' => '005-REPRESENTATIVE',
                            'economic_identity_account_ids' => ['005-REPRESENTATIVE', '005-SECONDARY'],
                        ],
                        [
                            'commercial_id' => '005-SECONDARY',
                            'economic_identity_representative_id' => '005-SECONDARY',
                            'economic_identity_account_ids' => ['005-SECONDARY'],
                        ],
                    ],
                ],
            ],
        );
        $closure->update(['component_statuses' => $components]);

        try {
            app(CommercialCommissionClosureService::class)->approve(
                '2026-06',
                CommercialCommissionClosure::SCOPE_COMMERCIALS,
                $admin,
            );
            $this->fail('Se esperaba rechazar la duplicidad de identidad económica.');
        } catch (ValidationException $exception) {
            $this->assertStringContainsString('cuenta económica atribuida a más de un representante', $exception->getMessage());
        }

        $this->assertSame(
            CommercialCommissionClosure::STATUS_PENDING_APPROVAL,
            $closure->fresh()->status,
        );
    }

    public function test_previous_formula_version_is_kept_for_unaffected_months_but_blocks_november_exclusion_candidates(): void
    {
        CarbonImmutable::setTestNow('2026-12-19 12:00:00');
        $admin = $this->user(ReportUser::ROLE_ADMIN);
        $service = app(CommercialCommissionClosureService::class);
        $components = array_fill_keys(array_keys($service->requiredComponents(
            CommercialCommissionClosure::SCOPE_COMMERCIALS,
            '2026-10',
        )), true);

        $october = $service->prepare('2026-10', CommercialCommissionClosure::SCOPE_COMMERCIALS, $components, $admin);
        $october->snapshots()->firstOrFail()->update(['formula_version' => '2026-12-14.1']);
        $october->update(['formula_version' => '2026-12-14.1']);
        $service->approve('2026-10', CommercialCommissionClosure::SCOPE_COMMERCIALS, $admin);
        $this->assertSame(CommercialCommissionClosure::STATUS_DEFINITIVE, $october->fresh()->status);

        $november = $service->prepare('2026-11', CommercialCommissionClosure::SCOPE_COMMERCIALS, $components, $admin);
        $november->snapshots()->firstOrFail()->update(['formula_version' => '2026-12-14.1']);
        $november->update(['formula_version' => '2026-12-14.1']);

        try {
            $service->approve('2026-11', CommercialCommissionClosure::SCOPE_COMMERCIALS, $admin);
            $this->fail('El candidato de noviembre con la versión anterior debía quedar bloqueado.');
        } catch (ValidationException $exception) {
            $this->assertStringContainsString('versión de reglas vigente', $exception->getMessage());
        }

        $this->assertSame(CommercialCommissionClosure::STATUS_PENDING_APPROVAL, $november->fresh()->status);
    }

    public function test_solo_direccion_o_administrador_pueden_aprobar_y_reabrir(): void
    {
        CarbonImmutable::setTestNow('2026-08-05 10:00:00');
        $viewer = $this->user(ReportUser::ROLE_VIEWER);

        $this->actingAsReportUser($viewer)
            ->post('/informes/comisiones-comerciales/closure/approve', ['month' => '2026-06'])
            ->assertRedirect();
        $this->actingAsReportUser($viewer)
            ->post('/informes/comisiones-comerciales/closure/reopen', ['month' => '2026-06', 'reason' => 'Corrección auditada'])
            ->assertRedirect();
    }

    public function test_prepare_is_admin_only_and_unconfigured_scopes_keep_legacy_approval_and_reopening(): void
    {
        CarbonImmutable::setTestNow('2026-08-05 10:00:00');
        $admin = $this->user(ReportUser::ROLE_ADMIN);
        $director = $this->user(ReportUser::ROLE_DIRECTOR);
        $auditor = $this->user(ReportUser::ROLE_COMMISSION_AUDITOR);

        $this->actingAsReportUser($director)->post('/informes/comisiones-comerciales/closure/prepare', $this->closurePayload('2026-06'))->assertForbidden();
        $this->actingAsReportUser($auditor)->post('/informes/comisiones-comerciales/closure/prepare', $this->closurePayload('2026-06'))->assertForbidden();
        $this->actingAsReportUser($auditor)->post('/informes/comisiones-comerciales/closure/approve', ['month' => '2026-06', 'closure_scope' => 'commercials'])->assertForbidden();
        $this->actingAsReportUser($admin)->post('/informes/comisiones-comerciales/closure/prepare', $this->closurePayload('2026-06'))->assertSessionHasNoErrors();
        $this->actingAsReportUser($director)->post('/informes/comisiones-comerciales/closure/approve', ['month' => '2026-06', 'closure_scope' => 'commercials'])->assertSessionHasNoErrors();
        $this->actingAsReportUser($auditor)->post('/informes/comisiones-comerciales/closure/reopen', ['month' => '2026-06', 'closure_scope' => 'commercials', 'reason' => 'Intento no autorizado'])->assertForbidden();
        $this->actingAsReportUser($director)->post('/informes/comisiones-comerciales/closure/reopen', ['month' => '2026-06', 'closure_scope' => 'commercials', 'reason' => 'Revisión ordenada por Dirección'])->assertSessionHasNoErrors();
        $this->actingAsReportUser($admin)->post('/informes/comisiones-comerciales/closure/prepare', $this->closurePayload('2026-06'))->assertSessionHasNoErrors();
        $this->actingAsReportUser($admin)->post('/informes/comisiones-comerciales/closure/approve', ['month' => '2026-06', 'closure_scope' => 'commercials'])->assertSessionHasNoErrors();
        $this->actingAsReportUser($admin)->post('/informes/comisiones-comerciales/closure/reopen', ['month' => '2026-06', 'closure_scope' => 'commercials', 'reason' => 'Reapertura administrativa auditada'])->assertSessionHasNoErrors();
    }

    public function test_los_cierres_de_comerciales_delegaciones_y_area_manager_son_independientes(): void
    {
        CarbonImmutable::setTestNow('2026-08-05 10:00:00');
        $director = $this->user(ReportUser::ROLE_DIRECTOR);
        $service = app(CommercialCommissionClosureService::class);
        $components = array_fill_keys(CommercialCommissionClosureService::REQUIRED_COMPONENTS, true);

        $service->prepare('2026-06', CommercialCommissionClosure::SCOPE_COMMERCIALS, $components, $director);
        $service->approve('2026-06', CommercialCommissionClosure::SCOPE_COMMERCIALS, $director);
        $service->prepare('2026-06', CommercialCommissionClosure::SCOPE_DELEGATIONS, $components, $director);

        $this->assertSame('definitive', $service->status('2026-06', CommercialCommissionClosure::SCOPE_COMMERCIALS)['status']);
        $this->assertSame('pending_approval', $service->status('2026-06', CommercialCommissionClosure::SCOPE_DELEGATIONS)['status']);
        $this->assertSame('pending_approval', $service->status('2026-06', CommercialCommissionClosure::SCOPE_AREA_MANAGER)['status']);
        $this->assertSame(2, CommercialCommissionSnapshot::query()->where('month', '2026-06')->count());

        $service->reopen('2026-06', CommercialCommissionClosure::SCOPE_COMMERCIALS, 'Corrección auditada de comerciales', $director);

        $this->assertSame('reopened', $service->status('2026-06', CommercialCommissionClosure::SCOPE_COMMERCIALS)['status']);
        $this->assertSame('pending_approval', $service->status('2026-06', CommercialCommissionClosure::SCOPE_DELEGATIONS)['status']);
    }

    public function test_pending_candidate_can_be_reopened_without_losing_audit_history_and_next_prepare_increments_version(): void
    {
        CarbonImmutable::setTestNow('2026-08-05 10:00:00');
        $admin = $this->user(ReportUser::ROLE_ADMIN);
        $candidate = $this->financialDashboard('2026-07', 903.31, 'candidate-v1');
        $closure = $this->closureWithSnapshot(
            '2026-07',
            CommercialCommissionClosure::SCOPE_FINANCIALS,
            CommercialCommissionClosure::STATUS_PENDING_APPROVAL,
            ['financials' => $candidate],
        );
        $service = app(CommercialCommissionClosureService::class);

        $service->reopen('2026-07', CommercialCommissionClosure::SCOPE_FINANCIALS, 'Corrección auditada antes de aprobar', $admin);

        $closure->refresh();
        $this->assertSame(CommercialCommissionClosure::STATUS_REOPENED, $closure->status);
        $this->assertSame(1, $closure->snapshot_version);
        $this->assertSame($admin->id, $closure->reopened_by);
        $this->assertSame('Corrección auditada antes de aprobar', $closure->reopen_reason);
        $this->assertSame('candidate-v1', data_get($closure->snapshots()->where('version', 1)->firstOrFail()->payload, 'financials.snapshot_marker'));
        $this->assertNull($service->candidateOrDefinitiveSnapshot('2026-07', CommercialCommissionClosure::SCOPE_FINANCIALS));
        $this->assertDatabaseHas('commercial_commission_closure_events', [
            'closure_id' => $closure->id,
            'action' => 'reopened',
            'from_status' => CommercialCommissionClosure::STATUS_PENDING_APPROVAL,
            'to_status' => CommercialCommissionClosure::STATUS_REOPENED,
            'report_user_id' => $admin->id,
            'reason' => 'Corrección auditada antes de aprobar',
        ]);
        $event = CommercialCommissionClosureEvent::query()->where('closure_id', $closure->id)->where('action', 'reopened')->firstOrFail();
        $this->assertSame(1, data_get($event->context, 'snapshot_version'));
        $this->assertSame(CommercialCommissionClosure::SCOPE_FINANCIALS, data_get($event->context, 'closure_scope'));

        $financials = Mockery::mock(FinancialCommissionDashboardService::class);
        $financials->shouldReceive('build')->once()->with('2026-07')->andReturn($this->financialDashboard('2026-07', 910.25, 'candidate-v2'));
        $this->app->instance(FinancialCommissionDashboardService::class, $financials);

        $service = app(CommercialCommissionClosureService::class);
        $service->prepare(
            '2026-07',
            CommercialCommissionClosure::SCOPE_FINANCIALS,
            array_fill_keys(array_keys($service->requiredComponents(CommercialCommissionClosure::SCOPE_FINANCIALS)), true),
            $admin,
        );

        $closure->refresh();
        $this->assertSame(CommercialCommissionClosure::STATUS_PENDING_APPROVAL, $closure->status);
        $this->assertSame(2, $closure->snapshot_version);
        $this->assertSame([1, 2], $closure->snapshots()->orderBy('version')->pluck('version')->all());
        $this->assertSame('candidate-v2', data_get($service->candidateOrDefinitiveSnapshot('2026-07', CommercialCommissionClosure::SCOPE_FINANCIALS), 'financials.snapshot_marker'));
    }

    public function test_december_financial_candidate_without_vn_vo_evidence_cannot_be_approved(): void
    {
        CarbonImmutable::setTestNow('2027-01-05 10:00:00');
        $admin = $this->user(ReportUser::ROLE_ADMIN);
        $closure = $this->closureWithSnapshot(
            '2026-12',
            CommercialCommissionClosure::SCOPE_FINANCIALS,
            CommercialCommissionClosure::STATUS_PENDING_APPROVAL,
            ['financials' => $this->financialDashboard('2026-12', 100.0, 'stale-before-audit')],
        );
        $closure->update([
            'component_statuses' => array_fill_keys(
                array_keys(app(CommercialCommissionClosureService::class)->requiredComponents(CommercialCommissionClosure::SCOPE_FINANCIALS, '2026-12')),
                true,
            ),
        ]);

        try {
            app(CommercialCommissionClosureService::class)->approve(
                '2026-12',
                CommercialCommissionClosure::SCOPE_FINANCIALS,
                $admin,
            );
            $this->fail('El candidato financiero obsoleto no debe aprobarse.');
        } catch (ValidationException $exception) {
            $this->assertStringContainsString('debe prepararse de nuevo', $exception->getMessage());
        }

        $this->assertSame(
            CommercialCommissionClosure::STATUS_PENDING_APPROVAL,
            $closure->fresh()->status,
        );
        $this->assertNull($closure->fresh()->approved_by);
        $this->assertDatabaseMissing('commercial_commission_closure_events', [
            'closure_id' => $closure->id,
            'action' => 'approved',
        ]);

        $this->actingAsReportUser($admin)
            ->get('/informes/comisiones-comerciales?month=2026-12&tab=financials')
            ->assertOk()
            ->assertViewHas('financialDashboard', fn (array $dashboard): bool => ($dashboard['ready'] ?? null) === false
                && collect($dashboard['issues'] ?? [])->contains(fn (string $issue): bool => str_contains($issue, 'prepararse de nuevo')));
    }

    public function test_reopen_rejects_invalid_states_and_short_reason_without_mutating_the_closure(): void
    {
        CarbonImmutable::setTestNow('2026-08-05 10:00:00');
        $admin = $this->user(ReportUser::ROLE_ADMIN);
        $closure = $this->closureWithSnapshot(
            '2026-07',
            CommercialCommissionClosure::SCOPE_FINANCIALS,
            CommercialCommissionClosure::STATUS_REOPENED,
            ['financials' => $this->financialDashboard('2026-07', 100.0, 'historical')],
        );
        $service = app(CommercialCommissionClosureService::class);

        foreach ([CommercialCommissionClosure::STATUS_REOPENED, CommercialCommissionClosure::STATUS_PROVISIONAL] as $status) {
            $closure->update(['status' => $status]);
            try {
                $service->reopen('2026-07', CommercialCommissionClosure::SCOPE_FINANCIALS, 'Motivo válido para no reabrir', $admin);
                $this->fail('El estado '.$status.' no debe permitir una reapertura.');
            } catch (ValidationException $exception) {
                $this->assertArrayHasKey('month', $exception->errors());
            }
            $this->assertSame($status, $closure->fresh()->status);
        }

        try {
            $service->reopen('2026-07', CommercialCommissionClosure::SCOPE_FINANCIALS, 'Corto', $admin);
            $this->fail('Un motivo de menos de diez caracteres no debe permitir una reapertura.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('reason', $exception->errors());
        }
        $this->assertDatabaseCount('commercial_commission_closure_events', 0);
    }

    public function test_area_manager_pendiente_y_definitivo_leen_el_snapshot_para_direccion_y_zona_restringida(): void
    {
        $director = $this->user(ReportUser::ROLE_DIRECTOR);
        $manager = ReportUser::query()->create([
            'name' => 'Area Norte', 'email' => 'area-norte@example.test', 'password' => 'secret123',
            'role' => ReportUser::ROLE_AREA_MANAGER, 'area_zone' => 'north', 'is_active' => true,
        ]);
        $closure = CommercialCommissionClosure::query()->create([
            'month' => '2026-06', 'closure_scope' => CommercialCommissionClosure::SCOPE_AREA_MANAGER,
            'status' => CommercialCommissionClosure::STATUS_PENDING_APPROVAL, 'snapshot_version' => 1,
            'formula_version' => 'test', 'data_cutoff_at' => now(),
        ]);
        CommercialCommissionSnapshot::query()->create([
            'closure_id' => $closure->id, 'month' => '2026-06', 'version' => 1, 'formula_version' => 'test',
            'data_cutoff_at' => now(), 'created_at' => now(), 'payload' => [
                'area_manager' => ['month' => '2026-06', 'summary_rows' => [['manager_key' => 'frozen-global', 'manager_name' => 'Congelado global', 'final_total' => 111, 'observations' => '', 'detail_rows' => [], 'kpi_summaries' => [], 'incidents' => []]], 'diagnostics' => [], 'global_incidents' => []],
                'area_manager_by_zone' => ['north' => ['month' => '2026-06', 'summary_rows' => [['manager_key' => 'frozen-north', 'manager_name' => 'Congelado norte', 'final_total' => 222, 'observations' => '', 'detail_rows' => [], 'kpi_summaries' => [], 'incidents' => []]], 'diagnostics' => [], 'global_incidents' => []]],
                'formula_settings' => [],
            ],
        ]);

        DB::table('salesforce_opportunities')->insert(['salesforce_id' => '006-live-change', 'name' => 'Cambio posterior', 'created_at' => now(), 'updated_at' => now()]);

        $this->actingAsReportUser($director)->get('/informes/comisiones-comerciales?tab=area-manager&month=2026-06')
            ->assertOk()
            ->assertViewHas('areaManagerDashboard', fn (array $dashboard): bool => data_get($dashboard, 'summary_rows.0.final_total') === 111);
        $this->actingAsReportUser($manager)->get('/informes/comisiones-comerciales?tab=area-manager&month=2026-06')
            ->assertOk()
            ->assertViewHas('areaManagerDashboard', fn (array $dashboard): bool => data_get($dashboard, 'summary_rows.0.final_total') === 222);

        $closure->update(['status' => CommercialCommissionClosure::STATUS_DEFINITIVE]);

        $this->actingAsReportUser($director)->get('/informes/comisiones-comerciales?tab=area-manager&month=2026-06')
            ->assertOk()
            ->assertViewHas('areaManagerDashboard', fn (array $dashboard): bool => data_get($dashboard, 'summary_rows.0.final_total') === 111);
        $this->actingAsReportUser($manager)->get('/informes/comisiones-comerciales?tab=area-manager&month=2026-06')
            ->assertOk()
            ->assertViewHas('areaManagerDashboard', fn (array $dashboard): bool => data_get($dashboard, 'summary_rows.0.final_total') === 222);
    }

    public function test_financieros_pendiente_muestra_el_mismo_candidato_a_administrador_y_auditoria(): void
    {
        CarbonImmutable::setTestNow('2026-08-05 10:00:00');
        $admin = $this->user(ReportUser::ROLE_ADMIN);
        $auditor = $this->user(ReportUser::ROLE_COMMISSION_AUDITOR);
        $candidate = $this->financialDashboard('2026-07', 903.31, 'candidate-v3');
        $this->closureWithSnapshot(
            '2026-07',
            CommercialCommissionClosure::SCOPE_FINANCIALS,
            CommercialCommissionClosure::STATUS_PENDING_APPROVAL,
            [
                'financials' => $candidate,
                'formula_settings' => ['synthetic_source' => 'candidate-v3'],
            ],
            3,
        );

        $financials = Mockery::mock(FinancialCommissionDashboardService::class);
        $financials->shouldReceive('build')->once()->with('2026-07')->andReturn($this->financialDashboard('2026-07', 910.25, 'live-current'));
        $this->app->instance(FinancialCommissionDashboardService::class, $financials);

        $auditResponse = $this->actingAsReportUser($auditor)
            ->get('/informes/comisiones-comerciales?month=2026-07&audit_scope=financials')
            ->assertOk()
            ->assertViewHas('auditProjection', fn (array $projection): bool => data_get($projection, 'scope.rows.0.final_total') === 903.31);
        $adminResponse = $this->actingAsReportUser($admin)
            ->get('/informes/comisiones-comerciales?month=2026-07&tab=financials')
            ->assertOk()
            ->assertViewHas('financialDashboard', fn (array $dashboard): bool => data_get($dashboard, 'summary_rows.0.final_commission') === 903.31)
            ->assertViewHas('formulaSettings', fn (array $settings): bool => ($settings['synthetic_source'] ?? null) === 'candidate-v3')
            ->assertViewHas('commissionClosure', fn (array $closure): bool => $closure['status'] === CommercialCommissionClosure::STATUS_PENDING_APPROVAL
                && $closure['snapshot_version'] === 3);

        $this->assertSame(
            data_get($auditResponse->viewData('auditProjection'), 'scope.rows.0.final_total'),
            data_get($adminResponse->viewData('financialDashboard'), 'summary_rows.0.final_commission'),
        );
    }

    public function test_las_seis_pestanas_normales_utilizan_el_candidato_pendiente_de_su_scope(): void
    {
        CarbonImmutable::setTestNow('2026-08-05 10:00:00');
        $admin = $this->user(ReportUser::ROLE_ADMIN);
        $month = '2026-07';
        $commercials = app(CommercialCommissionDashboardService::class)->build($month, false, false, false);
        $delegations = app(CommercialCommissionDashboardService::class)->build($month, false, false, false);
        $areaManager = app(AreaManagerCommissionDashboardService::class)->build($month);
        $financials = app(FinancialCommissionDashboardService::class)->build($month);
        $callCenter = app(CallCenterCommissionDashboardService::class)->build($month, includeDetails: false);
        $contactCenter = app(ContactCenterCommissionDashboardService::class)->build($month, includeDetails: false);

        foreach ([
            CommercialCommissionClosure::SCOPE_COMMERCIALS => ['commercials' => $commercials + ['snapshot_marker' => 'commercials']],
            CommercialCommissionClosure::SCOPE_DELEGATIONS => ['delegations' => $delegations + ['snapshot_marker' => 'delegations']],
            CommercialCommissionClosure::SCOPE_AREA_MANAGER => [
                'area_manager' => $areaManager + ['snapshot_marker' => 'area_manager'],
                'area_manager_by_zone' => [],
            ],
            CommercialCommissionClosure::SCOPE_FINANCIALS => ['financials' => $financials + ['snapshot_marker' => 'financials']],
            CommercialCommissionClosure::SCOPE_CALL_CENTER => ['call_center' => $callCenter + ['snapshot_marker' => 'call_center']],
            CommercialCommissionClosure::SCOPE_CONTACT_CENTER => ['contact_center' => $contactCenter + ['snapshot_marker' => 'contact_center']],
        ] as $scope => $snapshot) {
            $this->closureWithSnapshot(
                $month,
                $scope,
                CommercialCommissionClosure::STATUS_PENDING_APPROVAL,
                $snapshot + ['formula_settings' => ['synthetic_scope' => $scope]],
            );
        }

        foreach ([
            [AreaManagerCommissionDashboardService::class, $areaManager],
            [FinancialCommissionDashboardService::class, $financials],
            [CallCenterCommissionDashboardService::class, $callCenter],
            [ContactCenterCommissionDashboardService::class, $contactCenter],
        ] as [$serviceClass, $liveDashboard]) {
            $mock = Mockery::mock($serviceClass);
            $mock->shouldReceive('build')->once()->andReturn($liveDashboard);
            $this->app->instance($serviceClass, $mock);
        }

        foreach ([
            ['summary', 'dashboard', 'commercials'],
            ['delegations', 'dashboard', 'delegations'],
            ['area-manager', 'areaManagerDashboard', 'area_manager'],
            ['financials', 'financialDashboard', 'financials'],
            ['call-center', 'callCenterDashboard', 'call_center'],
            ['contact-center', 'contactCenterDashboard', 'contact_center'],
        ] as [$tab, $viewKey, $scope]) {
            $query = $tab === 'call-center'
                ? '&call_center_contract_from=2026-07-10&call_center_contract_to=2026-07-20'
                : '';
            $response = $this->actingAsReportUser($admin)
                ->get('/informes/comisiones-comerciales?month='.$month.'&tab='.$tab.$query)
                ->assertOk()
                ->assertViewHas($viewKey, fn (array $dashboard): bool => ($dashboard['snapshot_marker'] ?? null) === $scope)
                ->assertViewHas('formulaSettings', fn (array $settings): bool => ($settings['synthetic_scope'] ?? null) === $scope);

            if (in_array($scope, [CommercialCommissionClosure::SCOPE_COMMERCIALS, CommercialCommissionClosure::SCOPE_DELEGATIONS], true)) {
                $response->assertViewHas($viewKey, fn (array $dashboard): bool => $dashboard['economic_status'] === CommercialCommissionClosure::STATUS_PENDING_APPROVAL);
            }
        }
    }

    public function test_estados_sin_candidato_visible_utilizan_live_y_definitivo_conserva_snapshot(): void
    {
        CarbonImmutable::setTestNow('2026-10-15 10:00:00');
        $admin = $this->user(ReportUser::ROLE_ADMIN);
        $auditor = $this->user(ReportUser::ROLE_COMMISSION_AUDITOR);
        $this->closureWithSnapshot(
            '2026-09',
            CommercialCommissionClosure::SCOPE_FINANCIALS,
            CommercialCommissionClosure::STATUS_REOPENED,
            ['financials' => $this->financialDashboard('2026-09', 100.00, 'historical')],
        );
        $this->closureWithSnapshot(
            '2026-08',
            CommercialCommissionClosure::SCOPE_FINANCIALS,
            CommercialCommissionClosure::STATUS_DEFINITIVE,
            ['financials' => $this->financialDashboard('2026-08', 600.00, 'definitive')],
        );
        $this->closureWithSnapshot(
            '2026-07',
            CommercialCommissionClosure::SCOPE_FINANCIALS,
            CommercialCommissionClosure::STATUS_PENDING_APPROVAL,
            null,
        );

        $financials = Mockery::mock(FinancialCommissionDashboardService::class);
        $financials->shouldReceive('build')->times(4)->andReturnUsing(fn (string $month): array => $this->financialDashboard(
            $month,
            match ($month) {
                '2026-10' => 810.10,
                '2026-09' => 802.94,
                '2026-07' => 700.70,
            },
            'live',
        ));
        $this->app->instance(FinancialCommissionDashboardService::class, $financials);

        $provisionalResponse = $this->actingAsReportUser($admin)->get('/informes/comisiones-comerciales?month=2026-10&tab=financials')
            ->assertOk()
            ->assertViewHas('commissionClosure', fn (array $closure): bool => $closure['status'] === CommercialCommissionClosure::STATUS_PROVISIONAL);
        $this->assertSame(810.10, data_get($provisionalResponse->viewData('financialDashboard'), 'summary_rows.0.final_commission'));

        $reopenedResponse = $this->actingAsReportUser($admin)->get('/informes/comisiones-comerciales?month=2026-09&tab=financials')
            ->assertOk()
            ->assertViewHas('commissionClosure', fn (array $closure): bool => $closure['status'] === CommercialCommissionClosure::STATUS_REOPENED);
        $this->assertSame(802.94, data_get($reopenedResponse->viewData('financialDashboard'), 'summary_rows.0.final_commission'));

        $definitiveResponse = $this->actingAsReportUser($admin)->get('/informes/comisiones-comerciales?month=2026-08&tab=financials')
            ->assertOk()
            ->assertViewHas('commissionClosure', fn (array $closure): bool => $closure['status'] === CommercialCommissionClosure::STATUS_DEFINITIVE);
        $this->assertSame(600.00, (float) data_get($definitiveResponse->viewData('financialDashboard'), 'summary_rows.0.final_commission'));

        $missingCandidateResponse = $this->actingAsReportUser($admin)
            ->get('/informes/comisiones-comerciales?month=2026-07&tab=financials')
            ->assertOk();
        $this->assertSame(700.70, data_get($missingCandidateResponse->viewData('financialDashboard'), 'summary_rows.0.final_commission'));

        $missingCandidateAuditResponse = $this->actingAsReportUser($auditor)
            ->get('/informes/comisiones-comerciales?month=2026-07&audit_scope=financials')
            ->assertOk();
        $this->assertSame(700.70, data_get($missingCandidateAuditResponse->viewData('auditProjection'), 'scope.rows.0.final_total'));

        $this->assertDatabaseHas('commercial_commission_snapshots', [
            'month' => '2026-09',
            'version' => 1,
        ]);
    }

    public function test_legacy_closure_and_audits_survive_while_scoped_closures_are_unique(): void
    {
        $legacy = CommercialCommissionClosure::query()->create(['month' => '2026-06', 'closure_scope' => CommercialCommissionClosure::SCOPE_LEGACY, 'status' => 'definitive']);
        CommercialCommissionSnapshot::query()->create(['closure_id' => $legacy->id, 'month' => '2026-06', 'version' => 1, 'formula_version' => 'legacy', 'data_cutoff_at' => now(), 'payload' => ['legacy' => true], 'created_at' => now()]);
        CommercialCommissionClosureEvent::query()->create(['closure_id' => $legacy->id, 'action' => 'approved', 'to_status' => 'definitive', 'created_at' => now()]);

        foreach (CommercialCommissionClosure::LEGACY_SCOPES as $scope) {
            CommercialCommissionClosure::query()->create(['month' => '2026-06', 'closure_scope' => $scope, 'status' => 'pending_approval']);
        }

        $this->assertSame(4, CommercialCommissionClosure::query()->where('month', '2026-06')->count());
        $this->assertSame(['legacy' => true], $legacy->snapshots()->firstOrFail()->payload);
        $this->assertSame(1, CommercialCommissionClosureEvent::query()->where('closure_id', $legacy->id)->count());
        $this->expectException(UniqueConstraintViolationException::class);
        CommercialCommissionClosure::query()->create(['month' => '2026-06', 'closure_scope' => CommercialCommissionClosure::SCOPE_COMMERCIALS, 'status' => 'pending_approval']);
    }

    public function test_status_endpoint_exposes_all_scoped_closures_without_legacy_alias(): void
    {
        $director = $this->user(ReportUser::ROLE_DIRECTOR);

        $this->actingAsReportUser($director)
            ->getJson('/informes/comisiones-comerciales/data/closure?month=2026-06')
            ->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonStructure(['closures' => ['commercials', 'delegations', 'area_manager']])
            ->assertJsonMissingPath('closures.financials')
            ->assertJsonMissing(['closure']);
    }

    public function test_status_endpoint_exposes_six_scopes_from_july_2026(): void
    {
        CarbonImmutable::setTestNow('2026-08-05 10:00:00');
        $director = $this->user(ReportUser::ROLE_DIRECTOR);

        $this->actingAsReportUser($director)
            ->getJson('/informes/comisiones-comerciales/data/closure?month=2026-07')
            ->assertOk()
            ->assertJsonStructure(['closures' => ['commercials', 'delegations', 'area_manager', 'financials', 'call_center', 'contact_center']]);
    }

    public function test_six_scopes_keep_independent_states_from_july(): void
    {
        CommercialCommissionClosure::query()->create(['month' => '2026-07', 'closure_scope' => 'financials', 'status' => 'definitive']);
        CommercialCommissionClosure::query()->create(['month' => '2026-07', 'closure_scope' => 'call_center', 'status' => 'reopened']);
        CommercialCommissionClosure::query()->create(['month' => '2026-07', 'closure_scope' => 'contact_center', 'status' => 'pending_approval']);
        $statuses = app(CommercialCommissionClosureService::class)->statuses('2026-07');

        $this->assertSame('definitive', $statuses['financials']['status']);
        $this->assertSame('reopened', $statuses['call_center']['status']);
        $this->assertSame('pending_approval', $statuses['contact_center']['status']);
        $this->assertSame('pending_approval', $statuses['commercials']['status']);
    }

    public function test_extended_scopes_cannot_be_mutated_before_july_2026(): void
    {
        CarbonImmutable::setTestNow('2026-08-05 10:00:00');
        $admin = $this->user(ReportUser::ROLE_ADMIN);
        $service = app(CommercialCommissionClosureService::class);

        foreach ([CommercialCommissionClosure::SCOPE_FINANCIALS, CommercialCommissionClosure::SCOPE_CALL_CENTER, CommercialCommissionClosure::SCOPE_CONTACT_CENTER] as $scope) {
            try {
                $service->prepare('2026-06', $scope, array_fill_keys(array_keys($service->requiredComponents($scope)), true), $admin);
                $this->fail('El scope extendido no debe aceptar junio de 2026.');
            } catch (ValidationException $exception) {
                $this->assertArrayHasKey('closure_scope', $exception->errors());
            }

            CommercialCommissionClosure::query()->create([
                'month' => '2026-06',
                'closure_scope' => $scope,
                'status' => CommercialCommissionClosure::STATUS_PENDING_APPROVAL,
                'component_statuses' => array_fill_keys(array_keys($service->requiredComponents($scope)), true),
            ]);

            foreach (['approve', 'reopen'] as $operation) {
                try {
                    $operation === 'approve'
                        ? $service->approve('2026-06', $scope, $admin)
                        : $service->reopen('2026-06', $scope, 'Reapertura histórica no permitida', $admin);
                    $this->fail(sprintf('%s no debe aceptar un scope extendido anterior a julio de 2026.', $operation));
                } catch (ValidationException $exception) {
                    $this->assertArrayHasKey('closure_scope', $exception->errors());
                }
            }
        }
    }

    public function test_call_center_snapshot_always_uses_the_canonical_natural_month_dashboard(): void
    {
        CarbonImmutable::setTestNow('2026-08-05 10:00:00');
        $admin = $this->user(ReportUser::ROLE_ADMIN);
        $callCenter = Mockery::mock(CallCenterCommissionDashboardService::class);
        $callCenter->shouldReceive('build')
            ->once()
            ->with('2026-07', null, null, true)
            ->andReturn([
                'month' => '2026-07',
                'ready' => true,
                'issues' => [],
                'warnings' => [],
                'summary_rows' => [['agent_name' => 'Canónico', 'final_total' => 500]],
            ]);
        $this->app->instance(CallCenterCommissionDashboardService::class, $callCenter);
        $service = app(CommercialCommissionClosureService::class);
        $components = array_fill_keys(array_keys($service->requiredComponents(CommercialCommissionClosure::SCOPE_CALL_CENTER)), true);

        $service->prepare('2026-07', CommercialCommissionClosure::SCOPE_CALL_CENTER, $components, $admin);
        $service->approve('2026-07', CommercialCommissionClosure::SCOPE_CALL_CENTER, $admin);

        $snapshot = $service->definitiveSnapshot('2026-07', CommercialCommissionClosure::SCOPE_CALL_CENTER);
        $this->assertSame(500, data_get($snapshot, 'call_center.summary_rows.0.final_total'));
    }

    public function test_extended_scopes_create_independent_snapshots_and_reapproval_increments_version(): void
    {
        CarbonImmutable::setTestNow('2026-08-05 10:00:00');
        $admin = $this->user(ReportUser::ROLE_ADMIN);
        $director = $this->user(ReportUser::ROLE_DIRECTOR);
        $this->app->instance(FinancialCommissionDashboardService::class, $this->dashboardMock(FinancialCommissionDashboardService::class, 'final_commission'));
        $this->app->instance(CallCenterCommissionDashboardService::class, $this->dashboardMock(CallCenterCommissionDashboardService::class, 'final_total'));
        $this->app->instance(ContactCenterCommissionDashboardService::class, $this->dashboardMock(ContactCenterCommissionDashboardService::class, 'final_total'));
        $service = app(CommercialCommissionClosureService::class);

        foreach ([CommercialCommissionClosure::SCOPE_FINANCIALS, CommercialCommissionClosure::SCOPE_CALL_CENTER, CommercialCommissionClosure::SCOPE_CONTACT_CENTER] as $scope) {
            $components = array_fill_keys(array_keys($service->requiredComponents($scope)), true);
            $service->prepare('2026-07', $scope, $components, $admin);
            $service->approve('2026-07', $scope, $scope === CommercialCommissionClosure::SCOPE_CALL_CENTER ? $director : $admin);
            $this->assertSame(1, $service->status('2026-07', $scope)['snapshot_version']);
            $service->reopen('2026-07', $scope, 'Reapertura controlada para prueba', $admin);
            $closureId = CommercialCommissionClosure::query()->where(['month' => '2026-07', 'closure_scope' => $scope])->value('id');
            $this->assertSame(1, CommercialCommissionSnapshot::query()->where('closure_id', $closureId)->count());
            $service->prepare('2026-07', $scope, $components, $admin);
            $service->approve('2026-07', $scope, $admin);
            $this->assertSame(2, $service->status('2026-07', $scope)['snapshot_version']);
        }

        $this->assertSame(3, CommercialCommissionClosure::query()->where('month', '2026-07')->count());
        $this->assertSame(6, CommercialCommissionSnapshot::query()->where('month', '2026-07')->count());
    }

    public function test_contact_center_closure_adds_responsible_and_freezes_its_payload(): void
    {
        CarbonImmutable::setTestNow('2026-10-15 10:00:00');
        $admin = $this->user(ReportUser::ROLE_ADMIN);
        $contactCenter = Mockery::mock(ContactCenterCommissionDashboardService::class);
        $contactCenter->shouldReceive('build')->once()->with('2026-09', true)->andReturn([
            'month' => '2026-09', 'plan' => 'roster_evidence', 'ready' => true, 'issues' => [], 'warnings' => [],
            'formula_settings' => ['company_delivery_target' => 1000],
            'summary_rows' => [['agent_name' => 'Agente', 'company_delivery_target' => 1000, 'certifiable' => true, 'final_total' => 100.0]],
            'responsible_contact_center' => [
                'responsible_name' => 'Vanesa Germán', 'final_total' => 560.0,
                'company_delivery_target' => 1000, 'certifiable' => true,
                'actual_deliveries' => 1012, 'additional_deliveries' => 12, 'additional_amount' => 60.0,
                'actual_delivery_details' => [['opportunity_id' => '006-A']],
            ],
        ]);
        $this->app->instance(ContactCenterCommissionDashboardService::class, $contactCenter);
        $service = app(CommercialCommissionClosureService::class);
        $components = array_fill_keys(array_keys($service->requiredComponents(CommercialCommissionClosure::SCOPE_CONTACT_CENTER)), true);

        $service->prepare('2026-09', CommercialCommissionClosure::SCOPE_CONTACT_CENTER, $components, $admin);
        $service->approve('2026-09', CommercialCommissionClosure::SCOPE_CONTACT_CENTER, $admin);

        $snapshot = $service->definitiveSnapshot('2026-09', CommercialCommissionClosure::SCOPE_CONTACT_CENTER);
        $this->assertEquals(560.0, data_get($snapshot, 'contact_center.responsible_contact_center.final_total'));
        $this->assertSame('006-A', data_get($snapshot, 'contact_center.responsible_contact_center.actual_delivery_details.0.opportunity_id'));
        $this->assertSame(660.0, $service->approvalSummary('2026-09', CommercialCommissionClosure::SCOPE_CONTACT_CENTER)['final_total']);
    }

    public function test_contact_center_approval_rejects_a_persisted_candidate_with_a_null_economic_total(): void
    {
        CarbonImmutable::setTestNow('2026-10-15 10:00:00');
        $admin = $this->user(ReportUser::ROLE_ADMIN);
        $contactCenter = Mockery::mock(ContactCenterCommissionDashboardService::class);
        $contactCenter->shouldReceive('build')->once()->with('2026-09', true)->andReturn([
            'month' => '2026-09', 'plan' => 'roster_evidence', 'ready' => true, 'issues' => [], 'warnings' => [],
            'formula_settings' => ['company_delivery_target' => 1000],
            'summary_rows' => [['agent_name' => 'Agente', 'company_delivery_target' => 1000, 'certifiable' => true, 'final_total' => 10.0]],
            'responsible_contact_center' => ['company_delivery_target' => 1000, 'certifiable' => true, 'final_total' => 500.0],
        ]);
        $this->app->instance(ContactCenterCommissionDashboardService::class, $contactCenter);
        $service = app(CommercialCommissionClosureService::class);
        $components = array_fill_keys(array_keys($service->requiredComponents(CommercialCommissionClosure::SCOPE_CONTACT_CENTER, '2026-09')), true);
        $closure = $service->prepare('2026-09', CommercialCommissionClosure::SCOPE_CONTACT_CENTER, $components, $admin);
        $snapshot = $closure->snapshots()->where('version', 1)->firstOrFail();
        $payload = $snapshot->payload;
        $payload['contact_center']['summary_rows'][0]['final_total'] = null;
        $snapshot->update(['payload' => $payload]);

        $this->expectException(ValidationException::class);
        $service->approve('2026-09', CommercialCommissionClosure::SCOPE_CONTACT_CENTER, $admin);
    }

    public function test_delegation_snapshot_freezes_manager_and_three_manager_alert_against_future_changes(): void
    {
        CarbonImmutable::setTestNow('2026-08-05 10:00:00');
        $admin = $this->user(ReportUser::ROLE_ADMIN);
        $commercials = Mockery::mock(CommercialCommissionDashboardService::class);
        $commercials->shouldReceive('build')->andReturn([
            'month' => '2026-07', 'ready' => true, 'issues' => [], 'warnings' => [],
            'delegation_rows' => [[
                'delegation_name' => 'Alicante', 'total_commission' => 3100,
                'store_manager_plan' => 'october_2026', 'store_manager_status' => 'calculated',
                'store_manager_display_status_code' => 'calculated', 'store_manager_display_status_label' => 'Calculada',
                'store_manager_salesforce_user_id' => '005PEDRO', 'store_manager_name' => 'Pedro',
                'store_manager_distinct_count' => 3, 'store_manager_alert' => 'Alicante ha tenido 3 jefes de tienda demostrados durante julio de 2026.',
            ]],
        ]);
        $this->app->instance(CommercialCommissionDashboardService::class, $commercials);
        $service = app(CommercialCommissionClosureService::class);
        $components = array_fill_keys(array_keys($service->requiredComponents('delegations')), true);

        $service->prepare('2026-07', 'delegations', $components, $admin);
        $candidate = $service->candidateOrDefinitiveSnapshot('2026-07', 'delegations');
        $this->assertSame('calculated', data_get($candidate, 'delegations.delegation_rows.0.store_manager_display_status_code'));
        $service->approve('2026-07', 'delegations', $admin);
        SalesforceDelegationManagerHistory::query()->create([
            'source_key' => 'future', 'delegation_salesforce_id' => 'a01000000000001', 'delegation_name' => 'Alicante',
            'delegation_key' => 'alicante', 'manager_salesforce_user_id' => '005CARLOS', 'manager_name' => 'Carlos',
            'effective_at' => '2026-09-01', 'coverage_from' => '2026-09-01', 'coverage_to' => '2026-10-01',
            'observed_at' => now(), 'source' => 'daily_observation', 'evidence_reference' => 'future', 'history_verified' => true,
        ]);

        $snapshot = $service->definitiveSnapshot('2026-07', 'delegations');
        $this->assertSame('005PEDRO', data_get($snapshot, 'delegations.delegation_rows.0.store_manager_salesforce_user_id'));
        $this->assertSame(3100, data_get($snapshot, 'delegations.delegation_rows.0.total_commission'));
        $this->assertSame('definitive', data_get($snapshot, 'delegations.delegation_rows.0.store_manager_display_status_code'));
        $this->assertSame('Definitiva', data_get($snapshot, 'delegations.delegation_rows.0.store_manager_display_status_label'));
        $this->assertStringContainsString('3 jefes', data_get($snapshot, 'delegations.delegation_rows.0.store_manager_alert'));
    }

    private function closurePayload(string $month): array
    {
        return [
            'month' => $month,
            'closure_scope' => CommercialCommissionClosure::SCOPE_COMMERCIALS,
        ];
    }

    /** @param array<string, mixed>|null $payload */
    private function closureWithSnapshot(string $month, string $scope, string $status, ?array $payload, int $version = 1): CommercialCommissionClosure
    {
        $formulaVersion = in_array($scope, [
            CommercialCommissionClosure::SCOPE_COMMERCIALS,
            CommercialCommissionClosure::SCOPE_DELEGATIONS,
            CommercialCommissionClosure::SCOPE_AREA_MANAGER,
        ], true)
            ? CommercialCommissionFormulaConfigService::VERSION
            : 'synthetic-test';
        $closure = CommercialCommissionClosure::query()->create([
            'month' => $month,
            'closure_scope' => $scope,
            'status' => $status,
            'snapshot_version' => $version,
            'formula_version' => $formulaVersion,
            'data_cutoff_at' => now(),
        ]);

        if ($payload !== null) {
            CommercialCommissionSnapshot::query()->create([
                'closure_id' => $closure->id,
                'month' => $month,
                'version' => $version,
                'formula_version' => $formulaVersion,
                'data_cutoff_at' => now(),
                'payload' => $payload,
                'source_state' => ['synthetic' => true],
                'created_at' => now(),
            ]);
        }

        return $closure;
    }

    /** @return array<string, mixed> */
    private function financialDashboard(string $month, float $amount, string $source): array
    {
        return [
            'month' => $month,
            'month_label' => $month,
            'ready' => true,
            'issues' => [],
            'warnings' => [],
            'diagnostics' => [],
            'summary_rows' => [[
                'responsible_name' => 'Responsable sintético',
                'summary_label' => 'Responsable sintético',
                'commission_mode' => 'synthetic',
                'final_commission' => $amount,
            ]],
            'delegation_rows' => [],
            'detail_rows' => [],
            'snapshot_marker' => $source,
        ];
    }

    /** @return array<string, mixed> */
    private function callCenterDashboard(string $month, float $amount, string $source): array
    {
        return [
            'month' => $month,
            'month_label' => $month,
            'ready' => true,
            'issues' => [],
            'warnings' => [],
            'diagnostics' => [
                'monthly_opportunities' => 1,
                'monthly_tasaciones' => 1,
                'missing_captador_count' => 0,
                'missing_commission_count' => 0,
            ],
            'contract_from' => null,
            'contract_to' => null,
            'summary_rows' => [[
                'agent_key' => 'agent-1',
                'agent_name' => 'Agente sintético',
                'observations' => '',
                'purchase_commission' => 0.0,
                'purchase_count' => 0,
                'sales_commission' => 0.0,
                'sales_count' => 0,
                'changes_commission' => 0.0,
                'changes_count' => 0,
                'german_negotiation_commission' => 0.0,
                'german_negotiation_count' => 0,
                'facilitea_commission' => 0.0,
                'facilitea_count' => 0,
                'automatic_total' => $amount,
                'manual_adjustment' => 0.0,
                'final_total' => $amount,
                'details' => [
                    'purchases' => [],
                    'sales' => [],
                    'changes' => [],
                    'german_negotiations' => [],
                    'facilitea' => [],
                ],
            ]],
            'snapshot_marker' => $source,
        ];
    }

    private function dashboardMock(string $class, string $totalKey): object
    {
        $mock = Mockery::mock($class);
        $mock->shouldReceive('build')->andReturn([
            'month' => '2026-07', 'ready' => true, 'issues' => [], 'warnings' => [],
            'summary_rows' => [['agent_name' => 'Prueba', $totalKey => 100]],
        ]);

        return $mock;
    }

    private function user(string $role): ReportUser
    {
        return ReportUser::query()->create([
            'name' => ucfirst($role),
            'email' => $role.'@example.com',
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
