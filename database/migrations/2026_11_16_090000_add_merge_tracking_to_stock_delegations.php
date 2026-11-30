<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $this->assertBaseTableExists();

        // Validate the complete state before any DDL. This is important when a
        // previous execution stopped after an ALTER TABLE but before triggers.
        $state = $this->inspectState();
        $this->assertCompatibleState($state);

        if ($state['column'] === []) {
            Schema::table('stock_delegations', function (Blueprint $table): void {
                $table->unsignedBigInteger('merged_into_id')
                    ->nullable()
                    ->after('is_commercial');
            });
        }

        $state = $this->inspectState();
        if (! $this->hasExpectedForeignKey($state['foreign_keys'])) {
            Schema::table('stock_delegations', function (Blueprint $table): void {
                $table->foreign('merged_into_id', 'stock_delegations_merged_into_id_foreign')
                    ->references('id')
                    ->on('stock_delegations')
                    ->nullOnDelete();
            });
        }

        // MySQL/MariaDB may create a supporting index while adding the FK. Re-
        // inspect before adding the named operational index to avoid duplicates.
        $state = $this->inspectState();
        if (! $this->hasExpectedIndex($state['indexes'])) {
            Schema::table('stock_delegations', function (Blueprint $table): void {
                $table->index(
                    ['merged_into_id', 'is_commercial'],
                    'stock_delegations_operational_idx',
                );
            });
        }

        $this->addSelfMergeGuard($this->inspectState());
    }

    public function down(): void
    {
        if (! Schema::hasTable('stock_delegations')) {
            return;
        }

        $state = $this->inspectState();
        if ($state['column'] === []) {
            return;
        }

        // A partial or foreign-owned schema is deliberately not dismantled.
        // This makes rollback safe even if the migration was repaired manually
        // or another change depends on one of its components.
        $this->assertCompatibleState($state);
        $rollbackComponents = [
            'índice' => $this->hasExpectedNamedIndex($state['indexes']),
            'clave foránea' => $this->hasExpectedNamedForeignKey($state['foreign_keys']),
            'guards' => $this->hasCompleteGuards($state),
        ];
        if (in_array(false, $rollbackComponents, true)) {
            $missing = implode(', ', array_keys(array_filter(
                $rollbackComponents,
                static fn (bool $present): bool => ! $present,
            )));
            throw new RuntimeException(
                'No se revierte la migración de Stock porque faltan componentes compatibles: '.$missing.'.',
            );
        }

        $this->dropSelfMergeGuard();

        Schema::table('stock_delegations', function (Blueprint $table): void {
            $table->dropForeign(['merged_into_id']);
            $table->dropIndex('stock_delegations_operational_idx');
            $table->dropColumn('merged_into_id');
        });
    }

    /** @return array{column: array, indexes: array<int, array>, foreign_keys: array<int, array>, guards: array} */
    private function inspectState(): array
    {
        return [
            'column' => Schema::getColumn('stock_delegations', 'merged_into_id'),
            'indexes' => Schema::getIndexes('stock_delegations'),
            'foreign_keys' => Schema::getForeignKeys('stock_delegations'),
            'guards' => $this->inspectGuards(),
        ];
    }

    private function assertBaseTableExists(): void
    {
        if (! Schema::hasTable('stock_delegations')) {
            throw new RuntimeException(
                'No se puede aplicar la migración de Stock: falta la tabla base stock_delegations.',
            );
        }
    }

    /** @param array{column: array, indexes: array<int, array>, foreign_keys: array<int, array>, guards: array} $state */
    private function assertCompatibleState(array $state): void
    {
        $column = $state['column'];
        $indexes = $state['indexes'];
        $foreignKeys = $state['foreign_keys'];

        if ($column === []) {
            if ($this->hasIndexUsingMergedColumn($indexes) || $this->hasForeignKeyUsingMergedColumn($foreignKeys)) {
                throw new RuntimeException(
                    'El esquema de Stock es incompatible: hay índices o claves foráneas de merged_into_id sin la columna.',
                );
            }
        } elseif (! $this->isExpectedMergedColumn($column)) {
            throw new RuntimeException(
                'La columna stock_delegations.merged_into_id existe con una definición incompatible; no se modifica.',
            );
        }

        $namedIndex = $this->findNamedIndex($indexes);
        if ($namedIndex !== null && ! $this->isExpectedIndex($namedIndex)) {
            throw new RuntimeException(
                'El índice stock_delegations_operational_idx existe con una definición incompatible; no se modifica.',
            );
        }

        $namedForeignKey = $this->findNamedForeignKey($foreignKeys);
        if ($namedForeignKey !== null && ! $this->isExpectedForeignKey($namedForeignKey)) {
            throw new RuntimeException(
                'La FK stock_delegations_merged_into_id_foreign existe con una definición incompatible; no se modifica.',
            );
        }

        foreach ($indexes as $index) {
            if ($this->hasExpectedIndexColumns($index)
                && (($index['unique'] ?? false) || ($index['primary'] ?? false))) {
                throw new RuntimeException(
                    'El índice de Stock sobre merged_into_id/is_commercial es único o primario; no se modifica.',
                );
            }
        }

        $foreignKeysUsingColumn = array_values(array_filter(
            $foreignKeys,
            fn (array $foreignKey): bool => ($foreignKey['columns'] ?? []) === ['merged_into_id'],
        ));
        foreach ($foreignKeysUsingColumn as $foreignKey) {
            if (! $this->isExpectedForeignKey($foreignKey)) {
                throw new RuntimeException(
                    'La FK de stock_delegations.merged_into_id existe con destino o acciones incompatibles; no se modifica.',
                );
            }
        }

        if (count($foreignKeysUsingColumn) > 1) {
            throw new RuntimeException(
                'Hay varias claves foráneas para stock_delegations.merged_into_id; no se modifica el esquema.',
            );
        }

        $this->assertCompatibleGuards($state);
    }

    /** @param array<string, mixed> $column */
    private function isExpectedMergedColumn(array $column): bool
    {
        $driver = DB::getDriverName();
        $typeName = strtolower((string) ($column['type_name'] ?? ''));
        $allowedTypes = match ($driver) {
            'sqlite' => ['integer', 'bigint'],
            'mysql', 'mariadb', 'pgsql' => ['bigint'],
            default => [],
        };
        $default = $column['default'] ?? null;
        $hasDefault = $default !== null
            && ! (is_string($default) && strtoupper(trim($default)) === 'NULL');

        if (! in_array($typeName, $allowedTypes, true)
            || ! ($column['nullable'] ?? false)
            || ($column['auto_increment'] ?? false)
            || $hasDefault) {
            return false;
        }

        return ! in_array($driver, ['mysql', 'mariadb'], true)
            || str_contains(strtolower((string) ($column['type'] ?? '')), 'unsigned');
    }

    /** @param array<string, mixed> $index */
    private function isExpectedIndex(array $index): bool
    {
        return $this->hasExpectedIndexColumns($index)
            && ! ($index['unique'] ?? false)
            && ! ($index['primary'] ?? false);
    }

    /** @param array<string, mixed> $index */
    private function hasExpectedIndexColumns(array $index): bool
    {
        return ($index['columns'] ?? []) === ['merged_into_id', 'is_commercial'];
    }

    /** @param array<string, mixed> $foreignKey */
    private function isExpectedForeignKey(array $foreignKey): bool
    {
        $onDelete = strtolower(str_replace('_', ' ', trim((string) ($foreignKey['on_delete'] ?? ''))));
        $onUpdate = strtolower(str_replace('_', ' ', trim((string) ($foreignKey['on_update'] ?? ''))));

        return ($foreignKey['columns'] ?? []) === ['merged_into_id']
            && strtolower((string) ($foreignKey['foreign_table'] ?? '')) === 'stock_delegations'
            && ($foreignKey['foreign_columns'] ?? []) === ['id']
            && $onDelete === 'set null'
            && in_array($onUpdate, ['', 'no action', 'restrict'], true);
    }

    /** @param array<int, array> $indexes */
    private function hasExpectedIndex(array $indexes): bool
    {
        return (bool) array_filter($indexes, fn (array $index): bool => $this->isExpectedIndex($index));
    }

    /** @param array<int, array> $indexes */
    private function hasExpectedNamedIndex(array $indexes): bool
    {
        return (bool) array_filter(
            $indexes,
            fn (array $index): bool => ($index['name'] ?? null) === 'stock_delegations_operational_idx'
                && $this->isExpectedIndex($index),
        );
    }

    /** @param array<int, array> $foreignKeys */
    private function hasExpectedForeignKey(array $foreignKeys): bool
    {
        return count(array_filter($foreignKeys, fn (array $foreignKey): bool => $this->isExpectedForeignKey($foreignKey))) === 1;
    }

    /** @param array<int, array> $foreignKeys */
    private function hasExpectedNamedForeignKey(array $foreignKeys): bool
    {
        if (DB::getDriverName() === 'sqlite') {
            // SQLite does not preserve Laravel's constraint name in its
            // foreign_key_list metadata; the complete definition is the safe
            // ownership signal for rollback on that engine.
            return $this->hasExpectedForeignKey($foreignKeys);
        }

        return (bool) array_filter(
            $foreignKeys,
            fn (array $foreignKey): bool => ($foreignKey['name'] ?? null) === 'stock_delegations_merged_into_id_foreign'
                && $this->isExpectedForeignKey($foreignKey),
        );
    }

    /** @param array<int, array> $foreignKeys */
    private function findNamedForeignKey(array $foreignKeys): ?array
    {
        foreach ($foreignKeys as $foreignKey) {
            if (($foreignKey['name'] ?? null) === 'stock_delegations_merged_into_id_foreign') {
                return $foreignKey;
            }
        }

        return null;
    }

    /** @param array<int, array> $indexes */
    private function findNamedIndex(array $indexes): ?array
    {
        foreach ($indexes as $index) {
            if (($index['name'] ?? null) === 'stock_delegations_operational_idx') {
                return $index;
            }
        }

        return null;
    }

    /** @param array<int, array> $indexes */
    private function hasIndexUsingMergedColumn(array $indexes): bool
    {
        return (bool) array_filter(
            $indexes,
            fn (array $index): bool => in_array('merged_into_id', $index['columns'] ?? [], true),
        );
    }

    /** @param array<int, array> $foreignKeys */
    private function hasForeignKeyUsingMergedColumn(array $foreignKeys): bool
    {
        return (bool) array_filter(
            $foreignKeys,
            fn (array $foreignKey): bool => in_array('merged_into_id', $foreignKey['columns'] ?? [], true),
        );
    }

    /** @param array{column: array, indexes: array<int, array>, foreign_keys: array<int, array>, guards: array} $state */
    private function assertCompatibleGuards(array $state): void
    {
        if ($state['column'] === []) {
            if ($this->guardEntries($state['guards']) !== []) {
                throw new RuntimeException(
                    'Hay protecciones de autoenlace sin la columna merged_into_id; no se modifica el esquema.',
                );
            }

            return;
        }

        foreach ($this->guardEntries($state['guards']) as $guard) {
            if (! $this->isExpectedGuard($guard)) {
                throw new RuntimeException(
                    'Existe una protección de autoenlace incompatible; no se reemplaza ni se modifica.',
                );
            }
        }
    }

    /** @param array{column: array, indexes: array<int, array>, foreign_keys: array<int, array>, guards: array} $state */
    private function hasCompleteGuards(array $state): bool
    {
        if (DB::getDriverName() === 'pgsql') {
            return $state['guards'] !== null && $this->isExpectedGuard($state['guards']);
        }

        return isset($state['guards']['stock_delegations_no_self_merge_insert'], $state['guards']['stock_delegations_no_self_merge_update'])
            && $this->isExpectedGuard($state['guards']['stock_delegations_no_self_merge_insert'])
            && $this->isExpectedGuard($state['guards']['stock_delegations_no_self_merge_update']);
    }

    /** @return array<string, object|null>|object|null */
    private function inspectGuards(): array|object|null
    {
        $driver = DB::getDriverName();

        if (in_array($driver, ['mysql', 'mariadb'], true)) {
            $rows = DB::select(
                'SELECT TRIGGER_NAME AS name, ACTION_TIMING AS timing, EVENT_MANIPULATION AS event, '
                .'EVENT_OBJECT_TABLE AS table_name, ACTION_STATEMENT AS statement '
                .'FROM information_schema.TRIGGERS '
                .'WHERE TRIGGER_SCHEMA = DATABASE() AND TRIGGER_NAME IN (?, ?)',
                ['stock_delegations_no_self_merge_insert', 'stock_delegations_no_self_merge_update'],
            );
            $guards = [
                'stock_delegations_no_self_merge_insert' => null,
                'stock_delegations_no_self_merge_update' => null,
            ];
            foreach ($rows as $row) {
                $guards[$row->name] = $row;
            }

            return $guards;
        }

        if ($driver === 'sqlite') {
            $rows = DB::select(
                'SELECT name, sql AS definition FROM sqlite_master '
                .'WHERE type = ? AND name IN (?, ?)',
                ['trigger', 'stock_delegations_no_self_merge_insert', 'stock_delegations_no_self_merge_update'],
            );
            $guards = [
                'stock_delegations_no_self_merge_insert' => null,
                'stock_delegations_no_self_merge_update' => null,
            ];
            foreach ($rows as $row) {
                $guards[$row->name] = $row;
            }

            return $guards;
        }

        if ($driver === 'pgsql') {
            return DB::selectOne(
                'SELECT conname AS name, pg_get_constraintdef(oid) AS definition '
                .'FROM pg_constraint WHERE conrelid = to_regclass(?) AND conname = ?',
                ['stock_delegations', 'stock_delegations_no_self_merge'],
            );
        }

        throw new RuntimeException('Motor de base de datos no soportado para la protección de Stock.');
    }

    /** @param array<string, object|null>|object|null $guards */
    private function guardEntries(array|object|null $guards): array
    {
        if (is_array($guards)) {
            return array_values(array_filter($guards));
        }

        return $guards === null ? [] : [$guards];
    }

    private function isExpectedGuard(object $guard): bool
    {
        $driver = DB::getDriverName();
        if ($driver === 'pgsql') {
            return self::normaliseSql((string) ($guard->definition ?? ''))
                === self::normaliseSql('CHECK (merged_into_id IS NULL OR merged_into_id <> id)');
        }

        if ($driver === 'sqlite') {
            $event = ($guard->name ?? null) === 'stock_delegations_no_self_merge_insert' ? 'INSERT' : 'UPDATE';
            $updateOf = $event === 'UPDATE' ? ' OF merged_into_id' : '';
            $expected = 'CREATE TRIGGER stock_delegations_no_self_merge_'.strtolower($event)
                .' BEFORE '.$event.$updateOf.' ON stock_delegations '
                .'WHEN NEW.merged_into_id = NEW.id BEGIN '
                .'SELECT RAISE(ABORT, \'stock delegation cannot merge into itself\'); END';

            return self::normaliseSql((string) ($guard->definition ?? '')) === self::normaliseSql($expected);
        }

        $event = strtoupper((string) ($guard->event ?? ''));
        $expected = 'BEGIN IF NEW.merged_into_id = NEW.id THEN '
            .'SIGNAL SQLSTATE \'45000\' SET MESSAGE_TEXT = \'stock delegation cannot merge into itself\'; '
            .'END IF; END';

        return strtoupper((string) ($guard->timing ?? '')) === 'BEFORE'
            && in_array($event, ['INSERT', 'UPDATE'], true)
            && ($guard->table_name ?? null) === 'stock_delegations'
            && self::normaliseSql((string) ($guard->statement ?? '')) === self::normaliseSql($expected);
    }

    private static function normaliseSql(string $sql): string
    {
        return preg_replace('/[\s`"]+/', '', strtolower(trim($sql))) ?? '';
    }

    private function addSelfMergeGuard(array $state): void
    {
        $driver = DB::getDriverName();

        if ($driver === 'pgsql') {
            if ($state['guards'] === null) {
                DB::statement(
                    'ALTER TABLE stock_delegations ADD CONSTRAINT stock_delegations_no_self_merge '
                    .'CHECK (merged_into_id IS NULL OR merged_into_id <> id)',
                );
            }

            return;
        }

        if ($driver === 'sqlite') {
            if ($state['guards']['stock_delegations_no_self_merge_insert'] === null) {
                DB::unprepared(<<<'SQL'
                    CREATE TRIGGER stock_delegations_no_self_merge_insert
                    BEFORE INSERT ON stock_delegations
                    WHEN NEW.merged_into_id = NEW.id
                    BEGIN
                        SELECT RAISE(ABORT, 'stock delegation cannot merge into itself');
                    END
                    SQL);
            }
            if ($state['guards']['stock_delegations_no_self_merge_update'] === null) {
                DB::unprepared(<<<'SQL'
                    CREATE TRIGGER stock_delegations_no_self_merge_update
                    BEFORE UPDATE OF merged_into_id ON stock_delegations
                    WHEN NEW.merged_into_id = NEW.id
                    BEGIN
                        SELECT RAISE(ABORT, 'stock delegation cannot merge into itself');
                    END
                    SQL);
            }

            return;
        }

        if (in_array($driver, ['mysql', 'mariadb'], true)) {
            // MariaDB and MySQL reject CHECK constraints that reference the
            // AUTO_INCREMENT primary key. Triggers provide the same invariant
            // without depending on that unsupported expression.
            if ($state['guards']['stock_delegations_no_self_merge_insert'] === null) {
                DB::unprepared(<<<'SQL'
                    CREATE TRIGGER stock_delegations_no_self_merge_insert
                    BEFORE INSERT ON stock_delegations
                    FOR EACH ROW
                    BEGIN
                        IF NEW.merged_into_id = NEW.id THEN
                            SIGNAL SQLSTATE '45000'
                                SET MESSAGE_TEXT = 'stock delegation cannot merge into itself';
                        END IF;
                    END
                    SQL);
            }
            if ($state['guards']['stock_delegations_no_self_merge_update'] === null) {
                DB::unprepared(<<<'SQL'
                    CREATE TRIGGER stock_delegations_no_self_merge_update
                    BEFORE UPDATE ON stock_delegations
                    FOR EACH ROW
                    BEGIN
                        IF NEW.merged_into_id = NEW.id THEN
                            SIGNAL SQLSTATE '45000'
                                SET MESSAGE_TEXT = 'stock delegation cannot merge into itself';
                        END IF;
                    END
                    SQL);
            }

            return;
        }

        throw new RuntimeException('Motor de base de datos no soportado para la protección de Stock.');
    }

    private function dropSelfMergeGuard(): void
    {
        $driver = DB::getDriverName();

        if ($driver === 'sqlite') {
            DB::unprepared('DROP TRIGGER IF EXISTS stock_delegations_no_self_merge_insert');
            DB::unprepared('DROP TRIGGER IF EXISTS stock_delegations_no_self_merge_update');

            return;
        }

        if (in_array($driver, ['mysql', 'mariadb'], true)) {
            DB::unprepared('DROP TRIGGER IF EXISTS stock_delegations_no_self_merge_insert');
            DB::unprepared('DROP TRIGGER IF EXISTS stock_delegations_no_self_merge_update');
        } elseif ($driver === 'pgsql') {
            DB::statement('ALTER TABLE stock_delegations DROP CONSTRAINT stock_delegations_no_self_merge');
        }
    }
};
