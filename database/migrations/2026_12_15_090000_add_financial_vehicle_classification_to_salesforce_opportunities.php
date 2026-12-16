<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('salesforce_opportunities', function (Blueprint $table): void {
            if (! Schema::hasColumn('salesforce_opportunities', 'financial_vehicle_segment')) {
                $table->string('financial_vehicle_segment', 16)
                    ->nullable()
                    ->index('sf_opps_financial_vehicle_segment_idx')
                    ->after('opportunity_record_type_formula');
            }

            if (! Schema::hasColumn('salesforce_opportunities', 'financial_financing_status')) {
                $table->string('financial_financing_status', 16)
                    ->nullable()
                    ->index('sf_opps_financial_financing_status_idx')
                    ->after('financial_vehicle_segment');
            }
        });
    }

    public function down(): void
    {
        Schema::table('salesforce_opportunities', function (Blueprint $table): void {
            foreach ([
                'sf_opps_financial_financing_status_idx',
                'sf_opps_financial_vehicle_segment_idx',
            ] as $index) {
                try {
                    $table->dropIndex($index);
                } catch (Throwable) {
                }
            }

            foreach (['financial_financing_status', 'financial_vehicle_segment'] as $column) {
                if (Schema::hasColumn('salesforce_opportunities', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }
};
