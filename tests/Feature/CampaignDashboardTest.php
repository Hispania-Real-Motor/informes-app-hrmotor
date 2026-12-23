<?php

namespace Tests\Feature;

use App\Models\CampaignAttribution;
use App\Models\CampaignPlatformDailyMetric;
use App\Models\ReportUser;
use App\Models\SalesforceInterest;
use App\Models\SalesforceLead;
use App\Models\SalesforceOpportunity;
use App\Services\Campaigns\CampaignAttributionBuilderService;
use App\Services\Campaigns\CampaignBusinessScope;
use App\Services\Campaigns\CampaignCurrentStatusService;
use App\Services\Campaigns\CampaignDashboardDatasetService;
use App\Services\Campaigns\CampaignPublicationReadiness;
use App\Services\Campaigns\CampaignSaleAmountResolver;
use App\Services\Campaigns\GoogleAdsClient;
use App\Services\Campaigns\GoogleCampaignSyncService;
use App\Services\Salesforce\InterestGenerationReader;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Tests\Concerns\ProvidesRot4CampaignContext;
use Tests\Support\InterestGenerationFixture;
use Tests\TestCase;

class CampaignDashboardTest extends TestCase
{
    use ProvidesRot4CampaignContext;
    use RefreshDatabase;

    private int $reportUserSequence = 0;

    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();
        $this->setUpRot4CampaignContext();
        $this->withSession($this->authenticatedSession(ReportUser::ROLE_ADMIN));
    }

    public function test_omitted_dashboard_dates_end_on_the_last_complete_madrid_day(): void
    {
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-15 12:00:00', 'Europe/Madrid'));

        try {
            $method = (new \ReflectionClass(CampaignDashboardDatasetService::class))->getMethod('period');
            $period = $method->invoke(app(CampaignDashboardDatasetService::class), [
                'start_date' => '',
                'end_date' => '',
            ]);

            $this->assertSame('2026-11-14', $period['start']);
            $this->assertSame('2026-12-14', $period['end']);
        } finally {
            CarbonImmutable::setTestNow();
        }
    }

    public function test_dashboard_campanas_muestra_menu_y_endpoints(): void
    {
        $this->get('/informes/campanas')
            ->assertOk()
            ->assertSee('window.reportUserCanExport = true', false)
            ->assertSee('campaignCharts', false);

        $this->get('/informes/leads')
            ->assertOk()
            ->assertSee('/informes/campanas', false);
    }

    public function test_business_scope_uses_exact_provider_accounts_and_isolates_equal_campaign_ids(): void
    {
        $campaign = 'same-campaign-id';
        $this->platformRun('meta', '2026-04-30 22:00:00', '2026-06-01 00:00:00', accountIds: ['3255621857981389']);

        CampaignPlatformDailyMetric::query()->create($this->metricRow([
            'account_id' => '404401023373564',
            'campaign_id' => $campaign,
            'campaign_name' => 'Misma campaña HR Motor',
            'spend' => 100,
            'impressions' => 1000,
            'clicks' => 100,
        ]));
        CampaignPlatformDailyMetric::query()->create($this->metricRow([
            'account_id' => '3255621857981389',
            'campaign_id' => $campaign,
            'campaign_name' => 'Misma campaña New Cars',
            'spend' => 40,
            'impressions' => 800,
            'clicks' => 80,
        ]));

        DB::table('campaign_lead_attributions')->insert($this->attributionRow([
            'interest_id' => '00Q-new-cars-scope',
            'account_id' => '3255621857981389',
            'campaign_id' => $campaign,
            'campaign_name' => 'Misma campaña New Cars',
        ]));
        DB::table('campaign_lead_attributions')->insert($this->attributionRow([
            'interest_id' => '00Q-hr-motor-scope',
            'account_id' => '404401023373564',
            'campaign_id' => $campaign,
            'campaign_name' => 'Misma campaña HR Motor',
        ]));

        $response = $this->getJson('/informes/campanas/data/summary?start_date=2026-05-01&end_date=2026-05-31&campaign_status=&business_scope=hr_new_cars')
            ->assertOk()
            ->assertJsonPath('business_scope', 'hr_new_cars')
            ->json();

        $this->assertSame(40.0, (float) $response['kpis']['spend']);
        $this->assertSame(1, $response['kpis']['leads_salesforce']);
        $this->assertNull($response['kpis']['opportunities']);
        $this->assertCount(1, $response['campaigns']);
        $this->assertSame('3255621857981389', $response['campaigns'][0]['account_id']);
        $this->assertSame($campaign, $response['campaigns'][0]['campaign_id']);
    }

    public function test_advertising_campaign_with_spend_and_no_commercial_results_remains_visible(): void
    {
        $this->platformRun('meta', '2026-04-30 22:00:00', '2026-06-01 00:00:00');
        CampaignPlatformDailyMetric::query()->create($this->metricRow([
            'campaign_id' => 'paid-without-results',
            'campaign_name' => 'Campaña con inversión sin resultados',
            'spend' => 500,
            'impressions' => 5000,
            'clicks' => 250,
        ]));

        $summary = $this->getJson('/informes/campanas/data/summary?'.$this->campaignQuery().'&campaign_status=')
            ->assertOk()
            ->json();

        $campaign = collect($summary['campaigns'])->firstWhere('campaign_id', 'paid-without-results');
        $this->assertNotNull($campaign);
        $this->assertSame(500.0, (float) $campaign['spend']);
        $this->assertSame(5000, (int) $campaign['impressions']);
        $this->assertSame(250, (int) $campaign['clicks']);
        $this->assertSame(0, $campaign['opportunities']);
        $this->assertSame(0, $campaign['sales']);
        $this->assertSame(0, $campaign['purchases']);
    }

    public function test_missing_campaign_status_means_all_and_explicit_status_filters_remain_narrow(): void
    {
        $this->platformRun('meta', '2026-04-30 22:00:00', '2026-06-01 00:00:00');
        CampaignPlatformDailyMetric::query()->create($this->metricRow([
            'campaign_id' => 'active-campaign',
            'campaign_name' => 'Campaña activa',
            'campaign_status' => 'ENABLED',
            'campaign_effective_status' => 'ACTIVE',
            'spend' => 10,
        ]));
        CampaignPlatformDailyMetric::query()->create($this->metricRow([
            'campaign_id' => 'inactive-campaign',
            'campaign_name' => 'Campaña inactiva',
            'campaign_status' => 'PAUSED',
            'campaign_effective_status' => 'PAUSED',
            'spend' => 20,
        ]));

        $all = $this->getJson('/informes/campanas/data/summary?'.$this->campaignQuery())
            ->assertOk()
            ->json('campaigns');
        $this->assertEqualsCanonicalizing(['active-campaign', 'inactive-campaign'], array_column($all, 'campaign_id'));

        $active = $this->getJson('/informes/campanas/data/summary?'.$this->campaignQuery().'&campaign_status=active')
            ->assertOk()
            ->json('campaigns');
        $this->assertSame(['active-campaign'], array_column($active, 'campaign_id'));
    }

    public function test_business_scope_rejects_an_account_from_another_business(): void
    {
        $this->getJson('/informes/campanas/data/summary?start_date=2026-05-01&end_date=2026-05-31&campaign_status=&business_scope=hr_new_cars&platform=meta&account_id=404401023373564')
            ->assertUnprocessable();
    }

    public function test_consolidated_scope_recomputes_acquisition_ratios_from_aggregate_numerators(): void
    {
        $this->platformRun('meta', '2026-04-30 22:00:00', '2026-06-01 00:00:00', accountIds: ['404401023373564', '3255621857981389', '3623386994636303']);
        foreach ([
            ['account_id' => '404401023373564', 'spend' => 10, 'impressions' => 100, 'clicks' => 10, 'interest_id' => '00Q-consolidated-motor'],
            ['account_id' => '3255621857981389', 'spend' => 20, 'impressions' => 200, 'clicks' => 20, 'interest_id' => '00Q-consolidated-new-cars'],
        ] as $fixture) {
            CampaignPlatformDailyMetric::query()->create($this->metricRow([
                'account_id' => $fixture['account_id'],
                'campaign_id' => 'consolidated-campaign',
                'spend' => $fixture['spend'],
                'impressions' => $fixture['impressions'],
                'clicks' => $fixture['clicks'],
            ]));
            DB::table('campaign_lead_attributions')->insert($this->attributionRow([
                'interest_id' => $fixture['interest_id'],
                'account_id' => $fixture['account_id'],
                'campaign_id' => 'consolidated-campaign',
                'campaign_name' => 'Consolidated campaign',
            ]));
        }
        // The consolidated scope requires auditable coverage for every configured
        // account, even when one account has no investment in the period.
        CampaignPlatformDailyMetric::query()->create($this->metricRow([
            'account_id' => '3623386994636303',
            'campaign_id' => 'consolidated-coverage-only',
            'spend' => 0,
            'impressions' => 0,
            'clicks' => 0,
        ]));

        $summary = $this->getJson('/informes/campanas/data/summary?start_date=2026-05-01&end_date=2026-05-31&campaign_status=&business_scope=consolidated')
            ->assertOk()
            ->json();

        $this->assertSame(30.0, (float) $summary['kpis']['spend']);
        $this->assertSame(300, $summary['kpis']['impressions']);
        $this->assertSame(30, $summary['kpis']['clicks']);
        $this->assertSame(2, $summary['kpis']['leads_salesforce']);
        $this->assertEqualsWithDelta(0.1, (float) $summary['kpis']['ctr'], 0.0001);
        $this->assertEqualsWithDelta(1.0, (float) $summary['kpis']['cpc'], 0.0001);
        $this->assertEqualsWithDelta(15.0, (float) $summary['kpis']['cost_per_lead'], 0.0001);
        $this->assertNull($summary['kpis']['opportunities']);
    }

    public function test_omitted_business_scope_is_hr_motor_and_only_explicit_consolidated_merges_all_businesses(): void
    {
        $this->platformRun('meta', '2026-04-30 22:00:00', '2026-06-01 00:00:00', accountIds: ['404401023373564', '3255621857981389', '3623386994636303']);
        foreach ([
            ['account_id' => '404401023373564', 'campaign_id' => 'scope-hr', 'spend' => 10],
            ['account_id' => '3255621857981389', 'campaign_id' => 'scope-new-cars', 'spend' => 20],
            ['account_id' => '3623386994636303', 'campaign_id' => 'scope-renting', 'spend' => 30],
        ] as $fixture) {
            CampaignPlatformDailyMetric::query()->create($this->metricRow($fixture));
        }

        $default = $this->getJson('/informes/campanas/data/summary?start_date=2026-05-01&end_date=2026-05-31&campaign_status=')
            ->assertOk()
            ->json();
        $this->assertSame('hr_motor', $default['business_scope']);
        $this->assertSame(10.0, (float) $default['kpis']['spend']);
        $this->assertSame(['scope-hr'], array_column($default['campaigns'], 'campaign_id'));

        $consolidated = $this->getJson('/informes/campanas/data/summary?start_date=2026-05-01&end_date=2026-05-31&campaign_status=&business_scope=consolidated')
            ->assertOk()
            ->json();
        $this->assertSame(60.0, (float) $consolidated['kpis']['spend']);
        $this->assertEqualsCanonicalizing(['scope-hr', 'scope-new-cars', 'scope-renting'], array_column($consolidated['campaigns'], 'campaign_id'));
    }

    public function test_dashboard_allows_excluded_names_only_for_verified_renting_account(): void
    {
        $rentingAccount = '3623386994636303';
        $motorAccount = '404401023373564';
        $this->platformRun('meta', '2026-04-30 22:00:00', '2026-06-01 00:00:00', accountIds: [$rentingAccount, $motorAccount, '3255621857981389']);

        foreach ([
            ['account_id' => $rentingAccount, 'campaign_id' => 'renting-hrrenting', 'campaign_name' => 'hrrenting'],
            ['account_id' => $rentingAccount, 'campaign_id' => 'renting-ren2click', 'campaign_name' => 'ren2click'],
            ['account_id' => $motorAccount, 'campaign_id' => 'motor-hrrenting', 'campaign_name' => 'hrrenting'],
            ['account_id' => $motorAccount, 'campaign_id' => 'motor-ren2click', 'campaign_name' => 'ren2click'],
            ['account_id' => 'unknown-account', 'campaign_id' => 'unknown-hrrenting', 'campaign_name' => 'hrrenting'],
        ] as $fixture) {
            CampaignPlatformDailyMetric::query()->create($this->metricRow([
                'account_id' => $fixture['account_id'],
                'campaign_id' => $fixture['campaign_id'],
                'campaign_name' => $fixture['campaign_name'],
                'spend' => 10,
                'impressions' => 100,
                'clicks' => 10,
            ]));
        }

        $renting = $this->getJson('/informes/campanas/data/summary?'.$this->campaignQuery().'&business_scope=hr_renting')
            ->assertOk()
            ->json();
        $this->assertEqualsCanonicalizing(['hrrenting', 'ren2click'], array_column($renting['campaigns'], 'campaign_name'));
        $this->assertSame([$rentingAccount, $rentingAccount], array_column($renting['campaigns'], 'account_id'));

        $motor = $this->getJson('/informes/campanas/data/summary?'.$this->campaignQuery().'&business_scope=hr_motor')
            ->assertOk()
            ->json();
        $this->assertNotContains('motor-hrrenting', array_column($motor['campaigns'], 'campaign_id'));
        $this->assertNotContains('motor-ren2click', array_column($motor['campaigns'], 'campaign_id'));

        $consolidated = $this->getJson('/informes/campanas/data/summary?'.$this->campaignQuery().'&business_scope=consolidated')
            ->assertOk()
            ->json();
        $this->assertNotContains('unknown-account', array_column($consolidated['campaigns'], 'account_id'));
    }

    public function test_noncommercial_business_scope_hides_commercial_metrics_from_payload_charts_rankings_and_csv(): void
    {
        $this->platformRun('meta', '2026-04-30 22:00:00', '2026-06-01 00:00:00', accountIds: ['3255621857981389']);
        CampaignPlatformDailyMetric::query()->create($this->metricRow([
            'account_id' => '3255621857981389',
            'campaign_id' => 'new-cars-commercial',
            'campaign_name' => 'New Cars acquisition',
            'spend' => 40,
            'impressions' => 400,
            'clicks' => 40,
        ]));
        DB::table('campaign_lead_attributions')->insert($this->attributionRow([
            'account_id' => '3255621857981389',
            'interest_id' => '00Q-new-cars-commercial',
            'campaign_id' => 'new-cars-commercial',
            'campaign_name' => 'New Cars acquisition',
            'has_opportunity' => true,
            'has_reservation' => true,
            'has_sale' => true,
            'has_purchase' => true,
        ]));

        $query = $this->campaignQuery().'&campaign_status=&business_scope=hr_new_cars';
        $summary = $this->getJson('/informes/campanas/data/summary?'.$query)->assertOk()->json();
        $this->assertSame(40.0, (float) $summary['kpis']['spend']);
        foreach (['opportunities', 'reservations', 'sales', 'purchases', 'result_count'] as $metric) {
            $this->assertNull($summary['kpis'][$metric], $metric);
        }
        $this->assertSame(['Impresiones', 'Clicks', 'Intereses Salesforce'], array_column($summary['charts']['funnel'], 'label'));
        $this->assertArrayNotHasKey('top_sales', $summary['rankings']);
        $this->assertArrayNotHasKey('top_opportunities', $summary['rankings']);
        $this->assertNull($summary['charts']['platforms'][0]['sales']);
        $this->assertNull($summary['charts']['platforms'][0]['opportunities']);

        $item = $this->getJson('/informes/campanas/data/campaigns?'.$query)
            ->assertOk()
            ->json('items.0');
        foreach (['opportunities', 'reservations', 'sales', 'purchases', 'cost_per_sale', 'cost_per_purchase'] as $metric) {
            $this->assertNull($item[$metric], $metric);
        }

        $csv = $this->get('/informes/campanas/export/campaigns.csv?'.$query)->assertOk()->streamedContent();
        $csvRows = array_map('str_getcsv', array_filter(explode("\n", trim($csv))));
        $header = array_shift($csvRows);
        $row = array_combine($header, $csvRows[0]);
        $this->assertSame('HR New Cars', $row['Ambito de negocio']);
        $this->assertSame('', $row['Oportunidades']);
        $this->assertSame('', $row['Ventas']);
        $this->assertSame('', $row['Compras contratos firmados']);
    }

    public function test_consolidated_rows_and_csv_retain_business_derived_from_platform_and_account(): void
    {
        foreach ([
            ['account_id' => '404401023373564', 'campaign_name' => 'Shared HR Motor', 'spend' => 10],
            ['account_id' => '3255621857981389', 'campaign_name' => 'Shared New Cars', 'spend' => 20],
            ['account_id' => '3623386994636303', 'campaign_name' => 'Shared Renting', 'spend' => 30],
        ] as $fixture) {
            CampaignPlatformDailyMetric::query()->create($this->metricRow([
                'campaign_id' => 'shared-campaign-id',
                ...$fixture,
            ]));
        }

        $query = $this->campaignQuery().'&campaign_status=&business_scope=consolidated';
        $items = $this->getJson('/informes/campanas/data/campaigns?'.$query)
            ->assertOk()
            ->json('items');
        $labels = collect($items)->mapWithKeys(fn (array $row): array => [$row['account_id'] => $row['business_scope_label']])->all();
        ksort($labels);
        $this->assertSame([
            '404401023373564' => 'HR Motor',
            '3255621857981389' => 'HR New Cars',
            '3623386994636303' => 'HR Renting',
        ], $labels);

        $csv = $this->get('/informes/campanas/export/campaigns.csv?'.$query)->assertOk()->streamedContent();
        $csvRows = array_map('str_getcsv', array_filter(explode("\n", trim($csv))));
        $header = array_shift($csvRows);
        $scopeIndex = array_search('Ambito de negocio', $header, true);
        $accountIndex = array_search('Cuenta', $header, true);
        $exported = collect($csvRows)->mapWithKeys(fn (array $row): array => [$row[$accountIndex] => $row[$scopeIndex]])->all();
        ksort($exported);
        $this->assertSame($labels, $exported);
    }

    public function test_platform_availability_requires_rows_for_the_requested_ad_account(): void
    {
        CampaignPlatformDailyMetric::query()->create($this->metricRow([
            'metric_date' => '2026-05-10',
            'spend' => 50,
        ]));
        $this->platformRun('meta', '2026-04-30 22:00:00', '2026-06-01 00:00:00');

        $summary = $this->getJson('/informes/campanas/data/summary?'.$this->campaignQuery().'&business_scope=hr_new_cars')
            ->assertOk()
            ->json();
        $this->assertSame('blocked', $summary['availability']['platforms']['meta']['status']);
        $this->assertStringContainsString('3255621857981389', $summary['availability']['platforms']['meta']['reason']);
    }

    public function test_platform_availability_does_not_certify_an_account_from_a_run_for_another_account(): void
    {
        $this->disableInterestPublication();
        CampaignPlatformDailyMetric::query()->create($this->metricRow([
            'metric_date' => '2026-05-10',
            'account_id' => '404401023373564',
            'spend' => 50,
        ]));
        DB::table('report_sync_runs')->insert([
            'dataset' => 'campaign_platform_daily_metrics',
            'source' => 'meta',
            'status' => 'completed',
            'period_start_at' => '2026-04-30 22:00:00',
            'period_end_at' => '2026-06-01 00:00:00',
            'source_cutoff_at' => '2026-06-01 01:00:00',
            'started_at' => '2026-06-01 01:00:00',
            'completed_at' => '2026-06-01 01:01:00',
            'timezone' => 'Europe/Madrid',
            'stats' => json_encode([
                'account_ids' => ['3255621857981389'],
                'range_start' => '2026-05-01',
                'range_end_exclusive' => '2026-06-01',
            ]),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $summary = $this->getJson('/informes/campanas/data/summary?'.$this->campaignQuery())
            ->assertOk()
            ->json();

        $this->assertSame('blocked', $summary['availability']['platforms']['meta']['status']);
        $this->assertStringContainsString('relación auditable de cuentas', $summary['availability']['platforms']['meta']['reason']);
        $this->assertSame([], $summary['campaigns']);
    }

    public function test_closed_snapshot_without_the_requested_account_is_blocked_without_reopening_history(): void
    {
        CampaignPlatformDailyMetric::query()->create($this->metricRow([
            'metric_date' => '2026-09-15',
            'spend' => 75,
        ]));
        $this->postJson('/informes/campanas/investment-closure', ['month' => '2026-09-01'])->assertOk();

        $summary = $this->getJson('/informes/campanas/data/summary?start_date=2026-09-01&end_date=2026-09-30&campaign_status=&business_scope=hr_new_cars')
            ->assertOk()
            ->json();
        $this->assertSame('blocked', $summary['availability']['platforms']['meta']['status']);
        $this->assertSame('closure_snapshot', $summary['availability']['platforms']['meta']['evidence']);
        $this->assertStringContainsString('snapshot certificado', $summary['availability']['platforms']['meta']['reason']);
        $this->assertSame([], $summary['campaigns']);
    }

    public function test_closed_snapshot_coverage_is_required_per_month_and_account(): void
    {
        CampaignPlatformDailyMetric::query()->create($this->metricRow([
            'metric_date' => '2026-10-15',
            'account_id' => '404401023373564',
            'campaign_id' => 'october-hr-motor-only',
            'spend' => 10,
        ]));
        $this->postJson('/informes/campanas/investment-closure', ['month' => '2026-10-01'])->assertOk();

        foreach ([
            ['account_id' => '404401023373564', 'campaign_id' => 'november-hr-motor'],
            ['account_id' => '3255621857981389', 'campaign_id' => 'november-new-cars'],
        ] as $fixture) {
            CampaignPlatformDailyMetric::query()->create($this->metricRow([
                'metric_date' => '2026-11-15',
                ...$fixture,
                'spend' => 20,
            ]));
        }
        $this->postJson('/informes/campanas/investment-closure', ['month' => '2026-11-01'])->assertOk();

        $octoberSnapshot = DB::table('campaign_investment_closure_snapshots as s')
            ->join('campaign_investment_closures as c', 'c.id', '=', 's.closure_id')
            ->where('c.month', '2026-10-01')
            ->value('s.economic_rows');
        $summary = $this->getJson('/informes/campanas/data/summary?start_date=2026-10-01&end_date=2026-11-30&campaign_status=&business_scope=consolidated')
            ->assertOk()
            ->json();

        $this->assertSame('partial', $summary['availability']['platforms']['meta']['status']);
        $this->assertStringContainsString('3623386994636303', $summary['availability']['platforms']['meta']['reason']);
        $this->assertEqualsCanonicalizing(['404401023373564', '3255621857981389'], $summary['availability']['platforms']['meta']['available_accounts']);
        $this->assertSame(['404401023373564'], $summary['availability']['platforms']['meta']['available_accounts_by_month']['2026-10-01']);
        $this->assertEqualsCanonicalizing(['404401023373564', '3255621857981389'], $summary['availability']['platforms']['meta']['available_accounts_by_month']['2026-11-01']);
        $this->assertEqualsCanonicalizing(['october-hr-motor-only', 'november-hr-motor', 'november-new-cars'], array_column($summary['campaigns'], 'campaign_id'));
        $this->assertSame($octoberSnapshot, DB::table('campaign_investment_closure_snapshots as s')
            ->join('campaign_investment_closures as c', 'c.id', '=', 's.closure_id')
            ->where('c.month', '2026-10-01')
            ->value('s.economic_rows'));
    }

    public function test_campaign_exports_sanitize_formula_values_in_official_csv(): void
    {
        CampaignPlatformDailyMetric::query()->create($this->metricRow([
            'campaign_id' => 'formula-campaign',
            'campaign_name' => '=HYPERLINK("https://example.test","unsafe")',
            'spend' => 10,
        ]));

        $csv = $this->get('/informes/campanas/export/campaigns.csv?'.$this->campaignQuery().'&campaign_status=')
            ->assertOk()
            ->streamedContent();

        $rows = array_map('str_getcsv', array_filter(explode("\n", trim($csv))));
        $header = array_shift($rows);
        $campaignNameColumn = array_search('Campaign name', $header, true);

        $this->assertNotFalse($campaignNameColumn);
        $this->assertSame(
            "'=HYPERLINK(\"https://example.test\",\"unsafe\")",
            $rows[0][$campaignNameColumn],
        );
    }

    public function test_platform_metrics_remain_available_without_a_published_interest_generation(): void
    {
        DB::table('salesforce_interest_publication')->where('id', 1)->update([
            'generation_id' => null,
            'watermark_at' => null,
        ]);
        app()->forgetInstance(InterestGenerationReader::class);
        CampaignPlatformDailyMetric::query()->create($this->metricRow([
            'platform' => 'meta',
            'spend' => 120,
            'impressions' => 4000,
            'clicks' => 80,
            'platform_leads' => 6,
        ]));
        DB::table('report_sync_runs')->insert([
            'dataset' => 'campaign_platform_daily_metrics',
            'source' => 'meta',
            'status' => 'completed',
            'period_start_at' => '2026-04-30 22:00:00',
            'period_end_at' => '2026-05-31 22:00:00',
            'source_cutoff_at' => '2026-06-01 01:00:00',
            'started_at' => '2026-06-01 01:00:00',
            'completed_at' => '2026-06-01 01:01:00',
            'timezone' => 'Europe/Madrid',
            'stats' => json_encode(['account_ids' => ['404401023373564']]),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $summary = $this->getJson('/informes/campanas/data/summary?'.$this->campaignQuery().'&has_sale=yes')
            ->assertOk()
            ->assertJsonPath('availability.mode', 'platform_independent_only')
            ->assertJsonPath('availability.platforms.meta.status', 'available')
            ->assertJsonPath('availability.platforms.google_ads.status', 'blocked')
            ->assertJsonPath('availability.interest_dependent.status', 'blocked')
            ->json();

        $this->assertSame(120.0, (float) $summary['kpis']['spend']);
        $this->assertSame(4000, $summary['kpis']['impressions']);
        $this->assertSame(80, $summary['kpis']['clicks']);
        $this->assertNull($summary['kpis']['leads_salesforce']);
        $this->assertNull($summary['campaigns'][0]['sales']);
        $this->assertContains('Se han ignorado filtros dependientes de Interests: has_sale.', $summary['warnings']);
        $this->getJson('/informes/campanas/data/attribution-audit?'.$this->campaignQuery())
            ->assertStatus(503)
            ->assertJsonPath('error', 'interest_dataset_unavailable');
        $this->get('/informes/campanas/export/campaigns.csv?'.$this->campaignQuery())
            ->assertStatus(503)
            ->assertJsonPath('error', 'interest_dataset_unavailable');
    }

    public function test_monthly_platform_investment_keeps_available_source_and_nulls_blocked_source(): void
    {
        $this->disableInterestPublication();
        CampaignPlatformDailyMetric::query()->create($this->metricRow([
            'platform' => 'meta',
            'spend' => 120.25,
        ]));
        $this->platformRun('meta', '2026-04-30 22:00:00', '2026-05-31 22:00:00', includeStats: false);

        $summary = app(CampaignDashboardDatasetService::class)->monthlyPlatformInvestment('2026-05-01', '2026-05-31');

        $this->assertSame(120.25, $summary['platforms']['meta']['value']);
        $this->assertTrue($summary['platforms']['meta']['available']);
        $this->assertNull($summary['platforms']['google_ads']['value']);
        $this->assertFalse($summary['platforms']['google_ads']['available']);
    }

    public function test_platform_recovery_requires_a_latest_complete_run_with_full_local_period_coverage(): void
    {
        DB::table('salesforce_interest_publication')->where('id', 1)->update([
            'generation_id' => null,
            'watermark_at' => null,
        ]);
        app()->forgetInstance(InterestGenerationReader::class);
        CampaignPlatformDailyMetric::query()->create($this->metricRow([
            'platform' => 'meta', 'metric_date' => '2026-09-15', 'spend' => 90,
            'impressions' => 900, 'clicks' => 30,
        ]));
        CampaignPlatformDailyMetric::query()->create($this->metricRow([
            'platform' => 'meta', 'metric_date' => '2026-10-15', 'campaign_id' => 'meta-recovery-zero',
        ]));
        CampaignPlatformDailyMetric::query()->create($this->metricRow([
            'platform' => 'google_ads', 'metric_date' => '2026-10-15', 'campaign_id' => 'google-recovery',
            'campaign_name' => 'Google recovery', 'spend' => 110, 'impressions' => 1100, 'clicks' => 44,
        ]));
        CampaignPlatformDailyMetric::query()->create($this->metricRow([
            'platform' => 'google_ads', 'metric_date' => '2026-09-15', 'campaign_id' => 'google-recovery-zero',
        ]));
        $complete = [
            'dataset' => 'campaign_platform_daily_metrics', 'status' => 'completed',
            'period_start_at' => '2026-08-31 22:00:00', 'period_end_at' => '2026-10-31 23:00:00',
            'source_cutoff_at' => '2026-11-01 01:00:00', 'started_at' => '2026-11-01 01:00:00',
            'completed_at' => '2026-11-01 01:01:00', 'timezone' => 'Europe/Madrid',
            'created_at' => now(), 'updated_at' => now(),
        ];
        DB::table('report_sync_runs')->insert([...$complete, 'source' => 'meta', 'stats' => json_encode(['account_ids' => ['404401023373564']])]);
        DB::table('report_sync_runs')->insert([
            ...$complete,
            'source' => 'google_ads',
            'period_end_at' => '2026-10-01 22:00:00',
            'stats' => json_encode(['account_ids' => ['8747183148']]),
        ]);

        $query = 'start_date=2026-09-01&end_date=2026-10-31&campaign_status=';
        $partial = $this->getJson('/informes/campanas/data/summary?'.$query)->assertOk()->json();
        $this->assertSame('available', $partial['availability']['platforms']['meta']['status']);
        $this->assertSame('blocked', $partial['availability']['platforms']['google_ads']['status']);
        $this->assertSame(90.0, (float) $partial['kpis']['spend']);

        DB::table('report_sync_runs')->insert([
            ...$complete,
            'source' => 'meta',
            'status' => 'failed',
            'completed_at' => null,
            'source_cutoff_at' => null,
        ]);
        $failed = $this->getJson('/informes/campanas/data/summary?'.$query)->assertOk()->json();
        $this->assertSame('blocked', $failed['availability']['platforms']['meta']['status']);
        $this->assertSame('blocked', $failed['availability']['platforms']['google_ads']['status']);
        $this->assertFalse($failed['ok']);
        $this->assertSame([], $failed['campaigns']);
    }

    public function test_platform_recovery_explicit_provider_day_ranges_are_authoritative_over_legacy_timestamps(): void
    {
        $this->disableInterestPublication();
        foreach (['meta', 'google_ads'] as $platform) {
            CampaignPlatformDailyMetric::query()->create($this->metricRow([
                'platform' => $platform, 'metric_date' => '2026-10-15', 'campaign_id' => $platform.'-explicit-range', 'spend' => 10,
            ]));
            DB::table('report_sync_runs')->insert([
                'dataset' => 'campaign_platform_daily_metrics', 'source' => $platform, 'status' => 'completed',
                // These historical timestamps look broad, but the provider-day
                // declaration proves only the first half of October.
                'period_start_at' => '2026-10-01 00:00:00', 'period_end_at' => '2026-11-01 00:00:00',
                'source_cutoff_at' => '2026-11-01 01:00:00', 'started_at' => '2026-11-01 01:00:00',
                'completed_at' => '2026-11-01 01:01:00', 'timezone' => 'Europe/Madrid',
                'stats' => json_encode([
                    'account_ids' => CampaignBusinessScope::accounts(CampaignBusinessScope::HR_MOTOR, $platform),
                    'range_start' => '2026-10-01', 'range_end_exclusive' => '2026-10-16',
                ]),
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        $summary = $this->getJson('/informes/campanas/data/summary?start_date=2026-10-01&end_date=2026-10-31&campaign_status=')
            ->assertOk()
            ->json();

        $this->assertSame('blocked', data_get($summary, 'availability.platforms.meta.status'));
        $this->assertSame('blocked', data_get($summary, 'availability.platforms.google_ads.status'));
        $this->assertSame([], $summary['campaigns']);
    }

    public function test_platform_recovery_legacy_utc_ranges_are_accepted_only_when_they_unambiguously_match_madrid_days(): void
    {
        $this->disableInterestPublication();
        foreach (['meta', 'google_ads'] as $platform) {
            CampaignPlatformDailyMetric::query()->create($this->metricRow([
                'platform' => $platform, 'metric_date' => '2026-03-15', 'campaign_id' => $platform.'-march-dst', 'spend' => 10,
            ]));
            CampaignPlatformDailyMetric::query()->create($this->metricRow([
                'platform' => $platform, 'metric_date' => '2026-10-15', 'campaign_id' => $platform.'-october-dst', 'spend' => 20,
            ]));
            foreach ([
                // Midnight in Madrid persisted as UTC across the March DST shift.
                ['2026-02-28 23:00:00', '2026-03-31 22:00:00'],
                // The documented October/November product interval crosses the fall shift.
                ['2026-09-30 22:00:00', '2026-10-31 23:00:00'],
            ] as [$start, $end]) {
                DB::table('report_sync_runs')->insert([
                    'dataset' => 'campaign_platform_daily_metrics', 'source' => $platform, 'status' => 'completed',
                    'period_start_at' => $start, 'period_end_at' => $end,
                    'source_cutoff_at' => '2026-11-01 01:00:00', 'started_at' => '2026-11-01 01:00:00',
                    'completed_at' => '2026-11-01 01:01:00', 'timezone' => 'Europe/Madrid',
                    'stats' => json_encode(['account_ids' => CampaignBusinessScope::accounts(CampaignBusinessScope::HR_MOTOR, $platform)]),
                    'created_at' => now(), 'updated_at' => now(),
                ]);
            }
        }

        $march = $this->getJson('/informes/campanas/data/summary?start_date=2026-03-01&end_date=2026-03-31&campaign_status=')
            ->assertOk()
            ->json();
        $this->assertSame('available', data_get($march, 'availability.platforms.meta.status'));
        $this->assertSame('available', data_get($march, 'availability.platforms.google_ads.status'));
        $this->assertSame(20.0, (float) data_get($march, 'kpis.spend'));

        $october = $this->getJson('/informes/campanas/data/summary?start_date=2026-10-01&end_date=2026-10-31&campaign_status=')
            ->assertOk()
            ->json();
        $this->assertSame('available', data_get($october, 'availability.platforms.meta.status'));
        $this->assertSame('available', data_get($october, 'availability.platforms.google_ads.status'));
        $this->assertSame(40.0, (float) data_get($october, 'kpis.spend'));

        foreach (['meta', 'google_ads'] as $platform) {
            DB::table('report_sync_runs')->insert([
                'dataset' => 'campaign_platform_daily_metrics', 'source' => $platform, 'status' => 'completed',
                'period_start_at' => '2026-11-01 01:00:00', 'period_end_at' => '2026-11-05 01:00:00',
                'source_cutoff_at' => '2026-11-05 01:00:00', 'started_at' => '2026-11-05 01:00:00',
                'completed_at' => '2026-11-05 01:01:00', 'timezone' => 'Europe/Madrid',
                'stats' => json_encode(['account_ids' => CampaignBusinessScope::accounts(CampaignBusinessScope::HR_MOTOR, $platform)]),
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }
        Cache::flush();
        $november = $this->getJson('/informes/campanas/data/summary?start_date=2026-11-01&end_date=2026-11-04&campaign_status=')
            ->assertOk()
            ->json();
        $this->assertSame('blocked', data_get($november, 'availability.platforms.meta.status'));
        $this->assertSame('blocked', data_get($november, 'availability.platforms.google_ads.status'));
    }

    public function test_platform_recovery_reads_a_valid_closed_snapshot_without_a_historical_sync_run(): void
    {
        $this->disableInterestPublication();
        CampaignPlatformDailyMetric::query()->create($this->metricRow([
            'platform' => 'meta', 'metric_date' => '2026-09-15', 'campaign_id' => 'meta-closed', 'spend' => 14092.69,
        ]));
        CampaignPlatformDailyMetric::query()->create($this->metricRow([
            'platform' => 'google_ads', 'metric_date' => '2026-09-15', 'campaign_id' => 'google-closed', 'spend' => 33595.62,
        ]));
        $this->postJson('/informes/campanas/investment-closure', ['month' => '2026-09-01'])->assertOk();
        CampaignPlatformDailyMetric::query()->where('metric_date', '2026-09-15')->update(['spend' => 1]);

        $summary = $this->getJson('/informes/campanas/data/summary?start_date=2026-09-01&end_date=2026-09-30&campaign_status=')
            ->assertOk()
            ->json();

        $this->assertSame('available', data_get($summary, 'availability.platforms.meta.status'));
        $this->assertSame('available', data_get($summary, 'availability.platforms.google_ads.status'));
        $this->assertSame('closure_snapshot', data_get($summary, 'availability.platforms.meta.evidence'));
        $this->assertSame('closure_snapshot', data_get($summary, 'availability.platforms.google_ads.evidence'));
        $this->assertNull(data_get($summary, 'meta_synced_at'));
        $this->assertNull(data_get($summary, 'google_synced_at'));
        $this->assertSame(47688.31, (float) data_get($summary, 'kpis.spend'));
        $this->assertNull(data_get($summary, 'kpis.leads_salesforce'));
    }

    public function test_platform_recovery_uses_local_provider_day_coverage_for_open_months_and_dst_boundaries(): void
    {
        $this->disableInterestPublication();
        foreach (['meta', 'google_ads'] as $platform) {
            CampaignPlatformDailyMetric::query()->create($this->metricRow([
                'platform' => $platform,
                'metric_date' => '2026-10-15',
                'campaign_id' => $platform.'-october',
                'spend' => 10,
            ]));
            CampaignPlatformDailyMetric::query()->create($this->metricRow([
                'platform' => $platform,
                'metric_date' => '2026-11-04',
                'campaign_id' => $platform.'-november',
                'spend' => 20,
            ]));
            $this->platformRun($platform, '2026-10-01 00:00:00', '2026-11-05 00:00:00', includeStats: false);
        }

        $summary = $this->getJson('/informes/campanas/data/summary?start_date=2026-10-01&end_date=2026-10-31&campaign_status=')
            ->assertOk()
            ->json();
        $this->assertSame('available', data_get($summary, 'availability.platforms.meta.status'));
        $this->assertSame('available', data_get($summary, 'availability.platforms.google_ads.status'));
        $this->assertSame('sync_run', data_get($summary, 'availability.platforms.meta.evidence'));
        $this->assertSame(20.0, (float) data_get($summary, 'kpis.spend'));

        $november = $this->getJson('/informes/campanas/data/summary?start_date=2026-11-01&end_date=2026-11-04&campaign_status=')
            ->assertOk()
            ->json();
        $this->assertSame('available', data_get($november, 'availability.platforms.meta.status'));
        $this->assertSame('available', data_get($november, 'availability.platforms.google_ads.status'));
        $this->assertSame(40.0, (float) data_get($november, 'kpis.spend'));

        foreach (['meta', 'google_ads'] as $platform) {
            $this->platformRun($platform, '2026-03-01 00:00:00', '2026-04-01 00:00:00', includeStats: false);
        }
        $march = $this->getJson('/informes/campanas/data/summary?start_date=2026-03-01&end_date=2026-03-31&campaign_status=')
            ->assertOk()
            ->json();
        $this->assertSame('blocked', data_get($march, 'availability.platforms.meta.status'));
        $this->assertSame('blocked', data_get($march, 'availability.platforms.google_ads.status'));
    }

    public function test_platform_recovery_blocks_invalid_closed_snapshots_and_mixes_valid_closures_with_open_coverage_without_duplication(): void
    {
        $this->disableInterestPublication();
        $closureId = DB::table('campaign_investment_closures')->insertGetId([
            'month' => '2026-08-01', 'status' => 'closed', 'snapshot_version' => 1,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('campaign_investment_closure_snapshots')->insert([
            'closure_id' => $closureId, 'version' => 1, 'economic_rows' => '[]',
            'source_cutoff_at' => now(), 'rule_version' => 'test', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $invalid = $this->getJson('/informes/campanas/data/summary?start_date=2026-08-01&end_date=2026-08-31&campaign_status=')
            ->assertOk()
            ->json();
        $this->assertSame('blocked', data_get($invalid, 'availability.platforms.meta.status'));
        $this->assertFalse($invalid['ok']);

        CampaignPlatformDailyMetric::query()->create($this->metricRow([
            'platform' => 'meta', 'metric_date' => '2026-09-15', 'campaign_id' => 'mixed-meta', 'spend' => 100,
        ]));
        CampaignPlatformDailyMetric::query()->create($this->metricRow([
            'platform' => 'google_ads', 'metric_date' => '2026-09-15', 'campaign_id' => 'mixed-google', 'spend' => 200,
        ]));
        $this->postJson('/informes/campanas/investment-closure', ['month' => '2026-09-01'])->assertOk();
        foreach (['meta', 'google_ads'] as $platform) {
            CampaignPlatformDailyMetric::query()->create($this->metricRow([
                'platform' => $platform, 'metric_date' => '2026-10-15', 'campaign_id' => 'mixed-'.$platform, 'spend' => 10,
            ]));
            $this->platformRun($platform, '2026-10-01 00:00:00', '2026-11-01 00:00:00');
        }

        $mixed = $this->getJson('/informes/campanas/data/summary?start_date=2026-09-01&end_date=2026-10-31&campaign_status=')
            ->assertOk()
            ->json();
        $this->assertSame('mixed', data_get($mixed, 'availability.platforms.meta.evidence'));
        $this->assertSame('mixed', data_get($mixed, 'availability.platforms.google_ads.evidence'));
        $this->assertSame(320.0, (float) data_get($mixed, 'kpis.spend'));

        $partial = $this->getJson('/informes/campanas/data/summary?start_date=2026-09-02&end_date=2026-10-31&campaign_status=')
            ->assertOk()
            ->json();
        $this->assertSame('blocked', data_get($partial, 'availability.platforms.meta.status'));
        $this->assertFalse($partial['ok']);
    }

    public function test_data_updated_date_requires_successful_dependencies_and_does_not_advance_after_google_failure(): void
    {
        CampaignPlatformDailyMetric::query()->create($this->metricRow(['spend' => 25]));
        DB::table('campaign_lead_attributions')->insert($this->attributionRow([
            'updated_at' => '2026-10-27 11:00:00', 'created_at' => '2026-10-27 11:00:00',
        ]));
        DB::table('report_sync_runs')->where('id', $this->rot4InterestRunId)->update([
            'status' => 'completed', 'source_cutoff_at' => '2026-10-26 08:00:00',
            'completed_at' => '2026-10-26 08:00:00',
            'stats' => json_encode(['inserted' => 0, 'updated' => 0, 'deleted' => 0, 'reactivated' => 0]),
        ]);
        foreach (['campaigns-sync-meta' => 1, 'campaigns-sync-google' => 2] as $task => $suffix) {
            $finished = $suffix === 1 ? '2026-10-27 09:00:00' : '2026-10-27 10:00:00';
            $id = DB::table('operational_task_runs')->insertGetId([
                'correlation_id' => '00000000-0000-4000-8000-00000000000'.$suffix,
                'task_key' => $task, 'origin' => 'scheduler', 'status' => 'success',
                'arguments' => '{}', 'queued_at' => $finished, 'finished_at' => $finished,
                'exit_code' => 0, 'created_at' => $finished, 'updated_at' => $finished,
            ]);
            DB::table('operational_task_states')->updateOrInsert(['task_key' => $task], [
                'last_run_id' => $id, 'last_success_id' => $id,
                'created_at' => $finished, 'updated_at' => $finished,
            ]);
        }

        $sourceIds = ['interests' => $this->rot4InterestRunId, 'direct' => $this->rot4DirectRunId,
            'direct_fingerprint' => str_repeat('a', 64)];
        foreach ([
            ['meta', '2026-10-27 09:00:00'], ['google_ads', '2026-10-27 10:00:00'],
        ] as [$source, $completed]) {
            $sourceIds[$source === 'meta' ? 'meta' : 'google'] = DB::table('report_sync_runs')->insertGetId([
                'dataset' => 'campaign_platform_daily_metrics', 'source' => $source, 'status' => 'completed',
                'period_start_at' => '2026-05-01 00:00:00', 'period_end_at' => '2026-06-01 00:00:00',
                'started_at' => $completed, 'completed_at' => $completed, 'source_cutoff_at' => $completed,
                'timezone' => 'Europe/Madrid', 'created_at' => $completed, 'updated_at' => $completed,
            ]);
        }
        $sourceIds['opportunities'] = DB::table('report_sync_runs')->insertGetId([
            'dataset' => 'salesforce_opportunities', 'source' => 'salesforce', 'status' => 'completed',
            'started_at' => '2026-10-27 10:15:00', 'completed_at' => '2026-10-27 10:15:00',
            'source_cutoff_at' => '2026-10-27 10:15:00', 'timezone' => 'Europe/Madrid',
            'created_at' => '2026-10-27 10:15:00', 'updated_at' => '2026-10-27 10:15:00',
        ]);
        DB::table('salesforce_opportunity_interest_direct_runs')->where('id', $this->rot4DirectRunId)->update([
            'source_cutoff_at' => '2026-10-27 10:30:00', 'completed_at' => '2026-10-27 10:30:00',
            'stats' => json_encode(['reference_fingerprint' => $sourceIds['direct_fingerprint']]),
        ]);
        $buildId = DB::table('report_sync_runs')->insertGetId([
            'dataset' => 'campaign_attributions', 'source' => 'campaigns', 'status' => 'completed',
            'started_at' => '2026-10-27 11:00:00', 'completed_at' => '2026-10-27 11:00:00',
            'source_cutoff_at' => '2026-10-27 11:00:00', 'timezone' => 'Europe/Madrid',
            'stats' => json_encode(['source_ids' => $sourceIds,
                'range_start' => '2026-05-01', 'range_end_exclusive' => '2026-06-01']),
            'created_at' => '2026-10-27 11:00:00', 'updated_at' => '2026-10-27 11:00:00',
        ]);
        $snapshotId = DB::table('campaign_report_snapshots')->insertGetId([
            'period_start' => '2026-05-01', 'period_end' => '2026-05-31',
            'filters_hash' => CampaignPublicationReadiness::filtersHash(app(CampaignDashboardDatasetService::class)
                ->filters(Request::create('/informes/campanas/data/summary', 'GET', [
                    'start_date' => '2026-05-01', 'end_date' => '2026-05-31',
                ]))),
            'summary' => '{}', 'campaigns' => '[]', 'rankings' => '[]', 'warnings' => '[]',
            'created_at' => '2026-10-27 11:30:00', 'updated_at' => '2026-10-27 11:30:00',
        ]);
        DB::table('report_sync_runs')->insert([
            'dataset' => 'campaign_report_snapshots', 'source' => 'campaigns', 'status' => 'completed',
            'started_at' => '2026-10-27 11:30:00', 'completed_at' => '2026-10-27 11:30:00',
            'source_cutoff_at' => '2026-10-26 08:00:00', 'timezone' => 'Europe/Madrid',
            'stats' => json_encode(['snapshot_id' => $snapshotId, 'attribution_run_id' => $buildId, 'source_ids' => $sourceIds]),
            'created_at' => '2026-10-27 11:30:00', 'updated_at' => '2026-10-27 11:30:00',
        ]);

        $query = '/informes/campanas/data/summary?'.$this->campaignQuery();
        $before = $this->getJson($query)->assertOk()->json();
        $this->assertNotNull($before['datos_actualizados']);
        $this->assertNull($this->getJson($query.'&platform=meta')->assertOk()->json('datos_actualizados'));
        $this->assertNotNull($this->getJson('/informes/campanas/data/summary?start_date=2026-05-02&end_date=2026-05-31')
            ->assertOk()->json('datos_actualizados'));
        $this->assertNull($this->getJson('/informes/campanas/data/summary?start_date=2026-04-30&end_date=2026-05-31')
            ->assertOk()->json('datos_actualizados'));
        $failure = DB::table('operational_task_runs')->insertGetId([
            'correlation_id' => '00000000-0000-4000-8000-000000000003',
            'task_key' => 'campaigns-sync-google', 'origin' => 'scheduler', 'status' => 'failed',
            'arguments' => '{}', 'queued_at' => '2026-10-27 12:00:00',
            'finished_at' => '2026-10-27 12:00:00', 'exit_code' => 1,
            'created_at' => '2026-10-27 12:00:00', 'updated_at' => '2026-10-27 12:00:00',
        ]);
        DB::table('operational_task_states')->where('task_key', 'campaigns-sync-google')->update([
            'last_run_id' => $failure, 'last_failure_id' => $failure,
            'updated_at' => '2026-10-27 12:00:00',
        ]);

        $after = $this->getJson($query)->assertOk()->json();
        $this->assertNull($after['datos_actualizados']);
        $this->assertSame($before['kpis'], $after['kpis']);
    }

    public function test_interest_sync_without_material_changes_does_not_warn_about_attribution(): void
    {
        CampaignPlatformDailyMetric::query()->create($this->metricRow(['spend' => 25]));
        DB::table('campaign_lead_attributions')->insert($this->attributionRow([
            'updated_at' => '2026-10-25 10:00:00', 'created_at' => '2026-10-25 10:00:00',
        ]));
        DB::table('salesforce_interests')->insert([
            'salesforce_id' => '00Q-material-check', 'salesforce_created_at' => '2026-05-10 10:00:00',
            'salesforce_last_modified_at' => '2026-05-10 10:00:00',
            'functional_created_at' => '2026-05-10 10:00:00',
            'created_at' => '2026-10-24 10:00:00', 'updated_at' => '2026-10-24 10:00:00',
        ]);
        DB::table('report_sync_runs')->where('id', $this->rot4InterestRunId)->update([
            'completed_at' => '2026-10-27 10:00:00',
            'stats' => json_encode(['inserted' => 0, 'updated' => 0, 'deleted' => 0, 'reactivated' => 0]),
        ]);
        $query = '/informes/campanas/data/summary?'.$this->campaignQuery();
        $unchanged = $this->getJson($query)->assertOk()->json('warnings');
        $this->assertStringNotContainsString('Salesforce Interests se sincronizó después de la atribución', implode(' ', $unchanged));

        DB::table('salesforce_interests')->where('salesforce_id', '00Q-material-check')
            ->update(['updated_at' => '2026-10-26 10:00:00']);
        InterestGenerationFixture::row(SalesforceInterest::where('salesforce_id', '00Q-material-check')->sole());
        Cache::flush();
        $changed = $this->getJson($query)->assertOk()->json('warnings');
        $this->assertStringContainsString('Salesforce Interests se sincronizó después de la atribución', implode(' ', $changed));

        // A later no-change hourly run must not hide an earlier pending material update.
        DB::table('report_sync_runs')->where('id', $this->rot4InterestRunId)
            ->update(['stats' => json_encode(['inserted' => 0, 'updated' => 0, 'deleted' => 0, 'reactivated' => 0])]);
        Cache::flush();
        $stillPending = $this->getJson($query)->assertOk()->json('warnings');
        $this->assertStringContainsString('Salesforce Interests se sincronizó después de la atribución', implode(' ', $stillPending));
    }

    public function test_interest_moved_out_of_period_still_warns_from_its_previous_attribution(): void
    {
        CampaignPlatformDailyMetric::query()->create($this->metricRow(['spend' => 25]));
        DB::table('campaign_lead_attributions')->insert($this->attributionRow([
            'updated_at' => '2026-10-25 10:00:00', 'created_at' => '2026-10-25 10:00:00',
        ]));
        DB::table('campaign_attributions')->insert([
            'interest_id' => '00Q-moved-out',
            'interest_functional_created_at' => '2026-05-10 10:00:00',
            'created_at' => '2026-10-25 10:00:00', 'updated_at' => '2026-10-25 10:00:00',
        ]);
        DB::table('salesforce_interests')->insert([
            'salesforce_id' => '00Q-moved-out', 'salesforce_created_at' => '2026-05-10 10:00:00',
            'salesforce_last_modified_at' => '2026-10-26 10:00:00',
            'functional_created_at' => '2025-05-10 10:00:00',
            'created_at' => '2026-10-24 10:00:00', 'updated_at' => '2026-10-26 10:00:00',
        ]);
        DB::table('report_sync_runs')->where('id', $this->rot4InterestRunId)->update([
            'completed_at' => '2026-10-27 10:00:00',
            'stats' => json_encode(['inserted' => 0, 'updated' => 0, 'deleted' => 0, 'reactivated' => 0]),
        ]);

        InterestGenerationFixture::row(SalesforceInterest::where('salesforce_id', '00Q-moved-out')->sole());
        $warnings = $this->getJson('/informes/campanas/data/summary?'.$this->campaignQuery())
            ->assertOk()->json('warnings');
        $this->assertStringContainsString('Salesforce Interests se sincronizó después de la atribución', implode(' ', $warnings));
    }

    public function test_el_menu_oculta_campanas_en_area_manager_y_lo_muestra_en_director(): void
    {
        config()->set('services.informes_auth.enabled', true);

        $areaManagerSession = $this->authenticatedSession(ReportUser::ROLE_AREA_MANAGER);
        $directorSession = $this->authenticatedSession(ReportUser::ROLE_DIRECTOR);

        $this->withSession($areaManagerSession)
            ->get('/informes/leads')
            ->assertOk()
            ->assertDontSee('/informes/campanas', false);

        $this->withSession($directorSession)
            ->get('/informes/leads')
            ->assertOk()
            ->assertSee('/informes/campanas', false);
    }

    public function test_ui_drawer_and_columns_follow_platform_campaign_v1_contract(): void
    {
        config()->set([
            'services.informes_auth.enabled' => true,
            'campaign_operational.october_2026_enabled' => true,
        ]);

        $html = $this->withSession($this->authenticatedSession(ReportUser::ROLE_ADMIN))
            ->get('/informes/campanas')
            ->assertOk()
            ->getContent();

        $this->assertStringContainsString('id="campaignCharts"', $html);
        $this->assertStringContainsString('id="platformComparison"', $html);
        $this->assertStringContainsString('id="campaignType"', $html);
        $this->assertStringContainsString('id="leadType"', $html);
        $this->assertStringContainsString('Tipo de interés', $html);
        $this->assertStringNotContainsString('Clasifica la campaña; no filtra el tipo del interés.', $html);
        $this->assertStringNotContainsString('Filtra por el tipo normalizado del interés.', $html);
        $this->assertStringNotContainsString('id="campaignStatusHelp"', $html);
        $this->assertStringContainsString('<label for="campaignStatus">Estado</label>', $html);
        $this->assertStringNotContainsString('id="salesforceReconciliation"', $html);
        $this->assertStringNotContainsString('id="advancedFiltersDrawer"', $html);
        $this->assertLessThan(strpos($html, 'id="summaryKpis"'), strpos($html, 'id="platformComparisonPanel"'));
        $this->assertStringContainsString('id="saleSubcategory"', $html);
        $this->assertStringContainsString('id="resetFilters"', $html);
        $this->assertStringContainsString('<option value="all" selected>Todos</option>', $html);
        $this->assertStringContainsString('<option value="venta">Venta</option>', $html);
        $this->assertStringContainsString('<option value="tasacion">Tasación</option>', $html);
        $this->assertStringNotContainsString('campaign-context-tabs', $html);
        $this->assertStringNotContainsString('data-context="all"', $html);
        $this->assertStringNotContainsString('data-context="venta"', $html);
        $this->assertStringNotContainsString('data-context="tasacion"', $html);
        $this->assertStringContainsString('option value="" selected>Todas', $html);
        $this->assertStringContainsString('<input type="hidden" id="campaignDataSource"', $html);
        $this->assertStringContainsString('id="diagnosticsOpen"', $html);
        $this->assertStringContainsString('id="rankingsToggle"', $html);
        $this->assertStringContainsString('id="rankingsPopover"', $html);
        $this->assertStringNotContainsString('id="campaignNameChecklist"', $html);
        $this->assertStringNotContainsString('id="campaignNamesSelectAll"', $html);
        $this->assertStringNotContainsString('id="campaignNamesClear"', $html);
        $this->assertStringNotContainsString('id="advancedFiltersApply"', $html);
        $campaignJs = file_get_contents(resource_path('js/reports/campaigns-dashboard.js'));
        $campaignCss = file_get_contents(resource_path('css/reports/leads-dashboard.css'));
        $this->assertStringContainsString('clearCampaignPreferenceStorage', $campaignJs);
        $this->assertStringNotContainsString('localStorage.setItem', $campaignJs);
        $this->assertStringContainsString('data-series', $campaignJs);
        $this->assertStringContainsString('data-chart-type', $campaignJs);
        $this->assertStringNotContainsString('campaign-detail-toggle', $campaignJs);
        $this->assertStringContainsString('data-table-type', $campaignJs);
        $this->assertStringContainsString('line-label-layer', $campaignJs);
        $this->assertStringContainsString('campaignPointIcon', $campaignJs);
        $this->assertStringContainsString("{ value: 'current_year', label: 'Año actual' }", $campaignJs);
        $this->assertStringContainsString('Evolución de tasaciones y compras', $campaignJs);
        $this->assertStringContainsString("select.value = 'current_month';", $campaignJs);
        $this->assertStringContainsString("'campaigns.detailFilter.v1'", $campaignJs);
        $this->assertStringContainsString('const visibleRows = detail.rows;', $campaignJs);
        $this->assertStringNotContainsString('campaignDetailFilter', $campaignJs);
        $this->assertStringNotContainsString('campaign-detail-filter', $campaignJs);
        $this->assertStringContainsString('width: 170px;', $campaignCss);
        $this->assertStringNotContainsString('.campaigns-report #campaignTables', $campaignCss);
        $this->assertStringNotContainsString('.campaign-detail-filter', $campaignCss);
        $this->assertStringNotContainsString('campaignOperationalNotice', $html);
        $this->assertStringNotContainsString('Export CSV', file_get_contents(resource_path('js/reports/campaigns-dashboard.js')));
        $this->assertStringNotContainsString('Auditar atribuciones', file_get_contents(resource_path('js/reports/campaigns-dashboard.js')));
        $this->assertStringContainsString('summaryLoadingController?.abort()', file_get_contents(resource_path('js/reports/campaigns-dashboard.js')));
        $this->assertStringContainsString('requestId !== latestReloadRequestId', file_get_contents(resource_path('js/reports/campaigns-dashboard.js')));
        $this->assertStringNotContainsString('id="reviewCampaigns"', $html);
        $this->assertStringNotContainsString('#7d494e', file_get_contents(resource_path('css/reports/leads-dashboard.css')));
        $this->assertStringNotContainsString('brand-block', $html);
        $this->assertStringNotContainsString('id="mediumAcquired"', $html);
        $this->assertStringNotContainsString('id="campaignAcquired"', $html);
        $this->assertStringNotContainsString('id="campaignId"', $html);
        $this->assertStringNotContainsString('id="campaignName"', $html);
        $this->assertStringNotContainsString('id="hasOpportunity"', $html);
        $this->assertStringNotContainsString('id="hasReservation"', $html);
        $this->assertStringNotContainsString('id="hasSale"', $html);
        $this->assertStringNotContainsString('id="classification"', $html);

        $this->assertStringNotContainsString('id="sourceAcquired"', $html);
        $this->assertStringNotContainsString('id="commercialUser"', $html);
        $this->assertStringNotContainsString('id="vehicleInterest"', $html);
        $this->assertStringNotContainsString('id="delegation"', $html);
        $this->assertStringNotContainsString('id="zone"', $html);
        $this->assertStringNotContainsString('id="leadStatus"', $html);
        $this->assertStringNotContainsString('data-column="campaign_source_type_label"', $html);
        $this->assertStringNotContainsString('data-column="match_status"', $html);
        $this->assertStringNotContainsString('data-column="platform_leads"', $html);
    }

    public function test_configured_december_is_exposed_to_authorized_campaign_users_without_a_month_flag(): void
    {
        config()->set([
            'services.informes_auth.enabled' => true,
            'campaign_operational.enabled_months' => ['2026-12'],
            'campaign_operational.october_2026_enabled' => false,
            'campaign_operational.november_2026_enabled' => false,
        ]);

        $this->withSession($this->authenticatedSession(ReportUser::ROLE_ADMIN))
            ->get('/informes/campanas')
            ->assertOk()
            ->assertSee('window.campaignOperationalEnabledMonths = ["2026-12"]', false)
            ->assertSee('window.reportUserCanViewOperationalCampaigns = true', false);

        $this->withSession($this->authenticatedSession(ReportUser::ROLE_VIEWER))
            ->get('/informes/campanas')
            ->assertRedirect('/informes/leads');
    }

    public function test_cache_identity_changes_when_same_direct_run_moves_from_running_to_completed(): void
    {
        DB::table('salesforce_opportunity_interest_direct_runs')
            ->where('id', $this->rot4DirectRunId)
            ->update(['status' => 'running', 'completed_at' => null]);
        SalesforceOpportunity::query()->create([
            'salesforce_id' => '006-cache-direct',
            'name' => 'Opportunity cache direct',
            'created_date' => '2026-05-11 10:00:00',
            'stage_name' => 'Abierta',
            'record_type_name' => 'Venta',
            'is_deleted' => false,
        ]);
        DB::table('campaign_lead_attributions')->insert($this->attributionRow([
            'interest_id' => '00Q-cache-direct',
            'campaign_id' => 'cache-direct',
            'campaign_name' => 'Cache direct',
            'opportunity_id' => '006-cache-direct',
            'has_opportunity' => false,
        ]));

        $this->getJson('/informes/campanas/data/summary?'.$this->campaignQuery())
            ->assertOk()
            ->assertJsonPath('kpis.opportunities', 0);

        DB::table('campaign_lead_attributions')->where('interest_id', '00Q-cache-direct')->update(['has_opportunity' => true]);
        DB::table('salesforce_opportunity_interest_direct_runs')
            ->where('id', $this->rot4DirectRunId)
            ->update([
                'status' => 'completed',
                'source_cutoff_at' => '2026-12-31 23:59:59',
                'completed_at' => '2026-12-31 23:59:59',
            ]);

        $this->getJson('/informes/campanas/data/summary?'.$this->campaignQuery())
            ->assertOk()
            ->assertJsonPath('kpis.opportunities', 1);
    }

    public function test_cache_identity_changes_when_same_f2_run_moves_from_running_to_completed(): void
    {
        DB::table('report_sync_runs')
            ->where('id', $this->rot4InterestRunId)
            ->update(['status' => 'running', 'source_cutoff_at' => null, 'completed_at' => null]);
        SalesforceOpportunity::query()->create([
            'salesforce_id' => '006-cache-interest',
            'name' => 'Opportunity cache Interest',
            'created_date' => '2026-05-11 10:00:00',
            'stage_name' => 'Abierta',
            'record_type_name' => 'Venta',
            'is_deleted' => false,
        ]);
        DB::table('campaign_lead_attributions')->insert($this->attributionRow([
            'interest_id' => '00Q-cache-interest',
            'campaign_id' => 'cache-interest',
            'campaign_name' => 'Cache Interest',
            'opportunity_id' => '006-cache-interest',
            'has_opportunity' => false,
        ]));

        $this->getJson('/informes/campanas/data/summary?'.$this->campaignQuery())
            ->assertOk()
            ->assertJsonPath('kpis.opportunities', 0);

        DB::table('campaign_lead_attributions')->where('interest_id', '00Q-cache-interest')->update(['has_opportunity' => true]);
        DB::table('report_sync_runs')
            ->where('id', $this->rot4InterestRunId)
            ->update([
                'status' => 'completed',
                'source_cutoff_at' => '2026-12-31 23:59:59',
                'completed_at' => '2026-12-31 23:59:59',
            ]);

        $this->getJson('/informes/campanas/data/summary?'.$this->campaignQuery())
            ->assertOk()
            ->assertJsonPath('kpis.opportunities', 1);
    }

    public function test_sync_diagnostic_uses_live_operational_evidence_without_changing_economics_or_csv(): void
    {
        Http::preventStrayRequests();
        CampaignPlatformDailyMetric::query()->create($this->metricRow([
            'platform' => 'google_ads', 'account_id' => '1234567890', 'campaign_id' => '12345',
            'spend' => 200, 'synced_at' => '2026-05-10 09:00:00',
        ]));
        $query = $this->campaignQuery().'&campaign_status=';
        $before = $this->getJson('/informes/campanas/data/summary?'.$query)->assertOk()->json();
        $csvBefore = $this->get('/informes/campanas/export/campaigns.csv?'.$query)->assertOk()->streamedContent();
        $this->assertNull($before['diagnostics']['google_sync_operation']['verified_at']);
        $this->assertNull($before['diagnostics']['meta_sync_operation']['verified_at']);
        $this->assertSame('2026-05-10 09:00:00', $before['diagnostics']['last_google_sync']);

        $sequence = 0;
        $record = function (string $task, string $status) use (&$sequence): int {
            $sequence++;
            $timestamp = now('UTC')->subMinutes(5)->toDateTimeString();

            return DB::table('operational_task_runs')->insertGetId([
                'task_key' => $task, 'origin' => 'scheduler',
                'correlation_id' => '00000000-0000-4000-8000-'.str_pad((string) $sequence, 12, '0', STR_PAD_LEFT),
                'status' => $status, 'attempt' => 1, 'arguments' => '{}',
                'queued_at' => $timestamp, 'started_at' => $timestamp, 'finished_at' => $timestamp,
                'exit_code' => $status === 'success' ? 0 : 1,
                'created_at' => $timestamp, 'updated_at' => $timestamp,
            ]);
        };
        $googleSuccess = $record('campaigns-sync-google', 'success');
        DB::table('operational_task_states')->updateOrInsert(['task_key' => 'campaigns-sync-google'], [
            'last_run_id' => $googleSuccess, 'last_success_id' => $googleSuccess,
            'created_at' => now('UTC'), 'updated_at' => now('UTC'),
        ]);
        $after = $this->getJson('/informes/campanas/data/summary?'.$query)->assertOk()->json();
        $this->assertSame($before['kpis'], $after['kpis']);
        $this->assertSame($before['campaigns'], $after['campaigns']);
        $this->assertSame($before['source_reconciliation'], $after['source_reconciliation']);
        $this->assertSame($before['diagnostics']['last_google_sync'], $after['diagnostics']['last_google_sync']);
        $this->assertNotNull($after['diagnostics']['google_sync_operation']['verified_at']);
        $this->assertSame('success', $after['diagnostics']['google_sync_operation']['last_attempt_status']);

        $googleFailure = $record('campaigns-sync-google', 'failed');
        DB::table('operational_task_states')->where('task_key', 'campaigns-sync-google')
            ->update(['last_run_id' => $googleFailure, 'updated_at' => now('UTC')]);
        $failed = $this->getJson('/informes/campanas/data/summary?'.$query)->assertOk()->json();
        $this->assertSame($after['diagnostics']['google_sync_operation']['verified_at'], $failed['diagnostics']['google_sync_operation']['verified_at']);
        $this->assertSame('failed', $failed['diagnostics']['google_sync_operation']['last_attempt_status']);
        $this->assertNull($failed['diagnostics']['meta_sync_operation']['verified_at']);
        $this->assertSame($csvBefore, $this->get('/informes/campanas/export/campaigns.csv?'.$query)->assertOk()->streamedContent());

        $metaSuccess = $record('campaigns-sync-meta', 'success');
        DB::table('operational_task_states')->updateOrInsert(['task_key' => 'campaigns-sync-meta'], [
            'last_run_id' => $metaSuccess, 'last_success_id' => $metaSuccess,
            'created_at' => now('UTC'), 'updated_at' => now('UTC'),
        ]);
        $both = $this->getJson('/informes/campanas/data/summary?'.$query)->assertOk()->json();
        $this->assertNotNull($both['diagnostics']['meta_sync_operation']['verified_at']);
        $this->assertSame($before['kpis'], $both['kpis']);
    }

    public function test_admin_ve_diagnostico_y_puede_exportar_pero_viewer_no(): void
    {
        config()->set([
            'services.informes_auth.enabled' => true,
            'campaign_operational.october_2026_enabled' => true,
        ]);

        CampaignPlatformDailyMetric::query()->create($this->metricRow([
            'platform' => 'meta',
            'metric_date' => '2026-05-10',
            'campaign_id' => 'camp-export',
            'campaign_name' => 'Export Campaign',
            'spend' => 100,
        ]));

        $adminSession = $this->authenticatedSession(ReportUser::ROLE_ADMIN);
        $viewerSession = $this->authenticatedSession(ReportUser::ROLE_VIEWER);
        $directorSession = $this->authenticatedSession(ReportUser::ROLE_DIRECTOR);

        $this->withSession($adminSession)
            ->get('/informes/campanas')
            ->assertOk()
            ->assertSee('diagnosticsOpen', false)
            ->assertSee('campaignDiagnosticsModal', false)
            ->assertSee('window.reportUserCanExport = true', false)
            ->assertSee('window.reportUserCanAudit = true', false)
            ->assertSee('<input type="hidden" id="campaignDataSource"', false)
            ->assertSee('window.reportUserIsDirector = false', false);

        $this->withSession($adminSession)
            ->getJson('/informes/campanas/data/summary?'.$this->campaignQuery())
            ->assertOk()
            ->assertJsonStructure(['diagnostics']);

        $this->withSession($adminSession)
            ->getJson('/informes/campanas/data/summary?'.$this->campaignQuery().'&include_diagnostics=0')
            ->assertOk()
            ->assertJsonMissingPath('diagnostics')
            ->assertJsonStructure(['rankings']);

        $this->withSession($adminSession)
            ->get('/informes/campanas/export/campaigns.csv?'.$this->campaignQuery())
            ->assertOk();

        $this->withSession($adminSession)
            ->getJson('/informes/campanas/data/kpi-audit?'.$this->campaignQuery().'&metric=leads_salesforce')
            ->assertOk();

        $this->withSession($adminSession)
            ->get('/informes/campanas/export/kpi-audit.csv?'.$this->campaignQuery().'&metric=leads_salesforce')
            ->assertOk();

        $this->withSession($viewerSession)
            ->get('/informes/campanas')
            ->assertRedirect('/informes/leads');

        $this->withSession($viewerSession)
            ->getJson('/informes/campanas/data/summary?'.$this->campaignQuery())
            ->assertForbidden();

        $this->withSession($viewerSession)
            ->get('/informes/campanas/export/campaigns.csv?'.$this->campaignQuery())
            ->assertForbidden();

        $this->withSession($viewerSession)
            ->getJson('/informes/campanas/data/kpi-audit?'.$this->campaignQuery().'&metric=leads_salesforce')
            ->assertForbidden();

        $this->withSession($viewerSession)
            ->get('/informes/campanas/export/kpi-audit.csv?'.$this->campaignQuery().'&metric=leads_salesforce')
            ->assertForbidden();

        $this->withSession($directorSession)
            ->get('/informes/campanas')
            ->assertOk()
            ->assertDontSee('diagnosticsOpen', false)
            ->assertDontSee('campaignDiagnosticsModal', false)
            ->assertSee('window.reportUserCanExport = true', false)
            ->assertSee('window.reportUserCanAudit = true', false)
            ->assertSee('id="campaignDataSource"', false)
            ->assertSee('window.reportUserIsAdmin = false', false)
            ->assertSee('window.reportUserIsDirector = true', false);

        $this->withSession($directorSession)
            ->getJson('/informes/campanas/data/summary?'.$this->campaignQuery())
            ->assertOk()
            ->assertJsonMissingPath('diagnostics')
            ->assertJsonFragment(['warnings' => [
                'Las métricas de meta están bloqueadas: No existe una ejecución de plataforma que cubra el período solicitado.',
                'Las métricas de google_ads están bloqueadas: No existe una ejecución de plataforma que cubra el período solicitado.',
            ]]);

        $this->withSession($directorSession)
            ->get('/informes/campanas/export/campaigns.csv?'.$this->campaignQuery())
            ->assertOk();

        $this->withSession($directorSession)
            ->getJson('/informes/campanas/data/kpi-audit?'.$this->campaignQuery().'&metric=leads_salesforce')
            ->assertOk();

        $this->withSession($directorSession)
            ->get('/informes/campanas/export/kpi-audit.csv?'.$this->campaignQuery().'&metric=leads_salesforce')
            ->assertOk();

        $this->withSession($directorSession)
            ->get('/informes/campanas/export/attributions.csv?'.$this->campaignQuery())
            ->assertOk();
    }

    public function test_cierre_de_inversion_congela_metricas_y_solo_admin_puede_reabrir(): void
    {
        config()->set('services.informes_auth.enabled', true);
        $adminSession = $this->authenticatedSession(ReportUser::ROLE_ADMIN);

        CampaignPlatformDailyMetric::query()->create($this->metricRow([
            'metric_date' => '2026-05-10',
            'campaign_id' => 'camp-closure',
            'campaign_name' => 'Campaign closure',
            'spend' => 100,
            'impressions' => 1000,
            'clicks' => 100,
        ]));

        $this->withSession($adminSession)
            ->postJson('/informes/campanas/investment-closure', ['month' => '2026-05-01'])
            ->assertOk()
            ->assertJsonPath('investment_status', 'closed')
            ->assertJsonPath('commercial_results_status', 'open')
            ->assertJsonPath('snapshot_version', 1);

        CampaignPlatformDailyMetric::query()->where('campaign_id', 'camp-closure')->update(['spend' => 999]);

        $this->withSession($adminSession)
            ->getJson('/informes/campanas/data/summary?start_date=2026-05-01&end_date=2026-05-31')
            ->assertOk()
            ->assertJsonPath('kpis.spend', 100)
            ->assertJsonPath('investment_closure.investment_status', 'closed');

        $directorSession = $this->authenticatedSession(ReportUser::ROLE_DIRECTOR);
        $this->withSession($directorSession)
            ->postJson('/informes/campanas/investment-closure/reopen', ['month' => '2026-05-01', 'reason' => 'Correccion de datos de inversion'])
            ->assertForbidden();
        $this->withSession($directorSession)
            ->postJson('/informes/campanas/investment-closure/review', [])
            ->assertForbidden();
        $this->withSession($directorSession)
            ->postJson('/informes/campanas/investment-closure/review/approve', [])
            ->assertForbidden();

        $this->withSession($adminSession)
            ->postJson('/informes/campanas/investment-closure/reopen', ['month' => '2026-05-01', 'reason' => 'Correccion de datos de inversion'])
            ->assertOk()
            ->assertJsonPath('investment_status', 'open');

        $this->assertDatabaseCount('campaign_investment_closure_snapshots', 1);
        $this->assertDatabaseCount('campaign_investment_closure_events', 2);
    }

    public function test_partial_closed_period_advice_exposes_normalized_month_keys(): void
    {
        $service = app(CampaignDashboardDatasetService::class);
        $method = new \ReflectionMethod($service, 'blockedEconomicEvidence');
        $method->setAccessible(true);

        $evidence = $method->invoke($service, 'partial closed month', ['2026-10-01']);

        $this->assertSame('partial_closed_month', $evidence['period_advice']['type']);
        $this->assertSame(['2026-10-01'], $evidence['period_advice']['closed_months']);
    }

    public function test_google_ads_query_usa_campaign_para_incluir_performance_max(): void
    {
        config()->set('services.google_ads.developer_token', 'dev-token');
        config()->set('services.google_ads.client_id', 'client-id');
        config()->set('services.google_ads.client_secret', 'client-secret');
        config()->set('services.google_ads.refresh_token', 'refresh-token');
        config()->set('services.google_ads.customer_ids', ['1234567890']);

        $capturedQuery = null;
        $capturedUrl = null;

        Http::fake(function ($request) use (&$capturedQuery, &$capturedUrl) {
            if (str_contains($request->url(), 'oauth2.googleapis.com/token')) {
                return Http::response(['access_token' => 'access-token'], 200);
            }

            $capturedUrl = $request->url();
            $capturedQuery = $request->data()['query'] ?? null;

            return Http::response([['results' => [[
                'segments' => ['date' => '2026-05-10'],
                'campaign' => ['id' => '9007199254740993', 'name' => 'Campaña simulada', 'status' => 'ENABLED'],
                'metrics' => ['costMicros' => '123456789', 'impressions' => '1000', 'clicks' => '25'],
            ]]]], 200);
        });

        $rows = app(GoogleAdsClient::class)->searchDailyMetrics(
            '1234567890',
            CarbonImmutable::parse('2026-05-01'),
            CarbonImmutable::parse('2026-05-31'),
        );

        $this->assertStringContainsString('/v25/customers/1234567890/googleAds:searchStream', $capturedUrl);
        $this->assertSame('9007199254740993', $rows[0]['campaign']['id']);
        $this->assertSame('123456789', $rows[0]['metrics']['costMicros']);
        $this->assertStringContainsString('FROM campaign', $capturedQuery);
        $this->assertStringNotContainsString('FROM ad_group', $capturedQuery);
        $this->assertStringContainsString('campaign.advertising_channel_type', $capturedQuery);
        $this->assertStringContainsString('metrics.cost_micros', $capturedQuery);
        $this->assertStringContainsString('campaign.start_date_time', $capturedQuery);
        $this->assertStringContainsString('campaign.end_date_time', $capturedQuery);
        $this->assertStringNotContainsString('campaign.start_date,', $capturedQuery);
        $this->assertStringNotContainsString('campaign.end_date,', $capturedQuery);
        $this->assertStringNotContainsString('advertising_channel_type IN', $capturedQuery);
    }

    public function test_google_v25_economic_dates_keep_provider_day_and_existing_metric_semantics(): void
    {
        config()->set('services.google_ads.developer_token', 'synthetic');
        config()->set('services.google_ads.client_id', 'synthetic');
        config()->set('services.google_ads.client_secret', 'synthetic');
        config()->set('services.google_ads.refresh_token', 'synthetic');
        config()->set('services.google_ads.customer_ids', ['1234567890']);
        Http::preventStrayRequests();
        Http::fake(function ($request) {
            if (str_contains($request->url(), 'oauth2.googleapis.com/token')) {
                return Http::response(['access_token' => 'synthetic']);
            }
            if (str_contains($request['query'], 'FROM ad_group_ad')) {
                return Http::response([['results' => []]]);
            }

            return Http::response([['results' => [
                ['segments' => ['date' => '2026-05-10'], 'campaign' => [
                    'id' => '9007199254740993', 'name' => 'Inicio y fin', 'status' => 'ENABLED',
                    'startDateTime' => '2026-05-01 00:00:00', 'endDateTime' => '2026-05-31 23:59:59',
                ], 'metrics' => ['costMicros' => '123456789', 'impressions' => '1000', 'clicks' => '25',
                    'conversions' => '1', 'allConversions' => '1.5']],
                ['segments' => ['date' => '2026-05-10'], 'campaign' => [
                    'id' => '9007199254740994', 'name' => 'Sin fin', 'status' => 'PAUSED',
                    'startDateTime' => null,
                ], 'metrics' => ['costMicros' => '0', 'impressions' => '0', 'clicks' => '0', 'conversions' => '2.5']],
            ]]]);
        });

        $result = app(GoogleCampaignSyncService::class)->sync(
            CarbonImmutable::parse('2026-05-01'), CarbonImmutable::parse('2026-06-01')
        );

        $this->assertSame(2, $result['saved']);
        $this->assertSame([], $result['warnings']);
        $first = CampaignPlatformDailyMetric::query()->where('campaign_id', '9007199254740993')->firstOrFail();
        $second = CampaignPlatformDailyMetric::query()->where('campaign_id', '9007199254740994')->firstOrFail();
        $this->assertSame('2026-05-10', $first->metric_date->toDateString());
        $this->assertSame('2026-05-01', $first->campaign_start_date->toDateString());
        $this->assertSame('2026-05-31', $first->campaign_end_date->toDateString());
        $this->assertEquals(123.46, $first->spend);
        $this->assertSame(1000, $first->impressions);
        $this->assertSame(25, $first->clicks);
        $this->assertEquals(1.5, $first->platform_conversions);
        $this->assertNull($second->campaign_start_date);
        $this->assertNull($second->campaign_end_date);
        $this->assertEquals(2.5, $second->platform_conversions);
    }

    public function test_google_invalid_v25_datetime_rolls_back_existing_metrics(): void
    {
        CampaignPlatformDailyMetric::query()->create($this->metricRow([
            'platform' => 'google_ads', 'account_id' => '1234567890', 'campaign_id' => '123',
            'metric_date' => '2026-05-10', 'spend' => 42,
        ]));
        $before = DB::table('campaign_platform_daily_metrics')->orderBy('id')->get()->toJson();
        config()->set('services.google_ads.developer_token', 'synthetic');
        config()->set('services.google_ads.client_id', 'synthetic');
        config()->set('services.google_ads.client_secret', 'synthetic');
        config()->set('services.google_ads.refresh_token', 'synthetic');
        config()->set('services.google_ads.customer_ids', ['1234567890']);
        Http::preventStrayRequests();
        Http::fake(function ($request) {
            if (str_contains($request->url(), 'oauth2.googleapis.com/token')) {
                return Http::response(['access_token' => 'synthetic']);
            }
            if (str_contains($request['query'], 'FROM ad_group_ad')) {
                return Http::response([['results' => []]]);
            }

            return Http::response([['results' => [[
                'segments' => ['date' => '2026-05-10'], 'campaign' => [
                    'id' => '123', 'name' => 'Fecha inválida', 'status' => 'ENABLED',
                    'startDateTime' => '2026-02-30 00:00:00', 'endDateTime' => '2026-05-31 24:00:00',
                ], 'metrics' => ['costMicros' => '99999999'],
            ]]]]);
        });

        try {
            app(GoogleCampaignSyncService::class)->sync(
                CarbonImmutable::parse('2026-05-01'), CarbonImmutable::parse('2026-06-01')
            );
            $this->fail('La fecha inválida debe abortar la cuenta.');
        } catch (\RuntimeException $exception) {
            $this->assertSame('Fecha de campaña Google Ads no válida.', $exception->getMessage());
        }
        $this->assertSame($before, DB::table('campaign_platform_daily_metrics')->orderBy('id')->get()->toJson());
    }

    public function test_google_incomplete_success_response_preserves_previous_investment(): void
    {
        CampaignPlatformDailyMetric::query()->create($this->metricRow([
            'platform' => 'google_ads', 'account_id' => '1234567890', 'campaign_id' => '123',
            'metric_date' => '2026-05-10', 'spend' => 42,
        ]));
        $before = DB::table('campaign_platform_daily_metrics')->orderBy('id')->get()->toJson();
        config()->set('services.google_ads.developer_token', 'synthetic');
        config()->set('services.google_ads.client_id', 'synthetic');
        config()->set('services.google_ads.client_secret', 'synthetic');
        config()->set('services.google_ads.refresh_token', 'synthetic');
        config()->set('services.google_ads.customer_ids', ['1234567890']);
        Http::preventStrayRequests();
        Http::fake([
            'oauth2.googleapis.com/*' => Http::response(['access_token' => 'synthetic']),
            'googleads.googleapis.com/*' => Http::response([['unexpected' => 'missing results']], 200),
        ]);

        $result = app(GoogleCampaignSyncService::class)->sync(
            CarbonImmutable::parse('2026-05-01'), CarbonImmutable::parse('2026-06-01')
        );

        $this->assertSame(0, $result['saved']);
        $this->assertCount(1, $result['warnings']);
        $this->assertStringNotContainsString('missing results', json_encode($result));
        $this->assertSame($before, DB::table('campaign_platform_daily_metrics')->orderBy('id')->get()->toJson());
    }

    public function test_google_valid_empty_stream_saves_no_metrics(): void
    {
        config()->set('services.google_ads.developer_token', 'synthetic');
        config()->set('services.google_ads.client_id', 'synthetic');
        config()->set('services.google_ads.client_secret', 'synthetic');
        config()->set('services.google_ads.refresh_token', 'synthetic');
        config()->set('services.google_ads.customer_ids', ['1234567890']);
        Http::preventStrayRequests();
        Http::fake([
            'oauth2.googleapis.com/*' => Http::response(['access_token' => 'synthetic']),
            'googleads.googleapis.com/*' => Http::response([['results' => []]]),
        ]);

        $result = app(GoogleCampaignSyncService::class)->sync(
            CarbonImmutable::parse('2026-05-01'), CarbonImmutable::parse('2026-06-01')
        );

        $this->assertSame(0, $result['saved']);
        $this->assertSame([], $result['warnings']);
        $this->assertDatabaseCount('campaign_platform_daily_metrics', 0);
    }

    public function test_google_unsupported_version_is_a_sanitized_sync_failure_without_economic_writes(): void
    {
        $metricsBefore = DB::table('campaign_platform_daily_metrics')->orderBy('id')->get()->toJson();
        config()->set('services.google_ads.developer_token', 'synthetic-developer-token');
        config()->set('services.google_ads.client_id', 'synthetic-client');
        config()->set('services.google_ads.client_secret', 'synthetic-secret');
        config()->set('services.google_ads.refresh_token', 'synthetic-refresh');
        config()->set('services.google_ads.customer_ids', ['1234567890']);

        Http::preventStrayRequests();
        Http::fake([
            'oauth2.googleapis.com/*' => Http::response(['access_token' => 'synthetic-access'], 200),
            'googleads.googleapis.com/*' => Http::response([
                'error' => ['status' => 'UNSUPPORTED_VERSION', 'message' => 'synthetic-access'],
            ], 400),
        ]);

        $result = app(GoogleCampaignSyncService::class)->sync(
            CarbonImmutable::parse('2026-05-01'), CarbonImmutable::parse('2026-05-31')
        );

        $this->assertTrue($result['configured']);
        $this->assertSame(0, $result['processed']);
        $this->assertSame(0, $result['saved']);
        $this->assertCount(1, $result['warnings']);
        $this->assertStringContainsString('No se ha podido actualizar', $result['warnings'][0]);
        $this->assertStringNotContainsString('synthetic-access', json_encode($result));
        $this->assertSame($metricsBefore, DB::table('campaign_platform_daily_metrics')->orderBy('id')->get()->toJson());
    }

    public function test_una_campana_sugerida_por_nombre_solo_sale_del_kpi_tras_clasificacion_explicita(): void
    {
        CampaignPlatformDailyMetric::query()->create($this->metricRow([
            'campaign_id' => 'campaign-test-explicit',
            'campaign_name' => 'promotion-prueba',
            'spend' => 250,
        ]));

        $before = $this->getJson('/informes/campanas/data/summary?'.$this->campaignQuery().'&campaign_status=')
            ->assertOk()
            ->json();
        $this->assertSame(250, $before['kpis']['spend']);
        $this->assertTrue($before['campaigns'][0]['test_name_candidate']);
        $this->assertSame('pending_review', $before['campaigns'][0]['operational_classification']);

        config()->set('services.informes_auth.enabled', true);
        $admin = ReportUser::query()->create([
            'name' => 'IT Auditor',
            'email' => 'it-auditor@example.test',
            'password' => 'secret-password',
            'role' => ReportUser::ROLE_ADMIN,
            'is_active' => true,
        ]);
        $session = [
            'informes_authenticated' => true,
            'report_user_id' => $admin->id,
            'report_user_role' => ReportUser::ROLE_ADMIN,
            'report_user_email' => $admin->email,
        ];

        $this->withSession($session)->postJson('/informes/campanas/classifications', [
            'platform' => 'meta',
            'account_id' => '404401023373564',
            'campaign_id' => 'campaign-test-explicit',
            'classification' => 'test',
            'reason' => 'Campana de prueba confirmada por Marketing.',
        ])->assertOk();

        $this->withSession($session)->postJson('/informes/campanas/classifications', [
            'platform' => 'salesforce',
            'campaign_id' => 'artificial-origin',
            'classification' => 'real',
            'reason' => 'No debe registrarse como campana publicitaria.',
        ])->assertUnprocessable();
        $this->assertSame(1, DB::table('campaign_operational_classifications')->count());

        $after = $this->withSession($session)
            ->getJson('/informes/campanas/data/summary?'.$this->campaignQuery().'&campaign_status=')
            ->assertOk()
            ->json();
        $this->assertSame(0, $after['kpis']['spend']);
        $this->assertCount(1, $after['campaign_universes']['test']);
        $this->assertSame($admin->id, DB::table('campaign_operational_classifications')->value('classified_by'));
    }

    public function test_google_ads_inventario_auditable_consulta_anuncio_y_ad_group(): void
    {
        config()->set('services.google_ads.developer_token', 'dev-token');
        config()->set('services.google_ads.client_id', 'client-id');
        config()->set('services.google_ads.client_secret', 'client-secret');
        config()->set('services.google_ads.refresh_token', 'refresh-token');
        config()->set('services.google_ads.customer_ids', ['1234567890']);

        $capturedQuery = null;
        $capturedUrl = null;
        Http::fake(function ($request) use (&$capturedQuery, &$capturedUrl) {
            if (str_contains($request->url(), 'oauth2.googleapis.com/token')) {
                return Http::response(['access_token' => 'access-token'], 200);
            }

            $capturedUrl = $request->url();
            $capturedQuery = $request->data()['query'] ?? null;

            return Http::response([['results' => []]], 200);
        });

        app(GoogleAdsClient::class)->searchAttributionIdentifiers('1234567890');

        $this->assertStringContainsString('/v25/customers/1234567890/googleAds:searchStream', $capturedUrl);
        $this->assertStringContainsString('FROM ad_group_ad', $capturedQuery);
        $this->assertStringContainsString('ad_group.id', $capturedQuery);
        $this->assertStringContainsString('ad_group_ad.ad.id', $capturedQuery);
        $this->assertStringContainsString('campaign.id', $capturedQuery);
    }

    public function test_venta_y_tasacion_separan_inversion_impresiones_y_clicks(): void
    {
        CampaignPlatformDailyMetric::query()->create($this->metricRow([
            'platform' => 'google_ads',
            'metric_date' => '2026-05-10',
            'campaign_id' => 'venta-1',
            'campaign_name' => 'VENTAS 1',
            'campaign_status' => 'ENABLED',
            'spend' => 100,
            'impressions' => 1000,
            'clicks' => 100,
        ]));

        CampaignPlatformDailyMetric::query()->create($this->metricRow([
            'platform' => 'google_ads',
            'metric_date' => '2026-05-10',
            'campaign_id' => 'tasacion-1',
            'campaign_name' => 'TASADOR LANDING SEARCH 1',
            'campaign_status' => 'ENABLED',
            'spend' => 25,
            'impressions' => 250,
            'clicks' => 25,
        ]));

        $baseQuery = 'start_date=2026-05-01&end_date=2026-05-31&campaign_status=active';

        $venta = $this->getJson('/informes/campanas/data/summary?'.$baseQuery.'&context=venta')
            ->assertOk()
            ->json('kpis');
        $tasacion = $this->getJson('/informes/campanas/data/summary?'.$baseQuery.'&context=tasacion')
            ->assertOk()
            ->json('kpis');

        $this->assertSame(100, (int) $venta['spend']);
        $this->assertSame(1000, (int) $venta['impressions']);
        $this->assertSame(100, (int) $venta['clicks']);
        $this->assertSame(25, (int) $tasacion['spend']);
        $this->assertSame(250, (int) $tasacion['impressions']);
        $this->assertSame(25, (int) $tasacion['clicks']);

        $all = $this->getJson('/informes/campanas/data/summary?'.$baseQuery.'&context=all')
            ->assertOk()
            ->json('kpis');

        $this->assertSame(125, (int) $all['spend']);
        $this->assertSame(1250, (int) $all['impressions']);
        $this->assertSame(125, (int) $all['clicks']);

        $ventaRows = $this->getJson('/informes/campanas/data/campaigns?'.$baseQuery.'&context=venta')
            ->assertOk()
            ->json('items');
        $tasacionRows = $this->getJson('/informes/campanas/data/campaigns?'.$baseQuery.'&context=tasacion')
            ->assertOk()
            ->json('items');

        $this->assertSame(['VENTAS 1'], array_column($ventaRows, 'campaign_name'));
        $this->assertSame(['TASADOR LANDING SEARCH 1'], array_column($tasacionRows, 'campaign_name'));
    }

    public function test_venta_agrupa_todas_las_subcategorias_y_ventas_filtra_solo_venta(): void
    {
        CampaignPlatformDailyMetric::query()->create($this->metricRow([
            'campaign_id' => 'venta-real',
            'campaign_name' => 'Venta real',
            'spend' => 100,
        ]));

        CampaignPlatformDailyMetric::query()->create($this->metricRow([
            'campaign_id' => 'expo-real',
            'campaign_name' => 'Exposicion real',
            'spend' => 50,
        ]));

        CampaignPlatformDailyMetric::query()->create($this->metricRow([
            'campaign_id' => 'branding-real',
            'campaign_name' => 'Branding real',
            'spend' => 20,
        ]));

        CampaignPlatformDailyMetric::query()->create($this->metricRow([
            'campaign_id' => 'otros-real',
            'campaign_name' => 'Otros real',
            'spend' => 10,
        ]));

        DB::table('campaign_lead_attributions')->insert([
            $this->attributionRow([
                'interest_id' => '00Q-venta-real',
                'campaign_id' => 'venta-real',
                'campaign_name' => 'Venta real',
                'source_campaign_name' => 'Venta real',
                'campaign_type' => 'venta',
            ]),
            $this->attributionRow([
                'interest_id' => '00Q-expo-real',
                'campaign_id' => 'expo-real',
                'campaign_name' => 'Exposicion real',
                'source_campaign_name' => 'Exposicion real',
                'campaign_type' => 'exposicion',
            ]),
            $this->attributionRow([
                'interest_id' => '00Q-branding-real',
                'campaign_id' => 'branding-real',
                'campaign_name' => 'Branding real',
                'source_campaign_name' => 'Branding real',
                'campaign_type' => 'branding',
            ]),
            $this->attributionRow([
                'interest_id' => '00Q-otros-real',
                'campaign_id' => 'otros-real',
                'campaign_name' => 'Otros real',
                'source_campaign_name' => 'Otros real',
                'campaign_type' => 'otros',
            ]),
        ]);

        $baseQuery = 'start_date=2026-05-01&end_date=2026-05-31&campaign_status=active';

        $venta = $this->getJson('/informes/campanas/data/summary?'.$baseQuery.'&context=venta')
            ->assertOk()
            ->json('kpis');
        $ventas = $this->getJson('/informes/campanas/data/summary?'.$baseQuery.'&context=ventas')
            ->assertOk()
            ->json('kpis');

        $this->assertSame(180, (int) $venta['spend']);
        $this->assertSame(100, (int) $ventas['spend']);

        $ventaRows = $this->getJson('/informes/campanas/data/campaigns?'.$baseQuery.'&context=venta')
            ->assertOk()
            ->json('items');
        $ventasRows = $this->getJson('/informes/campanas/data/campaigns?'.$baseQuery.'&context=ventas')
            ->assertOk()
            ->json('items');

        $this->assertEqualsCanonicalizing(
            ['Venta real', 'Exposicion real', 'Branding real', 'Otros real'],
            array_column($ventaRows, 'campaign_name')
        );
        $this->assertSame(['Venta real'], array_column($ventasRows, 'campaign_name'));
    }

    public function test_atribucion_y_kpis_agregan_campaigns_sin_datos_personales(): void
    {
        CampaignPlatformDailyMetric::query()->create($this->metricRow([
            'platform' => 'meta',
            'account_id' => '404401023373564',
            'metric_date' => '2026-05-10',
            'campaign_id' => 'camp-1',
            'campaign_name' => 'Spring Sale',
            'ad_id' => 'ad-1',
            'spend' => 200,
            'impressions' => 1000,
            'clicks' => 100,
            'platform_leads' => 8,
        ]));

        SalesforceLead::query()->create([
            'salesforce_id' => '00Q-1',
            'name' => 'Lead Privado',
            'created_date' => '2026-05-10 10:00:00',
            'status' => 'Convertido',
            'record_type_name' => 'Venta',
            'owner_id' => '005-real',
            'owner_name' => 'Comercial Real',
            'persona_que_trabajo_id' => '005-real',
            'persona_que_trabajo_name' => 'Comercial Real',
            'fuente_origen' => 'Meta',
            'medio_origen' => 'Paid Social',
            'campaign_acquired' => 'Spring Sale',
            'acquired_id' => 'ad-1',
            'content_acquired' => 'creative-1',
            'vehicle_interest' => 'Vehiculo A',
            'phone' => '600 000 001',
            'email' => 'cliente@example.com',
            'is_converted' => true,
            'converted_opportunity_id' => '006-1',
            'portal_text' => 'Meta',
            'medio_nuevo' => 'Formulario',
            'delegacion_encargada_text' => 'Alcobendas',
        ]);

        SalesforceLead::query()->create([
            'salesforce_id' => '00Q-invalid',
            'name' => 'Lead Sin Campana',
            'created_date' => '2026-05-10 11:00:00',
            'status' => 'Potencial',
            'record_type_name' => 'Venta',
            'owner_id' => '005-real',
            'owner_name' => 'Comercial Real',
            'campaign_acquired' => 'none',
            'portal_text' => 'Meta',
            'medio_nuevo' => 'Formulario',
            'delegacion_encargada_text' => 'Alcobendas',
        ]);

        SalesforceOpportunity::query()->create([
            'salesforce_id' => '006-1',
            'name' => 'Oportunidad 1',
            'created_date' => '2026-05-11 10:00:00',
            'record_type_name' => 'Venta',
            'stage_name' => 'Contrato',
            'owner_id' => '005-real',
            'owner_name' => 'Comercial Real',
            'owner_delegation' => 'Alcobendas',
            'account_phone' => '+34 600 000 001',
            'account_person_email' => 'cliente@example.com',
            'portal_resolved' => 'Meta',
            'portal_resolution_source' => 'lead',
            'portal_resolution_lead_id' => '00Q-1',
            'reservation' => true,
            'reservation_date' => '2026-05-12',
            'cv_signed' => true,
            'cv_signed_date' => '2026-05-15',
            'amount' => 12000,
        ]);

        app(CampaignAttributionBuilderService::class)->build(
            CarbonImmutable::parse('2026-05-01'),
            CarbonImmutable::parse('2026-06-01')
        );

        $this->assertSame(1, CampaignAttribution::query()->count());
        $this->assertDatabaseHas('campaign_attributions', [
            'interest_id' => '00Q-1',
            'opportunity_id' => '006-1',
            'campaign_id' => 'camp-1',
            'campaign_name' => 'Spring Sale',
            'attribution_method' => 'ad_id_match',
            'attribution_confidence' => 'high',
            'match_status' => 'Cruzada por ID',
            'campaign_source_type' => 'platform_campaign',
            'has_opportunity' => true,
            'has_reservation' => true,
            'has_sale' => true,
            'sale_amount' => 12000,
        ]);
        $this->assertDatabaseHas('campaign_lead_attributions', [
            'interest_id' => '00Q-1',
            'campaign_id' => 'camp-1',
            'attribution_method' => 'ad_id_match',
            'attribution_confidence' => 'high',
            'match_status' => 'Cruzada por ID',
            'campaign_source_type' => 'platform_campaign',
        ]);

        $query = $this->campaignQuery();

        $summary = $this->getJson('/informes/campanas/data/summary?'.$query)
            ->assertOk()
            ->assertJsonPath('kpis.leads_salesforce', 1)
            ->assertJsonPath('kpis.platform_leads', 8)
            ->assertJsonPath('kpis.opportunities', 1)
            ->assertJsonPath('kpis.reservations', 1)
            ->assertJsonPath('kpis.sales', 1)
            ->assertJsonPath('kpis.sale_amount', 12000)
            ->assertJsonPath('kpis.roas', 60)
            ->assertJsonPath('kpis.estimated_roi', 59)
            ->assertJsonStructure([
                'charts' => ['daily_evolution', 'funnel', 'platforms'],
                'daily_investment_leads',
                'daily_results',
                'platform_comparison',
                'review_campaigns',
                'diagnostics' => [
                    'platform_campaigns',
                    'salesforce_origins',
                    'crossed_campaigns',
                    'salesforce_only_by_campaign',
                    'salesforce_only_by_origin',
                ],
            ])
            ->json('kpis');
        $this->assertEquals(200.0, $summary['spend']);

        $campaign = $this->getJson('/informes/campanas/data/campaigns?'.$query)
            ->assertOk()
            ->assertJsonPath('items.0.campaign_name', 'Spring Sale')
            ->assertJsonPath('items.0.match_status', 'Cruzada por ID')
            ->assertJsonPath('items.0.campaign_source_type', 'platform_campaign')
            ->assertJsonPath('items.0.leads_salesforce', 1)
            ->json('items.0');
        $this->assertEquals(200.0, $campaign['cost_per_lead']);

        $csv = $this->get('/informes/campanas/export/campaigns.csv?'.$query)
            ->assertOk()
            ->streamedContent();

        $this->assertStringContainsString('Spring Sale', $csv);
        $this->assertStringContainsString('ID adquirido', $csv);
        $this->assertStringNotContainsString('Tipo', $csv);
        $this->assertStringNotContainsString('Estado de cruce', $csv);
        $this->assertStringNotContainsString('Campana plataforma', $csv);
        $this->assertStringNotContainsString('cliente@example.com', $csv);
        $this->assertStringNotContainsString('600 000 001', $csv);
        $this->assertStringNotContainsString('Lead Privado', $csv);
    }

    public function test_comparativa_venta_conserva_atribuciones_google_de_tipo_mixto(): void
    {
        CampaignPlatformDailyMetric::query()->create($this->metricRow([
            'platform' => 'google_ads', 'account_id' => '8747183148',
            'campaign_id' => 'google-venta-1', 'campaign_name' => 'Google Venta',
            'campaign_effective_status' => null, 'spend' => 125,
        ]));

        DB::table('campaign_lead_attributions')->insert([
            $this->attributionRow([
                'interest_id' => '00Q-google-tasacion', 'platform' => 'google_ads',
                'campaign_id' => 'google-venta-1', 'campaign_name' => 'Google Venta',
                'source_campaign_name' => 'Tasador Landing', 'campaign_type' => 'tasacion',
                'has_opportunity' => false, 'sold_amount' => null, 'is_ambiguous' => false,
            ]),
            $this->attributionRow([
                'interest_id' => '00Q-google-venta', 'platform' => 'google_ads',
                'campaign_id' => 'google-venta-1', 'campaign_name' => 'Google Venta',
                'source_campaign_name' => 'Google Venta', 'campaign_type' => 'venta',
                'opportunity_id' => '006-google-venta', 'has_opportunity' => true,
                'has_reservation' => true, 'has_sale' => true, 'sold_amount' => 5000,
                'is_ambiguous' => false,
            ]),
        ]);
        CampaignAttribution::query()->create([
            'interest_id' => '00Q-google-venta', 'opportunity_id' => '006-google-venta',
            'platform' => 'google_ads', 'campaign_id' => 'google-venta-1',
            'campaign_name' => 'Google Venta', 'campaign_acquired' => 'Google Venta',
            'campaign_source_type' => 'platform_campaign', 'attribution_method' => 'campaign_id_match',
            'attribution_confidence' => 'high', 'match_status' => 'Cruzada por ID',
            'interest_functional_created_at' => '2026-05-10 10:00:00',
        ]);

        $query = $this->campaignQuery().'&context=venta';
        $summary = $this->getJson('/informes/campanas/data/summary?'.$query)->assertOk()->json();
        $google = collect($summary['platform_comparison'])->firstWhere('platform', 'google_ads');
        $detail = $this->getJson('/informes/campanas/data/campaigns?'.$query)->assertOk()->json('items.0');

        $this->assertNotNull($google);
        $this->assertEquals(125.0, $google['spend']);
        $this->assertSame(1, $google['leads_salesforce']);
        $this->assertSame(1, $google['opportunities']);
        $this->assertSame(1, $google['sales']);
        $this->assertSame(1, $summary['kpis']['leads_salesforce']);
        $this->assertSame(1, $summary['kpis']['sales']);
        $this->assertSame(1, $detail['leads_salesforce']);
        $this->assertSame(1, $detail['sales']);
    }

    public function test_comparativa_no_inventa_intereses_google_y_conserva_meta(): void
    {
        CampaignPlatformDailyMetric::query()->create($this->metricRow([
            'platform' => 'google_ads', 'account_id' => '8747183148',
            'campaign_id' => 'google-sin-intereses', 'campaign_name' => 'Google Venta',
            'campaign_effective_status' => null, 'spend' => 90,
        ]));
        CampaignPlatformDailyMetric::query()->create($this->metricRow([
            'platform' => 'meta', 'campaign_id' => 'meta-con-venta',
            'campaign_name' => 'Meta Venta', 'spend' => 60,
        ]));
        DB::table('campaign_lead_attributions')->insert($this->attributionRow([
            'interest_id' => '00Q-meta-venta', 'platform' => 'meta',
            'campaign_id' => 'meta-con-venta', 'campaign_name' => 'Meta Venta',
            'source_campaign_name' => 'Meta Venta', 'is_ambiguous' => false,
            'opportunity_id' => '006-meta-venta', 'has_opportunity' => true, 'has_sale' => true,
        ]));

        $summary = $this->getJson('/informes/campanas/data/summary?'.$this->campaignQuery().'&context=venta')
            ->assertOk()->json();
        $google = collect($summary['platform_comparison'])->firstWhere('platform', 'google_ads');
        $meta = collect($summary['platform_comparison'])->firstWhere('platform', 'meta');

        $this->assertNotNull($google);
        $this->assertEquals(90.0, $google['spend']);
        $this->assertSame(0, $google['leads_salesforce']);
        $this->assertSame(0, $google['opportunities']);
        $this->assertSame(0, $google['sales']);
        $this->assertSame(1, $meta['leads_salesforce']);
        $this->assertSame(1, $meta['sales']);
        $this->assertSame(1, $summary['kpis']['leads_salesforce']);
        $this->assertSame(1, $summary['kpis']['sales']);
    }

    public function test_tasacion_usa_both_match_y_first_touch_account_sin_pii(): void
    {
        CampaignPlatformDailyMetric::query()->create($this->metricRow([
            'platform' => 'google_ads',
            'metric_date' => '2026-05-10',
            'account_id' => '8747183148',
            'campaign_id' => 'tasacion-search-1',
            'campaign_name' => 'TASADOR LANDING SEARCH 1',
            'spend' => 100,
            'impressions' => 1000,
            'clicks' => 100,
        ]));

        $leadRows = [
            [
                'salesforce_id' => '00Q-tasacion-direct',
                'name' => 'Lead Tasacion Directo',
                'phone' => '600000001',
                'email' => 'directo@example.com',
                'converted_opportunity_id' => '006-tasacion-direct',
            ],
            [
                'salesforce_id' => '00Q-tasacion-account',
                'name' => 'Lead Tasacion Cuenta',
                'phone' => '600000002',
                'email' => 'cuenta@example.com',
                'converted_account_id' => '001-tasacion-account',
            ],
            [
                'salesforce_id' => '00Q-tasacion-contact',
                'name' => 'Lead Tasacion Contacto',
                'phone' => '600 000 003',
                'email' => 'contacto@example.com',
            ],
            [
                'salesforce_id' => '00Q-tasacion-name',
                'name' => 'Lead Tasacion Nombre',
                'phone' => '+34 600 000 004',
                'email' => 'nombre@example.com',
            ],
        ];

        foreach ($leadRows as $index => $overrides) {
            SalesforceLead::query()->create(array_merge([
                'created_date' => '2026-05-10 '.sprintf('%02d', 10 + $index).':00:00',
                'status' => 'Convertido',
                'record_type_name' => 'Tasación',
                'owner_id' => '005-real',
                'owner_name' => 'Comercial Real',
                'campaign_acquired' => 'TASADOR LANDING SEARCH 1',
                'fuente_origen' => 'Google Ads',
                'medio_origen' => 'CPC',
                'portal_text' => 'Google Ads',
                'medio_nuevo' => 'Formulario',
                'delegacion_encargada_text' => 'Alcobendas',
            ], $overrides));
        }

        $opportunityRows = [
            [
                'salesforce_id' => '006-tasacion-direct',
                'name' => 'Contrato directo',
                'account_id' => '001-direct',
                'account_phone' => '600000001',
                'account_person_email' => 'directo@example.com',
            ],
            [
                'salesforce_id' => '006-tasacion-account',
                'name' => 'Contrato por cuenta convertida',
                'account_id' => '001-tasacion-account',
                'account_phone' => '699999999',
                'account_person_email' => 'otra-persona@example.com',
            ],
            [
                'salesforce_id' => '006-tasacion-contact',
                'name' => 'Contrato por contacto de cuenta',
                'account_id' => '001-contact',
                'account_phone' => '+34 600 000 003',
                'account_company_email' => 'contacto@example.com',
            ],
            [
                'salesforce_id' => '006-tasacion-name',
                'name' => 'Nueva Oportunidad de : Cliente 600000004 nombre@example.com',
                'account_id' => '001-name',
                'account_phone' => null,
                'account_person_email' => null,
                'account_company_email' => null,
            ],
        ];

        foreach ($opportunityRows as $index => $overrides) {
            SalesforceOpportunity::query()->create(array_merge([
                'created_date' => '2026-05-11 '.sprintf('%02d', 10 + $index).':00:00',
                'record_type_name' => 'Tasación',
                'stage_name' => 'Generar contrato',
                'reservation' => false,
                'cv_signed' => true,
                'cv_signed_date' => '2026-05-15',
                'opo_for_importe_total' => -10000,
            ], $overrides));
        }

        app(CampaignAttributionBuilderService::class)->build(
            CarbonImmutable::parse('2026-05-01'),
            CarbonImmutable::parse('2026-06-01')
        );

        $this->assertSame(2, DB::table('campaign_lead_attributions')->where('has_purchase', true)->count());

        $this->assertDatabaseHas('campaign_attributions', [
            'interest_id' => '00Q-tasacion-direct',
            'opportunity_id' => '006-tasacion-direct',
            'opportunity_attribution_method' => 'both_match',
        ]);
        $this->assertDatabaseHas('campaign_attributions', [
            'interest_id' => '00Q-tasacion-account',
            'opportunity_id' => '006-tasacion-account',
            'opportunity_attribution_method' => 'account_first_touch',
        ]);
        $this->assertDatabaseMissing('campaign_attributions', [
            'interest_id' => '00Q-tasacion-contact',
            'opportunity_id' => '006-tasacion-contact',
        ]);
        $this->assertDatabaseMissing('campaign_attributions', [
            'interest_id' => '00Q-tasacion-name',
            'opportunity_id' => '006-tasacion-name',
        ]);

        $this->getJson('/informes/campanas/data/summary?'.$this->campaignQuery().'&context=tasacion')
            ->assertOk()
            ->assertJsonPath('kpis.purchases', 2);
    }

    public function test_tasacion_cuenta_varias_oportunidades_de_la_misma_cuenta_sin_duplicar_leads(): void
    {
        CampaignPlatformDailyMetric::query()->create($this->metricRow([
            'platform' => 'google_ads',
            'metric_date' => '2026-05-10',
            'account_id' => '8747183148',
            'campaign_id' => 'tasacion-search-multi',
            'campaign_name' => 'TASADOR LANDING SEARCH 1',
            'spend' => 120,
            'impressions' => 1200,
            'clicks' => 120,
        ]));

        SalesforceLead::query()->create([
            'salesforce_id' => '00Q-tasacion-multi',
            'name' => 'Lead Tasacion Multiple',
            'created_date' => '2026-05-10 10:00:00',
            'status' => 'Convertido',
            'record_type_name' => 'Tasacion',
            'owner_id' => '005-real',
            'owner_name' => 'Comercial Real',
            'campaign_acquired' => 'TASADOR LANDING SEARCH 1',
            'fuente_origen' => 'Google Ads',
            'medio_origen' => 'CPC',
            'email' => 'multi@example.com',
            'phone' => '600000111',
            'converted_account_id' => '001-tasacion-multi',
        ]);

        foreach ([
            '006-tasacion-multi-1',
            '006-tasacion-multi-2',
        ] as $index => $salesforceId) {
            SalesforceOpportunity::query()->create([
                'salesforce_id' => $salesforceId,
                'name' => 'Contrato tasacion multiple '.($index + 1),
                'created_date' => '2026-05-1'.($index + 1).' 10:00:00',
                'record_type_name' => 'Tasacion',
                'stage_name' => 'Generar contrato',
                'account_id' => '001-tasacion-multi',
                'reservation' => false,
                'cv_signed' => true,
                'cv_signed_date' => '2026-05-20',
                'opo_for_importe_total' => -5000,
            ]);
        }

        app(CampaignAttributionBuilderService::class)->build(
            CarbonImmutable::parse('2026-05-01'),
            CarbonImmutable::parse('2026-06-01')
        );

        $this->assertSame(2, DB::table('campaign_lead_attributions')->where('interest_id', '00Q-tasacion-multi')->count());
        $this->assertSame(2, DB::table('campaign_lead_attributions')->where('interest_id', '00Q-tasacion-multi')->where('has_purchase', true)->count());

        $this->getJson('/informes/campanas/data/summary?'.$this->campaignQuery().'&context=tasacion')
            ->assertOk()
            ->assertJsonPath('kpis.leads_salesforce', 1)
            ->assertJsonPath('kpis.opportunities', 2)
            ->assertJsonPath('kpis.purchases', 2);
    }

    public function test_meta_instantforms_se_agrupa_como_formulario_directo_meta_y_cuenta_como_venta(): void
    {
        CampaignPlatformDailyMetric::query()->create($this->metricRow([
            'platform' => 'meta',
            'metric_date' => '2026-05-10',
            'campaign_id' => 'meta-if-1',
            'campaign_name' => 'Prospeccion InstantForms Mayo',
            'spend' => 200,
            'impressions' => 1000,
            'clicks' => 100,
        ]));

        CampaignPlatformDailyMetric::query()->create($this->metricRow([
            'platform' => 'meta',
            'metric_date' => '2026-05-11',
            'campaign_id' => 'meta-if-2',
            'campaign_name' => 'Remarketing InstantForms Mayo',
            'spend' => 300,
            'impressions' => 1200,
            'clicks' => 90,
        ]));

        SalesforceLead::query()->create([
            'salesforce_id' => '00Q-meta-direct-1',
            'name' => 'Lead Meta Directo 1',
            'created_date' => '2026-05-10 10:00:00',
            'status' => 'Potencial',
            'record_type_name' => 'Venta',
            'owner_id' => '005-real',
            'owner_name' => 'Comercial Real',
            'fuente_origen' => 'Facebook',
            'portal_text' => 'Meta',
            'campaign_acquired' => null,
        ]);

        SalesforceLead::query()->create([
            'salesforce_id' => '00Q-meta-direct-2',
            'name' => 'Lead Meta Directo 2',
            'created_date' => '2026-05-11 10:00:00',
            'status' => 'Potencial',
            'record_type_name' => 'Venta',
            'owner_id' => '005-real',
            'owner_name' => 'Comercial Real',
            'fuente_origen' => 'Facebook',
            'portal_text' => 'Meta',
            'campaign_acquired' => 'Prospeccion InstantForms Mayo',
        ]);

        app(CampaignAttributionBuilderService::class)->build(
            CarbonImmutable::parse('2026-05-01'),
            CarbonImmutable::parse('2026-06-01')
        );

        $this->assertDatabaseMissing('campaign_lead_attributions', ['interest_id' => '00Q-meta-direct-1']);
        $this->assertDatabaseHas('campaign_lead_attributions', [
            'interest_id' => '00Q-meta-direct-2',
            'campaign_name' => 'Formulario Directo Meta',
            'campaign_type' => 'venta',
            'campaign_acquired' => 'Formulario Directo Meta',
        ]);

        $campaigns = $this->getJson('/informes/campanas/data/campaigns?'.$this->campaignQuery().'&context=venta')
            ->assertOk()
            ->json('items');

        $row = collect($campaigns)->firstWhere('campaign_name', 'Formulario Directo Meta');

        $this->assertNotNull($row);
        $this->assertSame('meta', $row['platform']);
        $this->assertEquals(500.0, $row['spend']);
        $this->assertSame(1, $row['leads_salesforce']);
    }

    public function test_campana_tasacion_no_contabiliza_ventas_aunque_la_oportunidad_sea_de_venta(): void
    {
        CampaignPlatformDailyMetric::query()->create($this->metricRow([
            'platform' => 'google_ads',
            'metric_date' => '2026-05-10',
            'campaign_id' => 'tasacion-no-sale',
            'campaign_name' => 'TASADOR LANDING SEARCH 1',
            'spend' => 100,
            'impressions' => 1000,
            'clicks' => 100,
        ]));

        SalesforceLead::query()->create([
            'salesforce_id' => '00Q-tasacion-no-sale',
            'name' => 'Lead Tasacion Sin Venta',
            'created_date' => '2026-05-10 10:00:00',
            'status' => 'Convertido',
            'record_type_name' => 'Tasacion',
            'owner_id' => '005-real',
            'owner_name' => 'Comercial Real',
            'fuente_origen' => 'Google Ads',
            'medio_origen' => 'CPC',
            'campaign_acquired' => 'TASADOR LANDING SEARCH 1',
            'converted_opportunity_id' => '006-tasacion-sale',
        ]);

        SalesforceOpportunity::query()->create([
            'salesforce_id' => '006-tasacion-sale',
            'name' => 'Oportunidad Venta Cruzada',
            'created_date' => '2026-05-11 10:00:00',
            'record_type_name' => 'Venta',
            'stage_name' => 'Contrato',
            'reservation' => true,
            'reservation_date' => '2026-05-12',
            'cv_signed' => true,
            'cv_signed_date' => '2026-05-15',
            'opo_for_importe_total' => 15000,
        ]);

        app(CampaignAttributionBuilderService::class)->build(
            CarbonImmutable::parse('2026-05-01'),
            CarbonImmutable::parse('2026-06-01')
        );

        $this->assertDatabaseHas('campaign_lead_attributions', [
            'interest_id' => '00Q-tasacion-no-sale',
            'campaign_type' => 'tasacion',
            'has_sale' => false,
            'has_purchase' => false,
            'sold_amount' => null,
        ]);

        $this->getJson('/informes/campanas/data/summary?'.$this->campaignQuery().'&context=tasacion')
            ->assertOk()
            ->assertJsonPath('kpis.opportunities', 1)
            ->assertJsonPath('kpis.sales', 0)
            ->assertJsonPath('kpis.purchases', 0);
    }

    public function test_salesforce_origin_remains_attributed_but_is_not_a_campaign_entity(): void
    {
        SalesforceLead::query()->create([
            'salesforce_id' => '00Q-sf-only',
            'name' => 'Lead Salesforce',
            'created_date' => '2026-05-10 10:00:00',
            'status' => 'Potencial',
            'record_type_name' => 'Venta',
            'owner_id' => '005-real',
            'owner_name' => 'Comercial Real',
            'fuente_origen' => 'Google',
            'medio_origen' => 'cpc',
            'campaign_acquired' => 'Campana solo Salesforce',
            'portal_text' => 'Google',
            'medio_nuevo' => 'Formulario',
            'delegacion_encargada_text' => 'Alcobendas',
        ]);

        app(CampaignAttributionBuilderService::class)->build(
            CarbonImmutable::parse('2026-05-01'),
            CarbonImmutable::parse('2026-06-01')
        );

        $this->assertDatabaseHas('campaign_attributions', [
            'interest_id' => '00Q-sf-only',
            'platform' => 'salesforce',
            'campaign_name' => 'Campana solo Salesforce',
            'attribution_method' => 'salesforce_only',
            'match_status' => 'Sin inversion asociada',
            'campaign_source_type' => 'salesforce_campaign_without_spend',
        ]);
        $this->assertDatabaseHas('campaign_lead_attributions', [
            'interest_id' => '00Q-sf-only',
            'campaign_name' => 'Campana solo Salesforce',
            'source_campaign_name' => 'Campana solo Salesforce',
            'campaign_type' => 'venta',
        ]);

        $this->getJson('/informes/campanas/data/campaigns?'.$this->campaignQuery())
            ->assertOk()
            ->assertJsonPath('total', 0)
            ->assertJsonPath('items', []);

        $this->getJson('/informes/campanas/data/summary?'.$this->campaignQuery())
            ->assertOk()
            ->assertJsonPath('campaigns', [])
            ->assertJsonPath('campaign_universes.salesforce_only', [])
            ->assertJsonPath('rankings.top_leads_salesforce', [])
            ->assertJsonPath('kpis.leads_salesforce', 0)
            ->assertJsonPath('source_reconciliation.leads.platform', 0)
            ->assertJsonPath('source_reconciliation.leads.salesforce_only', 0)
            ->assertJsonPath('source_reconciliation.leads.total_distinct', 0)
            ->assertJsonPath('diagnostics.salesforce_only_by_campaign', 0);

        $csv = $this->get('/informes/campanas/export/campaigns.csv?'.$this->campaignQuery())
            ->assertOk()->streamedContent();
        $this->assertStringNotContainsString('Campana solo Salesforce', $csv);
        $this->assertDatabaseHas('campaign_attributions', ['interest_id' => '00Q-sf-only', 'platform' => 'salesforce']);
        $this->assertDatabaseHas('campaign_lead_attributions', ['interest_id' => '00Q-sf-only', 'platform' => 'salesforce']);

        $filters = $this->getJson('/informes/campanas/data/summary?'.$this->campaignQuery())
            ->assertOk()->json('filters');
        $this->assertNotContains('Campana solo Salesforce', $filters['campaign_names']);
        $this->assertNotContains('salesforce_campaign_without_spend', array_column($filters['source_types'], 'value'));

        app(CampaignAttributionBuilderService::class)->build(
            CarbonImmutable::parse('2026-05-01'), CarbonImmutable::parse('2026-06-01')
        );
        Cache::flush();
        $this->getJson('/informes/campanas/data/campaigns?'.$this->campaignQuery())
            ->assertOk()->assertJsonPath('items', []);
        $this->assertDatabaseHas('campaign_lead_attributions', ['interest_id' => '00Q-sf-only', 'platform' => 'salesforce']);
    }

    public function test_salesforce_only_without_account_is_not_assigned_to_the_default_business_scope(): void
    {
        foreach (range(1, 10) as $index) {
            $opportunity = $index <= 4 ? '006-sf-only-'.$index : null;
            DB::table('campaign_lead_attributions')->insert($this->attributionRow([
                'interest_id' => '00Q-sf-only-'.$index,
                'platform' => 'salesforce',
                'campaign_id' => 'sf-only-campaign',
                'campaign_name' => 'Campaign Salesforce only',
                'source_campaign_name' => 'Campaign Salesforce only',
                'opportunity_id' => $opportunity,
                'has_opportunity' => $opportunity !== null,
                'has_reservation' => $index <= 3,
                'has_sale' => $index <= 2,
                'has_purchase' => $index === 1,
                'sold_amount' => $index <= 2 ? 1000 : null,
            ]));
        }

        $request = Request::create('/', 'GET', [
            'start_date' => '2026-05-01', 'end_date' => '2026-05-31', 'campaign_status' => '',
        ]);
        $payload = app(CampaignDashboardDatasetService::class)->payload($request, false, false);
        $this->assertSame([], $payload['campaigns']);

        $this->getJson('/informes/campanas/data/campaigns?'.$this->campaignQuery().'&campaign_status=')
            ->assertOk()->assertJsonPath('total', 0)->assertJsonPath('items', []);

        $this->getJson('/informes/campanas/data/summary?'.$this->campaignQuery().'&campaign_status=')
            ->assertOk()
            ->assertJsonPath('kpis.leads_salesforce', 0)
            ->assertJsonPath('kpis.opportunities', 0)
            ->assertJsonPath('kpis.reservations', 0)
            ->assertJsonPath('kpis.sales', 0)
            ->assertJsonPath('kpis.purchases', 0)
            ->assertJsonPath('kpis.sale_amount', null)
            ->assertJsonPath('kpis.appraisal_amount', null);
    }

    public function test_salesforce_only_utm_markers_for_new_cars_and_renting_remain_unclassified_without_an_account(): void
    {
        foreach ([
            ['scope' => 'HR New Cars', 'interest_id' => '00Q-sf-new-cars'],
            ['scope' => 'HR Renting', 'interest_id' => '00Q-sf-renting'],
        ] as $fixture) {
            DB::table('campaign_lead_attributions')->insert($this->attributionRow([
                'interest_id' => $fixture['interest_id'],
                'platform' => 'salesforce',
                'account_id' => null,
                'campaign_id' => null,
                'campaign_name' => null,
                'source_campaign_name' => null,
                'source_acquired' => $fixture['scope'],
                'medium_acquired' => 'paid social',
                'campaign_acquired' => $fixture['scope'].' UTM',
            ]));
        }

        foreach (['hr_motor', 'hr_new_cars', 'hr_renting', 'consolidated'] as $scope) {
            $summary = $this->getJson('/informes/campanas/data/summary?'.$this->campaignQuery().'&business_scope='.$scope)
                ->assertOk()
                ->json();

            $this->assertSame(0, $summary['kpis']['leads_salesforce'], $scope);
            $this->assertSame([], $summary['campaigns'], $scope);
        }
    }

    public function test_tasador_generico_queda_excluido_de_metricas_de_campanas(): void
    {
        SalesforceLead::query()->create([
            'salesforce_id' => '00Q-tasador-manual',
            'name' => 'Lead Tasador Manual',
            'created_date' => '2026-05-10 10:00:00',
            'status' => 'Potencial',
            'record_type_name' => 'Tasación',
            'owner_id' => '005-real',
            'owner_name' => 'Comercial Real',
            'fuente_origen' => 'Google Ads',
            'medio_origen' => 'cpc',
            'campaign_acquired' => 'tasador',
            'portal_text' => 'Google Ads',
            'medio_nuevo' => 'Formulario',
            'delegacion_encargada_text' => 'Alcobendas',
        ]);

        app(CampaignAttributionBuilderService::class)->build(
            CarbonImmutable::parse('2026-05-01'),
            CarbonImmutable::parse('2026-06-01')
        );

        $this->assertDatabaseHas('campaign_lead_attributions', [
            'interest_id' => '00Q-tasador-manual',
            'match_status' => 'excluded_campaign_tasador',
        ]);

        $this->getJson('/informes/campanas/data/summary?'.$this->campaignQuery().'&context=tasacion')
            ->assertOk()
            ->assertJsonPath('kpis.leads_salesforce', 0)
            ->assertJsonPath('kpis.spend', 0);

        $this->getJson('/informes/campanas/data/campaigns?'.$this->campaignQuery().'&context=tasacion')
            ->assertOk()
            ->assertJsonPath('total', 0)
            ->assertJsonPath('items', []);
    }

    public function test_platform_spend_without_salesforce_leads_is_review_tracking(): void
    {
        CampaignPlatformDailyMetric::query()->create($this->metricRow([
            'platform' => 'google_ads',
            'metric_date' => '2026-05-10',
            'account_id' => '8747183148',
            'campaign_id' => 'camp-tracking',
            'campaign_name' => 'Tracking roto',
            'spend' => 900,
            'impressions' => 1000,
            'clicks' => 100,
        ]));

        $this->getJson('/informes/campanas/data/campaigns?'.$this->campaignQuery())
            ->assertOk()
            ->assertJsonPath('total', 1)
            ->assertJsonPath('items.0.classification', 'Revisar tracking')
            ->assertJsonPath('items.0.match_status', 'Sin Interests Salesforce')
            ->assertJsonPath('items.0.campaign_source_type', 'platform_campaign')
            ->assertJsonPath('items.0.leads_salesforce', 0);

        $this->getJson('/informes/campanas/data/summary?'.$this->campaignQuery())
            ->assertOk()
            ->assertJsonPath('kpis.spend', 900)
            ->assertJsonPath('kpis.leads_salesforce', 0);
    }

    public function test_performance_max_y_removed_aparecen_en_la_sincronizacion_y_en_el_resumen(): void
    {
        CampaignPlatformDailyMetric::query()->create($this->metricRow([
            'platform' => 'google_ads',
            'metric_date' => '2026-05-10',
            'campaign_id' => 'camp-pmax-removed',
            'campaign_name' => 'PMAX Legacy',
            'campaign_status' => 'REMOVED',
            'advertising_channel_type' => 'PERFORMANCE_MAX',
            'spend' => 77,
            'impressions' => 777,
            'clicks' => 77,
        ]));

        $summary = $this->getJson('/informes/campanas/data/summary?start_date=2026-05-01&end_date=2026-05-31&campaign_status=inactive&context=all')
            ->assertOk()
            ->json('kpis');

        $this->assertSame(77, (int) $summary['spend']);
        $this->assertSame(777, (int) $summary['impressions']);
        $this->assertSame(77, (int) $summary['clicks']);

        $items = $this->getJson('/informes/campanas/data/campaigns?start_date=2026-05-01&end_date=2026-05-31&campaign_status=inactive&context=all')
            ->assertOk()
            ->json('items');

        $this->assertSame('PMAX Legacy', $items[0]['campaign_name']);
        $this->assertSame('PERFORMANCE_MAX', $items[0]['advertising_channel_type']);
    }

    public function test_ratios_devuelven_null_cuando_el_denominador_es_cero(): void
    {
        CampaignPlatformDailyMetric::query()->create($this->metricRow([
            'platform' => 'google_ads',
            'metric_date' => '2026-05-10',
            'account_id' => '123',
            'campaign_id' => 'camp-zero',
            'campaign_name' => 'Zero Clicks',
            'spend' => 30,
            'impressions' => 0,
            'clicks' => 0,
        ]));

        $this->getJson('/informes/campanas/data/campaigns?'.$this->campaignQuery())
            ->assertOk()
            ->assertJsonPath('items.0.ctr', null)
            ->assertJsonPath('items.0.cpc', null)
            ->assertJsonPath('items.0.cost_per_lead', null);
    }

    public function test_venta_posterior_cuenta_si_el_lead_nacio_en_el_periodo_y_esta_en_ventana(): void
    {
        CampaignPlatformDailyMetric::query()->create($this->metricRow([
            'platform' => 'meta',
            'metric_date' => '2026-05-10',
            'campaign_id' => 'camp-lead-pivot',
            'campaign_name' => 'Lead Pivot',
            'spend' => 100,
            'impressions' => 1000,
            'clicks' => 100,
        ]));

        SalesforceLead::query()->create([
            'salesforce_id' => '00Q-lead-pivot',
            'name' => 'Lead Pivot',
            'created_date' => '2026-05-20 10:00:00',
            'status' => 'Convertido',
            'record_type_name' => 'Venta',
            'owner_id' => '005-real',
            'owner_name' => 'Comercial Real',
            'fuente_origen' => 'Meta',
            'medio_origen' => 'Paid Social',
            'campaign_acquired' => 'Lead Pivot',
            'acquired_id' => 'camp-lead-pivot',
            'content_acquired' => null,
            'phone' => '600000001',
            'email' => 'leadpivot@example.com',
            'is_converted' => true,
            'converted_opportunity_id' => '006-lead-pivot',
            'portal_text' => 'Meta',
            'medio_nuevo' => 'Formulario',
            'delegacion_encargada_text' => 'Alcobendas',
        ]);

        SalesforceOpportunity::query()->create([
            'salesforce_id' => '006-lead-pivot',
            'name' => 'Oportunidad Lead Pivot',
            'created_date' => '2026-06-01 10:00:00',
            'record_type_name' => 'Venta',
            'stage_name' => 'Contrato',
            'owner_id' => '005-real',
            'owner_name' => 'Comercial Real',
            'owner_delegation' => 'Alcobendas',
            'account_phone' => '+34 600000001',
            'account_person_email' => 'leadpivot@example.com',
            'portal_resolved' => 'Meta',
            'portal_resolution_source' => 'lead',
            'portal_resolution_lead_id' => '00Q-lead-pivot',
            'reservation' => true,
            'reservation_date' => '2026-06-02',
            'cv_signed' => true,
            'cv_signed_date' => '2026-06-05',
            'amount' => 0,
            'opo_for_importe_total' => 12000,
        ]);

        CampaignAttribution::query()->create([
            'interest_id' => '00Q-lead-pivot',
            'opportunity_id' => '006-lead-pivot',
            'platform' => 'meta',
            'account_id' => '404401023373564',
            'campaign_id' => 'camp-lead-pivot',
            'campaign_name' => 'Lead Pivot',
            'campaign_name_key' => 'leadpivot',
            'interest_functional_created_at' => '2026-05-20 10:00:00',
            'opportunity_created_at' => '2026-06-01 10:00:00',
            'reservation_date' => '2026-06-02',
            'sale_date' => '2026-06-05',
            'sale_amount' => 12000,
            'has_opportunity' => true,
            'has_reservation' => true,
            'has_sale' => true,
            'attribution_method' => 'campaign_id_match',
            'attribution_confidence' => 'high',
            'match_status' => 'Cruzada por ID',
            'campaign_source_type' => 'platform_campaign',
        ]);
        DB::table('campaign_lead_attributions')->insert([
            'interest_id' => '00Q-lead-pivot',
            'interest_functional_created_at' => '2026-05-20 10:00:00',
            'interest_is_deleted' => false,
            'campaign_name' => 'Lead Pivot',
            'campaign_id' => 'camp-lead-pivot',
            'platform' => 'meta',
            'campaign_type' => 'venta',
            'opportunity_id' => '006-lead-pivot',
            'has_opportunity' => true,
            'has_reservation' => true,
            'has_sale' => true,
            'has_purchase' => false,
            'sold_amount' => 12000,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->getJson('/informes/campanas/data/summary?'.$this->campaignQuery())
            ->assertOk()
            ->assertJsonPath('period_mode', 'interest_pivot')
            ->assertJsonPath('kpis.leads_salesforce', 1)
            ->assertJsonPath('kpis.opportunities', 1)
            ->assertJsonPath('kpis.reservations', 1)
            ->assertJsonPath('kpis.sales', 1)
            ->assertJsonPath('kpis.sale_amount', 12000);
    }

    public function test_venta_del_periodo_no_cuenta_si_el_lead_nacio_fuera_del_periodo(): void
    {
        CampaignPlatformDailyMetric::query()->create($this->metricRow([
            'platform' => 'meta',
            'metric_date' => '2026-05-10',
            'campaign_id' => 'camp-old-lead',
            'campaign_name' => 'Old Lead',
            'spend' => 100,
            'impressions' => 1000,
            'clicks' => 100,
        ]));

        CampaignAttribution::query()->create([
            'interest_id' => '00Q-old-lead',
            'opportunity_id' => '006-old-lead',
            'platform' => 'meta',
            'campaign_id' => 'camp-old-lead',
            'campaign_name' => 'Old Lead',
            'campaign_name_key' => 'oldlead',
            'interest_functional_created_at' => '2026-04-20 10:00:00',
            'opportunity_created_at' => '2026-05-01 10:00:00',
            'reservation_date' => '2026-05-02',
            'sale_date' => '2026-05-05',
            'sale_amount' => 12000,
            'has_opportunity' => true,
            'has_reservation' => true,
            'has_sale' => true,
            'attribution_method' => 'campaign_id_match',
            'attribution_confidence' => 'high',
            'match_status' => 'Cruzada por ID',
            'campaign_source_type' => 'platform_campaign',
        ]);
        DB::table('campaign_lead_attributions')->insert([
            'interest_id' => '00Q-old-lead',
            'interest_functional_created_at' => '2026-04-20 10:00:00',
            'interest_is_deleted' => false,
            'campaign_name' => 'Old Lead',
            'campaign_id' => 'camp-old-lead',
            'platform' => 'meta',
            'campaign_type' => 'venta',
            'opportunity_id' => '006-old-lead',
            'has_opportunity' => true,
            'has_reservation' => true,
            'has_sale' => true,
            'has_purchase' => false,
            'sold_amount' => 12000,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->getJson('/informes/campanas/data/summary?'.$this->campaignQuery())
            ->assertOk()
            ->assertJsonPath('kpis.leads_salesforce', 0)
            ->assertJsonPath('kpis.opportunities', 0)
            ->assertJsonPath('kpis.reservations', 0)
            ->assertJsonPath('kpis.sales', 0)
            ->assertJsonPath('kpis.sale_amount', null);
    }

    public function test_salesforce_source_medium_only_does_not_enter_the_campaign_universe(): void
    {
        SalesforceInterest::query()->create([
            'salesforce_id' => '00Q-origin',
            'functional_created_at' => '2026-05-10 10:00:00',
            'salesforce_created_at' => '2026-05-10 10:00:00',
            'salesforce_last_modified_at' => '2026-05-10 10:00:00',
            'status' => 'Potencial',
            'type' => 'Venta',
            'owner_salesforce_id' => '005-real',
            'owner_name' => 'Comercial Real',
            'source' => 'Google Maps',
            'medium' => 'Llamada',
            'origin_delegation' => 'Alcobendas',
            'is_deleted' => false,
        ]);

        app(CampaignAttributionBuilderService::class)->build(
            CarbonImmutable::parse('2026-05-01'),
            CarbonImmutable::parse('2026-06-01')
        );

        $this->assertDatabaseMissing('campaign_lead_attributions', ['interest_id' => '00Q-origin']);

        $this->getJson('/informes/campanas/data/campaigns?'.$this->campaignQuery())
            ->assertOk()
            ->assertJsonPath('total', 0);

        $summary = $this->getJson('/informes/campanas/data/summary?'.$this->campaignQuery())
            ->assertOk()
            ->json();
        $this->assertSame(0, $summary['kpis']['leads_salesforce']);
        $this->assertSame(0, $summary['diagnostics']['salesforce_origins'], json_encode($summary['diagnostics']));
        $this->assertSame(0, $summary['diagnostics']['salesforce_only_by_origin'], json_encode($summary['diagnostics']));
    }

    public function test_rankings_and_charts_no_recuperan_procedencias_sin_campaign_acquired(): void
    {
        CampaignPlatformDailyMetric::query()->create($this->metricRow([
            'platform' => 'meta',
            'metric_date' => '2026-05-10',
            'campaign_id' => 'camp-platform',
            'campaign_name' => 'Meta Real',
            'spend' => 350,
            'impressions' => 900,
            'clicks' => 90,
        ]));

        SalesforceLead::query()->create([
            'salesforce_id' => '00Q-origin',
            'name' => 'Lead Chatbot',
            'created_date' => '2026-05-10 10:00:00',
            'status' => 'Potencial',
            'record_type_name' => 'Venta',
            'owner_id' => '005-real',
            'owner_name' => 'Comercial Real',
            'fuente_origen' => 'Chatbot',
            'medio_origen' => 'CPC',
            'portal_text' => 'Chatbot',
            'medio_nuevo' => 'CPC',
            'delegacion_encargada_text' => 'Alcobendas',
        ]);

        app(CampaignAttributionBuilderService::class)->build(
            CarbonImmutable::parse('2026-05-01'),
            CarbonImmutable::parse('2026-06-01')
        );

        $rankings = $this->getJson('/informes/campanas/data/rankings?'.$this->campaignQuery())
            ->assertOk()
            ->json('rankings');
        $rankingJson = json_encode($rankings);

        $this->assertStringContainsString('Meta Real', $rankingJson);
        $this->assertStringNotContainsString('Chatbot', $rankingJson);
        $this->assertArrayNotHasKey('salesforce_origin', $rankings);
        $this->assertArrayNotHasKey('review_investment_tracking', $rankings);

        $summary = $this->getJson('/informes/campanas/data/summary?'.$this->campaignQuery())
            ->assertOk()
            ->json();

        $this->assertArrayHasKey('rankings', $summary);
        $this->assertSame(900, $summary['charts']['funnel'][0]['value']);
        $this->assertSame(90, $summary['charts']['funnel'][1]['value']);
        $this->assertSame(0, $summary['diagnostics']['salesforce_origins']);
    }

    public function test_periodo_local_madrid_incluye_y_excluye_bordes_utc_en_atribuciones_de_cuenta_verificada(): void
    {
        foreach ([
            ['interest_id' => '00Q-local-start-1', 'interest_functional_created_at' => '2026-04-30 23:03:10'],
            ['interest_id' => '00Q-local-start-2', 'interest_functional_created_at' => '2026-04-30 23:20:51'],
            ['interest_id' => '00Q-local-mid', 'interest_functional_created_at' => '2026-05-15 12:00:00'],
            ['interest_id' => '00Q-local-end-out', 'interest_functional_created_at' => '2026-05-31 22:15:41'],
        ] as $row) {
            DB::table('campaign_lead_attributions')->insert($this->attributionRow([
                'interest_id' => $row['interest_id'],
                'interest_functional_created_at' => $row['interest_functional_created_at'],
                'platform' => 'meta',
                'account_id' => '404401023373564',
                'campaign_type' => 'tasacion',
                'campaign_id' => 'verified-boundary-campaign',
                'campaign_name' => 'Verified boundary campaign',
                'source_campaign_name' => 'Verified boundary campaign',
            ]));
        }

        CampaignPlatformDailyMetric::query()->create($this->metricRow([
            'metric_date' => '2026-05-15',
            'account_id' => '404401023373564',
            'campaign_id' => 'verified-boundary-campaign',
        ]));
        $this->platformRun('meta', '2026-04-30 22:00:00', '2026-06-01 00:00:00');

        $summary = $this->getJson('/informes/campanas/data/summary?'.$this->campaignQuery().'&context=tasacion')
            ->assertOk()
            ->json();

        $this->assertSame(3, $summary['kpis']['leads_salesforce']);
        $mayMonth = collect($summary['charts']['monthly_evolution'])->firstWhere('date', '2026-05-01');
        $mayFirstDay = collect($summary['charts']['daily_evolution'])->firstWhere('date', '2026-05-01');
        $mayLastDay = collect($summary['charts']['daily_evolution'])->firstWhere('date', '2026-05-31');
        $this->assertSame(3, $mayMonth['leads_salesforce']);
        $this->assertSame(2, $mayFirstDay['leads_salesforce']);
        $this->assertSame(0, $mayLastDay['leads_salesforce']);
    }

    public function test_periodo_local_madrid_excluye_salesforce_only_sin_cuenta_aunque_caiga_dentro_del_periodo(): void
    {
        $rows = [
            ['interest_id' => '00Q-local-start-1', 'interest_functional_created_at' => '2026-04-30 23:03:10'],
            ['interest_id' => '00Q-local-start-2', 'interest_functional_created_at' => '2026-04-30 23:20:51'],
            ['interest_id' => '00Q-local-mid', 'interest_functional_created_at' => '2026-05-15 12:00:00'],
            ['interest_id' => '00Q-local-end-out', 'interest_functional_created_at' => '2026-05-31 22:15:41'],
        ];

        foreach ($rows as $row) {
            DB::table('campaign_lead_attributions')->insert([
                'interest_id' => $row['interest_id'],
                'interest_functional_created_at' => $row['interest_functional_created_at'],
                'interest_is_deleted' => false,
                'campaign_name' => 'Expiey_Leads_Geo_Tasación_Nuevas Ubicaciones',
                'campaign_id' => null,
                'platform' => 'salesforce',
                'source_campaign_name' => 'Expiey_Leads_Geo_Tasación_Nuevas Ubicaciones',
                'campaign_type' => 'tasacion',
                'opportunity_id' => null,
                'has_opportunity' => false,
                'has_reservation' => false,
                'has_sale' => false,
                'has_purchase' => false,
                'sold_amount' => null,
                'source_acquired' => 'Google Ads',
                'medium_acquired' => 'CPC',
                'campaign_acquired' => 'Expiey_Leads_Geo_Tasación_Nuevas Ubicaciones',
                'acquired_id' => null,
                'content_acquired' => null,
                'interest_status' => 'Potencial',
                'interest_origin_delegation' => 'Alcobendas',
                'interest_origin_zone' => 'Madrid',
                'commercial_user_id' => null,
                'commercial_user_name' => null,
                'vehicle_interest' => null,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        $summary = $this->getJson('/informes/campanas/data/summary?'.$this->campaignQuery().'&context=tasacion')
            ->assertOk()
            ->json();

        $this->assertSame(0, $summary['kpis']['leads_salesforce']);

        $mayMonth = collect($summary['charts']['monthly_evolution'])->firstWhere('date', '2026-05-01');
        $mayFirstDay = collect($summary['charts']['daily_evolution'])->firstWhere('date', '2026-05-01');
        $mayLastDay = collect($summary['charts']['daily_evolution'])->firstWhere('date', '2026-05-31');

        $this->assertSame(0, $mayMonth['leads_salesforce']);
        $this->assertSame(0, $mayFirstDay['leads_salesforce']);
        $this->assertSame(0, $mayLastDay['leads_salesforce']);
    }

    public function test_google_maps_chatbot_and_exposicion_do_not_appear_as_main_campaigns(): void
    {
        foreach ([
            ['00Q-maps', 'Google Maps', 'Llamada'],
            ['00Q-chatbot', 'Chatbot', 'CPC'],
            ['00Q-expo', 'Exposicion', ''],
        ] as [$id, $source, $medium]) {
            SalesforceLead::query()->create([
                'salesforce_id' => $id,
                'name' => 'Lead '.$source,
                'created_date' => '2026-05-10 10:00:00',
                'status' => 'Potencial',
                'record_type_name' => 'Venta',
                'owner_id' => '005-real',
                'owner_name' => 'Comercial Real',
                'fuente_origen' => $source,
                'medio_origen' => $medium,
                'portal_text' => $source,
                'medio_nuevo' => $medium,
                'delegacion_encargada_text' => 'Alcobendas',
            ]);
        }

        app(CampaignAttributionBuilderService::class)->build(
            CarbonImmutable::parse('2026-05-01'),
            CarbonImmutable::parse('2026-06-01')
        );

        $payload = $this->getJson('/informes/campanas/data/campaigns?'.$this->campaignQuery())
            ->assertOk()
            ->json();

        $this->assertSame(0, $payload['total']);
        $this->assertSame([], $payload['items']);
    }

    public function test_sale_amount_column_when_available_calculates_roas_and_roi(): void
    {
        CampaignPlatformDailyMetric::query()->create($this->metricRow([
            'platform' => 'meta',
            'metric_date' => '2026-05-10',
            'account_id' => '404401023373564',
            'campaign_id' => 'camp-amount',
            'campaign_name' => 'Campaign Amount',
            'ad_id' => 'ad-amount',
            'spend' => 500,
            'impressions' => 1000,
            'clicks' => 100,
        ]));

        SalesforceLead::query()->create([
            'salesforce_id' => '00Q-amount',
            'name' => 'Lead Amount',
            'created_date' => '2026-05-10 10:00:00',
            'status' => 'Convertido',
            'record_type_name' => 'Venta',
            'owner_id' => '005-real',
            'owner_name' => 'Comercial Real',
            'campaign_acquired' => 'Campaign Amount',
            'acquired_id' => 'ad-amount',
            'converted_opportunity_id' => '006-amount',
            'phone' => '600 000 002',
            'email' => 'amount@example.com',
            'portal_text' => 'Meta',
            'medio_nuevo' => 'Formulario',
            'delegacion_encargada_text' => 'Alcobendas',
        ]);

        SalesforceOpportunity::query()->create([
            'salesforce_id' => '006-amount',
            'name' => 'Oportunidad Amount',
            'created_date' => '2026-05-11 10:00:00',
            'record_type_name' => 'Venta',
            'stage_name' => 'Contrato',
            'account_phone' => '+34 600 000 002',
            'account_person_email' => 'amount@example.com',
            'reservation' => true,
            'reservation_date' => '2026-05-12',
            'cv_signed' => true,
            'cv_signed_date' => '2026-05-15',
            'amount' => 15000,
        ]);

        app(CampaignAttributionBuilderService::class)->build(
            CarbonImmutable::parse('2026-05-01'),
            CarbonImmutable::parse('2026-06-01')
        );

        $this->getJson('/informes/campanas/data/summary?'.$this->campaignQuery())
            ->assertOk()
            ->assertJsonPath('kpis.sale_amount', 15000)
            ->assertJsonPath('kpis.roas', 30)
            ->assertJsonPath('kpis.estimated_roi', 29);
    }

    public function test_opo_for_importe_total_tiene_prioridad_sobre_amount(): void
    {
        CampaignPlatformDailyMetric::query()->create($this->metricRow([
            'platform' => 'meta',
            'metric_date' => '2026-05-10',
            'account_id' => '404401023373564',
            'campaign_id' => 'camp-priority',
            'campaign_name' => 'Campaign Priority',
            'ad_id' => 'ad-priority',
            'spend' => 1000,
            'impressions' => 1000,
            'clicks' => 100,
        ]));

        SalesforceLead::query()->create([
            'salesforce_id' => '00Q-priority',
            'name' => 'Lead Priority',
            'created_date' => '2026-05-10 10:00:00',
            'status' => 'Convertido',
            'record_type_name' => 'Venta',
            'owner_id' => '005-real',
            'owner_name' => 'Comercial Real',
            'campaign_acquired' => 'Campaign Priority',
            'acquired_id' => 'ad-priority',
            'converted_opportunity_id' => '006-priority',
            'portal_text' => 'Meta',
            'medio_nuevo' => 'Formulario',
            'delegacion_encargada_text' => 'Alcobendas',
        ]);

        SalesforceOpportunity::query()->create([
            'salesforce_id' => '006-priority',
            'name' => 'Oportunidad Priority',
            'created_date' => '2026-05-11 10:00:00',
            'record_type_name' => 'Venta',
            'stage_name' => 'Contrato',
            'reservation' => true,
            'reservation_date' => '2026-05-12',
            'cv_signed' => true,
            'cv_signed_date' => '2026-05-15',
            'amount' => 100,
            'opo_for_importe_total' => 25000,
        ]);

        app(CampaignAttributionBuilderService::class)->build(
            CarbonImmutable::parse('2026-05-01'),
            CarbonImmutable::parse('2026-06-01')
        );

        $this->getJson('/informes/campanas/data/summary?'.$this->campaignQuery())
            ->assertOk()
            ->assertJsonPath('kpis.sale_amount', 25000)
            ->assertJsonPath('kpis.roas', 25)
            ->assertJsonPath('kpis.estimated_roi', 24)
            ->assertJsonPath('diagnostics.sale_amount_field_used', 'opo_for_importe_total')
            ->assertJsonPath('diagnostics.sales_with_opo_for_importe_total', 1)
            ->assertJsonPath('diagnostics.sum_opo_for_importe_total_sales', 25000);
    }

    public function test_amount_zero_no_calcula_importe_roas_ni_roi_y_expone_estado_admin(): void
    {
        CampaignPlatformDailyMetric::query()->create($this->metricRow([
            'platform' => 'meta',
            'metric_date' => '2026-05-10',
            'account_id' => '404401023373564',
            'campaign_id' => 'camp-zero-amount',
            'campaign_name' => 'Campaign Zero Amount',
            'ad_id' => 'ad-zero-amount',
            'spend' => 500,
            'impressions' => 1000,
            'clicks' => 100,
        ]));

        SalesforceLead::query()->create([
            'salesforce_id' => '00Q-zero-amount',
            'name' => 'Lead Zero Amount',
            'created_date' => '2026-05-10 10:00:00',
            'status' => 'Convertido',
            'record_type_name' => 'Venta',
            'owner_id' => '005-real',
            'owner_name' => 'Comercial Real',
            'campaign_acquired' => 'Campaign Zero Amount',
            'acquired_id' => 'ad-zero-amount',
            'converted_opportunity_id' => '006-zero-amount',
            'portal_text' => 'Meta',
            'medio_nuevo' => 'Formulario',
            'delegacion_encargada_text' => 'Alcobendas',
        ]);

        SalesforceOpportunity::query()->create([
            'salesforce_id' => '006-zero-amount',
            'name' => 'Oportunidad Zero Amount',
            'created_date' => '2026-05-11 10:00:00',
            'record_type_name' => 'Venta',
            'stage_name' => 'Contrato',
            'reservation' => true,
            'reservation_date' => '2026-05-12',
            'cv_signed' => true,
            'cv_signed_date' => '2026-05-15',
            'amount' => 0,
            'opo_for_importe_total' => 0,
        ]);

        app(CampaignAttributionBuilderService::class)->build(
            CarbonImmutable::parse('2026-05-01'),
            CarbonImmutable::parse('2026-06-01')
        );

        $this->getJson('/informes/campanas/data/summary?'.$this->campaignQuery())
            ->assertOk()
            ->assertJsonPath('kpis.sales', 1)
            ->assertJsonPath('kpis.sale_amount', null)
            ->assertJsonPath('kpis.roas', null)
            ->assertJsonPath('kpis.estimated_roi', null)
            ->assertJsonPath('diagnostics.amount_field_status', 'exists_but_zero')
            ->assertJsonPath('diagnostics.sale_amount_field_used', 'none')
            ->assertJsonPath('diagnostics.attributed_sales_with_amount', 0);
    }

    public function test_sale_amount_resolver_lee_raw_payload_case_insensitive_y_decimal_formateado(): void
    {
        $opportunity = SalesforceOpportunity::query()->create([
            'salesforce_id' => '006-raw-importe',
            'name' => 'Oportunidad Raw Importe',
            'created_date' => '2026-05-11 10:00:00',
            'record_type_name' => 'Venta',
            'stage_name' => 'Contrato',
            'reservation' => true,
            'reservation_date' => '2026-05-12',
            'cv_signed' => true,
            'cv_signed_date' => '2026-05-15',
            'amount' => 0,
            'opo_for_importe_total' => null,
            'raw_payload' => [
                'OPO_FOR_Importe_total__C' => '12.345,67',
            ],
        ]);

        $this->assertSame(12345.67, app(CampaignSaleAmountResolver::class)->resolve($opportunity->fresh()));
    }

    public function test_builder_expone_rango_visible_hasta_el_dia_anterior_al_fin_exclusivo(): void
    {
        $result = app(CampaignAttributionBuilderService::class)->build(
            CarbonImmutable::parse('2026-06-01'),
            CarbonImmutable::parse('2026-06-09')
        );

        $this->assertSame('2026-06-01', $result['range_start']);
        $this->assertSame('2026-06-08', $result['range_end']);
        $this->assertSame('2026-06-09', $result['range_end_exclusive']);
    }

    public function test_campaigns_review_excludes_store_visit_campaigns_without_leads(): void
    {
        CampaignPlatformDailyMetric::query()->create($this->metricRow([
            'platform' => 'google_ads',
            'campaign_id' => 'pmax-store-visits',
            'campaign_name' => 'PMAX Visitas a la tienda',
            'campaign_status' => 'ENABLED',
            'campaign_effective_status' => null,
            'spend' => 450,
            'clicks' => 900,
        ]));

        $summary = $this->getJson('/informes/campanas/data/summary?'.$this->campaignQuery().'&context=exposicion')
            ->assertOk()
            ->json();

        $this->assertSame([], $summary['review_campaigns']);
        $this->assertSame([], $summary['rankings']['review_campaigns']);
    }

    public function test_campaigns_review_prioritizes_economic_impact_for_zero_attribution(): void
    {
        CampaignPlatformDailyMetric::query()->create($this->metricRow([
            'campaign_id' => 'low-spend-zero-leads',
            'campaign_name' => 'Zero leads low spend',
            'spend' => 200,
            'clicks' => 20,
        ]));
        CampaignPlatformDailyMetric::query()->create($this->metricRow([
            'campaign_id' => 'high-spend-zero-leads',
            'campaign_name' => 'Zero leads high spend',
            'spend' => 12000,
            'clicks' => 800,
        ]));

        $summary = $this->getJson('/informes/campanas/data/summary?'.$this->campaignQuery())
            ->assertOk()
            ->json();

        $this->assertSame('high-spend-zero-leads', $summary['review_campaigns'][0]['campaign_id']);
        $this->assertSame(12000.0, (float) $summary['review_campaigns'][0]['economic_impact']);
    }

    public function test_sales_and_purchases_count_distinct_opportunities_inside_campaign(): void
    {
        DB::table('campaign_lead_attributions')->insert([
            $this->attributionRow([
                'interest_id' => '00Q-sale-1',
                'campaign_id' => 'sale-campaign',
                'campaign_name' => 'Venta real',
                'campaign_type' => 'venta',
                'opportunity_id' => '006-sale-shared',
                'has_reservation' => true,
                'has_sale' => true,
            ]),
            $this->attributionRow([
                'interest_id' => '00Q-sale-2',
                'campaign_id' => 'sale-campaign',
                'campaign_name' => 'Venta real',
                'campaign_type' => 'venta',
                'opportunity_id' => '006-sale-shared',
                'has_reservation' => true,
                'has_sale' => true,
            ]),
            $this->attributionRow([
                'interest_id' => '00Q-purchase-1',
                'campaign_id' => 'tasacion-campaign',
                'campaign_name' => 'Tasacion real',
                'campaign_type' => 'tasacion',
                'opportunity_id' => '006-purchase-shared',
                'has_purchase' => true,
            ]),
            $this->attributionRow([
                'interest_id' => '00Q-purchase-2',
                'campaign_id' => 'tasacion-campaign',
                'campaign_name' => 'Tasacion real',
                'campaign_type' => 'tasacion',
                'opportunity_id' => '006-purchase-shared',
                'has_purchase' => true,
            ]),
        ]);

        $summary = $this->getJson('/informes/campanas/data/summary?'.$this->campaignQuery().'&context=all')
            ->assertOk()
            ->json();

        $may = collect($summary['charts']['monthly_evolution'])
            ->firstWhere('date', '2026-05-01');

        $this->assertSame(1, $summary['kpis']['reservations']);
        $this->assertSame(1, $summary['kpis']['sales']);
        $this->assertSame(1, $summary['kpis']['purchases']);
        $this->assertSame(2, $summary['kpis']['result_count']);
        $this->assertSame(1, $may['reservations']);
        $this->assertSame(1, $may['sales']);
        $this->assertSame(1, $may['purchases']);
    }

    public function test_monthly_chart_deduplicates_leads_when_one_lead_has_multiple_opportunities(): void
    {
        DB::table('campaign_lead_attributions')->insert([
            $this->attributionRow([
                'interest_id' => '00Q-shared-lead',
                'campaign_id' => 'tasacion-shared-lead',
                'campaign_name' => 'Tasacion lead compartido',
                'source_campaign_name' => 'Tasacion lead compartido',
                'campaign_type' => 'tasacion',
                'opportunity_id' => '006-shared-lead-1',
                'has_opportunity' => true,
            ]),
            $this->attributionRow([
                'interest_id' => '00Q-shared-lead',
                'campaign_id' => 'tasacion-shared-lead',
                'campaign_name' => 'Tasacion lead compartido',
                'source_campaign_name' => 'Tasacion lead compartido',
                'campaign_type' => 'tasacion',
                'opportunity_id' => '006-shared-lead-2',
                'has_opportunity' => true,
            ]),
        ]);

        $summary = $this->getJson('/informes/campanas/data/summary?'.$this->campaignQuery().'&context=tasacion')
            ->assertOk()
            ->json();

        $may = collect($summary['charts']['monthly_evolution'])
            ->firstWhere('date', '2026-05-01');

        $this->assertSame(1, $summary['kpis']['leads_salesforce']);
        $this->assertSame(2, $summary['kpis']['opportunities']);
        $this->assertSame(1, $may['leads_salesforce']);
        $this->assertSame(2, $may['opportunities']);
    }

    public function test_summary_kpis_and_funnel_deduplicate_shared_opportunities_across_campaigns(): void
    {
        DB::table('campaign_lead_attributions')->insert([
            $this->attributionRow([
                'interest_id' => '00Q-purchase-cross-1',
                'campaign_id' => 'tasacion-cross-1',
                'campaign_name' => 'Tasacion cruzada 1',
                'source_campaign_name' => 'Tasacion cruzada 1',
                'campaign_type' => 'tasacion',
                'opportunity_id' => '006-purchase-cross',
                'has_opportunity' => true,
                'has_purchase' => true,
            ]),
            $this->attributionRow([
                'interest_id' => '00Q-purchase-cross-2',
                'campaign_id' => 'tasacion-cross-2',
                'campaign_name' => 'Tasacion cruzada 2',
                'source_campaign_name' => 'Tasacion cruzada 2',
                'campaign_type' => 'tasacion',
                'opportunity_id' => '006-purchase-cross',
                'has_opportunity' => true,
                'has_purchase' => true,
            ]),
        ]);

        $summary = $this->getJson('/informes/campanas/data/summary?'.$this->campaignQuery().'&context=tasacion')
            ->assertOk()
            ->json();

        $this->assertSame(2, $summary['kpis']['leads_salesforce']);
        $this->assertSame(1, $summary['kpis']['opportunities']);
        $this->assertSame(1, $summary['kpis']['purchases']);
        $this->assertSame(1, $summary['charts']['funnel'][3]['value']);
    }

    public function test_kpi_audit_endpoint_and_csv_explain_purchase_kpi_with_related_leads_and_campaigns(): void
    {
        config()->set('services.informes_auth.enabled', true);

        DB::table('campaign_lead_attributions')->insert([
            $this->attributionRow([
                'interest_id' => '00Q-audit-purchase-1',
                'campaign_id' => 'tasacion-audit-1',
                'campaign_name' => 'Tasacion audit 1',
                'source_campaign_name' => 'Tasacion audit 1',
                'campaign_type' => 'tasacion',
                'opportunity_id' => '006-audit-purchase',
                'has_opportunity' => true,
                'has_purchase' => true,
                'source_acquired' => 'Google',
                'medium_acquired' => 'CPC',
                'campaign_acquired' => 'Tasacion audit 1',
                'commercial_user_id' => '005-audit',
                'commercial_user_name' => 'Comercial Tasacion',
            ]),
            $this->attributionRow([
                'interest_id' => '00Q-audit-purchase-2',
                'campaign_id' => 'tasacion-audit-2',
                'campaign_name' => 'Tasacion audit 2',
                'source_campaign_name' => 'Tasacion audit 2',
                'campaign_type' => 'tasacion',
                'opportunity_id' => '006-audit-purchase',
                'has_opportunity' => true,
                'has_purchase' => true,
                'source_acquired' => 'Meta',
                'medium_acquired' => 'Paid Social',
                'campaign_acquired' => 'Tasacion audit 2',
                'commercial_user_id' => '005-audit',
                'commercial_user_name' => 'Comercial Tasacion',
            ]),
        ]);

        SalesforceLead::query()->create([
            'salesforce_id' => '00Q-audit-purchase-1',
            'name' => 'Lead compra 1',
            'created_date' => '2026-05-10 10:00:00',
            'status' => 'Convertido',
            'record_type_name' => 'Tasación',
            'owner_id' => '005-audit',
            'owner_name' => 'Comercial Tasacion',
            'fuente_origen' => 'Google',
            'medio_origen' => 'CPC',
            'portal_text' => 'Web',
            'campaign_acquired' => 'Tasacion audit 1',
        ]);

        SalesforceLead::query()->create([
            'salesforce_id' => '00Q-audit-purchase-2',
            'name' => 'Lead compra 2',
            'created_date' => '2026-05-11 10:00:00',
            'status' => 'Convertido',
            'record_type_name' => 'Tasación',
            'owner_id' => '005-audit',
            'owner_name' => 'Comercial Tasacion',
            'fuente_origen' => 'Meta',
            'medio_origen' => 'Paid Social',
            'portal_text' => 'Meta',
            'campaign_acquired' => 'Tasacion audit 2',
        ]);

        SalesforceOpportunity::query()->create([
            'salesforce_id' => '006-audit-purchase',
            'name' => 'Oportunidad compra auditada',
            'created_date' => '2026-05-12 10:00:00',
            'cv_signed_date' => '2026-05-15',
            'record_type_name' => 'Tasacion',
            'stage_name' => 'Contrato',
            'owner_id' => '005-owner-audit',
            'owner_name' => 'Owner compra auditada',
            'account_id' => '001-audit',
            'account_name' => 'Cuenta auditada',
            'portal_resolved' => 'Web',
            'opportunity_source_normalized' => 'Google',
            'opo_for_importe_total' => 14500,
        ]);

        $adminSession = $this->authenticatedSession(ReportUser::ROLE_ADMIN);

        $summary = $this->withSession($adminSession)
            ->getJson('/informes/campanas/data/summary?'.$this->campaignQuery().'&context=tasacion')
            ->assertOk()
            ->json();

        $this->assertSame(1, $summary['kpis']['purchases']);

        $audit = $this->withSession($adminSession)
            ->getJson('/informes/campanas/data/kpi-audit?'.$this->campaignQuery().'&context=tasacion&metric=purchases')
            ->assertOk()
            ->json();

        $auditItem = $audit['items'][0];

        $this->assertSame('purchases', $audit['metric']);
        $this->assertSame(1, $audit['total']);
        $this->assertSame('006-audit-purchase', $auditItem['entity_id']);
        $this->assertSame(['00Q-audit-purchase-1', '00Q-audit-purchase-2'], $auditItem['interest_ids']);
        $this->assertSame(['Tasacion audit 1', 'Tasacion audit 2'], $auditItem['campaign_names']);
        $this->assertSame(['Google', 'Meta'], $auditItem['source_acquired_values']);
        $this->assertSame('Comercial Tasacion', $auditItem['managed_by']);
        $this->assertEquals(14500.0, $auditItem['purchase_amount']);

        $csv = $this->withSession($adminSession)
            ->get('/informes/campanas/export/kpi-audit.csv?'.$this->campaignQuery().'&context=tasacion&metric=purchases')
            ->assertOk()
            ->streamedContent();

        $this->assertStringContainsString('Compras', $csv);
        $this->assertStringContainsString('006-audit-purchase', $csv);
        $this->assertStringContainsString('00Q-audit-purchase-1 | 00Q-audit-purchase-2', $csv);
        $this->assertStringContainsString('Tasacion audit 1 | Tasacion audit 2', $csv);
    }

    public function test_review_campaigns_shows_leads_and_zero_opportunities_in_quality_case(): void
    {
        DB::table('campaign_lead_attributions')->insert([
            $this->attributionRow([
                'interest_id' => '00Q-review-quality-1',
                'campaign_id' => 'review-quality-campaign',
                'campaign_name' => 'Expiey_Catálogo_Campaign',
                'source_campaign_name' => 'Expiey_Catálogo_Campaign',
                'campaign_type' => 'venta',
                'opportunity_id' => null,
                'has_opportunity' => false,
            ]),
            $this->attributionRow([
                'interest_id' => '00Q-review-quality-2',
                'campaign_id' => 'review-quality-campaign',
                'campaign_name' => 'Expiey_Catálogo_Campaign',
                'source_campaign_name' => 'Expiey_Catálogo_Campaign',
                'campaign_type' => 'venta',
                'opportunity_id' => null,
                'has_opportunity' => false,
            ]),
        ]);

        CampaignPlatformDailyMetric::query()->create($this->metricRow([
            'platform' => 'meta',
            'campaign_id' => 'review-quality-campaign',
            'campaign_name' => 'Expiey_Catálogo_Campaign',
            'spend' => 250,
            'clicks' => 80,
            'impressions' => 1000,
        ]));

        $summary = $this->getJson('/informes/campanas/data/summary?'.$this->campaignQuery().'&context=all')
            ->assertOk()
            ->json();

        $review = collect($summary['review_campaigns'])
            ->firstWhere('campaign_name', 'Expiey_Catálogo_Campaign');

        $this->assertNotNull($review);
        $this->assertSame('Intereses / oportunidades', $review['metric']);
        $this->assertSame('2 / 0', $review['value']);
    }

    public function test_tipo_de_campana_y_tipo_del_lead_son_filtros_independientes(): void
    {
        DB::table('campaign_lead_attributions')->insert([
            $this->attributionRow([
                'interest_id' => '00Q-campaign-sale-lead-appraisal',
                'campaign_id' => 'campaign-sale-classification',
                'campaign_name' => 'Expiey_Espana_Marca',
                'source_campaign_name' => 'Expiey_Espana_Marca',
                'campaign_type' => 'venta',
                'interest_type' => 'tasacion',
            ]),
            $this->attributionRow([
                'interest_id' => '00Q-campaign-sale-lead-sale',
                'campaign_id' => 'campaign-sale-classification',
                'campaign_name' => 'Expiey_Espana_Marca',
                'source_campaign_name' => 'Expiey_Espana_Marca',
                'campaign_type' => 'venta',
                'interest_type' => 'venta',
            ]),
        ]);

        SalesforceLead::query()->create([
            'salesforce_id' => '00Q-campaign-sale-lead-appraisal',
            'created_date' => '2026-05-10 10:00:00',
            'record_type_name' => 'TasaciÃ³n',
            'record_type_normalized' => 'tasacion',
        ]);
        SalesforceLead::query()->create([
            'salesforce_id' => '00Q-campaign-sale-lead-sale',
            'created_date' => '2026-05-10 11:00:00',
            'record_type_name' => 'Venta',
            'record_type_normalized' => 'venta',
        ]);

        $allLeadTypes = $this->getJson('/informes/campanas/data/summary?'.$this->campaignQuery().'&context=ventas')
            ->assertOk()
            ->json();
        $appraisalsOnly = $this->getJson('/informes/campanas/data/summary?'.$this->campaignQuery().'&context=ventas&lead_type=Tasaci%C3%B3n')
            ->assertOk()
            ->json();

        $this->assertSame(2, $allLeadTypes['kpis']['leads_salesforce']);
        $this->assertSame(1, $appraisalsOnly['kpis']['leads_salesforce']);
        $this->assertSame('venta', $appraisalsOnly['campaigns'][0]['campaign_type']);
    }

    public function test_kpi_distinct_explica_solapamiento_y_auditoria_identifica_el_lead(): void
    {
        DB::table('campaign_lead_attributions')->insert([
            $this->attributionRow([
                'interest_id' => '00Q-overlap-campaigns',
                'campaign_id' => 'campaign-appraisal-a',
                'campaign_name' => 'Tasador Landing Search',
                'source_campaign_name' => 'TASADOR_LANDING_SEARCH_1',
                'campaign_acquired' => 'TASADOR_LANDING_SEARCH_1',
                'acquired_id' => 'ad-123',
                'campaign_type' => 'tasacion',
                'interest_type' => 'tasacion',
            ]),
            $this->attributionRow([
                'interest_id' => '00Q-overlap-campaigns',
                'platform' => 'google_ads',
                'campaign_id' => 'campaign-appraisal-b',
                'campaign_name' => 'Geo Tasacion',
                'source_campaign_name' => 'Expiey_Leads_Geo_Tasacion',
                'campaign_acquired' => 'Expiey_Leads_Geo_Tasacion',
                'acquired_id' => 'ad-123',
                'campaign_type' => 'tasacion',
                'interest_type' => 'tasacion',
            ]),
        ]);

        CampaignAttribution::query()->create([
            'interest_id' => '00Q-overlap-campaigns',
            'platform' => 'meta',
            'campaign_id' => 'campaign-appraisal-a',
            'campaign_name' => 'Tasador Landing Search',
            'campaign_acquired' => 'TASADOR_LANDING_SEARCH_1',
            'acquired_id' => 'ad-123',
            'attribution_method' => 'ad_id_match',
            'attribution_confidence' => 'high',
            'match_status' => 'matched',
            'campaign_source_type' => 'salesforce',
            'interest_functional_created_at' => '2026-05-10 10:00:00',
        ]);
        SalesforceLead::query()->create([
            'salesforce_id' => '00Q-overlap-campaigns',
            'created_date' => '2026-05-10 10:00:00',
            'salesforce_last_modified_at' => '2026-05-12 08:00:00',
            'synced_at' => '2026-05-12 08:05:00',
            'record_type_name' => 'TasaciÃ³n',
            'record_type_normalized' => 'tasacion',
        ]);

        $summary = $this->getJson('/informes/campanas/data/summary?'.$this->campaignQuery().'&context=tasacion&campaign_status=')
            ->assertOk()
            ->json();

        $this->assertSame(1, $summary['kpis']['leads_salesforce']);
        $this->assertSame(2, $summary['kpis']['lead_attribution_appearances']);
        $this->assertSame(1, $summary['kpis']['lead_attribution_overlap']);
        $this->assertStringContainsString('1 aparici', implode(' ', $summary['warnings']));

        $audit = $this->getJson('/informes/campanas/data/attribution-audit?'.$this->campaignQuery().'&context=tasacion&campaign_status=')
            ->assertOk()
            ->assertJsonPath('total', 2)
            ->json('items');

        $this->assertSame(['00Q-overlap-campaigns'], collect($audit)->pluck('interest_id')->unique()->values()->all());
        $this->assertSame([2], collect($audit)->pluck('campaigns_for_interest')->unique()->values()->all());
        $this->assertTrue(collect($audit)->every(fn (array $row): bool => $row['overlaps_another_campaign']));
        $this->assertSame(['tasacion'], collect($audit)->pluck('interest_type')->unique()->values()->all());

        $csv = $this->get('/informes/campanas/export/attributions.csv?'.$this->campaignQuery().'&context=tasacion&campaign_status=')
            ->assertOk()
            ->streamedContent();

        $this->assertStringContainsString('00Q-overlap-campaigns', $csv);
        $this->assertStringContainsString('TASADOR_LANDING_SEARCH_1', $csv);
        $this->assertStringContainsString('ad_id_match', $csv);
    }

    public function test_opportunity_eliminada_no_elimina_el_lead_de_campanas_pero_anula_metricas_dependientes(): void
    {
        CampaignPlatformDailyMetric::query()->create($this->metricRow([
            'campaign_id' => 'campaign-lifecycle',
            'campaign_name' => 'Venta lifecycle',
            'campaign_type' => 'branding',
        ]));
        SalesforceLead::query()->create([
            'salesforce_id' => '00Q-campaign-deleted-opportunity',
            'created_date' => '2026-05-10 10:00:00',
            'status' => 'Nuevo',
            'is_deleted' => false,
        ]);
        $opportunity = SalesforceOpportunity::query()->create([
            'salesforce_id' => '006-campaign-deleted',
            'created_date' => '2026-05-11 10:00:00',
            'reservation' => true,
            'cv_signed' => true,
            'opo_for_importe_total' => 12000,
        ]);
        $opportunity->update([
            'is_deleted' => true,
            'salesforce_deleted_at' => '2026-09-01 10:00:00',
            'deletion_detection_source' => SalesforceOpportunity::DELETION_SOURCE_QUERY_ALL,
        ]);
        DB::table('campaign_lead_attributions')->insert($this->attributionRow([
            'interest_id' => '00Q-campaign-deleted-opportunity',
            'campaign_id' => 'campaign-lifecycle',
            'campaign_name' => 'Venta lifecycle',
            'campaign_type' => 'branding',
            'opportunity_id' => '006-campaign-deleted',
            'has_opportunity' => true,
            'has_reservation' => true,
            'has_sale' => true,
            'sold_amount' => 12000,
        ]));

        $summary = $this->getJson('/informes/campanas/data/summary?'.$this->campaignQuery())
            ->assertOk()
            ->json();

        $this->assertSame(1, data_get($summary, 'kpis.leads_salesforce'));
        $this->assertSame(0, data_get($summary, 'kpis.opportunities'));
        $this->assertSame(0, data_get($summary, 'kpis.reservations'));
        $this->assertSame(0, data_get($summary, 'kpis.sales'));
        $this->assertNull(data_get($summary, 'kpis.sale_amount'));
        $this->assertSame(1, data_get($summary, 'source_reconciliation.leads.platform'));
        $this->assertSame(0, data_get($summary, 'source_reconciliation.opportunities.platform'));
        $this->assertSame(0, data_get($summary, 'source_reconciliation.results.platform'));

        $leadAudit = $this->getJson('/informes/campanas/data/kpi-audit?'.$this->campaignQuery().'&context=branding')
            ->assertOk()
            ->json();
        $opportunityAudit = $this->getJson('/informes/campanas/data/kpi-audit?'.$this->campaignQuery().'&metric=opportunities')
            ->assertOk()
            ->json();

        $this->assertSame(1, $leadAudit['total']);
        $this->assertSame('00Q-campaign-deleted-opportunity', $leadAudit['items'][0]['entity_id']);
        $this->assertSame(0, $opportunityAudit['total']);
    }

    public function test_opportunity_eliminada_de_tasacion_conserva_lead_y_anula_compra_e_importes(): void
    {
        CampaignPlatformDailyMetric::query()->create($this->metricRow([
            'campaign_id' => 'campaign-lifecycle-appraisal',
            'campaign_name' => 'Tasacion lifecycle',
            'campaign_type' => 'tasacion',
        ]));
        SalesforceLead::query()->create([
            'salesforce_id' => '00Q-campaign-deleted-purchase',
            'created_date' => '2026-05-10 10:00:00',
            'status' => 'Nuevo',
            'record_type_name' => 'Tasacion',
            'is_deleted' => false,
        ]);
        $opportunity = SalesforceOpportunity::query()->create([
            'salesforce_id' => '006-campaign-deleted-purchase',
            'created_date' => '2026-05-11 10:00:00',
            'opo_for_importe_total' => -9000,
        ]);
        $opportunity->update([
            'is_deleted' => true,
            'salesforce_deleted_at' => '2026-09-01 10:00:00',
            'deletion_detection_source' => SalesforceOpportunity::DELETION_SOURCE_QUERY_ALL,
        ]);
        DB::table('campaign_lead_attributions')->insert($this->attributionRow([
            'interest_id' => '00Q-campaign-deleted-purchase',
            'campaign_id' => 'campaign-lifecycle-appraisal',
            'campaign_name' => 'Tasacion lifecycle',
            'campaign_type' => 'tasacion',
            'opportunity_id' => '006-campaign-deleted-purchase',
            'has_opportunity' => true,
            'has_purchase' => true,
        ]));

        $summary = $this->getJson('/informes/campanas/data/summary?'.$this->campaignQuery().'&context=tasacion')
            ->assertOk()
            ->json();

        $this->assertSame(1, data_get($summary, 'kpis.leads_salesforce'));
        $this->assertSame(0, data_get($summary, 'kpis.opportunities'));
        $this->assertSame(0, data_get($summary, 'kpis.purchases'));
        $this->assertNull(data_get($summary, 'kpis.appraisal_amount'));
    }

    public function test_dashboard_reads_preserve_closed_snapshots_attributions_and_export_universe(): void
    {
        CampaignPlatformDailyMetric::query()->create($this->metricRow([
            'campaign_id' => 'integrity-spend', 'spend' => 125, 'clicks' => 5,
        ]));
        CampaignPlatformDailyMetric::query()->create($this->metricRow([
            'campaign_id' => 'integrity-empty',
        ]));
        DB::table('campaign_lead_attributions')->insert($this->attributionRow([
            'campaign_id' => 'integrity-spend', 'interest_id' => 'synthetic-integrity',
        ]));
        $this->postJson('/informes/campanas/investment-closure', ['month' => '2026-05-01'])->assertOk();
        $tables = [
            'campaign_investment_closures', 'campaign_investment_closure_snapshots',
            'campaign_investment_closure_events', 'campaign_attributions',
            'campaign_lead_attributions', 'campaign_platform_daily_metrics',
        ];
        $before = [];
        foreach ($tables as $table) {
            $before[$table] = DB::table($table)->orderBy('id')->get()->toJson();
        }
        $query = $this->campaignQuery().'&campaign_status=';
        $summary = $this->getJson('/informes/campanas/data/summary?'.$query)->assertOk()->json();
        $this->assertEquals(125, $summary['kpis']['spend']);
        $this->assertEquals(1, $summary['kpis']['leads_salesforce']);
        $this->assertEquals(0, $summary['kpis']['sales']);
        $this->assertNull($summary['kpis']['cost_per_sale']);
        $dataset = app(CampaignDashboardDatasetService::class);
        $request = Request::create('/', 'GET', [
            'start_date' => '2026-05-01', 'end_date' => '2026-05-31', 'campaign_status' => '',
        ]);
        $rows = $dataset->campaignRows($request)['items'];
        $this->assertSame(array_map(fn (array $row): array => array_diff_key($row, ['current_status' => true]), $rows), $dataset->exportRows($request));
        $this->assertContains('integrity-empty', array_column($rows, 'campaign_id'));
        foreach (['', '&context=venta', '&context=tasacion', '&campaign_status=active', '&campaign_status=inactive'] as $suffix) {
            $this->getJson('/informes/campanas/data/summary?'.$query.$suffix)->assertOk();
        }
        foreach ($tables as $table) {
            $this->assertSame($before[$table], DB::table($table)->orderBy('id')->get()->toJson(), $table);
        }
    }

    public function test_approved_economic_review_adds_accounts_without_reopening_or_overwriting_certified_snapshot(): void
    {
        CampaignPlatformDailyMetric::query()->create($this->metricRow([
            'account_id' => '404401023373564',
            'campaign_id' => 'review-motor',
            'campaign_name' => 'Campaña corregida Motor',
            'spend' => 10,
        ]));

        $this->postJson('/informes/campanas/investment-closure', ['month' => '2026-05-01'])
            ->assertOk();
        $snapshotBefore = DB::table('campaign_investment_closure_snapshots')
            ->where('version', 1)
            ->value('economic_rows');

        $reviewRows = [
            [
                'platform' => 'meta', 'account_id' => '3255621857981389',
                'campaign_id' => 'review-new-cars', 'campaign_name' => 'Campaña New Cars',
                'spend' => 30, 'impressions' => 200, 'clicks' => 20,
                'platform_leads' => 2, 'platform_leads_rows' => 2, 'platform_conversions' => 0,
            ],
        ];

        $this->postJson('/informes/campanas/investment-closure/review', [
            'month' => '2026-05-01',
            'reason' => 'Corrección de cuentas y métricas publicitarias',
            'source_cutoff_at' => '2026-06-01 00:00:00',
            'base_version' => 0,
            'source_type' => 'manual_adjustment',
            'authorization_reference' => 'AUDIT-2026-05-REVIEW-001',
            'rows' => $reviewRows,
        ])->assertOk()->assertJsonPath('status', 'prepared');

        $beforeApproval = $this->getJson('/informes/campanas/data/summary?start_date=2026-05-01&end_date=2026-05-31&campaign_status=&business_scope=consolidated')
            ->assertOk()
            ->assertJsonPath('kpis.spend', 10)
            ->assertJsonPath('investment_closure.economic_review.status', 'prepared')
            ->json();
        $this->assertSame(1, count($beforeApproval['campaigns']));

        $this->postJson('/informes/campanas/investment-closure/review/approve', [
            'month' => '2026-05-01', 'version' => 1,
        ])->assertOk()->assertJsonPath('status', 'approved');

        $this->postJson('/informes/campanas/investment-closure/review', [
            'month' => '2026-05-01', 'reason' => 'Intento de revisión con base obsoleta',
            'source_cutoff_at' => '2026-06-01 00:00:00', 'base_version' => 0,
            'source_type' => 'manual_adjustment', 'authorization_reference' => 'AUDIT-STALE-BASE-001',
            'rows' => [$reviewRows[0]],
        ])->assertUnprocessable();

        $this->postJson('/informes/campanas/investment-closure/review', [
            'month' => '2026-05-01', 'reason' => 'Incorporación autorizada de la cuenta Renting',
            'source_cutoff_at' => '2026-06-01 00:00:00', 'base_version' => 1,
            'source_type' => 'manual_adjustment', 'authorization_reference' => 'AUDIT-2026-05-REVIEW-002',
            'rows' => [[
                'platform' => 'meta', 'account_id' => '3623386994636303', 'campaign_id' => 'review-renting',
                'campaign_name' => 'Campaña Renting', 'spend' => 40, 'impressions' => 300, 'clicks' => 30,
                'platform_leads' => 3, 'platform_leads_rows' => 3, 'platform_conversions' => 0,
            ]],
        ])->assertOk()->assertJsonPath('status', 'prepared');
        $this->postJson('/informes/campanas/investment-closure/review/approve', [
            'month' => '2026-05-01', 'version' => 2,
        ])->assertOk()->assertJsonPath('status', 'approved');

        $this->postJson('/informes/campanas/investment-closure/review', [
            'month' => '2026-05-01', 'reason' => 'Corrección posterior de la campaña Motor',
            'source_cutoff_at' => '2026-06-01 00:00:00', 'base_version' => 2,
            'source_type' => 'manual_adjustment', 'authorization_reference' => 'AUDIT-2026-05-REVIEW-003',
            'rows' => [[
                'platform' => 'meta', 'account_id' => '404401023373564', 'campaign_id' => 'review-motor',
                'campaign_name' => 'Campaña Motor renombrada', 'spend' => 20, 'impressions' => 150, 'clicks' => 15,
                'platform_leads' => 2, 'platform_leads_rows' => 2, 'platform_conversions' => 0,
            ]],
        ])->assertOk()->assertJsonPath('status', 'prepared');
        $this->postJson('/informes/campanas/investment-closure/review/approve', [
            'month' => '2026-05-01', 'version' => 3,
        ])->assertOk()->assertJsonPath('status', 'approved');

        $summary = $this->getJson('/informes/campanas/data/summary?start_date=2026-05-01&end_date=2026-05-31&campaign_status=&business_scope=consolidated')
            ->assertOk()
            ->json();

        $this->assertSame(90.0, (float) $summary['kpis']['spend']);
        $campaignIds = array_column($summary['campaigns'], 'campaign_id');
        sort($campaignIds);
        $this->assertSame(['review-motor', 'review-new-cars', 'review-renting'], $campaignIds);
        $this->assertSame(20.0, (float) collect($summary['campaigns'])->firstWhere('campaign_id', 'review-motor')['spend']);
        $this->assertSame('Campaña Motor renombrada', collect($summary['campaigns'])->firstWhere('campaign_id', 'review-motor')['campaign_name']);
        $this->assertSame('closed', DB::table('campaign_investment_closures')->where('month', '2026-05-01')->value('status'));
        $this->assertSame($snapshotBefore, DB::table('campaign_investment_closure_snapshots')->where('version', 1)->value('economic_rows'));
        $this->assertSame(3, DB::table('campaign_investment_closure_reviews')->where('status', 'approved')->count());
        $this->assertSame(3, DB::table('campaign_investment_closure_review_rows')->count());
    }

    public function test_provider_review_requires_a_completed_run_and_matches_local_campaign_metrics(): void
    {
        CampaignPlatformDailyMetric::query()->create($this->metricRow([
            'campaign_id' => 'provider-review', 'spend' => 12.5, 'impressions' => 120, 'clicks' => 12,
            'platform_leads' => 2, 'platform_conversions' => 1,
        ]));
        $this->postJson('/informes/campanas/investment-closure', ['month' => '2026-05-01'])->assertOk();
        $runId = DB::table('report_sync_runs')->insertGetId([
            'dataset' => 'campaign_platform_daily_metrics', 'source' => 'meta', 'status' => 'completed',
            'period_start_at' => '2026-04-30 22:00:00', 'period_end_at' => '2026-06-01 00:00:00',
            'source_cutoff_at' => '2026-06-01 01:00:00', 'started_at' => '2026-06-01 01:00:00',
            'completed_at' => '2026-06-01 01:01:00', 'timezone' => 'Europe/Madrid',
            'stats' => json_encode(['account_ids' => ['404401023373564'], 'range_start' => '2026-05-01', 'range_end_exclusive' => '2026-06-01']),
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->postJson('/informes/campanas/investment-closure/review', [
            'month' => '2026-05-01', 'reason' => 'Revisión con evidencia de proveedor verificable',
            'source_cutoff_at' => '2026-06-01 00:00:00', 'base_version' => 0, 'source_type' => 'provider',
            'source_run_ids' => [$runId], 'rows' => [[
                'platform' => 'meta', 'account_id' => '404401023373564', 'campaign_id' => 'provider-review',
                'campaign_name' => 'Campana', 'spend' => 12.5, 'impressions' => 120, 'clicks' => 12,
                'platform_leads' => 2, 'platform_leads_rows' => 1, 'platform_conversions' => 1,
            ]],
        ])->assertOk()->assertJsonPath('status', 'prepared');

        $review = DB::table('campaign_investment_closure_reviews')->first();
        $this->assertSame('provider', $review->source_type);
        $this->assertSame('provider_verified', json_decode(DB::table('campaign_investment_closure_review_rows')->value('economic_row'), true)['economic_source_type']);
    }

    public function test_provider_review_rejects_unverifiable_amounts_and_negative_adjustments(): void
    {
        CampaignPlatformDailyMetric::query()->create($this->metricRow([
            'campaign_id' => 'provider-review-invalid', 'spend' => 12.5,
        ]));
        $this->postJson('/informes/campanas/investment-closure', ['month' => '2026-05-01'])->assertOk();
        $runId = DB::table('report_sync_runs')->insertGetId([
            'dataset' => 'campaign_platform_daily_metrics', 'source' => 'meta', 'status' => 'completed',
            'period_start_at' => '2026-04-30 22:00:00', 'period_end_at' => '2026-06-01 00:00:00',
            'source_cutoff_at' => '2026-06-01 01:00:00', 'started_at' => '2026-06-01 01:00:00',
            'completed_at' => '2026-06-01 01:01:00', 'timezone' => 'Europe/Madrid',
            'stats' => json_encode(['account_ids' => ['404401023373564'], 'range_start' => '2026-05-01', 'range_end_exclusive' => '2026-06-01']),
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $row = [
            'platform' => 'meta', 'account_id' => '404401023373564', 'campaign_id' => 'provider-review-invalid',
            'campaign_name' => 'Campana', 'spend' => 99, 'impressions' => 0, 'clicks' => 0,
            'platform_leads' => 0, 'platform_leads_rows' => 0, 'platform_conversions' => 0,
        ];
        $this->postJson('/informes/campanas/investment-closure/review', [
            'month' => '2026-05-01', 'reason' => 'Revisión que no coincide con proveedor',
            'source_cutoff_at' => '2026-06-01 00:00:00', 'base_version' => 0, 'source_type' => 'provider',
            'source_run_ids' => [$runId], 'rows' => [$row],
        ])->assertUnprocessable();

        $row['spend'] = -1;
        $this->postJson('/informes/campanas/investment-closure/review', [
            'month' => '2026-05-01', 'reason' => 'Corrección manual negativa inválida',
            'source_cutoff_at' => '2026-06-01 00:00:00', 'base_version' => 0, 'source_type' => 'manual_adjustment',
            'authorization_reference' => 'AUDIT-INVALID-NEGATIVE', 'rows' => [$row],
        ])->assertUnprocessable();
    }

    public function test_current_status_sync_changes_only_additive_metadata_outside_economic_cache_and_csv(): void
    {
        Http::preventStrayRequests();
        CampaignPlatformDailyMetric::query()->create($this->metricRow([
            'campaign_id' => '12345', 'account_id' => 'act_1', 'spend' => 1234.56,
            'impressions' => 9999, 'clicks' => 1234,
        ]));
        DB::table('campaign_lead_attributions')->insert($this->attributionRow([
            'campaign_id' => '12345', 'interest_id' => 'sf-current-status',
        ]));
        config(['campaigns.business_scopes.hr_motor.accounts.meta' => ['act_1']]);
        $this->postJson('/informes/campanas/investment-closure', ['month' => '2026-05-01'])->assertOk();
        $query = $this->campaignQuery().'&campaign_status=';
        $before = $this->getJson('/informes/campanas/data/summary?'.$query)->assertOk()->json();
        $csvBefore = $this->get('/informes/campanas/export/campaigns.csv?'.$query)->assertOk()->streamedContent();
        $tables = ['campaign_platform_daily_metrics', 'campaign_attributions', 'campaign_lead_attributions',
            'campaign_investment_closures', 'campaign_investment_closure_snapshots', 'campaign_investment_closure_events'];
        $databaseBefore = [];
        foreach ($tables as $table) {
            $databaseBefore[$table] = DB::table($table)->orderBy('id')->get()->toJson();
        }
        config(['campaign_current_status.enabled' => true,
            'operations.scheduled_task_keys' => CampaignCurrentStatusService::TASK,
            'services.meta_ads.access_token' => 'synthetic',
            'services.meta_ads.ad_account_ids' => ['act_1'], 'services.google_ads.customer_ids' => [],
        ]);
        Http::fake(['graph.facebook.com/*' => Http::response(['data' => [[
            'id' => '12345', 'account_id' => '1', 'status' => 'PAUSED', 'effective_status' => 'PAUSED',
        ]]])]);
        $this->artisan('operations:run', ['task' => CampaignCurrentStatusService::TASK])->assertSuccessful();
        $sentAfterSync = Http::recorded()->count();
        // Same warm economic cache; metadata must nevertheless change immediately.
        $after = $this->getJson('/informes/campanas/data/summary?'.$query)->assertOk()->json();
        $this->assertSame($before['kpis'], $after['kpis']);
        $strip = fn (array $row): array => array_diff_key($row, ['current_status' => true]);
        $this->assertSame(array_map($strip, $before['campaigns']), array_map($strip, $after['campaigns']));
        $this->assertSame('Activa', $after['campaigns'][0]['campaign_status_label']);
        $this->assertSame('Pausada', $after['campaigns'][0]['current_status']['label']);
        $this->assertSame($csvBefore, $this->get('/informes/campanas/export/campaigns.csv?'.$query)->assertOk()->streamedContent());
        foreach ($tables as $table) {
            $this->assertSame($databaseBefore[$table], DB::table($table)->orderBy('id')->get()->toJson(), $table);
        }
        $this->travel(24)->hours();
        $stale = $this->getJson('/informes/campanas/data/campaigns?'.$query)->assertOk()->json('items.0.current_status');
        $this->assertSame('stale', $stale['availability']);
        $this->assertSame($sentAfterSync, Http::recorded()->count());
        $this->travelBack();
    }

    public function test_current_status_is_neutral_for_merged_accounts_without_changing_economics(): void
    {
        Http::preventStrayRequests();
        config(['campaigns.business_scopes.hr_motor.accounts.meta' => ['act_1', 'act_2']]);
        foreach ([['act_1', 'Campana Compartida', 120], ['act_2', ' CAMPANA COMPARTIDA ', 230]] as [$account, $name, $spend]) {
            CampaignPlatformDailyMetric::query()->create($this->metricRow([
                'campaign_id' => '12345', 'account_id' => $account, 'campaign_name' => $name, 'spend' => $spend,
            ]));
        }
        $query = $this->campaignQuery().'&campaign_status=';
        $before = $this->getJson('/informes/campanas/data/summary?'.$query)->assertOk()->json();
        $csvBefore = $this->get('/informes/campanas/export/campaigns.csv?'.$query)->assertOk()->streamedContent();
        $metricsBefore = DB::table('campaign_platform_daily_metrics')->orderBy('id')->get()->toJson();
        $this->assertCount(1, $before['campaigns']);
        $this->assertEquals(350, $before['campaigns'][0]['spend']);
        config(['campaign_current_status.enabled' => true,
            'operations.scheduled_task_keys' => CampaignCurrentStatusService::TASK,
            'services.meta_ads.access_token' => 'synthetic',
            'services.meta_ads.ad_account_ids' => ['act_1', 'act_2'], 'services.google_ads.customer_ids' => []]);
        Http::fake([
            '*act_1/campaigns*' => Http::response(['data' => [['id' => '12345', 'account_id' => '1', 'status' => 'ACTIVE', 'effective_status' => 'ACTIVE']]]),
            '*act_2/campaigns*' => Http::response(['data' => [['id' => '12345', 'account_id' => '2', 'status' => 'PAUSED', 'effective_status' => 'PAUSED']]]),
        ]);
        $this->artisan('operations:run', ['task' => CampaignCurrentStatusService::TASK])->assertSuccessful();
        $after = $this->getJson('/informes/campanas/data/summary?'.$query)->assertOk()->json();
        $detail = $this->getJson('/informes/campanas/data/campaigns?'.$query)->assertOk()->json('items');
        $this->assertSame($before['kpis'], $after['kpis']);
        $this->assertSame($before['campaigns'], $after['campaigns']);
        $this->assertSame($after['campaigns'][0]['current_status'], $detail[0]['current_status']);
        $this->assertSame('Estado no disponible', $detail[0]['current_status']['label']);
        $this->assertSame('ambiguous_account_identity', $detail[0]['current_status']['reason']);
        $this->assertNull($detail[0]['current_status']['account_id']);
        $this->assertNull($detail[0]['current_status']['raw_status']);
        $this->assertSame($csvBefore, $this->get('/informes/campanas/export/campaigns.csv?'.$query)->assertOk()->streamedContent());
        $this->assertSame($metricsBefore, DB::table('campaign_platform_daily_metrics')->orderBy('id')->get()->toJson());
        $request = Request::create('/informes/campanas/data/campaigns?'.$query);
        foreach (app(CampaignDashboardDatasetService::class)->exportRows($request) as $row) {
            $this->assertArrayNotHasKey('current_status', $row);
        }
        // Account filtering still selects the same historical economic universe.
        $single = $this->getJson('/informes/campanas/data/campaigns?'.$query.'&account_id=act_2')->assertOk()->json('items');
        $this->assertCount(1, $single);
        $this->assertEquals(230, $single[0]['spend']);
        $this->assertSame('Pausada', $single[0]['current_status']['label']);
    }

    public function test_same_campaign_id_with_different_names_keeps_independent_account_identity(): void
    {
        config(['campaigns.business_scopes.hr_motor.accounts.meta' => ['act_1', 'act_2', 'act_3']]);
        foreach ([['act_1', 'Una campana', 120], ['act_2', 'Otra campana', 230], ['act_3', 'Sin cuenta', 40]] as [$account, $name, $spend]) {
            CampaignPlatformDailyMetric::query()->create($this->metricRow([
                'campaign_id' => '12345', 'account_id' => $account, 'campaign_name' => $name, 'spend' => $spend,
            ]));
        }
        $rows = $this->getJson('/informes/campanas/data/campaigns?'.$this->campaignQuery().'&campaign_status=')->assertOk()->json('items');
        $this->assertCount(3, $rows);
        $this->assertEquals(390, array_sum(array_column($rows, 'spend')));
        foreach ($rows as $row) {
            $this->assertFalse($row['current_status']['identity_ambiguous'] ?? false);
            $this->assertSame('unavailable', $row['current_status']['availability']);
        }
    }

    public function test_approved_result_denominators_and_zero_cost_contract(): void
    {
        $service = app(CampaignDashboardDatasetService::class);
        $count = new \ReflectionMethod($service, 'resultCountForRow');
        $cost = new \ReflectionMethod($service, 'costPerResultForRow');
        $totals = new \ReflectionMethod($service, 'resultCountForTotals');
        $row = ['spend' => 120, 'sales' => 2, 'purchases' => 3, 'opportunities' => 4, 'leads_salesforce' => 5];
        foreach (['venta' => 2, 'tasacion' => 3, 'exposicion' => 4, 'branding' => 5, 'otros' => 5] as $type => $expected) {
            $typed = array_merge($row, ['campaign_type' => $type]);
            $this->assertSame($expected, $count->invoke($service, $typed));
            $this->assertSame($expected, $totals->invoke($service, $row, $type));
            $this->assertEquals(120 / $expected, $cost->invoke($service, $typed));
            $this->assertEquals(0, $cost->invoke($service, array_merge($typed, ['spend' => 0])));
        }
        $this->assertNull($cost->invoke($service, ['campaign_type' => 'venta', 'spend' => 120, 'sales' => 0]));
    }

    public function test_historical_status_labels_match_final_filter_when_advertising_evidence_exists(): void
    {
        $cases = [
            ['meta-active', 'meta', 'ACTIVE', 'ACTIVE', 'Activa'],
            ['meta-paused', 'meta', 'PAUSED', 'PAUSED', 'Inactiva'],
            ['google-active', 'google_ads', 'ENABLED', null, 'Activa'],
            ['google-paused', 'google_ads', 'PAUSED', null, 'Inactiva'],
            ['google-removed', 'google_ads', 'REMOVED', null, 'Inactiva'],
            ['empty-active', 'meta', 'ACTIVE', 'ACTIVE', 'Activa'],
        ];
        foreach ($cases as [$id, $platform, $status, $effective, $label]) {
            CampaignPlatformDailyMetric::query()->create($this->metricRow([
                'campaign_id' => $id, 'campaign_name' => $id, 'platform' => $platform,
                'campaign_status' => $status, 'campaign_effective_status' => $effective,
                'spend' => $id === 'empty-active' ? 0 : 10,
            ]));
        }
        $dataset = app(CampaignDashboardDatasetService::class);
        $request = Request::create('/', 'GET', [
            'start_date' => '2026-05-01', 'end_date' => '2026-05-31', 'campaign_status' => '',
        ]);
        $rows = $dataset->campaignRows($request)['items'];
        $this->assertSame(array_map(fn (array $row): array => array_diff_key($row, ['current_status' => true]), $rows), $dataset->exportRows($request));
        $byId = collect($rows)->keyBy('campaign_id');
        $isActive = new \ReflectionMethod($dataset, 'campaignIsActive');
        $mainRows = new \ReflectionMethod($dataset, 'mainCampaignRows');
        foreach ($cases as [$id, $platform, $status, $effective, $label]) {
            $row = $byId[$id];
            $this->assertSame($label, $row['campaign_status_label']);
            $this->assertSame($label === 'Activa', $isActive->invoke($dataset, $row));
            foreach (['active', 'inactive'] as $filter) {
                $filters = array_merge($dataset->filters($request), ['campaign_status' => $filter]);
                $selected = $mainRows->invoke($dataset, [$row], $filters);
                $this->assertCount(($filter === 'active') === ($label === 'Activa') ? 1 : 0, $selected);
            }
        }
        $csv = $this->get('/informes/campanas/export/campaigns.csv?'.$this->campaignQuery().'&campaign_status=')->assertOk()->streamedContent();
        $csvRows = array_map('str_getcsv', array_filter(explode("\n", trim($csv))));
        $header = array_shift($csvRows);
        $labelColumn = array_search('Estado campana', $header, true);
        $idColumn = array_search('Campaign ID', $header, true);
        $this->assertNotFalse($labelColumn);
        $this->assertNotFalse($idColumn);
        foreach ($csvRows as $csvRow) {
            $this->assertSame($byId[$csvRow[$idColumn]]['campaign_status_label'], $csvRow[$labelColumn]);
        }
    }

    public function test_legacy_label_before_attribution_is_not_a_reliable_status_without_advertising_evidence(): void
    {
        CampaignPlatformDailyMetric::query()->create($this->metricRow([
            'campaign_id' => 'status-late-interest', 'campaign_name' => 'status-late-interest',
            'campaign_status' => null, 'campaign_effective_status' => null,
        ]));
        DB::table('campaign_lead_attributions')->insert($this->attributionRow([
            'interest_id' => 'synthetic-late-interest', 'campaign_id' => 'status-late-interest',
            'campaign_name' => 'status-late-interest',
        ]));
        DB::table('campaign_lead_attributions')->insert($this->attributionRow([
            'interest_id' => 'synthetic-only-interest', 'campaign_id' => 'status-only-interest',
            'campaign_name' => 'status-only-interest',
        ]));
        $dataset = app(CampaignDashboardDatasetService::class);
        $request = Request::create('/', 'GET', [
            'start_date' => '2026-05-01', 'end_date' => '2026-05-31', 'campaign_status' => '',
        ]);
        $rows = $dataset->campaignRows($request)['items'];
        $this->assertSame(array_map(fn (array $row): array => array_diff_key($row, ['current_status' => true]), $rows), $dataset->exportRows($request));
        $byId = collect($rows)->keyBy('campaign_id');
        $this->assertSame('Inactiva', $byId['status-late-interest']['campaign_status_label']);
        $this->assertNull($byId['status-only-interest']['campaign_status_label']);
        $isActive = new \ReflectionMethod($dataset, 'campaignIsActive');
        $this->assertTrue($isActive->invoke($dataset, $byId['status-late-interest']));
        $this->assertTrue($isActive->invoke($dataset, $byId['status-only-interest']));
    }

    public function test_review_benchmarks_and_top_eight_use_only_positive_spend_advertising_rows(): void
    {
        $dataset = app(CampaignDashboardDatasetService::class);
        $review = new \ReflectionMethod($dataset, 'reviewCampaigns');
        $base = [
            'platform' => 'meta', 'campaign_source_type' => 'platform_campaign',
            'campaign_type' => 'venta', 'campaign_status' => 'ACTIVE', 'campaign_effective_status' => 'ACTIVE',
            'campaign_name' => 'Synthetic paid', 'campaign_id' => 'paid',
            'clicks' => 10, 'leads_salesforce' => 10, 'opportunities' => 5,
            'sales' => 1, 'purchases' => 0, 'spend' => 100,
        ];
        $paid = [
            array_merge($base, ['campaign_id' => 'high', 'spend' => 1000]),
            array_merge($base, ['campaign_id' => 'low-1']),
            array_merge($base, ['campaign_id' => 'low-2', 'platform' => 'google_ads', 'campaign_status' => 'ENABLED']),
        ];
        $excluded = [
            array_merge($base, ['platform' => 'salesforce', 'campaign_source_type' => 'salesforce_origin', 'spend' => 100000]),
            array_merge($base, ['platform' => 'salesforce', 'campaign_source_type' => 'salesforce_campaign_without_spend', 'spend' => 0]),
            array_merge($base, ['spend' => 0, 'opportunities' => 0]),
            array_merge($base, ['spend' => -1]),
            array_merge($base, ['spend' => null]),
            array_merge($base, ['spend' => 'invalid']),
        ];
        $rows = array_merge($paid, $excluded);
        $before = $rows;
        $expected = $review->invoke($dataset, $paid, []);
        $actual = $review->invoke($dataset, $rows, []);
        $this->assertSame($expected, $actual);
        $this->assertSame($before, $rows);
        $this->assertCount(1, $actual);
        $this->assertSame('high', $actual[0]['campaign_id']);
        $this->assertSame('Coste alto', $actual[0]['reason']);
        $this->assertSame(1000.0, $actual[0]['cost_per_result']);
        $tracking = [
            array_merge($base, ['campaign_id' => 'tracking-1', 'spend' => 200, 'leads_salesforce' => 0]),
            array_merge($base, ['campaign_id' => 'tracking-2', 'spend' => 300, 'leads_salesforce' => 0]),
        ];
        $top = $review->invoke($dataset, array_merge($tracking, $excluded), []);
        $this->assertSame(['tracking-2', 'tracking-1'], array_column($top, 'campaign_id'));
    }

    private function authenticatedSession(string $role): array
    {
        $this->reportUserSequence++;
        $user = ReportUser::query()->create([
            'name' => 'Campaign '.$role,
            'email' => 'campaign-'.$role.'-'.$this->reportUserSequence.'@example.test',
            'password' => Hash::make('campaign-test-password'),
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

    private function campaignQuery(): string
    {
        return http_build_query([
            'start_date' => '2026-05-01',
            'end_date' => '2026-05-31',
        ]);
    }

    private function disableInterestPublication(): void
    {
        DB::table('salesforce_interest_publication')->where('id', 1)->update([
            'generation_id' => null,
            'watermark_at' => null,
        ]);
        app()->forgetInstance(InterestGenerationReader::class);
    }

    private function platformRun(string $platform, string $start, string $endExclusive, string $status = 'completed', bool $includeStats = true, ?array $accountIds = null): void
    {
        $accountIds ??= CampaignBusinessScope::accounts(CampaignBusinessScope::HR_MOTOR, $platform);
        DB::table('report_sync_runs')->insert([
            'dataset' => 'campaign_platform_daily_metrics',
            'source' => $platform,
            'status' => $status,
            'period_start_at' => $start,
            'period_end_at' => $endExclusive,
            'source_cutoff_at' => $status === 'completed' ? $endExclusive : null,
            'started_at' => $start,
            'completed_at' => $status === 'completed' ? $endExclusive : null,
            'timezone' => 'Europe/Madrid',
            'stats' => json_encode(array_merge(
                ['account_ids' => $accountIds],
                $includeStats ? [
                    'range_start' => substr($start, 0, 10),
                    'range_end_exclusive' => substr($endExclusive, 0, 10),
                ] : [],
            )),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function metricRow(array $overrides = []): array
    {
        $attributes = array_merge([
            'platform' => 'meta',
            'metric_date' => '2026-05-10',
            'account_id' => '404401023373564',
            'campaign_id' => 'camp-1',
            'campaign_name' => 'Campana',
            'campaign_status' => 'ENABLED',
            'campaign_effective_status' => 'ACTIVE',
            'spend' => 0,
            'impressions' => 0,
            'clicks' => 0,
            'raw_payload' => [],
            'synced_at' => '2026-05-10 12:00:00',
        ], $overrides);

        if (! array_key_exists('account_id', $overrides)) {
            $attributes['account_id'] = ($attributes['platform'] ?? null) === 'google_ads'
                ? '8747183148'
                : '404401023373564';
        }

        $attributes['unique_key'] = CampaignPlatformDailyMetric::uniqueKey($attributes);

        return $attributes;
    }

    private function attributionRow(array $overrides = []): array
    {
        $row = array_merge([
            'interest_id' => '00Q-default',
            'interest_functional_created_at' => '2026-05-10 10:00:00',
            'interest_status' => 'Nuevo',
            'interest_type' => 'venta',
            'interest_is_deleted' => false,
            'platform' => 'meta',
            'campaign_id' => 'campaign-default',
            'campaign_name' => 'Campaign default',
            'source_campaign_name' => 'Campaign default',
            'campaign_type' => 'venta',
            'opportunity_id' => null,
            'has_reservation' => false,
            'has_sale' => false,
            'has_purchase' => false,
            'created_at' => now(),
            'updated_at' => now(),
        ], $overrides);

        if (! array_key_exists('account_id', $overrides)) {
            $row['account_id'] = ($row['platform'] ?? null) === 'google_ads'
                ? '8747183148'
                : (($row['platform'] ?? null) === 'salesforce' ? null : '404401023373564');
        }

        if (! array_key_exists('campaign_source_type', $overrides)) {
            $row['campaign_source_type'] = ($row['platform'] ?? null) === 'salesforce'
                ? 'salesforce_campaign_without_spend'
                : 'platform_campaign';
        }

        return $row;
    }
}
