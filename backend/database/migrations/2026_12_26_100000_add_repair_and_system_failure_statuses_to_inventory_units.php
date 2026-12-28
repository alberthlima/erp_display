<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE inventory_units DROP CONSTRAINT IF EXISTS inventory_units_status_check');
            DB::statement(<<<'SQL'
                ALTER TABLE inventory_units
                ADD CONSTRAINT inventory_units_status_check
                CHECK (status::text = ANY (ARRAY[
                    'DISPONIBLE',
                    'DISPONIBLE_CON_DETALLE',
                    'EN_ESPERA_REPUESTO',
                    'EN_TESTEO',
                    'EN_REPARACION',
                    'FALLA_SISTEMA',
                    'PARA_REPUESTO',
                    'USADO_POR_GARANTIA',
                    'SIN_SOLUCION',
                    'EN_TRANSITO',
                    'VENDIDO',
                    'USO_INTERNO'
                ]::text[]))
            SQL);
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE inventory_units DROP CONSTRAINT IF EXISTS inventory_units_status_check');
            DB::statement(<<<'SQL'
                ALTER TABLE inventory_units
                ADD CONSTRAINT inventory_units_status_check
                CHECK (status::text = ANY (ARRAY[
                    'DISPONIBLE',
                    'DISPONIBLE_CON_DETALLE',
                    'EN_ESPERA_REPUESTO',
                    'EN_TESTEO',
                    'PARA_REPUESTO',
                    'USADO_POR_GARANTIA',
                    'SIN_SOLUCION',
                    'EN_TRANSITO',
                    'VENDIDO',
                    'USO_INTERNO'
                ]::text[]))
            SQL);
        }
    }
};
