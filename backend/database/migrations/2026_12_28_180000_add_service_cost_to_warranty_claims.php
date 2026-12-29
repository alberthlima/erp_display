<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('warranty_claims', function (Blueprint $table) {
            $table->decimal('service_cost', 12, 2)->default(0)->after('resolution_notes');
            $table->string('currency', 10)->default('BOB')->after('service_cost');
            $table->string('payment_method', 30)->nullable()->after('currency');
            $table->string('payment_reference', 120)->nullable()->after('payment_method');
        });
    }

    public function down(): void
    {
        Schema::table('warranty_claims', function (Blueprint $table) {
            $table->dropColumn(['service_cost', 'currency', 'payment_method', 'payment_reference']);
        });
    }
};
