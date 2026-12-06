<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('vehicles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('branch_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('vehicle_category_id')->constrained()->restrictOnDelete();
            $table->string('registration_number', 30);
            $table->string('name', 120);
            $table->string('brand', 80);
            $table->string('model', 80);
            $table->unsignedSmallInteger('manufacturing_year');
            // VIN is globally unique (it identifies a physical vehicle); NULL allowed.
            $table->string('vin', 17)->nullable()->unique();
            $table->string('fuel_type', 20);
            $table->decimal('capacity_kg', 10, 2)->default(0);
            $table->decimal('capacity_volume_m3', 8, 2)->nullable();
            $table->unsignedInteger('current_mileage')->default(0);
            $table->date('purchase_date')->nullable();
            $table->string('status', 20)->default('INACTIVE');
            $table->text('notes')->nullable();
            $table->timestamp('activated_at')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['company_id', 'registration_number']);
            $table->index(['company_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('vehicles');
    }
};
