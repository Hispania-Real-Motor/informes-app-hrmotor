<?php

namespace Tests\Integration;

use App\Services\Reports\FinancialCommissions\FinancialCommissionAttributionService;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Symfony\Component\Process\Process;
use Tests\TestCase;

/**
 * Runs only in the disposable MariaDB/MySQL jobs configured for this test.
 *
 * Worker processes deliberately bootstrap independent PDO connections so the
 * assertions cover database-level row locking rather than a single PHPUnit
 * connection or an SQLite transaction.
 */
class FinancialCommissionAttributionMariaDbTest extends TestCase
{
    protected bool $authenticateReportsByDefault = false;

    protected function setUp(): void
    {
        if (getenv('FINANCIAL_COMMISSION_CI_TEST') !== '1') {
            $this->markTestSkipped('Requires the disposable financial attribution CI database.');
        }

        parent::setUp();

        $connection = DB::connection();
        $driver = $connection->getDriverName();
        $version = (string) DB::scalar('SELECT VERSION()');

        if (getenv('CI') !== 'true'
            || getenv('GITHUB_ACTIONS') !== 'true'
            || ! app()->environment('testing')
            || ! in_array($driver, ['mysql', 'mariadb'], true)
            || $connection->getConfig('host') !== '127.0.0.1'
            || $connection->getDatabaseName() !== 'informes_testing') {
            throw new \RuntimeException('Financial attribution integration tests require an isolated GitHub Actions database.');
        }

        $requiredPrefix = $driver === 'mariadb' ? '11.' : '8.4.';
        if (! str_starts_with($version, $requiredPrefix)) {
            throw new \RuntimeException('Financial attribution integration tests require MariaDB 11 or MySQL 8.4.');
        }
    }

    public function test_financial_schema_has_foreign_keys_and_idempotent_seed(): void
    {
        $this->assertTrue(Schema::hasTable('commercial_commission_financial_attributions'));

        $foreignKeys = collect(DB::select(
            'SELECT COLUMN_NAME, REFERENCED_TABLE_NAME, REFERENCED_COLUMN_NAME
             FROM information_schema.KEY_COLUMN_USAGE
             WHERE TABLE_SCHEMA = DATABASE()
               AND TABLE_NAME = ?
               AND COLUMN_NAME IN (?, ?)
               AND REFERENCED_TABLE_NAME IS NOT NULL
             ORDER BY COLUMN_NAME',
            ['commercial_commission_financial_attributions', 'created_by', 'updated_by'],
        ));

        $this->assertSame(['created_by', 'updated_by'], $foreignKeys->pluck('COLUMN_NAME')->all());
        $this->assertSame(['report_users', 'report_users'], $foreignKeys->pluck('REFERENCED_TABLE_NAME')->all());
        $this->assertSame(['id', 'id'], $foreignKeys->pluck('REFERENCED_COLUMN_NAME')->all());

        $migration = require database_path('migrations/2026_12_15_091000_create_commercial_commission_financial_attributions.php');
        $migration->up();
        $migration->up();

        $this->assertSame(2, DB::table('commercial_commission_financial_attributions')->count());
        $this->assertDatabaseHas('commercial_commission_financial_attributions', [
            'portfolio_key' => 'vn_financiado',
            'segment' => 'vn',
            'effective_from' => '2026-12-01',
            'effective_until' => null,
        ]);

        $row = $this->attributionRow(
            'ci_fk_'.bin2hex(random_bytes(5)),
            'vo',
            '2027-01-01',
        );

        try {
            DB::table('commercial_commission_financial_attributions')->insert(array_replace($row, [
                'created_by' => PHP_INT_MAX,
            ]));
            $this->fail('The attribution foreign key must reject a missing report user.');
        } catch (QueryException $exception) {
            $this->assertSame('23000', (string) $exception->getCode());
        }
    }

    public function test_transition_without_an_anchor_fails_closed_without_writing_a_period(): void
    {
        $portfolio = 'ci_no_anchor_'.bin2hex(random_bytes(5));
        $service = app(FinancialCommissionAttributionService::class);

        try {
            $service->transition(
                $portfolio,
                FinancialCommissionAttributionService::SEGMENT_VO,
                '2027-01-01',
                'ci_responsible',
                'Synthetic responsible',
                'A missing anchor must fail closed.',
            );
            $this->fail('A portfolio without an anchor must not create a period.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('portfolio_key', $exception->errors());
        }

        $this->assertSame(
            0,
            DB::table('commercial_commission_financial_attributions')
                ->where('portfolio_key', $portfolio)
                ->count(),
        );
    }

    public function test_concurrent_first_transitions_with_different_dates_keep_half_open_periods(): void
    {
        $portfolio = 'ci_first_transitions_'.bin2hex(random_bytes(5));
        $segment = FinancialCommissionAttributionService::SEGMENT_VN;
        $this->insertAnchor($portfolio, $segment);

        try {
            $outcomes = $this->runConcurrentTransitions($portfolio, $segment, [
                ['2027-01-01', 'ci_transition_one', 'Synthetic transition one'],
                ['2027-03-01', 'ci_transition_two', 'Synthetic transition two'],
            ]);
            $this->retryAfterExpectedFutureOverlap($outcomes, $portfolio, $segment, '2027-05-01', 'ci_retry_after_race');

            $periods = $this->periods($portfolio, $segment);
            $this->assertSame(3, $periods->count());
            $this->assertSame(
                $this->expectedEffectiveDates(['2026-01-01'], $outcomes, '2027-05-01'),
                $periods->pluck('effective_from')->map(static fn (string $date): string => substr($date, 0, 10))->all(),
            );
            $this->assertSame(1, $periods->whereNull('effective_until')->count());
            $this->assertNoOverlaps($periods);
        } finally {
            DB::table('commercial_commission_financial_attributions')
                ->where('portfolio_key', $portfolio)
                ->where('segment', $segment)
                ->delete();
        }
    }

    public function test_concurrent_follow_up_transitions_on_the_same_portfolio_remain_serialized(): void
    {
        $portfolio = 'ci_follow_up_'.bin2hex(random_bytes(5));
        $segment = FinancialCommissionAttributionService::SEGMENT_VO;
        $service = app(FinancialCommissionAttributionService::class);
        $this->insertAnchor($portfolio, $segment);
        $service->transition(
            $portfolio,
            $segment,
            '2027-01-01',
            'ci_first_transition',
            'Synthetic first transition',
            'Create the first synthetic follow-up period.',
        );

        try {
            $outcomes = $this->runConcurrentTransitions($portfolio, $segment, [
                ['2027-04-01', 'ci_follow_up_one', 'Synthetic follow-up one'],
                ['2027-06-01', 'ci_follow_up_two', 'Synthetic follow-up two'],
            ]);
            $this->retryAfterExpectedFutureOverlap($outcomes, $portfolio, $segment, '2027-08-01', 'ci_retry_after_follow_up_race');

            $periods = $this->periods($portfolio, $segment);
            $this->assertSame(4, $periods->count());
            $this->assertSame(
                $this->expectedEffectiveDates(['2026-01-01', '2027-01-01'], $outcomes, '2027-08-01'),
                $periods->pluck('effective_from')->map(static fn (string $date): string => substr($date, 0, 10))->all(),
            );
            $this->assertNoOverlaps($periods);
        } finally {
            DB::table('commercial_commission_financial_attributions')
                ->where('portfolio_key', $portfolio)
                ->where('segment', $segment)
                ->delete();
        }
    }

    public function test_failed_transition_rolls_back_and_a_retry_preserves_non_overlapping_history(): void
    {
        $portfolio = 'ci_retry_'.bin2hex(random_bytes(5));
        $segment = FinancialCommissionAttributionService::SEGMENT_VO;
        $service = app(FinancialCommissionAttributionService::class);
        $this->insertAnchor($portfolio, $segment);

        try {
            $service->transition(
                $portfolio,
                $segment,
                '2027-03-01',
                'ci_first_transition',
                'Synthetic first transition',
                'Create the first synthetic retry period.',
            );
            $beforeFailedTransition = $this->periodFingerprint($portfolio, $segment);

            try {
                $service->transition(
                    $portfolio,
                    $segment,
                    '2027-02-01',
                    'ci_invalid_transition',
                    'Synthetic invalid transition',
                    'This date must roll back because a future period exists.',
                );
                $this->fail('A transition before a future period must be rejected.');
            } catch (ValidationException) {
                $this->addToAssertionCount(1);
            }

            $this->assertSame($beforeFailedTransition, $this->periodFingerprint($portfolio, $segment));

            $service->transition(
                $portfolio,
                $segment,
                '2027-04-01',
                'ci_retry_transition',
                'Synthetic retry transition',
                'Retry after the failed transition was rolled back.',
            );

            $periods = $this->periods($portfolio, $segment);
            $this->assertSame(3, $periods->count());
            $this->assertNoOverlaps($periods);

            try {
                $service->transition(
                    $portfolio,
                    $segment,
                    '2027-04-01',
                    'ci_duplicate_transition',
                    'Synthetic duplicate transition',
                    'The same effective date must remain idempotently rejected.',
                );
                $this->fail('A duplicate effective date must be rejected.');
            } catch (ValidationException) {
                $this->addToAssertionCount(1);
            }

            $this->assertSame(3, $this->periods($portfolio, $segment)->count());
        } finally {
            DB::table('commercial_commission_financial_attributions')
                ->where('portfolio_key', $portfolio)
                ->where('segment', $segment)
                ->delete();
        }
    }

    /** @return array<string, mixed> */
    private function attributionRow(
        string $portfolio,
        string $segment,
        string $effectiveFrom,
        string $responsibleKey = 'ci_responsible',
        string $responsibleLabel = 'Synthetic responsible',
    ): array {
        return [
            'portfolio_key' => $portfolio,
            'segment' => $segment,
            'original_responsible_key' => null,
            'original_responsible_label' => null,
            'effective_responsible_key' => $responsibleKey,
            'effective_responsible_label' => $responsibleLabel,
            'effective_responsible_email' => null,
            'effective_from' => $effectiveFrom,
            'effective_until' => null,
            'reason' => 'Synthetic integration fixture for financial attribution.',
            'created_by' => null,
            'updated_by' => null,
            'created_at' => now(),
            'updated_at' => now(),
        ];
    }

    private function insertAnchor(string $portfolio, string $segment): void
    {
        DB::table('commercial_commission_financial_attributions')->insert(
            $this->attributionRow($portfolio, $segment, '2026-01-01', 'ci_original', 'Synthetic original'),
        );
    }

    /**
     * @param  array<int, array{0: string, 1: string, 2: string}>  $transitions
     * @return array<int, array{effective_from: string, exit_code: int, payload: array<string, mixed>}>
     */
    private function runConcurrentTransitions(string $portfolio, string $segment, array $transitions): array
    {
        $barrier = tempnam(sys_get_temp_dir(), 'financial-attribution-barrier-');
        if ($barrier === false) {
            throw new \RuntimeException('Unable to allocate the financial attribution process barrier.');
        }
        unlink($barrier);

        $workers = [];
        try {
            foreach ($transitions as [$effectiveFrom, $responsibleKey, $responsibleLabel]) {
                $result = tempnam(sys_get_temp_dir(), 'financial-attribution-result-');
                if ($result === false) {
                    throw new \RuntimeException('Unable to allocate the financial attribution worker result.');
                }
                unlink($result);

                $process = $this->startTransitionWorker(
                    $barrier,
                    $result,
                    $portfolio,
                    $segment,
                    $effectiveFrom,
                    $responsibleKey,
                    $responsibleLabel,
                    'Concurrent synthetic portfolio transition.',
                );
                $workers[] = [
                    'process' => $process,
                    'result' => $result,
                    'barrier' => $barrier,
                    'effective_from' => $effectiveFrom,
                ];
            }

            touch($barrier);
            $outcomes = [];
            foreach ($workers as $worker) {
                $worker['process']->wait();
                $this->assertFileExists($worker['result']);
                $payload = json_decode(file_get_contents($worker['result']), true, flags: JSON_THROW_ON_ERROR);
                $exitCode = $worker['process']->getExitCode();
                $diagnostic = json_encode($payload, JSON_THROW_ON_ERROR).' '.$worker['process']->getErrorOutput();

                if ($exitCode === 0) {
                    $this->assertTrue($payload['ok'] ?? false, $diagnostic);
                } else {
                    $this->assertSame(1, $exitCode, $diagnostic);
                    $this->assertSame(ValidationException::class, $payload['class'] ?? null, $diagnostic);
                    $this->assertStringContainsString('vigencia se solapa', $payload['message'] ?? '', $diagnostic);
                }

                $outcomes[] = [
                    'effective_from' => $worker['effective_from'],
                    'exit_code' => $exitCode,
                    'payload' => $payload,
                ];
            }

            return $outcomes;
        } finally {
            $this->stopWorkers($workers);
        }
    }

    private function startTransitionWorker(
        string $barrier,
        string $result,
        string $portfolio,
        string $segment,
        string $effectiveFrom,
        string $responsibleKey,
        string $responsibleLabel,
        string $reason,
    ): Process {
        $worker = <<<'PHP'
$input = json_decode(stream_get_contents(STDIN), true, flags: JSON_THROW_ON_ERROR);
require $input['base'].'/vendor/autoload.php';
$app = require $input['base'].'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

$deadline = microtime(true) + 30;
while (! is_file($input['barrier'])) {
    if (microtime(true) > $deadline) {
        file_put_contents($input['result'], json_encode(['ok' => false, 'message' => 'The process barrier timed out.'], JSON_THROW_ON_ERROR));
        exit(2);
    }
    usleep(10000);
}

try {
    $attribution = app(App\Services\Reports\FinancialCommissions\FinancialCommissionAttributionService::class)->transition(
        $input['portfolio'],
        $input['segment'],
        $input['effective_from'],
        $input['responsible_key'],
        $input['responsible_label'],
        $input['reason'],
    );
    file_put_contents($input['result'], json_encode(['ok' => true, 'id' => $attribution->id], JSON_THROW_ON_ERROR));
    exit(0);
} catch (Throwable $exception) {
    file_put_contents($input['result'], json_encode([
        'ok' => false,
        'class' => $exception::class,
        'message' => $exception->getMessage(),
    ], JSON_THROW_ON_ERROR));
    exit(1);
}
PHP;

        $process = new Process([PHP_BINARY, '-r', $worker]);
        $process->setTimeout(60);
        $process->setInput(json_encode([
            'base' => base_path(),
            'barrier' => $barrier,
            'result' => $result,
            'portfolio' => $portfolio,
            'segment' => $segment,
            'effective_from' => $effectiveFrom,
            'responsible_key' => $responsibleKey,
            'responsible_label' => $responsibleLabel,
            'reason' => $reason,
        ], JSON_THROW_ON_ERROR));
        $process->start();

        return $process;
    }

    /** @param array<int, array{process: Process, result: string, barrier: string, effective_from: string}> $workers */
    private function stopWorkers(array $workers): void
    {
        foreach ($workers as $worker) {
            if ($worker['process']->isRunning()) {
                $worker['process']->stop(1);
            }
            if (is_file($worker['result'])) {
                unlink($worker['result']);
            }
            if (is_file($worker['barrier'])) {
                unlink($worker['barrier']);
            }
        }
    }

    /** @param array<int, array{effective_from: string, exit_code: int, payload: array<string, mixed>}> $outcomes */
    private function retryAfterExpectedFutureOverlap(
        array $outcomes,
        string $portfolio,
        string $segment,
        string $retryDate,
        string $responsibleKey,
    ): void {
        $successful = array_filter($outcomes, static fn (array $outcome): bool => $outcome['exit_code'] === 0);
        $failed = array_filter($outcomes, static fn (array $outcome): bool => $outcome['exit_code'] !== 0);

        $this->assertGreaterThanOrEqual(1, count($successful));
        $this->assertLessThanOrEqual(1, count($failed));
        $this->assertSame(2, count($successful) + count($failed));

        if ($failed !== []) {
            app(FinancialCommissionAttributionService::class)->transition(
                $portfolio,
                $segment,
                $retryDate,
                $responsibleKey,
                'Synthetic retry after race',
                'Retry after the concurrent future overlap was rejected.',
            );
        }
    }

    /**
     * @param  array<int, string>  $baseDates
     * @param  array<int, array{effective_from: string, exit_code: int, payload: array<string, mixed>}>  $outcomes
     * @return array<int, string>
     */
    private function expectedEffectiveDates(array $baseDates, array $outcomes, string $retryDate): array
    {
        $dates = $baseDates;

        foreach ($outcomes as $outcome) {
            if ($outcome['exit_code'] === 0) {
                $dates[] = $outcome['effective_from'];
            }
        }

        if (array_filter($outcomes, static fn (array $outcome): bool => $outcome['exit_code'] !== 0) !== []) {
            $dates[] = $retryDate;
        }

        sort($dates);

        return $dates;
    }

    private function periods(string $portfolio, string $segment)
    {
        return DB::table('commercial_commission_financial_attributions')
            ->where('portfolio_key', $portfolio)
            ->where('segment', $segment)
            ->orderBy('effective_from')
            ->get();
    }

    private function periodFingerprint(string $portfolio, string $segment): array
    {
        return $this->periods($portfolio, $segment)
            ->map(static fn (object $period): array => [
                $period->effective_from,
                $period->effective_until,
                $period->effective_responsible_key,
            ])
            ->all();
    }

    private function assertNoOverlaps($periods): void
    {
        $previousEnd = null;
        $openEnded = 0;

        foreach ($periods as $period) {
            $from = CarbonImmutable::parse($period->effective_from)->startOfDay();
            $until = $period->effective_until === null
                ? null
                : CarbonImmutable::parse($period->effective_until)->startOfDay();

            $this->assertTrue($until === null || $until->greaterThan($from));
            $this->assertTrue($previousEnd === null || ! $from->lessThan($previousEnd));

            if ($until === null) {
                $openEnded++;
            } else {
                $previousEnd = $until;
            }
        }

        $this->assertLessThanOrEqual(1, $openEnded);
    }
}
