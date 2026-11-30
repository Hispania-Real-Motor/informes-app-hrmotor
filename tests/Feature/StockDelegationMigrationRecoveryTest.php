<?php

namespace Tests\Feature;

use Illuminate\Database\QueryException;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
use Tests\TestCase;

class StockDelegationMigrationRecoveryTest extends TestCase
{
    use RefreshDatabase;

    public function test_complete_schema_is_idempotent_and_preserves_existing_rows(): void
    {
        $before = DB::table('stock_delegations')->count();

        $this->migration()->up();

        $this->assertSame($before, DB::table('stock_delegations')->count());
        $this->assertTrue(Schema::hasColumn('stock_delegations', 'merged_into_id'));
        $this->assertCount(2, DB::select(
            "SELECT name FROM sqlite_master WHERE type = 'trigger' AND name LIKE 'stock_delegations_no_self_merge_%'",
        ));
    }

    public function test_partial_schema_recovers_without_changing_43_rows_or_creating_merges(): void
    {
        $migration = $this->migration();
        $migration->down();

        $rows = [];
        // The earlier Stock migrations already seed one isolated Badajoz row;
        // add 42 synthetic rows so the recovery fixture contains 43 records.
        for ($i = 1; $i <= 42; $i++) {
            $rows[] = [
                'canonical_name' => 'Delegación '.$i,
                'normalized_key' => 'delegacion-'.$i,
                'is_commercial' => true,
                'capacity_total' => $i,
                'created_at' => now(),
                'updated_at' => now(),
            ];
        }
        DB::table('stock_delegations')->insert($rows);
        $before = DB::table('stock_delegations')->orderBy('id')->pluck('canonical_name', 'id')->all();

        $this->createPartialSchema();
        $migration->up();
        $migration->up();

        $this->assertSame(43, DB::table('stock_delegations')->count());
        $this->assertSame($before, DB::table('stock_delegations')->orderBy('id')->pluck('canonical_name', 'id')->all());
        $this->assertSame(0, DB::table('stock_delegations')->whereNotNull('merged_into_id')->count());
        $this->assertCount(2, DB::select(
            "SELECT name FROM sqlite_master WHERE type = 'trigger' AND name LIKE 'stock_delegations_no_self_merge_%'",
        ));

        $this->expectException(QueryException::class);
        DB::table('stock_delegations')->where('id', 1)->update(['merged_into_id' => 1]);
    }

    public function test_column_only_schema_gets_missing_components_without_rebuilding_rows(): void
    {
        $migration = $this->migration();
        $migration->down();
        $before = DB::table('stock_delegations')
            ->orderBy('id')
            ->get()
            ->map(static fn (object $row): array => collect((array) $row)->except('merged_into_id')->all())
            ->all();

        Schema::table('stock_delegations', function (Blueprint $table): void {
            $table->unsignedBigInteger('merged_into_id')->nullable();
        });

        $migration->up();
        $migration->up();

        $after = DB::table('stock_delegations')
            ->orderBy('id')
            ->get()
            ->map(static fn (object $row): array => collect((array) $row)->except('merged_into_id')->all())
            ->all();
        $this->assertSame($before, $after);
        $this->assertCount(2, DB::select(
            "SELECT name FROM sqlite_master WHERE type = 'trigger' AND name LIKE 'stock_delegations_no_self_merge_%'",
        ));
        $this->assertCount(1, Schema::getForeignKeys('stock_delegations'));
        $this->assertTrue(collect(Schema::getIndexes('stock_delegations'))
            ->contains(fn (array $index): bool => ($index['name'] ?? null) === 'stock_delegations_operational_idx'));
    }

    public function test_existing_insert_guard_is_kept_and_only_update_guard_is_added(): void
    {
        $migration = $this->migration();
        $migration->down();
        $this->createPartialSchema();

        DB::unprepared(<<<'SQL'
            CREATE TRIGGER stock_delegations_no_self_merge_insert
            BEFORE INSERT ON stock_delegations
            WHEN NEW.merged_into_id = NEW.id
            BEGIN
                SELECT RAISE(ABORT, 'stock delegation cannot merge into itself');
            END
            SQL);

        $migration->up();

        $triggers = DB::select(
            "SELECT name FROM sqlite_master WHERE type = 'trigger' AND name LIKE 'stock_delegations_no_self_merge_%'",
        );
        $this->assertCount(2, $triggers);
        $this->expectException(QueryException::class);
        DB::table('stock_delegations')->where('id', 1)->update(['merged_into_id' => 1]);
    }

    public function test_incompatible_index_aborts_without_adding_fk_or_triggers(): void
    {
        $migration = $this->migration();
        $migration->down();

        Schema::table('stock_delegations', function (Blueprint $table): void {
            $table->unsignedBigInteger('merged_into_id')->nullable();
            $table->index(['is_commercial', 'canonical_name'], 'stock_delegations_operational_idx');
        });

        try {
            $migration->up();
            $this->fail('An incompatible operational index must abort recovery.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('índice', strtolower($exception->getMessage()));
        }

        $this->assertTrue(Schema::hasColumn('stock_delegations', 'merged_into_id'));
        $this->assertSame([], Schema::getForeignKeys('stock_delegations'));
        $this->assertSame([], DB::select(
            "SELECT name FROM sqlite_master WHERE type = 'trigger' AND name LIKE 'stock_delegations_no_self_merge_%'",
        ));
    }

    public function test_incompatible_trigger_aborts_without_replacing_it_or_creating_the_other_guard(): void
    {
        $migration = $this->migration();
        $migration->down();
        $this->createPartialSchema();

        DB::unprepared(<<<'SQL'
            CREATE TRIGGER stock_delegations_no_self_merge_insert
            BEFORE INSERT ON stock_delegations
            WHEN NEW.merged_into_id = NEW.id
            BEGIN
                SELECT RAISE(ABORT, 'incompatible trigger');
            END
            SQL);

        try {
            $migration->up();
            $this->fail('An incompatible trigger must abort recovery.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('protección', strtolower($exception->getMessage()));
        }

        $this->assertCount(1, DB::select(
            "SELECT name FROM sqlite_master WHERE type = 'trigger' AND name = 'stock_delegations_no_self_merge_insert'",
        ));
        $this->assertSame([], DB::select(
            "SELECT name FROM sqlite_master WHERE type = 'trigger' AND name = 'stock_delegations_no_self_merge_update'",
        ));
    }

    public function test_incompatible_foreign_key_aborts_without_adding_index_or_guards(): void
    {
        $migration = $this->migration();
        $migration->down();

        Schema::create('stock_delegation_wrong_targets', function (Blueprint $table): void {
            $table->id();
        });
        Schema::table('stock_delegations', function (Blueprint $table): void {
            $table->unsignedBigInteger('merged_into_id')->nullable();
        });
        Schema::table('stock_delegations', function (Blueprint $table): void {
            $table->foreign('merged_into_id')
                ->references('id')
                ->on('stock_delegation_wrong_targets')
                ->nullOnDelete();
        });

        try {
            $migration->up();
            $this->fail('An incompatible foreign key must abort recovery.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('fk', strtolower($exception->getMessage()));
        }

        $this->assertTrue(Schema::hasColumn('stock_delegations', 'merged_into_id'));
        $this->assertFalse(collect(Schema::getIndexes('stock_delegations'))
            ->contains(fn (array $index): bool => ($index['name'] ?? null) === 'stock_delegations_operational_idx'));
        $this->assertSame([], DB::select(
            "SELECT name FROM sqlite_master WHERE type = 'trigger' AND name LIKE 'stock_delegations_no_self_merge_%'",
        ));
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

    private function migration(): object
    {
        return require database_path('migrations/2026_11_16_090000_add_merge_tracking_to_stock_delegations.php');
    }
}
