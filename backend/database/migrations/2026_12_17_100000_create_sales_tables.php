<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sales', function (Blueprint $table) {
            $table->id();
            $table->string('code', 50)->unique(); // Ej: VTA-2026-0001
            $table->foreignId('branch_id')->constrained('branches')->restrictOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('currency', 10)->default('BOB'); // BOB | PEN
            $table->string('customer_name', 150)->nullable();
            $table->string('customer_document', 50)->nullable(); // CI / NIT / RUC
            $table->string('customer_phone', 50)->nullable(); // WhatsApp
            $table->string('payment_method', 30)->default('EFECTIVO'); // EFECTIVO, QR, TRANSFERENCIA, TARJETA, MIXTO
            $table->string('payment_reference', 120)->nullable();
            $table->decimal('subtotal', 12, 2)->default(0);
            $table->decimal('discount', 12, 2)->default(0);
            $table->decimal('total', 12, 2)->default(0);
            $table->string('status', 20)->default('COMPLETADO'); // COMPLETADO | ANULADO
            $table->text('notes')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->foreignId('cancelled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('cancel_reason', 255)->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['branch_id', 'status', 'created_at']);
            $table->index(['user_id', 'created_at']);
        });

        Schema::create('sale_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sale_id')->constrained('sales')->cascadeOnDelete();
            $table->foreignId('inventory_unit_id')->constrained('inventory_units')->restrictOnDelete();
            $table->string('previous_status', 40)->nullable();
            $table->decimal('list_price', 12, 2)->default(0);
            $table->decimal('sale_price', 12, 2)->default(0);
            $table->integer('warranty_months')->nullable();
            $table->string('notes', 255)->nullable();
            $table->timestamps();

            $table->index('inventory_unit_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sale_items');
        Schema::dropIfExists('sales');
    }
};
