<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('companies', function (Blueprint $table) {
            $table->id();
            $table->string('name', 150);
            $table->string('legal_name', 200);
            $table->string('slug', 170)->unique();
            $table->string('registration_number', 100)->unique();
            $table->string('email', 191)->unique();
            $table->string('phone', 40);
            $table->char('country', 2)->comment('ISO 3166-1 alpha-2');
            $table->string('city', 120);
            $table->string('address', 255);
            $table->string('logo_path')->nullable();
            $table->string('contact_person_name', 150);
            $table->string('contact_person_phone', 40)->nullable();
            $table->string('status', 20)->default('PENDING')->index();
            $table->timestamp('email_verified_at')->nullable();
            $table->timestamp('submitted_at')->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->timestamp('reviewed_at')->nullable();
            $table->unsignedBigInteger('reviewed_by')->nullable();
            $table->text('rejection_reason')->nullable();
            $table->timestamp('suspended_at')->nullable();
            $table->text('suspension_reason')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('companies');
    }
};
