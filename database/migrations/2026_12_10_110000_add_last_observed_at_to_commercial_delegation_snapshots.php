<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('commercial_delegation_snapshots')) {
            return;
        }

        if (! Schema::hasColumn('commercial_delegation_snapshots', 'last_observed_at')) {
            Schema::table('commercial_delegation_snapshots', function (Blueprint $table): void {
                // DATETIME is stored as a UTC civil value by the synchronizer. It
                // records the last real observation without closing an open row.
                $table->dateTime('last_observed_at')->nullable()->after('observed_until');
            });
        }

        if (! Schema::hasIndex('commercial_delegation_snapshots', 'commercial_delegation_last_observed_idx')) {
            Schema::table('commercial_delegation_snapshots', function (Blueprint $table): void {
                $table->index(
                    ['salesforce_user_id', 'last_observed_at'],
                    'commercial_delegation_last_observed_idx',
                );
            });
        }
    }

    public function down(): void
    {
        if (! Schema::hasTable('commercial_delegation_snapshots')
            || ! Schema::hasColumn('commercial_delegation_snapshots', 'last_observed_at')) {
            return;
        }

        if (Schema::hasIndex('commercial_delegation_snapshots', 'commercial_delegation_last_observed_idx')) {
            Schema::table('commercial_delegation_snapshots', function (Blueprint $table): void {
                $table->dropIndex('commercial_delegation_last_observed_idx');
            });
        }

        if (Schema::hasColumn('commercial_delegation_snapshots', 'last_observed_at')) {
            Schema::table('commercial_delegation_snapshots', function (Blueprint $table): void {
                $table->dropColumn('last_observed_at');
            });
        }
    }
};
