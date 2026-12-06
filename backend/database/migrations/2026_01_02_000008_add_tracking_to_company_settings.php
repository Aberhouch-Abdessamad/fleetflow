<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('company_settings', function (Blueprint $table) {
            // GPS rules: speed limit, signal-loss / unexpected-stop thresholds, demo mode.
            $table->json('tracking')->nullable()->after('maintenance_rules');
        });
    }

    public function down(): void
    {
        Schema::table('company_settings', fn (Blueprint $t) => $t->dropColumn('tracking'));
    }
};
