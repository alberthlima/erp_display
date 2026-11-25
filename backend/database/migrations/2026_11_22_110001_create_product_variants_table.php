<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // NIVEL 2: variante técnica (solo hardware). El CAT, el precio y la
        // garantía NO viven aquí: el CAT está en la unidad física y el precio
        // en variant_prices.
        Schema::create('product_variants', function (Blueprint $table) {
            $table->id();

            $table->foreignId('product_id')->constrained('products')->cascadeOnDelete();
            $table->string('sku', 100)->unique();

            // Ejes de variación frecuentes (se filtran y cotizan mucho)
            $table->string('cpu', 100)->nullable();
            $table->unsignedSmallInteger('ram_gb')->nullable();
            $table->string('storage_capacity', 50)->nullable();
            $table->string('storage_type', 50)->nullable();
            $table->string('gpu', 100)->nullable();

            // Ejes propios de otras categorías (definidos por categories.variant_schema)
            $table->jsonb('variant_attrs')->nullable();

            // Huella de la combinación técnica: evita duplicados al crear "al vuelo"
            $table->string('signature', 40);

            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['product_id', 'signature']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('product_variants');
    }
};
