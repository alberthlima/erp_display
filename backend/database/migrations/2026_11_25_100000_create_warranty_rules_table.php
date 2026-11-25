<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('warranty_rules', function (Blueprint $table) {
            $table->id();

            // Alcance de la regla: por categoría o por modelo específico (excepción)
            $table->foreignId('category_id')->nullable()->constrained('categories')->nullOnDelete();
            $table->foreignId('product_id')->nullable()->constrained('products')->cascadeOnDelete();

            // Grado cosmético / condición: A, B, C+, C, D, o ALL (para todas)
            $table->string('condition_grade', 10)->default('ALL'); // Ej: "A", "B", "C+", "C", "D", "ALL", "A_B", "C_D"

            // Umbrales de precio en Bolivianos (rango inclusivo)
            $table->decimal('min_price', 10, 2)->nullable();
            $table->decimal('max_price', 10, 2)->nullable();

            // Duración de Garantías en meses
            $table->unsignedSmallInteger('hardware_months')->default(0);
            $table->unsignedSmallInteger('battery_months')->nullable(); // null = No aplica, 0 = 0 meses (pierde batería), 1, 2, etc.

            // Flag para indicar si es una excepción que solo altera la batería y hereda el hardware
            $table->boolean('battery_override_only')->default(false);

            // Observaciones comerciales y justificación
            $table->string('observations', 255)->nullable();

            // Prioridad de evaluación (mayor número evalúa antes)
            $table->integer('priority')->default(0);

            // Estado
            $table->boolean('is_active')->default(true);

            $table->timestamps();
            $table->softDeletes();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('warranty_rules');
    }
};
