<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('campaign_operational_runs') && ! Schema::hasColumn('campaign_operational_runs', 'relationship_fingerprint_version')) {
            Schema::table('campaign_operational_runs', function (Blueprint $table): void {
                $table->unsignedTinyInteger('relationship_fingerprint_version')->default(1)->after('relationship_fingerprint');
            });
        }
        if (Schema::hasTable('salesforce_interest_operational_rows')) {
            Schema::table('salesforce_interest_operational_rows', function (Blueprint $table): void {
                $table->index(['run_id', 'inverse_opportunity_salesforce_id'], 'sf_iop_rows_run_inverse_idx');
            });
        }
    }

    public function down(): void
    {
        // Historical lineage metadata is retained on rollback.
    }
};
