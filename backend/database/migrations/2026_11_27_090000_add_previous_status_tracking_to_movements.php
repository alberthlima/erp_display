<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Guarda el estado previo de cada unidad al moverla, para poder restaurarlo
     * correctamente al anular una salida o cancelar un traspaso. Tambien amplia
     * los estados posibles de una linea de traspaso (borrador / cancelado).
     */
    public function up(): void
    {
        Schema::table('transfer_units', function (Blueprint $table) {
            $table->string('previous_status', 30)->nullable()->after('inventory_unit_id');
        });

        Schema::table('inventory_exit_units', function (Blueprint $table) {
            $table->string('previous_status', 30)->nullable()->after('inventory_unit_id');
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE transfer_units DROP CONSTRAINT IF EXISTS transfer_units_status_check;');
            DB::statement('ALTER TABLE transfer_units ALTER COLUMN status TYPE VARCHAR(30);');
            DB::statement("ALTER TABLE transfer_units ADD CONSTRAINT transfer_units_status_check CHECK (status IN ('BORRADOR', 'EN_TRANSITO', 'RECIBIDO', 'RECHAZADO', 'CANCELADO'));");
        } elseif (DB::getDriverName() === 'sqlite') {
            Schema::table('transfer_units', function (Blueprint $table) {
                $table->string('status', 30)->default('BORRADOR')->change();
            });
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE transfer_units DROP CONSTRAINT IF EXISTS transfer_units_status_check;');
            DB::statement('ALTER TABLE transfer_units ALTER COLUMN status TYPE VARCHAR(30);');
            DB::statement("ALTER TABLE transfer_units ADD CONSTRAINT transfer_units_status_check CHECK (status IN ('EN_TRANSITO', 'RECIBIDO', 'RECHAZADO'));");
        } elseif (DB::getDriverName() === 'sqlite') {
            Schema::table('transfer_units', function (Blueprint $table) {
                $table->enum('status', ['EN_TRANSITO', 'RECIBIDO', 'RECHAZADO'])->default('EN_TRANSITO')->change();
            });
        }

        Schema::table('inventory_exit_units', function (Blueprint $table) {
            $table->dropColumn('previous_status');
        });

        Schema::table('transfer_units', function (Blueprint $table) {
            $table->dropColumn('previous_status');
        });
    }
};
