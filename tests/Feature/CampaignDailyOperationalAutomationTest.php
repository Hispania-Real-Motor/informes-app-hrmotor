<?php

namespace Tests\Feature;

use App\Models\OperationalTaskRun;
use App\Services\Campaigns\CampaignDailyOperationalAutomation;
use App\Services\Campaigns\CampaignOperationalAttributionBuilder;
use App\Services\Operations\OperationalTaskCatalog;
use App\Services\Operations\OperationalTaskService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class CampaignDailyOperationalAutomationTest extends TestCase
{
    use RefreshDatabase;

    public function test_daily_automation_is_disabled_by_default(): void
    {
        config(['campaign_operational.daily_automation_enabled' => false]);

        $this->artisan('campaigns:sync-daily-operational')->assertFailed();
    }

    public function test_catalog_keeps_daily_automation_disabled_and_excludes_official_interest_pipeline(): void
    {
        config(['campaign_operational.daily_automation_enabled' => false]);
        $task = app(OperationalTaskCatalog::class)->get('campaigns-sync-daily-operational');

        $this->assertFalse($task['enabled']);
        $this->assertSame('campaigns:sync-daily-operational', $task['command']);
        $this->assertStringNotContainsString('salesforce-sync-interest-reporting', json_encode($task, JSON_THROW_ON_ERROR));
    }

    public function test_daily_automation_stops_before_attribution_when_a_dependency_fails(): void
    {
        config([
            'campaign_operational.daily_automation_enabled' => true,
            'campaign_operational.enabled_months' => [now('Europe/Madrid')->format('Y-m')],
        ]);
        $this->mock(OperationalTaskService::class, function ($mock): void {
            $mock->shouldReceive('claim')->once()->andThrow(new \RuntimeException('dependency unavailable'));
        });

        $this->artisan('campaigns:sync-daily-operational')->assertFailed();
    }

    public function test_auto_activation_is_disabled_by_default(): void
    {
        $this->assertFalse(config('campaign_operational.daily_automation_auto_activate_enabled'));
    }

    public function test_scheduler_runs_sources_in_order_prepares_attribution_and_keeps_activation_separate(): void
    {
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-23 12:00:00', 'Europe/Madrid'));
        $month = now('Europe/Madrid')->format('Y-m');
        $observedAt = now('UTC')->toDateTimeString();
        $projectionKey = (string) Str::uuid();
        config()->set([
            'campaign_operational.daily_automation_enabled' => true,
            'campaign_operational.enabled_months' => [$month],
            'campaign_operational.daily_automation_auto_activate_enabled' => false,
            'campaign_operational.daily_automation_allow_partial_publication_enabled' => true,
        ]);

        $interestRun = DB::table('salesforce_interest_operational_runs')->insertGetId([
            'run_identifier' => (string) Str::uuid(), 'month_key' => $month,
            'functional_start_at' => $month.'-01 00:00:00',
            'functional_end_at' => CarbonImmutable::parse($month.'-01', 'Europe/Madrid')->addMonth()->toDateTimeString(),
            'effective_cutoff_at' => $observedAt, 'status' => 'completed', 'phase' => 'completed',
            'projection_key' => $projectionKey, 'utm_contract_version' => 2,
            'overview' => json_encode(['coverage' => ['eligible_active_matching' => 1],
                'classification' => [], 'functional_kpis' => []], JSON_THROW_ON_ERROR),
            'completed_at' => $observedAt,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('salesforce_interest_operational_months')->insert([
            'month_key' => $month, 'active_run_id' => $interestRun, 'active_projection_key' => $projectionKey,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('salesforce_interest_operational_rows')->insert([
            'run_id' => $interestRun, 'salesforce_id' => 'a01-scheduler-interest',
            'content_hash' => hash('sha256', 'scheduler-interest'), 'field_fingerprints' => '{}',
            'functional_created_at' => $month.'-05 10:00:00', 'observed_at' => $observedAt,
            'is_deleted' => false, 'status' => 'Potencial', 'type' => 'Venta',
            'utm_campaign_ciphertext' => Crypt::encryptString('Campaña scheduler'),
            'utm_id_ciphertext' => Crypt::encryptString('scheduler-campaign'),
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('campaign_platform_daily_metrics')->insert([
            'unique_key' => hash('sha256', 'scheduler-campaign'), 'platform' => 'meta',
            'metric_date' => $month.'-05', 'account_id' => '404401023373564',
            'campaign_id' => 'scheduler-campaign', 'campaign_name' => 'Campaña scheduler',
            'spend' => 100, 'impressions' => 1000, 'clicks' => 100,
            'platform_leads' => 1, 'platform_conversions' => 0,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('report_sync_runs')->insert([
            'dataset' => 'campaign_platform_daily_metrics', 'source' => 'meta', 'status' => 'completed',
            'period_start_at' => $month.'-01 00:00:00', 'period_end_at' => $month.'-23 00:00:00',
            'source_cutoff_at' => $observedAt, 'started_at' => $observedAt, 'completed_at' => $observedAt,
            'timezone' => 'Europe/Madrid', 'stats' => json_encode([
                'account_ids' => ['404401023373564'], 'range_start' => $month.'-01',
                'range_end_exclusive' => $month.'-23',
            ], JSON_THROW_ON_ERROR), 'created_at' => now(), 'updated_at' => now(),
        ]);

        $taskRuns = [];
        $this->mock(OperationalTaskService::class, function ($mock) use (&$taskRuns): void {
            $mock->shouldReceive('claim')->times(6)->andReturnUsing(function (string $key) use (&$taskRuns): OperationalTaskRun {
                $run = OperationalTaskRun::query()->create([
                    'correlation_id' => (string) Str::uuid(), 'task_key' => $key, 'origin' => 'scheduler',
                    'status' => 'queued', 'arguments' => [], 'queued_at' => now(),
                ]);
                $taskRuns[] = $run;

                return $run;
            });
            $mock->shouldReceive('execute')->times(6)->andReturnUsing(function (int $id): void {
                DB::table('operational_task_runs')->where('id', $id)->update([
                    'status' => 'success', 'finished_at' => now(), 'updated_at' => now(),
                ]);
            });
        });
        try {
            $result = app(CampaignDailyOperationalAutomation::class)->run();
            $this->assertSame($month, $result['month']);
            $this->assertSame([
                'campaigns-sync-meta', 'campaigns-sync-google', 'salesforce-sync-interest-operational-current',
                'salesforce-sync-opportunities', 'salesforce-sync-opportunity-interest-direct', 'campaigns-sync-current-status',
            ], $result['steps']);
            $this->assertSame('prepared_pending_approval', $result['activation']);
            $this->assertCount(6, $taskRuns);
            $this->assertSame(6, DB::table('operational_task_runs')->where('status', 'success')->count());
            $this->assertSame('prepared', DB::table('campaign_operational_runs')->value('status'));
            $this->assertNull(DB::table('campaign_operational_months')->value('active_run_id'));

            $activation = app(CampaignOperationalAttributionBuilder::class)
                ->activate(2026, 12, (int) $result['attribution']['run_id']);
            $this->assertSame('completed', $activation['status']);
            $this->assertSame((int) $result['attribution']['run_id'], (int) DB::table('campaign_operational_months')->value('active_run_id'));
            $this->getJson('/informes/campanas/data/summary?start_date=2026-12-01&end_date=2026-12-22&campaign_status=')
                ->assertOk()
                ->assertJsonPath('availability.mode', 'operational_provisional')
                ->assertJsonPath('kpis.interests_salesforce', 1);
        } finally {
            CarbonImmutable::setTestNow();
        }
    }

    public function test_scheduler_auto_activates_a_complete_attribution_and_dashboard_reads_each_business_scope(): void
    {
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-23 12:00:00', 'Europe/Madrid'));
        $month = now('Europe/Madrid')->format('Y-m');
        $observedAt = now('UTC')->toDateTimeString();
        $projectionKey = (string) Str::uuid();
        config()->set([
            'campaign_operational.daily_automation_enabled' => true,
            'campaign_operational.enabled_months' => [$month],
            'campaign_operational.daily_automation_auto_activate_enabled' => true,
            'campaign_operational.daily_automation_allow_partial_publication_enabled' => false,
        ]);

        $interestRun = DB::table('salesforce_interest_operational_runs')->insertGetId([
            'run_identifier' => (string) Str::uuid(), 'month_key' => $month,
            'functional_start_at' => $month.'-01 00:00:00',
            'functional_end_at' => CarbonImmutable::parse($month.'-01', 'Europe/Madrid')->addMonth()->toDateTimeString(),
            'effective_cutoff_at' => $observedAt, 'status' => 'completed', 'phase' => 'completed',
            'projection_key' => $projectionKey, 'utm_contract_version' => 2,
            'overview' => json_encode(['coverage' => ['eligible_active_matching' => 1],
                'classification' => [], 'functional_kpis' => []], JSON_THROW_ON_ERROR),
            'completed_at' => $observedAt, 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('salesforce_interest_operational_months')->insert([
            'month_key' => $month, 'active_run_id' => $interestRun, 'active_projection_key' => $projectionKey,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('salesforce_interest_operational_rows')->insert([
            'run_id' => $interestRun, 'salesforce_id' => 'a01-auto-activation-interest',
            'content_hash' => hash('sha256', 'auto-activation-interest'), 'field_fingerprints' => '{}',
            'functional_created_at' => $month.'-05 10:00:00', 'observed_at' => $observedAt,
            'is_deleted' => false, 'status' => 'Potencial', 'type' => 'Venta',
            'utm_campaign_ciphertext' => Crypt::encryptString('Campaña autoactivada'),
            'utm_id_ciphertext' => Crypt::encryptString('auto-activation-campaign'),
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('campaign_platform_daily_metrics')->insert([
            'unique_key' => hash('sha256', 'auto-activation-campaign'), 'platform' => 'meta',
            'metric_date' => $month.'-05', 'account_id' => '404401023373564',
            'campaign_id' => 'auto-activation-campaign', 'campaign_name' => 'Campaña autoactivada',
            'spend' => 100, 'impressions' => 1000, 'clicks' => 100,
            'platform_leads' => 1, 'platform_conversions' => 0,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('report_sync_runs')->insert([
            'dataset' => 'campaign_platform_daily_metrics', 'source' => 'meta', 'status' => 'completed',
            'period_start_at' => $month.'-01 00:00:00', 'period_end_at' => $month.'-23 00:00:00',
            'source_cutoff_at' => $observedAt, 'started_at' => $observedAt, 'completed_at' => $observedAt,
            'timezone' => 'Europe/Madrid', 'stats' => json_encode([
                'account_ids' => ['404401023373564'], 'range_start' => $month.'-01',
                'range_end_exclusive' => $month.'-23',
            ], JSON_THROW_ON_ERROR), 'created_at' => now(), 'updated_at' => now(),
        ]);

        $taskRuns = [];
        $this->mock(OperationalTaskService::class, function ($mock) use (&$taskRuns, $observedAt): void {
            $mock->shouldReceive('claim')->times(6)->andReturnUsing(function (string $key) use (&$taskRuns): OperationalTaskRun {
                $run = OperationalTaskRun::query()->create([
                    'correlation_id' => (string) Str::uuid(), 'task_key' => $key, 'origin' => 'scheduler',
                    'status' => 'queued', 'arguments' => [], 'queued_at' => now(),
                ]);
                $taskRuns[] = $run;

                return $run;
            });
            $mock->shouldReceive('execute')->times(6)->andReturnUsing(function (int $id) use ($observedAt): void {
                $run = OperationalTaskRun::query()->findOrFail($id);
                DB::table('operational_task_runs')->where('id', $id)->update([
                    'status' => 'success', 'finished_at' => now(), 'updated_at' => now(),
                ]);
                if ($run->task_key === 'salesforce-sync-opportunities') {
                    DB::table('report_sync_runs')->insert([
                        'dataset' => 'salesforce_opportunities', 'source' => 'salesforce', 'status' => 'completed',
                        'source_cutoff_at' => $observedAt, 'started_at' => $observedAt,
                        'completed_at' => $observedAt, 'created_at' => now(), 'updated_at' => now(),
                    ]);
                }
                if ($run->task_key === 'salesforce-sync-opportunity-interest-direct') {
                    DB::table('salesforce_opportunity_interest_direct_runs')->insert([
                        'run_identifier' => (string) Str::uuid(), 'reason' => 'Synthetic complete coverage',
                        'status' => 'completed', 'source_cutoff_at' => $observedAt,
                        'started_at' => $observedAt, 'completed_at' => $observedAt,
                        'stats' => json_encode(['reference_fingerprint' => str_repeat('a', 64)], JSON_THROW_ON_ERROR),
                        'created_at' => now(), 'updated_at' => now(),
                    ]);
                }
            });
        });

        try {
            $result = app(CampaignDailyOperationalAutomation::class)->run();
            $this->assertSame('completed', $result['activation']);
            $this->assertSame(6, count($taskRuns));
            $this->assertSame('completed', DB::table('campaign_operational_runs')->value('status'));
            $this->assertSame((int) $result['attribution']['run_id'], (int) DB::table('campaign_operational_months')->value('active_run_id'));

            $query = 'start_date=2026-12-01&end_date=2026-12-22&campaign_status=';
            $this->getJson('/informes/campanas/data/summary?'.$query.'&business_scope=hr_motor')
                ->assertOk()->assertJsonPath('kpis.interests_salesforce', 1);
            $this->getJson('/informes/campanas/data/summary?'.$query.'&business_scope=hr_new_cars')
                ->assertOk()->assertJsonPath('kpis.interests_salesforce', 0);
            $this->getJson('/informes/campanas/data/summary?'.$query.'&business_scope=hr_renting')
                ->assertOk()->assertJsonPath('kpis.interests_salesforce', 0);
            $this->getJson('/informes/campanas/data/summary?'.$query.'&business_scope=consolidated')
                ->assertOk()->assertJsonPath('kpis.interests_salesforce', 1);
        } finally {
            CarbonImmutable::setTestNow();
        }
    }
}
