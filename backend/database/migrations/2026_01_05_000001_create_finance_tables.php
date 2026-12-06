<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('vehicles', function (Blueprint $table) {
            $table->decimal('tank_capacity_l', 8, 2)->nullable()->after('fuel_type');
        });

        Schema::create('expense_categories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('name', 80);
            // System categories (FUEL, MAINTENANCE) are used by automated workflows.
            $table->string('code', 30)->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->unique(['company_id', 'name']);
            $table->unique(['company_id', 'code']);
        });

        Schema::create('fuel_records', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('reference', 30);
            $table->foreignId('vehicle_id')->constrained()->restrictOnDelete();
            $table->foreignId('driver_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('trip_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('submitted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('fuel_type', 20);
            $table->decimal('quantity_l', 10, 2);
            $table->decimal('unit_price', 10, 3);
            $table->decimal('total_cost', 12, 2);
            $table->char('currency', 3);
            $table->unsignedInteger('odometer');
            $table->boolean('full_tank')->default(true);
            $table->string('station', 150)->nullable();
            $table->string('payment_method', 20);
            $table->timestamp('filled_at');
            $table->text('notes')->nullable();
            // Litres per 100 km since the previous full-tank fill (null when not computable).
            $table->decimal('consumption_l_100km', 8, 2)->nullable();
            $table->json('anomalies')->nullable();
            $table->string('status', 20)->default('PENDING'); // PENDING, APPROVED, REJECTED
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->text('review_notes')->nullable();
            $table->timestamps();
            $table->unique(['company_id', 'reference']);
            $table->index(['company_id', 'status']);
            $table->index(['vehicle_id', 'filled_at']);
        });

        Schema::create('expenses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('reference', 30);
            $table->foreignId('expense_category_id')->constrained()->restrictOnDelete();
            $table->foreignId('vehicle_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('driver_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('trip_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('fuel_record_id')->nullable()->unique()->constrained()->restrictOnDelete();
            $table->foreignId('maintenance_record_id')->nullable()->constrained()->restrictOnDelete();
            $table->decimal('amount', 12, 2);
            $table->char('currency', 3);
            $table->date('expense_date');
            $table->string('description', 500);
            $table->string('vendor', 150)->nullable();
            $table->string('invoice_number', 60)->nullable();
            $table->string('payment_method', 20)->nullable();
            // PENDING, APPROVED, REJECTED, PAID, VOIDED
            $table->string('status', 20)->default('PENDING');
            $table->foreignId('submitted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->text('rejection_reason')->nullable();
            $table->foreignId('paid_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('paid_at')->nullable();
            $table->string('payment_reference', 100)->nullable();
            // Corrections never edit an approved expense: the original is voided
            // and a new expense references it.
            $table->foreignId('correction_of_id')->nullable()->constrained('expenses')->restrictOnDelete();
            $table->foreignId('voided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('voided_at')->nullable();
            $table->text('void_reason')->nullable();
            $table->timestamps();
            $table->unique(['company_id', 'reference']);
            $table->index(['company_id', 'status']);
            $table->index(['company_id', 'expense_date']);
        });

        Schema::create('expense_status_histories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('expense_id')->constrained()->cascadeOnDelete();
            $table->string('from_status', 20)->nullable();
            $table->string('to_status', 20);
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->text('notes')->nullable();
            $table->timestamp('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('expense_status_histories');
        Schema::dropIfExists('expenses');
        Schema::dropIfExists('fuel_records');
        Schema::dropIfExists('expense_categories');
        Schema::table('vehicles', fn (Blueprint $t) => $t->dropColumn('tank_capacity_l'));
    }
};
