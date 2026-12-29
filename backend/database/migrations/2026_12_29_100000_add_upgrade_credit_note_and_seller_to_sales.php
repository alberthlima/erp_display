<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sales', function (Blueprint $table) {
            $table->foreignId('seller_id')->nullable()->after('user_id')->constrained('users')->nullOnDelete();
            $table->foreignId('source_return_id')->nullable()->after('seller_id')->constrained('sale_returns')->nullOnDelete();
            $table->foreignId('warranty_claim_id')->nullable()->after('source_return_id')->constrained('warranty_claims')->nullOnDelete();
            $table->decimal('credit_note_amount', 12, 2)->default(0)->after('discount');
        });

        DB::statement('UPDATE sales SET seller_id = user_id WHERE seller_id IS NULL');

        Schema::table('sale_returns', function (Blueprint $table) {
            $table->foreignId('warranty_claim_id')->nullable()->after('inventory_exit_id')->constrained('warranty_claims')->nullOnDelete();
            $table->foreignId('consumed_by_sale_id')->nullable()->after('status')->constrained('sales')->nullOnDelete();
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("CREATE UNIQUE INDEX sales_source_return_active_unique ON sales (source_return_id) WHERE source_return_id IS NOT NULL AND status <> 'ANULADO' AND deleted_at IS NULL");
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('DROP INDEX IF EXISTS sales_source_return_active_unique');
        }

        Schema::table('sale_returns', function (Blueprint $table) {
            $table->dropConstrainedForeignId('consumed_by_sale_id');
            $table->dropConstrainedForeignId('warranty_claim_id');
        });

        Schema::table('sales', function (Blueprint $table) {
            $table->dropColumn('credit_note_amount');
            $table->dropConstrainedForeignId('warranty_claim_id');
            $table->dropConstrainedForeignId('source_return_id');
            $table->dropConstrainedForeignId('seller_id');
        });
    }
};
