<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('store_manager_commission_roster_members')) {
            return;
        }

        Schema::table('store_manager_commission_roster_members', function (Blueprint $table): void {
            $table->dropUnique('store_mgr_roster_member_period_uq');
            $table->unique(
                ['month', 'delegation_key', 'salesforce_user_id', 'coverage_from', 'source'],
                'store_mgr_roster_member_period_source_uq',
            );
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('store_manager_commission_roster_members')) {
            return;
        }

        Schema::table('store_manager_commission_roster_members', function (Blueprint $table): void {
            $table->dropUnique('store_mgr_roster_member_period_source_uq');
            $table->unique(
                ['month', 'delegation_key', 'salesforce_user_id', 'coverage_from'],
                'store_mgr_roster_member_period_uq',
            );
        });
    }
};
