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
        Schema::create('branches', function (Blueprint $table) {
            $table->id();
            
            // Identificación y Operación ERP
            $table->string('code', 20)->unique();
            $table->string('name');
            $table->enum('type', ['warehouse', 'store', 'workshop'])->default('store');
            $table->boolean('is_active')->default(true);
            $table->boolean('allows_sales')->default(false); // Habilita facturación/salida venta directa
            $table->boolean('is_public')->default(false);    // Visible para la Web pública / IA comercial

            // Ubicación Geográfica
            $table->string('city');
            $table->string('country')->default('Bolivia');
            $table->string('zone')->nullable();
            $table->string('address')->nullable();
            $table->text('google_maps_url')->nullable();
            $table->text('map_embed')->nullable();

            // Contacto y Horarios de Atención (Heredados de Strapi)
            $table->string('phone', 50)->nullable();
            $table->string('email')->nullable();
            $table->string('facebook_url')->nullable();
            $table->string('schedule_weekdays', 100)->nullable();
            $table->string('schedule_saturday', 100)->nullable();
            $table->string('schedule_sunday', 100)->nullable();

            $table->timestamps();
            $table->softDeletes();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('branches');
    }
};
