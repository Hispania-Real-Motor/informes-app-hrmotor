<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('commercial_commission_adjustments')) {
            return;
        }

        Schema::table('commercial_commission_adjustments', function (Blueprint $table): void {
            if (! Schema::hasColumn('commercial_commission_adjustments', 'authorized_by')) {
                $table->foreignId('authorized_by')->nullable()->constrained('report_users')->nullOnDelete()->after('created_by');
            }
            if (! Schema::hasColumn('commercial_commission_adjustments', 'authorized_at')) {
                $table->timestamp('authorized_at')->nullable()->after('authorized_by');
            }
            if (! Schema::hasColumn('commercial_commission_adjustments', 'authorization_reason')) {
                $table->text('authorization_reason')->nullable()->after('authorized_at');
            }
            if (! Schema::hasColumn('commercial_commission_adjustments', 'authorization_reference')) {
                $table->string('authorization_reference')->nullable()->after('authorization_reason');
            }
            if (! Schema::hasColumn('commercial_commission_adjustments', 'applied_by')) {
                $table->foreignId('applied_by')->nullable()->constrained('report_users')->nullOnDelete()->after('applied_at');
            }
            if (! Schema::hasColumn('commercial_commission_adjustments', 'application_reference')) {
                $table->string('application_reference')->nullable()->after('applied_by');
            }
        });
    }

    public function down(): void
    {
        // Adjustment workflow evidence is retained during rollback. A forward
        // migration is required before any audit columns can be removed.
    }
};
