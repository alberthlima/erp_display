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
        // 1. Cabecera de Traspasos entre Almacenes / Tiendas
        Schema::create('transfers', function (Blueprint $table) {
            $table->id();
            $table->string('code', 50)->unique(); // Ej: TRASP-2026-0001
            $table->foreignId('from_branch_id')->constrained('branches')->restrictOnDelete();
            $table->foreignId('to_branch_id')->constrained('branches')->restrictOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('received_by')->nullable()->constrained('users')->nullOnDelete();
            $table->enum('status', ['BORRADOR', 'EN_TRANSITO', 'RECIBIDO', 'CANCELADO'])->default('BORRADOR');
            $table->timestamp('shipped_at')->nullable();
            $table->timestamp('received_at')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        // 2. Detalle de Unidades Serializadas del Traspaso
        Schema::create('transfer_units', function (Blueprint $table) {
            $table->id();
            $table->foreignId('transfer_id')->constrained('transfers')->cascadeOnDelete();
            $table->foreignId('inventory_unit_id')->constrained('inventory_units')->restrictOnDelete();
            $table->enum('status', ['EN_TRANSITO', 'RECIBIDO', 'RECHAZADO'])->default('EN_TRANSITO');
            $table->string('notes', 255)->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('transfer_units');
        Schema::dropIfExists('transfers');
    }
};
