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
        // 1. Agregar estado RESERVADO al CHECK constraint de inventory_units en PostgreSQL
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE inventory_units DROP CONSTRAINT IF EXISTS inventory_units_status_check');
            DB::statement("ALTER TABLE inventory_units ADD CONSTRAINT inventory_units_status_check CHECK (status = ANY (ARRAY[
                'DISPONIBLE'::text,
                'DISPONIBLE_CON_DETALLE'::text,
                'EN_ESPERA_REPUESTO'::text,
                'EN_TESTEO'::text,
                'EN_REPARACION'::text,
                'FALLA_SISTEMA'::text,
                'PARA_REPUESTO'::text,
                'USADO_POR_GARANTIA'::text,
                'SIN_SOLUCION'::text,
                'EN_TRANSITO'::text,
                'RESERVADO'::text,
                'EN_GARANTIA'::text,
                'VENDIDO'::text,
                'USO_INTERNO'::text
            ]))");
        }

        // 2. Tabla cabecera de reservas (soporta 1 o más equipos por boleta)
        Schema::create('unit_reservations', function (Blueprint $table) {
            $table->id();
            $table->string('code', 40)->unique();
            $table->foreignId('branch_id')->constrained('branches');
            $table->foreignId('customer_id')->nullable()->constrained('customers')->nullOnDelete();
            $table->foreignId('seller_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('user_id')->constrained('users');
            $table->string('customer_name', 150);
            $table->string('customer_document', 50)->nullable();
            $table->string('customer_phone', 50)->nullable();
            $table->string('currency', 5)->default('BOB');
            $table->decimal('total_agreed_price', 12, 2)->default(0);
            $table->decimal('deposit_amount', 12, 2)->default(0);
            $table->string('deposit_method', 30)->default('EFECTIVO');
            $table->string('deposit_reference', 120)->nullable();
            $table->date('reserved_date');
            $table->date('expires_at');
            $table->string('status', 30)->default('ACTIVA')->index(); // ACTIVA, CONVERTIDA, CANCELADA
            $table->foreignId('converted_sale_id')->nullable()->constrained('sales')->nullOnDelete();
            $table->decimal('refund_amount', 12, 2)->default(0);
            $table->string('refund_method', 30)->nullable();
            $table->date('refund_date')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->foreignId('cancelled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('cancel_reason')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['branch_id', 'status']);
            $table->index(['reserved_date']);
            $table->index(['expires_at']);
        });

        // 3. Tabla detalle de equipos reservados
        Schema::create('unit_reservation_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('reservation_id')->constrained('unit_reservations')->cascadeOnDelete();
            $table->foreignId('inventory_unit_id')->constrained('inventory_units');
            $table->string('previous_status', 40)->default('DISPONIBLE');
            $table->decimal('agreed_price', 12, 2)->default(0);
            $table->string('notes', 255)->nullable();
            $table->timestamps();

            $table->unique(['reservation_id', 'inventory_unit_id'], 'unit_res_items_unique');
        });

        // 4. Vincular sales con reserva convertida
        Schema::table('sales', function (Blueprint $table) {
            $table->foreignId('reservation_id')->nullable()->after('warranty_claim_id')->constrained('unit_reservations')->nullOnDelete();
            $table->decimal('reservation_deposit_amount', 12, 2)->default(0)->after('credit_note_amount');
        });

        // 5. Permisos Spatie para Reservas
        app()[PermissionRegistrar::class]->forgetCachedPermissions();

        foreach (['listar_reservas', 'registrar_reservas', 'cancelar_reservas'] as $permName) {
            Permission::firstOrCreate([
                'name' => $permName,
                'guard_name' => 'api',
            ]);
        }

        $roles = [
            'Super-Admin',
            'Gerencia General',
            'Jefe de Inventario',
            'Gerencia de Ventas',
            'Sucursal / Ventas',
        ];

        foreach ($roles as $roleName) {
            $role = Role::where('name', $roleName)->where('guard_name', 'api')->first();
            if ($role) {
                $role->givePermissionTo(['listar_reservas', 'registrar_reservas', 'cancelar_reservas']);
            }
        }

        app()[PermissionRegistrar::class]->forgetCachedPermissions();
    }

    public function down(): void
    {
        Schema::table('sales', function (Blueprint $table) {
            $table->dropConstrainedForeignId('reservation_id');
            $table->dropColumn('reservation_deposit_amount');
        });

        Schema::dropIfExists('unit_reservation_items');
        Schema::dropIfExists('unit_reservations');
    }
};
