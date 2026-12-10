<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('commercial_delegation_snapshots')
            || Schema::hasColumn('commercial_delegation_snapshots', 'delegation_source_value')) {
            return;
        }

        Schema::table('commercial_delegation_snapshots', function (Blueprint $table): void {
            $table->string('delegation_source_value')->nullable()->after('delegation');
        });
    }

    public function down(): void
    {
        if (Schema::hasTable('commercial_delegation_snapshots')
            && Schema::hasColumn('commercial_delegation_snapshots', 'delegation_source_value')) {
            Schema::table('commercial_delegation_snapshots', function (Blueprint $table): void {
                $table->dropColumn('delegation_source_value');
            });
        }
    }
};
