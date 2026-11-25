<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // NIVEL 3: reglas por CAT (A/B/C/D) y por categoría de producto.
        // La garantía y la publicación web cambian según el tipo de equipo.
        Schema::create('category_grade_rules', function (Blueprint $table) {
            $table->id();
            $table->foreignId('category_id')->constrained('categories')->cascadeOnDelete();
            $table->string('grade', 1); // A, B, C, D
            $table->string('name', 60)->nullable(); // Ej: "Como nuevo", "Detalles leves"
            $table->unsignedSmallInteger('warranty_months')->default(0);
            $table->boolean('publish_web')->default(false); // Solo A y B por defecto
            $table->timestamps();

            $table->unique(['category_id', 'grade']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('category_grade_rules');
    }
};
