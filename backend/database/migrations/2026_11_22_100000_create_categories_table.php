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
        Schema::create('categories', function (Blueprint $table) {
            $table->id();

            // Identificación y Taxonomía del Catálogo
            $table->string('code', 30)->unique(); // Ej: LAPTOP, MONITOR, DESKTOP, AIO, TABLET, PHONE, ACCESSORY
            $table->string('name', 100)->unique(); // Ej: Laptops, Monitores, PCs de Escritorio
            $table->string('slug', 120)->unique();
            $table->text('description')->nullable();
            $table->string('image_path')->nullable();

            // Matriz Dinámica de Garantías por Grado Físico / Cosmético (en meses)
            $table->unsignedSmallInteger('warranty_a_months')->default(24);
            $table->unsignedSmallInteger('warranty_b_months')->default(12);
            $table->unsignedSmallInteger('warranty_c_months')->default(6);
            $table->unsignedSmallInteger('warranty_d_months')->default(3);

            // Control de Especificaciones Técnicas (¿Maneja variantes de CPU/RAM/Disco?)
            $table->boolean('requires_specs')->default(true);

            // Estado y Auditoría
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('categories');
    }
};
