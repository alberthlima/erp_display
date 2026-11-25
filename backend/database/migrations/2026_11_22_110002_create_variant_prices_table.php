<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Matriz de precios: variante técnica × CAT (A/B/C/D), a nivel nacional.
        Schema::create('variant_prices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('variant_id')->constrained('product_variants')->cascadeOnDelete();
            $table->string('grade', 1);
            $table->decimal('price', 10, 2)->default(0);
            $table->timestamps();

            $table->unique(['variant_id', 'grade']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('variant_prices');
    }
};
