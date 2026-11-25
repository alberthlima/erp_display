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
        // 1. Cabecera de Salidas Físicas (Ventas, Bajas Técnicas, Donantes, Garantías, Uso Interno)
        Schema::create('inventory_exits', function (Blueprint $table) {
            $table->id();
            $table->string('code', 50)->unique(); // Ej: SAL-2026-0001
            $table->foreignId('branch_id')->constrained('branches')->restrictOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->enum('type', ['VENTA', 'BAJA_TECNICA', 'USO_DONANTE', 'CAMBIO_GARANTIA', 'USO_INTERNO'])->default('VENTA');
            $table->string('client_name', 150)->nullable();
            $table->string('client_document', 50)->nullable(); // CI o NIT
            $table->string('client_phone', 50)->nullable();
            $table->decimal('total_amount', 12, 2)->default(0);
            $table->enum('status', ['COMPLETADO', 'ANULADO'])->default('COMPLETADO');
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        // 2. Detalle de Unidades Serializadas Egresadas
        Schema::create('inventory_exit_units', function (Blueprint $table) {
            $table->id();
            $table->foreignId('exit_id')->constrained('inventory_exits')->cascadeOnDelete();
            $table->foreignId('inventory_unit_id')->constrained('inventory_units')->restrictOnDelete();
            $table->decimal('sale_price', 10, 2)->nullable();
            $table->integer('warranty_months')->nullable();
            $table->string('notes', 255)->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('inventory_exit_units');
        Schema::dropIfExists('inventory_exits');
    }
};
