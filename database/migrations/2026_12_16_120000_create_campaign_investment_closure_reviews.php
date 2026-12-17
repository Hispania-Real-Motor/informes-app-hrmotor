<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('campaign_investment_closure_reviews', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('closure_id')->constrained('campaign_investment_closures')->restrictOnDelete();
            $table->unsignedInteger('version');
            $table->string('status')->default('prepared')->index();
            $table->text('reason');
            $table->timestamp('source_cutoff_at');
            $table->string('rule_version');
            $table->foreignId('prepared_by')->nullable()->constrained('report_users')->nullOnDelete();
            $table->timestamp('prepared_at')->nullable();
            $table->foreignId('approved_by')->nullable()->constrained('report_users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->timestamps();
            $table->unique(['closure_id', 'version']);
        });

        Schema::create('campaign_investment_closure_review_rows', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('review_id')->constrained('campaign_investment_closure_reviews')->restrictOnDelete();
            $table->string('platform');
            // Keep the composite identity index below within MariaDB/MySQL's
            // utf8mb4 index limit while retaining the provider identifiers.
            $table->string('account_id', 128);
            $table->string('campaign_id', 191);
            $table->string('campaign_name', 191);
            $table->json('economic_row');
            $table->json('previous_row')->nullable();
            $table->timestamps();
            $table->unique(['review_id', 'platform', 'account_id', 'campaign_id', 'campaign_name'], 'campaign_closure_review_identity_unique');
            $table->index(['platform', 'account_id'], 'campaign_closure_review_account_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('campaign_investment_closure_review_rows');
        Schema::dropIfExists('campaign_investment_closure_reviews');
    }
};
