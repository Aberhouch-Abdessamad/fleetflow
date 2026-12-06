<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('company_settings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('timezone', 64)->default('UTC');
            $table->char('currency', 3)->default('USD');
            $table->string('distance_unit', 5)->default('km');
            $table->json('working_hours');
            $table->json('fuel_types');
            $table->json('notification_preferences');
            $table->json('maintenance_rules');
            $table->json('document_reminder_days');
            $table->boolean('block_assignment_on_expired_documents')->default(true);
            $table->boolean('require_pre_trip_inspection')->default(true);
            $table->boolean('allow_order_split')->default(false);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('company_settings');
    }
};
