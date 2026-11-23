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
        Schema::create('inventory_units', function (Blueprint $table) {
            $table->id();

            // Relaciones Maestras
            $table->foreignId('product_id')->constrained('products')->restrictOnDelete();
            $table->foreignId('variant_id')->nullable()->constrained('product_variants')->nullOnDelete();
            $table->foreignId('branch_id')->constrained('branches')->restrictOnDelete(); // Almacén o Tienda física

            // Identificación Serial-First
            $table->string('serial', 100)->unique(); // Serial normalizado
            $table->string('serial_tapa', 100)->nullable(); // Serial físico si difiere del BIOS
            $table->string('serial_alias', 100)->nullable(); // Sufijos /G, /G2 de garantía

            // Condición Cosmética / Grado Comercial
            $table->enum('condition_grade', ['A', 'B', 'C', 'D'])->default('A');

            // Estados Oficiales de Ciclo de Vida (Mapeo de Colores de Vania)
            $table->enum('status', [
                'DISPONIBLE',               // Blanco - Listo para venta o traspaso
                'DISPONIBLE_CON_DETALLE',    // Amarillo - Vendible con observación
                'EN_ESPERA_REPUESTO',       // Verde - Falta teclado, batería, pantalla
                'EN_TESTEO',                // Naranja / Miel - En prueba de batería/hardware
                'PARA_REPUESTO',            // Rosado - Donante de piezas
                'USADO_POR_GARANTIA',       // Lila - Unidad usada para cubrir garantía
                'SIN_SOLUCION',             // Rojo - Baja técnica definitiva
                'EN_TRANSITO',              // En viaje camión entre depósitos o tiendas
                'VENDIDO',                  // Salida definitiva de inventario
                'USO_INTERNO',              // En uso de oficina por el personal
            ])->default('EN_TESTEO');

            // Checklist de Defectos y Diagnóstico Físico
            $table->json('defects')->nullable(); // Tags de fallas de las 10 familias
            $table->text('details')->nullable(); // Texto libre u observaciones del técnico
            $table->unsignedSmallInteger('battery_health')->nullable(); // % de salud de batería
            $table->unsignedSmallInteger('battery_cycles')->nullable(); // Ciclos de carga

            // Datos Financieros Opcionales
            $table->decimal('cost', 10, 2)->nullable(); // Costo landed unitario
            $table->decimal('price_override', 10, 2)->nullable(); // Precio manual autorizado

            // Trazabilidad de Auditoría y Testing Humano
            $table->foreignId('tested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('tested_at')->nullable();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete(); // Wendy (Filtro 95/5)
            $table->timestamp('approved_at')->nullable();
            $table->boolean('is_approved')->default(false);

            $table->timestamps();
            $table->softDeletes();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('inventory_units');
    }
};
