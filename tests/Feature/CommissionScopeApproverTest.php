<?php

namespace Tests\Feature;

use App\Models\CommercialCommissionApprover;
use App\Models\CommercialCommissionClosure;
use App\Models\CommercialCommissionSnapshot;
use App\Models\ReportUser;
use App\Models\SalesforceOpportunity;
use App\Services\Reports\CommercialCommissions\CommercialCommissionClosureService;
use App\Services\Reports\CommercialCommissions\CommercialCommissionDashboardService;
use App\Services\Reports\CommercialCommissions\CommercialCommissionFormulaConfigService;
use App\Services\Reports\FinancialCommissions\FinancialCommissionDashboardService;
use App\Support\ReportUserAccess;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;
use ZipArchive;

class CommissionScopeApproverTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    private function user(string $role = 'financial'): ReportUser
    {
        return ReportUser::create(['name' => 'Synthetic', 'email' => uniqid().'@example.test', 'password' => 'synthetic-password', 'role' => $role, 'is_active' => true]);
    }

    private function login(ReportUser $user): static
    {
        config()->set('services.informes_auth.enabled', true);

        return $this->withSession(['informes_authenticated' => true, 'report_user_id' => $user->id, 'report_user_role' => $user->role, 'report_user_email' => $user->email]);
    }

    private function assign(string $scope, ReportUser $user): void
    {
        CommercialCommissionApprover::where('closure_scope', $scope)->firstOrFail()->update(['report_user_id' => $user->id, 'configured_at' => now()]);
    }

    private function candidate(string $scope, ?array $dashboard = null): CommercialCommissionClosure
    {
        $closure = CommercialCommissionClosure::create(['month' => '2026-07', 'closure_scope' => $scope, 'status' => 'pending_approval', 'component_statuses' => array_fill_keys(CommercialCommissionClosureService::REQUIRED_COMPONENTS_BY_SCOPE[$scope], true), 'snapshot_version' => 1]);
        $dashboard ??= $scope === 'commercials'
                ? app(CommercialCommissionDashboardService::class)->build('2026-07', false, false, false)
                : ['month' => '2026-07', 'month_label' => 'julio 2026', 'ready' => true, 'issues' => [], 'warnings' => [], 'diagnostics' => [], 'summary_rows' => [], 'delegation_rows' => [], 'detail_rows' => []];
        CommercialCommissionSnapshot::create([
            'closure_id' => $closure->id,
            'month' => '2026-07',
            'version' => 1,
            'formula_version' => CommercialCommissionFormulaConfigService::VERSION,
            'data_cutoff_at' => now(),
            'payload' => [$scope => $dashboard],
            'created_at' => now(),
        ]);

        return $closure;
    }

    private function approve(ReportUser $user, string $scope)
    {
        return $this->login($user)->post('/informes/comisiones-comerciales/closure/approve', ['month' => '2026-07', 'closure_scope' => $scope]);
    }

    public function test_assigned_financial_approves_snapshot_and_records_real_actor(): void
    {
        $user = $this->user();
        $this->assign('financials', $user);
        $closure = $this->candidate('financials');
        $snapshot = $closure->snapshots()->first()->getAttributes();
        $this->approve($user, 'financials')->assertRedirect()->assertSessionHasNoErrors();
        $this->assertDatabaseHas('commercial_commission_closures', ['id' => $closure->id, 'approved_by' => $user->id, 'status' => 'definitive']);
        $this->assertDatabaseHas('commercial_commission_closure_events', ['closure_id' => $closure->id, 'action' => 'approved', 'report_user_id' => $user->id]);
        $this->assertSame($snapshot, $closure->snapshots()->first()->getAttributes());
        foreach (array_diff(CommercialCommissionClosure::CLOSABLE_SCOPES, ['financials']) as $scope) {
            $this->candidate($scope);
            $before = $this->economicState();
            $this->approve($user, $scope)->assertForbidden();
            $this->assertSame($before, $this->economicState());
        }
    }

    public function test_contact_center_viewer_no_puede_aprobar_aunque_este_asignado_ni_consultar_otros_bloques(): void
    {
        $viewer = $this->user(ReportUser::ROLE_CONTACT_CENTER_VIEWER);
        $this->assign('contact_center', $viewer);
        $closure = $this->candidate('contact_center');

        $this->approve($viewer, 'contact_center')->assertForbidden();

        foreach (['summary', 'financials', 'delegations', 'call-center', 'area-manager'] as $tab) {
            $this->login($viewer)
                ->get('/informes/comisiones-comerciales?month=2026-07&tab='.$tab)
                ->assertForbidden();
        }

        $this->assertDatabaseHas('commercial_commission_approvers', [
            'closure_scope' => 'contact_center',
            'report_user_id' => $viewer->id,
        ]);
        $this->assertDatabaseHas('commercial_commission_closures', [
            'id' => $closure->id,
            'status' => 'pending_approval',
        ]);
    }

    public function test_specific_assignment_overrides_admin_director_and_other_users(): void
    {
        $this->assign('financials', $this->user());
        foreach (['financial', 'admin', 'director'] as $role) {
            $this->approve($this->user($role), 'financials')->assertForbidden();
        }
    }

    public function test_disabled_or_deleted_assignment_never_restores_legacy(): void
    {
        $user = $this->user();
        $admin = $this->user('admin');
        $director = $this->user('director');
        $this->assign('financials', $user);
        $closure = $this->candidate('financials');
        $before = $this->economicState();
        $configuredAt = DB::table('commercial_commission_approvers')->where('closure_scope', 'financials')->value('configured_at');
        $user->update(['is_active' => false]);

        foreach (['inactive', 'deleted'] as $state) {
            if ($state === 'deleted') {
                $user->delete();
            }
            // Authentication invalidates the stale session and redirects to login.
            $this->approve($user, 'financials')->assertRedirect(route('login'));
            foreach ([$admin, $director] as $legacyApprover) {
                $this->approve($legacyApprover, 'financials')->assertForbidden();
            }
            $this->assertSame($before, $this->economicState());
            $this->assertSame('pending_approval', $closure->fresh()->status);
            $this->assertNull($closure->fresh()->approved_by);
            $this->assertNull($closure->fresh()->approved_at);
            $this->assertDatabaseCount('commercial_commission_snapshots', 1);
            $this->assertSame(0, DB::table('commercial_commission_closure_events')->where('action', 'approved')->count());
            $this->assertNull(app(CommercialCommissionClosureService::class)->definitiveSnapshot('2026-07', 'financials'));
            $assignment = CommercialCommissionApprover::where('closure_scope', 'financials')->firstOrFail();
            $this->assertSame($configuredAt, $assignment->getRawOriginal('configured_at'));
            $this->assertSame($state === 'deleted' ? null : $user->id, $assignment->report_user_id);
        }
    }

    private function economicState(): array
    {
        return collect(['commercial_commission_closures', 'commercial_commission_snapshots', 'commercial_commission_closure_events'])
            ->mapWithKeys(fn (string $table): array => [$table => DB::table($table)->orderBy('id')->get()->map(fn ($row): array => (array) $row)->all()])->all();
    }

    public function test_six_assignments_and_same_user_for_multiple_scopes(): void
    {
        foreach (CommercialCommissionClosure::CLOSABLE_SCOPES as $scope) {
            $user = $this->user('director');
            $this->assign($scope, $user);
            $this->candidate($scope);
            $this->approve($user, $scope)->assertRedirect()->assertSessionHasNoErrors();
        }
        $this->assertSame(6, CommercialCommissionApprover::whereNotNull('configured_at')->distinct()->count('report_user_id'));
        $user = $this->user('director');
        foreach (['commercials', 'financials'] as $scope) {
            $this->assign($scope, $user);
        }
        $request = Request::create('/');
        $request->setLaravelSession($this->app['session.store']);
        $this->login($user);
        $request->session()->put(['informes_authenticated' => true, 'report_user_id' => $user->id]);
        $this->assertSame(['commercials', 'financials'], ReportUserAccess::commissionApprovalScopes($request));
    }

    public function test_unconfigured_scope_keeps_legacy_and_invalid_scope_is_validated(): void
    {
        $this->candidate('commercials');
        $this->approve($this->user('director'), 'commercials')->assertRedirect()->assertSessionHasNoErrors();
        $this->approve($this->user(), 'invalid')->assertSessionHasErrors('closure_scope');
    }

    public function test_admin_assignment_is_audited_and_inactive_user_is_rejected(): void
    {
        $admin = $this->user('admin');
        $user = $this->user();
        $payload = array_fill_keys(CommercialCommissionClosure::CLOSABLE_SCOPES, null);
        $payload['financials'] = $user->id;
        $this->login($admin)->put('/informes/permisos-informes/commission-approvers', ['approvers' => $payload])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertDatabaseHas('commercial_commission_approver_events', ['closure_scope' => 'financials', 'report_user_id' => $admin->id]);
        $user->update(['is_active' => false]);
        $this->login($admin)->put('/informes/permisos-informes/commission-approvers', ['approvers' => $payload])->assertSessionHasErrors('approvers.financials');
    }

    public function test_assignment_does_not_grant_administrative_actions(): void
    {
        $user = $this->user();
        $this->assign('financials', $user);
        foreach (['prepare', 'reopen'] as $action) {
            $this->login($user)->post('/informes/comisiones-comerciales/closure/'.$action, ['month' => '2026-07', 'closure_scope' => 'financials'])->assertForbidden();
        }
        foreach (['/informes/permisos-informes', '/informes/configuracion-comisiones', '/informes/penalizaciones-financiacion', '/informes/usuarios'] as $url) {
            $this->login($user)->get($url)->assertForbidden();
        }
    }

    public function test_shared_approver_can_approve_two_scopes(): void
    {
        $user = $this->user('director');
        foreach (['commercials', 'financials'] as $scope) {
            $this->assign($scope, $user);
            $closure = $this->candidate($scope);
            $this->approve($user, $scope)->assertRedirect()->assertSessionHasNoErrors();
            $this->assertSame($user->id, $closure->fresh()->approved_by);
        }
    }

    public function test_financial_ui_only_receives_assigned_financial_summary_and_keeps_tab_restriction(): void
    {
        $user = $this->user();
        $this->assign('financials', $user);
        $this->assign('commercials', $user);
        $this->candidate('financials');
        $this->login($user)->get('/informes/comisiones-comerciales?month=2026-07&tab=summary')
            ->assertOk()->assertViewHas('activeCommissionTab', 'financials')
            ->assertViewHas('canApproveEconomicClosures', true)
            ->assertViewHas('directorApprovalOverview', fn (array $rows): bool => array_column($rows, 'scope') === ['financials'])
            ->assertSee('name="closure_scope" value="financials"', false)
            ->assertDontSee('name="closure_scope" value="commercials"', false)
            ->assertDontSee('Confirmar reapertura');
        $this->login($user)->post('/informes/comisiones-comerciales/adjustments', [])->assertForbidden();
        $this->login($user)->put('/informes/permisos-informes/commission-approvers', [])->assertForbidden();
        $this->login($user)->put('/informes/configuracion-comisiones', [])->assertForbidden();
    }

    public function test_assigned_commission_auditor_sees_selected_financial_snapshot_detail_without_diagnostics(): void
    {
        $auditor = $this->user(ReportUser::ROLE_COMMISSION_AUDITOR);
        $this->assign('financials', $auditor);
        $closure = $this->candidate('financials', $this->financialApprovalDashboard('SNAPSHOT-OPP', 903.31));
        $financials = \Mockery::mock(FinancialCommissionDashboardService::class);
        $financials->shouldNotReceive('build');
        $this->app->instance(FinancialCommissionDashboardService::class, $financials);

        $response = $this->login($auditor)->get('/informes/comisiones-comerciales?month=2026-07&audit_scope=financials');

        $response->assertOk()
            ->assertViewHas('financialApprovalDashboard', fn (?array $dashboard): bool => data_get($dashboard, 'detail_rows.0.opportunity_id') === 'SNAPSHOT-OPP')
            ->assertViewHas('canSeeSyncDiagnostics', false)
            ->assertSee('Carlos y Cristina')
            ->assertSee('Trazabilidad por Opportunity')
            ->assertSee('SNAPSHOT-OPP')
            ->assertSee('903,31')
            ->assertDontSee('Conciliacion financiera')
            ->assertDontSee('Confirmar reapertura')
            ->assertDontSee('Preparación de comisiones');

        $closure->update(['status' => CommercialCommissionClosure::STATUS_DEFINITIVE]);
        $this->login($auditor)->get('/informes/comisiones-comerciales?month=2026-07&audit_scope=financials')
            ->assertOk()
            ->assertViewHas('financialApprovalDashboard', fn (?array $dashboard): bool => data_get($dashboard, 'detail_rows.0.opportunity_id') === 'SNAPSHOT-OPP')
            ->assertSee('SNAPSHOT-OPP');

        $this->login($auditor)->get('/informes/comisiones-comerciales?month=2026-07&audit_scope=commercials')
            ->assertOk()
            ->assertViewHas('financialApprovalDashboard', null)
            ->assertDontSee('SNAPSHOT-OPP');
    }

    public function test_assigned_financial_auditor_can_export_only_the_financial_snapshot(): void
    {
        $auditor = $this->user(ReportUser::ROLE_COMMISSION_AUDITOR);
        $this->assign('financials', $auditor);
        $this->candidate('financials', $this->financialApprovalDashboard('EXPORT-SNAPSHOT-OPP', 903.31));

        $response = $this->login($auditor)
            ->get('/informes/comisiones-comerciales/export/comisiones.xlsx?month=2026-07&scope=commercials');

        $response->assertOk();
        $zip = new ZipArchive;
        $this->assertTrue($zip->open($response->baseResponse->getFile()->getPathname()) === true);
        $workbook = (string) $zip->getFromName('xl/workbook.xml');
        $summarySheet = (string) $zip->getFromName('xl/worksheets/sheet1.xml');
        $detailSheet = (string) $zip->getFromName('xl/worksheets/sheet2.xml');
        $zip->close();

        $this->assertStringContainsString('Financieros', $workbook);
        $this->assertStringNotContainsString('Comerciales', $workbook);
        $this->assertStringContainsString('903.31', $summarySheet);
        $this->assertStringContainsString('EXPORT-SNAPSHOT-OPP', $detailSheet);
        $this->login($auditor)
            ->get('/informes/comisiones-comerciales/export/reviews-audit.csv?month=2026-07')
            ->assertForbidden();
    }

    public function test_stale_pending_december_financial_snapshot_fails_closed_for_export(): void
    {
        $auditor = $this->user(ReportUser::ROLE_COMMISSION_AUDITOR);
        $this->assign('financials', $auditor);
        $closure = CommercialCommissionClosure::create([
            'month' => '2026-12',
            'closure_scope' => CommercialCommissionClosure::SCOPE_FINANCIALS,
            'status' => CommercialCommissionClosure::STATUS_PENDING_APPROVAL,
            'component_statuses' => array_fill_keys(['sales', 'incentives'], true),
            'snapshot_version' => 1,
        ]);
        CommercialCommissionSnapshot::create([
            'closure_id' => $closure->id,
            'month' => '2026-12',
            'version' => 1,
            'formula_version' => 'stale',
            'data_cutoff_at' => now(),
            'payload' => ['financials' => $this->financialApprovalDashboard('STALE-DECEMBER', 903.31)],
            'created_at' => now(),
        ]);

        $this->login($auditor)
            ->get('/informes/comisiones-comerciales/export/comisiones.xlsx?month=2026-12')
            ->assertStatus(409);

        $closure->update(['status' => CommercialCommissionClosure::STATUS_DEFINITIVE]);
        $this->login($auditor)
            ->get('/informes/comisiones-comerciales/export/comisiones.xlsx?month=2026-12')
            ->assertOk();
    }

    public function test_pending_december_candidate_is_invalidated_everywhere_when_contract_flag_is_disabled(): void
    {
        CarbonImmutable::setTestNow('2027-01-05 10:00:00');
        config()->set('commercial_commissions.financial_vehicle_classification.contract_verified', true);
        $admin = $this->user(ReportUser::ROLE_ADMIN);
        $auditor = $this->user(ReportUser::ROLE_COMMISSION_AUDITOR);
        $this->assign('financials', $auditor);
        $dashboard = [
            'month' => '2026-12',
            'month_label' => 'diciembre 2026',
            'ready' => true,
            'issues' => [],
            'warnings' => [],
            'diagnostics' => [
                'vehicle_classification_required' => true,
                'vehicle_classification_contract_verified' => true,
                'vehicle_classification_review_operations_count' => 0,
                'attribution_review_operations_count' => 0,
            ],
            'summary_rows' => [['summary_label' => 'Snapshot stale', 'final_commission' => 903.31]],
            'segment_summary_rows' => [['summary_label' => 'Snapshot stale', 'segment' => 'vn', 'final_commission' => 903.31]],
            'delegation_rows' => [],
            'detail_rows' => [['opportunity_id' => 'STALE-CONTRACT-FLAG']],
        ];
        $closure = CommercialCommissionClosure::create([
            'month' => '2026-12',
            'closure_scope' => CommercialCommissionClosure::SCOPE_FINANCIALS,
            'status' => CommercialCommissionClosure::STATUS_PENDING_APPROVAL,
            'component_statuses' => array_fill_keys(['sales', 'incentives'], true),
            'snapshot_version' => 1,
        ]);
        CommercialCommissionSnapshot::create([
            'closure_id' => $closure->id,
            'month' => '2026-12',
            'version' => 1,
            'formula_version' => 'stale-contract-flag',
            'data_cutoff_at' => now(),
            'payload' => ['financials' => $dashboard],
            'created_at' => now(),
        ]);

        config()->set('commercial_commissions.financial_vehicle_classification.contract_verified', false);

        $this->login($admin)
            ->get('/informes/comisiones-comerciales?tab=financials&month=2026-12')
            ->assertOk()
            ->assertViewHas('financialDashboard', fn (array $payload): bool => ($payload['ready'] ?? null) === false
                && ($payload['summary_rows'] ?? null) === []
                && collect($payload['issues'] ?? [])->contains(fn (string $issue): bool => str_contains($issue, 'configuración vigente')))
            ->assertDontSee('STALE-CONTRACT-FLAG');

        $this->login($auditor)
            ->get('/informes/comisiones-comerciales?tab=financials&audit_scope=financials&month=2026-12')
            ->assertOk()
            ->assertViewHas('auditProjection', fn (array $projection): bool => data_get($projection, 'scope.available') === false
                && data_get($projection, 'scope.rows') === [])
            ->assertViewHas('financialApprovalDashboard', null)
            ->assertDontSee('STALE-CONTRACT-FLAG');

        $this->login($auditor)
            ->get('/informes/comisiones-comerciales/export/comisiones.xlsx?month=2026-12')
            ->assertStatus(409);

        try {
            app(CommercialCommissionClosureService::class)->approve('2026-12', CommercialCommissionClosure::SCOPE_FINANCIALS, $admin);
            $this->fail('Un candidato con el flag de contrato desactivado no debe aprobarse.');
        } catch (ValidationException $exception) {
            $this->assertStringContainsString('debe prepararse de nuevo', $exception->getMessage());
        }

        $this->assertSame(CommercialCommissionClosure::STATUS_PENDING_APPROVAL, $closure->fresh()->status);
    }

    public function test_assigned_financial_auditor_export_contains_consolidated_segment_and_detail_sheets(): void
    {
        config()->set('commercial_commissions.financial_vehicle_classification.contract_verified', true);
        $auditor = $this->user(ReportUser::ROLE_COMMISSION_AUDITOR);
        $this->assign('financials', $auditor);

        foreach ([
            ['id' => 'XLSX-VN-DENISSE', 'segment' => 'vn', 'status' => 'financed', 'financed' => 5000],
            ['id' => 'XLSX-VO-DENISSE', 'segment' => 'vo', 'status' => null, 'financed' => 4000],
        ] as $operation) {
            SalesforceOpportunity::query()->create([
                'salesforce_id' => $operation['id'],
                'name' => $operation['id'],
                'stage_name' => 'Contrato',
                'record_type_name' => 'Venta',
                'opportunity_record_type_formula' => 'Venta',
                'owner_delegation' => 'Bilbao',
                'financial_zone' => 'Zona Cristina',
                'financial_vehicle_segment' => $operation['segment'],
                'financial_financing_status' => $operation['status'],
                'opo_for_importe_total' => 10000,
                'importe_financiado' => $operation['financed'],
                'financial_commission' => 100,
                'financial_discount' => 0,
                'garantia_total' => 0,
                'interest_rate' => '6,99%',
                'cv_signed_date' => '2026-12-15',
            ]);
        }

        $response = $this->login($auditor)
            ->get('/informes/comisiones-comerciales/export/comisiones.xlsx?month=2026-12');

        $response->assertOk();
        $zip = new ZipArchive;
        $this->assertTrue($zip->open($response->baseResponse->getFile()->getPathname()) === true);
        $workbook = (string) $zip->getFromName('xl/workbook.xml');
        $summarySheet = (string) $zip->getFromName('xl/worksheets/sheet1.xml');
        $segmentSheet = (string) $zip->getFromName('xl/worksheets/sheet2.xml');
        $detailSheet = (string) $zip->getFromName('xl/worksheets/sheet3.xml');
        $zip->close();

        $this->assertStringContainsString('Financieros', $workbook);
        $this->assertStringContainsString('Financieros detalle', $workbook);
        $this->assertStringContainsString('Detalle financieros', $workbook);
        $this->assertStringNotContainsString('Comerciales', $workbook);
        $this->assertStringContainsString('Denisse Aguirre', $summarySheet);
        $this->assertStringContainsString('VN', $segmentSheet);
        $this->assertStringContainsString('VO', $segmentSheet);
        $this->assertStringContainsString('Responsable original', $segmentSheet);
        $this->assertStringContainsString('Financiado elegible B2', $segmentSheet);
        $this->assertStringContainsString('Coeficiente incentivo bloque 1', $segmentSheet);
        $this->assertStringContainsString('Desglose de segmento', $segmentSheet);
        $this->assertStringContainsString('XLSX-VN-DENISSE', $detailSheet);
        $this->assertStringContainsString('XLSX-VO-DENISSE', $detailSheet);
        $this->assertStringContainsString('Responsable original', $detailSheet);
        $this->assertStringContainsString('VN financiada (transversal)', $detailSheet);
    }

    public function test_assigned_financial_auditor_uses_live_detail_after_reopening_instead_of_historical_snapshot(): void
    {
        $auditor = $this->user(ReportUser::ROLE_COMMISSION_AUDITOR);
        $this->assign('financials', $auditor);
        $closure = $this->candidate('financials', $this->financialApprovalDashboard('HISTORICAL-OPP', 500.0));
        $closure->update(['status' => CommercialCommissionClosure::STATUS_REOPENED]);
        $financials = \Mockery::mock(FinancialCommissionDashboardService::class);
        $financials->shouldReceive('build')->once()->with('2026-07')->andReturn($this->financialApprovalDashboard('LIVE-OPP', 610.0));
        $this->app->instance(FinancialCommissionDashboardService::class, $financials);

        $this->login($auditor)->get('/informes/comisiones-comerciales?month=2026-07&audit_scope=financials')
            ->assertOk()
            ->assertViewHas('financialApprovalDashboard', fn (?array $dashboard): bool => data_get($dashboard, 'detail_rows.0.opportunity_id') === 'LIVE-OPP')
            ->assertSee('LIVE-OPP')
            ->assertDontSee('HISTORICAL-OPP')
            ->assertDontSee('Conciliacion financiera');
    }

    public function test_financial_detail_fails_closed_for_auditor_assigned_to_another_scope(): void
    {
        $financialApprover = $this->user(ReportUser::ROLE_COMMISSION_AUDITOR);
        $otherAuditor = $this->user(ReportUser::ROLE_COMMISSION_AUDITOR);
        $this->assign('financials', $financialApprover);
        $this->assign('commercials', $otherAuditor);
        $this->candidate('financials', $this->financialApprovalDashboard('PRIVATE-FINANCIAL-OPP', 777.77));

        $this->login($otherAuditor)->get('/informes/comisiones-comerciales?month=2026-07&audit_scope=financials')
            ->assertOk()
            ->assertViewHas('financialApprovalDashboard', null)
            ->assertDontSee('PRIVATE-FINANCIAL-OPP')
            ->assertDontSee('Trazabilidad por Opportunity')
            ->assertDontSee('Conciliacion financiera');
    }

    /** @return array<string, mixed> */
    private function financialApprovalDashboard(string $opportunityId, float $commission): array
    {
        return [
            'month' => '2026-07',
            'month_label' => 'julio 2026',
            'ready' => true,
            'issues' => [],
            'warnings' => [],
            'diagnostics' => [
                'eligible_operations_count' => 1,
                'financial_commission_included' => 1800.0,
            ],
            'summary_rows' => [[
                'summary_label' => 'Responsable snapshot',
                'commission_mode' => 'standard_blocks',
                'final_commission' => $commission,
                'operations_count' => 1,
                'amount_total' => 20000.0,
                'amount_financed' => 15000.0,
                'financed_percentage' => 75.0,
                'financial_commission_total' => 1800.0,
                'financial_discount_total' => 100.0,
                'net_commission' => 1700.0,
                'block_1_commission' => 300.0,
                'profitability_percentage' => 8.0,
                'block_2_commission' => 300.0,
                'premium_guarantee_total' => 1.0,
                'block_3_commission' => 303.31,
            ]],
            'delegation_rows' => [],
            'detail_rows' => [[
                'summary_label' => 'Responsable snapshot',
                'delegation_name' => 'Delegación snapshot',
                'opportunity_id' => $opportunityId,
                'opportunity_name' => 'Operación congelada',
                'interest_rate' => '8.0',
                'profitability_reason' => 'Elegible',
                'amount_financed' => 15000.0,
                'financial_commission' => 1800.0,
                'financial_discount' => 100.0,
            ]],
        ];
    }

    public function test_only_pending_finished_available_scopes_can_be_approved(): void
    {
        $user = $this->user();
        $this->assign('financials', $user);
        $closure = $this->candidate('financials');
        foreach (['provisional', 'reopened', 'definitive'] as $status) {
            $closure->update(['status' => $status]);
            $before = $this->economicState();
            $this->approve($user, 'financials')->assertSessionHasErrors('month');
            $this->assertNull($closure->fresh()->approved_by);
            $this->assertNull($closure->fresh()->approved_at);
            $this->assertSame($before, $this->economicState());
        }
        $this->login($user)->post('/informes/comisiones-comerciales/closure/approve', ['month' => '2026-06', 'closure_scope' => 'financials'])->assertSessionHasErrors('closure_scope');
        $this->login($user)->post('/informes/comisiones-comerciales/closure/approve', ['month' => now()->format('Y-m'), 'closure_scope' => 'financials'])->assertSessionHasErrors('month');
    }

    public function test_reassignment_is_audited_without_rewriting_historical_approval(): void
    {
        $this->freezeTime();
        $admin = $this->user('admin');
        $first = $this->user();
        $second = $this->user();
        $payload = array_fill_keys(CommercialCommissionClosure::CLOSABLE_SCOPES, null);
        $payload['financials'] = $first->id;
        $this->login($admin)->get('/informes/permisos-informes')->assertOk()
            ->assertViewHas('commissionScopes', CommercialCommissionClosure::CLOSABLE_SCOPES);
        $this->login($admin)->put('/informes/permisos-informes/commission-approvers', ['approvers' => $payload])->assertSessionHasNoErrors();
        $closure = $this->candidate('financials');
        $this->approve($first, 'financials')->assertSessionHasNoErrors();
        $historicalState = $this->economicState();
        $payload['financials'] = $second->id;
        $this->login($admin)->put('/informes/permisos-informes/commission-approvers', ['approvers' => $payload])->assertSessionHasNoErrors();
        $event = DB::table('commercial_commission_approver_events')->latest('id')->first();
        $this->assertSame(['previous_user_id' => $first->id, 'new_user_id' => $second->id, 'actor_user_id' => $admin->id], json_decode($event->context, true));
        $this->assertSame($historicalState, $this->economicState());
        $this->assertSame('financials', $event->closure_scope);
        $this->assertSame($admin->id, $event->report_user_id);
        $this->assertSame(now()->toDateTimeString(), $event->created_at);
        $this->assertSame($first->id, $closure->fresh()->approved_by);
        $this->assertSame('definitive', $closure->fresh()->status);
        $payload['financials'] = null;
        $this->login($admin)->put('/informes/permisos-informes/commission-approvers', ['approvers' => $payload])->assertSessionHasErrors('approvers.financials');
    }

    private function approverPayload(): array
    {
        return CommercialCommissionApprover::query()->pluck('report_user_id', 'closure_scope')->all();
    }

    public function test_admin_sees_exactly_one_approval_form_per_authorized_pending_scope(): void
    {
        $admin = $this->user('admin');
        $other = $this->user('director');
        foreach (['commercials', 'financials', 'delegations'] as $scope) {
            $this->candidate($scope);
        }
        $this->assign('financials', $admin);
        $this->assign('delegations', $other);
        $response = $this->login($admin)->get('/informes/comisiones-comerciales?month=2026-07');
        $response->assertOk()->assertViewHas('directorApprovalOverview', fn (array $rows): bool => array_column($rows, 'scope') === ['commercials', 'area_manager', 'financials', 'call_center', 'contact_center']);
        $this->assertSame(3, substr_count($response->getContent(), 'action="'.route('reports.commercial-commissions.closure.reopen').'"'));
        $response->assertSee('Reabrir preparación');
        $dom = new \DOMDocument;
        @$dom->loadHTML($response->getContent());
        $xpath = new \DOMXPath($dom);
        $forms = $xpath->query('//form[@action="'.route('reports.commercial-commissions.closure.approve').'"]');
        $this->assertSame(2, $forms->length);
        $scopes = [];
        foreach ($forms as $form) {
            $scopes[] = $xpath->query('.//input[@name="closure_scope"]', $form)->item(0)->getAttribute('value');
        }
        $this->assertSame(['commercials', 'financials'], $scopes);
        $this->approve($admin, 'delegations')->assertForbidden();
        $this->approve($admin, 'commercials')->assertRedirect()->assertSessionHasNoErrors();
        $this->approve($admin, 'financials')->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame(2, DB::table('commercial_commission_closure_events')->where('action', 'approved')->count());
        $response = $this->login($admin)->get('/informes/comisiones-comerciales?month=2026-07');
        $response->assertOk()->assertSee('Motivo de reapertura')->assertSee('Preparación de comisiones');
        $this->assertSame(3, substr_count($response->getContent(), 'action="'.route('reports.commercial-commissions.closure.reopen').'"'));
    }

    public function test_blocked_form_requires_explicit_active_replacement_and_rolls_back_all_scopes(): void
    {
        $admin = $this->user('admin');
        $inactive = $this->user();
        $replacement = $this->user();
        $this->assign('financials', $inactive);
        $this->assign('commercials', $admin);
        $inactive->update(['is_active' => false]);
        $response = $this->login($admin)->get('/informes/permisos-informes');
        $response->assertOk()->assertSee('Financieros: aprobación bloqueada.')
            ->assertDontSee('value="'.$inactive->id.'"', false);
        $payload = $this->approverPayload();
        $payload['financials'] = null;
        $payload['commercials'] = $replacement->id;
        $before = CommercialCommissionApprover::query()->get()->toArray();
        $this->login($admin)->followingRedirects()->from('/informes/permisos-informes')->put('/informes/permisos-informes/commission-approvers', ['approvers' => $payload])
            ->assertOk()->assertSee('Seleccione un aprobador activo para Financieros; la asignación explícita no se puede vaciar.')
            ->assertSee('id="approver_error_financials"', false)
            ->assertSee('aria-describedby="approver_error_financials"', false);
        $this->assertSame($before, CommercialCommissionApprover::query()->get()->toArray());
        $this->assertDatabaseCount('commercial_commission_approver_events', 0);
        $payload['financials'] = $replacement->id;
        $payload['commercials'] = $admin->id;
        $this->login($admin)->put('/informes/permisos-informes/commission-approvers', ['approvers' => $payload])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertDatabaseHas('commercial_commission_approvers', ['closure_scope' => 'financials', 'report_user_id' => $replacement->id]);
        $this->assertDatabaseCount('commercial_commission_approver_events', 1);
        $saved = CommercialCommissionApprover::query()->get()->toArray();
        $this->login($admin)->put('/informes/permisos-informes/commission-approvers', ['approvers' => $payload])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame($saved, CommercialCommissionApprover::query()->get()->toArray());
        $this->assertDatabaseCount('commercial_commission_approver_events', 1);
        $this->assertNull(CommercialCommissionApprover::where('closure_scope', 'delegations')->first()->configured_at);
    }

    public function test_deleted_approver_is_shown_blocked_and_can_be_replaced(): void
    {
        $admin = $this->user('admin');
        $deleted = $this->user();
        $replacement = $this->user();
        $this->assign('financials', $deleted);
        $deleted->delete();
        $this->login($admin)->get('/informes/permisos-informes')->assertOk()->assertSee('Financieros: aprobación bloqueada.');
        $payload = $this->approverPayload();
        $payload['financials'] = $replacement->id;
        $this->login($admin)->put('/informes/permisos-informes/commission-approvers', ['approvers' => $payload])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertDatabaseHas('commercial_commission_approvers', ['closure_scope' => 'financials', 'report_user_id' => $replacement->id]);
        $this->assertNotNull(CommercialCommissionApprover::where('closure_scope', 'financials')->first()->configured_at);
    }

    public function test_nonexistent_inactive_and_manipulated_assignments_leave_all_assignments_intact(): void
    {
        $admin = $this->user('admin');
        $active = $this->user();
        $inactive = $this->user();
        $inactive->update(['is_active' => false]);
        $before = CommercialCommissionApprover::query()->get()->toArray();
        foreach ([$inactive->id, 999999999] as $invalidId) {
            $payload = $this->approverPayload();
            $payload['commercials'] = $active->id;
            $payload['financials'] = $invalidId;
            $this->login($admin)->put('/informes/permisos-informes/commission-approvers', ['approvers' => $payload])->assertSessionHasErrors('approvers.financials');
            $this->assertSame($before, CommercialCommissionApprover::query()->get()->toArray());
            $this->assertDatabaseCount('commercial_commission_approver_events', 0);
        }
        $payload = $this->approverPayload();
        $payload['injected_scope'] = $active->id;
        $this->login($admin)->put('/informes/permisos-informes/commission-approvers', ['approvers' => $payload])->assertSessionHasErrors('approvers');
        $this->assertSame($before, CommercialCommissionApprover::query()->get()->toArray());
    }

    public function test_missing_candidate_invalid_scope_and_other_pending_scope_do_not_change_economics(): void
    {
        $user = $this->user();
        $this->assign('financials', $user);
        $this->candidate('commercials');
        $before = $this->economicState();
        $this->approve($user, 'commercials')->assertForbidden();
        $this->approve($user, 'financials')->assertSessionHasErrors('month');
        $this->approve($user, 'invalid')->assertSessionHasErrors('closure_scope');
        $this->assertSame($before, $this->economicState());
        $closure = $this->candidate('financials');
        $closure->snapshots()->delete();
        $before = $this->economicState();
        $this->approve($user, 'financials')->assertSessionHasErrors('snapshot');
        $this->assertSame($before, $this->economicState());
    }

    public function test_missing_or_inconsistent_assignment_denies_instead_of_restoring_legacy(): void
    {
        $admin = $this->user('admin');
        $this->candidate('financials');
        $assignment = CommercialCommissionApprover::where('closure_scope', 'financials')->firstOrFail();
        $assignment->update(['report_user_id' => $admin->id]);
        $before = $this->economicState();
        $this->approve($admin, 'financials')->assertForbidden();
        $payload = $this->approverPayload();
        $this->login($admin)->put('/informes/permisos-informes/commission-approvers', ['approvers' => $payload])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertNotNull($assignment->fresh()->configured_at);
        $assignment->delete();
        $this->approve($admin, 'financials')->assertForbidden();
        $this->assertSame($before, $this->economicState());
        $this->login($admin)->get('/informes/comisiones-comerciales?month=2026-07')->assertOk()
            ->assertViewHas('directorApprovalOverview', fn (array $rows): bool => ! in_array('financials', array_column($rows, 'scope'), true));
        $assignmentsBefore = CommercialCommissionApprover::query()->get()->toArray();
        $payload = array_fill_keys(CommercialCommissionClosure::CLOSABLE_SCOPES, null);
        $payload['commercials'] = $admin->id;
        $this->login($admin)->put('/informes/permisos-informes/commission-approvers', ['approvers' => $payload])->assertSessionHasErrors('approvers');
        $this->assertSame($assignmentsBefore, CommercialCommissionApprover::query()->get()->toArray());
    }

    public function test_assignment_cannot_grant_report_access_to_stock_only_user(): void
    {
        $user = $this->user('stock_only');
        $this->assign('financials', $user);
        $this->candidate('financials');
        $before = $this->economicState();
        $this->login($user)->postJson('/informes/comisiones-comerciales/closure/approve', ['month' => '2026-07', 'closure_scope' => 'financials'])->assertForbidden();
        $request = Request::create('/');
        $request->setLaravelSession($this->app['session.store']);
        $this->assertSame([], ReportUserAccess::commissionApprovalScopes($request));
        $this->assertSame($before, $this->economicState());
    }

    public function test_initial_schema_contains_exactly_six_unique_unconfigured_scopes(): void
    {
        $expected = CommercialCommissionClosure::CLOSABLE_SCOPES;
        sort($expected);
        $this->assertSame($expected, CommercialCommissionApprover::orderBy('closure_scope')->pluck('closure_scope')->all());
        $this->assertDatabaseCount('commercial_commission_approvers', 6);
        $this->assertSame(0, CommercialCommissionApprover::whereNotNull('configured_at')->orWhereNotNull('report_user_id')->count());
        $this->expectException(UniqueConstraintViolationException::class);
        DB::table('commercial_commission_approvers')->insert(['closure_scope' => 'financials']);
    }

    public function test_assignment_foreign_key_rejects_nonexistent_user(): void
    {
        $this->expectException(QueryException::class);
        DB::table('commercial_commission_approvers')->where('closure_scope', 'financials')->update(['report_user_id' => 999999999]);
    }

    public function test_feature_migration_rollback_only_removes_its_own_tables(): void
    {
        $closure = $this->candidate('financials');
        $before = $this->economicState();
        $migration = require database_path('migrations/2026_10_19_120000_create_commercial_commission_approvers.php');
        try {
            $migration->down();
            $this->assertFalse(Schema::hasTable('commercial_commission_approvers'));
            $this->assertFalse(Schema::hasTable('commercial_commission_approver_events'));
            foreach (['report_users', 'report_access_settings', 'commercial_commission_closures', 'commercial_commission_snapshots', 'commercial_commission_closure_events'] as $table) {
                $this->assertTrue(Schema::hasTable($table));
            }
            $this->assertSame($before, $this->economicState());
        } finally {
            $migration->up();
        }
    }

    public function test_approval_never_rebuilds_dashboards_and_resolution_is_cached_per_request(): void
    {
        $user = $this->user();
        $this->assign('financials', $user);
        $this->candidate('financials');
        $financial = \Mockery::mock(FinancialCommissionDashboardService::class);
        $financial->shouldNotReceive('build');
        $this->app->instance(FinancialCommissionDashboardService::class, $financial);
        $this->approve($user, 'financials')->assertRedirect()->assertSessionHasNoErrors();
        $request = Request::create('/');
        $request->setLaravelSession($this->app['session.store']);
        DB::enableQueryLog();
        DB::flushQueryLog();
        try {
            $this->assertSame(['financials'], ReportUserAccess::commissionApprovalScopes($request));
            foreach (CommercialCommissionClosure::CLOSABLE_SCOPES as $scope) {
                $this->assertSame($scope === 'financials', ReportUserAccess::canApproveCommissionClosure($request, $scope));
            }
            $queries = collect(DB::getQueryLog());
            $this->assertSame(1, $queries->filter(fn (array $query): bool => str_contains($query['query'], 'commercial_commission_approvers'))->count());
        } finally {
            DB::disableQueryLog();
        }
    }

    public function test_administration_persists_six_assignments_in_one_audited_operation(): void
    {
        $admin = $this->user('admin');
        $payload = [];
        foreach (CommercialCommissionClosure::CLOSABLE_SCOPES as $scope) {
            $payload[$scope] = $this->user()->id;
        }
        $this->login($admin)->put('/informes/permisos-informes/commission-approvers', ['approvers' => $payload])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame($payload, $this->approverPayload());
        $this->assertDatabaseCount('commercial_commission_approver_events', 6);
        $this->assertSame(6, CommercialCommissionApprover::whereNotNull('configured_at')->count());
    }
}
