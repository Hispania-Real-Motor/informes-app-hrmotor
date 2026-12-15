<?php

namespace Tests\Feature;

use App\Models\CampaignPlatformDailyMetric;
use App\Models\ReportSyncRun;
use App\Models\ReportUser;
use App\Models\SalesforceInterest;
use App\Services\Analytics\Executive\ExecutiveDailyDatasetService;
use App\Services\Salesforce\SalesforceInterestSyncService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\Feature\Concerns\CreatesOpportunityDashboardRows;
use Tests\Support\InterestGenerationFixture;
use Tests\TestCase;

class ExecutiveSummaryPageTest extends TestCase
{
    use CreatesOpportunityDashboardRows;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-10-01 08:00:00', ExecutiveDailyDatasetService::TIMEZONE));
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();

        parent::tearDown();
    }

    public function test_admin_and_director_can_render_global_executive_summary(): void
    {
        $this->coverSources();

        foreach ([ReportUser::ROLE_ADMIN, ReportUser::ROLE_DIRECTOR] as $role) {
            $user = $this->createUser($role);

            $this->withSession($this->sessionFor($user))
                ->get('/informes')
                ->assertOk()
                ->assertSee('Resumen Ejecutivo')
                ->assertSee('último día cerrado disponible')
                ->assertSee('Intereses')
                ->assertSee('Reservas')
                ->assertSee('Ventas')
                ->assertSee('Resultados mensuales')
                ->assertSee('Resumen de campañas')
                ->assertDontSee('Estado general de datos')
                ->assertDontSee('Alertas prioritarias')
                ->assertDontSee('Cobertura y calidad')
                ->assertDontSee('Sin datos analíticos en este lote');
        }
    }

    public function test_summary_http_resolves_campaign_service_from_container_and_renders_both_available_investments(): void
    {
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-11-30 08:00:00', ExecutiveDailyDatasetService::TIMEZONE));
        $this->coverInterestSource('2025-09-01', '2026-11-30 00:00:00');
        $this->coverOpportunitySource('2025-09-01', '2026-11-30 00:00:00', '2026-11-30 00:00:00', mode: 'all_history');

        foreach ([
            'google_ads' => ['spend' => 487.46, 'account_id' => '8747183148'],
            'meta' => ['spend' => 166.0, 'account_id' => '404401023373564'],
        ] as $platform => $spend) {
            $attributes = [
                'platform' => $platform,
                'metric_date' => '2026-11-15',
                'account_id' => $spend['account_id'],
                'campaign_id' => $platform.'-campaign',
                'campaign_name' => ucfirst($platform).' synthetic campaign',
                'campaign_status' => 'ENABLED',
                'campaign_effective_status' => 'ACTIVE',
                'spend' => $spend['spend'],
                'impressions' => 100,
                'clicks' => 10,
                'currency' => 'EUR',
                'raw_payload' => [],
                'synced_at' => '2026-11-30 01:00:00',
            ];
            $attributes['unique_key'] = CampaignPlatformDailyMetric::uniqueKey($attributes);
            CampaignPlatformDailyMetric::query()->create($attributes);

            DB::table('report_sync_runs')->insert([
                'dataset' => 'campaign_platform_daily_metrics',
                'source' => $platform,
                'status' => 'completed',
                'period_start_at' => '2026-11-01 00:00:00',
                'period_end_at' => '2026-11-30 00:00:00',
                'source_cutoff_at' => '2026-11-30 01:00:00',
                'started_at' => '2026-11-30 01:00:00',
                'completed_at' => '2026-11-30 01:01:00',
                'timezone' => 'Europe/Madrid',
                'stats' => json_encode([
                    'range_start' => '2026-11-01',
                    'range_end_exclusive' => '2026-11-30',
                    'account_ids' => [$spend['account_id']],
                ], JSON_THROW_ON_ERROR),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        $admin = $this->createUser(ReportUser::ROLE_ADMIN);

        $this->withSession($this->sessionFor($admin))
            ->get('/informes')
            ->assertOk()
            ->assertSee('Google Ads')
            ->assertSee('487,46 €')
            ->assertSee('Meta Ads')
            ->assertSee('166,00 €');
    }

    public function test_operational_roles_cannot_view_summary(): void
    {
        $this->coverSources();

        foreach ([
            ReportUser::ROLE_VIEWER => '/informes/leads',
            ReportUser::ROLE_AREA_MANAGER => '/informes/leads',
            ReportUser::ROLE_DELEGATION_MANAGER => '/informes/leads',
            ReportUser::ROLE_COMMERCIAL => '/informes/leads',
            ReportUser::ROLE_COMMISSION_AUDITOR => '/informes/comisiones-comerciales',
            ReportUser::ROLE_STOCK_ONLY => '/informes/stock',
            ReportUser::ROLE_MARKETING => '/informes/leads',
            ReportUser::ROLE_FINANCIAL => '/informes/comisiones-comerciales',
        ] as $role => $destination) {
            $user = $this->createUser($role);

            $this->withSession($this->sessionFor($user))
                ->get('/informes')
                ->assertRedirect($destination);
        }
    }

    public function test_leads_metric_counts_active_interests_and_ignores_legacy_leads(): void
    {
        $this->coverSources();
        $this->interest('a0X000000000000001', '2026-09-30 10:00:00');

        $withoutLegacyLead = app(ExecutiveDailyDatasetService::class)->build();
        $this->assertSame('leads', $withoutLegacyLead['metrics']['leads']['metric_key']);
        $this->assertSame(1, $withoutLegacyLead['metrics']['leads']['current']);

        $this->legacyLead('00Q000000000000001', '2026-09-30 10:00:00');
        $withLegacyLead = app(ExecutiveDailyDatasetService::class)->build();

        $this->assertSame(1, $withLegacyLead['metrics']['leads']['current']);
        $this->assertDatabaseMissing('report_sync_runs', ['dataset' => 'leads_dashboard']);
        $this->assertDatabaseCount('salesforce_interest_activity_runs', 1); // The certified fixture's F5; no reader-created run.
    }

    public function test_summary_html_does_not_expose_pii_salesforce_ids_or_sync_run_ids(): void
    {
        $this->coverSources();
        $this->interest('a0X-sensitive-summary', '2026-09-30 10:00:00', [
            'owner_name' => 'Sensitive Interest Owner Summary',
        ]);
        $this->legacyLead('00Q-sensitive-summary', '2026-09-30 10:00:00', [
            'name' => 'Sensitive Legacy Lead Summary',
            'email' => 'summary-sensitive@example.test',
            'phone' => '+34999111222',
        ]);
        $this->opportunityRow('006-sensitive-summary', [
            'name' => 'Sensitive Opportunity Summary',
            'created_date' => '2026-08-01 10:00:00',
            'reservation' => true,
            'reservation_date' => '2026-09-30',
            'account_name' => 'Sensitive Account Summary',
            'account_phone' => '+34888111222',
            'account_person_email' => 'account-summary@example.test',
        ]);

        $admin = $this->createUser(ReportUser::ROLE_ADMIN);
        $html = $this->withSession($this->sessionFor($admin))
            ->get('/informes')
            ->assertOk()
            ->getContent();

        foreach ([
            '00Q-sensitive-summary',
            'a0X-sensitive-summary',
            '006-sensitive-summary',
            'summary-sensitive@example.test',
            '+34999111222',
            'Sensitive Interest Owner Summary',
            'Sensitive Account Summary',
            'account-summary@example.test',
            'sync_run_id',
            'coverage_base_run_id',
            'freshness_run_id',
            'exe_v1_',
        ] as $forbidden) {
            $this->assertStringNotContainsString($forbidden, $html);
        }
    }

    private function coverSources(): void
    {
        $this->coverInterestSource('2025-09-01', '2026-10-01 00:00:00');
        $this->coverOpportunitySource('2025-09-01', '2026-10-01 00:00:00', '2026-10-01 00:00:00', mode: 'all_history');
    }

    private function coverInterestSource(string $start, string $cutoff): void
    {
        $run = ReportSyncRun::query()->create([
            'dataset' => SalesforceInterestSyncService::DATASET,
            'source' => SalesforceInterestSyncService::SOURCE,
            'status' => 'completed',
            'period_start_at' => CarbonImmutable::parse($start, 'Europe/Madrid')->startOfDay(),
            'period_end_at' => CarbonImmutable::parse($cutoff, 'Europe/Madrid'),
            'source_cutoff_at' => CarbonImmutable::parse($cutoff, 'Europe/Madrid'),
            'started_at' => CarbonImmutable::parse($cutoff, 'Europe/Madrid')->subMinutes(5),
            'completed_at' => CarbonImmutable::parse($cutoff, 'Europe/Madrid'),
            'timezone' => 'Europe/Madrid',
            'stats' => [],
        ]);
        InterestGenerationFixture::published($run);
        InterestGenerationFixture::listenForNewRows();
    }

    private function coverOpportunitySource(
        string $start,
        string $end,
        ?string $cutoff = null,
        string $status = 'completed',
        string $mode = 'period',
    ): void {
        $endAt = CarbonImmutable::parse($end, 'Europe/Madrid');

        ReportSyncRun::query()->create([
            'dataset' => 'salesforce_opportunities',
            'source' => 'salesforce',
            'status' => $status,
            'period_start_at' => CarbonImmutable::parse($start, 'Europe/Madrid')->startOfDay(),
            'period_end_at' => $endAt,
            'source_cutoff_at' => $cutoff !== null ? CarbonImmutable::parse($cutoff, 'Europe/Madrid') : null,
            'started_at' => $endAt->subMinutes(5),
            'completed_at' => $status === 'completed' ? $endAt : null,
            'timezone' => 'Europe/Madrid',
            'stats' => ['mode' => $mode],
        ]);
    }

    private function interest(string $id, string $createdDate, array $overrides = []): SalesforceInterest
    {
        return SalesforceInterest::query()->create(array_merge([
            'salesforce_id' => $id,
            'salesforce_created_at' => $createdDate,
            'synced_at' => '2026-10-01 00:00:00',
            'salesforce_last_modified_at' => '2026-10-01 00:00:00',
            'is_deleted' => false,
            'status' => 'Nuevo',
            'owner_salesforce_id' => '005-commercial-summary',
            'owner_name' => 'Comercial Summary',
            'source' => 'Web',
            'origin_delegation' => 'HR MOTOR TORREJON',
        ], $overrides));
    }

    private function legacyLead(string $id, string $createdDate, array $overrides = []): void
    {
        DB::table('salesforce_leads')->insert(array_merge([
            'salesforce_id' => $id,
            'name' => $id,
            'created_date' => $createdDate,
            'status' => 'Nuevo',
            'created_at' => now(),
            'updated_at' => now(),
        ], $overrides));
    }

    private function createUser(string $role): ReportUser
    {
        return ReportUser::query()->create([
            'name' => ucfirst(str_replace('_', ' ', $role)),
            'email' => $role.'-'.str()->random(8).'@example.test',
            'password' => Hash::make('secret12'),
            'role' => $role,
            'is_active' => true,
        ]);
    }

    private function sessionFor(ReportUser $user): array
    {
        return [
            'informes_authenticated' => true,
            'report_user_id' => $user->id,
            'report_user_role' => $user->role,
            'report_user_email' => $user->email,
            'report_user_name' => $user->name,
        ];
    }
}
