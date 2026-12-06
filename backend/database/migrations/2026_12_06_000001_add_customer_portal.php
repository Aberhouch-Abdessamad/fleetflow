<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // A user with a customer_id is a customer portal user: they can only
        // see and create orders for that customer, never company data.
        Schema::table('users', function (Blueprint $table) {
            $table->foreignId('customer_id')->nullable()->after('company_id')->constrained()->nullOnDelete();
        });

        // Orders placed through the portal are recorded as such.
        Schema::table('orders', function (Blueprint $table) {
            $table->string('source', 20)->default('STAFF')->after('priority');
        });
    }

    public function down(): void
    {
        Schema::table('orders', fn (Blueprint $t) => $t->dropColumn('source'));
        Schema::table('users', function (Blueprint $table) {
            $table->dropConstrainedForeignId('customer_id');
        });
    }
};
