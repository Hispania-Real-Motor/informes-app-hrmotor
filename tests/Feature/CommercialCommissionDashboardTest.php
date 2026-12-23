<?php

namespace Tests\Feature;

use App\Http\Controllers\Reports\CommercialCommissions\CommercialCommissionDashboardController;
use App\Models\CommercialCommissionApprover;
use App\Models\CommercialCommissionClosure;
use App\Models\CommercialCommissionSnapshot;
use App\Models\ReportSyncRun;
use App\Models\ReportUser;
use App\Models\SalesforceOpportunity;
use App\Models\SalesforceReview;
use App\Models\SalesforceUser;
use App\Services\Reports\AreaManagerCommissions\AreaManagerCommissionDashboardService;
use App\Services\Reports\CommercialCommissions\CommercialCommissionClosureService;
use App\Services\Reports\CommercialCommissions\CommercialCommissionDashboardService;
use App\Services\Reports\CommercialCommissions\CommercialCommissionDelegationReviewsService;
use App\Services\Reports\CommercialCommissions\CommercialCommissionFormulaConfigService;
use App\Services\Reports\ContactCenterCommissions\ContactCenterCommissionDashboardService;
use App\Services\Reports\FinancialCommissions\FinancialCommissionAttributionService;
use App\Services\Reports\FinancialCommissions\FinancialCommissionDashboardService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Mockery;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;
use ZipArchive;

class CommercialCommissionDashboardTest extends TestCase
{
    use RefreshDatabase;

    private int $reportUserSequence = 0;

    protected function setUp(): void
    {
        parent::setUp();

        Http::fake([
            'https://app.hrmotor.com/api/internal/google-reviews/count*' => Http::response([
                'month' => '06-26',
                'location' => 'HR Motor || Test',
                'reviews_count' => 0,
                'average_rating' => null,
            ], 200),
        ]);
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    public function test_commercial_penalty_sheet_exposes_nominal_and_bracket_adjusted_impact_without_recalculating_commission(): void
    {
        $method = new \ReflectionMethod(CommercialCommissionDashboardController::class, 'commercialCommissionSheet');
        $method->setAccessible(true);

        $sheet = $method->invoke(app(CommercialCommissionDashboardController::class), 'Comerciales', 'Comercial', [
            [
                'commercial_name' => 'José Luis Mejías',
                'final_commission' => 836.42,
                'discount_penalty_amount' => 201.75,
                'delivery_bracket_percent' => 100,
                'guarantee_penalty' => 46.83,
                'reviews_penalty' => 0.0,
                'financing_penalty' => 46.83,
                'financing_cancellation_penalty_amount' => 0.0,
                'total_penalties' => 93.66,
            ],
            [
                'commercial_name' => 'Tramo inferior',
                'final_commission' => 100.00,
                'discount_penalty_amount' => 201.75,
                'delivery_bracket_percent' => 80,
                'guarantee_penalty' => 10.00,
                'reviews_penalty' => 0.0,
                'financing_penalty' => 0.0,
                'financing_cancellation_penalty_amount' => 0.0,
                'total_penalties' => 10.00,
            ],
            [
                'commercial_name' => 'Sin penalizaciones',
                'final_commission' => 50.00,
                'discount_penalty_amount' => 0.0,
                'delivery_bracket_percent' => 80,
                'guarantee_penalty' => 0.0,
                'reviews_penalty' => 0.0,
                'financing_penalty' => 0.0,
                'financing_cancellation_penalty_amount' => 0.0,
                'total_penalties' => 0.0,
            ],
            [
                'commercial_name' => 'Datos incompletos',
                'final_commission' => null,
                'discount_penalty_amount' => null,
                'delivery_bracket_percent' => null,
                'guarantee_penalty' => null,
                'reviews_penalty' => null,
                'financing_penalty' => null,
                'financing_cancellation_penalty_amount' => null,
                'total_penalties' => null,
            ],
        ]);

        $this->assertSame([
            'Comercial', 'Comision final', 'Pen. descuentos', 'Impacto descuento (tramo)',
            'Pen. garantías', 'Pen. reseñas', 'Pen. financiación', 'Pen. cancelación fin.',
            'Pen. posteriores', 'Impacto pen. total',
        ], $sheet['headers']);
        $this->assertSame([836.42, 201.75, 201.75, 46.83, 0.0, 46.83, 0.0, 93.66, 295.41], array_slice($sheet['rows'][0], 1));
        $this->assertSame(161.4, $sheet['rows'][1][3]);
        $this->assertSame(171.4, $sheet['rows'][1][9]);
        $this->assertSame(0.0, $sheet['rows'][2][9]);
        $this->assertSame(
            ['Datos incompletos', 'Pendiente', 'Pendiente', 'Pendiente', 'Pendiente', 'Pendiente', 'Pendiente', 'Pendiente', 'Pendiente', 'Pendiente'],
            $sheet['rows'][3],
        );
    }

    public function test_commercial_penalties_are_visible_in_screen_and_real_xlsx_from_the_same_definitive_snapshot(): void
    {
        $this->seedCommercialPenaltySnapshot();
        $session = $this->authenticatedSession(ReportUser::ROLE_ADMIN);

        $page = $this->withSession($session)
            ->get('/informes/comisiones-comerciales?month=2026-11');

        $page->assertOk()
            ->assertSee('José Luis Mejías')
            ->assertSee('Pen. descuentos')
            ->assertSee('Pen. garantías')
            ->assertSee('Pen. reseñas')
            ->assertSee('Pen. financiación')
            ->assertSee('201,75')
            ->assertSee('46,83')
            ->assertSee('93,66')
            ->assertSee('295,41')
            ->assertSee('836,42')
            ->assertSee('data-column="discount_penalty_amount">Pen. descuentos', false)
            ->assertSee('data-column="guarantee_penalty">Pen. garantías', false)
            ->assertSee('data-column="penalty_impact_total">Impacto pen. total', false);

        $response = $this->withSession($session)
            ->get('/informes/comisiones-comerciales/export/comisiones.xlsx?month=2026-11');

        $response->assertOk();
        $zip = new ZipArchive;
        $this->assertTrue($zip->open($response->baseResponse->getFile()->getPathname()) === true);
        $sheet = (string) $zip->getFromName('xl/worksheets/sheet1.xml');
        $zip->close();

        $this->assertStringContainsString('Pen. descuentos', $sheet);
        $this->assertStringContainsString('Pen. garantías', $sheet);
        $this->assertStringContainsString('<v>836.42</v>', $sheet);
        $this->assertStringContainsString('<v>201.75</v>', $sheet);
        $this->assertStringContainsString('<v>46.83</v>', $sheet);
        $this->assertStringContainsString('<v>93.66</v>', $sheet);
        $this->assertStringContainsString('<v>295.41</v>', $sheet);
    }

    public function test_store_manager_export_reserves_definitive_label_for_approved_snapshots(): void
    {
        $method = new \ReflectionMethod(CommercialCommissionDashboardController::class, 'storeManagerCommissionSheet');
        $method->setAccessible(true);
        $row = [[
            'delegation_name' => 'A Coruña',
            'store_manager_plan' => 'october_2026',
            'store_manager_status' => 'calculated',
            'store_manager_display_status_code' => 'calculated',
            'store_manager_display_status_label' => 'Calculada',
            'objective_reached' => false,
            'objective_status' => 'not_applicable',
            'objective_status_label' => 'Objetivo no aplicable',
            'total_commission' => 100.0,
            'store_manager_partial_total' => -150.0,
            'store_manager_partial_estimate_total' => 0.0,
            'reviews_technical_status' => 'remote_error',
            'reviews_technical_reason' => 'remote_http_error',
            'reviews_mapping_location' => 'HR Motor || Badajoz',
            'reviews_remote_status' => 404,
        ]];

        $liveSheet = $method->invoke(app(CommercialCommissionDashboardController::class), $row);
        $approvedSheet = $method->invoke(app(CommercialCommissionDashboardController::class), $row, [], false, true);

        $this->assertContains('Total calculado', $liveSheet['headers']);
        $this->assertContains('Total definitivo', $approvedSheet['headers']);
        $this->assertContains('Estimación parcial visible', $liveSheet['headers']);
        $this->assertContains('Estado objetivo', $liveSheet['headers']);
        $this->assertContains('Estado técnico reseñas', $liveSheet['headers']);
        $this->assertSame(-150.0, $liveSheet['rows'][0][array_search('Subtotal parcial', $liveSheet['headers'], true)]);
        $this->assertSame(0.0, $liveSheet['rows'][0][array_search('Estimación parcial visible', $liveSheet['headers'], true)]);
        $this->assertSame('remote_error', $liveSheet['rows'][0][array_search('Estado técnico reseñas', $liveSheet['headers'], true)]);
        $this->assertSame(404, $liveSheet['rows'][0][array_search('HTTP reseñas', $liveSheet['headers'], true)]);
        $this->assertSame('Objetivo no aplicable', $liveSheet['rows'][0][array_search('Estado objetivo', $liveSheet['headers'], true)]);
    }

    public function test_store_manager_executive_sheet_uses_the_confirmed_columns_without_technical_fields(): void
    {
        $method = new \ReflectionMethod(CommercialCommissionDashboardController::class, 'storeManagerExecutiveCommissionSheet');
        $method->setAccessible(true);
        $rows = [
            [
                'delegation_name' => 'Rivas',
                'store_manager_name' => 'Jefe Rivas',
                'target_deliveries' => 10,
                'deliveries_count' => 18,
                'individual_deliveries_count' => 17,
                'target_purchases' => 5,
                'purchases_count' => 5,
                'store_deliveries_incentive' => 120.0,
                'store_purchases_incentive' => 80.0,
                'store_reviews_adjustment' => 150.0,
                'reviews_count' => 6,
                'reviews_average_rating' => 5.0,
                'total_commission' => 350.0,
            ],
            [
                'delegation_name' => 'Castellón',
                'store_manager_name' => null,
                'target_deliveries' => 10,
                'deliveries_count' => 9,
                'individual_deliveries_count' => 9,
                'target_purchases' => 5,
                'purchases_count' => 4,
                'store_deliveries_incentive' => 60.0,
                'store_purchases_incentive' => null,
                'store_reviews_adjustment' => null,
                'reviews_count' => null,
                'reviews_average_rating' => null,
                'total_commission' => null,
            ],
        ];

        $sheet = $method->invoke(app(CommercialCommissionDashboardController::class), $rows, '2026-11', 'Calculada · pendiente de aprobación');

        $this->assertSame([
            'Tienda', 'Jefe', 'Meta entregas', 'Entregas', 'Ventas', 'Meta compras', 'Compras',
            'Incentivo entregas', 'Incentivo compras', 'Reseñas — importe', 'Número de reseñas',
            'Valoración media', 'Total',
        ], $sheet['headers']);
        $this->assertSame('Jefe Rivas', $sheet['rows'][0][1]);
        $this->assertSame(17, $sheet['rows'][0][4]);
        $this->assertNull($sheet['rows'][1][8]);
        $this->assertNull($sheet['rows'][1][10]);
        $this->assertSame('Importe visible · pendiente de certificación', $sheet['totals'][0]);
        $this->assertSame(350.0, $sheet['totals'][12]);
        $this->assertNull($sheet['totals'][11]);
        $this->assertSame('currency_pending', $sheet['cell_formats'][0][12]);
        $this->assertSame([], $sheet['cell_formats'][1]);
        $this->assertSame('2026-11', $sheet['metadata'][0]['value']);
        $this->assertNotContains('Compartidas', $sheet['headers']);
        $this->assertNotContains('Estado', $sheet['headers']);
        $this->assertNotContains('Equipo económico', $sheet['headers']);
        $this->assertNotContains('Incidencias', $sheet['headers']);
    }

    public function test_store_manager_executive_sheet_preserves_operational_partial_unknown_zero_and_empty_amounts(): void
    {
        $method = new \ReflectionMethod(CommercialCommissionDashboardController::class, 'storeManagerExecutiveCommissionSheet');
        $method->setAccessible(true);
        $controller = app(CommercialCommissionDashboardController::class);

        $operational = $method->invoke($controller, [[
            'delegation_name' => 'Rivas',
            'store_manager_operational_total' => 410.0,
            'total_commission' => null,
        ]], '2026-11', 'Cálculo provisional');
        $this->assertSame(410.0, $operational['rows'][0][12]);
        $this->assertSame('currency_operational', $operational['cell_formats'][0][12]);
        $this->assertSame('Total operativo provisional · pendiente de certificación', $operational['totals'][0]);
        $this->assertSame(410.0, $operational['totals'][12]);

        $partial = $method->invoke($controller, [[
            'delegation_name' => 'Castellón',
            'store_manager_partial_total' => -150.0,
            'store_manager_partial_estimate_total' => 0.0,
            'total_commission' => null,
        ]], '2026-11', 'Cálculo provisional');
        $this->assertSame(0.0, $partial['rows'][0][12]);
        $this->assertSame('currency_partial', $partial['cell_formats'][0][12]);
        $this->assertSame('Estimación parcial · no aprobable', $partial['totals'][0]);
        $this->assertSame(0.0, $partial['totals'][12]);

        $unknown = $method->invoke($controller, [[
            'delegation_name' => 'Badajoz',
            'total_commission' => null,
        ]], '2026-11', 'Cálculo provisional');
        $this->assertSame('Pendiente', $unknown['rows'][0][12]);
        $this->assertSame([], $unknown['cell_formats'][0]);
        $this->assertSame('Importe visible · pendiente de certificación', $unknown['totals'][0]);
        $this->assertNull($unknown['totals'][12]);

        $zero = $method->invoke($controller, [[
            'delegation_name' => 'Manresa',
            'total_commission' => 0.0,
        ]], '2026-11', 'Definitivo');
        $this->assertSame(0.0, $zero['rows'][0][12]);
        $this->assertSame('currency_definitive', $zero['cell_formats'][0][12]);
        $this->assertSame('Total definitivo', $zero['totals'][0]);
        $this->assertSame(0.0, $zero['totals'][12]);

        $empty = $method->invoke($controller, [], '2026-11', 'Cálculo provisional');
        $this->assertSame([], $empty['rows']);
        $this->assertSame('Sin datos', $empty['totals'][0]);
        $this->assertNull($empty['totals'][12]);
    }

    public function test_store_manager_economic_presentation_keeps_categories_exclusive_and_preserves_partial_audit_values(): void
    {
        $method = new \ReflectionMethod(CommercialCommissionDashboardController::class, 'storeManagerEconomicPresentation');
        $method->setAccessible(true);

        $presentation = $method->invoke(
            app(CommercialCommissionDashboardController::class),
            [
                ['total_commission' => 100.0],
                ['store_manager_operational_total' => 200.0],
                ['store_manager_partial_total' => -150.0, 'store_manager_partial_estimate_total' => 0.0],
                [],
            ],
            false,
            ['ready' => true],
            null,
        );

        $this->assertSame(1, $presentation['calculated_count']);
        $this->assertSame(100.0, $presentation['calculated_subtotal']);
        $this->assertSame(1, $presentation['operational_provisional_count']);
        $this->assertSame(200.0, $presentation['operational_provisional_additional_subtotal']);
        $this->assertSame(1, $presentation['partial_estimate_count']);
        $this->assertSame(0.0, $presentation['partial_estimate_subtotal']);
        $this->assertSame(-150.0, $presentation['partial_arithmetic_subtotal']);
        $this->assertSame(1, $presentation['partial_arithmetic_audit_count']);
        $this->assertSame(300.0, $presentation['visible_amount_sum']);
        $this->assertSame(3, $presentation['pending_delegation_count']);
        $this->assertSame(3, $presentation['pending_certification_count']);
        $this->assertSame(1, $presentation['no_visible_amount_count']);
        $this->assertSame(0, $presentation['partial_arithmetic_count']);
        $this->assertNull($presentation['complete_operational_total']);
        $this->assertNull($presentation['certifiable_calculated_total']);
        $this->assertNull($presentation['definitive_total']);
    }

    public function test_store_manager_economic_presentation_exposes_certifiable_and_definitive_totals_only_for_complete_rows(): void
    {
        $method = new \ReflectionMethod(CommercialCommissionDashboardController::class, 'storeManagerEconomicPresentation');
        $method->setAccessible(true);
        $controller = app(CommercialCommissionDashboardController::class);
        $rows = [['total_commission' => 100.0], ['total_commission' => 50.0]];

        $calculated = $method->invoke($controller, $rows, false, ['ready' => true], null);
        $this->assertSame(150.0, $calculated['complete_operational_total']);
        $this->assertSame(150.0, $calculated['certifiable_calculated_total']);
        $this->assertNull($calculated['definitive_total']);

        $definitive = $method->invoke($controller, $rows, true, ['ready' => true], null);
        $this->assertSame(150.0, $definitive['definitive_total']);
        $this->assertSame('Total definitivo', $definitive['status_label']);
    }

    public function test_store_manager_economic_presentation_separates_visible_states_from_pending_certification_and_keeps_full_raw_audit_universe(): void
    {
        $method = new \ReflectionMethod(CommercialCommissionDashboardController::class, 'storeManagerEconomicPresentation');
        $method->setAccessible(true);
        $rows = [];

        for ($index = 0; $index < 16; $index++) {
            $rows[] = [
                'total_commission' => 100.0,
                'store_manager_partial_total' => 10.0,
                'store_reviews_adjustment' => 5.0,
                'store_manager_status' => 'calculated',
                'store_manager_status_code' => 'calculated',
                'store_manager_certification_issues' => [],
                'store_manager_economic_issues' => [],
                'store_manager_global_issues' => [],
            ];
        }
        for ($index = 0; $index < 18; $index++) {
            $rows[] = [
                'store_manager_operational_total' => 200.0,
                'store_manager_partial_total' => 20.0,
                'store_reviews_adjustment' => 0.0,
                'store_manager_status' => 'pending_source',
                'store_manager_status_code' => 'pending_source',
                'store_manager_certification_issues' => ['roster_pending'],
            ];
        }
        $rows[] = [
            'store_manager_partial_total' => -150.0,
            'store_reviews_adjustment' => 0.0,
            'store_manager_status' => 'pending_source',
            'store_manager_status_code' => 'pending_source',
            'store_manager_certification_issues' => ['reviews_pending'],
        ];

        $presentation = $method->invoke(
            app(CommercialCommissionDashboardController::class),
            $rows,
            false,
            ['ready' => true],
            null,
        );

        $this->assertSame(35, $presentation['delegation_count']);
        $this->assertSame(16, $presentation['calculated_count']);
        $this->assertSame(18, $presentation['operational_provisional_count']);
        $this->assertSame(1, $presentation['partial_estimate_count']);
        $this->assertSame(0, $presentation['definitive_count']);
        $this->assertSame(35, $presentation['visible_amount_count']);
        $this->assertSame(0, $presentation['no_visible_amount_count']);
        $this->assertSame(19, $presentation['pending_certification_count']);
        $this->assertSame(19, $presentation['pending_delegation_count']);
        $this->assertSame(5200.0, $presentation['visible_amount_sum']);
        $this->assertSame(370.0, $presentation['partial_arithmetic_subtotal']);
        $this->assertSame(35, $presentation['partial_arithmetic_audit_count']);
        $this->assertSame(80.0, $presentation['review_adjustment_subtotal']);
        $this->assertNull($presentation['complete_operational_total']);
        $this->assertNull($presentation['certifiable_calculated_total']);
        $this->assertSame('partial_estimate', $presentation['rows'][34]['category']);
        $this->assertSame(0.0, $presentation['rows'][34]['visible_value']);
    }

    public function test_store_manager_economic_presentation_uses_definitive_snapshot_total_and_keeps_zero_as_a_real_amount(): void
    {
        $method = new \ReflectionMethod(CommercialCommissionDashboardController::class, 'storeManagerEconomicPresentation');
        $method->setAccessible(true);

        $presentation = $method->invoke(
            app(CommercialCommissionDashboardController::class),
            [
                ['total_commission' => 0.0, 'store_manager_partial_total' => 0.0],
                ['total_commission' => 150.0, 'store_manager_partial_total' => 150.0],
            ],
            true,
            ['ready' => false],
            ['status' => CommercialCommissionClosure::STATUS_DEFINITIVE],
        );

        $this->assertSame(2, $presentation['definitive_count']);
        $this->assertSame(150.0, $presentation['definitive_total']);
        $this->assertSame(150.0, $presentation['visible_amount_sum']);
        $this->assertSame(2, $presentation['partial_arithmetic_audit_count']);
        $this->assertNull($presentation['visible_non_certified_sum']);
        $this->assertSame('Total definitivo', $presentation['status_label']);
    }

    public function test_store_manager_executive_sheet_keeps_historical_fields_without_reusing_active_plan_fields(): void
    {
        $method = new \ReflectionMethod(CommercialCommissionDashboardController::class, 'storeManagerExecutiveCommissionSheet');
        $method->setAccessible(true);

        $sheet = $method->invoke(app(CommercialCommissionDashboardController::class), [[
            'delegation_name' => 'Alicante',
            'store_manager_plan' => null,
            'target_deliveries' => 10,
            'deliveries_count' => 12,
            'prima_final' => 240.0,
            'reviews_commission_amount' => 150.0,
            'target_purchases' => null,
            'purchases_count' => 0,
            'store_purchases_incentive' => 0.0,
            'reviews_count' => 0,
            'total_commission' => 390.0,
        ], [
            'delegation_name' => 'Elche',
            'store_manager_plan' => null,
            'target_deliveries' => 0,
            'deliveries_count' => 0,
            'prima_final' => 0.0,
            'reviews_commission_amount' => 0.0,
            'target_purchases' => null,
            'purchases_count' => 0,
            'store_purchases_incentive' => 0.0,
            'reviews_count' => 0,
            'total_commission' => 0.0,
        ]], '2026-09', 'Calculada · pendiente de aprobación');

        $this->assertSame(12, $sheet['rows'][0][4]);
        $this->assertSame(240.0, $sheet['rows'][0][7]);
        $this->assertSame(150.0, $sheet['rows'][0][9]);
        $this->assertSame(0, $sheet['rows'][1][4]);
        $this->assertSame(0.0, $sheet['rows'][1][7]);
        $this->assertSame(0.0, $sheet['rows'][1][9]);
        $this->assertSame(12, $sheet['totals'][4]);
        $this->assertSame(240.0, $sheet['totals'][7]);
        $this->assertSame(150.0, $sheet['totals'][9]);
        $this->assertSame(390.0, $sheet['rows'][0][12]);
        $this->assertSame(0.0, $sheet['rows'][1][12]);
        $this->assertSame(390.0, $sheet['totals'][12]);
        $this->assertSame('Total calculado · pendiente de aprobación', $sheet['totals'][0]);
    }

    public function test_delegations_export_prefers_definitive_and_candidate_snapshots_before_live_build(): void
    {
        config()->set('services.informes_auth.enabled', true);

        foreach ([
            ['2026-09', CommercialCommissionClosure::STATUS_DEFINITIVE, 'Delegación congelada', 390.0],
            ['2026-10', CommercialCommissionClosure::STATUS_PENDING_APPROVAL, 'Delegación candidata', 410.0],
        ] as [$month, $status, $delegationName, $total]) {
            $closure = CommercialCommissionClosure::query()->create([
                'month' => $month,
                'closure_scope' => CommercialCommissionClosure::SCOPE_DELEGATIONS,
                'status' => $status,
                'snapshot_version' => 1,
                'formula_version' => 'synthetic-test',
                'data_cutoff_at' => now(),
            ]);
            CommercialCommissionSnapshot::query()->create([
                'closure_id' => $closure->id,
                'month' => $month,
                'version' => 1,
                'formula_version' => 'synthetic-test',
                'data_cutoff_at' => now(),
                'payload' => [
                    'delegations' => [
                        'month' => $month,
                        'ready' => true,
                        'delegation_rows' => [[
                            'delegation_name' => $delegationName,
                            'store_manager_plan' => null,
                            'deliveries_count' => 12,
                            'prima_final' => 240.0,
                            'reviews_commission_amount' => 150.0,
                            'total_commission' => $total,
                        ]],
                    ],
                ],
                'source_state' => ['synthetic' => true],
                'created_at' => now(),
            ]);
        }

        $dashboard = Mockery::mock(CommercialCommissionDashboardService::class);
        $dashboard->shouldReceive('build')->never();
        $this->app->instance(CommercialCommissionDashboardService::class, $dashboard);

        foreach (['2026-09' => 'Delegación congelada', '2026-10' => 'Delegación candidata'] as $month => $delegationName) {
            $response = $this->withSession($this->authenticatedSession(ReportUser::ROLE_ADMIN))
                ->get('/informes/comisiones-comerciales/export/delegaciones.xlsx?month='.$month)
                ->assertOk();
            $zip = new ZipArchive;
            $this->assertTrue($zip->open($response->baseResponse->getFile()->getPathname()) === true);
            $sheet = (string) $zip->getFromName('xl/worksheets/sheet1.xml');
            $zip->close();

            $this->assertStringContainsString($delegationName, $sheet);
            $this->assertStringContainsString('<v>'.($month === '2026-09' ? '390.00' : '410.00').'</v>', $sheet);
        }
    }

    public function test_admin_ve_tab_y_puede_entrar_a_comisiones_comerciales(): void
    {
        config()->set('services.informes_auth.enabled', true);

        $adminSession = $this->authenticatedSession(ReportUser::ROLE_ADMIN);

        $this->withSession($adminSession)
            ->get('/informes/leads')
            ->assertOk()
            ->assertSee('/informes/comisiones-comerciales', false);

        $this->withSession($adminSession)
            ->get('/informes/comisiones-comerciales')
            ->assertOk()
            ->assertSee('Comisiones Comerciales')
            ->assertSee('Mes del informe')
            ->assertSee('Exportar comisiones')
            ->assertSee('Diagnostico de datos base');
    }

    public function test_contact_center_viewer_solo_recibe_contact_center_y_no_puede_exportar_ni_cerrar(): void
    {
        config()->set('services.informes_auth.enabled', true);

        $viewer = ReportUser::query()->create([
            'name' => 'Lectura Contact Center',
            'email' => 'contact-center-only@example.test',
            'password' => Hash::make('dashboard-test-password'),
            'role' => ReportUser::ROLE_CONTACT_CENTER_VIEWER,
            'permissions' => [ReportUser::PERMISSION_STOCK_CATALOG_ALIASES_APPROVE],
            'is_active' => true,
        ]);
        $session = [
            'informes_authenticated' => true,
            'report_user_id' => $viewer->id,
            'report_user_role' => $viewer->role,
            'report_user_email' => $viewer->email,
        ];

        $commercials = Mockery::mock(CommercialCommissionDashboardService::class);
        $commercials->shouldNotReceive('build');
        $this->app->instance(CommercialCommissionDashboardService::class, $commercials);

        $contactCenter = Mockery::mock(ContactCenterCommissionDashboardService::class);
        $contactCenter->shouldReceive('build')
            ->once()
            ->with('2026-05', true)
            ->andReturn([
                'ready' => true,
                'month' => '2026-05',
                'month_label' => 'mayo 2026',
                'issues' => [],
                'warnings' => [],
                'diagnostics' => [],
                'summary_rows' => [],
                'responsible_contact_center' => null,
                'global_incidents' => [],
            ]);
        $this->app->instance(ContactCenterCommissionDashboardService::class, $contactCenter);

        $response = $this->withSession($session)
            ->get('/informes/comisiones-comerciales?month=2026-05');

        $response->assertOk()
            ->assertSee('Comisiones Contact Center')
            ->assertSee('Citas concertadas')
            ->assertSee('Acceso de solo lectura')
            ->assertSee('Contact Center')
            ->assertDontSee('>Comerciales<', false)
            ->assertDontSee('>Delegaciones<', false)
            ->assertDontSee('>Call Center<', false)
            ->assertDontSee('>Área Manager<', false)
            ->assertDontSee('>Financieros<', false)
            ->assertDontSee('Exportar comisiones')
            ->assertDontSee('Conciliacion del universo')
            ->assertDontSee('Prima ajustada')
            ->assertDontSee('Penalizaciones')
            ->assertDontSee('Margen')
            ->assertDontSee('data-commission-tab-trigger', false);

        foreach (['summary', 'financials', 'call-center', 'delegations', 'area-manager'] as $tab) {
            $this->withSession($session)
                ->get('/informes/comisiones-comerciales?month=2026-05&tab='.$tab)
                ->assertForbidden();
        }

        $this->withSession($session)
            ->get('/informes/comisiones-comerciales/export/comisiones.xlsx?month=2026-05')
            ->assertForbidden();

        foreach ([
            '/informes/comisiones-comerciales/export/call-center-missing-captador.csv?month=2026-05',
            '/informes/comisiones-comerciales/export/delegation-deliveries.csv?month=2026-05',
            '/informes/comisiones-comerciales/export/reviews-audit.csv?month=2026-05',
        ] as $exportUrl) {
            $this->withSession($session)
                ->get($exportUrl)
                ->assertForbidden();
        }

        $this->withSession($session)
            ->get('/informes/comisiones-comerciales/data/closure?month=2026-05')
            ->assertForbidden();

        $this->withSession($session)
            ->post('/informes/comisiones-comerciales/closure/prepare', [
                'month' => '2026-05',
                'closure_scope' => CommercialCommissionClosure::SCOPE_CONTACT_CENTER,
            ])
            ->assertForbidden();

        $this->withSession($session)
            ->post('/informes/comisiones-comerciales/closure/approve', [
                'month' => '2026-05',
                'closure_scope' => CommercialCommissionClosure::SCOPE_CONTACT_CENTER,
            ])
            ->assertForbidden();

        $this->withSession($session)
            ->post('/informes/comisiones-comerciales/closure/reopen', [
                'month' => '2026-05',
                'closure_scope' => CommercialCommissionClosure::SCOPE_CONTACT_CENTER,
                'reason' => 'No autorizado para este rol.',
            ])
            ->assertForbidden();

        $this->withSession($session)
            ->post('/informes/comisiones-comerciales/adjustments', [
                'operation_id' => 'OP-READONLY',
                'month' => '2026-05',
                'closure_scope' => CommercialCommissionClosure::SCOPE_CONTACT_CENTER,
                'reason' => 'No autorizado para este rol.',
            ])
            ->assertForbidden();

        foreach ([
            '/informes/usuarios',
            '/informes/permisos-informes',
            '/informes/configuracion-comisiones',
            '/informes/configuracion-comisiones/contact-center-roster',
            '/informes/penalizaciones-financiacion',
        ] as $administrationUrl) {
            $this->withSession($session)
                ->get($administrationUrl)
                ->assertForbidden();
        }
    }

    public function test_contact_center_viewer_reutiliza_snapshot_sin_construir_otros_datasets(): void
    {
        config()->set('services.informes_auth.enabled', true);

        $viewer = ReportUser::query()->create([
            'name' => 'Lectura Contact Center Snapshot',
            'email' => 'contact-center-snapshot@example.test',
            'password' => Hash::make('dashboard-test-password'),
            'role' => ReportUser::ROLE_CONTACT_CENTER_VIEWER,
            'is_active' => true,
        ]);
        $session = [
            'informes_authenticated' => true,
            'report_user_id' => $viewer->id,
            'report_user_role' => $viewer->role,
            'report_user_email' => $viewer->email,
        ];

        $commercials = Mockery::mock(CommercialCommissionDashboardService::class);
        $commercials->shouldNotReceive('build');
        $this->app->instance(CommercialCommissionDashboardService::class, $commercials);

        $contactCenter = Mockery::mock(ContactCenterCommissionDashboardService::class);
        $contactCenter->shouldNotReceive('build');
        $this->app->instance(ContactCenterCommissionDashboardService::class, $contactCenter);

        $closure = Mockery::mock(CommercialCommissionClosureService::class);
        $closure->shouldReceive('availableScopes')
            ->once()
            ->withArgs(fn (mixed $month): bool => $month instanceof CarbonImmutable)
            ->andReturn(CommercialCommissionClosure::CLOSABLE_SCOPES);
        $closure->shouldReceive('candidateOrDefinitiveSnapshot')
            ->once()
            ->with('2026-09', CommercialCommissionClosure::SCOPE_CONTACT_CENTER)
            ->andReturn([
                'contact_center' => [
                    'ready' => true,
                    'plan' => 'roster_evidence',
                    'month' => '2026-09',
                    'month_label' => 'septiembre 2026',
                    'issues' => [],
                    'warnings' => ['SNAPSHOT_CONTACT_CENTER'],
                    'diagnostics' => [
                        'opportunities_total' => 11,
                        'reviews_count' => 0,
                        'sales_count' => 11,
                        'purchases_count' => 0,
                        'operations_count' => 11,
                        'shared_sales_count' => 0,
                        'stock_150_count' => 1,
                        'commercials_count' => 1,
                        'sale_management_filter_applied' => true,
                    ],
                    'summary_rows' => [],
                    'responsible_contact_center' => null,
                    'global_incidents' => [],
                ],
            ]);
        $this->app->instance(CommercialCommissionClosureService::class, $closure);

        $this->withSession($session)
            ->get('/informes/comisiones-comerciales?month=2026-09&tab=contact-center')
            ->assertOk()
            ->assertSee('SNAPSHOT_CONTACT_CENTER');
    }

    public function test_october_link_keeps_the_selected_commission_scope_without_approving_it(): void
    {
        config()->set('services.informes_auth.enabled', true);
        CarbonImmutable::setTestNow('2026-11-10 12:00:00');

        try {
            $this->withSession($this->authenticatedSession(ReportUser::ROLE_ADMIN))
                ->get('/informes/comisiones-comerciales?month=2026-10&tab=call-center')
                ->assertOk()
                ->assertSee('value="2026-10"', false)
                ->assertSee('month=2026-10&amp;tab=call-center', false)
                ->assertSee('Mes del informe');

            $this->assertDatabaseMissing('commercial_commission_closures', [
                'month' => '2026-10',
                'status' => 'definitive',
            ]);
        } finally {
            CarbonImmutable::setTestNow();
        }
    }

    public function test_director_ve_tab_y_puede_entrar_a_comisiones_comerciales_sin_ser_admin(): void
    {
        config()->set('services.informes_auth.enabled', true);

        $session = $this->authenticatedSession(ReportUser::ROLE_DIRECTOR);

        $this->withSession($session)
            ->get('/informes/leads')
            ->assertOk()
            ->assertSee('/informes/comisiones-comerciales', false);

        $this->withSession($session)
            ->get('/informes/comisiones-comerciales')
            ->assertOk()
            ->assertSee('Comisiones Comerciales')
            ->assertDontSee('Diagnostico de datos base');
    }

    public function test_director_no_recibe_avisos_tecnicos_globales_pero_conserva_aprobacion_y_datos(): void
    {
        config()->set('services.informes_auth.enabled', true);
        $this->bindDashboardForTechnicalNoticeVisibilityTest();

        $response = $this->withSession($this->authenticatedSession(ReportUser::ROLE_DIRECTOR))
            ->get('/informes/comisiones-comerciales?month=2026-06');

        $response->assertOk()
            ->assertDontSee('El informe no esta listo para calculo final.')
            ->assertDontSee('Incidencias globales de Delegaciones')
            ->assertDontSee('GLOBAL-TECHNICAL-ISSUE')
            ->assertDontSee('Estas incidencias bloquean la certificación del periodo')
            ->assertSee('Aprobación de comisiones')
            ->assertSee('Comerciales')
            ->assertSee('Delegaciones')
            ->assertSee('data-commission-tab-panel="delegations"', false);
    }

    public function test_administracion_y_los_roles_no_director_conservan_avisos_globales(): void
    {
        config()->set('services.informes_auth.enabled', true);
        $this->bindDashboardForTechnicalNoticeVisibilityTest();

        foreach ([ReportUser::ROLE_ADMIN, ReportUser::ROLE_AREA_MANAGER] as $role) {
            $response = $this->withSession($this->authenticatedSession($role))
                ->get('/informes/comisiones-comerciales?month=2026-06');

            $response->assertOk()
                ->assertSee('El informe no esta listo para calculo final.')
                ->assertSee('Incidencias de preparación de Delegaciones')
                ->assertSee('GLOBAL-TECHNICAL-ISSUE')
                ->assertSee('Estas incidencias bloquean la certificación del periodo');
        }
    }

    public function test_delegations_view_uses_the_executive_columns_and_compact_incident_access(): void
    {
        config()->set('services.informes_auth.enabled', true);
        $payload = app(CommercialCommissionDashboardService::class)->build(
            '2026-11',
            includeSummaryRows: true,
            includeDelegationRows: true,
            includeDetails: true,
        );
        $payload['ready'] = false;
        $payload['issues'] = ['GLOBAL-TECHNICAL-ISSUE'];
        $payload['warnings'] = [];
        $payload['delegation_global_issues'] = ['GLOBAL-TECHNICAL-ISSUE'];
        $payload['store_manager_plan'] = 'october_2026';
        $payload['delegation_rows'] = [[
            'delegation_name' => 'Rivas',
            'store_manager_plan' => 'october_2026',
            'store_manager_name' => 'Jefe visible',
            'store_manager_alert' => 'Revisar rotación',
            'store_manager_manager_operational_status_label' => 'Cierre histórico verificado',
            'target_deliveries' => 10,
            'deliveries_count' => 18,
            'individual_deliveries_count' => 17,
            'target_purchases' => 5,
            'purchases_count' => 5,
            'store_deliveries_incentive' => 120.0,
            'store_purchases_incentive' => 80.0,
            'store_reviews_adjustment' => 150.0,
            'reviews_count' => 6,
            'reviews_average_rating' => 5.0,
            'reviews_technical_status' => 'available',
            'reviews_exception_applied' => false,
            'team_components' => [
                '005-TEAM' => [
                    'member_name' => 'Comercial visible',
                    'own_non_shared_deliveries' => 10,
                    'own_shared_deliveries' => 7,
                    'owner_total_deliveries' => 17,
                    'computable_individual_deliveries' => 17,
                    'owner_shared_delivery_credit_enabled' => true,
                    'delivery_incentive' => 120.0,
                    'financing' => 80.0,
                    'guarantee' => 20.0,
                    'penalty' => 0.0,
                    'subtotal' => 220.0,
                ],
            ],
            'store_manager_economic_team_status_label' => 'Equipo económico con miembros',
            'store_manager_economic_team_status' => 'populated',
            'store_manager_issues' => [],
            'total_commission' => 350.0,
        ], [
            'delegation_name' => 'Castellón',
            'store_manager_plan' => 'october_2026',
            'store_manager_name' => null,
            'target_deliveries' => 10,
            'deliveries_count' => 9,
            'individual_deliveries_count' => 9,
            'target_purchases' => 5,
            'purchases_count' => null,
            'store_deliveries_incentive' => 60.0,
            'store_purchases_incentive' => null,
            'store_reviews_adjustment' => null,
            'reviews_count' => null,
            'reviews_average_rating' => null,
            'reviews_technical_status' => 'remote_error',
            'team_components' => [],
            'store_manager_economic_team_status_label' => 'Equipo económico pendiente',
            'store_manager_economic_team_status' => 'empty_pending',
            'store_manager_issues' => [],
            'store_manager_operational_total' => 410.0,
            'store_manager_partial_total' => null,
            'store_manager_partial_estimate_total' => null,
            'total_commission' => null,
        ], [
            'delegation_name' => 'Badajoz',
            'store_manager_plan' => 'october_2026',
            'store_manager_name' => null,
            'target_deliveries' => 10,
            'deliveries_count' => null,
            'individual_deliveries_count' => null,
            'target_purchases' => null,
            'purchases_count' => null,
            'store_deliveries_incentive' => null,
            'store_purchases_incentive' => null,
            'store_reviews_adjustment' => null,
            'reviews_count' => null,
            'reviews_average_rating' => null,
            'reviews_technical_status' => 'remote_error',
            'team_components' => [],
            'store_manager_economic_team_status_label' => 'Equipo económico pendiente',
            'store_manager_economic_team_status' => 'empty_pending',
            'store_manager_issues' => [],
            'store_manager_partial_total' => -150.0,
            'store_manager_partial_estimate_total' => 0.0,
            'total_commission' => null,
        ], [
            'delegation_name' => 'Málaga Santa Bárbara',
            'store_manager_plan' => 'october_2026',
            'store_manager_name' => null,
            'target_deliveries' => null,
            'deliveries_count' => null,
            'individual_deliveries_count' => null,
            'target_purchases' => null,
            'purchases_count' => null,
            'store_deliveries_incentive' => null,
            'store_purchases_incentive' => null,
            'store_reviews_adjustment' => null,
            'reviews_count' => null,
            'reviews_average_rating' => null,
            'reviews_technical_status' => 'not_mapped',
            'team_components' => [],
            'store_manager_economic_team_status_label' => 'Equipo económico pendiente',
            'store_manager_economic_team_status' => 'empty_pending',
            'store_manager_issues' => [],
            'total_commission' => null,
        ]];

        $dashboard = Mockery::mock(CommercialCommissionDashboardService::class);
        $dashboard->shouldReceive('build')->withAnyArgs()->andReturn($payload);
        $this->app->instance(CommercialCommissionDashboardService::class, $dashboard);

        $closure = Mockery::mock(CommercialCommissionClosureService::class);
        $closure->shouldReceive('availableScopes')->withAnyArgs()->andReturn([]);
        $closure->shouldReceive('managementOverview')->withAnyArgs()->andReturn([]);
        $closure->shouldReceive('exceptionalDelegationsOverview')->withAnyArgs()->andReturn(null);
        $closure->shouldReceive('exceptionalDelegationsSnapshot')->withAnyArgs()->andReturn(null);
        $this->app->instance(CommercialCommissionClosureService::class, $closure);

        $response = $this->withSession($this->authenticatedSession(ReportUser::ROLE_ADMIN))
            ->get('/informes/comisiones-comerciales?month=2026-11&tab=delegations')
            ->assertOk()
            ->assertSee('Exportar comisiones de delegaciones')
            ->assertDontSee('Descargar CSV de auditoria de entregas')
            ->assertSee('GLOBAL-TECHNICAL-ISSUE')
            ->assertDontSee('Conciliacion del universo')
            ->assertDontSee('Diagnostico de datos base')
            ->assertDontSee('El informe no esta listo para calculo final.')
            ->assertDontSee('Pendiente EUR');
        $response->assertSee('Incidencias de preparación (7)');
        $response->assertSee('Málaga Santa Bárbara: Reseñas: not_mapped');
        $html = $response->getContent();
        preg_match('/<table[^>]+id="commissionDelegationTable".*?<\/table>/s', $html, $matches);
        $table = $matches[0] ?? '';

        $expectedHeaders = [
            'Tienda', 'Jefe', 'Meta entregas', 'Entregas', 'Ventas', 'Meta compras', 'Compras',
            'Incentivo entregas', 'Incentivo compras', 'Reseñas', 'Equipo económico', 'Total', 'Incidencias',
        ];
        $previousPosition = -1;
        foreach ($expectedHeaders as $header) {
            $position = strpos($table, '>'.$header.'</th>');
            $this->assertNotFalse($position, "No se encontró la cabecera {$header}.");
            $this->assertGreaterThan($previousPosition, $position, "La cabecera {$header} está fuera de orden.");
            $previousPosition = $position;
        }
        $this->assertStringContainsString('<th class="num">Meta entregas</th>', $table);
        $this->assertStringContainsString('<th class="team">Equipo económico</th>', $table);
        $this->assertStringContainsString('<td class="commission-team-cell">', $table);
        $this->assertStringNotContainsString('>Compartidas</th>', $table);
        $this->assertStringNotContainsString('>Estado</th>', $table);
        $this->assertStringContainsString('Jefe visible', $table);
        $this->assertStringNotContainsString('Cierre histórico verificado', $table);
        $this->assertStringNotContainsString('Revisar rotación', $table);
        $this->assertStringContainsString('Ventas como propietario', $table);
        $this->assertStringContainsString('Ventas compartidas propias', $table);
        $this->assertStringContainsString('Total ventas', $table);
        $this->assertStringContainsString('Incentivo ventas', $table);
        $this->assertStringNotContainsString('Ventas computables', $table);
        $this->assertStringContainsString('Calculada · pendiente de aprobación', $table);
        $this->assertStringContainsString('Operativo provisional', $table);
        $this->assertStringContainsString('Estimación parcial · no aprobable', $table);
        $this->assertStringContainsString('Subtotal aritmético: -150,00 €', $table);

        $export = $this->withSession($this->authenticatedSession(ReportUser::ROLE_ADMIN))
            ->get('/informes/comisiones-comerciales/export/delegaciones.xlsx?month=2026-11')
            ->assertOk();
        $zip = new ZipArchive;
        $this->assertTrue($zip->open($export->baseResponse->getFile()->getPathname()) === true);
        $workbook = (string) $zip->getFromName('xl/workbook.xml');
        $sheet = (string) $zip->getFromName('xl/worksheets/sheet1.xml');
        $zip->close();
        $this->assertSame(1, substr_count($workbook, '<sheet '));
        $this->assertStringContainsString('Comisiones de Delegaciones', $sheet);
        $this->assertStringContainsString('Reseñas — importe', $sheet);
        $this->assertStringNotContainsString('Equipo económico', $sheet);
        $this->assertStringNotContainsString('Incidencias', $sheet);
    }

    public function test_dashboard_renderiza_el_detalle_mensual_de_junio_sin_tablas_historicas(): void
    {
        config()->set('services.informes_auth.enabled', true);

        SalesforceUser::create([
            'salesforce_id' => '005-MONTHLY-DETAIL',
            'name' => 'Comercial Mensual',
            'profile_name' => 'Compra/Venta',
            'is_active' => true,
        ]);
        SalesforceOpportunity::create([
            'salesforce_id' => 'OPP-MONTHLY-DETAIL',
            'name' => 'Venta mensual',
            'owner_id' => '005-MONTHLY-DETAIL',
            'owner_name' => 'Comercial Mensual',
            'owner_is_active' => true,
            'stage_name' => 'Contrato',
            'record_type_name' => 'Venta',
            'cv_signed' => true,
            'cv_signed_date' => '2026-06-10',
        ]);

        $response = $this->withSession($this->authenticatedSession(ReportUser::ROLE_DIRECTOR))
            ->get('/informes/comisiones-comerciales?month=2026-06')
            ->assertOk()
            ->assertSee('Datos actualizados:')
            ->assertSee('Operaciones del mes')
            ->assertSee('Venta mensual')
            ->assertSee('data-commercial-detail-tab-trigger="operations"', false)
            ->assertSee('data-commercial-detail-tab-panel="operations"', false)
            ->assertDontSee('class="table-shell is-hidden" data-commercial-detail-tab-panel="operations"', false);

        $this->assertMatchesRegularExpression(
            '/class="main-tab active" data-commercial-detail-tab-trigger="operations".*data-commercial-detail-tab-panel="operations"/s',
            $response->getContent(),
        );
        $javascript = file_get_contents(resource_path('js/reports/commercial-commissions-dashboard.js'));
        $this->assertStringContainsString('activate(triggers[0].dataset.commercialDetailTabTrigger);', $javascript);
        $this->assertStringContainsString('detailPanel.dataset.commercialDetailTabPanel !== targetTab', $javascript);
    }

    public function test_area_manager_puede_entrar_y_viewer_no_ve_comisiones(): void
    {
        config()->set('services.informes_auth.enabled', true);

        $areaManagerSession = $this->authenticatedSession(ReportUser::ROLE_AREA_MANAGER);
        $viewerSession = $this->authenticatedSession(ReportUser::ROLE_VIEWER);

        $this->withSession($areaManagerSession)
            ->get('/informes/leads')
            ->assertOk()
            ->assertSee('/informes/comisiones-comerciales', false);

        $this->withSession($areaManagerSession)
            ->get('/informes/comisiones-comerciales')
            ->assertOk();

        $this->withSession($viewerSession)
            ->get('/informes/leads')
            ->assertOk()
            ->assertDontSee('/informes/comisiones-comerciales', false);

        $this->withSession($viewerSession)
            ->get('/informes/comisiones-comerciales')
            ->assertRedirect('/informes/leads');
    }

    public function test_dashboard_renderiza_pestana_area_manager(): void
    {
        config()->set('services.informes_auth.enabled', true);

        SalesforceOpportunity::create([
            'salesforce_id' => 'AM-ROUTE-1',
            'name' => 'Bilbao route',
            'owner_id' => '005-AM-ROUTE',
            'owner_name' => 'Area Route',
            'owner_is_active' => true,
            'owner_delegation' => 'Bilbao',
            'delivery_store' => 'Bilbao',
            'stage_name' => 'Contrato',
            'record_type_name' => 'Venta',
            'cv_signed' => true,
            'cv_signed_date' => '2026-05-10',
            'beneficio_financiacion_comercial' => 100,
            'garantia_total' => 50,
        ]);

        $adminSession = $this->authenticatedSession(ReportUser::ROLE_ADMIN);

        $this->withSession($adminSession)
            ->get('/informes/comisiones-comerciales?tab=area-manager&month=2026-05')
            ->assertOk()
            ->assertSee('Comisiones Area Manager')
            ->assertSee('KPIs por delegacion')
            ->assertSee('Oscar Ortega');
    }

    public function test_dashboard_renderiza_pestana_financieros(): void
    {
        config()->set('services.informes_auth.enabled', true);

        SalesforceOpportunity::create([
            'salesforce_id' => 'FIN-ROUTE-1',
            'name' => 'Financiera route',
            'stage_name' => 'Contrato',
            'record_type_name' => 'Venta',
            'opportunity_record_type_formula' => 'Venta',
            'owner_delegation' => 'Bilbao',
            'financial_zone' => 'Zona Cristina',
            'opo_for_importe_total' => 10000,
            'importe_financiado' => 5000,
            'financial_commission' => 900,
            'financial_discount' => 90,
            'garantia_total' => 400,
            'interest_rate' => '6,99%',
            'cv_signed_date' => '2026-05-10',
        ]);

        $adminSession = $this->authenticatedSession(ReportUser::ROLE_ADMIN);

        $this->withSession($adminSession)
            ->get('/informes/comisiones-comerciales?tab=financials&month=2026-05')
            ->assertOk()
            ->assertSee('Comisiones Financieros')
            ->assertSee('Total comision')
            ->assertSee('Bloque 1');
    }

    public function test_dashboard_financieros_calcula_comision_por_zona(): void
    {
        app(CommercialCommissionFormulaConfigService::class)->saveForMonth('2026-05', [
            'financials' => [
                'financed_percentage_brackets' => [
                    ['min_percent' => 47.0001, 'incentive' => 0.0125],
                    ['min_percent' => 44.1, 'incentive' => 0.0100],
                    ['min_percent' => 42.1, 'incentive' => 0.0075],
                    ['min_percent' => 40.1, 'incentive' => 0.0050],
                    ['min_percent' => 39.1, 'incentive' => 0.0040],
                    ['min_percent' => 38.0, 'incentive' => 0.0020],
                    ['min_percent' => 0.0, 'incentive' => 0.0010],
                ],
                'profitability_brackets' => [
                    ['min_percent' => 16.6, 'incentive' => 0.0075],
                    ['min_percent' => 15.6, 'incentive' => 0.0050],
                    ['min_percent' => 14.5, 'incentive' => 0.0040],
                    ['min_percent' => 14.0, 'incentive' => 0.0020],
                    ['min_percent' => 0.0, 'incentive' => 0.0],
                ],
                'guarantee_percentage_brackets' => [
                    ['min_percent' => 7.0, 'incentive' => 0.0050],
                    ['min_percent' => 6.0, 'incentive' => 0.0030],
                    ['min_percent' => 5.0, 'incentive' => 0.0020],
                    ['min_percent' => 0.0, 'incentive' => 0.0],
                ],
                'excluded_interest_rates' => ['3,99%', '4,99%', '5,99%'],
            ],
        ]);

        SalesforceOpportunity::create([
            'salesforce_id' => 'FIN-1',
            'name' => 'Financiera 1',
            'stage_name' => 'Contrato',
            'record_type_name' => 'Venta',
            'opportunity_record_type_formula' => 'Venta',
            'owner_delegation' => 'Bilbao',
            'financial_zone' => 'Zona Cristina',
            'opo_for_importe_total' => 100000,
            'importe_financiado' => 50000,
            'financial_commission' => 10000,
            'financial_discount' => 1000,
            'garantia_total' => 3000,
            'interest_rate' => '6,99%',
            'cv_signed_date' => '2026-05-12',
        ]);

        SalesforceOpportunity::create([
            'salesforce_id' => 'FIN-2',
            'name' => 'Financiera 2',
            'stage_name' => 'Contrato',
            'record_type_name' => 'Cambio',
            'opportunity_record_type_formula' => 'Cambio',
            'owner_delegation' => 'Bilbao',
            'financial_zone' => 'Zona Cristina',
            'opo_for_importe_total' => 50000,
            'importe_financiado' => 25000,
            'financial_commission' => 5000,
            'financial_discount' => 500,
            'garantia_total' => 2000,
            'interest_rate' => '4,99%',
            'cv_signed_date' => '2026-05-14',
        ]);

        SalesforceOpportunity::create([
            'salesforce_id' => 'FIN-3',
            'name' => 'Sin zona',
            'stage_name' => 'Contrato',
            'record_type_name' => 'Venta',
            'opportunity_record_type_formula' => 'Venta',
            'owner_delegation' => 'General',
            'financial_zone' => 'Sin Zona',
            'opo_for_importe_total' => 10000,
            'importe_financiado' => 1000,
            'financial_commission' => 0,
            'financial_discount' => 0,
            'garantia_total' => 0,
            'interest_rate' => '6,99%',
            'cv_signed_date' => '2026-05-14',
        ]);

        $payload = app(FinancialCommissionDashboardService::class)
            ->build('2026-05');

        $this->assertTrue($payload['ready']);
        $this->assertSame(2, $payload['diagnostics']['eligible_operations_count']);
        $this->assertSame(1, $payload['diagnostics']['profitability_excluded_operations_count']);
        $this->assertSame(1, $payload['diagnostics']['general_or_without_zone_operations_count']);
        $this->assertSame(0, $payload['diagnostics']['unknown_financial_zone_operations_count']);

        $zone = collect($payload['summary_rows'])->firstWhere('zone_name', 'Zona Cristina');

        $this->assertNotNull($zone);
        $this->assertSame(2, $zone['operations_count']);
        $this->assertEqualsWithDelta(150000.0, $zone['amount_total'], 0.01);
        $this->assertEqualsWithDelta(75000.0, $zone['amount_financed'], 0.01);
        $this->assertEqualsWithDelta(50.0, $zone['financed_percentage'], 0.01);
        $this->assertEqualsWithDelta(13500.0, $zone['net_commission'], 0.01);
        $this->assertEqualsWithDelta(0.0125, $zone['financed_incentive'], 0.0001);
        $this->assertEqualsWithDelta(168.75, $zone['block_1_commission'], 0.01);
        $this->assertEqualsWithDelta(18.0, $zone['profitability_percentage'], 0.01);
        $this->assertEqualsWithDelta(0.0075, $zone['profitability_incentive'], 0.0001);
        $this->assertEqualsWithDelta(67.5, $zone['block_2_commission'], 0.01);
        $this->assertEqualsWithDelta(6.67, $zone['guarantee_percentage'], 0.01);
        $this->assertEqualsWithDelta(0.0030, $zone['guarantee_incentive'], 0.0001);
        $this->assertEqualsWithDelta(15.0, $zone['block_3_commission'], 0.01);
        $this->assertEqualsWithDelta(251.25, $zone['final_commission'], 0.01);
    }

    public function test_dashboard_financieros_no_presenta_importes_incompletos_como_cero(): void
    {
        SalesforceOpportunity::create([
            'salesforce_id' => 'FIN-INCOMPLETE-001',
            'name' => 'Financiera incompleta',
            'stage_name' => 'Contrato',
            'record_type_name' => 'Venta',
            'opportunity_record_type_formula' => 'Venta',
            'owner_delegation' => 'Bilbao',
            'financial_zone' => 'Zona Cristina',
            'opo_for_importe_total' => 10000,
            'importe_financiado' => 5000,
            'financial_commission' => null,
            'financial_discount' => 90,
            'garantia_total' => 400,
            'interest_rate' => '6,99%',
            'cv_signed_date' => '2026-07-10',
        ]);

        $payload = app(FinancialCommissionDashboardService::class)->build('2026-07');

        $this->assertFalse($payload['ready']);
        $this->assertEmpty($payload['summary_rows']);
        $this->assertEmpty($payload['detail_rows']);
        $this->assertSame(1, $payload['diagnostics']['incomplete_economic_operations_count']);
        $this->assertStringContainsString('No se presentan como cero', $payload['issues'][0]);

        $response = $this->withSession($this->authenticatedSession(ReportUser::ROLE_ADMIN))
            ->get('/informes/comisiones-comerciales/export/comisiones.xlsx?month=2026-07')
            ->assertOk();
        $zip = new ZipArchive;
        $this->assertTrue($zip->open($response->baseResponse->getFile()->getPathname()) === true);
        $financialSheet = (string) $zip->getFromName('xl/worksheets/sheet6.xml');
        $zip->close();

        $this->assertStringContainsString('No disponible', $financialSheet);
        $this->assertStringContainsString('Sin importe económico', $financialSheet);
        $this->assertStringNotContainsString('FIN-INCOMPLETE-001', $financialSheet);
    }

    public function test_dashboard_financieros_bloquea_zona_desconocida_con_importes_economicos(): void
    {
        SalesforceOpportunity::create([
            'salesforce_id' => 'FIN-UNKNOWN-ZONE',
            'name' => 'Zona no configurada',
            'stage_name' => 'Contrato',
            'record_type_name' => 'Venta',
            'opportunity_record_type_formula' => 'Venta',
            'owner_delegation' => 'HR MOTOR BILBAO',
            'financial_zone' => 'Zona Atlantico',
            'opo_for_importe_total' => 10000,
            'importe_financiado' => 5000,
            'financial_commission' => 100,
            'financial_discount' => 10,
            'garantia_total' => 0,
            'interest_rate' => '8,99%',
            'cv_signed_date' => '2026-07-15',
        ]);

        $payload = app(FinancialCommissionDashboardService::class)->build('2026-07');

        $this->assertFalse($payload['ready']);
        $this->assertStringContainsString('Dataset financiero no conciliado', $payload['issues'][0]);
        $this->assertSame(1, $payload['diagnostics']['unknown_financial_zone_operations_count']);
        $this->assertSame('Zona Atlantico', $payload['diagnostics']['unknown_financial_zones'][0]['zone_name']);
        $this->assertSame(['FIN-UNKNOWN-ZONE'], $payload['diagnostics']['unknown_financial_zones'][0]['opportunity_ids']);
        $this->assertEqualsWithDelta(100.0, $payload['diagnostics']['financial_commission_excluded'], 0.01);
        $this->assertEmpty($payload['summary_rows']);

        $this->withSession($this->authenticatedSession(ReportUser::ROLE_FINANCIAL))
            ->get('/informes/comisiones-comerciales/export/comisiones.xlsx?month=2026-07')
            ->assertStatus(409);
    }

    public function test_dashboard_financieros_aplica_reglas_especiales_por_zona_y_suma_delegaciones_con_distintos_owners(): void
    {
        foreach ([
            ['id' => 'FIN-IRENE-ALICANTE', 'owner_id' => '005-COMMERCIAL-1', 'zone' => 'Zona Irene', 'delegation' => 'HR MOTOR ALICANTE', 'commission' => 12000, 'discount' => 2000, 'guarantee' => 300, 'interest' => null],
            ['id' => 'FIN-IRENE-PATERNA', 'owner_id' => '005-COMMERCIAL-2', 'zone' => 'Zona Irene', 'delegation' => 'HR MOTOR PATERNA', 'commission' => 8000, 'discount' => 0, 'guarantee' => 700, 'interest' => '8,99%'],
            ['id' => 'FIN-NURIA-SEDAVI', 'owner_id' => '005-COMMERCIAL-3', 'zone' => 'Zona Nuria', 'delegation' => 'HR MOTOR SEDAVI', 'commission' => 10000, 'discount' => 1000, 'guarantee' => 0, 'interest' => null],
            ['id' => 'FIN-NURIA-CASTELLON', 'owner_id' => '005-COMMERCIAL-4', 'zone' => 'Zona Nuria', 'delegation' => 'HR MOTOR CASTELLON', 'commission' => 5000, 'discount' => 0, 'guarantee' => 0, 'interest' => null],
        ] as $operation) {
            SalesforceOpportunity::create([
                'salesforce_id' => $operation['id'],
                'name' => $operation['zone'],
                'owner_id' => $operation['owner_id'],
                'stage_name' => 'Contrato',
                'record_type_name' => 'Venta',
                'opportunity_record_type_formula' => 'Venta',
                'financial_zone' => $operation['zone'],
                'owner_delegation' => $operation['delegation'],
                'opo_for_importe_total' => 100000,
                'importe_financiado' => 50000,
                'financial_commission' => $operation['commission'],
                'financial_discount' => $operation['discount'],
                'garantia_total' => $operation['guarantee'],
                'interest_rate' => $operation['interest'],
                'cv_signed_date' => '2026-06-15',
            ]);
        }

        $payload = app(FinancialCommissionDashboardService::class)
            ->build('2026-06');

        $nuria = collect($payload['summary_rows'])->firstWhere('responsible_key', 'zona_nuria');
        $irene = collect($payload['summary_rows'])->firstWhere('responsible_key', 'zona_irene');
        $ireneDelegations = collect($payload['delegation_rows'])->where('responsible_key', 'zona_irene');
        $nuriaDelegations = collect($payload['delegation_rows'])->where('responsible_key', 'zona_nuria');

        $this->assertEqualsWithDelta(0.005, $nuria['special_responsible_percent'], 0.0001);
        $this->assertEqualsWithDelta(70.0, $nuria['final_commission'], 0.01);
        $this->assertEqualsWithDelta(90.0, $irene['final_commission'], 0.01);
        $this->assertEqualsWithDelta(200000.0, $irene['amount_total'], 0.01);
        $this->assertEqualsWithDelta(100000.0, $irene['amount_financed'], 0.01);
        $this->assertEqualsWithDelta(50.0, $irene['financed_percentage'], 0.01);
        $this->assertEqualsWithDelta(16.0, $irene['profitability_percentage'], 0.01);
        $this->assertEqualsWithDelta(1000.0, $irene['premium_guarantee_total'], 0.01);
        $this->assertEqualsWithDelta(1.0, $irene['guarantee_percentage'], 0.01);
        $this->assertEqualsWithDelta(0.005, $irene['special_responsible_percent'], 0.0001);
        $this->assertSame(0.0, $irene['block_1_commission']);
        $this->assertSame(0.0, $irene['block_2_commission']);
        $this->assertSame(0.0, $irene['block_3_commission']);
        $this->assertEqualsCanonicalizing(['Alicante', 'Paterna'], $ireneDelegations->pluck('delegation_name')->all());
        $this->assertEqualsCanonicalizing(['Castellón', 'Sedavi'], $nuriaDelegations->pluck('delegation_name')->all());
        $this->assertEqualsWithDelta($irene['final_commission'], $ireneDelegations->sum('final_commission'), 0.001);
        $this->assertEqualsWithDelta($nuria['final_commission'], $nuriaDelegations->sum('final_commission'), 0.001);
        $this->assertEqualsWithDelta(
            collect($payload['summary_rows'])->sum('financial_commission_total'),
            collect($payload['delegation_rows'])->sum('financial_commission_total'),
            0.001
        );
        $this->assertEqualsWithDelta(
            collect($payload['summary_rows'])->sum('final_commission'),
            collect($payload['delegation_rows'])->sum('final_commission'),
            0.001
        );
        $this->assertSame('Tipo de interes vacio', $payload['detail_rows'][0]['profitability_reason']);

        $response = $this->withSession($this->authenticatedSession(ReportUser::ROLE_ADMIN))
            ->get('/informes/comisiones-comerciales?tab=financials&month=2026-06')
            ->assertOk();
        $html = $response->getContent();
        $sectionStart = strpos($html, '<h2>Irene y Nuria</h2>');
        $sectionEnd = strpos($html, '<h2>Detalle por responsable y delegacion</h2>', $sectionStart);

        $this->assertNotFalse($sectionStart);
        $this->assertNotFalse($sectionEnd);

        $section = substr($html, $sectionStart, $sectionEnd - $sectionStart);
        $headerStart = strpos($section, '<thead>');
        $headerEnd = strpos($section, '</thead>', $headerStart);

        $this->assertNotFalse($headerStart);
        $this->assertNotFalse($headerEnd);

        $header = substr($section, $headerStart, $headerEnd - $headerStart);
        $expectedHeaders = [
            'Responsable',
            'Comision final',
            'Ops.',
            'Imp. total',
            'Imp. financiado',
            '% financiado',
            'Com. financiera',
            'Desc. financiera',
            'Com. neta',
            'Rentabilidad',
            'Garantia',
            '% garantias',
            'Multiplicador',
        ];
        $previousPosition = -1;

        foreach ($expectedHeaders as $expectedHeader) {
            $position = strpos($header, '>'.$expectedHeader.'</th>');

            $this->assertNotFalse($position, "No se encontro la cabecera {$expectedHeader}.");
            $this->assertGreaterThan($previousPosition, $position, "La cabecera {$expectedHeader} esta fuera de orden.");
            $previousPosition = $position;
        }

        foreach (['200.000,00', '100.000,00', '50,00%', '20.000,00', '2.000,00', '18.000,00', '16,00%', '1.000,00', '1,00%', '0,50%', '90,00'] as $formattedValue) {
            $this->assertStringContainsString($formattedValue, $section);
        }

        $this->assertStringNotContainsString('Com. bloque 1', $section);
        $this->assertStringNotContainsString('Com. bloque 2', $section);
        $this->assertStringNotContainsString('Com. bloque 3', $section);
    }

    public function test_dashboard_financieros_separa_vn_vo_y_consolida_denisse_desde_diciembre(): void
    {
        config()->set('commercial_commissions.financial_vehicle_classification.contract_verified', true);

        foreach ([
            [
                'id' => 'FIN-DEC-VN-CRISTINA', 'segment' => 'vn', 'financing_status' => 'financed',
                'zone' => 'Zona Cristina', 'delegation' => 'Bilbao', 'total' => 100000,
                'financed' => 50000, 'commission' => 10000, 'discount' => 1000, 'guarantee' => 3000,
            ],
            [
                'id' => 'FIN-DEC-VN-CARLOS', 'segment' => 'vn', 'financing_status' => 'financed',
                'zone' => 'Zona Carlos', 'delegation' => 'Rivas', 'total' => 20000,
                'financed' => 10000, 'commission' => 2000, 'discount' => 200, 'guarantee' => 500,
            ],
            [
                'id' => 'FIN-DEC-VN-NO-FIN', 'segment' => 'vn', 'financing_status' => 'not_financed',
                'zone' => 'Zona Cristina', 'delegation' => 'Bilbao', 'total' => 10000,
                'financed' => 0, 'commission' => 100, 'discount' => 0, 'guarantee' => 0,
            ],
            [
                'id' => 'FIN-DEC-VO-CRISTINA', 'segment' => 'vo', 'financing_status' => null,
                'zone' => 'Zona Cristina', 'delegation' => 'Bilbao', 'total' => 50000,
                'financed' => 25000, 'commission' => 5000, 'discount' => 500, 'guarantee' => 2000,
            ],
            [
                'id' => 'FIN-DEC-VO-CARLOS', 'segment' => 'vo', 'financing_status' => null,
                'zone' => 'Zona Carlos', 'delegation' => 'Rivas', 'total' => 40000,
                'financed' => 20000, 'commission' => 4000, 'discount' => 400, 'guarantee' => 1000,
            ],
        ] as $operation) {
            SalesforceOpportunity::query()->create([
                'salesforce_id' => $operation['id'],
                'name' => $operation['id'],
                'stage_name' => 'Contrato',
                'record_type_name' => 'Venta',
                'opportunity_record_type_formula' => 'Venta',
                'owner_delegation' => $operation['delegation'],
                'financial_zone' => $operation['zone'],
                'financial_vehicle_segment' => $operation['segment'],
                'financial_financing_status' => $operation['financing_status'],
                'opo_for_importe_total' => $operation['total'],
                'importe_financiado' => $operation['financed'],
                'financial_commission' => $operation['commission'],
                'financial_discount' => $operation['discount'],
                'garantia_total' => $operation['guarantee'],
                'interest_rate' => '6,99%',
                'cv_signed_date' => '2026-12-15',
            ]);
        }

        $payload = app(FinancialCommissionDashboardService::class)->build('2026-12');

        $this->assertTrue($payload['ready']);
        $this->assertSame(4, $payload['diagnostics']['eligible_operations_count']);
        $this->assertSame(1, $payload['diagnostics']['vn_not_financed_operations_count']);
        $this->assertSame(3, $payload['diagnostics']['classified_vn_operations_count']);
        $this->assertSame(2, $payload['diagnostics']['financed_vn_operations_count']);
        $this->assertSame(2, $payload['diagnostics']['classified_vo_operations_count']);
        $this->assertCount(2, $payload['summary_rows']);
        $this->assertNull(collect($payload['summary_rows'])->firstWhere('responsible_key', 'zona_cristina'));

        $denisseVn = collect($payload['segment_summary_rows'])
            ->first(fn (array $row): bool => $row['responsible_key'] === 'denisse_aguirre' && $row['segment'] === 'vn');
        $denisseVo = collect($payload['segment_summary_rows'])
            ->first(fn (array $row): bool => $row['responsible_key'] === 'denisse_aguirre' && $row['segment'] === 'vo');
        $denisse = collect($payload['summary_rows'])->firstWhere('responsible_key', 'denisse_aguirre');

        $this->assertNotNull($denisseVn);
        $this->assertNotNull($denisseVo);
        $this->assertSame('denisse.aguirre@hrmotor.com', $denisseVn['responsible_email']);
        $this->assertSame('denisse.aguirre@hrmotor.com', $denisseVo['responsible_email']);
        $this->assertSame('vn_financiado', $denisseVn['portfolio_key']);
        $this->assertSame('VN financiada (transversal)', $denisseVn['portfolio_label']);
        $this->assertNull($denisseVn['original_responsible_label']);
        $this->assertSame('zona_cristina', $denisseVo['portfolio_key']);
        $this->assertSame('Cristina', $denisseVo['portfolio_label']);
        $this->assertSame('Cristina', $denisseVo['original_responsible_label']);
        $this->assertEqualsWithDelta(223.0, $denisseVn['final_commission'], 0.001);
        $this->assertEqualsWithDelta(100.0, $denisseVo['final_commission'], 0.001);
        $this->assertEqualsWithDelta(323.0, $denisse['final_commission'], 0.001);
        $this->assertEqualsWithDelta(
            $denisse['final_commission'],
            collect($payload['delegation_rows'])->where('responsible_key', 'denisse_aguirre')->sum('final_commission'),
            0.001,
        );
        $this->assertEqualsWithDelta(
            $denisseVn['final_commission'],
            collect($payload['delegation_rows'])->where('responsible_key', 'denisse_aguirre')->where('segment', 'vn')->sum('final_commission'),
            0.001,
        );
        $this->assertEqualsWithDelta(
            $denisseVo['final_commission'],
            collect($payload['delegation_rows'])->where('responsible_key', 'denisse_aguirre')->where('segment', 'vo')->sum('final_commission'),
            0.001,
        );
        $this->assertEqualsCanonicalizing(
            ['FIN-DEC-VN-CRISTINA', 'FIN-DEC-VN-CARLOS', 'FIN-DEC-VO-CRISTINA', 'FIN-DEC-VO-CARLOS'],
            collect($payload['detail_rows'])->pluck('opportunity_id')->all(),
        );

        $this->withSession($this->authenticatedSession(ReportUser::ROLE_ADMIN))
            ->get('/informes/comisiones-comerciales?tab=financials&month=2026-12')
            ->assertOk()
            ->assertSee('VN financiada (transversal)')
            ->assertSee('Cartera original');
    }

    public function test_dashboard_financieros_aplica_tramos_independientes_por_segmento(): void
    {
        config()->set('commercial_commissions.financial_vehicle_classification.contract_verified', true);

        SalesforceOpportunity::query()->create([
            'salesforce_id' => 'FIN-SEGMENT-TRANCHE-VN',
            'name' => 'VN con tramo alto',
            'stage_name' => 'Contrato',
            'record_type_name' => 'Venta',
            'opportunity_record_type_formula' => 'Venta',
            'owner_delegation' => 'Bilbao',
            'financial_zone' => 'Zona Cristina',
            'financial_vehicle_segment' => 'vn',
            'financial_financing_status' => 'financed',
            'opo_for_importe_total' => 1000,
            'importe_financiado' => 600,
            'financial_commission' => 100,
            'financial_discount' => 0,
            'garantia_total' => 60,
            'interest_rate' => '6,99%',
            'cv_signed_date' => '2026-12-15',
        ]);
        SalesforceOpportunity::query()->create([
            'salesforce_id' => 'FIN-SEGMENT-TRANCHE-VO',
            'name' => 'VO con tramo bajo',
            'stage_name' => 'Contrato',
            'record_type_name' => 'Venta',
            'opportunity_record_type_formula' => 'Venta',
            'owner_delegation' => 'Bilbao',
            'financial_zone' => 'Zona Cristina',
            'financial_vehicle_segment' => 'vo',
            'opo_for_importe_total' => 1000,
            'importe_financiado' => 200,
            'financial_commission' => 100,
            'financial_discount' => 0,
            'garantia_total' => 0,
            'interest_rate' => '6,99%',
            'cv_signed_date' => '2026-12-15',
        ]);

        $payload = app(FinancialCommissionDashboardService::class)->build('2026-12');
        $vn = collect($payload['segment_summary_rows'])->firstWhere('segment', 'vn');
        $vo = collect($payload['segment_summary_rows'])->firstWhere('segment', 'vo');

        $this->assertTrue($payload['ready']);
        $this->assertEqualsWithDelta(0.0125, $vn['financed_incentive'], 0.0001);
        $this->assertEqualsWithDelta(0.001, $vo['financed_incentive'], 0.0001);
        $this->assertNotEquals($vn['financed_incentive'], $vo['financed_incentive']);
        $this->assertEqualsWithDelta(
            $vn['final_commission'] + $vo['final_commission'],
            collect($payload['summary_rows'])->firstWhere('responsible_key', 'denisse_aguirre')['final_commission'],
            0.001,
        );
    }

    public function test_vn_no_financiada_no_bloquea_por_campos_economicos_irrelevantes(): void
    {
        config()->set('commercial_commissions.financial_vehicle_classification.contract_verified', true);

        SalesforceOpportunity::query()->create([
            'salesforce_id' => 'FIN-DEC-VN-NO-FIN-INCOMPLETE',
            'name' => 'VN no financiada sin campos económicos',
            'stage_name' => 'Contrato',
            'record_type_name' => 'Venta',
            'opportunity_record_type_formula' => 'Venta',
            'owner_delegation' => 'Bilbao',
            'financial_zone' => 'Zona Cristina',
            'financial_vehicle_segment' => 'vn',
            'financial_financing_status' => 'not_financed',
            'opo_for_importe_total' => null,
            'importe_financiado' => 0,
            'financial_commission' => null,
            'financial_discount' => null,
            'garantia_total' => null,
            'interest_rate' => null,
            'cv_signed_date' => '2026-12-15',
        ]);

        $payload = app(FinancialCommissionDashboardService::class)->build('2026-12');

        $this->assertTrue($payload['ready']);
        $this->assertSame(1, $payload['diagnostics']['universe_operations_count']);
        $this->assertSame(1, $payload['diagnostics']['vn_not_financed_operations_count']);
        $this->assertSame(0, $payload['diagnostics']['incomplete_economic_operations_count'] ?? 0);
        $this->assertSame([], $payload['summary_rows']);
        $this->assertSame([], $payload['detail_rows']);
    }

    public function test_vn_no_financiada_con_importe_financiado_nulo_no_se_trata_como_cero(): void
    {
        config()->set('commercial_commissions.financial_vehicle_classification.contract_verified', true);

        SalesforceOpportunity::query()->create([
            'salesforce_id' => 'FIN-DEC-VN-NO-FIN-CONTRADICTION',
            'name' => 'VN no financiada contradictoria',
            'stage_name' => 'Contrato',
            'record_type_name' => 'Venta',
            'opportunity_record_type_formula' => 'Venta',
            'owner_delegation' => 'Bilbao',
            'financial_zone' => 'Zona Cristina',
            'financial_vehicle_segment' => 'vn',
            'financial_financing_status' => 'not_financed',
            'importe_financiado' => null,
            'cv_signed_date' => '2026-12-15',
        ]);

        $payload = app(FinancialCommissionDashboardService::class)->build('2026-12');

        $this->assertFalse($payload['ready']);
        $this->assertStringContainsString('importes económicos incompletos', implode(' ', $payload['issues']));
    }

    public function test_dashboard_financieros_usa_solo_financiado_elegible_para_rentabilidad_consolidada(): void
    {
        config()->set('commercial_commissions.financial_vehicle_classification.contract_verified', true);

        foreach ([
            ['id' => 'FIN-PROFIT-ELIGIBLE', 'interest' => '6,99%', 'financed' => 100, 'commission' => 100],
            ['id' => 'FIN-PROFIT-EXCLUDED', 'interest' => '3,99%', 'financed' => 900, 'commission' => 900],
        ] as $operation) {
            SalesforceOpportunity::query()->create([
                'salesforce_id' => $operation['id'],
                'name' => $operation['id'],
                'stage_name' => 'Contrato',
                'record_type_name' => 'Venta',
                'opportunity_record_type_formula' => 'Venta',
                'owner_delegation' => 'Bilbao',
                'financial_zone' => 'Zona Cristina',
                'financial_vehicle_segment' => 'vn',
                'financial_financing_status' => 'financed',
                'opo_for_importe_total' => 1000,
                'importe_financiado' => $operation['financed'],
                'financial_commission' => $operation['commission'],
                'financial_discount' => 0,
                'garantia_total' => 0,
                'interest_rate' => $operation['interest'],
                'cv_signed_date' => '2026-12-15',
            ]);
        }

        $payload = app(FinancialCommissionDashboardService::class)->build('2026-12');
        $segment = collect($payload['segment_summary_rows'])->firstWhere('segment', 'vn');
        $consolidated = collect($payload['summary_rows'])->firstWhere('responsible_key', 'denisse_aguirre');

        $this->assertSame(1, $payload['diagnostics']['profitability_eligible_operations_count']);
        $this->assertEqualsWithDelta(100.0, $segment['profitability_eligible_amount_financed'], 0.001);
        $this->assertEqualsWithDelta(100.0, $segment['profitability_percentage'], 0.001);
        $this->assertEqualsWithDelta(100.0, $consolidated['profitability_eligible_amount_financed'], 0.001);
        $this->assertEqualsWithDelta(100.0, $consolidated['profitability_percentage'], 0.001);
        $this->assertNull($consolidated['profitability_incentive']);
    }

    public function test_financial_aggregation_labels_mixed_portfolios_instead_of_selecting_the_first(): void
    {
        $method = (new \ReflectionClass(FinancialCommissionDashboardService::class))->getMethod('sourceSummary');
        $method->setAccessible(true);

        $summary = $method->invoke(app(FinancialCommissionDashboardService::class), collect([
            ['portfolio_key' => 'vn_financiado', 'original_responsible_label' => null, 'zone_name' => 'Zona Cristina'],
            ['portfolio_key' => 'zona_cristina', 'original_responsible_label' => 'Cristina', 'zone_name' => 'Zona Cristina'],
        ]));

        $this->assertNull($summary['portfolio_key']);
        $this->assertSame('Varias carteras', $summary['portfolio_label']);
        $this->assertSame(['vn_financiado', 'zona_cristina'], $summary['portfolio_keys']);
        $this->assertSame('Cristina', $summary['original_responsible_label']);
    }

    public function test_dashboard_financieros_resuelve_el_beneficiario_por_fecha_de_operacion_en_un_mismo_mes(): void
    {
        CarbonImmutable::setTestNow('2027-07-05 10:00:00');
        config()->set('commercial_commissions.financial_vehicle_classification.contract_verified', true);

        app(FinancialCommissionAttributionService::class)->transition(
            'zona_cristina',
            'vo',
            '2027-06-15',
            'zona_cristina',
            'Cristina',
            'Retorno futuro sintético para probar la frontera intra-mes.',
        );

        foreach ([
            [
                'id' => 'FIN-MIDMONTH-VO-DENISSE',
                'date' => '2027-06-14',
                'segment' => 'vo',
                'status' => null,
            ],
            [
                'id' => 'FIN-MIDMONTH-VO-CRISTINA',
                'date' => '2027-06-15',
                'segment' => 'vo',
                'status' => null,
            ],
            [
                'id' => 'FIN-MIDMONTH-VN-DENISSE',
                'date' => '2027-06-20',
                'segment' => 'vn',
                'status' => 'financed',
            ],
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
                'importe_financiado' => $operation['segment'] === 'vn' ? 5000 : 4000,
                'financial_commission' => 100,
                'financial_discount' => 0,
                'garantia_total' => 0,
                'interest_rate' => '6,99%',
                'cv_signed_date' => $operation['date'],
            ]);
        }

        $attributionQueries = 0;
        DB::listen(function (object $query) use (&$attributionQueries): void {
            if (str_contains((string) ($query->sql ?? ''), 'commercial_commission_financial_attributions')) {
                $attributionQueries++;
            }
        });

        $payload = app(FinancialCommissionDashboardService::class)->build('2027-06');
        $details = collect($payload['detail_rows'])->keyBy('opportunity_id');

        $this->assertTrue($payload['ready']);
        $this->assertSame(1, $attributionQueries, 'La atribución temporal debe cargarse una sola vez por informe, sin N+1.');
        $this->assertSame('Denisse Aguirre', $details['FIN-MIDMONTH-VO-DENISSE']['summary_label']);
        $this->assertSame('Cristina', $details['FIN-MIDMONTH-VO-CRISTINA']['summary_label']);
        $this->assertSame('Denisse Aguirre', $details['FIN-MIDMONTH-VN-DENISSE']['summary_label']);
        $this->assertSame('2027-06-15', $details['FIN-MIDMONTH-VO-DENISSE']['attribution_effective_until']);
        $this->assertSame('2027-06-15', $details['FIN-MIDMONTH-VO-CRISTINA']['attribution_effective_from']);
        $this->assertCount(2, collect($payload['summary_rows']));
    }

    public function test_dashboard_financieros_bloquea_clasificacion_vn_vo_ausente_sin_convertirla_en_vo(): void
    {
        config()->set('commercial_commissions.financial_vehicle_classification.contract_verified', true);

        SalesforceOpportunity::query()->create([
            'salesforce_id' => 'FIN-DEC-UNKNOWN-SEGMENT',
            'name' => 'Clasificacion pendiente',
            'stage_name' => 'Contrato',
            'record_type_name' => 'Venta',
            'opportunity_record_type_formula' => 'Venta',
            'owner_delegation' => 'Bilbao',
            'financial_zone' => 'Zona Cristina',
            'opo_for_importe_total' => 10000,
            'importe_financiado' => 5000,
            'financial_commission' => 1000,
            'financial_discount' => 100,
            'garantia_total' => 0,
            'interest_rate' => '6,99%',
            'cv_signed_date' => '2026-12-15',
        ]);

        $payload = app(FinancialCommissionDashboardService::class)->build('2026-12');

        $this->assertFalse($payload['ready']);
        $this->assertEmpty($payload['summary_rows']);
        $this->assertSame(1, $payload['diagnostics']['vehicle_classification_review_operations_count']);
        $this->assertStringContainsString('no se asignan automáticamente a VO', implode(' ', $payload['issues']));
        $this->assertSame(['FIN-DEC-UNKNOWN-SEGMENT'], $payload['diagnostics']['vehicle_classification_review_opportunity_ids']);
    }

    public function test_dashboard_financieros_conserva_el_comportamiento_historico_antes_de_diciembre(): void
    {
        config()->set('commercial_commissions.financial_vehicle_classification.contract_verified', false);

        SalesforceOpportunity::query()->create([
            'salesforce_id' => 'FIN-NOV-HISTORICAL',
            'name' => 'Historica Cristina',
            'stage_name' => 'Contrato',
            'record_type_name' => 'Venta',
            'opportunity_record_type_formula' => 'Venta',
            'owner_delegation' => 'Bilbao',
            'financial_zone' => 'Zona Cristina',
            'opo_for_importe_total' => 10000,
            'importe_financiado' => 5000,
            'financial_commission' => 1000,
            'financial_discount' => 100,
            'garantia_total' => 0,
            'interest_rate' => '6,99%',
            'cv_signed_date' => '2026-11-15',
        ]);

        $payload = app(FinancialCommissionDashboardService::class)->build('2026-11');
        $row = collect($payload['summary_rows'])->firstWhere('responsible_key', 'zona_cristina');

        $this->assertTrue($payload['ready']);
        $this->assertNotNull($row);
        $this->assertSame([], $payload['segment_summary_rows']);
        $this->assertSame('legacy', $row['segment']);
    }

    public function test_dashboard_financieros_no_publica_diciembre_sin_contrato_validado_aunque_haya_datos_sinteticos(): void
    {
        config()->set('commercial_commissions.financial_vehicle_classification.contract_verified', false);

        SalesforceOpportunity::query()->create([
            'salesforce_id' => 'FIN-DEC-CONTRACT-PENDING',
            'name' => 'Contrato pendiente',
            'stage_name' => 'Contrato',
            'record_type_name' => 'Venta',
            'opportunity_record_type_formula' => 'Venta',
            'owner_delegation' => 'Rivas',
            'financial_zone' => 'Zona Carlos',
            'financial_vehicle_segment' => 'vo',
            'financial_financing_status' => 'financed',
            'opo_for_importe_total' => 10000,
            'importe_financiado' => 5000,
            'financial_commission' => 1000,
            'financial_discount' => 100,
            'interest_rate' => '6,99%',
            'cv_signed_date' => '2026-12-15',
        ]);

        $payload = app(FinancialCommissionDashboardService::class)->build('2026-12');

        $this->assertFalse($payload['ready']);
        $this->assertStringContainsString('contrato de clasificación VN/VO', implode(' ', $payload['issues']));
    }

    public function test_dashboard_financieros_respeta_limites_tipo_y_etapa_del_universo_mensual(): void
    {
        foreach ([
            ['id' => 'FIN-JUL-01', 'date' => '2026-07-01', 'type' => 'Venta', 'stage' => 'Entrega'],
            ['id' => 'FIN-JUL-31', 'date' => '2026-07-31', 'type' => 'Cambio', 'stage' => 'Entrega'],
            ['id' => 'FIN-AUG-01', 'date' => '2026-08-01', 'type' => 'Venta', 'stage' => 'Entrega'],
            ['id' => 'FIN-LOST', 'date' => '2026-07-15', 'type' => 'Venta', 'stage' => 'Cerrada perdida'],
            ['id' => 'FIN-APPRAISAL', 'date' => '2026-07-15', 'type' => 'Tasacion', 'stage' => 'Entrega'],
        ] as $operation) {
            SalesforceOpportunity::create([
                'salesforce_id' => $operation['id'],
                'name' => $operation['id'],
                'stage_name' => $operation['stage'],
                'record_type_name' => $operation['type'],
                'opportunity_record_type_formula' => $operation['type'],
                'financial_zone' => 'Zona Carlos',
                'owner_delegation' => 'HR MOTOR RIVAS',
                'opo_for_importe_total' => 10000,
                'importe_financiado' => 5000,
                'financial_commission' => 1000,
                'financial_discount' => 100,
                'garantia_total' => 500,
                'interest_rate' => '8,99%',
                'cv_signed_date' => $operation['date'],
            ]);
        }

        $payload = app(FinancialCommissionDashboardService::class)->build('2026-07');

        $this->assertSame(2, $payload['diagnostics']['universe_operations_count']);
        $this->assertEqualsCanonicalizing(
            ['FIN-JUL-01', 'FIN-JUL-31'],
            collect($payload['detail_rows'])->pluck('opportunity_id')->all()
        );
    }

    public function test_dashboard_financieros_expone_el_ajuste_de_redondeo_por_delegacion(): void
    {
        foreach ([
            ['id' => 'FIN-ROUND-ALICANTE', 'delegation' => 'HR MOTOR ALICANTE'],
            ['id' => 'FIN-ROUND-PATERNA', 'delegation' => 'HR MOTOR PATERNA'],
        ] as $operation) {
            SalesforceOpportunity::create([
                'salesforce_id' => $operation['id'],
                'name' => $operation['id'],
                'stage_name' => 'Contrato',
                'record_type_name' => 'Venta',
                'opportunity_record_type_formula' => 'Venta',
                'owner_delegation' => $operation['delegation'],
                'financial_zone' => 'Zona Irene',
                'opo_for_importe_total' => 100,
                'importe_financiado' => 50,
                'financial_commission' => 1,
                'financial_discount' => 0,
                'garantia_total' => 0,
                'interest_rate' => null,
                'cv_signed_date' => '2026-07-15',
            ]);
        }

        $payload = app(FinancialCommissionDashboardService::class)->build('2026-07');
        $summary = collect($payload['summary_rows'])->firstWhere('responsible_key', 'zona_irene');
        $delegations = collect($payload['delegation_rows'])->where('responsible_key', 'zona_irene');
        $adjusted = $delegations->first(fn (array $row): bool => (float) $row['rounding_adjustment'] !== 0.0);

        $this->assertTrue($payload['ready']);
        $this->assertEqualsWithDelta(0.01, $summary['final_commission'], 0.001);
        $this->assertEqualsWithDelta($summary['final_commission'], $delegations->sum('final_commission'), 0.001);
        $this->assertEqualsWithDelta(-0.01, $adjusted['rounding_adjustment'], 0.001);
        $this->assertSame(1, $payload['diagnostics']['rounding_adjustments_count']);
        $this->assertEqualsWithDelta(-0.01, $payload['diagnostics']['rounding_adjustments_total'], 0.001);
    }

    public function test_dashboard_financieros_no_aplica_la_regla_especial_antes_de_junio(): void
    {
        SalesforceOpportunity::create([
            'salesforce_id' => 'FIN-NURIA-MAY',
            'name' => 'Nombre visible modificado',
            'owner_id' => '005-COMMERCIAL',
            'stage_name' => 'Contrato',
            'record_type_name' => 'Venta',
            'opportunity_record_type_formula' => 'Venta',
            'financial_zone' => 'Zona Irene',
            'owner_delegation' => 'HR MOTOR ALICANTE',
            'opo_for_importe_total' => 100000,
            'importe_financiado' => 50000,
            'financial_commission' => 19219.76,
            'financial_discount' => 0,
            'garantia_total' => 0,
            'interest_rate' => '8,99%',
            'cv_signed_date' => '2026-05-15',
        ]);

        $payload = app(FinancialCommissionDashboardService::class)
            ->build('2026-05');
        $row = collect($payload['summary_rows'])->firstWhere('responsible_key', 'zona_irene');

        $this->assertSame(0.0, $row['special_responsible_percent']);
        $this->assertGreaterThan(0, $row['block_1_commission']);
    }

    public function test_export_financieros_uses_the_same_special_responsible_total_as_dashboard(): void
    {
        SalesforceOpportunity::create([
            'salesforce_id' => 'FIN-IRENE-EXPORT',
            'name' => 'Operacion financiera',
            'owner_id' => '005-COMMERCIAL',
            'stage_name' => 'Contrato',
            'record_type_name' => 'Venta',
            'opportunity_record_type_formula' => 'Venta',
            'financial_zone' => 'Zona Irene',
            'owner_delegation' => 'HR MOTOR ALICANTE',
            'opo_for_importe_total' => 100000,
            'importe_financiado' => 50000,
            'financial_commission' => 53029.32,
            'financial_discount' => 0,
            'garantia_total' => 0,
            'interest_rate' => null,
            'cv_signed_date' => '2026-06-15',
        ]);

        $dashboard = app(FinancialCommissionDashboardService::class)->build('2026-06');
        $row = collect($dashboard['summary_rows'])->firstWhere('responsible_key', 'zona_irene');

        $response = $this->withSession($this->authenticatedSession(ReportUser::ROLE_FINANCIAL))
            ->get('/informes/comisiones-comerciales/export/comisiones.xlsx?month=2026-06');

        $response->assertOk();
        $zip = new ZipArchive;
        $this->assertTrue($zip->open($response->baseResponse->getFile()->getPathname()) === true);
        $sheet = (string) $zip->getFromName('xl/worksheets/sheet1.xml');
        $zip->close();

        $this->assertStringContainsString(
            '<v>'.number_format((float) $row['final_commission'], 2, '.', '').'</v>',
            $sheet
        );
    }

    public function test_general_export_uses_definitive_financial_snapshot_for_director_and_admin_with_vn_vo_breakdown(): void
    {
        $month = '2026-07';
        SalesforceOpportunity::query()->create([
            'salesforce_id' => 'LIVE-FINANCIAL-EXPORT',
            'name' => 'Live financial amount must not replace the snapshot',
            'stage_name' => 'Contrato',
            'record_type_name' => 'Venta',
            'opportunity_record_type_formula' => 'Venta',
            'owner_delegation' => 'Bilbao',
            'financial_zone' => 'Zona Cristina',
            'opo_for_importe_total' => 100000,
            'importe_financiado' => 50000,
            'financial_commission' => 9999,
            'financial_discount' => 0,
            'garantia_total' => 0,
            'interest_rate' => '6,99%',
            'cv_signed_date' => $month.'-15',
        ]);
        $dashboard = $this->financialExportDashboard($month, 321.45);
        $this->createFinancialSnapshot($month, CommercialCommissionClosure::STATUS_DEFINITIVE, $dashboard);

        $auditorSession = $this->authenticatedSession(ReportUser::ROLE_COMMISSION_AUDITOR);
        CommercialCommissionApprover::query()->where('closure_scope', CommercialCommissionClosure::SCOPE_FINANCIALS)
            ->update([
                'report_user_id' => $auditorSession['report_user_id'],
                'configured_at' => now(),
            ]);
        $this->withSession($auditorSession)
            ->get('/informes/comisiones-comerciales?tab=financials&audit_scope=financials&month='.$month)
            ->assertOk()
            ->assertSee('321,45')
            ->assertSee('FIN-SNAPSHOT-VN')
            ->assertSee('FIN-SNAPSHOT-VO');

        $this->withSession($this->authenticatedSession(ReportUser::ROLE_DIRECTOR))
            ->get('/informes/comisiones-comerciales?tab=financials&month='.$month)
            ->assertOk()
            ->assertSee('321,45');

        foreach ([ReportUser::ROLE_DIRECTOR, ReportUser::ROLE_ADMIN] as $role) {
            $response = $this->withSession($this->authenticatedSession($role))
                ->get('/informes/comisiones-comerciales/export/comisiones.xlsx?month='.$month)
                ->assertOk();
            $zip = new ZipArchive;
            $this->assertTrue($zip->open($response->baseResponse->getFile()->getPathname()) === true);
            $workbook = (string) $zip->getFromName('xl/workbook.xml');
            $financialSheet = $this->xlsxSheetContaining($zip, 'Responsable/Zona financiera');
            $breakdownSheet = $this->xlsxSheetContaining($zip, 'Segmento');
            $detailSheet = $this->xlsxSheetContaining($zip, 'Opportunity ID</t></is></c><c r="I1"');
            $zip->close();

            $this->assertStringContainsString('Financieros', $workbook);
            $this->assertStringContainsString('Financieros detalle', $workbook);
            $this->assertStringContainsString('Detalle financieros', $workbook);
            $financialSheetsXml = $financialSheet.$breakdownSheet.$detailSheet;
            $this->assertSame(1, substr_count($financialSheetsXml, '<v>321.45</v>'));
            $this->assertStringNotContainsString('<v>9999.00</v>', $financialSheetsXml);
            $this->assertStringContainsString('VN', $breakdownSheet);
            $this->assertStringContainsString('VO', $breakdownSheet);
            $this->assertStringContainsString('FIN-SNAPSHOT-VN', $detailSheet);
            $this->assertStringContainsString('FIN-SNAPSHOT-VO', $detailSheet);
        }
    }

    public function test_general_export_uses_a_valid_financial_candidate_and_replaces_a_stale_candidate_with_pending_sheet(): void
    {
        $month = '2026-07';
        $dashboard = $this->financialExportDashboard($month, 321.45);
        $this->createFinancialSnapshot($month, CommercialCommissionClosure::STATUS_PENDING_APPROVAL, $dashboard);

        $response = $this->withSession($this->authenticatedSession(ReportUser::ROLE_DIRECTOR))
            ->get('/informes/comisiones-comerciales/export/comisiones.xlsx?month='.$month)
            ->assertOk();
        $zip = new ZipArchive;
        $this->assertTrue($zip->open($response->baseResponse->getFile()->getPathname()) === true);
        $validFinancialSheet = $this->xlsxSheetContaining($zip, 'Responsable/Zona financiera');
        $zip->close();
        $this->assertStringContainsString('<v>321.45</v>', $validFinancialSheet);

        $snapshot = CommercialCommissionSnapshot::query()->firstOrFail();
        $snapshotDashboard = $dashboard;
        $snapshotDashboard['ready'] = false;
        $snapshotDashboard['issues'] = ['El candidato financiero está obsoleto.'];
        $snapshot->update(['payload' => ['financials' => $snapshotDashboard]]);

        $response = $this->withSession($this->authenticatedSession(ReportUser::ROLE_DIRECTOR))
            ->get('/informes/comisiones-comerciales/export/comisiones.xlsx?month='.$month)
            ->assertOk();
        $zip = new ZipArchive;
        $this->assertTrue($zip->open($response->baseResponse->getFile()->getPathname()) === true);
        $pendingFinancialSheet = $this->xlsxSheetContaining($zip, 'Estado financiero');
        $zip->close();

        $this->assertStringContainsString('Pendiente de certificación', $pendingFinancialSheet);
        $this->assertStringContainsString('No disponible: no se exportan importes ni desglose financiero.', $pendingFinancialSheet);
        $this->assertStringNotContainsString('<v>', $pendingFinancialSheet);
        $this->assertStringNotContainsString('321.45', $pendingFinancialSheet);
    }

    public function test_general_export_keeps_other_scopes_when_december_financials_are_not_certifiable(): void
    {
        $month = '2026-12';
        config()->set('commercial_commissions.financial_vehicle_classification.contract_verified', false);
        SalesforceOpportunity::query()->create([
            'salesforce_id' => 'LIVE-DECEMBER-FINANCIAL',
            'name' => 'December unverified classification',
            'stage_name' => 'Contrato',
            'record_type_name' => 'Venta',
            'opportunity_record_type_formula' => 'Venta',
            'owner_delegation' => 'Bilbao',
            'financial_zone' => 'Zona Cristina',
            'opo_for_importe_total' => 100000,
            'importe_financiado' => 50000,
            'financial_commission' => 5000,
            'financial_discount' => 0,
            'garantia_total' => 0,
            'interest_rate' => '6,99%',
            'cv_signed_date' => $month.'-15',
        ]);
        $this->createCertifiableContactCenterSnapshot($month);

        $response = $this->withSession($this->authenticatedSession(ReportUser::ROLE_DIRECTOR))
            ->get('/informes/comisiones-comerciales/export/comisiones.xlsx?month='.$month)
            ->assertOk();
        $zip = new ZipArchive;
        $this->assertTrue($zip->open($response->baseResponse->getFile()->getPathname()) === true);
        $workbook = (string) $zip->getFromName('xl/workbook.xml');
        $financialSheet = $this->xlsxSheetContaining($zip, 'Estado financiero');
        $zip->close();

        foreach (['Comerciales', 'Delegaciones', 'Call Center', 'Contact Center', 'Area Managers', 'Financieros'] as $sheetName) {
            $this->assertStringContainsString($sheetName, $workbook);
        }
        $this->assertStringContainsString('Pendiente de certificación', $financialSheet);
        $this->assertStringNotContainsString('<v>', $financialSheet);
        $this->assertStringNotContainsString('5000.00', $financialSheet);
        $this->assertFalse((bool) config('commercial_commissions.financial_vehicle_classification.contract_verified'));
    }

    public function test_financial_export_prefers_definitive_snapshot_and_writes_the_explicit_vn_vo_detail_sheet(): void
    {
        $closure = CommercialCommissionClosure::query()->create([
            'month' => '2026-07',
            'closure_scope' => CommercialCommissionClosure::SCOPE_FINANCIALS,
            'status' => CommercialCommissionClosure::STATUS_DEFINITIVE,
            'snapshot_version' => 1,
            'formula_version' => 'financial-snapshot-test',
            'data_cutoff_at' => now(),
            'component_statuses' => ['sales' => true, 'incentives' => true],
        ]);
        CommercialCommissionSnapshot::query()->create([
            'closure_id' => $closure->id,
            'month' => '2026-07',
            'version' => 1,
            'formula_version' => 'financial-snapshot-test',
            'data_cutoff_at' => now(),
            'payload' => [
                'financials' => [
                    'ready' => true,
                    'month' => '2026-07',
                    'summary_rows' => [[
                        'summary_label' => 'Cristina snapshot',
                        'final_commission' => 777.77,
                    ]],
                    'detail_rows' => [[
                        'opportunity_id' => 'FIN-SNAPSHOT-001',
                        'operation_type' => 'Venta',
                        'vehicle_classification' => 'VO',
                        'summary_label' => 'Cristina snapshot',
                        'delegation_name' => 'Bilbao',
                        'amount_total' => 10000.0,
                        'amount_financed' => 5000.0,
                        'financial_commission' => 900.0,
                        'financial_discount' => 90.0,
                    ]],
                ],
            ],
            'source_state' => ['synthetic' => true],
            'created_at' => now(),
        ]);

        $financialDashboard = Mockery::mock(FinancialCommissionDashboardService::class);
        $financialDashboard->shouldNotReceive('build');
        $this->app->instance(FinancialCommissionDashboardService::class, $financialDashboard);

        $response = $this->withSession($this->authenticatedSession(ReportUser::ROLE_FINANCIAL))
            ->get('/informes/comisiones-comerciales/export/comisiones.xlsx?month=2026-07')
            ->assertOk();

        $zip = new ZipArchive;
        $this->assertTrue($zip->open($response->baseResponse->getFile()->getPathname()) === true);
        $workbook = (string) $zip->getFromName('xl/workbook.xml');
        $summary = (string) $zip->getFromName('xl/worksheets/sheet1.xml');
        $detail = (string) $zip->getFromName('xl/worksheets/sheet2.xml');
        $zip->close();

        $this->assertStringContainsString('Financieros VN VO', $workbook);
        $this->assertStringContainsString('<v>777.77</v>', $summary);
        $this->assertStringNotContainsString('<v>111.11</v>', $summary);
        $this->assertStringContainsString('VO', $detail);
        $this->assertStringContainsString('FIN-SNAPSHOT-001', $detail);
    }

    public function test_financial_candidate_is_used_only_when_all_sources_are_valid_and_obsolete_candidate_does_not_fallback_to_live(): void
    {
        foreach ([
            ['2026-08', ['sales' => true, 'incentives' => true], 444.44, 200],
            ['2026-09', ['sales' => false, 'incentives' => true], 555.55, 409],
        ] as [$month, $components, $amount, $expectedStatus]) {
            $closure = CommercialCommissionClosure::query()->create([
                'month' => $month,
                'closure_scope' => CommercialCommissionClosure::SCOPE_FINANCIALS,
                'status' => CommercialCommissionClosure::STATUS_PENDING_APPROVAL,
                'snapshot_version' => 1,
                'formula_version' => 'financial-candidate-test',
                'data_cutoff_at' => now(),
                'component_statuses' => $components,
            ]);
            CommercialCommissionSnapshot::query()->create([
                'closure_id' => $closure->id,
                'month' => $month,
                'version' => 1,
                'formula_version' => 'financial-candidate-test',
                'data_cutoff_at' => now(),
                'payload' => [
                    'financials' => [
                        'ready' => true,
                        'month' => $month,
                        'summary_rows' => [['summary_label' => 'Candidato', 'final_commission' => $amount]],
                    ],
                ],
                'source_state' => ['synthetic' => true],
                'created_at' => now(),
            ]);
        }

        $financialDashboard = Mockery::mock(FinancialCommissionDashboardService::class);
        $financialDashboard->shouldNotReceive('build');
        $this->app->instance(FinancialCommissionDashboardService::class, $financialDashboard);

        $valid = $this->withSession($this->authenticatedSession(ReportUser::ROLE_FINANCIAL))
            ->get('/informes/comisiones-comerciales/export/comisiones.xlsx?month=2026-08')
            ->assertOk();
        $zip = new ZipArchive;
        $this->assertTrue($zip->open($valid->baseResponse->getFile()->getPathname()) === true);
        $validSheet = (string) $zip->getFromName('xl/worksheets/sheet1.xml');
        $zip->close();
        $this->assertStringContainsString('<v>444.44</v>', $validSheet);

        $this->withSession($this->authenticatedSession(ReportUser::ROLE_FINANCIAL))
            ->get('/informes/comisiones-comerciales/export/comisiones.xlsx?month=2026-09')
            ->assertStatus(409);
    }

    public function test_general_export_keeps_other_scopes_when_financials_are_not_certifiable(): void
    {
        $closure = CommercialCommissionClosure::query()->create([
            'month' => '2026-07',
            'closure_scope' => CommercialCommissionClosure::SCOPE_FINANCIALS,
            'status' => CommercialCommissionClosure::STATUS_PENDING_APPROVAL,
            'snapshot_version' => 1,
            'formula_version' => 'obsolete-financial-candidate',
            'data_cutoff_at' => now(),
            'component_statuses' => ['sales' => false, 'incentives' => true],
        ]);
        CommercialCommissionSnapshot::query()->create([
            'closure_id' => $closure->id,
            'month' => '2026-07',
            'version' => 1,
            'formula_version' => 'obsolete-financial-candidate',
            'data_cutoff_at' => now(),
            'payload' => [
                'financials' => [
                    'ready' => true,
                    'summary_rows' => [['summary_label' => 'Obsoleto', 'final_commission' => 999.99]],
                ],
            ],
            'source_state' => ['synthetic' => true],
            'created_at' => now(),
        ]);

        $financialDashboard = Mockery::mock(FinancialCommissionDashboardService::class);
        $financialDashboard->shouldNotReceive('build');
        $this->app->instance(FinancialCommissionDashboardService::class, $financialDashboard);

        $response = $this->withSession($this->authenticatedSession(ReportUser::ROLE_ADMIN))
            ->get('/informes/comisiones-comerciales/export/comisiones.xlsx?month=2026-07')
            ->assertOk();

        $zip = new ZipArchive;
        $this->assertTrue($zip->open($response->baseResponse->getFile()->getPathname()) === true);
        $workbook = (string) $zip->getFromName('xl/workbook.xml');
        $financialSheet = (string) $zip->getFromName('xl/worksheets/sheet6.xml');
        $zip->close();

        $this->assertStringContainsString('Comerciales', $workbook);
        $this->assertStringContainsString('Financieros', $workbook);
        $this->assertStringContainsString('No disponible', $financialSheet);
        $this->assertStringContainsString('pendiente de certificación', $financialSheet);
        $this->assertStringNotContainsString('999.99', $financialSheet);
    }

    public function test_december_financial_classification_flag_false_does_not_restore_the_previous_logic(): void
    {
        config()->set('salesforce.financial_vehicle_classification_verified', false);

        $payload = app(FinancialCommissionDashboardService::class)->build('2026-12');

        $this->assertFalse($payload['ready']);
        $this->assertEmpty($payload['summary_rows']);
        $this->assertStringContainsString('Contrato Salesforce VN/VO no verificado', $payload['issues'][0]);
        $this->assertStringContainsString('no restaura la lógica anterior', $payload['issues'][0]);
    }

    public function test_export_contact_center_definitive_uses_snapshot_and_separates_responsible_sheet(): void
    {
        $closure = CommercialCommissionClosure::query()->create([
            'month' => '2026-09', 'closure_scope' => CommercialCommissionClosure::SCOPE_CONTACT_CENTER,
            'status' => CommercialCommissionClosure::STATUS_DEFINITIVE, 'snapshot_version' => 1,
            'formula_version' => 'test', 'data_cutoff_at' => now(),
        ]);
        CommercialCommissionSnapshot::query()->create([
            'closure_id' => $closure->id, 'month' => '2026-09', 'version' => 1,
            'formula_version' => 'test', 'data_cutoff_at' => now(), 'created_at' => now(),
            'payload' => ['contact_center' => [
                'month' => '2026-09', 'plan' => 'roster_evidence', 'summary_rows' => [[
                    'agent_name' => 'Agente congelado', 'salesforce_user_id' => '005-CC', 'salesforce_created_date' => '2026-01-01T00:00:00+00:00',
                    'conversion_threshold' => 7, 'appointment_count' => 10, 'reservation_count' => 1, 'conversion_percent' => 10.0,
                    'conversion_passed' => true, 'delivery_count' => 12, 'deliveries_1_9' => 9, 'deliveries_10_20' => 3,
                    'deliveries_21_plus' => 0, 'delivery_incentive' => 135.0, 'company_delivery_target' => 1000,
                    'company_deliveries' => 1012, 'company_compliance_percent' => 101.2, 'company_bonus' => 50.0,
                    'certifiable' => true, 'observations' => 'Sin incidencias', 'final_total' => 185.0,
                ]],
                'responsible_contact_center' => [
                    'responsible_name' => 'Vanesa Germán', 'month' => '2026-09', 'company_delivery_target' => 1000,
                    'actual_deliveries' => 1012, 'compliance_percent' => 101.2,
                    'bracket' => '>= 100 %', 'additional_deliveries' => 12, 'base_amount' => 500.0,
                    'additional_amount' => 60.0, 'certifiable' => true, 'final_total' => 560.0,
                ],
            ], 'formula_settings' => ['company_delivery_target' => 1000]],
        ]);
        SalesforceOpportunity::query()->create(['salesforce_id' => 'LIVE-CHANGED', 'name' => 'Dato vivo', 'created_at' => now(), 'updated_at' => now()]);

        $response = $this->withSession($this->authenticatedSession(ReportUser::ROLE_DIRECTOR))
            ->get('/informes/comisiones-comerciales/export/comisiones.xlsx?month=2026-09');

        $response->assertOk();
        $zip = new ZipArchive;
        $this->assertTrue($zip->open($response->baseResponse->getFile()->getPathname()) === true);
        $workbook = (string) $zip->getFromName('xl/workbook.xml');
        $contactSheet = (string) $zip->getFromName('xl/worksheets/sheet4.xml');
        $responsibleSheet = (string) $zip->getFromName('xl/worksheets/sheet5.xml');
        $zip->close();

        $this->assertStringContainsString('Responsable Contact Center', $workbook);
        $this->assertStringContainsString('Agente congelado', $contactSheet);
        $this->assertStringContainsString('Objetivo compañía', $contactSheet);
        $this->assertStringContainsString('<v>185.00</v>', $contactSheet);
        $this->assertStringContainsString('Vanesa Germán', $responsibleSheet);
        $this->assertStringContainsString('<v>560.00</v>', $responsibleSheet);
        $this->assertStringNotContainsString('Entregas referencia', $responsibleSheet);
        $this->assertStringNotContainsString('Dato vivo', $responsibleSheet);
    }

    public function test_export_contact_center_september_without_a_certifiable_live_calculation_returns_conflict(): void
    {
        $this->withSession($this->authenticatedSession(ReportUser::ROLE_DIRECTOR))
            ->get('/informes/comisiones-comerciales/export/comisiones.xlsx?month=2026-09')
            ->assertStatus(409)
            ->assertSee('Contact Center no dispone de un cálculo económico certificable para el mes seleccionado.');
    }

    public function test_export_contact_center_rejects_a_malformed_definitive_snapshot_with_controlled_conflict(): void
    {
        $closure = CommercialCommissionClosure::query()->create([
            'month' => '2026-09', 'closure_scope' => CommercialCommissionClosure::SCOPE_CONTACT_CENTER,
            'status' => CommercialCommissionClosure::STATUS_DEFINITIVE, 'snapshot_version' => 1,
            'formula_version' => 'test', 'data_cutoff_at' => now(),
        ]);
        CommercialCommissionSnapshot::query()->create([
            'closure_id' => $closure->id, 'month' => '2026-09', 'version' => 1,
            'formula_version' => 'test', 'data_cutoff_at' => now(), 'created_at' => now(),
            'payload' => [
                'formula_settings' => ['company_delivery_target' => 1000],
                'contact_center' => [
                    'plan' => 'roster_evidence',
                    'summary_rows' => ['malformed-row'],
                    'responsible_contact_center' => [
                        'company_delivery_target' => 1000,
                        'certifiable' => true,
                        'final_total' => 560.0,
                    ],
                ],
            ],
        ]);

        $this->withSession($this->authenticatedSession(ReportUser::ROLE_DIRECTOR))
            ->get('/informes/comisiones-comerciales/export/comisiones.xlsx?month=2026-09')
            ->assertStatus(409)
            ->assertSee('Contact Center no dispone de un cálculo económico certificable para el mes seleccionado.');
    }

    public function test_dashboard_calcula_resumen_real_de_comisiones(): void
    {
        config()->set('commercial_commissions.purchase_rentability_field', 'informe_rentabilidad');
        config()->set('commercial_commissions.sale_management_field', 'gestion_de_venta');

        SalesforceUser::create([
            'salesforce_id' => '005-A',
            'name' => 'Comercial A',
            'profile_name' => 'Compra/Venta',
            'is_active' => true,
        ]);

        SalesforceUser::create([
            'salesforce_id' => '005-B',
            'name' => 'Comercial B',
            'profile_name' => 'Compra/Venta',
            'is_active' => true,
        ]);

        SalesforceUser::create([
            'salesforce_id' => '005-Z',
            'name' => 'Tasador Sin Actividad',
            'profile_name' => 'Compra/Venta',
            'is_active' => true,
        ]);

        foreach (range(1, 7) as $index) {
            SalesforceOpportunity::create([
                'salesforce_id' => 'SALE-'.$index,
                'name' => 'Venta '.$index,
                'owner_id' => '005-A',
                'owner_name' => 'Comercial A',
                'owner_is_active' => true,
                'stage_name' => 'Contrato',
                'record_type_name' => 'Venta',
                'cv_signed' => true,
                'cv_signed_date' => '2026-05-1'.$index,
                'opo_for_importe_total' => 10000,
                'importe_financiado' => 5000,
                'beneficio_financiacion_comercial' => 1000,
                'garantia_total' => 1000,
                'opo_div_descuento' => 100,
                'gestion_de_venta' => false,
                'vehicle_plate' => $index === 1 ? '1111AAA' : 'PLATE-'.$index,
                'vehicle_days_in_stock' => $index === 1 ? 10 : 160,
                'vehicle_entry_date' => $index === 1 ? '2025-10-01' : '2026-03-01',
                'shared_delivery_id' => $index === 1 ? '005-B' : null,
                'shared_delivery_name' => $index === 1 ? 'Comercial B' : null,
            ]);
        }

        SalesforceOpportunity::create([
            'salesforce_id' => 'SALE-MANAGED-1',
            'name' => 'Venta gestionada',
            'owner_id' => '005-A',
            'owner_name' => 'Comercial A',
            'owner_is_active' => true,
            'stage_name' => 'Contrato',
            'record_type_name' => 'Venta',
            'cv_signed' => true,
            'cv_signed_date' => '2026-05-18',
            'opo_for_importe_total' => 10000,
            'importe_financiado' => 5000,
            'beneficio_financiacion_comercial' => 1000,
            'garantia_total' => 1000,
            'opo_div_descuento' => 100,
            'gestion_de_venta' => true,
            'vehicle_plate' => 'MANAGED-1',
            'vehicle_days_in_stock' => 20,
            'vehicle_entry_date' => '2025-12-01',
        ]);

        SalesforceOpportunity::create([
            'salesforce_id' => 'PURCHASE-1',
            'name' => 'Compra previa',
            'owner_id' => '005-A',
            'owner_name' => 'Comercial A',
            'owner_is_active' => true,
            'stage_name' => 'Contrato',
            'record_type_name' => 'Tasacion',
            'cv_signed' => true,
            'cv_signed_date' => '2026-04-20',
            'gestion_de_venta' => false,
            'vehicle_plate' => '1111AAA',
            'vehicle_sale_price' => 11000,
            'vehicle_purchase_price' => 10000,
            'vehicle_purchase_source' => 'Compra directa',
            'vehicle_purchase_date' => '2026-05-02',
            'vehicle_buyer_id' => '005-A',
            'vehicle_buyer_name' => 'Comercial A',
        ]);

        foreach (range(1, 4) as $index) {
            SalesforceReview::create([
                'salesforce_id' => 'REV-'.$index,
                'created_date' => '2026-05-2'.$index.' 10:00:00',
                'owner_id' => '005-review-'.$index,
                'owner_name' => 'Review '.$index,
                'opportunity_salesforce_id' => 'SALE-'.$index,
                'opportunity_name' => 'Venta '.$index,
                'opportunity_owner_id' => '005-A',
                'opportunity_owner_name' => 'Comercial A',
                'opportunity_record_type_name' => 'Venta',
                'opportunity_cv_signed_date' => '2026-05-2'.$index,
            ]);
        }

        $payload = app(CommercialCommissionDashboardService::class)->build('2026-05');

        $this->assertTrue($payload['ready']);
        $this->assertTrue($payload['diagnostics']['sale_management_filter_applied']);
        $this->assertCount(1, $payload['summary_rows']);

        $commercialA = collect($payload['summary_rows'])->firstWhere('commercial_id', '005-A');
        $commercialB = collect($payload['summary_rows'])->firstWhere('commercial_id', '005-B');
        $commercialZ = collect($payload['summary_rows'])->firstWhere('commercial_id', '005-Z');

        $this->assertSame(7, $commercialA['deliveries_count']);
        $this->assertSame(7, $commercialA['operations_count']);
        $this->assertEquals(390.0, $commercialA['sales_amount']);
        $this->assertEquals(52.2, $commercialA['purchases_amount']);
        $this->assertEquals(35.0, $commercialA['discount_penalty_amount']);
        $this->assertEquals(10.0, $commercialA['stock_150_amount']);
        $this->assertEquals(417.2, $commercialA['prima_total']);
        $this->assertEquals(100.0, $commercialA['delivery_bracket_percent']);
        $this->assertEquals(417.2, $commercialA['prima_adjusted']);
        $this->assertEquals(57.14, $commercialA['reviews_percentage']);
        $this->assertEquals(50.0, $commercialA['financing_percentage']);
        $this->assertEquals(210.0, $commercialA['financing_product_amount']);
        $this->assertEquals(420.0, $commercialA['guarantee_product_amount']);
        $this->assertEquals(1047.2, $commercialA['final_commission']);
        $this->assertCount(1, $commercialA['details']['purchases']);

        $this->assertNull($commercialB);
        $this->assertNull($commercialZ);
    }

    public function test_commercials_excludes_only_the_authorized_opportunity_id_for_the_valid_month(): void
    {
        $this->createCommercialUser('005-COMMERCIAL-EXCLUSION', 'Comercial con exclusión');

        foreach ([
            [
                'salesforce_id' => '006Qx00000cB9q6IAC',
                'name' => '0000abc Abarth 595 (pruebas)',
            ],
            [
                'salesforce_id' => 'COMMERCIAL-VALID-1',
                'name' => 'Venta válida',
            ],
        ] as $opportunity) {
            SalesforceOpportunity::create([
                ...$opportunity,
                'owner_id' => '005-COMMERCIAL-EXCLUSION',
                'owner_name' => 'Comercial con exclusión',
                'owner_is_active' => true,
                'owner_delegation' => 'Rivas',
                'delivery_store' => 'Rivas',
                'stage_name' => 'Contrato',
                'record_type_name' => 'Venta',
                'cv_signed' => true,
                'cv_signed_date' => '2026-11-15',
                'opo_for_importe_total' => 10000,
                'importe_financiado' => 5000,
                'garantia_total' => 1000,
                'beneficio_financiacion_comercial' => 1000,
                'gestion_de_venta' => false,
            ]);
        }

        $payload = app(CommercialCommissionDashboardService::class)->build(
            '2026-11',
            includeSummaryRows: true,
            includeDelegationRows: false,
            includeDetails: true,
        );
        $row = collect($payload['summary_rows'])->firstWhere('commercial_id', '005-COMMERCIAL-EXCLUSION');

        $this->assertNotNull($row);
        $this->assertSame(1, $row['operations_count']);
        $this->assertSame(1, $row['deliveries_count']);
        $this->assertSame(['COMMERCIAL-VALID-1'], collect($row['details']['operations'])->pluck('opportunity_id')->all());
        $this->assertSame([
            '006Qx00000cB9q6IAC',
        ], collect($payload['diagnostics']['economic_exclusions']['configured']['commercials'])
            ->pluck('salesforce_id')
            ->all());
        $this->assertSame(1, data_get($payload, 'diagnostics.economic_exclusions.applied_count'));
        $this->assertSame(1, data_get($payload, 'diagnostics.economic_exclusions.economic_affectation_count'));
        $this->assertSame(2, data_get($payload, 'diagnostics.economic_exclusions.universes.0.source_count_before_exclusion'));
        $this->assertSame(1, data_get($payload, 'diagnostics.economic_exclusions.universes.0.source_count_after_exclusion'));
        $this->assertSame(1, data_get($payload, 'diagnostics.economic_exclusions.universes.0.unique_excluded_count'));
    }

    public function test_commercial_exclusion_compares_salesforce_ids_case_sensitively_and_ignores_name_similarity(): void
    {
        $this->createCommercialUser('005-COMMERCIAL-CASE', 'Comercial prueba exactitud');

        foreach ([
            ['salesforce_id' => '006Qx00000cb9q6iac', 'name' => '0000abc Abarth 595 (pruebas)'],
            ['salesforce_id' => '006Qx00000cB9q6IAA', 'name' => '0000abc Abarth 595 (pruebas)'],
        ] as $opportunity) {
            SalesforceOpportunity::create([
                ...$opportunity,
                'owner_id' => '005-COMMERCIAL-CASE',
                'owner_name' => 'Comercial prueba exactitud',
                'owner_is_active' => true,
                'owner_delegation' => 'Rivas',
                'delivery_store' => 'Rivas',
                'stage_name' => 'Contrato',
                'record_type_name' => 'Venta',
                'cv_signed' => true,
                'cv_signed_date' => '2026-11-15',
                'opo_for_importe_total' => 10000,
                'importe_financiado' => 5000,
                'garantia_total' => 1000,
                'beneficio_financiacion_comercial' => 1000,
                'gestion_de_venta' => false,
            ]);
        }

        $payload = app(CommercialCommissionDashboardService::class)->build(
            '2026-11',
            includeSummaryRows: true,
            includeDelegationRows: false,
            includeDetails: true,
        );
        $row = collect($payload['summary_rows'])->firstWhere('commercial_id', '005-COMMERCIAL-CASE');

        $this->assertNotNull($row);
        $this->assertSame(2, $row['operations_count']);
        $this->assertEqualsCanonicalizing([
            '006Qx00000cb9q6iac',
            '006Qx00000cB9q6IAA',
        ], collect($row['details']['operations'])->pluck('opportunity_id')->sort()->values()->all());
        $this->assertSame(0, data_get($payload, 'diagnostics.economic_exclusions.applied_count'));
        $this->assertSame(1, data_get($payload, 'diagnostics.economic_exclusions.not_present_count'));
        $this->assertSame('configured_not_present_in_universe', data_get(
            $payload,
            'diagnostics.economic_exclusions.not_present.0.classification',
        ));
    }

    public function test_commercial_exclusion_diagnostics_count_unique_ids_once_when_a_source_is_not_present(): void
    {
        $payload = app(CommercialCommissionDashboardService::class)->build(
            '2026-11',
            includeSummaryRows: false,
            includeDelegationRows: false,
            includeDetails: false,
        );

        $this->assertSame(0, data_get($payload, 'diagnostics.economic_exclusions.applied_count'));
        $this->assertSame(1, data_get($payload, 'diagnostics.economic_exclusions.not_present_count'));
        $this->assertSame(1, data_get($payload, 'diagnostics.economic_exclusions.not_present_universe_count'));
        $this->assertSame('006Qx00000cB9q6IAC', data_get(
            $payload,
            'diagnostics.economic_exclusions.not_present.0.salesforce_id',
        ));
    }

    public function test_dashboard_aplica_penalizacion_de_resenas_excluyente_y_financiacion_incluye_tasaciones(): void
    {
        config()->set('commercial_commissions.purchase_rentability_field', 'informe_rentabilidad');
        config()->set('commercial_commissions.sale_management_field', 'gestion_de_venta');
        $this->createCommercialUser('005-C', 'Comercial C');

        foreach (range(1, 7) as $index) {
            SalesforceOpportunity::create([
                'salesforce_id' => 'DELIVERY-'.$index,
                'name' => 'Entrega '.$index,
                'owner_id' => '005-C',
                'owner_name' => 'Comercial C',
                'owner_is_active' => true,
                'stage_name' => 'Contrato',
                'record_type_name' => $index === 7 ? 'Cambio' : 'Venta',
                'cv_signed' => true,
                'cv_signed_date' => '2026-05-0'.$index,
                'opo_for_importe_total' => 10000,
                'importe_financiado' => 5000,
                'garantia_total' => 350,
                'gestion_de_venta' => false,
            ]);
        }

        foreach (range(1, 3) as $index) {
            SalesforceOpportunity::create([
                'salesforce_id' => 'APPRAISAL-'.$index,
                'name' => 'Tasacion '.$index,
                'owner_id' => '005-C',
                'owner_name' => 'Comercial C',
                'owner_is_active' => true,
                'stage_name' => 'Contrato',
                'record_type_name' => 'Tasacion',
                'cv_signed' => true,
                'cv_signed_date' => '2026-05-1'.$index,
                'opo_for_importe_total' => 10000,
                'importe_financiado' => 0,
                'garantia_total' => 350,
                'gestion_de_venta' => false,
            ]);
        }

        foreach ([
            ['id' => 'REV-C-1', 'opportunity_id' => 'DELIVERY-1', 'opportunity_name' => 'Entrega 1', 'date' => '2026-05-20 10:00:00'],
            ['id' => 'REV-C-2', 'opportunity_id' => 'DELIVERY-1', 'opportunity_name' => 'Entrega 1', 'date' => '2026-05-20 11:00:00'],
            ['id' => 'REV-C-3', 'opportunity_id' => 'DELIVERY-2', 'opportunity_name' => 'Entrega 2', 'date' => '2026-05-21 10:00:00'],
            ['id' => 'REV-C-4', 'opportunity_id' => 'APPRAISAL-1', 'opportunity_name' => 'Tasacion 1', 'date' => '2026-05-22 10:00:00'],
        ] as $index => $review) {
            SalesforceReview::create([
                'salesforce_id' => $review['id'],
                'created_date' => $review['date'],
                'owner_id' => '005-review-c-'.$index,
                'owner_name' => 'Review C '.$index,
                'opportunity_salesforce_id' => $review['opportunity_id'],
                'opportunity_name' => $review['opportunity_name'],
                'opportunity_owner_id' => '005-C',
                'opportunity_owner_name' => 'Comercial C',
                'opportunity_record_type_name' => str_contains($review['opportunity_id'], 'APPRAISAL') ? 'Tasacion' : 'Venta',
                'opportunity_cv_signed_date' => '2026-05-20',
            ]);
        }

        $payload = app(CommercialCommissionDashboardService::class)->build('2026-05');
        $commercial = collect($payload['summary_rows'])->firstWhere('commercial_id', '005-C');

        $this->assertSame(7, $commercial['deliveries_count']);
        $this->assertSame(10, $commercial['operations_count']);
        $this->assertEquals(420.0, $commercial['prima_total']);
        $this->assertEquals(420.0, $commercial['prima_adjusted']);
        $this->assertEquals(4, $commercial['reviews_count']);
        $this->assertEquals(40.0, $commercial['reviews_percentage']);
        $this->assertEquals(42.0, $commercial['reviews_penalty']);
        $this->assertEquals(35000.0, $commercial['financed_amount']);
        $this->assertEquals(100000.0, $commercial['total_vehicle_amount']);
        $this->assertEquals(35.0, $commercial['financing_percentage']);
        $this->assertEquals(42.0, $commercial['financing_penalty']);
        $this->assertEquals(84.0, $commercial['total_penalties']);
        $this->assertEquals(336.0, $commercial['prima_after_penalties']);
        $this->assertCount(4, $commercial['details']['reviews']);
    }

    public function test_dashboard_aplica_tramo_por_perfil_y_partner_community_mantiene_tramo_normal(): void
    {
        config()->set('commercial_commissions.sale_management_field', 'gestion_de_venta');
        $this->createCommercialUser('005-JT', 'Jefe Tienda', true, 'Compra/Venta');
        $this->createCommercialUser('005-PC', 'Partner Community', true, 'Comerciales Partner Community');

        foreach (range(1, 7) as $index) {
            SalesforceOpportunity::create([
                'salesforce_id' => 'JT-SALE-'.$index,
                'name' => 'Venta JT '.$index,
                'owner_id' => '005-JT',
                'owner_name' => 'Jefe Tienda',
                'owner_is_active' => true,
                'stage_name' => 'Contrato',
                'record_type_name' => 'Venta',
                'cv_signed' => true,
                'cv_signed_date' => '2026-08-0'.$index,
                'opo_for_importe_total' => 10000,
                'gestion_de_venta' => false,
            ]);

            SalesforceOpportunity::create([
                'salesforce_id' => 'PC-SALE-'.$index,
                'name' => 'Venta PC '.$index,
                'owner_id' => '005-PC',
                'owner_name' => 'Partner Community',
                'owner_is_active' => true,
                'stage_name' => 'Contrato',
                'record_type_name' => 'Venta',
                'cv_signed' => true,
                'cv_signed_date' => '2026-08-0'.$index,
                'opo_for_importe_total' => 10000,
                'gestion_de_venta' => false,
            ]);
        }

        $payload = app(CommercialCommissionDashboardService::class)->build('2026-08');

        $jefeTienda = collect($payload['summary_rows'])->firstWhere('commercial_id', '005-JT');
        $partnerCommunity = collect($payload['summary_rows'])->firstWhere('commercial_id', '005-PC');

        $this->assertNotNull($jefeTienda);
        $this->assertNotNull($partnerCommunity);
        $this->assertEquals(420.0, $jefeTienda['prima_total']);
        $this->assertEquals(100.0, $jefeTienda['delivery_bracket_percent']);
        $this->assertEquals(420.0, $jefeTienda['prima_adjusted']);
        $this->assertEquals(420.0, $partnerCommunity['prima_total']);
        $this->assertEquals(80.0, $partnerCommunity['delivery_bracket_percent']);
        $this->assertEquals(336.0, $partnerCommunity['prima_adjusted']);
    }

    public function test_dashboard_no_deja_prima_neta_negativa_ni_penalizaciones_negativas(): void
    {
        config()->set('commercial_commissions.purchase_rentability_field', 'informe_rentabilidad');
        config()->set('commercial_commissions.sale_management_field', 'gestion_de_venta');
        $this->createCommercialUser('005-N', 'Comercial N');

        foreach (range(1, 7) as $index) {
            SalesforceOpportunity::create([
                'salesforce_id' => 'NEG-'.$index,
                'name' => 'Operacion negativa '.$index,
                'owner_id' => '005-N',
                'owner_name' => 'Comercial N',
                'owner_is_active' => true,
                'stage_name' => 'Contrato',
                'record_type_name' => 'Venta',
                'cv_signed' => true,
                'cv_signed_date' => '2026-07-0'.$index,
                'opo_for_importe_total' => 10000,
                'importe_financiado' => 2000,
                'opo_div_descuento' => 2000,
                'gestion_de_venta' => false,
            ]);
        }

        $payload = app(CommercialCommissionDashboardService::class)->build('2026-07');
        $commercial = collect($payload['summary_rows'])->firstWhere('commercial_id', '005-N');

        $this->assertLessThan(0, $commercial['prima_adjusted']);
        $this->assertEquals(0.0, $commercial['reviews_penalty']);
        $this->assertEquals(0.0, $commercial['financing_penalty']);
        $this->assertEquals(0.0, $commercial['guarantee_penalty']);
        $this->assertEquals(0.0, $commercial['prima_after_penalties']);
        $this->assertEquals(0.0, $commercial['final_commission']);
    }

    public function test_dashboard_asigna_la_compra_al_propietario_de_la_compra_y_no_al_vendedor_posterior(): void
    {
        config()->set('commercial_commissions.purchase_rentability_field', 'informe_rentabilidad');
        config()->set('commercial_commissions.sale_management_field', 'gestion_de_venta');
        $this->createCommercialUser('005-T', 'Tasador Uno');
        $this->createCommercialUser('005-S', 'Comercial Venta');

        SalesforceOpportunity::create([
            'salesforce_id' => 'PURCHASE-T1',
            'name' => 'Tasacion de entrada',
            'owner_id' => '005-T',
            'owner_name' => 'Tasador Uno',
            'owner_is_active' => true,
            'stage_name' => 'Contrato',
            'record_type_name' => 'Tasacion',
            'cv_signed' => true,
            'cv_signed_date' => '2026-04-20',
            'gestion_de_venta' => false,
            'vehicle_plate' => '4444AAA',
            'vehicle_sale_price' => 11000,
            'vehicle_purchase_price' => 10000,
            'vehicle_purchase_source' => 'Compra directa',
            'vehicle_purchase_date' => '2026-05-15',
            'vehicle_buyer_id' => '005-T',
            'vehicle_buyer_name' => 'Tasador Uno',
        ]);

        SalesforceOpportunity::create([
            'salesforce_id' => 'SALE-S1',
            'name' => 'Venta posterior',
            'owner_id' => '005-S',
            'owner_name' => 'Comercial Venta',
            'owner_is_active' => true,
            'stage_name' => 'Contrato',
            'record_type_name' => 'Venta',
            'cv_signed' => true,
            'cv_signed_date' => '2026-05-25',
            'opo_for_importe_total' => 12000,
            'importe_financiado' => 6000,
            'gestion_de_venta' => false,
            'vehicle_plate' => '4444AAA',
        ]);

        $payload = app(CommercialCommissionDashboardService::class)->build('2026-05');

        $tasador = collect($payload['summary_rows'])->firstWhere('commercial_id', '005-T');
        $vendedor = collect($payload['summary_rows'])->firstWhere('commercial_id', '005-S');

        $this->assertNotNull($tasador);
        $this->assertNotNull($vendedor);
        $this->assertEquals(18.0, $tasador['purchases_amount']);
        $this->assertCount(1, $tasador['details']['purchases']);
        $this->assertEquals(0.0, $vendedor['purchases_amount']);
        $this->assertSame('Tasador Uno', $tasador['details']['purchases'][0]['purchase_owner_name']);
        $this->assertSame('Tasacion de entrada', $tasador['details']['purchases'][0]['purchase_opportunity_name']);
        $this->assertSame('Venta posterior', $tasador['details']['purchases'][0]['sale_opportunity_name']);
    }

    public function test_dashboard_detecta_compras_con_tasacion_acentuada_y_match_por_vehicle_interest(): void
    {
        config()->set('commercial_commissions.purchase_rentability_field', 'informe_rentabilidad');
        config()->set('commercial_commissions.sale_management_field', 'gestion_de_venta');
        $this->createCommercialUser('005-T2', 'Tasador Dos');
        $this->createCommercialUser('005-S2', 'Comercial Dos');

        SalesforceOpportunity::create([
            'salesforce_id' => 'PURCHASE-ACCENT-1',
            'name' => 'Tasacion acentuada',
            'owner_id' => '005-T2',
            'owner_name' => 'Tasador Dos',
            'owner_is_active' => true,
            'stage_name' => 'Contrato',
            'record_type_name' => 'Tasación',
            'cv_signed' => true,
            'cv_signed_date' => '2026-05-15',
            'gestion_de_venta' => false,
            'vehicle_interest_id' => 'VEH-100',
            'vehicle_plate' => null,
            'vehicle_sale_price' => 11000,
            'vehicle_purchase_price' => 10000,
            'vehicle_purchase_source' => 'Compra directa',
            'vehicle_purchase_date' => '2026-05-15',
            'vehicle_buyer_id' => '005-T2',
            'vehicle_buyer_name' => 'Tasador Dos',
        ]);

        SalesforceOpportunity::create([
            'salesforce_id' => 'SALE-ACCENT-1',
            'name' => 'Venta con vehiculo enlazado',
            'owner_id' => '005-S2',
            'owner_name' => 'Comercial Dos',
            'owner_is_active' => true,
            'stage_name' => 'Contrato',
            'record_type_name' => 'Venta',
            'cv_signed' => true,
            'cv_signed_date' => '2026-05-25',
            'opo_for_importe_total' => 15000,
            'importe_financiado' => 7000,
            'gestion_de_venta' => false,
            'vehicle_interest_id' => 'VEH-100',
            'vehicle_plate' => '9999BBB',
        ]);

        $payload = app(CommercialCommissionDashboardService::class)->build('2026-05');

        $tasador = collect($payload['summary_rows'])->firstWhere('commercial_id', '005-T2');
        $vendedor = collect($payload['summary_rows'])->firstWhere('commercial_id', '005-S2');

        $this->assertNotNull($tasador);
        $this->assertNotNull($vendedor);
        $this->assertEquals(18.0, $tasador['purchases_amount']);
        $this->assertCount(1, $tasador['details']['purchases']);
        $this->assertSame('Tasacion acentuada', $tasador['details']['purchases'][0]['purchase_opportunity_name']);
        $this->assertSame('Venta con vehiculo enlazado', $tasador['details']['purchases'][0]['sale_opportunity_name']);
        $this->assertEquals(0.0, $vendedor['purchases_amount']);
    }

    public function test_dashboard_no_pierde_compra_historica_si_el_owner_original_ya_no_esta_activo(): void
    {
        config()->set('commercial_commissions.purchase_rentability_field', 'informe_rentabilidad');
        config()->set('commercial_commissions.sale_management_field', 'gestion_de_venta');
        $this->createCommercialUser('005-I1', 'Comercial Inactivo', false);
        $this->createCommercialUser('005-V1', 'Comercial Activo');

        SalesforceOpportunity::create([
            'salesforce_id' => 'PURCHASE-INACTIVE-1',
            'name' => 'Compra historica inactiva',
            'owner_id' => '005-I1',
            'owner_name' => 'Comercial Inactivo',
            'owner_is_active' => false,
            'stage_name' => 'Contrato',
            'record_type_name' => 'Cambio',
            'cv_signed' => true,
            'cv_signed_date' => '2026-04-10',
            'gestion_de_venta' => false,
            'vehicle_plate' => '7777CCC',
            'vehicle_sale_price' => 11000,
            'vehicle_purchase_price' => 10000,
            'vehicle_purchase_source' => 'Cambio',
            'vehicle_purchase_date' => '2026-05-10',
            'vehicle_buyer_id' => '005-I1',
            'vehicle_buyer_name' => 'Comercial Inactivo',
        ]);

        SalesforceOpportunity::create([
            'salesforce_id' => 'SALE-INACTIVE-1',
            'name' => 'Venta de compra historica',
            'owner_id' => '005-V1',
            'owner_name' => 'Comercial Activo',
            'owner_is_active' => true,
            'stage_name' => 'Contrato',
            'record_type_name' => 'Venta',
            'cv_signed' => true,
            'cv_signed_date' => '2026-05-20',
            'opo_for_importe_total' => 16000,
            'importe_financiado' => 8000,
            'gestion_de_venta' => false,
            'vehicle_plate' => '7777CCC',
        ]);

        $payload = app(CommercialCommissionDashboardService::class)->build('2026-05');

        $comprador = collect($payload['summary_rows'])->firstWhere('commercial_id', '005-I1');
        $vendedor = collect($payload['summary_rows'])->firstWhere('commercial_id', '005-V1');

        $this->assertNotNull($comprador);
        $this->assertNotNull($vendedor);
        $this->assertEquals(18.0, $comprador['purchases_amount']);
        $this->assertCount(1, $comprador['details']['purchases']);
        $this->assertEquals(0.0, $vendedor['purchases_amount']);
    }

    public function test_dashboard_normaliza_matriculas_con_espacios_para_liquidar_compras(): void
    {
        config()->set('commercial_commissions.purchase_rentability_field', 'informe_rentabilidad');
        config()->set('commercial_commissions.sale_management_field', 'gestion_de_venta');
        $this->createCommercialUser('005-P1', 'Josue Fernandez');
        $this->createCommercialUser('005-P2', 'Leonardo Gonzalez');

        SalesforceOpportunity::create([
            'salesforce_id' => 'PURCHASE-PLATE-1',
            'name' => 'Compra con espacio en matricula',
            'owner_id' => '005-P1',
            'owner_name' => 'Josue Fernandez',
            'owner_is_active' => true,
            'stage_name' => 'Contrato',
            'record_type_name' => 'Tasacion',
            'cv_signed' => true,
            'cv_signed_date' => '2026-05-10',
            'gestion_de_venta' => false,
            'vehicle_plate' => '9978 MBZ',
            'vehicle_sale_price' => 11000,
            'vehicle_purchase_price' => 10000,
            'vehicle_purchase_source' => 'Compra directa',
            'vehicle_purchase_date' => '2026-05-10',
            'vehicle_buyer_id' => '005-P1',
            'vehicle_buyer_name' => 'Josue Fernandez',
        ]);

        SalesforceOpportunity::create([
            'salesforce_id' => 'SALE-PLATE-1',
            'name' => 'Venta posterior sin espacio',
            'owner_id' => '005-P2',
            'owner_name' => 'Leonardo Gonzalez',
            'owner_is_active' => true,
            'stage_name' => 'Contrato',
            'record_type_name' => 'Venta',
            'cv_signed' => true,
            'cv_signed_date' => '2026-05-20',
            'opo_for_importe_total' => 15000,
            'importe_financiado' => 7000,
            'gestion_de_venta' => false,
            'vehicle_plate' => '9978MBZ',
        ]);

        $payload = app(CommercialCommissionDashboardService::class)->build('2026-05');

        $comprador = collect($payload['summary_rows'])->firstWhere('commercial_id', '005-P1');
        $vendedor = collect($payload['summary_rows'])->firstWhere('commercial_id', '005-P2');

        $this->assertNotNull($comprador);
        $this->assertNotNull($vendedor);
        $this->assertEquals(18.0, $comprador['purchases_amount']);
        $this->assertCount(1, $comprador['details']['purchases']);
        $this->assertSame('Josue Fernandez', $comprador['commercial_name']);
        $this->assertEquals(0.0, $vendedor['purchases_amount']);
    }

    public function test_dashboard_liquida_compra_desde_product2_aunque_no_exista_oportunidad_historica_local(): void
    {
        config()->set('commercial_commissions.sale_management_field', 'gestion_de_venta');
        $this->createCommercialUser('005-SD1', 'Vendedor Directo');
        $this->createCommercialUser('005-BD1', 'Comprador Product2');

        SalesforceOpportunity::create([
            'salesforce_id' => 'SALE-DIRECT-1',
            'name' => 'Venta con comprador Product2',
            'owner_id' => '005-SD1',
            'owner_name' => 'Vendedor Directo',
            'owner_is_active' => true,
            'stage_name' => 'Contrato',
            'record_type_name' => 'Venta',
            'cv_signed' => true,
            'cv_signed_date' => '2026-05-25',
            'opo_for_importe_total' => 18000,
            'importe_financiado' => 5000,
            'gestion_de_venta' => false,
            'vehicle_interest_id' => '01t-DIRECT-1',
            'vehicle_plate' => '1234ABC',
            'vehicle_buyer_id' => '005-BD1',
            'vehicle_buyer_name' => 'Comprador Product2',
            'vehicle_sale_price' => 15000,
            'vehicle_purchase_price' => 10000,
            'vehicle_purchase_source' => 'Compra directa',
            'vehicle_purchase_date' => '2026-05-20',
            'opo_div_descuento' => 300,
            'beneficio_financiacion_comercial' => 700,
            'garantia_total' => 500,
        ]);

        $payload = app(CommercialCommissionDashboardService::class)->build('2026-05');

        $comprador = collect($payload['summary_rows'])->firstWhere('commercial_id', '005-BD1');
        $vendedor = collect($payload['summary_rows'])->firstWhere('commercial_id', '005-SD1');

        $this->assertNotNull($comprador);
        $this->assertNotNull($vendedor);
        $this->assertEquals(106.2, $comprador['purchases_amount']);
        $this->assertCount(1, $comprador['details']['purchases']);
        $this->assertSame('Sin oportunidad historica local', $comprador['details']['purchases'][0]['purchase_opportunity_name']);
        $this->assertSame('Product2', $comprador['details']['purchases'][0]['purchase_record_type_name']);
        $this->assertSame('product2_sale_vehicle', $comprador['details']['purchases'][0]['source']);
        $this->assertEquals(0.0, $vendedor['purchases_amount']);
    }

    public function test_dashboard_excluye_compras_con_fecha_compra_product2_igual_o_anterior_al_primero_de_mayo_de_2026(): void
    {
        config()->set('commercial_commissions.sale_management_field', 'gestion_de_venta');
        $this->createCommercialUser('005-OLD-BUY', 'Comprador Antiguo');
        $this->createCommercialUser('005-OLD-SELL', 'Vendedor Antiguo');
        $this->createCommercialUser('005-OLD-DIRECT', 'Comprador Directo Antiguo');
        $this->createCommercialUser('005-OLD-DIRECT-SELL', 'Vendedor Directo Antiguo');

        SalesforceOpportunity::create([
            'salesforce_id' => 'PURCHASE-OLD-1',
            'name' => 'Compra historica antigua',
            'owner_id' => '005-OLD-BUY',
            'owner_name' => 'Comprador Antiguo',
            'owner_is_active' => true,
            'stage_name' => 'Contrato',
            'record_type_name' => 'Tasacion',
            'cv_signed' => true,
            'cv_signed_date' => '2026-04-20',
            'gestion_de_venta' => false,
            'vehicle_plate' => '5555OLD',
            'vehicle_sale_price' => 11000,
            'vehicle_purchase_price' => 10000,
            'vehicle_purchase_source' => 'Compra directa',
            'vehicle_purchase_date' => '2026-05-01',
            'vehicle_buyer_id' => '005-OLD-BUY',
            'vehicle_buyer_name' => 'Comprador Antiguo',
        ]);

        SalesforceOpportunity::create([
            'salesforce_id' => 'SALE-OLD-1',
            'name' => 'Venta posterior antigua',
            'owner_id' => '005-OLD-SELL',
            'owner_name' => 'Vendedor Antiguo',
            'owner_is_active' => true,
            'stage_name' => 'Contrato',
            'record_type_name' => 'Venta',
            'cv_signed' => true,
            'cv_signed_date' => '2026-06-10',
            'opo_for_importe_total' => 14000,
            'importe_financiado' => 5000,
            'gestion_de_venta' => false,
            'vehicle_plate' => '5555OLD',
        ]);

        SalesforceOpportunity::create([
            'salesforce_id' => 'SALE-DIRECT-OLD-1',
            'name' => 'Venta Product2 antigua',
            'owner_id' => '005-OLD-DIRECT-SELL',
            'owner_name' => 'Vendedor Directo Antiguo',
            'owner_is_active' => true,
            'stage_name' => 'Contrato',
            'record_type_name' => 'Venta',
            'cv_signed' => true,
            'cv_signed_date' => '2026-06-12',
            'opo_for_importe_total' => 18000,
            'importe_financiado' => 5000,
            'gestion_de_venta' => false,
            'vehicle_interest_id' => '01t-DIRECT-OLD-1',
            'vehicle_plate' => '8888OLD',
            'vehicle_buyer_id' => '005-OLD-DIRECT',
            'vehicle_buyer_name' => 'Comprador Directo Antiguo',
            'vehicle_sale_price' => 15000,
            'vehicle_purchase_price' => 10000,
            'vehicle_purchase_source' => 'Compra directa',
            'vehicle_purchase_date' => '2026-04-30',
            'opo_div_descuento' => 300,
            'beneficio_financiacion_comercial' => 700,
            'garantia_total' => 500,
        ]);

        $payload = app(CommercialCommissionDashboardService::class)->build('2026-06');

        $historicalBuyer = collect($payload['summary_rows'])->firstWhere('commercial_id', '005-OLD-BUY');
        $directBuyer = collect($payload['summary_rows'])->firstWhere('commercial_id', '005-OLD-DIRECT');
        $historicalSeller = collect($payload['summary_rows'])->firstWhere('commercial_id', '005-OLD-SELL');
        $directSeller = collect($payload['summary_rows'])->firstWhere('commercial_id', '005-OLD-DIRECT-SELL');

        $this->assertNull($historicalBuyer);
        $this->assertNull($directBuyer);
        $this->assertNotNull($historicalSeller);
        $this->assertNotNull($directSeller);
        $this->assertEquals(0.0, $historicalSeller['purchases_amount']);
        $this->assertEquals(0.0, $directSeller['purchases_amount']);
    }

    public function test_dashboard_excluye_compras_con_procedencia_fuera_de_cambio_y_compra_directa(): void
    {
        config()->set('commercial_commissions.sale_management_field', 'gestion_de_venta');
        $this->createCommercialUser('005-SD2', 'Vendedor Dos');
        $this->createCommercialUser('005-BD2', 'Comprador Excluido');

        SalesforceOpportunity::create([
            'salesforce_id' => 'SALE-DIRECT-2',
            'name' => 'Venta con procedencia excluida',
            'owner_id' => '005-SD2',
            'owner_name' => 'Vendedor Dos',
            'owner_is_active' => true,
            'stage_name' => 'Contrato',
            'record_type_name' => 'Venta',
            'cv_signed' => true,
            'cv_signed_date' => '2026-06-11',
            'opo_for_importe_total' => 18000,
            'importe_financiado' => 5000,
            'gestion_de_venta' => false,
            'vehicle_interest_id' => '01t-DIRECT-2',
            'vehicle_plate' => '4321CBA',
            'vehicle_buyer_id' => '005-BD2',
            'vehicle_buyer_name' => 'Comprador Excluido',
            'vehicle_sale_price' => 15000,
            'vehicle_purchase_price' => 10000,
            'vehicle_purchase_source' => 'Subasta',
            'vehicle_purchase_date' => '2026-05-20',
            'opo_div_descuento' => 300,
            'beneficio_financiacion_comercial' => 700,
            'garantia_total' => 500,
        ]);

        $payload = app(CommercialCommissionDashboardService::class)->build('2026-06');
        $comprador = collect($payload['summary_rows'])->firstWhere('commercial_id', '005-BD2');

        $this->assertNull($comprador);
    }

    public function test_dashboard_excluye_usuarios_sin_perfiles_comerciales_permitidos(): void
    {
        config()->set('commercial_commissions.sale_management_field', 'gestion_de_venta');

        SalesforceUser::create([
            'salesforce_id' => '005-OK',
            'name' => 'Comercial Permitido',
            'profile_name' => 'Comerciales Partner Community',
            'is_active' => true,
        ]);

        SalesforceUser::create([
            'salesforce_id' => '005-NO',
            'name' => 'Usuario No Comercial',
            'profile_name' => 'System Administrator',
            'is_active' => true,
        ]);

        foreach ([
            ['id' => 'SALE-OK-1', 'owner_id' => '005-OK', 'owner_name' => 'Comercial Permitido', 'plate' => 'AAA111'],
            ['id' => 'SALE-NO-1', 'owner_id' => '005-NO', 'owner_name' => 'Usuario No Comercial', 'plate' => 'BBB222'],
        ] as $row) {
            SalesforceOpportunity::create([
                'salesforce_id' => $row['id'],
                'name' => $row['id'],
                'owner_id' => $row['owner_id'],
                'owner_name' => $row['owner_name'],
                'owner_is_active' => true,
                'stage_name' => 'Contrato',
                'record_type_name' => 'Venta',
                'cv_signed' => true,
                'cv_signed_date' => '2026-06-10',
                'opo_for_importe_total' => 10000,
                'importe_financiado' => 3000,
                'gestion_de_venta' => false,
                'vehicle_plate' => $row['plate'],
            ]);
        }

        $payload = app(CommercialCommissionDashboardService::class)->build('2026-06');

        $this->assertNotNull(collect($payload['summary_rows'])->firstWhere('commercial_id', '005-OK'));
        $this->assertNull(collect($payload['summary_rows'])->firstWhere('commercial_id', '005-NO'));
    }

    public function test_dashboard_calcula_cuadro_delegaciones_con_meta_y_bonus_de_calidad(): void
    {
        config()->set('commercial_commissions.sale_management_field', 'gestion_de_venta');
        app(CommercialCommissionFormulaConfigService::class)->saveForMonth('2026-06', [
            'delegations' => [
                'goals' => [
                    'hr-motor-alicante' => [
                        'label' => 'HR MOTOR ALICANTE',
                        'target_deliveries' => 35,
                    ],
                ],
            ],
        ]);

        $this->createCommercialUser('005-D1', 'Delegacion Uno');

        foreach (range(1, 30) as $index) {
            SalesforceOpportunity::create([
                'salesforce_id' => 'DEL-ALICANTE-'.$index,
                'name' => 'Venta Alicante '.$index,
                'owner_id' => '005-D1',
                'owner_name' => 'Delegacion Uno',
                'owner_is_active' => true,
                'owner_delegation' => 'HR MOTOR ALICANTE',
                'delivery_store' => 'HR MOTOR ALICANTE',
                'stage_name' => 'Contrato',
                'record_type_name' => $index === 30 ? 'Cambio' : 'Venta',
                'cv_signed' => true,
                'cv_signed_date' => '2026-06-'.str_pad((string) min($index, 28), 2, '0', STR_PAD_LEFT),
                'opo_for_importe_total' => 10000,
                'vehicle_sale_price' => 12000,
                'vehicle_purchase_price' => 10000,
                'opo_div_descuento' => 0,
                'importe_financiado' => 5000,
                'beneficio_financiacion_comercial' => 800,
                'garantia_total' => 200,
                'gestion_de_venta' => false,
            ]);
        }

        $payload = app(CommercialCommissionDashboardService::class)->build('2026-06');
        $delegation = collect($payload['delegation_rows'])->firstWhere('delegation_name', 'Alicante');

        $this->assertNotNull($delegation);
        $this->assertSame(35, $delegation['target_deliveries']);
        $this->assertSame(30, $delegation['deliveries_count']);
        $this->assertEquals(85.71, $delegation['objective_percentage']);
        $this->assertEquals(0.35, $delegation['objective_commission_percent']);
        $this->assertEquals(90000.0, $delegation['rentability_total']);
        $this->assertEquals(3000.0, $delegation['average_rentability']);
        $this->assertEquals(315.0, $delegation['prima_final']);
        $this->assertSame(0, $delegation['reviews_count']);
        $this->assertNull($delegation['reviews_average_rating']);
        $this->assertEquals(0.0, $delegation['reviews_commission_amount']);
        $this->assertEquals(16.0, $delegation['financing_profitability_percentage']);
        $this->assertEquals(50.0, $delegation['financed_amount_percentage']);
        $this->assertEquals(31.5, $delegation['financed_amount_bonus_amount']);
        $this->assertEquals(34.65, $delegation['profitability_bonus_amount']);
        $this->assertEquals(381.15, $delegation['total_commission']);
    }

    public function test_dashboard_delegaciones_calcula_porcentaje_rentabilidad_con_la_misma_suma_que_salesforce(): void
    {
        config()->set('commercial_commissions.sale_management_field', 'gestion_de_venta');
        app(CommercialCommissionFormulaConfigService::class)->saveForMonth('2026-06', [
            'delegations' => [
                'goals' => [
                    'valladolid' => [
                        'label' => 'Valladolid',
                        'target_deliveries' => 2,
                    ],
                ],
            ],
        ]);

        $this->createCommercialUser('005-V1', 'Delegacion Valladolid');

        SalesforceOpportunity::create([
            'salesforce_id' => 'DEL-VALL-1',
            'name' => 'Venta Valladolid 1',
            'owner_id' => '005-V1',
            'owner_name' => 'Delegacion Valladolid',
            'owner_is_active' => true,
            'owner_delegation' => 'Valladolid',
            'delivery_store' => 'Valladolid',
            'stage_name' => 'Contrato',
            'record_type_name' => 'Venta',
            'cv_signed' => true,
            'cv_signed_date' => '2026-06-10',
            'opo_for_importe_total' => 10000,
            'vehicle_sale_price' => 12000,
            'vehicle_purchase_price' => 10000,
            'importe_financiado' => 5000,
            'beneficio_financiacion_comercial' => 800,
            'garantia_total' => 100,
            'gestion_de_venta' => false,
        ]);

        SalesforceOpportunity::create([
            'salesforce_id' => 'DEL-VALL-2',
            'name' => 'Venta Valladolid 2',
            'owner_id' => '005-V1',
            'owner_name' => 'Delegacion Valladolid',
            'owner_is_active' => true,
            'owner_delegation' => 'Valladolid',
            'delivery_store' => 'Valladolid',
            'stage_name' => 'Contrato',
            'record_type_name' => 'Cambio',
            'cv_signed' => true,
            'cv_signed_date' => '2026-06-12',
            'opo_for_importe_total' => 10000,
            'vehicle_sale_price' => 12000,
            'vehicle_purchase_price' => 10000,
            'importe_financiado' => 5000,
            'beneficio_financiacion_comercial' => -100,
            'garantia_total' => 100,
            'gestion_de_venta' => false,
        ]);

        $payload = app(CommercialCommissionDashboardService::class)->build('2026-06');
        $delegation = collect($payload['delegation_rows'])->firstWhere('delegation_name', 'Valladolid');

        $this->assertNotNull($delegation);
        $this->assertEquals(7.0, $delegation['financing_profitability_percentage']);
    }

    public function test_dashboard_delegaciones_excluye_operaciones_sin_tienda_de_entrega(): void
    {
        app(CommercialCommissionFormulaConfigService::class)->saveForMonth('2026-06', [
            'delegations' => [
                'goals' => [
                    'zaragoza' => ['label' => 'Zaragoza', 'target_deliveries' => 2],
                ],
            ],
        ]);

        foreach ([
            ['id' => 'ZAR-CON-TIENDA', 'delivery_store' => 'Zaragoza', 'sale_price' => 12000],
            ['id' => 'ZAR-SIN-TIENDA', 'delivery_store' => null, 'sale_price' => 22000],
        ] as $operation) {
            SalesforceOpportunity::create([
                'salesforce_id' => $operation['id'],
                'name' => 'Venta '.$operation['id'],
                'owner_id' => '005-ZAR',
                'owner_name' => 'Comercial Zaragoza',
                'owner_is_active' => true,
                'owner_delegation' => 'Zaragoza',
                'delivery_store' => $operation['delivery_store'],
                'stage_name' => 'Contrato',
                'record_type_name' => 'Venta',
                'cv_signed' => true,
                'cv_signed_date' => '2026-06-10',
                'vehicle_sale_price' => $operation['sale_price'],
                'vehicle_purchase_price' => 10000,
                'gestion_de_venta' => false,
            ]);
        }

        $payload = app(CommercialCommissionDashboardService::class)->build('2026-06');
        $delegation = collect($payload['delegation_rows'])->firstWhere('delegation_name', 'Zaragoza');
        $audit = app(CommercialCommissionDashboardService::class)->delegationDeliveriesAudit('2026-06');

        $this->assertNotNull($delegation);
        $this->assertSame(1, $delegation['deliveries_count']);
        $this->assertEquals(2000.0, $delegation['rentability_total']);
        $this->assertCount(1, $audit['rows']);
        $this->assertSame('ZAR-CON-TIENDA', $audit['rows'][0]['opportunity_id']);
    }

    public function test_dashboard_delegaciones_agrupa_rentabilidad_por_tienda_de_entrega(): void
    {
        app(CommercialCommissionFormulaConfigService::class)->saveForMonth('2026-06', [
            'delegations' => [
                'goals' => [
                    'paterna' => ['label' => 'Paterna', 'target_deliveries' => 1],
                    'murcia' => ['label' => 'Murcia', 'target_deliveries' => 1],
                ],
            ],
        ]);

        SalesforceOpportunity::create([
            'salesforce_id' => 'MUR-ENTREGA-PAT-OWNER',
            'name' => 'Venta entregada Murcia',
            'owner_id' => '005-OWNER-PAT',
            'owner_name' => 'Comercial Paterna',
            'owner_is_active' => true,
            'owner_delegation' => 'Paterna',
            'report_owner_delegation' => 'Paterna',
            'delivery_store' => 'Murcia',
            'stage_name' => 'Contrato',
            'record_type_name' => 'Venta',
            'cv_signed' => true,
            'cv_signed_date' => '2026-06-10',
            'vehicle_sale_price' => 15000,
            'vehicle_purchase_price' => 10000,
            'gestion_de_venta' => false,
        ]);

        $rows = collect(app(CommercialCommissionDashboardService::class)->build('2026-06')['delegation_rows']);
        $murcia = $rows->firstWhere('delegation_name', 'Murcia');
        $paterna = $rows->firstWhere('delegation_name', 'Paterna');

        $this->assertNotNull($murcia);
        $this->assertEquals(5000.0, $murcia['rentability_total']);
        $this->assertNotNull($paterna);
        $this->assertEquals(0.0, $paterna['rentability_total']);
    }

    public function test_dashboard_delegaciones_rentabilidad_reproduce_filtros_del_informe_productos_salesforce(): void
    {
        app(CommercialCommissionFormulaConfigService::class)->saveForMonth('2026-06', [
            'delegations' => [
                'goals' => [
                    'murcia' => ['label' => 'Murcia', 'target_deliveries' => 1],
                ],
            ],
        ]);

        foreach ([
            ['id' => 'RENT-VENTA', 'record_type' => 'Venta', 'stage' => 'Contrato', 'cv_signed' => true, 'rentability' => 3000],
            ['id' => 'RENT-TASACION', 'record_type' => 'Tasacion', 'stage' => 'Contrato', 'cv_signed' => false, 'rentability' => 2000],
            ['id' => 'RENT-GANADA', 'record_type' => 'Venta', 'stage' => 'Cerrada ganada', 'cv_signed' => true, 'rentability' => 7000],
            ['id' => 'RENT-PERDIDA', 'record_type' => 'Venta', 'stage' => 'Cerrada perdida', 'cv_signed' => true, 'rentability' => 9000],
        ] as $operation) {
            SalesforceOpportunity::create([
                'salesforce_id' => $operation['id'],
                'name' => 'Operacion '.$operation['id'],
                'owner_id' => '005-MUR',
                'owner_name' => 'Comercial Murcia',
                'owner_is_active' => true,
                'owner_delegation' => 'Murcia',
                'delivery_store' => 'Murcia',
                'stage_name' => $operation['stage'],
                'record_type_name' => $operation['record_type'],
                'cv_signed' => $operation['cv_signed'],
                'cv_signed_date' => '2026-06-10',
                'vehicle_sale_price' => 10000 + $operation['rentability'],
                'vehicle_purchase_price' => 10000,
                'gestion_de_venta' => false,
            ]);
        }

        $delegation = collect(app(CommercialCommissionDashboardService::class)->build('2026-06')['delegation_rows'])
            ->firstWhere('delegation_name', 'Murcia');

        $this->assertNotNull($delegation);
        $this->assertEquals(5000.0, $delegation['rentability_total']);
        $this->assertEquals(2500.0, $delegation['average_rentability']);
    }

    public function test_dashboard_delegaciones_calcula_porcentajes_financieros_por_delegacion_historica_del_propietario(): void
    {
        app(CommercialCommissionFormulaConfigService::class)->saveForMonth('2026-06', [
            'delegations' => [
                'goals' => [
                    'rivas' => ['label' => 'Rivas', 'target_deliveries' => 1],
                ],
            ],
        ]);

        foreach ([
            ['id' => 'RIV-HISTORICA', 'delivery_store' => 'Zaragoza', 'report_owner_delegation' => 'Rivas', 'benefit' => 1200, 'financed' => 10000, 'total' => 20000],
            ['id' => 'RIV-ENTREGA', 'delivery_store' => 'Rivas', 'report_owner_delegation' => 'Bilbao', 'benefit' => 800, 'financed' => 4000, 'total' => 5000],
        ] as $operation) {
            SalesforceOpportunity::create([
                'salesforce_id' => $operation['id'],
                'name' => 'Venta '.$operation['id'],
                'owner_id' => '005-RIV',
                'owner_name' => 'Comercial Rivas',
                'owner_is_active' => true,
                'owner_delegation' => 'Rivas',
                'report_owner_delegation' => $operation['report_owner_delegation'],
                'delivery_store' => $operation['delivery_store'],
                'stage_name' => 'Entrega',
                'record_type_name' => 'Venta',
                'cv_signed' => true,
                'cv_signed_date' => '2026-06-10',
                'vehicle_sale_price' => 12000,
                'vehicle_purchase_price' => 10000,
                'beneficio_financiacion_comercial' => $operation['benefit'],
                'importe_financiado' => $operation['financed'],
                'opo_for_importe_total' => $operation['total'],
                'gestion_de_venta' => false,
            ]);
        }

        $delegation = collect(app(CommercialCommissionDashboardService::class)->build('2026-06')['delegation_rows'])
            ->firstWhere('delegation_name', 'Rivas');

        $this->assertNotNull($delegation);
        $this->assertEquals(12.0, $delegation['financing_profitability_percentage']);
        $this->assertEquals(50.0, $delegation['financed_amount_percentage']);
    }

    public function test_auditoria_de_entregas_delegaciones_exporta_la_misma_logica_del_cuadro(): void
    {
        SalesforceOpportunity::create([
            'salesforce_id' => 'AUDIT-SALE',
            'name' => 'Venta Zaragoza',
            'owner_id' => '005-AUDIT',
            'owner_name' => 'Owner Zaragoza',
            'owner_is_active' => false,
            'owner_delegation' => 'HR MOTOR BILBAO',
            'report_owner_delegation' => 'HR MOTOR BILBAO',
            'delivery_store' => 'HR MOTOR ZARAGOZA',
            'stage_name' => 'Contrato',
            'record_type_name' => 'Venta',
            'cv_signed' => true,
            'cv_signed_date' => '2026-06-10',
            'gestion_de_venta' => true,
            'vehicle_plate' => '0001AUD',
        ]);
        SalesforceOpportunity::create([
            'salesforce_id' => 'AUDIT-FACILITEA',
            'name' => 'Operacion Facilitea Zaragoza',
            'owner_id' => '005-AUDIT',
            'owner_name' => 'Owner Zaragoza',
            'owner_is_active' => true,
            'owner_delegation' => 'General',
            'delivery_store' => 'HR MOTOR ZARAGOZA',
            'stage_name' => 'Contrato',
            'record_type_name' => 'Tasacion',
            'cv_signed' => true,
            'cv_signed_date' => '2026-06-12',
        ]);
        SalesforceOpportunity::create([
            'salesforce_id' => 'AUDIT-EXCLUDED',
            'name' => 'Tasacion normal Zaragoza',
            'owner_id' => '005-AUDIT',
            'owner_name' => 'Owner Zaragoza',
            'owner_delegation' => 'HR MOTOR ZARAGOZA',
            'delivery_store' => 'HR MOTOR ZARAGOZA',
            'stage_name' => 'Contrato',
            'record_type_name' => 'Tasacion',
            'cv_signed' => true,
            'cv_signed_date' => '2026-06-13',
        ]);

        $audit = app(CommercialCommissionDashboardService::class)->delegationDeliveriesAudit('2026-06');

        $this->assertTrue($audit['ready']);
        $this->assertCount(2, $audit['rows']);
        $this->assertSame('Zaragoza', $audit['rows'][0]['delegation_calculated']);
        $this->assertSame('Venta', $audit['rows'][0]['inclusion_reason']);
        $this->assertSame('Facilitea por nombre', $audit['rows'][1]['inclusion_reason']);
        $this->assertTrue($audit['rows'][1]['is_facilitea']);
    }

    public function test_dashboard_delegaciones_calcula_kpis_financieros_desde_owner_delegation_normalizada(): void
    {
        config()->set('commercial_commissions.sale_management_field', 'gestion_de_venta');
        app(CommercialCommissionFormulaConfigService::class)->saveForMonth('2026-05', [
            'delegations' => [
                'goals' => [
                    'palma' => [
                        'label' => 'Palma',
                        'target_deliveries' => 1,
                    ],
                ],
            ],
        ]);

        $this->createCommercialUser('005-P1', 'Delegacion Palma');

        foreach (range(1, 2) as $index) {
            SalesforceOpportunity::create([
                'salesforce_id' => 'DEL-PALMA-'.$index,
                'name' => 'Venta Palma '.$index,
                'owner_id' => '005-P1',
                'owner_name' => 'Delegacion Palma',
                'owner_is_active' => true,
                'owner_delegation' => 'HR MOTOR MALLORCA',
                'delivery_store' => 'Palma',
                'stage_name' => 'Contrato',
                'record_type_name' => 'Venta',
                'cv_signed' => true,
                'cv_signed_date' => '2026-05-10',
                'opo_for_importe_total' => 10000,
                'vehicle_sale_price' => 12000,
                'vehicle_purchase_price' => 10000,
                'importe_financiado' => 10000,
                'beneficio_financiacion_comercial' => 1090,
                'garantia_total' => 100,
                'gestion_de_venta' => false,
            ]);
        }

        $payload = app(CommercialCommissionDashboardService::class)->build('2026-05');
        $delegation = collect($payload['delegation_rows'])->firstWhere('delegation_name', 'Palma');

        $this->assertNotNull($delegation);
        $this->assertSame(2, $delegation['deliveries_count']);
        $this->assertEquals(10.9, $delegation['financing_profitability_percentage']);
    }

    public function test_dashboard_no_rompe_la_pagina_si_falla_el_endpoint_de_resenas_con_filtro_call_center(): void
    {
        config()->set('services.informes_auth.enabled', true);
        config()->set('commercial_commissions.sale_management_field', 'gestion_de_venta');

        Http::fake([
            'https://app.hrmotor.com/api/internal/google-reviews/count*' => Http::failedConnection(),
        ]);

        $this->createCommercialUser('005-RV', 'Delegacion Resenas');

        SalesforceOpportunity::create([
            'salesforce_id' => 'DEL-REV-1',
            'name' => 'Venta Zaragoza 1',
            'owner_id' => '005-RV',
            'owner_name' => 'Delegacion Resenas',
            'owner_is_active' => true,
            'owner_delegation' => 'Zaragoza',
            'delivery_store' => 'Zaragoza',
            'stage_name' => 'Contrato',
            'record_type_name' => 'Venta',
            'cv_signed' => true,
            'cv_signed_date' => '2026-05-15',
            'opo_for_importe_total' => 10000,
            'vehicle_sale_price' => 12000,
            'vehicle_purchase_price' => 10000,
            'importe_financiado' => 5000,
            'beneficio_financiacion_comercial' => 500,
            'garantia_total' => 100,
            'gestion_de_venta' => false,
            'raw_payload' => [
                'Captador__c' => 'Vanesa',
                'Comisi_n_Captador__c' => 5,
            ],
        ]);

        $adminSession = $this->authenticatedSession(ReportUser::ROLE_ADMIN);

        $this->withSession($adminSession)
            ->get('/informes/comisiones-comerciales?call_center_contract_from=2026-06-01&call_center_contract_to=2026-06-30&month=2026-05')
            ->assertOk()
            ->assertSee('Comisiones Comerciales');
    }

    public function test_dashboard_excluye_delegaciones_general_y_call_fontellas(): void
    {
        config()->set('commercial_commissions.sale_management_field', 'gestion_de_venta');
        $this->createCommercialUser('005-D2', 'Delegacion Dos');

        foreach ([
            ['id' => 'DEL-GENERAL-1', 'delegation' => 'General'],
            ['id' => 'DEL-CALL-1', 'delegation' => 'Call Fontellas'],
            ['id' => 'DEL-VALID-1', 'delegation' => 'HR MOTOR ALICANTE'],
        ] as $row) {
            SalesforceOpportunity::create([
                'salesforce_id' => $row['id'],
                'name' => $row['id'],
                'owner_id' => '005-D2',
                'owner_name' => 'Delegacion Dos',
                'owner_is_active' => true,
                'owner_delegation' => $row['delegation'],
                'delivery_store' => $row['delegation'],
                'stage_name' => 'Contrato',
                'record_type_name' => 'Venta',
                'cv_signed' => true,
                'cv_signed_date' => '2026-06-10',
                'opo_for_importe_total' => 10000,
                'vehicle_sale_price' => 12000,
                'vehicle_purchase_price' => 10000,
                'importe_financiado' => 5000,
                'beneficio_financiacion_comercial' => 500,
                'garantia_total' => 100,
                'gestion_de_venta' => false,
            ]);
        }

        $payload = app(CommercialCommissionDashboardService::class)->build('2026-06');
        $delegationNames = collect($payload['delegation_rows'])->pluck('delegation_name');

        $this->assertTrue($delegationNames->contains('Alicante'));
        $this->assertFalse($delegationNames->contains('General'));
        $this->assertFalse($delegationNames->contains('Call Fontellas'));
        $this->assertFalse($delegationNames->contains('HR MOTOR ALICANTE'));
    }

    public function test_dashboard_cuadro_delegaciones_audita_entregas_sin_filtrar_por_owner_activo_ni_gestion_de_venta(): void
    {
        config()->set('commercial_commissions.sale_management_field', 'gestion_de_venta');
        $this->createCommercialUser('005-D3', 'Delegacion Tres');

        foreach ([
            ['id' => 'DEL-BILBAO-1', 'delivery_store' => 'Bilbao', 'owner_is_active' => true, 'gestion_de_venta' => false],
            ['id' => 'DEL-BILBAO-2', 'delivery_store' => 'HR MOTOR BILBAO', 'owner_is_active' => false, 'gestion_de_venta' => false],
            ['id' => 'DEL-BILBAO-3', 'delivery_store' => 'Bilbao', 'owner_is_active' => true, 'gestion_de_venta' => true],
        ] as $row) {
            SalesforceOpportunity::create([
                'salesforce_id' => $row['id'],
                'name' => $row['id'],
                'owner_id' => '005-D3',
                'owner_name' => 'Delegacion Tres',
                'owner_is_active' => $row['owner_is_active'],
                'owner_delegation' => 'HR MOTOR BILBAO',
                'delivery_store' => $row['delivery_store'],
                'stage_name' => 'Contrato',
                'record_type_name' => 'Venta',
                'cv_signed' => true,
                'cv_signed_date' => '2026-06-10',
                'opo_for_importe_total' => 10000,
                'vehicle_sale_price' => 12000,
                'vehicle_purchase_price' => 10000,
                'importe_financiado' => 5000,
                'beneficio_financiacion_comercial' => 500,
                'garantia_total' => 100,
                'gestion_de_venta' => $row['gestion_de_venta'],
            ]);
        }

        $payload = app(CommercialCommissionDashboardService::class)->build('2026-06');
        $delegation = collect($payload['delegation_rows'])->firstWhere('delegation_name', 'Bilbao');

        $this->assertNotNull($delegation);
        $this->assertSame(3, $delegation['deliveries_count']);
        $this->assertNull(collect($payload['delegation_rows'])->firstWhere('delegation_name', 'HR MOTOR BILBAO'));
    }

    public function test_dashboard_normaliza_alias_delegaciones_y_hace_match_con_meta_para_evitar_prima_final_en_cero(): void
    {
        config()->set('commercial_commissions.sale_management_field', 'gestion_de_venta');

        app(CommercialCommissionFormulaConfigService::class)->saveForMonth('2026-06', [
            'delegations' => [
                'goals' => [
                    'mallorca' => [
                        'label' => 'Mallorca',
                        'target_deliveries' => 1,
                    ],
                    'san-boi' => [
                        'label' => 'San Boi',
                        'target_deliveries' => 1,
                    ],
                    'villarreal-almassora' => [
                        'label' => 'Villarreal/Almassora',
                        'target_deliveries' => 1,
                    ],
                    'malga' => [
                        'label' => 'Malga',
                        'target_deliveries' => 1,
                    ],
                    'llica-de-vall' => [
                        'label' => 'Lliçà De Vall',
                        'target_deliveries' => 99,
                    ],
                ],
            ],
        ]);

        $this->createCommercialUser('005-D4', 'Delegacion Cuatro');

        foreach ([
            ['id' => 'DEL-PALMA-1', 'delivery_store' => 'Palma'],
            ['id' => 'DEL-SANT-BOI-1', 'delivery_store' => 'Sant_Boi'],
            ['id' => 'DEL-VILLAREAL-1', 'delivery_store' => 'Villareal/Almasora'],
            ['id' => 'DEL-MALAGA-1', 'delivery_store' => 'Malaga'],
            ['id' => 'DEL-LLICA-1', 'delivery_store' => 'Lliçà De Vall'],
            ['id' => 'DEL-ALCALA-1', 'delivery_store' => 'Alcalá de Guadaira'],
            ['id' => 'DEL-ALCALA-2', 'delivery_store' => 'Alcala De Guadaira'],
            ['id' => 'DEL-CASTELLON-1', 'delivery_store' => 'Castellón'],
            ['id' => 'DEL-CASTELLON-2', 'delivery_store' => 'Castellon'],
            ['id' => 'DEL-DH-1', 'delivery_store' => 'Dos Hermanas'],
            ['id' => 'DEL-DH-2', 'delivery_store' => 'Dos hermanas'],
            ['id' => 'DEL-TORREJON-1', 'delivery_store' => 'Torrejón'],
            ['id' => 'DEL-TORREJON-2', 'delivery_store' => 'Torrejon'],
        ] as $row) {
            SalesforceOpportunity::create([
                'salesforce_id' => $row['id'],
                'name' => $row['id'],
                'owner_id' => '005-D4',
                'owner_name' => 'Delegacion Cuatro',
                'owner_is_active' => true,
                'owner_delegation' => $row['delivery_store'],
                'delivery_store' => $row['delivery_store'],
                'stage_name' => 'Contrato',
                'record_type_name' => 'Venta',
                'cv_signed' => true,
                'cv_signed_date' => '2026-06-10',
                'opo_for_importe_total' => 10000,
                'vehicle_sale_price' => 12000,
                'vehicle_purchase_price' => 10000,
                'importe_financiado' => 5000,
                'beneficio_financiacion_comercial' => 500,
                'garantia_total' => 100,
                'gestion_de_venta' => false,
            ]);
        }

        $payload = app(CommercialCommissionDashboardService::class)->build('2026-06');
        $rows = collect($payload['delegation_rows']);

        $this->assertSame(1, $rows->where('delegation_name', 'Palma')->count());
        $this->assertSame(1, $rows->where('delegation_name', 'Sant Boi')->count());
        $this->assertSame(1, $rows->where('delegation_name', 'Villareal')->count());
        $this->assertSame(1, $rows->where('delegation_name', 'Malaga')->count());
        $this->assertSame(1, $rows->where('delegation_name', 'Alcalá de Guadaira')->count());
        $this->assertSame(1, $rows->where('delegation_name', 'Castellón')->count());
        $this->assertSame(1, $rows->where('delegation_name', 'Dos Hermanas')->count());
        $this->assertSame(1, $rows->where('delegation_name', 'Torrejón de Ardoz')->count());
        $this->assertFalse($rows->pluck('delegation_name')->contains('Mallorca'));
        $this->assertFalse($rows->pluck('delegation_name')->contains('San Boi'));
        $this->assertFalse($rows->pluck('delegation_name')->contains('Sant_Boi'));
        $this->assertFalse($rows->pluck('delegation_name')->contains('Villareal/Almasora'));
        $this->assertFalse($rows->pluck('delegation_name')->contains('Malga'));
        $this->assertFalse($rows->pluck('delegation_name')->contains('Lliçà De Vall'));
        $this->assertFalse($rows->pluck('delegation_name')->contains('Alcala De Guadaira'));
        $this->assertFalse($rows->pluck('delegation_name')->contains('Castellon'));
        $this->assertFalse($rows->pluck('delegation_name')->contains('Dos hermanas'));
        $this->assertFalse($rows->pluck('delegation_name')->contains('Torrejon'));
        $this->assertFalse($rows->pluck('delegation_name')->contains('Torrejón'));

        $this->assertSame(1, $rows->firstWhere('delegation_name', 'Palma')['target_deliveries']);
        $this->assertSame(1, $rows->firstWhere('delegation_name', 'Sant Boi')['target_deliveries']);
        $this->assertSame(1, $rows->firstWhere('delegation_name', 'Villareal')['target_deliveries']);
        $this->assertSame(1, $rows->firstWhere('delegation_name', 'Malaga')['target_deliveries']);
        $this->assertGreaterThan(0, $rows->firstWhere('delegation_name', 'Palma')['prima_final']);
    }

    public function test_dashboard_aplica_comision_de_resenas_solo_si_cumple_objetivo_y_supera_el_50_por_ciento(): void
    {
        config()->set('commercial_commissions.sale_management_field', 'gestion_de_venta');
        app()->instance(
            CommercialCommissionDelegationReviewsService::class,
            new class(app(CommercialCommissionFormulaConfigService::class)) extends CommercialCommissionDelegationReviewsService
            {
                public function forMonthAndDelegations(CarbonImmutable $month, Collection $delegationLabels, bool $refresh = false): array
                {
                    return [
                        'Zaragoza' => ['reviews_count' => 23, 'average_rating' => 4.6],
                        'Bilbao' => ['reviews_count' => 10, 'average_rating' => 3.6],
                    ];
                }
            }
        );

        app(CommercialCommissionFormulaConfigService::class)->saveForMonth('2026-06', [
            'delegations' => [
                'goals' => [
                    'zaragoza' => [
                        'label' => 'Zaragoza',
                        'target_deliveries' => 20,
                    ],
                    'bilbao' => [
                        'label' => 'Bilbao',
                        'target_deliveries' => 20,
                    ],
                ],
            ],
        ]);

        $this->createCommercialUser('005-R1', 'Delegacion Reviews');

        foreach (range(1, 27) as $index) {
            SalesforceOpportunity::create([
                'salesforce_id' => 'DEL-ZARAGOZA-'.$index,
                'name' => 'Venta Zaragoza '.$index,
                'owner_id' => '005-R1',
                'owner_name' => 'Delegacion Reviews',
                'owner_is_active' => true,
                'owner_delegation' => 'Zaragoza',
                'delivery_store' => 'Zaragoza',
                'stage_name' => 'Contrato',
                'record_type_name' => 'Venta',
                'cv_signed' => true,
                'cv_signed_date' => '2026-06-10',
                'opo_for_importe_total' => 10000,
                'vehicle_sale_price' => 12000,
                'vehicle_purchase_price' => 10000,
                'importe_financiado' => 5000,
                'beneficio_financiacion_comercial' => 500,
                'garantia_total' => 100,
                'gestion_de_venta' => false,
            ]);
        }

        foreach (range(1, 20) as $index) {
            SalesforceOpportunity::create([
                'salesforce_id' => 'DEL-BILBAO-R-'.$index,
                'name' => 'Venta Bilbao '.$index,
                'owner_id' => '005-R1',
                'owner_name' => 'Delegacion Reviews',
                'owner_is_active' => true,
                'owner_delegation' => 'Bilbao',
                'delivery_store' => 'Bilbao',
                'stage_name' => 'Contrato',
                'record_type_name' => 'Venta',
                'cv_signed' => true,
                'cv_signed_date' => '2026-06-10',
                'opo_for_importe_total' => 10000,
                'vehicle_sale_price' => 12000,
                'vehicle_purchase_price' => 10000,
                'importe_financiado' => 5000,
                'beneficio_financiacion_comercial' => 500,
                'garantia_total' => 100,
                'gestion_de_venta' => false,
            ]);
        }

        $payload = app(CommercialCommissionDashboardService::class)->build('2026-06');
        $zaragoza = collect($payload['delegation_rows'])->firstWhere('delegation_name', 'Zaragoza');
        $bilbao = collect($payload['delegation_rows'])->firstWhere('delegation_name', 'Bilbao');

        $this->assertNotNull($zaragoza);
        $this->assertSame(23, $zaragoza['reviews_count']);
        $this->assertEquals(4.6, $zaragoza['reviews_average_rating']);
        $this->assertEquals(200.0, $zaragoza['reviews_commission_amount']);
        $this->assertEquals(621.2, $zaragoza['prima_final']);

        $this->assertNotNull($bilbao);
        $this->assertSame(10, $bilbao['reviews_count']);
        $this->assertEquals(3.6, $bilbao['reviews_average_rating']);
        $this->assertEquals(0.0, $bilbao['reviews_commission_amount']);
    }

    public function test_dashboard_area_manager_calcula_kpis_llaves_y_totales_por_manager(): void
    {
        app(CommercialCommissionFormulaConfigService::class)->saveForMonth('2026-02', [
            'area_manager' => [
                'kpi_bases' => [
                    'deliveries' => 150,
                    'benefit' => 150,
                    'guarantee' => 100,
                    'purchases' => 100,
                ],
                'zone_keys' => [
                    ['min_percent' => 100, 'multiplier' => 1.10],
                    ['min_percent' => 91, 'multiplier' => 1.00],
                    ['min_percent' => 85, 'multiplier' => 0.90],
                    ['min_percent' => 0, 'multiplier' => 0.80],
                ],
                'assignments' => [
                    'bilbao' => [
                        'label' => 'Bilbao',
                        'manager_key' => 'kosta-plamenov',
                        'active' => true,
                        'objectives' => [
                            'deliveries' => 10,
                            'benefit' => 1000,
                            'guarantee' => 500,
                            'purchases' => 4,
                        ],
                    ],
                    'pamplona' => [
                        'label' => 'Pamplona',
                        'manager_key' => 'kosta-plamenov',
                        'active' => true,
                        'objectives' => [
                            'deliveries' => 10,
                            'benefit' => 1000,
                            'guarantee' => 500,
                            'purchases' => 2,
                        ],
                    ],
                ],
            ],
        ]);

        foreach (range(1, 10) as $index) {
            SalesforceOpportunity::create([
                'salesforce_id' => 'AM-BIL-'.$index,
                'name' => 'Bilbao '.$index,
                'owner_id' => '005-AM',
                'owner_name' => 'Area Comercial',
                'owner_is_active' => true,
                'owner_delegation' => 'Bilbao',
                'delivery_store' => 'Bilbao',
                'stage_name' => 'Contrato',
                'record_type_name' => 'Venta',
                'cv_signed' => true,
                'cv_signed_date' => '2026-02-10',
                'beneficio_financiacion_comercial' => 100,
                'garantia_total' => 50,
            ]);
        }

        foreach (range(1, 8) as $index) {
            SalesforceOpportunity::create([
                'salesforce_id' => 'AM-PAM-'.$index,
                'name' => 'Pamplona '.$index,
                'owner_id' => '005-AM',
                'owner_name' => 'Area Comercial',
                'owner_is_active' => true,
                'owner_delegation' => 'Pamplona',
                'delivery_store' => 'Pamplona',
                'stage_name' => 'Contrato',
                'record_type_name' => 'Venta',
                'cv_signed' => true,
                'cv_signed_date' => '2026-02-11',
                'beneficio_financiacion_comercial' => 100,
                'garantia_total' => 50,
            ]);
        }

        foreach (range(1, 4) as $index) {
            SalesforceOpportunity::create([
                'salesforce_id' => 'AM-PUR-BIL-'.$index,
                'name' => 'Compra Bilbao '.$index,
                'owner_id' => '005-AM',
                'owner_name' => 'Area Comercial',
                'owner_is_active' => true,
                'owner_delegation' => 'Bilbao',
                'delivery_store' => 'Bilbao',
                'stage_name' => 'Contrato',
                'record_type_name' => 'Tasacion',
                'cv_signed' => true,
                'cv_signed_date' => '2026-02-15',
            ]);
        }

        foreach (range(1, 2) as $index) {
            SalesforceOpportunity::create([
                'salesforce_id' => 'AM-PUR-PAM-'.$index,
                'name' => 'Compra Pamplona '.$index,
                'owner_id' => '005-AM',
                'owner_name' => 'Area Comercial',
                'owner_is_active' => true,
                'owner_delegation' => 'Pamplona',
                'delivery_store' => 'Pamplona',
                'stage_name' => 'Contrato',
                'record_type_name' => 'Tasacion',
                'cv_signed' => true,
                'cv_signed_date' => '2026-02-16',
            ]);
        }

        $payload = app(AreaManagerCommissionDashboardService::class)->build('2026-02');
        $row = collect($payload['summary_rows'])->firstWhere('manager_key', 'kosta-plamenov');

        $this->assertNotNull($row);
        $this->assertSame(2, $row['delegations_count']);
        $this->assertSame(20.0, $row['deliveries_objective']);
        $this->assertSame(18.0, $row['deliveries_actual']);
        $this->assertSame(90.0, $row['deliveries_zone_percent_used']);
        $this->assertSame(0.9, $row['deliveries_zone_key']);
        $this->assertEquals(135.0, $row['deliveries_commission']);
        $this->assertEquals(135.0, $row['benefit_commission']);
        $this->assertEquals(90.0, $row['guarantee_commission']);
        $this->assertEquals(220.0, $row['purchases_commission']);
        $this->assertEquals(580.0, $row['automatic_total']);
    }

    public function test_authorized_opportunity_exclusion_is_not_consumed_by_area_manager_economic_universes(): void
    {
        app(CommercialCommissionFormulaConfigService::class)->saveForMonth('2026-11', [
            'area_manager' => [
                'assignments' => [
                    'bilbao' => [
                        'label' => 'Bilbao',
                        'manager_key' => 'kosta-plamenov',
                        'active' => true,
                        'objectives' => [
                            'deliveries' => 1,
                            'benefit' => 100,
                            'guarantee' => 50,
                            'purchases' => 1,
                        ],
                    ],
                ],
            ],
        ]);

        foreach ([
            ['id' => '006Qx00000cB9q6IAC', 'name' => '0000abc Abarth 595 (pruebas)', 'record_type' => 'Cambio'],
            ['id' => 'AM-NOVEMBER-KEEP', 'name' => 'Entrega válida noviembre', 'record_type' => 'Venta'],
        ] as $operation) {
            SalesforceOpportunity::query()->create([
                'salesforce_id' => $operation['id'],
                'name' => $operation['name'],
                'owner_id' => '005-AM-NOV',
                'owner_name' => 'Comercial Area Manager',
                'owner_is_active' => true,
                'owner_delegation' => 'Bilbao',
                'delivery_store' => 'Bilbao',
                'stage_name' => 'Contrato',
                'record_type_name' => $operation['record_type'],
                'cv_signed' => true,
                'cv_signed_date' => '2026-11-10',
                'beneficio_financiacion_comercial' => 100,
                'garantia_total' => 50,
            ]);
        }

        $payload = app(AreaManagerCommissionDashboardService::class)->build('2026-11');
        $row = collect($payload['summary_rows'])->firstWhere('manager_key', 'kosta-plamenov');

        $this->assertNotNull($row);
        $this->assertSame(1.0, $row['deliveries_actual']);
        $this->assertSame(0.0, $row['purchases_actual']);
        $this->assertSame(2, data_get($payload, 'diagnostics.economic_exclusions.source_delivery_count'));
        $this->assertSame(1, data_get($payload, 'diagnostics.economic_exclusions.source_purchase_count'));
        $this->assertSame(1, data_get($payload, 'diagnostics.economic_exclusions.excluded_delivery_count'));
        $this->assertSame(1, data_get($payload, 'diagnostics.economic_exclusions.excluded_purchase_count'));
        $this->assertSame(1, data_get($payload, 'diagnostics.economic_exclusions.applied_count'));
        $this->assertSame(2, data_get($payload, 'diagnostics.economic_exclusions.economic_affectation_count'));
        $this->assertSame(1, data_get($payload, 'diagnostics.economic_exclusions.configured_unique_opportunity_count'));
        $this->assertSame(1, data_get($payload, 'diagnostics.economic_exclusions.universes.0.unique_excluded_count'));
        $this->assertSame(1, data_get($payload, 'diagnostics.economic_exclusions.universes.1.unique_excluded_count'));
    }

    public function test_area_manager_zone_diagnostic_does_not_expose_exclusions_from_another_zone(): void
    {
        app(CommercialCommissionFormulaConfigService::class)->saveForMonth('2026-11', [
            'area_manager' => [
                'assignments' => [
                    'bilbao' => [
                        'label' => 'Bilbao',
                        'manager_key' => 'kosta-plamenov',
                        'active' => true,
                        'objectives' => ['deliveries' => 1, 'benefit' => 100, 'guarantee' => 50, 'purchases' => 1],
                    ],
                    'malaga' => [
                        'label' => 'Malaga',
                        'manager_key' => 'david-baeza',
                        'active' => true,
                        'objectives' => ['deliveries' => 1, 'benefit' => 100, 'guarantee' => 50, 'purchases' => 1],
                    ],
                ],
            ],
        ]);

        foreach ([
            ['id' => '006Qx00000cB9q6IAC', 'delegation' => 'Malaga', 'name' => '0000abc Abarth 595 (pruebas)'],
            ['id' => 'AM-NOVEMBER-NORTH', 'delegation' => 'Bilbao', 'name' => 'Entrega norte válida'],
        ] as $operation) {
            SalesforceOpportunity::query()->create([
                'salesforce_id' => $operation['id'],
                'name' => $operation['name'],
                'owner_id' => '005-AM-'.$operation['delegation'],
                'owner_name' => 'Manager '.$operation['delegation'],
                'owner_is_active' => true,
                'owner_delegation' => $operation['delegation'],
                'delivery_store' => $operation['delegation'],
                'stage_name' => 'Contrato',
                'record_type_name' => 'Venta',
                'cv_signed' => true,
                'cv_signed_date' => '2026-11-15',
                'beneficio_financiacion_comercial' => 100,
                'garantia_total' => 50,
            ]);
        }

        $global = app(AreaManagerCommissionDashboardService::class)->build('2026-11');
        $north = app(AreaManagerCommissionDashboardService::class)->build('2026-11', 'Zona Norte');

        $this->assertTrue(collect(data_get($global, 'diagnostics.economic_exclusions.applied', []))
            ->contains(fn (array $item): bool => $item['salesforce_id'] === '006Qx00000cB9q6IAC'));
        $this->assertFalse(collect(data_get($north, 'diagnostics.economic_exclusions.applied', []))
            ->contains(fn (array $item): bool => $item['salesforce_id'] === '006Qx00000cB9q6IAC'));
        $this->assertFalse(collect(data_get($north, 'diagnostics.economic_exclusions.configured', []))
            ->contains(fn (array $item): bool => $item['salesforce_id'] === '006Qx00000cB9q6IAC'));
        $this->assertSame(0, data_get($north, 'diagnostics.economic_exclusions.applied_count'));
    }

    public function test_dashboard_area_manager_recalcula_solo_la_zona_solicitada(): void
    {
        app(CommercialCommissionFormulaConfigService::class)->saveForMonth('2026-01', [
            'area_manager' => [
                'assignments' => [
                    'bilbao' => [
                        'label' => 'Bilbao',
                        'manager_key' => 'kosta-plamenov',
                        'active' => true,
                        'objectives' => ['deliveries' => 1, 'benefit' => 100, 'guarantee' => 10, 'purchases' => 1],
                    ],
                    'malaga' => [
                        'label' => 'Malaga',
                        'manager_key' => 'david-baeza',
                        'active' => true,
                        'objectives' => ['deliveries' => 1, 'benefit' => 100, 'guarantee' => 10, 'purchases' => 1],
                    ],
                ],
            ],
        ]);

        foreach (['Bilbao' => 'NORTE', 'Malaga' => 'SUR'] as $delegation => $suffix) {
            SalesforceOpportunity::query()->create([
                'salesforce_id' => 'AM-SCOPE-'.$suffix,
                'name' => 'Venta '.$delegation,
                'owner_id' => '005-'.$suffix,
                'owner_name' => 'Comercial '.$delegation,
                'owner_is_active' => true,
                'owner_delegation' => $delegation,
                'delivery_store' => $delegation,
                'stage_name' => 'Contrato',
                'record_type_name' => 'Venta',
                'cv_signed' => true,
                'cv_signed_date' => '2026-01-15',
                'beneficio_financiacion_comercial' => 100,
                'garantia_total' => 10,
            ]);
        }

        $payload = app(AreaManagerCommissionDashboardService::class)->build('2026-01', 'Zona Norte');

        $this->assertSame(['kosta-plamenov'], collect($payload['summary_rows'])->pluck('manager_key')->all());
        $this->assertSame(1, $payload['summary_rows'][0]['delegations_count']);
        $this->assertSame(1.0, $payload['summary_rows'][0]['deliveries_actual']);
        $this->assertNull($payload['commercial_director']);
    }

    public function test_dashboard_area_manager_calcula_direccion_comercial_global_y_no_la_expone_por_zona(): void
    {
        $this->seedAreaManagerDirectorScenario('2026-03');

        $payload = app(AreaManagerCommissionDashboardService::class)->build('2026-03');
        $managerTotals = collect($payload['summary_rows'])->mapWithKeys(
            fn (array $row): array => [$row['manager_key'] => $row['final_total']]
        );
        $commercialDirector = $payload['commercial_director'];

        $this->assertSame(1000.0, $managerTotals->get('david-baeza'));
        $this->assertSame(2000.0, $managerTotals->get('kosta-plamenov'));
        $this->assertSame(3000.0, $managerTotals->get('nicolas-fernandez'));
        $this->assertSame(4000.0, $managerTotals->get('luis-lopez'));
        $this->assertSame('0057R00000B2SGg', $commercialDirector['salesforce_user_id']);
        $this->assertSame('Oscar Ortega', $commercialDirector['name']);
        $this->assertSame(10000.0, $commercialDirector['basis_amount']);
        $this->assertSame(40.0, $commercialDirector['commission_percent']);
        $this->assertSame(4000.0, $commercialDirector['final_total']);

        $globalSession = $this->authenticatedSession(ReportUser::ROLE_DIRECTOR);
        $this->withSession($globalSession)
            ->get('/informes/comisiones-comerciales?tab=area-manager&month=2026-03')
            ->assertOk()
            ->assertSee('Direccion Comercial')
            ->assertSee('Oscar Ortega')
            ->assertSee('10.000,00 EUR')
            ->assertSee('40,00%')
            ->assertSee('4.000,00 EUR');

        $restrictedPayload = app(AreaManagerCommissionDashboardService::class)->build('2026-03', 'Zona Norte');

        $this->assertNull($restrictedPayload['commercial_director']);
        $this->withSession($this->authenticatedSession(ReportUser::ROLE_AREA_MANAGER))
            ->get('/informes/comisiones-comerciales?tab=area-manager&month=2026-03')
            ->assertOk()
            ->assertDontSee('Oscar Ortega');
    }

    public function test_area_manager_definitivo_congela_direccion_comercial_en_front_y_xlsx_y_reapertura_vuelve_al_vivo(): void
    {
        $this->seedAreaManagerDirectorScenario('2026-03');
        ReportSyncRun::query()->create([
            'dataset' => 'salesforce_opportunities', 'source' => 'salesforce', 'status' => 'completed',
            'period_start_at' => '2026-03-01', 'period_end_at' => '2026-04-01',
            'started_at' => now()->subMinute(), 'completed_at' => now(),
            'timezone' => config('app.timezone'), 'stats' => ['queried' => 4, 'stored' => 4],
        ]);
        $session = $this->authenticatedSession(ReportUser::ROLE_DIRECTOR);
        $director = ReportUser::query()->findOrFail($session['report_user_id']);
        $closureService = app(CommercialCommissionClosureService::class);
        $components = array_fill_keys(array_keys($closureService->requiredComponents(CommercialCommissionClosure::SCOPE_AREA_MANAGER)), true);

        $closureService->prepare('2026-03', CommercialCommissionClosure::SCOPE_AREA_MANAGER, $components, $director);
        $closureService->approve('2026-03', CommercialCommissionClosure::SCOPE_AREA_MANAGER, $director);

        $snapshot = $closureService->definitiveSnapshot('2026-03', CommercialCommissionClosure::SCOPE_AREA_MANAGER);
        $this->assertEquals(4000.0, data_get($snapshot, 'area_manager.commercial_director.final_total'));

        SalesforceOpportunity::query()->delete();
        $this->assertSame(0.0, data_get(
            app(AreaManagerCommissionDashboardService::class)->build('2026-03'),
            'commercial_director.final_total'
        ));

        $this->withSession($session)
            ->get('/informes/comisiones-comerciales?tab=area-manager&month=2026-03')
            ->assertOk()
            ->assertViewHas('areaManagerDashboard', fn (array $dashboard): bool => (float) data_get($dashboard, 'commercial_director.final_total') === 4000.0)
            ->assertSee('4.000,00 EUR');

        $export = $this->withSession($session)
            ->get('/informes/comisiones-comerciales/export/comisiones.xlsx?month=2026-03')
            ->assertOk();
        $zip = new ZipArchive;
        $this->assertTrue($zip->open($export->baseResponse->getFile()->getPathname()) === true);
        $areaManagerSheet = (string) $zip->getFromName('xl/worksheets/sheet5.xml');
        $zip->close();

        $this->assertMatchesRegularExpression(
            '/<row r="\d+">.*Oscar Ortega.*<v>4000\.00<\/v>.*<\/row>/s',
            $areaManagerSheet
        );

        $closureService->reopen(
            '2026-03',
            CommercialCommissionClosure::SCOPE_AREA_MANAGER,
            'Recalculo auditado',
            $director,
        );

        $this->withSession($session)
            ->get('/informes/comisiones-comerciales?tab=area-manager&month=2026-03')
            ->assertOk()
            ->assertViewHas('areaManagerDashboard', fn (array $dashboard): bool => data_get($dashboard, 'commercial_director.final_total') === 0.0);
    }

    public function test_dashboard_delegaciones_incluye_oportunidades_facilitea_por_nombre_en_entregas(): void
    {
        config()->set('commercial_commissions.sale_management_field', 'gestion_de_venta');

        app(CommercialCommissionFormulaConfigService::class)->saveForMonth('2026-03', [
            'delegations' => [
                'goals' => [
                    'bilbao' => [
                        'label' => 'Bilbao',
                        'target_deliveries' => 1,
                    ],
                ],
            ],
        ]);

        SalesforceOpportunity::create([
            'salesforce_id' => 'FAC-DEL-1',
            'name' => 'Operacion Facilitea Bilbao',
            'owner_id' => '005-FAC',
            'owner_name' => 'Facilitea Team',
            'owner_is_active' => true,
            'owner_delegation' => 'HR MOTOR BILBAO',
            'delivery_store' => 'Bilbao',
            'stage_name' => 'Contrato',
            'record_type_name' => 'Otro',
            'cv_signed' => true,
            'cv_signed_date' => '2026-03-10',
            'beneficio_financiacion_comercial' => 100,
            'garantia_total' => 50,
            'vehicle_sale_price' => 12000,
            'vehicle_purchase_price' => 10000,
            'gestion_de_venta' => false,
        ]);

        $payload = app(CommercialCommissionDashboardService::class)->build('2026-03');
        $delegation = collect($payload['delegation_rows'])->firstWhere('delegation_name', 'Bilbao');

        $this->assertNotNull($delegation);
        $this->assertSame(1, $delegation['deliveries_count']);
    }

    public function test_dashboard_delegaciones_asigna_facilitea_general_a_tienda_entrega_y_calcula_porcentaje_financiado(): void
    {
        app(CommercialCommissionFormulaConfigService::class)->saveForMonth('2026-06', [
            'delegations' => [
                'goals' => [
                    'zaragoza' => [
                        'label' => 'Zaragoza',
                        'target_deliveries' => 3,
                    ],
                ],
            ],
        ]);

        foreach ([
            ['id' => 'ZAR-REG-1', 'name' => 'Venta Zaragoza', 'record_type' => 'Venta', 'owner_delegation' => 'Zaragoza', 'report_owner_delegation' => 'Zaragoza', 'delivery_store' => 'Zaragoza', 'financed' => 450, 'total' => 1000],
            ['id' => 'ZAR-FAC-1', 'name' => 'FACILITEA Zaragoza 1', 'record_type' => 'Otro', 'owner_delegation' => 'General', 'report_owner_delegation' => 'CAPTADOR U ONLINE', 'delivery_store' => 'HR MOTOR ZARAGOZA', 'financed' => 120, 'total' => 200],
            ['id' => 'ZAR-FAC-2', 'name' => 'FACILITEA Zaragoza 2', 'record_type' => 'Otro', 'owner_delegation' => 'Sin Zona', 'report_owner_delegation' => 'CAPTADOR U ONLINE', 'delivery_store' => 'HR MOTOR ZARAGOZA', 'financed' => 120, 'total' => 200],
        ] as $operation) {
            SalesforceOpportunity::create([
                'salesforce_id' => $operation['id'],
                'name' => $operation['name'],
                'owner_id' => '005-ZAR',
                'owner_name' => 'Equipo Facilitea',
                'owner_is_active' => true,
                'owner_delegation' => $operation['owner_delegation'],
                'report_owner_delegation' => $operation['report_owner_delegation'],
                'delivery_store' => $operation['delivery_store'],
                'stage_name' => 'Contrato',
                'record_type_name' => $operation['record_type'],
                'cv_signed' => true,
                'cv_signed_date' => '2026-06-10',
                'importe_financiado' => $operation['financed'],
                'opo_for_importe_total' => $operation['total'],
            ]);
        }

        $payload = app(CommercialCommissionDashboardService::class)->build('2026-06');
        $zaragoza = collect($payload['delegation_rows'])->firstWhere('delegation_name', 'Zaragoza');

        $this->assertNotNull($zaragoza);
        $this->assertSame(3, $zaragoza['deliveries_count']);
        $this->assertEquals(45.0, $zaragoza['financed_amount_percentage']);
        $this->assertEquals(10.0, $zaragoza['financed_amount_bonus_percent']);
    }

    public function test_dashboard_area_manager_asigna_facilitea_general_a_tienda_entrega(): void
    {
        app(CommercialCommissionFormulaConfigService::class)->saveForMonth('2026-06', [
            'area_manager' => [
                'assignments' => [
                    'badajoz' => [
                        'label' => 'Badajoz',
                        'manager_key' => 'david-baeza',
                        'active' => true,
                        'objectives' => [
                            'deliveries' => 2,
                            'benefit' => 100,
                            'guarantee' => 50,
                            'purchases' => 0,
                        ],
                    ],
                ],
            ],
        ]);

        foreach ([
            ['id' => 'DAV-DEL-1', 'name' => 'Venta Badajoz', 'record_type' => 'Venta'],
            ['id' => 'DAV-FAC-1', 'name' => 'FACILITEA Badajoz', 'record_type' => 'Otro'],
        ] as $operation) {
            SalesforceOpportunity::create([
                'salesforce_id' => $operation['id'],
                'name' => $operation['name'],
                'owner_id' => '005-GENERAL',
                'owner_name' => 'General',
                'owner_is_active' => true,
                'owner_delegation' => 'General',
                'delivery_store' => 'HR MOTOR BADAJOZ',
                'stage_name' => 'Contrato',
                'record_type_name' => $operation['record_type'],
                'cv_signed' => true,
                'cv_signed_date' => '2026-06-12',
                'beneficio_financiacion_comercial' => 100,
                'garantia_total' => 50,
            ]);
        }

        $payload = app(AreaManagerCommissionDashboardService::class)->build('2026-06');
        $david = collect($payload['summary_rows'])->firstWhere('manager_key', 'david-baeza');

        $this->assertNotNull($david);
        $this->assertSame(1.0, $david['deliveries_actual']);
        $this->assertSame(0.0, $david['purchases_actual']);
    }

    public function test_dashboard_area_manager_imputa_entregas_y_compras_por_owner_delegation(): void
    {
        app(CommercialCommissionFormulaConfigService::class)->saveForMonth('2026-04', [
            'area_manager' => [
                'assignments' => [
                    'sant-boi' => [
                        'label' => 'Sant Boi',
                        'manager_key' => 'david-baeza',
                        'active' => true,
                        'objectives' => [
                            'deliveries' => 1,
                            'benefit' => 100,
                            'guarantee' => 50,
                            'purchases' => 1,
                        ],
                    ],
                    'manresa' => [
                        'label' => 'Manresa',
                        'manager_key' => 'david-baeza',
                        'active' => true,
                        'objectives' => [
                            'deliveries' => 1,
                            'benefit' => 100,
                            'guarantee' => 50,
                            'purchases' => 1,
                        ],
                    ],
                ],
            ],
        ]);

        SalesforceOpportunity::create([
            'salesforce_id' => 'AM-OWNER-DEL-1',
            'name' => 'Entrega owner San Boi',
            'owner_id' => '005-AM-SB',
            'owner_name' => 'Area Comercial',
            'owner_is_active' => true,
            'owner_delegation' => 'San Boi',
            'delivery_store' => 'Manresa',
            'stage_name' => 'Contrato',
            'record_type_name' => 'Venta',
            'cv_signed' => true,
            'cv_signed_date' => '2026-04-11',
            'beneficio_financiacion_comercial' => 100,
            'garantia_total' => 50,
        ]);

        SalesforceOpportunity::create([
            'salesforce_id' => 'AM-OWNER-PUR-1',
            'name' => 'Compra owner San Boi',
            'owner_id' => '005-AM-SB',
            'owner_name' => 'Area Comercial',
            'owner_is_active' => true,
            'owner_delegation' => 'San Boi',
            'delivery_store' => 'Manresa',
            'stage_name' => 'Contrato',
            'record_type_name' => 'Tasacion',
            'cv_signed' => true,
            'cv_signed_date' => '2026-04-12',
        ]);

        $payload = app(AreaManagerCommissionDashboardService::class)->build('2026-04');
        $row = collect($payload['summary_rows'])->firstWhere('manager_key', 'david-baeza');

        $this->assertNotNull($row);

        $sanBoiDeliveries = collect($row['detail_rows'] ?? [])
            ->first(fn (array $detail) => $detail['delegation_name'] === 'Sant Boi' && $detail['kpi_key'] === 'deliveries');
        $sanBoiPurchases = collect($row['detail_rows'] ?? [])
            ->first(fn (array $detail) => $detail['delegation_name'] === 'Sant Boi' && $detail['kpi_key'] === 'purchases');
        $manresaDeliveries = collect($row['detail_rows'] ?? [])
            ->first(fn (array $detail) => $detail['delegation_name'] === 'Manresa' && $detail['kpi_key'] === 'deliveries');

        $this->assertNotNull($sanBoiDeliveries);
        $this->assertNotNull($sanBoiPurchases);
        $this->assertNotNull($manresaDeliveries);
        $this->assertSame(1.0, $sanBoiDeliveries['actual']);
        $this->assertSame(1.0, $sanBoiPurchases['actual']);
        $this->assertSame(0.0, $manresaDeliveries['actual']);
    }

    public function test_dashboard_area_manager_unifica_llica_de_valls_en_una_sola_delegacion(): void
    {
        app(CommercialCommissionFormulaConfigService::class)->saveForMonth('2026-04', [
            'area_manager' => [
                'assignments' => [
                    'llica-de-valls' => [
                        'label' => 'Llica de Valls',
                        'manager_key' => 'luis-lopez',
                        'active' => true,
                        'objectives' => [
                            'deliveries' => 1,
                            'benefit' => 100,
                            'guarantee' => 50,
                            'purchases' => 1,
                        ],
                    ],
                ],
            ],
        ]);

        SalesforceOpportunity::create([
            'salesforce_id' => 'AM-LLICA-1',
            'name' => 'Llica entrega',
            'owner_id' => '005-AM-LLICA',
            'owner_name' => 'Area Comercial',
            'owner_is_active' => true,
            'owner_delegation' => 'HR MOTOR LLIÇA DE VALLS',
            'delivery_store' => 'Lliça de Valls',
            'stage_name' => 'Contrato',
            'record_type_name' => 'Venta',
            'cv_signed' => true,
            'cv_signed_date' => '2026-04-09',
            'beneficio_financiacion_comercial' => 100,
            'garantia_total' => 50,
        ]);

        $payload = app(AreaManagerCommissionDashboardService::class)->build('2026-04');
        $row = collect($payload['summary_rows'])->firstWhere('manager_key', 'luis-lopez');

        $this->assertNotNull($row);
        $llicaRows = collect($row['detail_rows'] ?? [])
            ->where('delegation_name', 'Llica de Valls')
            ->where('kpi_key', 'deliveries')
            ->values();

        $this->assertSame(1, $llicaRows->count());
        $this->assertSame(1.0, $llicaRows->first()['actual']);
    }

    public function test_dashboard_area_manager_recupera_owner_delegation_llica_de_vall_legacy(): void
    {
        app(CommercialCommissionFormulaConfigService::class)->saveForMonth('2026-04', [
            'area_manager' => [
                'assignments' => [
                    'llica-de-valls' => [
                        'label' => 'Llica de Valls',
                        'manager_key' => 'luis-lopez',
                        'active' => true,
                        'objectives' => [
                            'deliveries' => 1,
                            'benefit' => 100,
                            'guarantee' => 50,
                            'purchases' => 1,
                        ],
                    ],
                ],
            ],
        ]);

        SalesforceOpportunity::create([
            'salesforce_id' => 'AM-LLICA-LEGACY-1',
            'name' => 'Llica legacy entrega',
            'owner_id' => '005-AM-LLICA-LEGACY',
            'owner_name' => 'Area Comercial',
            'owner_is_active' => true,
            'owner_delegation' => 'Lliça de Vall',
            'delivery_store' => 'Otra Delegacion',
            'stage_name' => 'Contrato',
            'record_type_name' => 'Venta',
            'cv_signed' => true,
            'cv_signed_date' => '2026-04-10',
            'beneficio_financiacion_comercial' => 100,
            'garantia_total' => 50,
        ]);

        $payload = app(AreaManagerCommissionDashboardService::class)->build('2026-04');
        $row = collect($payload['summary_rows'])->firstWhere('manager_key', 'luis-lopez');

        $this->assertNotNull($row);

        $deliveriesRow = collect($row['detail_rows'] ?? [])
            ->first(fn (array $detail) => $detail['delegation_name'] === 'Llica de Valls' && $detail['kpi_key'] === 'deliveries');

        $this->assertNotNull($deliveriesRow);
        $this->assertSame(1.0, $deliveriesRow['actual']);
    }

    public function helper_dashboard_area_manager_usa_user_delegation_del_owner_como_fallback_fixture(): void
    {
        app(CommercialCommissionFormulaConfigService::class)->saveForMonth('2026-04', [
            'area_manager' => [
                'assignments' => [
                    'llica-de-valls' => [
                        'label' => 'Llica de Valls',
                        'manager_key' => 'luis-lopez',
                        'active' => true,
                        'objectives' => [
                            'deliveries' => 1,
                            'benefit' => 100,
                            'guarantee' => 50,
                            'purchases' => 1,
                        ],
                    ],
                ],
            ],
        ]);

        SalesforceUser::create([
            'salesforce_id' => '005-AM-OWNER-USER',
            'name' => 'Owner Llica',
            'profile_name' => 'Compra/Venta',
            'user_delegation' => 'HR MOTOR LLIÇA DE VALLS',
            'is_active' => true,
        ]);

        SalesforceOpportunity::create([
            'salesforce_id' => 'AM-LLICA-OWNER-USER-1',
            'name' => 'Entrega por delegacion de usuario',
            'owner_id' => '005-AM-OWNER-USER',
            'owner_name' => 'Owner Llica',
            'owner_is_active' => true,
            'owner_delegation' => '',
            'delivery_store' => 'Otra Delegacion',
            'stage_name' => 'Contrato',
            'record_type_name' => 'Venta',
            'cv_signed' => true,
            'cv_signed_date' => '2026-04-10',
            'beneficio_financiacion_comercial' => 100,
            'garantia_total' => 50,
        ]);

        $payload = app(AreaManagerCommissionDashboardService::class)->build('2026-04');
        $row = collect($payload['summary_rows'])->firstWhere('manager_key', 'luis-lopez');

        $this->assertNotNull($row);

        $deliveriesRow = collect($row['detail_rows'] ?? [])
            ->first(fn (array $detail) => $detail['delegation_name'] === 'Llica de Valls' && $detail['kpi_key'] === 'deliveries');

        $this->assertNotNull($deliveriesRow);
        $this->assertSame(1.0, $deliveriesRow['actual']);
    }

    public function helper_dashboard_area_manager_usa_user_delegation_del_owner_como_fallback_ascii(): void
    {
        app(CommercialCommissionFormulaConfigService::class)->saveForMonth('2026-04', [
            'area_manager' => [
                'assignments' => [
                    'llica-de-valls' => [
                        'label' => 'Llica de Valls',
                        'manager_key' => 'luis-lopez',
                        'active' => true,
                        'objectives' => [
                            'deliveries' => 1,
                            'benefit' => 100,
                            'guarantee' => 50,
                            'purchases' => 1,
                        ],
                    ],
                ],
            ],
        ]);

        SalesforceUser::create([
            'salesforce_id' => '005-AM-OWNER-USER-ASCII',
            'name' => 'Owner Llica ASCII',
            'profile_name' => 'Compra/Venta',
            'user_delegation' => 'HR MOTOR LLICA DE VALLS',
            'is_active' => true,
        ]);

        SalesforceOpportunity::create([
            'salesforce_id' => 'AM-LLICA-OWNER-USER-ASCII-1',
            'name' => 'Entrega por delegacion de usuario ASCII',
            'owner_id' => '005-AM-OWNER-USER-ASCII',
            'owner_name' => 'Owner Llica ASCII',
            'owner_is_active' => true,
            'owner_delegation' => '',
            'delivery_store' => 'Otra Delegacion',
            'stage_name' => 'Contrato',
            'record_type_name' => 'Venta',
            'cv_signed' => true,
            'cv_signed_date' => '2026-04-10',
            'beneficio_financiacion_comercial' => 100,
            'garantia_total' => 50,
        ]);

        $payload = app(AreaManagerCommissionDashboardService::class)->build('2026-04');
        $row = collect($payload['summary_rows'])->firstWhere('manager_key', 'luis-lopez');

        $this->assertNotNull($row);

        $deliveriesRow = collect($row['detail_rows'] ?? [])
            ->first(fn (array $detail) => $detail['delegation_name'] === 'Llica de Valls' && $detail['kpi_key'] === 'deliveries');

        $this->assertNotNull($deliveriesRow);
        $this->assertSame(1.0, $deliveriesRow['actual']);
    }

    public function test_desde_junio_comercial_cobra_operaciones_del_mes_sin_rentabilidad_historica(): void
    {
        config()->set('commercial_commissions.sale_management_field', 'gestion_de_venta');
        $this->createCommercialUser('005-MONTHLY', 'Comercial Mensual');

        foreach ([
            ['id' => 'MONTHLY-SALE', 'type' => 'Venta'],
            ['id' => 'MONTHLY-APPRAISAL', 'type' => 'Tasacion'],
            ['id' => 'MONTHLY-CHANGE', 'type' => 'Cambio'],
        ] as $index => $operation) {
            SalesforceOpportunity::create([
                'salesforce_id' => $operation['id'],
                'name' => $operation['type'].' junio',
                'owner_id' => '005-MONTHLY',
                'owner_name' => 'Comercial Mensual',
                'owner_is_active' => true,
                'stage_name' => 'Contrato',
                'record_type_name' => $operation['type'],
                'cv_signed' => true,
                'cv_signed_date' => '2026-06-0'.($index + 1),
                'gestion_de_venta' => false,
            ]);
        }

        $row = collect(app(CommercialCommissionDashboardService::class)->build('2026-06')['summary_rows'])
            ->firstWhere('commercial_id', '005-MONTHLY');

        $this->assertNotNull($row);
        $this->assertFalse($row['is_appraiser']);
        $this->assertSame(1, $row['sales_count']);
        $this->assertSame(1, $row['appraisals_count']);
        $this->assertSame(1, $row['changes_count']);
        $this->assertEquals(60.0, $row['sales_amount']);
        $this->assertEquals(60.0, $row['appraisals_amount']);
        $this->assertEquals(85.0, $row['changes_amount']);
        $this->assertEquals(145.0, $row['purchases_amount']);
        $this->assertEquals(205.0, $row['operations_commission_amount']);
        $this->assertSame('Cambio 85 EUR', collect($row['details']['operations'])->firstWhere('opportunity_id', 'MONTHLY-CHANGE')['reason']);
    }

    public function test_desde_junio_venta_y_cambio_compartidos_pagan_una_participacion_al_secundario_sin_reatribuir_operaciones(): void
    {
        config()->set('commercial_commissions.sale_management_field', 'gestion_de_venta');
        $this->createCommercialUser('005-SHARED-OWNER', 'Owner sintético');
        $this->createCommercialUser('005-SHARED-SECONDARY', 'Secundario sintético');

        foreach ([
            ['id' => 'SHARED-SALE', 'type' => 'Venta'],
            ['id' => 'SHARED-CHANGE', 'type' => 'Cambio'],
            ['id' => 'SHARED-APPRAISAL-IGNORED', 'type' => 'Tasacion'],
        ] as $index => $operation) {
            SalesforceOpportunity::create([
                'salesforce_id' => $operation['id'],
                'name' => $operation['type'].' compartida sintética',
                'owner_id' => '005-SHARED-OWNER',
                'owner_name' => 'Owner sintético',
                'owner_is_active' => true,
                'stage_name' => 'Contrato',
                'record_type_name' => $operation['type'],
                'cv_signed' => true,
                'cv_signed_date' => '2026-09-0'.($index + 1),
                'gestion_de_venta' => false,
                'shared_delivery_id' => '005-SHARED-SECONDARY',
                'shared_delivery_name' => 'Secundario sintético',
            ]);
        }

        $dashboard = app(CommercialCommissionDashboardService::class)->build('2026-09');
        $owner = collect($dashboard['summary_rows'])->firstWhere('commercial_id', '005-SHARED-OWNER');
        $secondary = collect($dashboard['summary_rows'])->firstWhere('commercial_id', '005-SHARED-SECONDARY');

        $this->assertNotNull($owner);
        $this->assertSame(3, $owner['operations_count']);
        $this->assertSame(2, $owner['deliveries_count']);
        $this->assertSame(1, $owner['changes_count']);
        $this->assertEquals(85.0, $owner['changes_amount']);
        $this->assertEquals(145.0, $owner['purchases_amount']);
        $this->assertEquals(175.0, $owner['operations_commission_amount']);
        $this->assertSame(0, $owner['shared_count']);
        $this->assertEquals(0.0, $owner['shared_amount']);
        $this->assertEquals(175.0, $owner['prima_total']);
        $this->assertEquals(175.0, $owner['prima_adjusted']);
        $this->assertSame('Cambio 85 EUR', collect($owner['details']['operations'])->firstWhere('opportunity_id', 'SHARED-CHANGE')['reason']);
        $this->assertSame('SHARED-CHANGE', collect($owner['details']['purchases'])->firstWhere('opportunity_id', 'SHARED-CHANGE')['opportunity_id']);

        $this->assertNotNull($secondary);
        $this->assertSame('Secundario sintético', $secondary['commercial_name']);
        $this->assertSame(0, $secondary['operations_count']);
        $this->assertSame(0, $secondary['deliveries_count']);
        $this->assertSame(0, $secondary['changes_count']);
        $this->assertEquals(0.0, $secondary['purchases_amount']);
        $this->assertSame(2, $secondary['shared_count']);
        $this->assertEquals(60.0, $secondary['shared_amount']);
        $this->assertEquals(60.0, $secondary['prima_total']);
        $this->assertEquals(60.0, $secondary['prima_adjusted']);

        $sharedOpportunityIds = collect($secondary['details']['shared'])->pluck('opportunity_id');
        $this->assertEqualsCanonicalizing(['SHARED-SALE', 'SHARED-CHANGE'], $sharedOpportunityIds->all());
        $this->assertSame(2, $sharedOpportunityIds->unique()->count());
        $this->assertEmpty($secondary['details']['operations']);
        $this->assertSame(2, $dashboard['diagnostics']['shared_sales_count']);
    }

    public function test_entrega_compartida_no_duplica_owner_igual_a_secundario_ni_inventa_comision_para_tasador_secundario(): void
    {
        config()->set('commercial_commissions.sale_management_field', 'gestion_de_venta');
        $this->createCommercialUser('005-SHARED-SELF', 'Comercial autorreferenciado');
        $this->createCommercialUser('005-SHARED-OWNER-2', 'Owner sintético 2');
        SalesforceUser::create([
            'salesforce_id' => '005-SHARED-APPRAISER',
            'name' => 'Tasador secundario sintético',
            'profile_name' => 'Standard User',
            'is_active' => true,
            'commission_appraiser' => true,
        ]);

        SalesforceOpportunity::create([
            'salesforce_id' => 'SHARED-SELF-CHANGE',
            'name' => 'Cambio autorreferenciado sintético',
            'owner_id' => '005-SHARED-SELF',
            'owner_name' => 'Comercial autorreferenciado',
            'owner_is_active' => true,
            'stage_name' => 'Contrato',
            'record_type_name' => 'Cambio',
            'cv_signed' => true,
            'cv_signed_date' => '2026-09-10',
            'gestion_de_venta' => false,
            'shared_delivery_id' => '005-SHARED-SELF',
            'shared_delivery_name' => 'Comercial autorreferenciado',
        ]);
        SalesforceOpportunity::create([
            'salesforce_id' => 'SHARED-APPRAISER-CHANGE',
            'name' => 'Cambio con tasador secundario sintético',
            'owner_id' => '005-SHARED-OWNER-2',
            'owner_name' => 'Owner sintético 2',
            'owner_is_active' => true,
            'stage_name' => 'Contrato',
            'record_type_name' => 'Cambio',
            'cv_signed' => true,
            'cv_signed_date' => '2026-09-11',
            'gestion_de_venta' => false,
            'shared_delivery_id' => '005-SHARED-APPRAISER',
            'shared_delivery_name' => 'Tasador secundario sintético',
        ]);

        $rows = collect(app(CommercialCommissionDashboardService::class)->build('2026-09')['summary_rows']);
        $self = $rows->firstWhere('commercial_id', '005-SHARED-SELF');
        $owner = $rows->firstWhere('commercial_id', '005-SHARED-OWNER-2');
        $appraiser = $rows->firstWhere('commercial_id', '005-SHARED-APPRAISER');

        $this->assertNotNull($self);
        $this->assertSame(1, $self['changes_count']);
        $this->assertEquals(85.0, $self['changes_amount']);
        $this->assertSame(0, $self['shared_count']);
        $this->assertEquals(0.0, $self['shared_amount']);
        $this->assertEmpty($self['details']['shared']);

        $this->assertNotNull($owner);
        $this->assertSame(1, $owner['changes_count']);
        $this->assertEquals(85.0, $owner['changes_amount']);
        $this->assertSame(0, $owner['shared_count']);

        $this->assertNotNull($appraiser);
        $this->assertTrue($appraiser['is_appraiser']);
        $this->assertSame(0, $appraiser['operations_count']);
        $this->assertSame(0, $appraiser['shared_count']);
        $this->assertEquals(0.0, $appraiser['shared_amount']);
        $this->assertEquals(0.0, $appraiser['final_commission']);
        $this->assertEmpty($appraiser['details']['shared']);
    }

    public function test_desde_junio_tasador_aplica_escalado_financiacion_y_rapidez(): void
    {
        config()->set('commercial_commissions.sale_management_field', 'gestion_de_venta');
        SalesforceUser::create([
            'salesforce_id' => '005-APPRAISER',
            'name' => 'Tasador Junio',
            'profile_name' => 'Standard User',
            'is_active' => true,
            'commission_appraiser' => true,
        ]);

        foreach (range(1, 12) as $index) {
            SalesforceOpportunity::create([
                'salesforce_id' => 'APPRAISER-PURCHASE-'.$index,
                'name' => 'Compra tasador '.$index,
                'owner_id' => '005-APPRAISER',
                'owner_name' => 'Tasador Junio',
                'owner_is_active' => true,
                'stage_name' => 'Contrato',
                'record_type_name' => $index === 12 ? 'Cambio' : 'Tasacion',
                'cv_signed' => true,
                'cv_signed_date' => '2026-06-01',
                'gestion_de_venta' => false,
                'vehicle_plate' => 'TAS'.str_pad((string) $index, 3, '0', STR_PAD_LEFT),
            ]);
        }

        SalesforceOpportunity::create([
            'salesforce_id' => 'APPRAISER-SALE-JUNE',
            'name' => 'Venta tasador junio',
            'owner_id' => '005-APPRAISER',
            'owner_name' => 'Tasador Junio',
            'owner_is_active' => true,
            'stage_name' => 'Contrato',
            'record_type_name' => 'Venta',
            'cv_signed' => true,
            'cv_signed_date' => '2026-06-10',
            'gestion_de_venta' => false,
            'beneficio_financiacion_comercial' => 1000,
            'vehicle_plate' => 'VENTA001',
        ]);

        SalesforceOpportunity::create([
            'salesforce_id' => 'APPRAISER-SALE-SPEED',
            'name' => 'Venta posterior tasador',
            'owner_id' => '005-OTHER',
            'owner_name' => 'Otro comercial',
            'owner_is_active' => true,
            'stage_name' => 'Contrato',
            'record_type_name' => 'Venta',
            'cv_signed' => true,
            'cv_signed_date' => '2026-06-20',
            'gestion_de_venta' => false,
            'vehicle_plate' => 'TAS001',
        ]);

        $row = collect(app(CommercialCommissionDashboardService::class)->build('2026-06')['summary_rows'])
            ->firstWhere('commercial_id', '005-APPRAISER');

        $this->assertNotNull($row);
        $this->assertTrue($row['is_appraiser']);
        $this->assertSame(12, $row['appraiser_purchase_count']);
        $this->assertSame('11-15 compras', $row['appraiser_purchase_tier']);
        $this->assertEquals(60.0, $row['appraiser_purchase_rate']);
        $this->assertSame(11, $row['appraisals_count']);
        $this->assertEquals(660.0, $row['appraisals_amount']);
        $this->assertSame(1, $row['changes_count']);
        $this->assertEquals(60.0, $row['changes_amount']);
        $this->assertEquals(720.0, $row['purchases_amount']);
        $this->assertEquals(780.0, $row['operations_commission_amount']);
        $this->assertEquals(60.0, $row['sales_amount']);
        $this->assertEquals(30.0, $row['appraiser_financing_commission']);
        $this->assertEquals(20.0, $row['appraiser_speed_under_30_amount']);
        $this->assertEquals(830.0, $row['final_commission']);
    }

    public function test_tasador_rapidez_considera_cambio_por_el_vehiculo_entrante_y_expone_su_tipo(): void
    {
        config()->set('commercial_commissions.sale_management_field', 'gestion_de_venta');
        SalesforceUser::create([
            'salesforce_id' => '005-SPEED-CHANGE',
            'name' => 'Tasador Cambio',
            'profile_name' => 'Standard User',
            'is_active' => true,
            'commission_appraiser' => true,
        ]);

        SalesforceOpportunity::create([
            'salesforce_id' => 'SPEED-CHANGE-PURCHASE',
            'name' => 'Compra Cambio rapidez',
            'owner_id' => '005-SPEED-CHANGE',
            'owner_name' => 'Tasador Cambio',
            'owner_is_active' => true,
            'stage_name' => 'Contrato',
            'record_type_name' => 'Cambio',
            'cv_signed' => true,
            'cv_signed_date' => '2026-09-05',
            'gestion_de_venta' => false,
            'vehicle_interest_id' => '01t-OUTGOING-CHANGE',
            'vehicle_plate' => 'CAMB-3374',
            'appraised_vehicle_id' => '01t-INCOMING-CHANGE',
            'appraised_vehicle_plate' => 'ENTRA-3374',
        ]);

        // The incoming vehicle is the only valid identity for the speed cycle.
        SalesforceOpportunity::create([
            'salesforce_id' => 'SPEED-CHANGE-INCOMING-EXIT',
            'name' => 'Salida vehículo entrante',
            'owner_id' => '005-OTHER-SPEED',
            'owner_name' => 'Otro propietario',
            'owner_is_active' => true,
            'stage_name' => 'Contrato',
            'record_type_name' => 'Cambio',
            'cv_signed' => true,
            'cv_signed_date' => '2026-09-10',
            'vehicle_interest_id' => '01t-INCOMING-CHANGE',
            'vehicle_plate' => 'ENTRA-3374',
        ]);

        SalesforceOpportunity::create([
            'salesforce_id' => 'SPEED-CHANGE-EXIT',
            'name' => 'Cambio de salida posterior',
            'owner_id' => '005-OTHER-SPEED',
            'owner_name' => 'Otro propietario',
            'owner_is_active' => true,
            'stage_name' => 'Contrato',
            'record_type_name' => 'Cambio',
            'cv_signed' => true,
            'cv_signed_date' => '2026-09-28',
            'vehicle_interest_id' => '01t-OUTGOING-CHANGE',
            'vehicle_plate' => 'CAMB-3374',
        ]);

        $row = collect(app(CommercialCommissionDashboardService::class)->build('2026-09')['summary_rows'])
            ->firstWhere('commercial_id', '005-SPEED-CHANGE');
        $detail = $row['details']['appraiser_speed'][0] ?? null;

        $this->assertNotNull($row);
        $this->assertNotNull($detail);
        $this->assertSame('SPEED-CHANGE-INCOMING-EXIT', $detail['sale_opportunity_id']);
        $this->assertSame('Cambio', $detail['exit_operation_type']);
        $this->assertSame('01t-INCOMING-CHANGE', $detail['vehicle_id']);
        $this->assertSame('ENTRA-3374', $detail['vehicle_plate']);
        $this->assertEquals(5, $detail['days_to_sale']);
        $this->assertEquals(20.0, $detail['commission_amount']);
        $this->assertEquals(20.0, $row['appraiser_speed_amount']);
    }

    public function test_snapshot_historico_de_rapidez_tolera_tipo_de_salida_ausente_o_nulo_y_no_infiere_venta_o_cambio(): void
    {
        $this->seedCommercialPenaltySnapshot();

        $snapshot = CommercialCommissionSnapshot::query()
            ->where('month', '2026-11')
            ->get()
            ->first(fn (CommercialCommissionSnapshot $candidate): bool => is_array($candidate->payload['commercials'] ?? null));

        $this->assertNotNull($snapshot);
        $payload = $snapshot->payload;
        $historicalDetail = static fn (string $suffix): array => [
            'vehicle_plate' => 'LEGACY-'.$suffix,
            'purchase_opportunity_name' => 'Compra histórica '.$suffix,
            'purchase_date' => '2026-10-01',
            'sale_opportunity_name' => 'Salida histórica '.$suffix,
            'sale_date' => '2026-10-05',
            'days_to_sale' => 4,
            'incentive_band' => '0-30 días',
            'commission_amount' => 20.0,
        ];
        $missingType = $historicalDetail('MISSING');
        $nullType = [...$historicalDetail('NULL'), 'exit_operation_type' => null];
        $saleType = [...$historicalDetail('SALE'), 'exit_operation_type' => 'Venta'];
        $changeType = [...$historicalDetail('CHANGE'), 'exit_operation_type' => 'Cambio'];
        $appraiserRow = $payload['commercials']['summary_rows'][0];
        $appraiserRow['commercial_id'] = 'HISTORICAL-APPRAISER';
        $appraiserRow['commercial_name'] = 'Tasador histórico';
        $appraiserRow['is_appraiser'] = true;
        $appraiserRow['details']['appraiser_speed'] = [$missingType, $nullType, $saleType, $changeType];
        $emptyAppraiserRow = $appraiserRow;
        $emptyAppraiserRow['commercial_id'] = 'HISTORICAL-EMPTY';
        $emptyAppraiserRow['commercial_name'] = 'Tasador sin rapidez';
        $emptyAppraiserRow['details']['appraiser_speed'] = [];
        $payload['commercials']['summary_rows'] = [$appraiserRow, $emptyAppraiserRow];
        $snapshot->update(['payload' => $payload]);

        $response = $this->withSession($this->authenticatedSession(ReportUser::ROLE_ADMIN))
            ->get('/informes/comisiones-comerciales?month=2026-11')
            ->assertOk();

        $html = $response->getContent();
        preg_match('/<table data-sortable-table="appraiser-speed-HISTORICAL-APPRAISER".*?<\/table>/s', $html, $speedMatches);
        $speedTable = $speedMatches[0] ?? '';
        $this->assertNotSame('', $speedTable);
        $this->assertSame(2, substr_count($speedTable, '<td>-</td>'));
        $this->assertStringContainsString('<td>Venta</td>', $speedTable);
        $this->assertStringContainsString('<td>Cambio</td>', $speedTable);

        preg_match('/<table data-sortable-table="appraiser-speed-HISTORICAL-EMPTY".*?<\/table>/s', $html, $emptyMatches);
        $emptyTable = $emptyMatches[0] ?? '';
        $this->assertStringContainsString('<td colspan="9">Sin compras para auditar rapidez.</td>', $emptyTable);
        $this->assertStringContainsString('836,42 EUR', $html);
        $this->assertStringContainsString('201,75 EUR', $html);
        $this->assertStringContainsString('93,66 EUR', $html);
    }

    public function test_snapshot_historico_mantiene_importes_penalizaciones_y_estructura_en_xlsx_general(): void
    {
        $this->seedCommercialPenaltySnapshot();

        $response = $this->withSession($this->authenticatedSession(ReportUser::ROLE_ADMIN))
            ->get('/informes/comisiones-comerciales/export/comisiones.xlsx?month=2026-11')
            ->assertOk();

        $zip = new ZipArchive;
        $this->assertTrue($zip->open($response->baseResponse->getFile()->getPathname()) === true);
        $workbook = (string) $zip->getFromName('xl/workbook.xml');
        $commercialSheet = (string) $zip->getFromName('xl/worksheets/sheet1.xml');
        $zip->close();

        $this->assertStringContainsString('Comerciales', $workbook);
        $this->assertStringContainsString('Pen. descuentos', $commercialSheet);
        $this->assertStringContainsString('<v>836.42</v>', $commercialSheet);
        $this->assertStringContainsString('<v>201.75</v>', $commercialSheet);
        $this->assertStringContainsString('<v>93.66</v>', $commercialSheet);
        $this->assertStringContainsString('<v>295.41</v>', $commercialSheet);
        $this->assertSame(1, substr_count($commercialSheet, '<v>836.42</v>'));
        $this->assertSame(1, substr_count($commercialSheet, '<v>93.66</v>'));
    }

    public function test_dashboard_live_de_diciembre_sigue_respondiendo_200(): void
    {
        CarbonImmutable::setTestNow('2027-01-15 12:00:00');

        try {
            $this->createCommercialUser('005-LIVE-DECEMBER', 'Comercial diciembre');
            SalesforceOpportunity::create([
                'salesforce_id' => 'LIVE-DECEMBER-SALE',
                'name' => 'Venta live diciembre',
                'owner_id' => '005-LIVE-DECEMBER',
                'owner_name' => 'Comercial diciembre',
                'owner_is_active' => true,
                'stage_name' => 'Contrato',
                'record_type_name' => 'Venta',
                'cv_signed' => true,
                'cv_signed_date' => '2026-12-10',
                'opo_for_importe_total' => 10000,
                'importe_financiado' => 0,
                'beneficio_financiacion_comercial' => 0,
                'garantia_total' => 0,
                'gestion_de_venta' => false,
            ]);

            $this->withSession($this->authenticatedSession(ReportUser::ROLE_ADMIN))
                ->get('/informes/comisiones-comerciales?month=2026-12')
                ->assertOk()
                ->assertSee('Venta live diciembre')
                ->assertSee('Comercial diciembre');
        } finally {
            CarbonImmutable::setTestNow();
        }
    }

    public function test_tasador_rapidez_distingue_cambio_entrante_salida_original_identidad_ausente_y_contradictoria(): void
    {
        config()->set('commercial_commissions.sale_management_field', 'gestion_de_venta');
        SalesforceUser::create([
            'salesforce_id' => '005-SPEED-IDENTITY',
            'name' => 'Tasador Identidad',
            'profile_name' => 'Standard User',
            'is_active' => true,
            'commission_appraiser' => true,
        ]);

        $changeWithIncoming = [
            'salesforce_id' => 'SPEED-INCOMING-SALE-PURCHASE',
            'name' => 'Cambio con vehículo entrante',
            'owner_id' => '005-SPEED-IDENTITY',
            'owner_name' => 'Tasador Identidad',
            'owner_is_active' => true,
            'stage_name' => 'Contrato',
            'record_type_name' => 'Cambio',
            'cv_signed' => true,
            'cv_signed_date' => '2026-10-01',
            'gestion_de_venta' => false,
            'vehicle_interest_id' => '01t-ORIGINAL-VEHICLE',
            'vehicle_plate' => 'ORIG-001',
            'appraised_vehicle_id' => '01t-INCOMING-VEHICLE',
            'appraised_vehicle_plate' => 'ENTR-001',
        ];
        SalesforceOpportunity::create($changeWithIncoming);
        SalesforceOpportunity::create([
            'salesforce_id' => 'SPEED-INCOMING-SALE-EXIT',
            'name' => 'Venta del vehículo entrante',
            'owner_id' => '005-OTHER-SPEED',
            'stage_name' => 'Contrato',
            'record_type_name' => 'Venta',
            'cv_signed' => true,
            'cv_signed_date' => '2026-10-11',
            'vehicle_interest_id' => '01t-INCOMING-VEHICLE',
            'vehicle_plate' => 'ENTR-001',
        ]);
        SalesforceOpportunity::create([
            'salesforce_id' => 'SPEED-INCOMING-SALE-ORIGINAL-EXIT',
            'name' => 'Venta del vehículo saliente original',
            'owner_id' => '005-OTHER-SPEED',
            'stage_name' => 'Contrato',
            'record_type_name' => 'Venta',
            'cv_signed' => true,
            'cv_signed_date' => '2026-10-05',
            'vehicle_interest_id' => '01t-ORIGINAL-VEHICLE',
            'vehicle_plate' => 'ORIG-001',
        ]);

        SalesforceOpportunity::create([
            'salesforce_id' => 'SPEED-MISSING-INCOMING-PURCHASE',
            'name' => 'Cambio sin identidad entrante',
            'owner_id' => '005-SPEED-IDENTITY',
            'owner_name' => 'Tasador Identidad',
            'owner_is_active' => true,
            'stage_name' => 'Contrato',
            'record_type_name' => 'Cambio',
            'cv_signed' => true,
            'cv_signed_date' => '2026-10-02',
            'gestion_de_venta' => false,
            'vehicle_interest_id' => '01t-MISSING-OUTGOING',
            'vehicle_plate' => 'MISS-001',
        ]);
        SalesforceOpportunity::create([
            'salesforce_id' => 'SPEED-MISSING-INCOMING-EXIT',
            'name' => 'Salida del vehículo saliente sin entrada conocida',
            'owner_id' => '005-OTHER-SPEED',
            'stage_name' => 'Contrato',
            'record_type_name' => 'Venta',
            'cv_signed' => true,
            'cv_signed_date' => '2026-10-12',
            'vehicle_interest_id' => '01t-MISSING-OUTGOING',
            'vehicle_plate' => 'MISS-001',
        ]);

        SalesforceOpportunity::create([
            'salesforce_id' => 'SPEED-CONTRADICTORY-PURCHASE',
            'name' => 'Tasación con salida contradictoria',
            'owner_id' => '005-SPEED-IDENTITY',
            'owner_name' => 'Tasador Identidad',
            'owner_is_active' => true,
            'stage_name' => 'Contrato',
            'record_type_name' => 'Tasacion',
            'cv_signed' => true,
            'cv_signed_date' => '2026-10-03',
            'gestion_de_venta' => false,
            'vehicle_interest_id' => '01t-CONTRADICTORY',
            'vehicle_plate' => 'CONT-001',
        ]);
        SalesforceOpportunity::create([
            'salesforce_id' => 'SPEED-CONTRADICTORY-EXIT',
            'name' => 'Salida con identidad contradictoria',
            'owner_id' => '005-OTHER-SPEED',
            'stage_name' => 'Contrato',
            'record_type_name' => 'Venta',
            'cv_signed' => true,
            'cv_signed_date' => '2026-10-13',
            'vehicle_interest_id' => '01t-CONTRADICTORY',
            'vehicle_plate' => 'OTHER-001',
        ]);

        $row = collect(app(CommercialCommissionDashboardService::class)->build('2026-10')['summary_rows'])
            ->firstWhere('commercial_id', '005-SPEED-IDENTITY');
        $details = collect($row['details']['appraiser_speed']);

        $this->assertNotNull($row);
        $incoming = $details->firstWhere('purchase_opportunity_id', 'SPEED-INCOMING-SALE-PURCHASE');
        $missing = $details->firstWhere('purchase_opportunity_id', 'SPEED-MISSING-INCOMING-PURCHASE');
        $contradictory = $details->firstWhere('purchase_opportunity_id', 'SPEED-CONTRADICTORY-PURCHASE');
        $this->assertSame('SPEED-INCOMING-SALE-EXIT', $incoming['sale_opportunity_id']);
        $this->assertSame('01t-INCOMING-VEHICLE', $incoming['vehicle_id']);
        $this->assertSame('ENTR-001', $incoming['vehicle_plate']);
        $this->assertNull($missing['sale_opportunity_id']);
        $this->assertSame('missing_incoming_identity', $missing['vehicle_identity_status']);
        $this->assertNull($contradictory['sale_opportunity_id']);
        $this->assertSame('CONT-001', $contradictory['vehicle_plate']);
    }

    public function test_tasador_rapidez_respeta_limites_y_no_duplica_una_salida(): void
    {
        config()->set('commercial_commissions.sale_management_field', 'gestion_de_venta');
        SalesforceUser::create([
            'salesforce_id' => '005-SPEED-BOUNDARIES',
            'name' => 'Tasador Límites',
            'profile_name' => 'Standard User',
            'is_active' => true,
            'commission_appraiser' => true,
        ]);

        $purchases = [
            ['id' => 'SPEED-29-PURCHASE', 'plate' => 'SPEED-29', 'exit' => 'SPEED-29-EXIT', 'exit_date' => '2026-10-04', 'exit_type' => 'Venta'],
            ['id' => 'SPEED-30-PURCHASE', 'plate' => 'SPEED-30', 'exit' => 'SPEED-30-EXIT', 'exit_date' => '2026-10-05', 'exit_type' => 'Cambio'],
            ['id' => 'SPEED-60-PURCHASE', 'plate' => 'SPEED-60', 'exit' => 'SPEED-60-EXIT', 'exit_date' => '2026-11-04', 'exit_type' => 'Venta'],
            ['id' => 'SPEED-61-PURCHASE', 'plate' => 'SPEED-61', 'exit' => 'SPEED-61-EXIT', 'exit_date' => '2026-11-05', 'exit_type' => 'Cambio'],
        ];

        foreach ($purchases as $purchase) {
            $purchaseData = [
                'salesforce_id' => $purchase['id'],
                'name' => $purchase['id'],
                'owner_id' => '005-SPEED-BOUNDARIES',
                'owner_name' => 'Tasador Límites',
                'owner_is_active' => true,
                'stage_name' => 'Contrato',
                'record_type_name' => $purchase['exit_type'] === 'Cambio' ? 'Cambio' : 'Tasacion',
                'cv_signed' => true,
                'cv_signed_date' => '2026-09-05',
                'gestion_de_venta' => false,
                'vehicle_plate' => $purchase['plate'],
            ];
            if ($purchase['exit_type'] === 'Cambio') {
                $purchaseData['vehicle_interest_id'] = '01t-OUTGOING-'.$purchase['plate'];
                $purchaseData['vehicle_plate'] = 'OUT-'.$purchase['plate'];
                $purchaseData['appraised_vehicle_id'] = '01t-INCOMING-'.$purchase['plate'];
                $purchaseData['appraised_vehicle_plate'] = $purchase['plate'];
            }
            SalesforceOpportunity::create($purchaseData);

            SalesforceOpportunity::create([
                'salesforce_id' => $purchase['exit'],
                'name' => $purchase['exit'],
                'owner_id' => '005-OTHER-SPEED',
                'owner_name' => 'Otro propietario',
                'owner_is_active' => true,
                'stage_name' => 'Contrato',
                'record_type_name' => $purchase['exit_type'],
                'cv_signed' => true,
                'cv_signed_date' => $purchase['exit_date'],
                'vehicle_plate' => $purchase['plate'],
            ]);
        }

        // A lost and a confirmed-deleted exit never replace a valid one.
        SalesforceOpportunity::create([
            'salesforce_id' => 'SPEED-29-LOST',
            'name' => 'Salida perdida',
            'owner_id' => '005-OTHER-SPEED',
            'stage_name' => 'Cerrada perdida',
            'record_type_name' => 'Venta',
            'cv_signed' => true,
            'cv_signed_date' => '2026-09-20',
            'vehicle_plate' => 'SPEED-29',
        ]);
        SalesforceOpportunity::create([
            'salesforce_id' => 'SPEED-30-DELETED',
            'name' => 'Salida eliminada',
            'owner_id' => '005-OTHER-SPEED',
            'stage_name' => 'Contrato',
            'record_type_name' => 'Venta',
            'cv_signed' => true,
            'cv_signed_date' => '2026-09-20',
            'vehicle_plate' => 'SPEED-30',
            'is_deleted' => true,
            'deletion_detection_source' => SalesforceOpportunity::DELETION_SOURCE_QUERY_ALL,
        ]);

        // Same physical exit, duplicated purchase row: only one incentive.
        SalesforceOpportunity::create([
            'salesforce_id' => 'SPEED-29-DUPLICATE-PURCHASE',
            'name' => 'Compra duplicada',
            'owner_id' => '005-SPEED-BOUNDARIES',
            'owner_name' => 'Tasador Límites',
            'owner_is_active' => true,
            'stage_name' => 'Contrato',
            'record_type_name' => 'Tasacion',
            'cv_signed' => true,
            'cv_signed_date' => '2026-09-06',
            'gestion_de_venta' => false,
            'vehicle_plate' => 'SPEED-29',
        ]);

        $row = collect(app(CommercialCommissionDashboardService::class)->build('2026-09')['summary_rows'])
            ->firstWhere('commercial_id', '005-SPEED-BOUNDARIES');
        $details = collect($row['details']['appraiser_speed']);

        $this->assertNotNull($row);
        $this->assertSame(5, $details->count());
        $this->assertSame(1, $details->where('sale_opportunity_id', 'SPEED-29-EXIT')->count());
        $this->assertEquals(29, $details->firstWhere('purchase_opportunity_id', 'SPEED-29-PURCHASE')['days_to_sale']);
        $this->assertEquals(30, $details->firstWhere('purchase_opportunity_id', 'SPEED-30-PURCHASE')['days_to_sale']);
        $this->assertEquals(60, $details->firstWhere('purchase_opportunity_id', 'SPEED-60-PURCHASE')['days_to_sale']);
        $this->assertEquals(61, $details->firstWhere('purchase_opportunity_id', 'SPEED-61-PURCHASE')['days_to_sale']);
        $this->assertSame('<30', $details->firstWhere('purchase_opportunity_id', 'SPEED-29-PURCHASE')['incentive_band']);
        $this->assertSame('30-60', $details->firstWhere('purchase_opportunity_id', 'SPEED-30-PURCHASE')['incentive_band']);
        $this->assertSame('30-60', $details->firstWhere('purchase_opportunity_id', 'SPEED-60-PURCHASE')['incentive_band']);
        $this->assertSame('>60', $details->firstWhere('purchase_opportunity_id', 'SPEED-61-PURCHASE')['incentive_band']);
        $this->assertEquals(40.0, $row['appraiser_speed_amount']);
    }

    public function test_tasador_desglosa_ocho_tasaciones_y_dos_cambios_sin_duplicar_la_comision(): void
    {
        $row = $this->buildAppraiserPurchaseBreakdown(8, 2, 'APPRAISER-SPLIT');

        $this->assertSame(8, $row['appraisals_count']);
        $this->assertEquals(240.0, $row['appraisals_amount']);
        $this->assertSame(2, $row['changes_count']);
        $this->assertEquals(60.0, $row['changes_amount']);
        $this->assertSame(10, $row['appraiser_purchase_count']);
        $this->assertEquals(30.0, $row['appraiser_purchase_rate']);
        $this->assertEquals(300.0, $row['purchases_amount']);
        $this->assertEquals($row['appraisals_amount'] + $row['changes_amount'], $row['purchases_amount']);
        $this->assertEquals(300.0, $row['operations_commission_amount']);
        $this->assertEquals(300.0, $row['prima_total']);
        $this->assertEquals(300.0, $row['prima_adjusted']);
        $this->assertEquals(300.0, $row['final_commission']);
    }

    #[DataProvider('appraiserPurchaseBreakdownCases')]
    public function test_tasador_mantiene_el_desglose_para_un_solo_tipo_y_el_tramo_sin_comision(
        int $appraisals,
        int $changes,
        float $expectedRate,
        float $expectedAppraisalsAmount,
        float $expectedChangesAmount,
    ): void {
        $row = $this->buildAppraiserPurchaseBreakdown($appraisals, $changes, 'APPRAISER-EDGE-'.$appraisals.'-'.$changes);

        $this->assertSame($appraisals, $row['appraisals_count']);
        $this->assertSame($changes, $row['changes_count']);
        $this->assertEquals($expectedRate, $row['appraiser_purchase_rate']);
        $this->assertEquals($expectedAppraisalsAmount, $row['appraisals_amount']);
        $this->assertEquals($expectedChangesAmount, $row['changes_amount']);
        $this->assertEquals($expectedAppraisalsAmount + $expectedChangesAmount, $row['purchases_amount']);
        $this->assertEquals($row['purchases_amount'], $row['final_commission']);
    }

    public static function appraiserPurchaseBreakdownCases(): array
    {
        return [
            'solo tasaciones' => [8, 0, 30.0, 240.0, 0.0],
            'solo cambios' => [0, 8, 30.0, 0.0, 240.0],
            'tramo cero conjunto' => [4, 3, 0.0, 0.0, 0.0],
        ];
    }

    private function buildAppraiserPurchaseBreakdown(int $appraisals, int $changes, string $userId): array
    {
        config()->set('commercial_commissions.sale_management_field', 'gestion_de_venta');

        SalesforceUser::create([
            'salesforce_id' => $userId,
            'name' => 'Tasador de prueba',
            'profile_name' => 'Standard User',
            'is_active' => true,
            'commission_appraiser' => true,
        ]);

        foreach ([
            'Tasacion' => $appraisals,
            'Cambio' => $changes,
        ] as $recordType => $count) {
            if ($count === 0) {
                continue;
            }

            foreach (range(1, $count) as $index) {
                SalesforceOpportunity::create([
                    'salesforce_id' => $userId.'-'.$recordType.'-'.$index,
                    'name' => $recordType.' de prueba '.$index,
                    'owner_id' => $userId,
                    'owner_name' => 'Tasador de prueba',
                    'owner_is_active' => true,
                    'stage_name' => 'Contrato',
                    'record_type_name' => $recordType,
                    'cv_signed' => true,
                    'cv_signed_date' => '2026-07-10',
                    'gestion_de_venta' => false,
                ]);
            }
        }

        $row = collect(app(CommercialCommissionDashboardService::class)->build('2026-07')['summary_rows'])
            ->firstWhere('commercial_id', $userId);

        $this->assertNotNull($row);

        return $row;
    }

    /** @return array<string, mixed> */
    private function financialExportDashboard(string $month, float $finalCommission): array
    {
        $segment = static function (string $segment, string $segmentLabel, string $portfolioLabel, float $commission): array {
            return [
                'summary_label' => 'Denisse',
                'original_responsible_label' => 'Cristina',
                'segment' => $segment,
                'segment_label' => $segmentLabel,
                'portfolio_label' => $portfolioLabel,
                'commission_mode' => 'standard_blocks',
                'special_responsible_percent' => 0.0,
                'operations_count' => 1,
                'amount_total' => 50000.0,
                'amount_financed' => 25000.0,
                'profitability_eligible_amount_financed' => 25000.0,
                'financed_percentage' => 50.0,
                'financial_commission_total' => 1000.0,
                'financial_discount_total' => 0.0,
                'net_commission' => 1000.0,
                'financed_incentive' => 0.001,
                'block_1_commission' => 25.0,
                'profitability_percentage' => 4.0,
                'profitability_incentive' => 0.0,
                'block_2_commission' => 0.0,
                'premium_guarantee_total' => 100.0,
                'guarantee_percentage' => 0.4,
                'guarantee_incentive' => 0.0,
                'block_3_commission' => 0.0,
                'final_commission' => $commission,
            ];
        };

        return [
            'month' => $month,
            'month_label' => 'julio 2026',
            'ready' => true,
            'issues' => [],
            'warnings' => [],
            'diagnostics' => [
                'universe_operations_count' => 2,
                'eligible_operations_count' => 2,
                'general_or_without_zone_operations_count' => 0,
                'operations_without_delegation_count' => 0,
                'unknown_financial_zone_operations_count' => 0,
                'rounding_adjustments_count' => 0,
                'financial_commission_included' => 2000.0,
                'financial_commission_excluded' => 0.0,
                'financial_discount_included' => 0.0,
                'financial_discount_excluded' => 0.0,
                'classified_vn_operations_count' => 1,
                'financed_vn_operations_count' => 1,
                'vn_not_financed_operations_count' => 0,
                'vehicle_classification_review_operations_count' => 0,
                'vehicle_classification_required' => false,
                'vehicle_classification_contract_verified' => true,
            ],
            'summary_rows' => [[
                'summary_label' => 'Denisse',
                'responsible_key' => 'denisse_aguirre',
                'responsible_email' => 'denisse.aguirre@hrmotor.com',
                'original_responsible_label' => 'Cristina',
                'commission_mode' => 'segmented',
                'operations_count' => 2,
                'amount_total' => 100000.0,
                'amount_financed' => 50000.0,
                'profitability_eligible_amount_financed' => 50000.0,
                'financed_percentage' => 50.0,
                'financial_commission_total' => 2000.0,
                'financial_discount_total' => 0.0,
                'net_commission' => 2000.0,
                'financed_incentive' => 0.001,
                'block_1_commission' => 200.0,
                'profitability_percentage' => 4.0,
                'profitability_incentive' => 0.0,
                'block_2_commission' => 0.0,
                'premium_guarantee_total' => 200.0,
                'guarantee_percentage' => 0.4,
                'guarantee_incentive' => 0.0,
                'block_3_commission' => 0.0,
                'final_commission' => $finalCommission,
            ]],
            'segment_summary_rows' => [
                $segment('vn', 'VN', 'VN financiada (transversal)', 200.0),
                $segment('vo', 'VO', 'Cristina', 121.45),
            ],
            'delegation_rows' => [],
            'detail_rows' => [
                [
                    'summary_label' => 'Denisse',
                    'responsible_email' => 'denisse.aguirre@hrmotor.com',
                    'original_responsible_label' => 'Cristina',
                    'segment' => 'vn',
                    'segment_label' => 'VN',
                    'portfolio_label' => 'VN financiada (transversal)',
                    'delegation_name' => 'Bilbao',
                    'opportunity_id' => 'FIN-SNAPSHOT-VN',
                    'opportunity_name' => 'Frozen VN operation',
                    'vehicle_classification_review' => false,
                    'financial_financing_status' => 'financed',
                    'interest_rate' => '6,99%',
                    'profitability_reason' => 'Elegible',
                    'amount_total' => 50000.0,
                    'amount_financed' => 25000.0,
                    'financial_commission' => 1000.0,
                    'financial_discount' => 0.0,
                    'premium_guarantee' => 100.0,
                ],
                [
                    'summary_label' => 'Denisse',
                    'responsible_email' => 'denisse.aguirre@hrmotor.com',
                    'original_responsible_label' => 'Cristina',
                    'segment' => 'vo',
                    'segment_label' => 'VO',
                    'portfolio_label' => 'Cristina',
                    'delegation_name' => 'Bilbao',
                    'opportunity_id' => 'FIN-SNAPSHOT-VO',
                    'opportunity_name' => 'Frozen VO operation',
                    'vehicle_classification_review' => false,
                    'financial_financing_status' => null,
                    'interest_rate' => '6,99%',
                    'profitability_reason' => 'Elegible',
                    'amount_total' => 50000.0,
                    'amount_financed' => 25000.0,
                    'financial_commission' => 1000.0,
                    'financial_discount' => 0.0,
                    'premium_guarantee' => 100.0,
                ],
            ],
        ];
    }

    private function createFinancialSnapshot(string $month, string $status, array $dashboard): CommercialCommissionClosure
    {
        $closure = CommercialCommissionClosure::query()->create([
            'month' => $month,
            'closure_scope' => CommercialCommissionClosure::SCOPE_FINANCIALS,
            'status' => $status,
            'component_statuses' => array_fill_keys(['sales', 'incentives'], true),
            'formula_version' => CommercialCommissionFormulaConfigService::VERSION,
            'data_cutoff_at' => now(),
            'snapshot_version' => 1,
        ]);
        CommercialCommissionSnapshot::query()->create([
            'closure_id' => $closure->id,
            'month' => $month,
            'version' => 1,
            'formula_version' => CommercialCommissionFormulaConfigService::VERSION,
            'data_cutoff_at' => now(),
            'payload' => ['financials' => $dashboard],
            'created_at' => now(),
        ]);

        return $closure;
    }

    private function createCertifiableContactCenterSnapshot(string $month): void
    {
        $closure = CommercialCommissionClosure::query()->create([
            'month' => $month,
            'closure_scope' => CommercialCommissionClosure::SCOPE_CONTACT_CENTER,
            'status' => CommercialCommissionClosure::STATUS_DEFINITIVE,
            'component_statuses' => array_fill_keys(['appointments', 'sales'], true),
            'formula_version' => CommercialCommissionFormulaConfigService::VERSION,
            'data_cutoff_at' => now(),
            'snapshot_version' => 1,
        ]);
        CommercialCommissionSnapshot::query()->create([
            'closure_id' => $closure->id,
            'month' => $month,
            'version' => 1,
            'formula_version' => CommercialCommissionFormulaConfigService::VERSION,
            'data_cutoff_at' => now(),
            'payload' => [
                'contact_center' => [
                    'month' => $month,
                    'plan' => 'roster_evidence',
                    'summary_rows' => [[
                        'agent_name' => 'Agente Contact Center',
                        'salesforce_user_id' => '005-CONTACT-CENTER',
                        'salesforce_created_date' => '2026-01-01T00:00:00+00:00',
                        'conversion_threshold' => 7,
                        'appointment_count' => 10,
                        'reservation_count' => 1,
                        'conversion_percent' => 10.0,
                        'conversion_passed' => true,
                        'delivery_count' => 12,
                        'deliveries_1_9' => 9,
                        'deliveries_10_20' => 3,
                        'deliveries_21_plus' => 0,
                        'delivery_incentive' => 135.0,
                        'company_delivery_target' => 1000,
                        'company_deliveries' => 1012,
                        'company_compliance_percent' => 101.2,
                        'company_bonus' => 50.0,
                        'certifiable' => true,
                        'final_total' => 10.0,
                        'observations' => 'Snapshot sintético certificado',
                    ]],
                    'responsible_contact_center' => [
                        'responsible_name' => 'Responsable Contact Center',
                        'month' => $month,
                        'company_delivery_target' => 1000,
                        'actual_deliveries' => 1012,
                        'compliance_percent' => 101.2,
                        'bracket' => '>= 100 %',
                        'base_amount' => 500.0,
                        'additional_deliveries' => 12,
                        'additional_amount' => 60.0,
                        'certifiable' => true,
                        'final_total' => 20.0,
                    ],
                ],
                'formula_settings' => ['company_delivery_target' => 1000],
            ],
            'created_at' => now(),
        ]);
    }

    private function xlsxSheetContaining(ZipArchive $zip, string $needle): string
    {
        for ($index = 1; $index <= $zip->numFiles; $index++) {
            $path = 'xl/worksheets/sheet'.$index.'.xml';
            if ($zip->locateName($path) === false) {
                continue;
            }

            $sheet = (string) $zip->getFromName($path);
            if (str_contains($sheet, $needle)) {
                return $sheet;
            }
        }

        $this->fail('No se encontró una hoja XLSX que contenga: '.$needle);
    }

    private function authenticatedSession(string $role): array
    {
        $this->reportUserSequence++;
        $user = ReportUser::query()->create([
            'name' => 'Test '.$role,
            'email' => $role.'-'.$this->reportUserSequence.'@example.test',
            'password' => Hash::make('dashboard-test-password'),
            'role' => $role,
            'area_zone' => $role === ReportUser::ROLE_AREA_MANAGER ? 'north' : null,
            'is_active' => true,
        ]);

        return [
            'informes_authenticated' => true,
            'report_user_id' => $user->id,
            'report_user_role' => $user->role,
            'report_user_email' => $user->email,
        ];
    }

    private function seedCommercialPenaltySnapshot(): void
    {
        $closure = CommercialCommissionClosure::query()->create([
            'month' => '2026-11',
            'closure_scope' => CommercialCommissionClosure::SCOPE_COMMERCIALS,
            'status' => CommercialCommissionClosure::STATUS_DEFINITIVE,
            'component_statuses' => [
                'sales' => true,
                'purchases' => true,
                'cancellations' => true,
                'reviews' => true,
                'adjustments' => true,
            ],
            'issues' => [],
            'data_cutoff_at' => now(),
            'formula_version' => 'penalty-presentation-test',
            'snapshot_version' => 1,
        ]);

        CommercialCommissionSnapshot::query()->create([
            'closure_id' => $closure->id,
            'month' => '2026-11',
            'version' => 1,
            'formula_version' => 'penalty-presentation-test',
            'data_cutoff_at' => now(),
            'created_at' => now(),
            'payload' => [
                'commercials' => [
                    'ready' => true,
                    'month' => '2026-11',
                    'month_label' => 'noviembre 2026',
                    'issues' => [],
                    'warnings' => [],
                    'diagnostics' => [
                        'opportunities_total' => 11,
                        'reviews_count' => 0,
                        'sales_count' => 11,
                        'purchases_count' => 0,
                        'operations_count' => 11,
                        'shared_sales_count' => 0,
                        'stock_150_count' => 1,
                        'commercials_count' => 1,
                        'sale_management_filter_applied' => true,
                    ],
                    'summary_rows' => [[
                        'commercial_id' => '005Qx00000Je77vIAB',
                        'commercial_name' => 'José Luis Mejías',
                        'commission_mode' => 'Comercial',
                        'deliveries_count' => 11,
                        'operations_count' => 11,
                        'sales_count' => 11,
                        'sales_amount' => 660.0,
                        'appraisals_count' => 0,
                        'appraisals_amount' => 0.0,
                        'changes_count' => 0,
                        'changes_amount' => 0.0,
                        'purchases_amount' => 0.0,
                        'shared_amount' => 0.0,
                        'discount_total' => 4035.0,
                        'discount_penalty_amount' => 201.75,
                        'stock_150_amount' => 10.0,
                        'bonus_15_amount' => 0.0,
                        'prima_total' => 468.25,
                        'delivery_bracket_label' => '100%',
                        'delivery_bracket_percent' => 100.0,
                        'prima_adjusted' => 468.25,
                        'guarantee_total' => 0.0,
                        'guarantee_penalty' => 46.83,
                        'reviews_count' => 0,
                        'reviews_percentage' => 0.0,
                        'reviews_penalty' => 0.0,
                        'financed_amount' => 0.0,
                        'total_vehicle_amount' => 100000.0,
                        'financing_percentage' => 0.0,
                        'financing_penalty' => 46.83,
                        'financing_cancellation_penalty_amount' => 0.0,
                        'total_penalties' => 93.66,
                        'prima_after_penalties' => 374.59,
                        'financing_product_amount' => 461.83,
                        'guarantee_product_amount' => 0.0,
                        'final_commission' => 836.42,
                        'details' => [
                            'deliveries' => [],
                            'purchases' => [],
                            'shared' => [],
                            'stock_150' => [],
                            'reviews' => [],
                            'financing_cancellations' => [],
                        ],
                    ]],
                    'delegation_rows' => [],
                ],
            ],
        ]);

        $contactCenterClosure = CommercialCommissionClosure::query()->create([
            'month' => '2026-11',
            'closure_scope' => CommercialCommissionClosure::SCOPE_CONTACT_CENTER,
            'status' => CommercialCommissionClosure::STATUS_DEFINITIVE,
            'snapshot_version' => 1,
            'formula_version' => 'penalty-presentation-contact-center-test',
            'data_cutoff_at' => now(),
        ]);
        CommercialCommissionSnapshot::query()->create([
            'closure_id' => $contactCenterClosure->id,
            'month' => '2026-11',
            'version' => 1,
            'formula_version' => 'penalty-presentation-contact-center-test',
            'data_cutoff_at' => now(),
            'created_at' => now(),
            'payload' => [
                'formula_settings' => ['company_delivery_target' => 1000],
                'contact_center' => [
                    'ready' => true,
                    'plan' => 'roster_evidence',
                    'summary_rows' => [[
                        'agent_name' => 'Agente Contact Center de prueba',
                        'salesforce_user_id' => '005-CC-PENALTY',
                        'salesforce_created_date' => '2026-01-01',
                        'conversion_threshold' => 7,
                        'appointment_count' => 0,
                        'reservation_count' => 0,
                        'conversion_percent' => 0.0,
                        'conversion_passed' => false,
                        'delivery_count' => 0,
                        'deliveries_1_9' => 0,
                        'deliveries_10_20' => 0,
                        'deliveries_21_plus' => 0,
                        'delivery_incentive' => 0.0,
                        'company_delivery_target' => 1000,
                        'company_deliveries' => 0,
                        'company_compliance_percent' => 0.0,
                        'company_bonus' => 0.0,
                        'certifiable' => true,
                        'observations' => 'Fixture de exportación',
                        'final_total' => 0.0,
                    ]],
                    'responsible_contact_center' => [
                        'responsible_name' => 'Responsable Contact Center de prueba',
                        'month' => '2026-11',
                        'company_delivery_target' => 1000,
                        'actual_deliveries' => 0,
                        'compliance_percent' => 0.0,
                        'bracket' => '< 100 %',
                        'additional_deliveries' => 0,
                        'base_amount' => 0.0,
                        'additional_amount' => 0.0,
                        'certifiable' => true,
                        'final_total' => 0.0,
                    ],
                ],
            ],
        ]);
    }

    private function bindDashboardForTechnicalNoticeVisibilityTest(): void
    {
        $payload = app(CommercialCommissionDashboardService::class)->build(
            '2026-06',
            includeSummaryRows: true,
            includeDelegationRows: true,
            includeDetails: true,
        );
        $payload['ready'] = false;
        $payload['delegation_global_issues'] = ['GLOBAL-TECHNICAL-ISSUE'];

        $dashboard = Mockery::mock(CommercialCommissionDashboardService::class);
        $dashboard->shouldReceive('build')->withAnyArgs()->andReturn($payload);
        $this->app->instance(CommercialCommissionDashboardService::class, $dashboard);

        $closure = Mockery::mock(CommercialCommissionClosureService::class);
        $closure->shouldReceive('availableScopes')->withAnyArgs()->andReturn(['commercials']);
        $closure->shouldReceive('status')->withAnyArgs()->andReturn([
            'status' => CommercialCommissionClosure::STATUS_PENDING_APPROVAL,
            'is_prepared' => true,
            'approved_by' => null,
            'approved_at' => null,
        ]);
        $closure->shouldReceive('candidateOrDefinitiveSnapshot')->withAnyArgs()->andReturn(null);
        $closure->shouldReceive('managementOverview')->withAnyArgs()->andReturn([[
            'scope' => CommercialCommissionClosure::SCOPE_COMMERCIALS,
            'label' => 'Comerciales',
            'month' => '2026-06',
            'final_total' => 123.45,
            'can_approve' => true,
            'formula_compatible' => true,
            'status' => [
                'status' => CommercialCommissionClosure::STATUS_PENDING_APPROVAL,
                'is_prepared' => true,
                'approved_by' => null,
                'approved_at' => null,
            ],
            'alerts' => [],
        ]]);
        $this->app->instance(CommercialCommissionClosureService::class, $closure);
    }

    private function createCommercialUser(string $id, string $name, bool $isActive = true, string $profile = 'Compra/Venta'): void
    {
        SalesforceUser::create([
            'salesforce_id' => $id,
            'name' => $name,
            'profile_name' => $profile,
            'is_active' => $isActive,
        ]);
    }

    private function seedAreaManagerDirectorScenario(string $month): void
    {
        $assignments = collect([
            ['label' => 'Malaga', 'manager_key' => 'david-baeza'],
            ['label' => 'Bilbao', 'manager_key' => 'kosta-plamenov'],
            ['label' => 'Pamplona', 'manager_key' => 'kosta-plamenov'],
            ['label' => 'Alicante', 'manager_key' => 'nicolas-fernandez'],
            ['label' => 'Paterna', 'manager_key' => 'nicolas-fernandez'],
            ['label' => 'Elche', 'manager_key' => 'nicolas-fernandez'],
            ['label' => 'Badalona', 'manager_key' => 'luis-lopez'],
            ['label' => 'Girona', 'manager_key' => 'luis-lopez'],
            ['label' => 'Lleida', 'manager_key' => 'luis-lopez'],
            ['label' => 'Manresa', 'manager_key' => 'luis-lopez'],
        ])->mapWithKeys(fn (array $assignment): array => [
            str($assignment['label'])->slug()->toString() => [
                ...$assignment,
                'active' => true,
                'objectives' => ['deliveries' => 1, 'benefit' => 0, 'guarantee' => 0, 'purchases' => 0],
            ],
        ])->all();

        app(CommercialCommissionFormulaConfigService::class)->saveForMonth($month, [
            'area_manager' => [
                'kpi_bases' => ['deliveries' => 1000, 'benefit' => 0, 'guarantee' => 0, 'purchases' => 0],
                'zone_keys' => [['min_percent' => 0, 'multiplier' => 1.0]],
                'assignments' => $assignments,
            ],
        ]);

        foreach (array_values($assignments) as $index => $assignment) {
            SalesforceOpportunity::query()->create([
                'salesforce_id' => 'AM-DIRECTOR-'.str_pad((string) ($index + 1), 2, '0', STR_PAD_LEFT),
                'name' => 'Entrega '.$assignment['label'],
                'owner_id' => '005-AM-DIRECTOR-'.$index,
                'owner_name' => 'Comercial '.$assignment['label'],
                'owner_is_active' => true,
                'owner_delegation' => $assignment['label'],
                'delivery_store' => $assignment['label'],
                'stage_name' => 'Contrato',
                'record_type_name' => 'Venta',
                'cv_signed' => true,
                'cv_signed_date' => $month.'-15',
                'beneficio_financiacion_comercial' => 0,
                'garantia_total' => 0,
            ]);
        }
    }
}
