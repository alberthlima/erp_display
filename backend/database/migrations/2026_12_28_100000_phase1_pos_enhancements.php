<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->foreignId('branch_id')
                ->nullable()
                ->after('state')
                ->constrained('branches')
                ->nullOnDelete();
        });

        Schema::table('sales', function (Blueprint $table) {
            $table->date('sale_date')->nullable()->after('user_id');
            $table->json('payment_breakdown')->nullable()->after('payment_reference');
        });

        DB::statement('UPDATE sales SET sale_date = DATE(created_at) WHERE sale_date IS NULL');

        Schema::table('sale_items', function (Blueprint $table) {
            $table->integer('battery_warranty_months')->nullable()->after('warranty_months');
            $table->date('warranty_expires_at')->nullable()->after('battery_warranty_months');
        });
    }

    public function down(): void
    {
        Schema::table('sale_items', function (Blueprint $table) {
            $table->dropColumn(['battery_warranty_months', 'warranty_expires_at']);
        });

        Schema::table('sales', function (Blueprint $table) {
            $table->dropColumn(['sale_date', 'payment_breakdown']);
        });

        Schema::table('users', function (Blueprint $table) {
            $table->dropConstrainedForeignId('branch_id');
        });
    }
};
