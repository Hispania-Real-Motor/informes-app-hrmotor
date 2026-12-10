<?php

namespace Tests\Feature;

use App\Models\ReportSyncRun;
use App\Services\Reports\CommercialCommissions\Sync\SalesforceStoreManagerRosterSyncService;
use App\Services\Reports\MonthlyCommercial\Sync\SalesforceLeadActivitySummaryService;
use App\Services\Reports\MonthlyCommercial\Sync\SalesforceMonthlyActivitiesSyncService;
use App\Services\Reports\MonthlyCommercial\Sync\SalesforceMonthlyLeadsSyncService;
use App\Services\Reports\MonthlyCommercial\Sync\SalesforceMonthlyUsersSyncService;
use App\Services\Reports\ReservationsSales\CommercialDelegationSnapshotService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use RuntimeException;
use Tests\TestCase;

class SalesforceSyncMonthlyCommercialCommandTest extends TestCase
{
    use RefreshDatabase;

    public function test_no_termina_despues_de_usuarios(): void
    {
        $this->mockSyncDependencies(false);

        $this->artisan('salesforce:sync-monthly-commercial', ['--days' => 60])
            ->expectsOutputToContain('Usuarios sincronizados: 1')
            ->expectsOutputToContain('Leads consultados: 2')
            ->expectsOutputToContain('Tasks consultadas: 3')
            ->expectsOutputToContain('Events consultados: 4')
            ->expectsOutputToContain('Summaries por lead generados: 2')
            ->doesntExpectOutputToContain('Bootstrap histórico creado/existente')
            ->assertSuccessful();

        $run = ReportSyncRun::query()->sole();
        $this->assertSame('completed', $run->status);
        $this->assertSame(2, $run->stats['summaries']);
        $this->assertSame(0, $run->stats['summaries_changed']);
        $this->assertSame(2, $run->stats['summaries_unchanged']);
    }

    public function test_bootstrap_de_rendimiento_solo_se_ejecuta_con_la_opcion_explicita(): void
    {
        $this->mockSyncDependencies(true);

        $this->artisan('salesforce:sync-monthly-commercial', [
            '--days' => 2,
            '--bootstrap-performance-history' => true,
        ])
            ->expectsOutputToContain('Snapshots delegación creados/cerrados: 1/0')
            ->expectsOutputToContain('Bootstrap histórico creado/existente: 1/0')
            ->expectsOutputToContain('Bootstrap omitido (not_initial_cohort): 005-later')
            ->assertSuccessful();
    }

    public function test_un_fallo_tecnico_del_roster_no_detiene_la_actualizacion_comercial(): void
    {
        $this->mockSyncDependencies(false);
        $this->mock(SalesforceStoreManagerRosterSyncService::class, function ($mock): void {
            $mock->shouldReceive('sync')->once()->andThrow(new RuntimeException('fixture roster failure'));
        });

        $this->artisan('salesforce:sync-monthly-commercial', ['--days' => 60])
            ->expectsOutputToContain('Leads consultados: 2')
            ->expectsOutputToContain('Tasks consultadas: 3')
            ->expectsOutputToContain('Events consultados: 4')
            ->expectsOutputToContain('Summaries por lead generados: 2')
            ->expectsOutputToContain('Sincronizacion mensual comercial completada parcialmente')
            ->assertExitCode(1);

        $run = ReportSyncRun::query()->sole();
        $this->assertSame('completed', $run->status);
        $this->assertSame('completed', $run->stats['commercial_sync_status']);
        $this->assertSame('partial', $run->stats['overall_status']);
        $this->assertSame('technical_failure', $run->stats['store_manager_roster_status']);
        $this->assertSame('La sincronización del roster no se completó técnicamente.', $run->error_message);
    }

    public function test_un_fallo_de_preparacion_historica_tampoco_detiene_la_actualizacion_comercial(): void
    {
        $this->mockSyncDependencies(false, snapshotFails: true);
        $this->mock(SalesforceStoreManagerRosterSyncService::class, function ($mock): void {
            $mock->shouldReceive('sync')->never();
        });

        $this->artisan('salesforce:sync-monthly-commercial', ['--days' => 60])
            ->expectsOutputToContain('Leads consultados: 2')
            ->expectsOutputToContain('Tasks consultadas: 3')
            ->expectsOutputToContain('Events consultados: 4')
            ->expectsOutputToContain('Summaries por lead generados: 2')
            ->expectsOutputToContain('Sincronizacion mensual comercial completada parcialmente')
            ->assertExitCode(1);

        $run = ReportSyncRun::query()->sole();
        $this->assertSame('partial', $run->stats['overall_status']);
        $this->assertSame('snapshot_capture', $run->stats['store_manager_roster']['technical_reason']);
    }

    private function mockSyncDependencies(bool $withBootstrap, bool $snapshotFails = false): void
    {
        $this->mock(SalesforceMonthlyUsersSyncService::class, function ($mock): void {
            $mock->shouldReceive('sync')->once()->andReturn([
                'soql' => 'SELECT Id FROM User',
                'queried' => 1,
                'saved' => 1,
            ]);
        });

        $this->mock(CommercialDelegationSnapshotService::class, function ($mock) use ($withBootstrap, $snapshotFails): void {
            $capture = $mock->shouldReceive('captureCurrentUsers')->once()->ordered();
            if ($snapshotFails) {
                $capture->andThrow(new RuntimeException('fixture snapshot preparation failure'));
            } else {
                $capture->andReturn([
                    'created' => 1,
                    'closed' => 0,
                    'unchanged' => 0,
                    'observed_at' => '2026-08-27T08:00:00+00:00',
                ]);
            }
            $bootstrap = $mock->shouldReceive('bootstrapHistoricalAssignments');
            if ($withBootstrap) {
                $bootstrap->once()->ordered()->andReturn([
                    'created' => 1,
                    'already_present' => 0,
                    'missing_dimensions' => [],
                    'conflicting_history' => [],
                    'not_initial_cohort' => ['005-later'],
                    'not_applicable' => [],
                ]);
            } else {
                $bootstrap->never();
            }
        });

        $this->mock(SalesforceMonthlyLeadsSyncService::class, function ($mock): void {
            $mock->shouldReceive('sync')->once()->andReturn([
                'soql' => 'SELECT Id FROM Lead',
                'queried' => 2,
                'saved' => 2,
                'synced_at' => '2026-08-04T08:00:00+00:00',
            ]);
        });

        $this->mock(SalesforceMonthlyActivitiesSyncService::class, function ($mock): void {
            $mock->shouldReceive('syncTasks')->once()->andReturn([
                'soql' => 'SELECT Id FROM Task',
                'queried' => 3,
                'saved' => 3,
            ]);
            $mock->shouldReceive('syncEvents')->once()->andReturn([
                'soql' => 'SELECT Id FROM Event',
                'queried' => 4,
                'saved' => 4,
            ]);
        });

        $this->mock(SalesforceLeadActivitySummaryService::class, function ($mock): void {
            $mock->shouldReceive('recalculateForPeriodWithStats')->once()->andReturn([
                'saved' => 2,
                'inserted' => 0,
                'updated' => 0,
                'unchanged' => 2,
                'summaries_changed' => 0,
                'summaries_unchanged' => 2,
            ]);
        });

    }
}
