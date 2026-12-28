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
        // Ampliar check constraint de inventory_exits.status en PostgreSQL para devoluciones
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE inventory_exits DROP CONSTRAINT IF EXISTS inventory_exits_status_check');
            DB::statement("ALTER TABLE inventory_exits ADD CONSTRAINT inventory_exits_status_check CHECK ((status)::text = ANY (ARRAY['COMPLETADO'::text, 'ANULADO'::text, 'DEVOLUCION_PARCIAL'::text, 'DEVUELTO'::text]))");
        }

        Schema::create('sale_returns', function (Blueprint $table) {
            $table->id();
            $table->string('code', 50)->unique(); // Ej: DEV-2026-0001
            $table->string('source_type', 20); // SALE | EXIT
            $table->foreignId('sale_id')->nullable()->constrained('sales')->nullOnDelete();
            $table->foreignId('inventory_exit_id')->nullable()->constrained('inventory_exits')->nullOnDelete();
            $table->foreignId('branch_id')->constrained('branches')->restrictOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->date('return_date');
            $table->string('currency', 10)->default('BOB'); // BOB | PEN
            $table->string('customer_name', 150)->nullable();
            $table->string('customer_document', 50)->nullable();
            $table->string('customer_phone', 50)->nullable();
            $table->string('refund_method', 30)->default('EFECTIVO'); // EFECTIVO, QR, TRANSFERENCIA, NOTA_CREDITO, SIN_REEMBOLSO
            $table->string('refund_reference', 120)->nullable();
            $table->decimal('refund_amount', 12, 2)->default(0);
            $table->string('reason', 255);
            $table->text('notes')->nullable();
            $table->string('status', 20)->default('COMPLETADO');
            $table->timestamps();
            $table->softDeletes();

            $table->index(['branch_id', 'return_date']);
            $table->index('sale_id');
            $table->index('inventory_exit_id');
        });

        Schema::create('sale_return_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sale_return_id')->constrained('sale_returns')->cascadeOnDelete();
            $table->foreignId('inventory_unit_id')->constrained('inventory_units')->restrictOnDelete();
            $table->foreignId('sale_item_id')->nullable()->constrained('sale_items')->nullOnDelete();
            $table->foreignId('inventory_exit_unit_id')->nullable()->constrained('inventory_exit_units')->nullOnDelete();
            $table->decimal('original_sale_price', 12, 2)->default(0);
            $table->decimal('refund_amount', 12, 2)->default(0);
            $table->foreignId('return_branch_id')->constrained('branches')->restrictOnDelete();
            $table->string('reentry_status', 40)->default('EN_TESTEO');
            $table->string('notes', 255)->nullable();
            $table->timestamps();

            $table->index('inventory_unit_id');
        });

        // Crear permisos de Devoluciones y asignarlos inicialmente a Super-Admin, Gerencia General y Jefe de Inventario
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $perms = [
            Permission::firstOrCreate(['name' => 'listar_devoluciones', 'guard_name' => 'api']),
            Permission::firstOrCreate(['name' => 'registrar_devoluciones', 'guard_name' => 'api']),
        ];

        $initialRoles = ['Super-Admin', 'Gerencia General', 'Jefe de Inventario'];
        Role::query()
            ->where('guard_name', 'api')
            ->whereIn('name', $initialRoles)
            ->get()
            ->each(function (Role $role) use ($perms): void {
                $role->givePermissionTo($perms);
            });

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        Schema::dropIfExists('sale_return_items');
        Schema::dropIfExists('sale_returns');

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE inventory_exits DROP CONSTRAINT IF EXISTS inventory_exits_status_check');
            DB::statement("ALTER TABLE inventory_exits ADD CONSTRAINT inventory_exits_status_check CHECK ((status)::text = ANY (ARRAY['COMPLETADO'::text, 'ANULADO'::text]))");
        }
    }
};
