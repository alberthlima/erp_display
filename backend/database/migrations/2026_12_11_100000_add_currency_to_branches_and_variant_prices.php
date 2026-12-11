<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('branches', function (Blueprint $table) {
            if (! Schema::hasColumn('branches', 'currency')) {
                $table->string('currency', 3)->default('BOB')->after('country');
            }
        });

        Schema::table('variant_prices', function (Blueprint $table) {
            if (! Schema::hasColumn('variant_prices', 'currency')) {
                $table->string('currency', 3)->default('BOB')->after('grade');
            }
        });

        Schema::table('variant_prices', function (Blueprint $table) {
            $table->dropUnique(['variant_id', 'grade']);
            $table->unique(['variant_id', 'grade', 'currency']);
        });

        // Si ya existen sucursales cargadas (entorno real/staging), asegurar sucursal Display Perú en Soles (PEN)
        if (DB::table('branches')->count() > 0 && ! DB::table('branches')->where('code', 'PER-1')->exists()) {
            DB::table('branches')->insert([
                'code' => 'PER-1',
                'name' => 'Display Perú',
                'type' => 'store',
                'is_active' => true,
                'allows_sales' => true,
                'is_public' => false,
                'city' => 'Lima',
                'country' => 'Perú',
                'currency' => 'PEN',
                'zone' => 'Perú',
                'address' => 'Sucursal Display Perú',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        Schema::table('variant_prices', function (Blueprint $table) {
            $table->dropUnique(['variant_id', 'grade', 'currency']);
            $table->unique(['variant_id', 'grade']);
        });

        Schema::table('variant_prices', function (Blueprint $table) {
            if (Schema::hasColumn('variant_prices', 'currency')) {
                $table->dropColumn('currency');
            }
        });

        Schema::table('branches', function (Blueprint $table) {
            if (Schema::hasColumn('branches', 'currency')) {
                $table->dropColumn('currency');
            }
        });
    }
};
