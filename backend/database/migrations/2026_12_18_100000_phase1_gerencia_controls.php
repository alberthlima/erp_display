<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // 1. Tiempos individuales de testeo y asignación a técnico en inventory_units
        Schema::table('inventory_units', function (Blueprint $table) {
            if (! Schema::hasColumn('inventory_units', 'assigned_to')) {
                $table->foreignId('assigned_to')->nullable()->after('tested_by')->constrained('users')->nullOnDelete();
            }
            if (! Schema::hasColumn('inventory_units', 'testing_started_at')) {
                $table->timestamp('testing_started_at')->nullable()->after('tested_at');
            }
            if (! Schema::hasColumn('inventory_units', 'testing_duration_seconds')) {
                $table->unsignedInteger('testing_duration_seconds')->nullable()->after('testing_started_at');
            }
        });

        // 2. Campos de Guía y Transportista en traspasos (Vania / Isabel)
        Schema::table('transfers', function (Blueprint $table) {
            if (! Schema::hasColumn('transfers', 'carrier_name')) {
                $table->string('carrier_name', 120)->nullable()->after('notes');
            }
            if (! Schema::hasColumn('transfers', 'tracking_number')) {
                $table->string('tracking_number', 100)->nullable()->after('carrier_name');
            }
            if (! Schema::hasColumn('transfers', 'packages_count')) {
                $table->unsignedInteger('packages_count')->nullable()->after('tracking_number');
            }
            if (! Schema::hasColumn('transfers', 'shipping_notes')) {
                $table->text('shipping_notes')->nullable()->after('packages_count');
            }
        });

        // 3. Solicitudes de Corrección Definitiva (Autorización exclusiva de Gerencia General)
        Schema::create('correction_requests', function (Blueprint $table) {
            $table->id();
            $table->string('code', 40)->unique(); // Ej: COR-2026-0001
            $table->string('type', 40); // CORRECCION_SERIAL | ANULACION_VENTA | ANULACION_SALIDA | AJUSTE_INVENTARIO | EXCEPCION_GARANTIA
            $table->foreignId('inventory_unit_id')->nullable()->constrained('inventory_units')->nullOnDelete();
            $table->string('reference_type', 120)->nullable();
            $table->unsignedBigInteger('reference_id')->nullable();
            $table->string('old_value', 255)->nullable();
            $table->string('new_value', 255)->nullable();
            $table->text('reason');
            $table->string('status', 20)->default('PENDIENTE'); // PENDIENTE | APROBADO | RECHAZADO
            $table->foreignId('requested_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->text('review_notes')->nullable();
            $table->timestamps();

            $table->index(['status', 'created_at']);
            $table->index(['type', 'status']);
        });

        // 4. Auditoría de cambios de precios en Tarifario (quién y cuándo)
        Schema::create('price_audit_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained('products')->cascadeOnDelete();
            $table->foreignId('variant_id')->constrained('product_variants')->cascadeOnDelete();
            $table->string('grade', 10);
            $table->string('currency', 10)->default('BOB');
            $table->decimal('old_price', 12, 2)->nullable();
            $table->decimal('new_price', 12, 2);
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('reason', 255)->nullable();
            $table->timestamps();

            $table->index(['product_id', 'created_at']);
        });

        // 5. Fotografías de respaldo (recepción de lote y testeo técnico)
        Schema::create('unit_photos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('inventory_unit_id')->nullable()->constrained('inventory_units')->cascadeOnDelete();
            $table->foreignId('batch_id')->nullable()->constrained('inventory_batches')->cascadeOnDelete();
            $table->string('stage', 30)->default('TESTEO'); // RECEPCION | TESTEO | INCIDENCIA
            $table->string('path', 255);
            $table->string('caption', 255)->nullable();
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['inventory_unit_id', 'stage']);
            $table->index(['batch_id', 'stage']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('unit_photos');
        Schema::dropIfExists('price_audit_logs');
        Schema::dropIfExists('correction_requests');

        Schema::table('transfers', function (Blueprint $table) {
            $table->dropColumn(['carrier_name', 'tracking_number', 'packages_count', 'shipping_notes']);
        });

        Schema::table('inventory_units', function (Blueprint $table) {
            $table->dropConstrainedForeignId('assigned_to');
            $table->dropColumn(['testing_started_at', 'testing_duration_seconds']);
        });
    }
};
