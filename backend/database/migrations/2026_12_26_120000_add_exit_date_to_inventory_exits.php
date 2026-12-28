<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('inventory_exits', function (Blueprint $table) {
            $table->date('exit_date')->nullable()->after('type');
        });

        DB::statement('UPDATE inventory_exits SET exit_date = DATE(created_at) WHERE exit_date IS NULL');
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('inventory_exits', function (Blueprint $table) {
            $table->dropColumn('exit_date');
        });
    }
};
