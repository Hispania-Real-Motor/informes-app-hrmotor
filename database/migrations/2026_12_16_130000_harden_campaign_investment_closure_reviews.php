<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('campaign_investment_closure_reviews', function (Blueprint $table): void {
            $table->unsignedInteger('base_version')->default(0)->after('version');
            $table->unsignedInteger('base_snapshot_version')->default(0)->after('base_version');
            // Existing reviews predate the evidence contract and must not be
            // reclassified as provider-certified by the migration.
            $table->string('source_type', 32)->default('manual_adjustment')->after('source_cutoff_at');
            $table->json('source_run_ids')->nullable()->after('source_type');
            $table->string('authorization_reference', 255)->nullable()->after('source_run_ids');
        });

        // The original composite unique index is also the only child index
        // MariaDB/MySQL can use for the review_id foreign key. Add a narrow
        // replacement first so the identity index can be replaced safely.
        Schema::table('campaign_investment_closure_review_rows', function (Blueprint $table): void {
            $table->index('review_id', 'campaign_closure_review_review_idx');
        });

        Schema::table('campaign_investment_closure_review_rows', function (Blueprint $table): void {
            $table->dropUnique('campaign_closure_review_identity_unique');
            $table->unique(
                ['review_id', 'platform', 'account_id', 'campaign_id'],
                'campaign_closure_review_canonical_identity_unique',
            );
        });
    }

    public function down(): void
    {
        Schema::table('campaign_investment_closure_review_rows', function (Blueprint $table): void {
            $table->dropUnique('campaign_closure_review_canonical_identity_unique');
            $table->unique(
                ['review_id', 'platform', 'account_id', 'campaign_id', 'campaign_name'],
                'campaign_closure_review_identity_unique',
            );
        });

        Schema::table('campaign_investment_closure_review_rows', function (Blueprint $table): void {
            $table->dropIndex('campaign_closure_review_review_idx');
        });

        Schema::table('campaign_investment_closure_reviews', function (Blueprint $table): void {
            $table->dropColumn(['base_version', 'base_snapshot_version', 'source_type', 'source_run_ids', 'authorization_reference']);
        });
    }
};
