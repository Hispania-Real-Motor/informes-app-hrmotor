<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('campaign_lead_attributions')
            && ! Schema::hasColumn('campaign_lead_attributions', 'account_id')) {
            Schema::table('campaign_lead_attributions', function (Blueprint $table): void {
                $table->string('account_id')->nullable()->after('platform');
                $table->index(['platform', 'account_id', 'campaign_id'], 'campaign_lead_attr_platform_account_campaign_idx');
            });
        }

        if (Schema::hasTable('campaign_operational_attributions')
            && ! Schema::hasColumn('campaign_operational_attributions', 'account_id')) {
            Schema::table('campaign_operational_attributions', function (Blueprint $table): void {
                $table->string('account_id')->nullable()->after('platform');
                $table->index(['platform', 'account_id', 'campaign_id'], 'campaign_operational_platform_account_campaign_idx');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('campaign_operational_attributions')
            && Schema::hasColumn('campaign_operational_attributions', 'account_id')) {
            Schema::table('campaign_operational_attributions', function (Blueprint $table): void {
                $table->dropIndex('campaign_operational_platform_account_campaign_idx');
                $table->dropColumn('account_id');
            });
        }

        if (Schema::hasTable('campaign_lead_attributions')
            && Schema::hasColumn('campaign_lead_attributions', 'account_id')) {
            Schema::table('campaign_lead_attributions', function (Blueprint $table): void {
                $table->dropIndex('campaign_lead_attr_platform_account_campaign_idx');
                $table->dropColumn('account_id');
            });
        }
    }
};
