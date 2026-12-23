<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class FinancialCommissionAttributionMigrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_financial_attribution_migration_is_idempotent_and_seeds_the_two_initial_portfolios(): void
    {
        $this->assertTrue(Schema::hasTable('commercial_commission_financial_attributions'));
        $this->assertTrue(Schema::hasColumn('salesforce_opportunities', 'financial_vehicle_segment'));
        $this->assertTrue(Schema::hasColumn('salesforce_opportunities', 'financial_financing_status'));
        $this->assertSame(
            2,
            DB::table('commercial_commission_financial_attributions')->count(),
        );

        $attributionMigration = require database_path('migrations/2026_12_15_091000_create_commercial_commission_financial_attributions.php');
        $classificationMigration = require database_path('migrations/2026_12_15_090000_add_financial_vehicle_classification_to_salesforce_opportunities.php');
        $classificationMigration->up();
        $attributionMigration->up();

        $this->assertSame(
            2,
            DB::table('commercial_commission_financial_attributions')->count(),
        );
        $this->assertDatabaseHas('commercial_commission_financial_attributions', [
            'portfolio_key' => 'vn_financiado',
            'segment' => 'vn',
            'effective_from' => '2026-12-01',
            'effective_until' => null,
        ]);
        $this->assertDatabaseHas('commercial_commission_financial_attributions', [
            'portfolio_key' => 'zona_cristina',
            'segment' => 'vo',
            'effective_from' => '2026-12-01',
            'effective_until' => null,
        ]);
    }

    public function test_rollback_removes_only_the_financial_feature_artifacts_and_restores_them(): void
    {
        $attributionMigration = require database_path('migrations/2026_12_15_091000_create_commercial_commission_financial_attributions.php');
        $classificationMigration = require database_path('migrations/2026_12_15_090000_add_financial_vehicle_classification_to_salesforce_opportunities.php');

        try {
            $attributionMigration->down();
            $classificationMigration->down();

            $this->assertFalse(Schema::hasTable('commercial_commission_financial_attributions'));
            $this->assertFalse(Schema::hasColumn('salesforce_opportunities', 'financial_vehicle_segment'));
            $this->assertFalse(Schema::hasColumn('salesforce_opportunities', 'financial_financing_status'));
            $this->assertTrue(Schema::hasTable('salesforce_opportunities'));
            $this->assertTrue(Schema::hasTable('commercial_commission_closures'));
            $this->assertTrue(Schema::hasTable('commercial_commission_snapshots'));
        } finally {
            $classificationMigration->up();
            $attributionMigration->up();
        }

        $this->assertTrue(Schema::hasTable('commercial_commission_financial_attributions'));
        $this->assertTrue(Schema::hasColumn('salesforce_opportunities', 'financial_vehicle_segment'));
        $this->assertTrue(Schema::hasColumn('salesforce_opportunities', 'financial_financing_status'));
    }
}
