<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        // 1. Tabla de Historial Unificado de Movimientos de Inventario
        Schema::create('stock_movements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('inventory_unit_id')->constrained('inventory_units')->cascadeOnDelete();
            
            // Tipo de evento auditado
            $table->string('movement_type', 50); // INGRESO_LOTE, TESTEO_INICIAL, APROBACION_CALIDAD, RECHAZO_CALIDAD, TRASPASO_DESPACHO, TRASPASO_RECEPCION, TRASPASO_CANCELADO, VENTA, BAJA_TECNICA, USO_DONANTE, CAMBIO_GARANTIA, USO_INTERNO, SALIDA_ANULADA, CAMBIO_ESTADO
            
            // Ubicaciones de origen y destino
            $table->foreignId('from_branch_id')->nullable()->constrained('branches')->nullOnDelete();
            $table->foreignId('to_branch_id')->nullable()->constrained('branches')->nullOnDelete();
            
            // Estados anterior y nuevo
            $table->string('from_status', 50)->nullable();
            $table->string('to_status', 50);
            
            // Trazabilidad de usuario
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            
            // Referencia polimórfica opcional (Transfer, InventoryExit, InventoryBatch)
            $table->nullableMorphs('reference');
            
            $table->text('notes')->nullable();
            $table->timestamps();
            
            $table->index(['inventory_unit_id', 'created_at']);
            $table->index('movement_type');
        });

        // 2. Tabla de Historial de Cambios de Grado Cosmético / Reclasificación
        Schema::create('unit_grade_history', function (Blueprint $table) {
            $table->id();
            $table->foreignId('inventory_unit_id')->constrained('inventory_units')->cascadeOnDelete();
            
            $table->string('from_grade', 10)->nullable();
            $table->string('to_grade', 10);
            $table->string('reason', 255)->nullable();
            
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            
            $table->index(['inventory_unit_id', 'created_at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('unit_grade_history');
        Schema::dropIfExists('stock_movements');
    }
};
