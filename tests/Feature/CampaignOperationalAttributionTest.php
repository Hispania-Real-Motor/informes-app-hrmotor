<?php

namespace Tests\Feature;

use App\Models\ReportUser;
use App\Services\Campaigns\CampaignAttributionBuilderService;
use App\Services\Campaigns\CampaignBusinessScope;
use App\Services\Campaigns\CampaignDailyOperationalAutomation;
use App\Services\Campaigns\CampaignDashboardDatasetService;
use App\Services\Campaigns\CampaignOperationalAttributionBuilder;
use App\Services\Operations\OperationalTaskService;
use App\Services\Reports\Leads\ProvisionalInterestSourceUnavailable;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\TestCase;

class CampaignOperationalAttributionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config()->set('app.key', 'base64:'.base64_encode(str_repeat('c', 32)));
        config()->set('campaign_operational.october_2026_enabled', true);
        config()->set('services.informes_auth.enabled', true);
    }

    public function test_operational_metric_lookup_requires_account_identity_for_economic_campaigns(): void
    {
        $lookup = app(CampaignAttributionBuilderService::class)->operationalMetricLookup(
            CarbonImmutable::parse('2026-10-01'),
            CarbonImmutable::parse('2026-11-01'),
            [
                ['platform' => 'meta', 'account_id' => 'account-a', 'campaign_id' => 'shared-campaign-id', 'campaign_name' => 'Campana compartida'],
                ['platform' => 'meta', 'account_id' => 'account-b', 'campaign_id' => 'shared-campaign-id', 'campaign_name' => 'Campana compartida'],
            ],
            ['meta'],
            [['platform' => 'meta', 'account_id' => 'account-a', 'campaign_id' => 'shared-campaign-id', 'campaign_name' => 'Campana compartida']],
        );

        $this->assertCount(1, $lookup['campaign_id']['sharedcampaignid']);
        $this->assertSame('account-a', $lookup['campaign_id']['sharedcampaignid'][0]['account_id']);
    }

    public function test_operational_matching_keeps_cross_account_ad_ids_ambiguous(): void
    {
        $lookup = app(CampaignAttributionBuilderService::class)->operationalMetricLookup(
            CarbonImmutable::parse('2026-10-01'),
            CarbonImmutable::parse('2026-11-01'),
            [
                ['platform' => 'meta', 'account_id' => 'account-a', 'campaign_id' => 'shared-campaign-id', 'campaign_name' => 'Campana cuenta A', 'ad_id' => 'ad-account-a'],
                ['platform' => 'meta', 'account_id' => 'account-b', 'campaign_id' => 'shared-campaign-id', 'campaign_name' => 'Campana cuenta B', 'ad_id' => 'ad-account-b'],
            ],
            ['meta'],
            [
                ['platform' => 'meta', 'account_id' => 'account-a', 'campaign_id' => 'shared-campaign-id', 'campaign_name' => 'Campana cuenta A'],
                ['platform' => 'meta', 'account_id' => 'account-b', 'campaign_id' => 'shared-campaign-id', 'campaign_name' => 'Campana cuenta B'],
            ],
        );

        $resolved = app(CampaignAttributionBuilderService::class)->resolveOperationalCampaign((object) [
            'campaign_acquired' => 'Campana compartida',
            'acquired_id' => 'ad-account-a',
            'content_acquired' => 'ad-account-b',
            'acquired_id_source_field' => 'salesforce_interests.utm_id',
            'content_acquired_source_field' => 'salesforce_interests.utm_content',
        ], $lookup);

        $this->assertSame('ambiguous', $resolved['method']);
        $this->assertSame('ambiguous_attribution', $resolved['campaign_source_type']);
        $this->assertSame(2, $resolved['match_candidate_count']);
    }

    public function test_closed_october_build_is_versioned_and_does_not_touch_official_or_economic_rows(): void
    {
        $source = $this->operationalMonth('2026-10', 2);
        $this->closedOctober();
        $beforeClosure = DB::table('campaign_investment_closures')->first();
        $beforeSnapshot = DB::table('campaign_investment_closure_snapshots')->first();
        $first = app(CampaignOperationalAttributionBuilder::class)->build(2026, 10);
        $this->assertSame('prepared', $first['status']);
        $this->assertNull(DB::table('campaign_operational_months')->value('active_run_id'));
        $this->assertSame(2, $first['attributions_count']);
        $this->assertFalse($first['opportunity_coverage_complete']);
        $this->assertSame($source, (int) DB::table('campaign_operational_runs')->value('interest_run_id'));
        $this->assertSame(0, DB::table('campaign_attributions')->count());
        $this->assertSame(0, DB::table('campaign_lead_attributions')->count());
        $this->assertEquals($beforeClosure, DB::table('campaign_investment_closures')->first());
        $this->assertEquals($beforeSnapshot, DB::table('campaign_investment_closure_snapshots')->first());
        $this->assertSame(2, DB::table('campaign_operational_attributions')->count());
        $this->assertFalse(Schema::hasColumn('campaign_operational_attributions', 'utm_campaign'));
        $this->assertFalse(Schema::hasColumn('campaign_operational_attributions', 'owner_name'));
        $this->assertFalse(Str::contains(DB::table('campaign_operational_attributions')->first()->interest_key, 'a01'));
        $this->assertSame($first['run_id'], app(CampaignOperationalAttributionBuilder::class)->build(2026, 10)['run_id']);
        $this->assertSame(1, DB::table('campaign_operational_runs')->count());
        $this->assertSame('completed', app(CampaignOperationalAttributionBuilder::class)->activate(2026, 10, $first['run_id'])['status']);
        $this->assertSame($first['run_id'], DB::table('campaign_operational_months')->value('active_run_id'));
        $this->assertTrue(app(CampaignOperationalAttributionBuilder::class)->activate(2026, 10, $first['run_id'])['reused']);
    }

    public function test_admin_sees_provisional_interest_counts_with_unknown_opportunities_and_version_invalidation(): void
    {
        $this->operationalMonth('2026-10', 2);
        $this->closedOctober();
        $this->buildAndActivate(2026, 10);
        $admin = $this->reportUser(ReportUser::ROLE_ADMIN);
        $this->withSession($this->sessionFor($admin));
        $url = '/informes/campanas/data/summary?source=operational&start_date=2026-10-01&end_date=2026-10-31&campaign_status=';
        $summary = $this->getJson($url)->assertOk()->assertHeader('Cache-Control', 'no-store, private')
            ->assertJsonPath('availability.mode', 'operational_provisional')
            ->assertJsonPath('kpis.interests_salesforce', 2)
            ->assertJsonPath('kpis.opportunities', null)
            ->assertJsonPath('operational_evidence.economic_state', 'closed')
            ->json();
        $meta = collect($summary['platform_comparison'])->firstWhere('platform', 'meta');
        $this->assertNotNull($meta);
        $this->assertSame(2, $meta['interests_salesforce']);
        $this->assertNull($meta['opportunities']);
        $this->assertNull($meta['result_count']);
        $this->getJson('/informes/campanas/data/summary?start_date=2026-10-01&end_date=2026-10-31')
            ->assertOk()
            ->assertJsonPath('availability.mode', 'operational_provisional')
            ->assertJsonPath('kpis.interests_salesforce', 2)
            ->assertJsonPath('operational_evidence.interest_run_id', $summary['operational_evidence']['interest_run_id']);
        DB::table('report_sync_runs')->insert([
            'dataset' => 'campaign_platform_daily_metrics', 'source' => 'meta', 'status' => 'completed',
            'period_start_at' => '2026-11-01 00:00:00', 'period_end_at' => '2026-12-01 00:00:00',
            'source_cutoff_at' => '2026-11-13 00:00:00', 'started_at' => '2026-11-13 00:00:00',
            'completed_at' => '2026-11-13 00:00:00',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->getJson($url)->assertOk()->assertJsonPath('availability.mode', 'operational_provisional')
            ->assertJsonPath('kpis.interests_salesforce', 2);
        $this->assertSame(1, DB::table('campaign_operational_runs')->count());
        $snapshot = DB::table('campaign_investment_closure_snapshots')->value('economic_rows');
        $changed = json_decode($snapshot, true);
        $changed[0]['spend'] = 101;
        DB::table('campaign_investment_closure_snapshots')->update(['economic_rows' => json_encode($changed)]);
        $this->getJson($url)->assertOk()->assertJsonPath('availability.mode', 'platform_independent_only')
            ->assertJsonPath('kpis.interests_salesforce', null);
        DB::table('campaign_investment_closure_snapshots')->update(['economic_rows' => $snapshot]);
        DB::table('salesforce_interest_operational_months')->where('month_key', '2026-10')
            ->update(['active_projection_key' => (string) Str::uuid()]);
        $this->getJson($url)->assertOk()->assertJsonPath('availability.mode', 'platform_independent_only')
            ->assertJsonPath('kpis.interests_salesforce', null);
    }

    public function test_automatic_monthly_fallback_keeps_detail_rankings_and_export_on_the_same_source(): void
    {
        $this->operationalMonth('2026-10', 2);
        $this->closedOctober();
        $this->buildAndActivate(2026, 10);
        $admin = $this->reportUser(ReportUser::ROLE_ADMIN);
        $this->withSession($this->sessionFor($admin));
        $query = 'start_date=2026-10-01&end_date=2026-10-31&campaign_status=';

        $this->getJson('/informes/campanas/data/summary?'.$query)
            ->assertOk()->assertJsonPath('availability.mode', 'operational_provisional')
            ->assertJsonPath('kpis.interests_salesforce', 2);
        $this->getJson('/informes/campanas/data/campaigns?'.$query)
            ->assertOk()->assertJsonPath('items.0.leads_salesforce', 2);
        $this->getJson('/informes/campanas/data/rankings?'.$query)
            ->assertOk()->assertJsonPath('rankings.top_leads_salesforce.0.leads_salesforce', 2);

        $csv = $this->get('/informes/campanas/export/campaigns.csv?'.$query)
            ->assertOk()->streamedContent();
        $this->assertStringContainsString('Intereses Salesforce', $csv);
        $this->assertStringContainsString(',2,', $csv);
    }

    public function test_scheduler_failure_preserves_the_last_active_attribution_version(): void
    {
        $this->operationalMonth('2026-10', 2);
        $this->closedOctober();
        $active = $this->buildAndActivate(2026, 10);
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-10-20 12:00:00', 'Europe/Madrid'));
        config()->set([
            'campaign_operational.daily_automation_enabled' => true,
            'campaign_operational.enabled_months' => ['2026-10'],
        ]);
        $this->mock(OperationalTaskService::class, function ($mock): void {
            $mock->shouldReceive('claim')->once()->andThrow(new \RuntimeException('dependency unavailable'));
        });

        try {
            app(CampaignDailyOperationalAutomation::class)->run();
            $this->fail('A failed dependency must stop the scheduler.');
        } catch (\RuntimeException $exception) {
            $this->assertSame('dependency unavailable', $exception->getMessage());
        } finally {
            CarbonImmutable::setTestNow();
        }

        $this->assertSame($active['run_id'], DB::table('campaign_operational_months')->value('active_run_id'));
        $this->assertSame('completed', DB::table('campaign_operational_runs')->where('id', $active['run_id'])->value('status'));
    }

    public function test_operational_attribution_isolated_for_each_business_and_consolidated_without_duplicates(): void
    {
        $sourceRun = $this->operationalMonth('2026-10', 2, 3);
        $campaigns = [
            ['campaign' => 'Campaña HR Motor', 'id' => 'campaign-motor', 'account' => '404401023373564'],
            ['campaign' => 'Campaña New Cars', 'id' => 'campaign-new-cars', 'account' => '3255621857981389'],
            ['campaign' => 'Campaña Renting', 'id' => 'campaign-renting', 'account' => '3623386994636303'],
        ];
        foreach ($campaigns as $index => $campaign) {
            DB::table('salesforce_interest_operational_rows')
                ->where('run_id', $sourceRun)
                ->where('salesforce_id', sprintf('a01%015d', $index + 1))
                ->update([
                    'utm_campaign_ciphertext' => Crypt::encryptString($campaign['campaign']),
                    'utm_id_ciphertext' => Crypt::encryptString($campaign['id']),
                ]);
        }
        $this->closedOctoberForRows(array_map(static fn (array $campaign): array => [
            'platform' => 'meta',
            'account_id' => $campaign['account'],
            'campaign_id' => $campaign['id'],
            'campaign_name' => $campaign['campaign'],
            'spend' => 100,
            'impressions' => 1000,
            'clicks' => 100,
            'platform_leads' => 1,
            'platform_leads_rows' => 1,
            'platform_conversions' => 0,
        ], $campaigns));

        $built = $this->buildAndActivate(2026, 10);
        $this->assertSame(3, $built['attributions_count']);
        $admin = $this->reportUser(ReportUser::ROLE_ADMIN);

        foreach ([
            ['scope' => 'hr_motor', 'campaign' => 'campaign-motor', 'label' => 'HR Motor'],
            ['scope' => 'hr_new_cars', 'campaign' => 'campaign-new-cars', 'label' => 'HR New Cars'],
            ['scope' => 'hr_renting', 'campaign' => 'campaign-renting', 'label' => 'HR Renting'],
        ] as $case) {
            $summary = $this->withSession($this->sessionFor($admin))
                ->getJson('/informes/campanas/data/summary?source=operational&start_date=2026-10-01&end_date=2026-10-31&campaign_status=&business_scope='.$case['scope'])
                ->assertOk()
                ->assertJsonPath('availability.mode', 'operational_provisional')
                ->json();
            $this->assertSame([$case['campaign']], array_column($summary['campaigns'], 'campaign_id'));
            $this->assertSame([$case['label']], array_column($summary['campaigns'], 'business_scope_label'));
            $this->assertSame(1, $summary['kpis']['interests_salesforce']);
        }

        $consolidated = $this->withSession($this->sessionFor($admin))
            ->getJson('/informes/campanas/data/summary?source=operational&start_date=2026-10-01&end_date=2026-10-31&campaign_status=&business_scope=consolidated')
            ->assertOk()
            ->json();
        $this->assertEqualsCanonicalizing(['campaign-motor', 'campaign-new-cars', 'campaign-renting'], array_column($consolidated['campaigns'], 'campaign_id'));
        $this->assertSame(3, $consolidated['kpis']['interests_salesforce']);
    }

    public function test_open_november_keeps_monthly_interest_coverage_isolated_for_three_businesses(): void
    {
        $sourceRun = $this->operationalMonth('2026-11', 2, 3);
        config()->set('campaign_operational.november_2026_enabled', true);
        $campaigns = [
            ['campaign' => 'Noviembre HR Motor', 'id' => 'november-motor', 'account' => '404401023373564'],
            ['campaign' => 'Noviembre New Cars', 'id' => 'november-new-cars', 'account' => '3255621857981389'],
            ['campaign' => 'Noviembre Renting', 'id' => 'november-renting', 'account' => '3623386994636303'],
        ];
        foreach ($campaigns as $index => $campaign) {
            DB::table('salesforce_interest_operational_rows')
                ->where('run_id', $sourceRun)->where('salesforce_id', sprintf('a01%015d', $index + 1))
                ->update([
                    'utm_campaign_ciphertext' => Crypt::encryptString($campaign['campaign']),
                    'utm_id_ciphertext' => Crypt::encryptString($campaign['id']),
                ]);
            DB::table('campaign_platform_daily_metrics')->insert([
                'unique_key' => hash('sha256', 'november-'.$campaign['id']), 'platform' => 'meta',
                'metric_date' => '2026-11-05', 'account_id' => $campaign['account'],
                'campaign_id' => $campaign['id'], 'campaign_name' => $campaign['campaign'],
                'spend' => 75, 'impressions' => 500, 'clicks' => 40, 'platform_leads' => 2,
                'platform_conversions' => 1, 'created_at' => now(), 'updated_at' => now(),
            ]);
        }
        DB::table('report_sync_runs')->insert([
            'dataset' => 'campaign_platform_daily_metrics', 'source' => 'meta', 'status' => 'completed',
            'period_start_at' => '2026-10-31 23:00:00', 'period_end_at' => '2026-11-13 00:00:00',
            'source_cutoff_at' => '2026-11-13 01:00:00', 'started_at' => '2026-11-13 01:00:00',
            'completed_at' => '2026-11-13 01:01:00', 'timezone' => 'Europe/Madrid',
            'stats' => json_encode(['account_ids' => array_column($campaigns, 'account'), 'range_start' => '2026-11-01', 'range_end_exclusive' => '2026-11-13'], JSON_THROW_ON_ERROR),
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $built = $this->buildAndActivate(2026, 11);
        $this->assertSame(3, $built['attributions_count']);
        $admin = $this->reportUser(ReportUser::ROLE_ADMIN);
        foreach ([
            ['scope' => 'hr_motor', 'campaign' => 'november-motor'],
            ['scope' => 'hr_new_cars', 'campaign' => 'november-new-cars'],
            ['scope' => 'hr_renting', 'campaign' => 'november-renting'],
        ] as $case) {
            $summary = $this->withSession($this->sessionFor($admin))
                ->getJson('/informes/campanas/data/summary?source=operational&start_date=2026-11-01&end_date=2026-11-30&campaign_status=&business_scope='.$case['scope'])
                ->assertOk()->assertJsonPath('availability.mode', 'operational_provisional')->json();
            $this->assertSame([$case['campaign']], array_column($summary['campaigns'], 'campaign_id'));
            $this->assertSame(1, $summary['kpis']['interests_salesforce']);
        }
        $consolidated = $this->withSession($this->sessionFor($admin))
            ->getJson('/informes/campanas/data/summary?source=operational&start_date=2026-11-01&end_date=2026-11-30&campaign_status=&business_scope=consolidated')
            ->assertOk()->json();
        $this->assertEqualsCanonicalizing(array_column($campaigns, 'id'), array_column($consolidated['campaigns'], 'campaign_id'));
        $this->assertSame(3, $consolidated['kpis']['interests_salesforce']);
    }

    public function test_closed_november_keeps_motor_snapshot_and_accepts_verified_new_cars_and_renting_reviews(): void
    {
        config()->set('campaign_operational.november_2026_enabled', true);
        $sourceRun = $this->operationalMonth('2026-11', 2, 3, '2026-12-01 00:00:00');
        $campaigns = [
            ['campaign' => 'Noviembre HR Motor', 'id' => 'closed-november-motor', 'account' => '404401023373564'],
            ['campaign' => 'Noviembre HR New Cars', 'id' => 'closed-november-new-cars', 'account' => '3255621857981389'],
            ['campaign' => 'Noviembre HR Renting', 'id' => 'closed-november-renting', 'account' => '3623386994636303'],
        ];
        foreach ($campaigns as $index => $campaign) {
            DB::table('salesforce_interest_operational_rows')
                ->where('run_id', $sourceRun)
                ->where('salesforce_id', sprintf('a01%015d', $index + 1))
                ->update([
                    'utm_campaign_ciphertext' => Crypt::encryptString($campaign['campaign']),
                    'utm_id_ciphertext' => Crypt::encryptString($campaign['id']),
                ]);
        }

        $this->closedNovemberForRows([[
            'platform' => 'meta', 'account_id' => '404401023373564',
            'campaign_id' => 'closed-november-motor', 'campaign_name' => 'Noviembre HR Motor',
            'spend' => 100, 'impressions' => 1000, 'clicks' => 100,
            'platform_leads' => 3, 'platform_leads_rows' => 1, 'platform_conversions' => 1,
        ]]);
        $snapshotBefore = DB::table('campaign_investment_closure_snapshots')->value('economic_rows');

        $providerRows = [
            [
                'campaign' => 'Noviembre HR New Cars', 'id' => 'closed-november-new-cars',
                'account' => '3255621857981389', 'spend' => 70,
                'impressions' => 700, 'clicks' => 70, 'platform_leads' => 2,
            ],
            [
                'campaign' => 'Noviembre HR Renting', 'id' => 'closed-november-renting',
                'account' => '3623386994636303', 'spend' => 80,
                'impressions' => 800, 'clicks' => 80, 'platform_leads' => 4,
            ],
        ];
        $providerRuns = [];
        foreach ($providerRows as $providerRow) {
            DB::table('campaign_platform_daily_metrics')->insert([
                'unique_key' => hash('sha256', 'closed-november-'.$providerRow['id']),
                'platform' => 'meta', 'metric_date' => '2026-11-05',
                'account_id' => $providerRow['account'], 'campaign_id' => $providerRow['id'],
                'campaign_name' => $providerRow['campaign'], 'spend' => $providerRow['spend'],
                'impressions' => $providerRow['impressions'], 'clicks' => $providerRow['clicks'],
                'platform_leads' => $providerRow['platform_leads'],
                'platform_conversions' => 1, 'created_at' => now(), 'updated_at' => now(),
            ]);
            $providerRuns[$providerRow['id']] = DB::table('report_sync_runs')->insertGetId([
                'dataset' => 'campaign_platform_daily_metrics', 'source' => 'meta', 'status' => 'completed',
                'period_start_at' => '2026-10-31 23:00:00', 'period_end_at' => '2026-12-01 00:00:00',
                'source_cutoff_at' => '2026-12-01 01:00:00', 'started_at' => '2026-12-01 01:00:00',
                'completed_at' => '2026-12-01 01:01:00', 'timezone' => 'Europe/Madrid',
                'stats' => json_encode([
                    'account_ids' => [$providerRow['account']],
                    'range_start' => '2026-11-01', 'range_end_exclusive' => '2026-12-01',
                ], JSON_THROW_ON_ERROR),
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        $admin = $this->reportUser(ReportUser::ROLE_ADMIN);
        foreach ($providerRows as $version => $providerRow) {
            $review = [
                'month' => '2026-11-01',
                'reason' => 'Evidencia de proveedor verificable de noviembre cerrado',
                'source_cutoff_at' => '2026-12-01 00:00:00',
                'base_version' => $version,
                'source_type' => 'provider',
                'source_run_ids' => [$providerRuns[$providerRow['id']]],
                'rows' => [[
                    'platform' => 'meta', 'account_id' => $providerRow['account'],
                    'campaign_id' => $providerRow['id'], 'campaign_name' => $providerRow['campaign'],
                    'spend' => $providerRow['spend'], 'impressions' => $providerRow['impressions'],
                    'clicks' => $providerRow['clicks'], 'platform_leads' => $providerRow['platform_leads'],
                    'platform_leads_rows' => 1, 'platform_conversions' => 1,
                ]],
            ];
            $this->withSession($this->sessionFor($admin))
                ->postJson('/informes/campanas/investment-closure/review', $review)
                ->assertOk()->assertJsonPath('status', 'prepared');
            $this->withSession($this->sessionFor($admin))
                ->postJson('/informes/campanas/investment-closure/review/approve', [
                    'month' => '2026-11-01', 'version' => $version + 1,
                ])->assertOk()->assertJsonPath('status', 'approved');
        }

        $built = $this->buildAndActivate(2026, 11);
        $this->assertSame(3, $built['attributions_count']);

        $consolidated = $this->withSession($this->sessionFor($admin))
            ->getJson('/informes/campanas/data/summary?source=operational&start_date=2026-11-01&end_date=2026-11-30&campaign_status=&business_scope=consolidated')
            ->assertOk()
            ->assertJsonPath('operational_evidence.economic_state', 'closed')
            ->assertJsonPath('availability.platforms.meta.status', 'available')
            ->assertJsonPath('availability.platforms.google_ads.status', 'blocked')
            ->json();
        $this->assertEqualsCanonicalizing(array_column($campaigns, 'id'), array_column($consolidated['campaigns'], 'campaign_id'));
        $this->assertSame(3, $consolidated['kpis']['interests_salesforce']);
        $this->assertSame(3, count($consolidated['campaigns']));

        foreach ($campaigns as $campaign) {
            $summary = $this->withSession($this->sessionFor($admin))
                ->getJson('/informes/campanas/data/summary?source=operational&start_date=2026-11-01&end_date=2026-11-30&campaign_status=&business_scope='.CampaignBusinessScope::scopeFor('meta', $campaign['account']))
                ->assertOk()->json();
            $this->assertSame([$campaign['id']], array_column($summary['campaigns'], 'campaign_id'));
            $this->assertSame(1, $summary['kpis']['interests_salesforce']);
        }

        $this->assertSame($snapshotBefore, DB::table('campaign_investment_closure_snapshots')->value('economic_rows'));
        $this->assertSame(2, DB::table('campaign_investment_closure_reviews')->where('status', 'approved')->count());
        $this->assertSame(2, DB::table('campaign_investment_closure_review_rows')->count());
        $this->assertSame(2, DB::table('campaign_investment_closure_review_rows')
            ->where('economic_row', 'like', '%provider_verified%')->count());
    }

    public function test_prepared_run_cannot_activate_after_closed_snapshot_content_changes(): void
    {
        $this->operationalMonth('2026-10', 2);
        $this->closedOctober();
        $prepared = app(CampaignOperationalAttributionBuilder::class)->build(2026, 10);
        $snapshot = json_decode(DB::table('campaign_investment_closure_snapshots')->value('economic_rows'), true);
        $snapshot[0]['spend'] = 123;
        DB::table('campaign_investment_closure_snapshots')->update(['economic_rows' => json_encode($snapshot)]);

        try {
            app(CampaignOperationalAttributionBuilder::class)->activate(2026, 10, $prepared['run_id']);
            $this->fail('Una preparación con cierre modificado no debe activarse.');
        } catch (\RuntimeException $exception) {
            $this->assertSame('Las fuentes preparadas ya no están vigentes.', $exception->getMessage());
        }

        $this->assertNull(DB::table('campaign_operational_months')->value('active_run_id'));
        $this->assertSame('prepared', DB::table('campaign_operational_runs')->value('status'));
    }

    public function test_failed_new_preparation_keeps_previous_active_run(): void
    {
        $this->operationalMonth('2026-10', 2);
        $this->closedOctober();
        $active = $this->buildAndActivate(2026, 10);
        DB::table('campaign_investment_closure_snapshots')->update(['economic_rows' => '[]']);

        try {
            app(CampaignOperationalAttributionBuilder::class)->build(2026, 10);
            $this->fail('Un cierre vacío no permite construir una nueva atribución.');
        } catch (\RuntimeException $exception) {
            $this->assertSame('Falta el snapshot económico cerrado de octubre.', $exception->getMessage());
        }

        $this->assertSame($active['run_id'], (int) DB::table('campaign_operational_months')->value('active_run_id'));
        $this->assertSame('completed', DB::table('campaign_operational_runs')->value('status'));
        $this->assertSame(1, DB::table('campaign_operational_runs')->count());
    }

    public function test_utm_v1_is_rejected_and_non_admin_cannot_read_operational_attribution(): void
    {
        $this->operationalMonth('2026-10', 1);
        $this->closedOctober();
        $this->expectException(ProvisionalInterestSourceUnavailable::class);
        app(CampaignOperationalAttributionBuilder::class)->build(2026, 10);
    }

    public function test_director_can_read_provisional_attribution_and_classify_without_technical_evidence(): void
    {
        $this->operationalMonth('2026-10', 2);
        $this->closedOctober();
        $this->buildAndActivate(2026, 10);
        $director = $this->reportUser(ReportUser::ROLE_DIRECTOR);
        $this->withSession($this->sessionFor($director))
            ->getJson('/informes/campanas/data/summary?source=operational&start_date=2026-10-01&end_date=2026-10-31')
            ->assertOk()
            ->assertJsonPath('availability.mode', 'operational_provisional')
            ->assertJsonMissingPath('operational_evidence.interest_run_id')
            ->assertJsonPath('operational_evidence.provisional', true);

        $this->withSession($this->sessionFor($director))
            ->postJson('/informes/campanas/classifications', [
                'platform' => 'meta', 'campaign_id' => 'campaign-1',
                'classification' => 'real', 'reason' => 'Clasificación operativa revisada.',
            ])
            ->assertOk()
            ->assertJsonPath('ok', true);
    }

    public function test_marketing_reader_can_read_active_monthly_kpis_without_operational_write_privileges(): void
    {
        $this->operationalMonth('2026-10', 2);
        $this->closedOctober();
        $this->buildAndActivate(2026, 10);
        $marketing = $this->reportUser(ReportUser::ROLE_MARKETING);

        $this->withSession($this->sessionFor($marketing))
            ->getJson('/informes/campanas/data/summary?start_date=2026-10-01&end_date=2026-10-31&campaign_status=')
            ->assertOk()
            ->assertJsonPath('availability.mode', 'operational_provisional')
            ->assertJsonPath('kpis.interests_salesforce', 2)
            ->assertJsonMissingPath('operational_evidence.interest_run_id')
            ->assertJsonPath('operational_evidence.provisional', true);

        $this->withSession($this->sessionFor($marketing))
            ->postJson('/informes/campanas/classifications', [
                'platform' => 'meta', 'campaign_id' => 'campaign-1',
                'classification' => 'real', 'reason' => 'No debe poder escribir una clasificación.',
            ])->assertForbidden();

        $this->withSession($this->sessionFor($marketing))
            ->postJson('/informes/campanas/investment-closure/review', [
                'month' => '2026-10-01', 'reason' => 'No debe poder preparar un cierre.',
            ])->assertForbidden();

        $this->withSession($this->sessionFor($marketing))
            ->getJson('/informes/campanas/data/attribution-audit?source=operational&start_date=2026-10-01&end_date=2026-10-31')
            ->assertForbidden();

        $this->withSession($this->sessionFor($marketing))
            ->get('/informes/campanas/export/attributions.csv?source=operational&start_date=2026-10-01&end_date=2026-10-31')
            ->assertForbidden();
    }

    public function test_campaign_flags_are_independent_and_disabled_by_default(): void
    {
        $this->operationalMonth('2026-10', 2);
        $this->closedOctober();
        $prepared = app(CampaignOperationalAttributionBuilder::class)->build(2026, 10);
        $admin = $this->reportUser(ReportUser::ROLE_ADMIN);
        $this->withSession($this->sessionFor($admin));
        $url = '/informes/campanas/data/summary?source=operational&start_date=2026-10-01&end_date=2026-10-31';
        config()->set('salesforce.october_2026_provisional_enabled', true);
        config()->set('campaign_operational.october_2026_enabled', false);
        $this->getJson($url)->assertNotFound();
        $this->assertNull(DB::table('campaign_operational_months')->value('active_run_id'));
        config()->set('campaign_operational.october_2026_enabled', true);
        $this->getJson($url)->assertOk()->assertJsonPath('availability.mode', 'platform_independent_only');
        app(CampaignOperationalAttributionBuilder::class)->activate(2026, 10, $prepared['run_id']);
        $this->getJson($url)->assertOk()->assertJsonPath('availability.mode', 'operational_provisional');
        config()->set('campaign_operational.october_2026_enabled', false);
        $this->getJson($url)->assertNotFound();
    }

    public function test_migration_rollback_preserves_prepared_and_active_evidence(): void
    {
        $this->operationalMonth('2026-10', 2);
        $this->closedOctober();
        $run = $this->buildAndActivate(2026, 10);
        $migration = require base_path('database/migrations/2026_11_19_120000_create_campaign_operational_attributions.php');
        $migration->down();
        $this->assertTrue(Schema::hasTable('campaign_operational_months'));
        $this->assertTrue(Schema::hasTable('campaign_operational_runs'));
        $this->assertTrue(Schema::hasTable('campaign_operational_attributions'));
        $this->assertSame($run['run_id'], (int) DB::table('campaign_operational_months')->value('active_run_id'));
        $this->assertSame(2, DB::table('campaign_operational_attributions')->count());
    }

    public function test_more_than_two_pages_are_staged_without_journal_reads_in_http(): void
    {
        $representativeInterestCount = 25_547;
        $this->operationalMonth('2026-10', 2, $representativeInterestCount);
        $this->closedOctober();
        $buildStartedAt = hrtime(true);
        $result = $this->buildAndActivate(2026, 10);
        $buildMilliseconds = (hrtime(true) - $buildStartedAt) / 1_000_000;
        $this->assertSame($representativeInterestCount, $result['interests_processed']);
        $this->assertSame($representativeInterestCount, $result['attributions_count']);
        Cache::flush();
        $queries = [];
        DB::listen(static function ($query) use (&$queries): void {
            $queries[] = strtolower($query->sql);
        });
        $admin = $this->reportUser(ReportUser::ROLE_ADMIN);
        $httpStartedAt = hrtime(true);
        $this->withSession($this->sessionFor($admin))
            ->getJson('/informes/campanas/data/summary?source=operational&start_date=2026-10-01&end_date=2026-10-31&campaign_status=')
            ->assertOk()->assertJsonPath('kpis.interests_salesforce', $representativeInterestCount);
        $httpMilliseconds = (hrtime(true) - $httpStartedAt) / 1_000_000;
        $this->assertFalse((bool) array_filter($queries, static fn (string $sql): bool => str_contains($sql, 'salesforce_interest_operational_rows')));
        fwrite(STDERR, sprintf(
            "Campaign operational representative volume: interests=%d build_ms=%.2f http_ms=%.2f http_queries=%d build_peak_memory_mb=%.2f\n",
            $representativeInterestCount,
            $buildMilliseconds,
            $httpMilliseconds,
            count($queries),
            (float) ($result['peak_memory_mb'] ?? 0),
        ));
    }

    public function test_open_november_uses_covered_meta_and_keeps_uncovered_google_unavailable(): void
    {
        $this->operationalMonth('2026-11', 2);
        config()->set('campaign_operational.november_2026_enabled', true);
        DB::table('campaign_platform_daily_metrics')->insert([
            'unique_key' => hash('sha256', 'november-meta'), 'platform' => 'meta',
            'metric_date' => '2026-11-05', 'account_id' => '404401023373564', 'campaign_id' => 'campaign-1',
            'campaign_name' => 'Campaña sintética', 'spend' => 75,
            'impressions' => 500, 'clicks' => 40, 'platform_leads' => 2,
            'platform_conversions' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('report_sync_runs')->insert([
            'dataset' => 'campaign_platform_daily_metrics', 'source' => 'meta', 'status' => 'completed',
            'period_start_at' => '2026-10-31 23:00:00', 'period_end_at' => '2026-11-13 00:00:00',
            'source_cutoff_at' => '2026-11-13 01:00:00',
            'started_at' => '2026-11-13 01:00:00', 'completed_at' => '2026-11-13 01:01:00',
            'timezone' => 'Europe/Madrid', 'stats' => json_encode([
                'account_ids' => ['404401023373564'],
                'range_start' => '2026-11-01', 'range_end_exclusive' => '2026-11-13',
            ], JSON_THROW_ON_ERROR), 'created_at' => now(), 'updated_at' => now(),
        ]);
        $result = $this->buildAndActivate(2026, 11);
        $this->assertSame(2, $result['attributions_count']);
        $admin = $this->reportUser(ReportUser::ROLE_ADMIN);
        $this->withSession($this->sessionFor($admin))
            ->getJson('/informes/campanas/data/summary?source=operational&start_date=2026-11-01&end_date=2026-11-30&campaign_status=')
            ->assertOk()->assertJsonPath('availability.mode', 'operational_provisional')
            ->assertJsonPath('availability.platforms.meta.status', 'available')
            ->assertJsonPath('availability.platforms.google_ads.status', 'blocked')
            ->assertJsonPath('kpis.interests_salesforce', 2);

        DB::table('report_sync_runs')->insert([
            'dataset' => 'campaign_platform_daily_metrics', 'source' => 'meta', 'status' => 'completed',
            'period_start_at' => '2026-12-01 00:00:00', 'period_end_at' => '2027-01-01 00:00:00',
            'source_cutoff_at' => '2026-12-13 00:00:00', 'started_at' => '2026-12-13 00:00:00',
            'completed_at' => '2026-12-13 00:01:00', 'timezone' => 'Europe/Madrid',
            'stats' => json_encode(['account_ids' => ['404401023373564'], 'range_start' => '2026-12-01', 'range_end_exclusive' => '2026-12-13']),
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->assertTrue(app(CampaignOperationalAttributionBuilder::class)->build(2026, 11)['reused']);
    }

    public function test_open_november_ignores_a_new_meta_120_day_run_when_effective_rows_are_unchanged(): void
    {
        $this->operationalMonth('2026-11', 2);
        config()->set('campaign_operational.november_2026_enabled', true);
        $this->insertPlatformMetric('meta', '404401023373564', 'campaign-1', 'Campaña sintética', '2026-11-05', 75.0);
        $this->insertPlatformSyncRun('meta', '2026-10-01', '2027-01-01', ['404401023373564']);

        $active = $this->buildAndActivate(2026, 11);
        $endDate = $this->operationalRunEndDate($active['run_id']);
        $before = app(CampaignDashboardDatasetService::class)
            ->operationalEconomicContext('2026-11', $endDate, CampaignBusinessScope::CONSOLIDATED)['fingerprint'];

        $this->insertPlatformSyncRun('meta', '2026-09-01', '2027-01-01', ['404401023373564']);

        $after = app(CampaignDashboardDatasetService::class)
            ->operationalEconomicContext('2026-11', $endDate, CampaignBusinessScope::CONSOLIDATED)['fingerprint'];
        $rebuilt = app(CampaignOperationalAttributionBuilder::class)->build(2026, 11);

        $this->assertSame($before, $after);
        $this->assertTrue($rebuilt['reused']);
        $this->assertSame($active['run_id'], $rebuilt['run_id']);
    }

    public function test_open_november_ignores_a_new_google_120_day_run_when_effective_rows_are_unchanged(): void
    {
        $this->operationalMonth('2026-11', 2);
        config()->set('campaign_operational.november_2026_enabled', true);
        $this->insertPlatformMetric('google_ads', '8747183148', 'google-campaign', 'Google sintética', '2026-11-05', 50.0);
        $this->insertPlatformSyncRun('google_ads', '2026-10-01', '2027-01-01', ['8747183148']);

        $active = $this->buildAndActivate(2026, 11);
        $endDate = $this->operationalRunEndDate($active['run_id']);
        $before = app(CampaignDashboardDatasetService::class)
            ->operationalEconomicContext('2026-11', $endDate, CampaignBusinessScope::CONSOLIDATED)['fingerprint'];

        $this->insertPlatformSyncRun('google_ads', '2026-09-01', '2027-01-01', ['8747183148']);

        $after = app(CampaignDashboardDatasetService::class)
            ->operationalEconomicContext('2026-11', $endDate, CampaignBusinessScope::CONSOLIDATED)['fingerprint'];
        $rebuilt = app(CampaignOperationalAttributionBuilder::class)->build(2026, 11);

        $this->assertSame($before, $after);
        $this->assertTrue($rebuilt['reused']);
        $this->assertSame($active['run_id'], $rebuilt['run_id']);
    }

    public function test_december_only_metric_change_does_not_invalidate_open_november_but_november_change_does(): void
    {
        $this->operationalMonth('2026-11', 2);
        config()->set('campaign_operational.november_2026_enabled', true);
        $metricId = $this->insertPlatformMetric('meta', '404401023373564', 'campaign-1', 'Campaña sintética', '2026-11-05', 75.0);
        $this->insertPlatformSyncRun('meta', '2026-09-01', '2027-01-01', ['404401023373564']);
        $active = $this->buildAndActivate(2026, 11);
        $endDate = $this->operationalRunEndDate($active['run_id']);
        $before = app(CampaignDashboardDatasetService::class)
            ->operationalEconomicContext('2026-11', $endDate, CampaignBusinessScope::CONSOLIDATED)['fingerprint'];

        DB::table('campaign_platform_daily_metrics')->insert([
            'unique_key' => hash('sha256', 'december-only'), 'platform' => 'meta',
            'metric_date' => '2026-12-05', 'account_id' => '404401023373564', 'campaign_id' => 'campaign-1',
            'campaign_name' => 'Campaña sintética', 'spend' => 999, 'impressions' => 1,
            'clicks' => 1, 'platform_leads' => 1, 'platform_conversions' => 1,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->assertSame($before, app(CampaignDashboardDatasetService::class)
            ->operationalEconomicContext('2026-11', $endDate, CampaignBusinessScope::CONSOLIDATED)['fingerprint']);

        DB::table('campaign_platform_daily_metrics')->where('id', $metricId)->update(['spend' => 76]);
        $changed = app(CampaignDashboardDatasetService::class)
            ->operationalEconomicContext('2026-11', $endDate, CampaignBusinessScope::CONSOLIDATED)['fingerprint'];
        $prepared = app(CampaignOperationalAttributionBuilder::class)->build(2026, 11);

        $this->assertNotSame($before, $changed);
        $this->assertNotSame($active['run_id'], $prepared['run_id']);
        $this->assertSame('prepared', $prepared['status']);
        $this->assertSame($active['run_id'], (int) DB::table('campaign_operational_months')->where('month_key', '2026-11')->value('active_run_id'));
    }

    public function test_operational_platform_comparison_uses_filtered_canonical_campaign_rows(): void
    {
        $sourceRun = $this->operationalMonth('2026-10', 2);
        DB::table('salesforce_interest_operational_rows')->where('run_id', $sourceRun)
            ->where('salesforce_id', sprintf('a01%015d', 2))
            ->update([
                'utm_campaign_ciphertext' => Crypt::encryptString('Google sintética'),
                'utm_id_ciphertext' => Crypt::encryptString('google-campaign'),
            ]);
        $this->closedOctober(withGoogle: true);
        $this->buildAndActivate(2026, 10);
        $admin = $this->reportUser(ReportUser::ROLE_ADMIN);

        $summary = $this->withSession($this->sessionFor($admin))
            ->getJson('/informes/campanas/data/summary?source=operational&start_date=2026-10-01&end_date=2026-10-31&campaign_status=')
            ->assertOk()
            ->json();
        $google = collect($summary['platform_comparison'])->firstWhere('platform', 'google_ads');
        $meta = collect($summary['platform_comparison'])->firstWhere('platform', 'meta');
        $this->assertSame(2, $summary['kpis']['interests_salesforce']);
        $this->assertNotNull($google);
        $this->assertNotNull($meta);
        $this->assertSame(1, $google['interests_salesforce']);
        $this->assertSame(1, $meta['interests_salesforce']);
        $this->assertEquals(50.0, $google['spend']);
        $this->assertEquals(100.0, $meta['spend']);
        $this->assertNull($google['opportunities']);
        $this->assertNull($meta['result_count']);

        $filtered = $this->withSession($this->sessionFor($admin))
            ->getJson('/informes/campanas/data/summary?source=operational&start_date=2026-10-01&end_date=2026-10-31&platform=google_ads&campaign_status=')
            ->assertOk()
            ->json();
        $this->assertSame(1, $filtered['kpis']['interests_salesforce']);
        $this->assertSame(['google_ads'], array_column($filtered['platform_comparison'], 'platform'));
    }

    public function test_live_build_lease_rejects_a_competing_worker_without_changing_the_pointer(): void
    {
        $this->operationalMonth('2026-10', 2);
        $this->closedOctober();
        DB::table('campaign_operational_months')->insert([
            'month_key' => '2026-10', 'build_token' => (string) Str::uuid(),
            'lease_expires_at' => now()->addMinutes(10), 'created_at' => now(), 'updated_at' => now(),
        ]);
        try {
            app(CampaignOperationalAttributionBuilder::class)->build(2026, 10);
            $this->fail('A second owner must not claim a live month.');
        } catch (\RuntimeException $exception) {
            $this->assertSame('Ya existe una construcción operativa en curso.', $exception->getMessage());
        }
        $this->assertNull(DB::table('campaign_operational_months')->where('month_key', '2026-10')->value('active_run_id'));
        $this->assertSame(0, DB::table('campaign_operational_runs')->count());
    }

    public function test_exact_direct_and_inverse_opportunity_enables_reservation_sale_and_amount_without_duplicates(): void
    {
        $sourceRun = $this->operationalMonth('2026-10', 2);
        $this->closedOctober();
        $interestId = sprintf('a01%015d', 1);
        $opportunityId = sprintf('006%015d', 1);
        DB::table('salesforce_interest_operational_rows')->where('run_id', $sourceRun)
            ->where('salesforce_id', $interestId)->update(['inverse_opportunity_salesforce_id' => $opportunityId]);
        $directRun = DB::table('salesforce_opportunity_interest_direct_runs')->insertGetId([
            'run_identifier' => (string) Str::uuid(), 'reason' => 'Synthetic', 'status' => 'completed',
            'source_cutoff_at' => '2026-11-03 00:00:00', 'started_at' => '2026-11-03 00:00:00',
            'completed_at' => '2026-11-03 00:00:00',
            'stats' => json_encode(['reference_fingerprint' => str_repeat('a', 64)]),
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('salesforce_opportunity_interest_directs')->insert([
            'direct_run_id' => $directRun, 'opportunity_salesforce_id' => $opportunityId,
            'interest_salesforce_id' => $interestId, 'reference_status' => 'valid',
            'opportunity_is_deleted' => false, 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('salesforce_opportunities')->insert([
            'salesforce_id' => $opportunityId, 'record_type_name' => 'Venta',
            'stage_name' => 'Generar contrato', 'reservation' => true,
            'reservation_date' => '2026-10-20', 'cv_signed' => true,
            'cv_signed_date' => '2026-10-25', 'opo_for_importe_total' => 20000,
            'is_deleted' => false, 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('report_sync_runs')->insert([
            'dataset' => 'salesforce_opportunities', 'source' => 'salesforce', 'status' => 'completed',
            'source_cutoff_at' => '2026-11-03 00:00:00', 'started_at' => '2026-11-03 00:00:00',
            'completed_at' => '2026-11-03 00:00:00', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $result = $this->buildAndActivate(2026, 10);
        $this->assertTrue($result['opportunity_coverage_complete']);
        $admin = $this->reportUser(ReportUser::ROLE_ADMIN);
        $summary = $this->withSession($this->sessionFor($admin))
            ->getJson('/informes/campanas/data/summary?source=operational&start_date=2026-10-01&end_date=2026-10-31&campaign_status=')
            ->assertOk()->assertJsonPath('kpis.opportunities', 1)
            ->assertJsonPath('kpis.reservations', 1)
            ->assertJsonPath('kpis.sales', 1)
            ->assertJsonPath('kpis.sale_amount', 20000)
            ->json();
        $meta = collect($summary['platform_comparison'])->firstWhere('platform', 'meta');
        $this->assertNotNull($meta);
        $this->assertSame(2, $meta['interests_salesforce']);
        $this->assertSame(1, $meta['opportunities']);
        $this->assertSame(1, $meta['sales']);
        $this->assertEquals(20000.0, $meta['sale_amount']);
        $this->assertSame(1, $meta['result_count']);
        $this->assertSame(1, DB::table('campaign_operational_attributions')->whereNotNull('opportunity_key')->count());

        $contradictoryRun = DB::table('salesforce_opportunity_interest_direct_runs')->insertGetId([
            'run_identifier' => (string) Str::uuid(), 'reason' => 'Synthetic conflict', 'status' => 'completed',
            'source_cutoff_at' => '2026-11-04 00:00:00', 'started_at' => '2026-11-04 00:00:00',
            'completed_at' => '2026-11-04 00:00:00',
            'stats' => json_encode(['reference_fingerprint' => str_repeat('b', 64)]),
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('salesforce_opportunity_interest_directs')->insert([
            'direct_run_id' => $contradictoryRun, 'opportunity_salesforce_id' => $opportunityId,
            'interest_salesforce_id' => sprintf('a01%015d', 2), 'reference_status' => 'valid',
            'opportunity_is_deleted' => false, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $conflicted = $this->buildAndActivate(2026, 10);
        $this->assertNotSame($result['run_id'], $conflicted['run_id']);
        $this->assertFalse($conflicted['opportunity_coverage_complete']);
        $this->assertSame('completed', DB::table('campaign_operational_runs')->where('id', $result['run_id'])->value('status'));
        $this->getJson('/informes/campanas/data/summary?source=operational&start_date=2026-10-01&end_date=2026-10-31&campaign_status=')
            ->assertOk()->assertJsonPath('kpis.sales', null);

        DB::table('report_sync_runs')->insert([
            'dataset' => 'salesforce_opportunities', 'source' => 'salesforce', 'status' => 'completed',
            'source_cutoff_at' => '2026-11-05 00:00:00', 'started_at' => '2026-11-05 00:00:00',
            'completed_at' => '2026-11-05 00:00:00', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $stale = $this->buildAndActivate(2026, 10);
        $this->assertFalse($stale['opportunity_coverage_complete']);
        $this->getJson('/informes/campanas/data/summary?source=operational&start_date=2026-10-01&end_date=2026-10-31&campaign_status=')
            ->assertOk()->assertJsonPath('kpis.opportunities', null);
    }

    public function test_new_global_snapshot_for_another_period_keeps_the_historical_run_current(): void
    {
        $sourceRun = $this->operationalMonth('2026-10', 2);
        $this->closedOctober();
        $interestId = sprintf('a01%015d', 1);
        $opportunityId = sprintf('006%015d', 1);
        $this->completeOpportunityEvidence($sourceRun, $interestId, $opportunityId, '2026-11-03 00:00:00');

        $active = $this->buildAndActivate(2026, 10);
        $newOpportunityRun = '2026-12-03 00:00:00';
        DB::table('report_sync_runs')->insert([
            'dataset' => 'salesforce_opportunities', 'source' => 'salesforce', 'status' => 'completed',
            'source_cutoff_at' => $newOpportunityRun, 'started_at' => $newOpportunityRun,
            'completed_at' => $newOpportunityRun, 'period_start_at' => '2026-12-01 00:00:00',
            'period_end_at' => '2027-01-01 00:00:00', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $newDirectRun = DB::table('salesforce_opportunity_interest_direct_runs')->insertGetId([
            'run_identifier' => (string) Str::uuid(), 'reason' => 'Synthetic December snapshot', 'status' => 'completed',
            'source_cutoff_at' => $newOpportunityRun, 'started_at' => $newOpportunityRun,
            'completed_at' => $newOpportunityRun, 'stats' => json_encode(['reference_fingerprint' => str_repeat('b', 64)]),
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('salesforce_opportunity_interest_directs')->insert([
            'direct_run_id' => $newDirectRun, 'opportunity_salesforce_id' => $opportunityId,
            'interest_salesforce_id' => $interestId, 'reference_status' => 'valid',
            'opportunity_is_deleted' => false, 'created_at' => now(), 'updated_at' => now(),
        ]);

        $rebuilt = app(CampaignOperationalAttributionBuilder::class)->build(2026, 10);

        $this->assertTrue($rebuilt['reused']);
        $this->assertSame($active['run_id'], $rebuilt['run_id']);
        $this->assertSame($active['run_id'], (int) DB::table('campaign_operational_months')->value('active_run_id'));
        $this->assertSame(2, (int) DB::table('campaign_operational_runs')->where('id', $active['run_id'])->value('relationship_fingerprint_version'));
    }

    public function test_same_month_opportunity_change_requires_a_new_version(): void
    {
        $sourceRun = $this->operationalMonth('2026-10', 2);
        $this->closedOctober();
        $interestId = sprintf('a01%015d', 1);
        $opportunityId = sprintf('006%015d', 1);
        $this->completeOpportunityEvidence($sourceRun, $interestId, $opportunityId, '2026-11-03 00:00:00');

        $active = $this->buildAndActivate(2026, 10);
        DB::table('salesforce_opportunities')->where('salesforce_id', $opportunityId)->update([
            'reservation' => false, 'reservation_date' => null, 'updated_at' => now(),
        ]);
        DB::table('report_sync_runs')->insert([
            'dataset' => 'salesforce_opportunities', 'source' => 'salesforce', 'status' => 'completed',
            'source_cutoff_at' => '2026-11-03 00:00:00', 'started_at' => '2026-11-03 00:00:00',
            'completed_at' => '2026-11-03 00:00:00', 'created_at' => now(), 'updated_at' => now(),
        ]);

        $prepared = app(CampaignOperationalAttributionBuilder::class)->build(2026, 10);

        $this->assertNotSame($active['run_id'], $prepared['run_id']);
        $this->assertSame('prepared', $prepared['status']);
        $this->assertSame($active['run_id'], (int) DB::table('campaign_operational_months')->value('active_run_id'));
        $this->assertSame('completed', DB::table('campaign_operational_runs')->where('id', $active['run_id'])->value('status'));
    }

    public function test_legacy_relationship_fingerprint_is_not_promoted_by_http_and_has_explicit_transition(): void
    {
        $sourceRun = $this->operationalMonth('2026-10', 2);
        $this->closedOctober();
        $this->completeOpportunityEvidence($sourceRun, sprintf('a01%015d', 1), sprintf('006%015d', 1), '2026-11-03 00:00:00');
        $active = $this->buildAndActivate(2026, 10);
        DB::table('campaign_operational_runs')->where('id', $active['run_id'])->update([
            'relationship_fingerprint_version' => 1, 'relationship_fingerprint' => str_repeat('f', 64),
        ]);

        $admin = $this->reportUser(ReportUser::ROLE_ADMIN);
        $this->withSession($this->sessionFor($admin))
            ->getJson('/informes/campanas/data/summary?source=operational&start_date=2026-10-01&end_date=2026-10-31')
            ->assertOk()->assertJsonPath('availability.mode', 'platform_independent_only');

        $this->assertSame(1, (int) DB::table('campaign_operational_runs')->where('id', $active['run_id'])->value('relationship_fingerprint_version'));
        $this->assertSame(str_repeat('f', 64), DB::table('campaign_operational_runs')->where('id', $active['run_id'])->value('relationship_fingerprint'));
        $this->assertNull(DB::table('campaign_operational_runs')->where('id', $active['run_id'])->value('relationship_fingerprint_migrated_at'));

        $transitioned = app(CampaignOperationalAttributionBuilder::class)->build(2026, 10);
        $this->assertTrue($transitioned['reused']);
        $this->assertSame($active['run_id'], $transitioned['run_id']);
        $this->assertSame(2, (int) DB::table('campaign_operational_runs')->where('id', $active['run_id'])->value('relationship_fingerprint_version'));
        $this->assertNotSame(str_repeat('f', 64), DB::table('campaign_operational_runs')->where('id', $active['run_id'])->value('relationship_fingerprint'));
        $this->assertNotNull(DB::table('campaign_operational_runs')->where('id', $active['run_id'])->value('relationship_fingerprint_migrated_at'));
    }

    private function buildAndActivate(int $year, int $month): array
    {
        $builder = app(CampaignOperationalAttributionBuilder::class);
        $result = $builder->build($year, $month);
        $builder->activate($year, $month, $result['run_id']);

        return $result;
    }

    private function insertPlatformMetric(string $platform, string $accountId, string $campaignId, string $campaignName, string $date, float $spend): int
    {
        return (int) DB::table('campaign_platform_daily_metrics')->insertGetId([
            'unique_key' => hash('sha256', implode('|', [$platform, $accountId, $campaignId, $date])),
            'platform' => $platform, 'metric_date' => $date, 'account_id' => $accountId,
            'campaign_id' => $campaignId, 'campaign_name' => $campaignName, 'spend' => $spend,
            'impressions' => 500, 'clicks' => 40, 'platform_leads' => 2,
            'platform_conversions' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function insertPlatformSyncRun(string $source, string $rangeStart, string $rangeEndExclusive, array $accountIds): int
    {
        $cutoff = '2026-11-13 01:00:00';

        return (int) DB::table('report_sync_runs')->insertGetId([
            'dataset' => 'campaign_platform_daily_metrics', 'source' => $source, 'status' => 'completed',
            'period_start_at' => $rangeStart.' 00:00:00', 'period_end_at' => $rangeEndExclusive.' 00:00:00',
            'source_cutoff_at' => $cutoff, 'started_at' => $cutoff, 'completed_at' => $cutoff,
            'timezone' => 'Europe/Madrid', 'stats' => json_encode([
                'account_ids' => $accountIds, 'range_start' => $rangeStart,
                'range_end_exclusive' => $rangeEndExclusive,
            ], JSON_THROW_ON_ERROR), 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function operationalRunEndDate(int $runId): string
    {
        $evidence = json_decode((string) DB::table('campaign_operational_runs')->where('id', $runId)->value('economic_evidence'), true, 512, JSON_THROW_ON_ERROR);

        return (string) $evidence['end_date'];
    }

    private function operationalMonth(string $month, int $utmVersion, int $count = 2, ?string $effectiveCutoffAt = null): int
    {
        $start = $month.'-01 00:00:00';
        $october = $month === '2026-10';
        $effectiveCutoffAt ??= $october ? '2026-11-01 00:00:00' : '2026-11-12 12:00:00';
        $completedAt = $october
            ? '2026-11-02 00:00:00'
            : CarbonImmutable::parse($effectiveCutoffAt)->addMinutes(30)->toDateTimeString();
        $key = (string) Str::uuid();
        $run = DB::table('salesforce_interest_operational_runs')->insertGetId([
            'run_identifier' => (string) Str::uuid(), 'month_key' => $month,
            'functional_start_at' => $start, 'functional_end_at' => $october ? '2026-11-01 00:00:00' : '2026-12-01 00:00:00',
            'effective_cutoff_at' => $effectiveCutoffAt,
            'status' => 'completed', 'phase' => 'completed',
            'projection_key' => $key, 'utm_contract_version' => $utmVersion,
            'overview' => json_encode(['coverage' => ['eligible_active_matching' => $count],
                'classification' => [], 'functional_kpis' => []], JSON_THROW_ON_ERROR),
            'completed_at' => $completedAt,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('salesforce_interest_operational_months')->insert([
            'month_key' => $month, 'active_run_id' => $run, 'active_projection_key' => $key,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $rows = [];
        for ($n = 1; $n <= $count; $n++) {
            $rows[] = [
                'run_id' => $run, 'salesforce_id' => sprintf('a01%015d', $n),
                'content_hash' => hash('sha256', (string) $n), 'field_fingerprints' => '{}',
                'functional_created_at' => $october ? '2026-10-05 10:00:00' : '2026-11-05 10:00:00',
                'observed_at' => $completedAt,
                'is_deleted' => false, 'status' => 'Potencial', 'type' => 'Venta',
                'utm_campaign_ciphertext' => $utmVersion >= 2 ? Crypt::encryptString('Campaña sintética') : null,
                'utm_id_ciphertext' => $utmVersion >= 2 ? Crypt::encryptString('campaign-1') : null,
                'created_at' => now(), 'updated_at' => now(),
            ];
            if (count($rows) === 100 || $n === $count) {
                DB::table('salesforce_interest_operational_rows')->insert($rows);
                $rows = [];
            }
        }

        return (int) $run;
    }

    private function closedOctober(bool $withGoogle = false): void
    {
        $rows = [[
            'platform' => 'meta', 'account_id' => '404401023373564', 'campaign_id' => 'campaign-1',
            'campaign_name' => 'Campaña sintética', 'spend' => 100, 'impressions' => 1000,
            'clicks' => 100, 'platform_leads' => 3, 'platform_leads_rows' => 1,
            'platform_conversions' => 1,
        ]];
        if ($withGoogle) {
            $rows[] = [
                'platform' => 'google_ads', 'account_id' => '8747183148', 'campaign_id' => 'google-campaign',
                'campaign_name' => 'Google sintética', 'spend' => 50, 'impressions' => 500,
                'clicks' => 50, 'platform_leads' => 1, 'platform_leads_rows' => 1,
                'platform_conversions' => 0,
            ];
        }
        $this->closedOctoberForRows($rows);
    }

    private function closedOctoberForRows(array $rows): void
    {
        $closure = DB::table('campaign_investment_closures')->insertGetId([
            'month' => '2026-10-01', 'status' => 'closed', 'snapshot_version' => 1,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('campaign_investment_closure_snapshots')->insert([
            'closure_id' => $closure, 'version' => 1, 'source_cutoff_at' => '2026-11-01 00:00:00',
            'rule_version' => 'test', 'economic_rows' => json_encode($rows, JSON_THROW_ON_ERROR),
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function closedNovemberForRows(array $rows): void
    {
        $closure = DB::table('campaign_investment_closures')->insertGetId([
            'month' => '2026-11-01', 'status' => 'closed', 'snapshot_version' => 1,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('campaign_investment_closure_snapshots')->insert([
            'closure_id' => $closure, 'version' => 1, 'source_cutoff_at' => '2026-12-01 00:00:00',
            'rule_version' => 'test', 'economic_rows' => json_encode($rows, JSON_THROW_ON_ERROR),
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function completeOpportunityEvidence(int $sourceRun, string $interestId, string $opportunityId, string $cutoff): void
    {
        DB::table('salesforce_interest_operational_rows')->where('run_id', $sourceRun)
            ->where('salesforce_id', $interestId)->update(['inverse_opportunity_salesforce_id' => $opportunityId]);
        $directRun = DB::table('salesforce_opportunity_interest_direct_runs')->insertGetId([
            'run_identifier' => (string) Str::uuid(), 'reason' => 'Synthetic complete coverage', 'status' => 'completed',
            'source_cutoff_at' => $cutoff, 'started_at' => $cutoff, 'completed_at' => $cutoff,
            'stats' => json_encode(['reference_fingerprint' => str_repeat('a', 64)]),
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('salesforce_opportunity_interest_directs')->insert([
            'direct_run_id' => $directRun, 'opportunity_salesforce_id' => $opportunityId,
            'interest_salesforce_id' => $interestId, 'reference_status' => 'valid',
            'opportunity_is_deleted' => false, 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('salesforce_opportunities')->insert([
            'salesforce_id' => $opportunityId, 'record_type_name' => 'Venta', 'stage_name' => 'Generar contrato',
            'reservation' => true, 'reservation_date' => '2026-10-20', 'cv_signed' => true,
            'cv_signed_date' => '2026-10-25', 'opo_for_importe_total' => 20000,
            'is_deleted' => false, 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('report_sync_runs')->insert([
            'dataset' => 'salesforce_opportunities', 'source' => 'salesforce', 'status' => 'completed',
            'source_cutoff_at' => $cutoff, 'started_at' => $cutoff, 'completed_at' => $cutoff,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function reportUser(string $role): ReportUser
    {
        return ReportUser::create(['name' => 'Synthetic', 'email' => uniqid('', true).'@example.test',
            'password' => 'synthetic-password', 'role' => $role, 'is_active' => true]);
    }

    private function sessionFor(ReportUser $user): array
    {
        return ['informes_authenticated' => true, 'report_user_id' => $user->id,
            'report_user_role' => $user->role, 'report_user_email' => $user->email];
    }
}
