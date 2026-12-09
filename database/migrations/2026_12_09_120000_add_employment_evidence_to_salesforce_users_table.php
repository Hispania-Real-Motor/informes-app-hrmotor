<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('salesforce_users', function (Blueprint $table): void {
            if (! Schema::hasColumn('salesforce_users', 'employment_date')) {
                $table->date('employment_date')->nullable()->after('created_date');
            }
            if (! Schema::hasColumn('salesforce_users', 'employment_date_field')) {
                $table->string('employment_date_field', 255)->nullable()->after('employment_date');
            }
            if (! Schema::hasColumn('salesforce_users', 'employment_date_source')) {
                $table->string('employment_date_source', 255)->nullable()->after('employment_date_field');
            }
            if (! Schema::hasColumn('salesforce_users', 'employment_date_synced_at')) {
                $table->dateTime('employment_date_synced_at')->nullable()->after('employment_date_source');
            }
            if (! Schema::hasColumn('salesforce_users', 'employment_date_evidence_status')) {
                $table->string('employment_date_evidence_status', 48)->nullable()->after('employment_date_synced_at');
            }
        });

        if (! $this->indexExists('salesforce_users', 'sf_users_employment_date_idx')) {
            Schema::table('salesforce_users', function (Blueprint $table): void {
                $table->index(['employment_date', 'salesforce_id'], 'sf_users_employment_date_idx');
            });
        }

        if (! $this->indexExists('salesforce_users', 'sf_users_employment_status_idx')) {
            Schema::table('salesforce_users', function (Blueprint $table): void {
                $table->index('employment_date_evidence_status', 'sf_users_employment_status_idx');
            });
        }
    }

    public function down(): void
    {
        if ($this->indexExists('salesforce_users', 'sf_users_employment_date_idx')) {
            Schema::table('salesforce_users', function (Blueprint $table): void {
                $table->dropIndex('sf_users_employment_date_idx');
            });
        }

        if ($this->indexExists('salesforce_users', 'sf_users_employment_status_idx')) {
            Schema::table('salesforce_users', function (Blueprint $table): void {
                $table->dropIndex('sf_users_employment_status_idx');
            });
        }

        Schema::table('salesforce_users', function (Blueprint $table): void {
            foreach ([
                'employment_date_synced_at',
                'employment_date_source',
                'employment_date_field',
                'employment_date',
                'employment_date_evidence_status',
            ] as $column) {
                if (Schema::hasColumn('salesforce_users', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }

    private function indexExists(string $table, string $index): bool
    {
        return collect(Schema::getIndexes($table))->contains(
            fn (array $definition): bool => ($definition['name'] ?? null) === $index,
        );
    }
};
