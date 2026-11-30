<?php

namespace Tests\Integration;

use App\Models\StockDelegation;
use Illuminate\Database\QueryException;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Symfony\Component\Process\Process;
use Tests\TestCase;

/** Opt-in only: use a new, local MySQL 8.0 / MariaDB 10.6 database containing no real data. */
class StockDelegationMariaDbTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        if (getenv('STOCK_SCHEMA_RECOVERY_TEST') !== '1' && getenv('STOCK_MARIADB_TEST') !== '1') {
            $this->markTestSkipped('Requires an explicit isolated MySQL 8.0 or MariaDB 10.6 test database.');
        }

        parent::setUp();

        $connection = DB::connection();
        if (! app()->environment('testing') || ! in_array($connection->getDriverName(), ['mysql', 'mariadb'], true)
            || $connection->getConfig('host') !== '127.0.0.1'
            || ! str_starts_with($connection->getDatabaseName(), 'hrmotor_stock_test_')) {
            throw new \RuntimeException('Only a dedicated local MySQL/MariaDB Stock test database is allowed.');
        }

        $version = (string) DB::scalar('SELECT VERSION()');
        $requiredPrefix = $connection->getDriverName() === 'mysql' ? '8.0.' : '10.6.';
        if (! str_starts_with($version, $requiredPrefix)) {
            throw new \RuntimeException('The Stock migration test requires MySQL 8.0 or MariaDB 10.6.');
        }
    }

    public function test_merge_migration_has_fk_index_and_self_merge_triggers(): void
    {
        $indexes = collect(DB::select(
            'SHOW INDEX FROM stock_delegations WHERE Key_name = ?',
            ['stock_delegations_operational_idx'],
        ));
        $this->assertSame(
            ['merged_into_id', 'is_commercial'],
            $indexes->sortBy('Seq_in_index')->pluck('Column_name')->all(),
        );

        $foreignKeys = collect(DB::select(
            'SELECT CONSTRAINT_NAME, COLUMN_NAME, REFERENCED_TABLE_NAME, REFERENCED_COLUMN_NAME
             FROM information_schema.KEY_COLUMN_USAGE
             WHERE TABLE_SCHEMA = DATABASE()
               AND TABLE_NAME = ?
               AND COLUMN_NAME = ?
               AND REFERENCED_TABLE_NAME IS NOT NULL',
            ['stock_delegations', 'merged_into_id'],
        ));
        $this->assertCount(1, $foreignKeys);
        $this->assertSame('stock_delegations', $foreignKeys[0]->REFERENCED_TABLE_NAME);
        $this->assertSame('id', $foreignKeys[0]->REFERENCED_COLUMN_NAME);

        $triggers = collect(DB::select(
            'SELECT TRIGGER_NAME
             FROM information_schema.TRIGGERS
             WHERE TRIGGER_SCHEMA = DATABASE()
               AND EVENT_OBJECT_TABLE = ?',
            ['stock_delegations'],
        ))->pluck('TRIGGER_NAME')->all();
        $this->assertContains('stock_delegations_no_self_merge_insert', $triggers);
        $this->assertContains('stock_delegations_no_self_merge_update', $triggers);
    }

    public function test_direct_sql_rejects_self_merge_and_missing_destination(): void
    {
        $delegation = $this->delegation('Rivas', 'rivas');

        $this->assertQueryException(fn () => DB::table('stock_delegations')
            ->where('id', $delegation->id)
            ->update(['merged_into_id' => $delegation->id]));

        $this->assertQueryException(fn () => DB::table('stock_delegations')->insert([
            'canonical_name' => 'Huérfana',
            'normalized_key' => 'huerfana',
            'merged_into_id' => 999999,
            'created_at' => now(),
            'updated_at' => now(),
        ]));
    }

    public function test_merge_migration_can_be_reverted_and_reapplied(): void
    {
        $migration = require database_path('migrations/2026_11_16_090000_add_merge_tracking_to_stock_delegations.php');

        $migration->down();
        $this->assertFalse(Schema::hasColumn('stock_delegations', 'merged_into_id'));

        $migration->up();
        $this->assertTrue(Schema::hasColumn('stock_delegations', 'merged_into_id'));
        $this->assertSame(
            ['merged_into_id', 'is_commercial'],
            collect(DB::select(
                'SHOW INDEX FROM stock_delegations WHERE Key_name = ?',
                ['stock_delegations_operational_idx'],
            ))->sortBy('Seq_in_index')->pluck('Column_name')->all(),
        );
    }

    public function test_partial_schema_recovery_preserves_43_rows_and_creates_only_missing_guards(): void
    {
        $migration = require database_path('migrations/2026_11_16_090000_add_merge_tracking_to_stock_delegations.php');
        $migration->down();

        $rows = [];
        for ($i = 1; $i <= 42; $i++) {
            $rows[] = [
                'canonical_name' => 'Hotfix '.$i,
                'normalized_key' => 'hotfix-'.$i,
                'is_commercial' => true,
                'capacity_total' => $i,
                'created_at' => now(),
                'updated_at' => now(),
            ];
        }
        DB::table('stock_delegations')->insert($rows);
        $before = DB::table('stock_delegations')
            ->orderBy('id')
            ->get(['id', 'canonical_name', 'normalized_key', 'capacity_total'])
            ->map(static fn (object $row): array => (array) $row)
            ->toArray();

        $this->createPartialSchema();
        $migration->up();
        $migration->up();

        $after = DB::table('stock_delegations')
            ->orderBy('id')
            ->get(['id', 'canonical_name', 'normalized_key', 'capacity_total'])
            ->map(static fn (object $row): array => (array) $row)
            ->toArray();
        $this->assertCount(43, $after);
        $this->assertSame($before, $after);
        $this->assertSame(0, DB::table('stock_delegations')->whereNotNull('merged_into_id')->count());

        $triggers = collect(DB::select(
            'SELECT TRIGGER_NAME FROM information_schema.TRIGGERS '
            .'WHERE TRIGGER_SCHEMA = DATABASE() AND EVENT_OBJECT_TABLE = ?',
            ['stock_delegations'],
        ))->pluck('TRIGGER_NAME')->all();
        $this->assertContains('stock_delegations_no_self_merge_insert', $triggers);
        $this->assertContains('stock_delegations_no_self_merge_update', $triggers);

        $this->assertQueryException(fn () => DB::table('stock_delegations')
            ->where('id', 1)
            ->update(['merged_into_id' => 1]));
    }

    public function test_shared_database_lock_rejects_a_second_php_process_and_allows_retry(): void
    {
        $key = 'stock:mariadb-process-'.bin2hex(random_bytes(6));
        putenv('STOCK_DELEGATION_LOCK_STORE=database');
        putenv('STOCK_DELEGATION_LOCK_KEY='.$key);
        putenv('STOCK_DELEGATION_LOCK_TTL_SECONDS=30');
        putenv('STOCK_DELEGATION_LOCK_WAIT_SECONDS=0');
        config()->set('stock.delegation_mutex.store', 'database');
        config()->set('stock.delegation_mutex.key', $key);
        config()->set('stock.delegation_mutex.ttl_seconds', 30);
        config()->set('stock.delegation_mutex.wait_seconds', 0);

        $worker = <<<'PHP'
        $input = json_decode(stream_get_contents(STDIN), true, flags: JSON_THROW_ON_ERROR);
        require $input['base'].'/vendor/autoload.php';
        $app = require $input['base'].'/bootstrap/app.php';
        $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
        config()->set('cache.default', 'database');
        config()->set('stock.delegation_mutex.store', 'database');
        config()->set('stock.delegation_mutex.key', $input['key']);
        config()->set('stock.delegation_mutex.ttl_seconds', 30);
        config()->set('stock.delegation_mutex.wait_seconds', 0);

        try {
            app(App\Services\Reports\Stock\StockDelegationMutex::class)->run(function () use ($input): void {
                file_put_contents($input['marker'], "acquired\n", FILE_APPEND | LOCK_EX);
                usleep(3000000);
            });
            exit(0);
        } catch (Throwable $exception) {
            file_put_contents($input['error'], $exception->getMessage());
            exit(2);
        }
        PHP;

        $files = array_map(
            fn (string $prefix): string => tempnam(sys_get_temp_dir(), $prefix),
            ['stock-lock-marker-', 'stock-lock-error-', 'stock-lock-retry-'],
        );
        [$marker, $error, $retryMarker] = $files;
        foreach ($files as $file) {
            unlink($file);
        }
        $processes = [];

        try {
            $first = $this->startWorker($worker, $marker, $error, $key);
            $processes[] = $first;
            $this->waitForFile($marker);

            $second = $this->startWorker($worker, $retryMarker, $error, $key);
            $processes[] = $second;
            $second->wait();

            $this->assertSame(2, $second->getExitCode(), 'The second PHP process must be rejected by the shared lock.');
            $this->assertStringContainsString('Otra operación de Stock', file_get_contents($error));

            $first->wait();
            $this->assertSame(0, $first->getExitCode(), 'The first PHP process must release the shared lock.');
            $this->assertFileDoesNotExist($retryMarker);

            $retry = $this->startWorker($worker, $retryMarker, $error, $key);
            $processes[] = $retry;
            $retry->wait();
            $this->assertSame(0, $retry->getExitCode(), 'A later process must acquire the released lock.');
            $this->assertFileExists($retryMarker);
        } finally {
            foreach ($processes as $process) {
                if ($process->isRunning()) {
                    $process->stop(1);
                }
            }
            foreach ($files as $file) {
                if (is_file($file)) {
                    unlink($file);
                }
            }
        }
    }

    private function delegation(string $name, string $key): StockDelegation
    {
        return StockDelegation::query()->create([
            'canonical_name' => $name,
            'normalized_key' => $key,
            'is_commercial' => true,
        ]);
    }

    private function createPartialSchema(): void
    {
        Schema::table('stock_delegations', function (Blueprint $table): void {
            $table->unsignedBigInteger('merged_into_id')->nullable();
        });
        Schema::table('stock_delegations', function (Blueprint $table): void {
            $table->foreign('merged_into_id', 'stock_delegations_merged_into_id_foreign')
                ->references('id')
                ->on('stock_delegations')
                ->nullOnDelete();
            $table->index(['merged_into_id', 'is_commercial'], 'stock_delegations_operational_idx');
        });
    }

    private function assertQueryException(callable $operation): void
    {
        try {
            $operation();
            $this->fail('The database invariant must reject the direct write.');
        } catch (QueryException) {
            $this->addToAssertionCount(1);
        }
    }

    private function startWorker(string $code, string $marker, string $error, string $key): Process
    {
        $process = new Process([PHP_BINARY, '-r', $code]);
        $process->setTimeout(30);
        $process->setInput(json_encode([
            'base' => base_path(),
            'marker' => $marker,
            'error' => $error,
            'key' => $key,
        ], JSON_THROW_ON_ERROR));
        $process->start();

        return $process;
    }

    private function waitForFile(string $path): void
    {
        $deadline = microtime(true) + 10;
        while (! is_file($path) && microtime(true) < $deadline) {
            usleep(10000);
        }

        $this->assertFileExists($path);
    }
}
