<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('campaign_operational_runs')
            && ! Schema::hasColumn('campaign_operational_runs', 'relationship_fingerprint_migrated_at')) {
            Schema::table('campaign_operational_runs', function (Blueprint $table): void {
                $table->timestamp('relationship_fingerprint_migrated_at')->nullable()->after('relationship_fingerprint_version');
            });
        }
    }

    public function down(): void
    {
        // Historical transition evidence is retained on rollback.
    }
};
