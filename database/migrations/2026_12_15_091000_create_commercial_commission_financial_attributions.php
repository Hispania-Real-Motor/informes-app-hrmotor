<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('commercial_commission_financial_attributions')) {
            Schema::create('commercial_commission_financial_attributions', function (Blueprint $table): void {
                $table->id();
                $table->string('portfolio_key', 100);
                $table->string('segment', 16);
                $table->string('original_responsible_key', 64)->nullable();
                $table->string('original_responsible_label', 160)->nullable();
                $table->string('effective_responsible_key', 64);
                $table->string('effective_responsible_label', 160);
                $table->string('effective_responsible_email', 320)->nullable();
                $table->date('effective_from');
                // Exclusive end date. A null value means open-ended.
                $table->date('effective_until')->nullable();
                $table->string('reason', 500);
                $table->foreignId('created_by')->nullable()->constrained('report_users')->nullOnDelete();
                $table->foreignId('updated_by')->nullable()->constrained('report_users')->nullOnDelete();
                $table->timestamps();

                $table->unique(
                    ['portfolio_key', 'segment', 'effective_from'],
                    'commission_fin_attr_portfolio_segment_from_unique',
                );
                $table->index(
                    ['portfolio_key', 'segment', 'effective_until'],
                    'commission_fin_attr_active_lookup_idx',
                );
            });
        }

        $now = now();
        DB::table('commercial_commission_financial_attributions')->insertOrIgnore([
            [
                'portfolio_key' => 'vn_financiado',
                'segment' => 'vn',
                'original_responsible_key' => null,
                'original_responsible_label' => null,
                'effective_responsible_key' => 'denisse_aguirre',
                'effective_responsible_label' => 'Denisse Aguirre',
                'effective_responsible_email' => 'denisse.aguirre@hrmotor.com',
                'effective_from' => '2026-12-01',
                'effective_until' => null,
                'reason' => 'Asignacion inicial de operaciones VN financiadas desde diciembre de 2026.',
                'created_by' => null,
                'updated_by' => null,
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'portfolio_key' => 'zona_cristina',
                'segment' => 'vo',
                'original_responsible_key' => 'zona_cristina',
                'original_responsible_label' => 'Cristina',
                'effective_responsible_key' => 'denisse_aguirre',
                'effective_responsible_label' => 'Denisse Aguirre',
                'effective_responsible_email' => 'denisse.aguirre@hrmotor.com',
                'effective_from' => '2026-12-01',
                'effective_until' => null,
                'reason' => 'Sustitucion temporal de la cartera VO de Zona Cristina desde diciembre de 2026.',
                'created_by' => null,
                'updated_by' => null,
                'created_at' => $now,
                'updated_at' => $now,
            ],
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('commercial_commission_financial_attributions');
    }
};
