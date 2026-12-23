<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('commercial_commission_adjustments')
            || Schema::hasColumn('commercial_commission_adjustments', 'idempotency_key')) {
            return;
        }

        Schema::table('commercial_commission_adjustments', function (Blueprint $table): void {
            $table->string('idempotency_key', 64)->nullable()->unique('commercial_adjustment_idempotency_unique')->after('operation_id');
        });
    }

    public function down(): void
    {
        // Adjustment rows are audit evidence. Keep the idempotency guard during
        // rollback; a forward migration is required for any schema change.
    }
};
