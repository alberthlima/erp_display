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
        Schema::create('products', function (Blueprint $table) {
            $table->id();

            // Relaciones Maestras
            $table->foreignId('brand_id')->constrained('brands')->restrictOnDelete();
            $table->foreignId('category_id')->constrained('categories')->restrictOnDelete();

            // Identificación del Modelo Master (Chasis Fijo)
            $table->string('model_name', 150); // Ej: ThinkPad T490, Latitude 5420
            $table->string('slug', 180)->unique();
            $table->string('sku_base', 50)->nullable(); // Ej: LEN-T490
            $table->string('commercial_tier', 50)->default('Media / Corporativa'); // Entrada / Económica, Media / Corporativa, Alta / Workstation, Gamer
            $table->string('form_factor', 50)->nullable(); // Laptop, Tiny / Micro, SFF, Torre, All-in-One, Monitor

            // Atributos Físicos de Chasis (Dinámicos según categoría)
            $table->string('screen_size', 20)->nullable(); // 14.0", 15.6", 24", 27"
            $table->string('screen_resolution', 50)->nullable(); // FHD (1920x1080), HD (1366x768), 4K UHD
            $table->string('screen_type', 50)->nullable(); // IPS, VA, Normal, TN, OLED
            $table->boolean('is_touch')->default(false);
            $table->string('keyboard_type', 50)->nullable(); // Retroiluminado, Estándar, Numérico
            $table->boolean('has_webcam')->default(true);
            $table->string('connectivity_ports', 255)->nullable(); // HDMI, USB-C, 2x USB 3.0, Jack 3.5mm

            // Multimedia y Web / Comercial
            $table->string('cover_image_path')->nullable();
            $table->json('official_images')->nullable();
            $table->text('commercial_description')->nullable();

            // Excepción de Garantía (opcional para modelos especiales como Mac Mini > 10.000 Bs)
            $table->unsignedSmallInteger('warranty_override_months')->nullable();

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
        Schema::dropIfExists('products');
    }
};
