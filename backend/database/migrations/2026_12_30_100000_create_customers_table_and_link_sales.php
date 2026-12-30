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
        Schema::create('customers', function (Blueprint $table) {
            $table->id();
            $table->string('document_type', 20)->default('CI');
            $table->string('document_number', 40)->index();
            $table->string('document_complement', 10)->nullable();
            $table->string('document_extension', 10)->nullable();
            $table->string('full_name', 150);
            $table->string('phone', 50)->nullable()->index();
            $table->string('email', 150)->nullable();
            $table->string('country', 5)->default('BO');
            $table->string('city', 80)->nullable();
            $table->string('address', 255)->nullable();
            $table->string('customer_type', 20)->default('PERSONA');
            $table->boolean('requires_invoice')->default(false);
            $table->string('tax_id', 40)->nullable()->index();
            $table->string('business_name', 180)->nullable();
            $table->string('tax_email', 150)->nullable();
            $table->text('notes')->nullable();
            $table->boolean('is_active')->default(true);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['document_number', 'document_complement'], 'customers_doc_comp_idx');
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement(
                "CREATE UNIQUE INDEX customers_unique_active_document_idx
                 ON customers (LOWER(document_number), COALESCE(LOWER(document_complement), ''))
                 WHERE deleted_at IS NULL AND document_number IS NOT NULL AND document_number <> ''"
            );
        }

        Schema::table('sales', function (Blueprint $table) {
            $table->foreignId('customer_id')->nullable()->after('warranty_claim_id')->constrained('customers')->nullOnDelete();
            $table->boolean('requires_invoice')->default(false)->after('customer_phone');
            $table->string('invoice_tax_id', 40)->nullable()->after('requires_invoice');
            $table->string('invoice_business_name', 180)->nullable()->after('invoice_tax_id');
            $table->string('invoice_email', 150)->nullable()->after('invoice_business_name');
        });

        // Permisos Spatie para módulo de Clientes
        app()[PermissionRegistrar::class]->forgetCachedPermissions();

        $allPerms = [
            'listar_clientes',
            'registrar_clientes',
            'editar_clientes',
            'eliminar_clientes',
        ];

        foreach ($allPerms as $permName) {
            Permission::firstOrCreate([
                'name' => $permName,
                'guard_name' => 'api',
            ]);
        }

        $standardRoles = [
            'Super-Admin',
            'Gerencia General',
            'Jefe de Inventario',
            'Gerencia de Ventas',
            'Sucursal / Ventas',
            'Garantías y Envíos',
        ];

        foreach ($standardRoles as $roleName) {
            $role = Role::where('name', $roleName)->where('guard_name', 'api')->first();
            if ($role) {
                $role->givePermissionTo(['listar_clientes', 'registrar_clientes', 'editar_clientes']);
            }
        }

        foreach (['Super-Admin', 'Gerencia General'] as $roleName) {
            $role = Role::where('name', $roleName)->where('guard_name', 'api')->first();
            if ($role) {
                $role->givePermissionTo(['eliminar_clientes']);
            }
        }

        app()[PermissionRegistrar::class]->forgetCachedPermissions();
    }

    public function down(): void
    {
        Schema::table('sales', function (Blueprint $table) {
            $table->dropConstrainedForeignId('customer_id');
            $table->dropColumn([
                'requires_invoice',
                'invoice_tax_id',
                'invoice_business_name',
                'invoice_email',
            ]);
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('DROP INDEX IF EXISTS customers_unique_active_document_idx');
        }

        Schema::dropIfExists('customers');
    }
};
