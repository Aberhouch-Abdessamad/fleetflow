<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('inspection_templates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('name', 120);
            $table->string('type', 20); // PRE_TRIP, POST_TRIP, ROUTINE
            $table->foreignId('vehicle_category_id')->nullable()->constrained()->nullOnDelete();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->index(['company_id', 'type', 'is_active']);
        });

        Schema::create('inspection_template_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('inspection_template_id')->constrained()->cascadeOnDelete();
            $table->string('label', 150);
            $table->string('description', 500)->nullable();
            $table->boolean('is_critical')->default(false);
            $table->boolean('requires_photo_on_fail')->default(false);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('inspections', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('reference', 30);
            $table->foreignId('inspection_template_id')->nullable()->constrained()->nullOnDelete();
            $table->string('type', 20);
            $table->foreignId('vehicle_id')->constrained()->cascadeOnDelete();
            $table->foreignId('driver_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('trip_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('performed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->unsignedInteger('odometer')->nullable();
            // PASSED, NEEDS_REVIEW (non-critical failures), FAILED (critical failure), REVIEWED
            $table->string('status', 20);
            $table->text('notes')->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->text('review_notes')->nullable();
            $table->timestamps();
            $table->unique(['company_id', 'reference']);
            $table->index(['vehicle_id', 'created_at']);
        });

        Schema::create('inspection_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('inspection_id')->constrained()->cascadeOnDelete();
            $table->foreignId('inspection_template_item_id')->nullable()->constrained()->nullOnDelete();
            $table->string('label', 150);
            $table->boolean('is_critical')->default(false);
            $table->string('result', 20); // PASS, FAIL, NOT_APPLICABLE
            $table->string('comment', 1000)->nullable();
            $table->timestamps();
        });

        Schema::table('trips', function (Blueprint $table) {
            $table->foreignId('pre_trip_inspection_id')->nullable()->after('arrival_mileage')->constrained('inspections')->nullOnDelete();
            $table->foreignId('post_trip_inspection_id')->nullable()->after('pre_trip_inspection_id')->constrained('inspections')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('trips', function (Blueprint $table) {
            $table->dropConstrainedForeignId('post_trip_inspection_id');
            $table->dropConstrainedForeignId('pre_trip_inspection_id');
        });
        Schema::dropIfExists('inspection_items');
        Schema::dropIfExists('inspections');
        Schema::dropIfExists('inspection_template_items');
        Schema::dropIfExists('inspection_templates');
    }
};
