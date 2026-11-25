<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('products', function (Blueprint $table) {
            $table->id();

            // Relaciones maestras
            $table->foreignId('brand_id')->constrained('brands')->restrictOnDelete();
            $table->foreignId('category_id')->constrained('categories')->restrictOnDelete();

            // NIVEL 1: ficha técnica (modelo master / chasis fijo)
            $table->string('model_name', 150);
            $table->string('slug', 180)->unique();
            $table->string('sku_base', 50)->nullable();
            $table->string('commercial_tier', 50)->default('Media / Corporativa');
            $table->string('form_factor', 50)->nullable();

            // Atributos del chasis dinámicos, definidos por categories.attributes_schema
            $table->jsonb('specs')->nullable();

            // Multimedia y comercial
            $table->string('cover_image_path')->nullable();
            $table->json('official_images')->nullable();
            $table->text('commercial_description')->nullable();

            // Excepción de garantía (modelos especiales)
            $table->unsignedSmallInteger('warranty_override_months')->nullable();

            // Estado y auditoría
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();

            $table->index('category_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('products');
    }
};
