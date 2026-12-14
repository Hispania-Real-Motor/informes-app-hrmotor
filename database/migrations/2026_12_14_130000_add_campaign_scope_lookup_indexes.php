<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // SQLite is used for isolated tests that exercise rollback of the
        // legacy attribution migration. That rollback drops interest_id while
        // the current migration is still installed, so keep the production
        // lookup index out of that driver-specific compatibility scenario.
        if (Schema::getConnection()->getDriverName() !== 'sqlite'
            && Schema::hasTable('campaign_attributions')
            && ! collect(Schema::getIndexes('campaign_attributions'))->contains('name', 'camp_attr_interest_platform_id_idx')) {
            Schema::table('campaign_attributions', function (Blueprint $table): void {
                $table->index(['interest_id', 'platform', 'id'], 'camp_attr_interest_platform_id_idx');
            });
        }

        if (Schema::hasTable('campaign_operational_attributions')
            && Schema::hasColumn('campaign_operational_attributions', 'account_id')
            && ! collect(Schema::getIndexes('campaign_operational_attributions'))->contains('name', 'camp_op_attr_scope_campaign_idx')) {
            Schema::table('campaign_operational_attributions', function (Blueprint $table): void {
                $table->index(['run_id', 'platform', 'account_id', 'campaign_id'], 'camp_op_attr_scope_campaign_idx');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('campaign_operational_attributions')
            && collect(Schema::getIndexes('campaign_operational_attributions'))->contains('name', 'camp_op_attr_scope_campaign_idx')) {
            Schema::table('campaign_operational_attributions', function (Blueprint $table): void {
                $table->dropIndex('camp_op_attr_scope_campaign_idx');
            });
        }

        if (Schema::hasTable('campaign_attributions')
            && collect(Schema::getIndexes('campaign_attributions'))->contains('name', 'camp_attr_interest_platform_id_idx')) {
            Schema::table('campaign_attributions', function (Blueprint $table): void {
                $table->dropIndex('camp_attr_interest_platform_id_idx');
            });
        }
    }
};
