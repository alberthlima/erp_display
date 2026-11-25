<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('categories', function (Blueprint $table) {
            $table->id();

            // Identificación y taxonomía del catálogo
            $table->string('code', 30)->unique(); // Ej: LAPTOPS, MONITORES, PCS, AIO, TABLETS
            $table->string('name', 100)->unique();
            $table->string('slug', 120)->unique();
            $table->text('description')->nullable();
            $table->string('image_path')->nullable();

            // NIVEL 1: plantilla de la ficha técnica (atributos fijos del chasis)
            // Lista de campos: [{key,label,type,required,options,unit,group,...}]
            $table->json('attributes_schema')->nullable();

            // NIVEL 2: plantilla de ejes de variación técnica (hardware)
            // Laptop: cpu/ram/disco/gpu. Monitor: normalmente vacío.
            $table->json('variant_schema')->nullable();

            // ¿Esta categoría maneja variantes de hardware?
            $table->boolean('requires_specs')->default(true);

            // Estado y auditoría
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('categories');
    }
};
