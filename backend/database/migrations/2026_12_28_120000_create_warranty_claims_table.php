<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE inventory_units DROP CONSTRAINT IF EXISTS inventory_units_status_check');
            DB::statement("ALTER TABLE inventory_units ADD CONSTRAINT inventory_units_status_check CHECK (status = ANY (ARRAY['DISPONIBLE'::text, 'DISPONIBLE_CON_DETALLE'::text, 'EN_ESPERA_REPUESTO'::text, 'EN_TESTEO'::text, 'EN_REPARACION'::text, 'FALLA_SISTEMA'::text, 'EN_GARANTIA'::text, 'PARA_REPUESTO'::text, 'USADO_POR_GARANTIA'::text, 'SIN_SOLUCION'::text, 'EN_TRANSITO'::text, 'VENDIDO'::text, 'USO_INTERNO'::text]))");
        }

        Schema::create('warranty_claims', function (Blueprint $table) {
            $table->id();
            $table->string('code', 50)->unique(); // Ej: GAR-2026-0001
            $table->foreignId('inventory_unit_id')->constrained('inventory_units')->restrictOnDelete();
            $table->string('source_type', 20)->nullable(); // SALE | EXIT | MANUAL
            $table->foreignId('sale_id')->nullable()->constrained('sales')->nullOnDelete();
            $table->foreignId('inventory_exit_id')->nullable()->constrained('inventory_exits')->nullOnDelete();
            $table->foreignId('received_branch_id')->constrained('branches')->restrictOnDelete();
            $table->foreignId('current_branch_id')->constrained('branches')->restrictOnDelete();
            $table->foreignId('received_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('technician_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('delivered_by')->nullable()->constrained('users')->nullOnDelete();
            $table->date('received_date');
            $table->date('sale_date')->nullable();
            $table->integer('warranty_months')->nullable();
            $table->integer('battery_warranty_months')->nullable();
            $table->date('warranty_expires_at')->nullable();
            $table->boolean('is_within_warranty')->default(true);
            $table->string('claim_type', 20)->default('HARDWARE'); // HARDWARE | BATERIA | SISTEMA
            $table->string('customer_name', 150);
            $table->string('customer_document', 50)->nullable();
            $table->string('customer_phone', 50)->nullable();
            $table->text('reported_issue');
            $table->string('accessories_received', 255)->nullable();
            $table->string('physical_condition', 255)->nullable();
            $table->string('status', 30)->default('RECIBIDO');
            $table->string('coverage_decision', 25)->nullable(); // CUBIERTO | NO_CUBIERTO | EXCEPCION_GERENCIA
            $table->text('diagnosis')->nullable();
            $table->text('repair_work')->nullable();
            $table->text('resolution_notes')->nullable();
            $table->foreignId('replacement_unit_id')->nullable()->constrained('inventory_units')->nullOnDelete();
            $table->string('defective_unit_final_status', 40)->nullable();
            $table->timestamp('diagnosed_at')->nullable();
            $table->timestamp('repaired_at')->nullable();
            $table->date('delivered_date')->nullable();
            $table->timestamp('delivered_at')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['status', 'received_date']);
            $table->index('inventory_unit_id');
            $table->index('current_branch_id');
        });

        // Asegurar permiso gestionar_garantias en Jefe de Inventario
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $managePerm = Permission::firstOrCreate(['name' => 'gestionar_garantias', 'guard_name' => 'api']);
        $jefeRole = Role::query()->where('guard_name', 'api')->where('name', 'Jefe de Inventario')->first();
        if ($jefeRole) {
            $jefeRole->givePermissionTo($managePerm);
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        Schema::dropIfExists('warranty_claims');

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE inventory_units DROP CONSTRAINT IF EXISTS inventory_units_status_check');
            DB::statement("ALTER TABLE inventory_units ADD CONSTRAINT inventory_units_status_check CHECK (status = ANY (ARRAY['DISPONIBLE'::text, 'DISPONIBLE_CON_DETALLE'::text, 'EN_ESPERA_REPUESTO'::text, 'EN_TESTEO'::text, 'EN_REPARACION'::text, 'FALLA_SISTEMA'::text, 'PARA_REPUESTO'::text, 'USADO_POR_GARANTIA'::text, 'SIN_SOLUCION'::text, 'EN_TRANSITO'::text, 'VENDIDO'::text, 'USO_INTERNO'::text]))");
        }
    }
};
