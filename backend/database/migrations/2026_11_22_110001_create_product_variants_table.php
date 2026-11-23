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
        Schema::create('product_variants', function (Blueprint $table) {
            $table->id();

            // Relación con el Producto Master (Ficha Técnica)
            $table->foreignId('product_id')->constrained('products')->cascadeOnDelete();

            // Identificación Comercial / SKU único
            $table->string('sku', 100)->unique(); // Ej: LEN-T490-I5-16-256-A

            // Hardware Puro (Variaciones en caja)
            $table->string('cpu', 100)->nullable(); // Ej: Core i5-8365U, Ryzen 5 PRO 4650U
            $table->unsignedSmallInteger('ram_gb')->nullable(); // Ej: 8, 16, 32
            $table->string('storage_capacity', 50)->nullable(); // Ej: 256GB, 512GB, 1TB
            $table->string('storage_type', 50)->nullable()->default('SSD'); // SSD NVMe, SSD SATA, HDD
            $table->string('gpu', 100)->nullable()->default('Integrada'); // Intel UHD, NVIDIA Quadro, etc.

            // Condición Cosmética / Grado Comercial y Precio
            $table->enum('condition_grade', ['A', 'B', 'C', 'D'])->default('A');
            $table->decimal('price', 10, 2)->default(0.00); // Precio oficial en Bs
            $table->unsignedSmallInteger('warranty_months')->default(12); // Tiempo de garantía asignado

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
        Schema::dropIfExists('product_variants');
    }
};
