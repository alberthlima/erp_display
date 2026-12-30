<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class CustomerManagementTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        app()[PermissionRegistrar::class]->forgetCachedPermissions();

        foreach ([
            'listar_ventas',
            'registrar_ventas',
            'listar_marca',
            'registrar_marca',
            'listar_categoria',
            'registrar_categoria',
            'listar_clientes',
            'registrar_clientes',
            'editar_clientes',
            'eliminar_clientes',
        ] as $perm) {
            Permission::firstOrCreate(['name' => $perm, 'guard_name' => 'api']);
        }
    }

    public function test_sales_role_can_list_brands_and_categories_but_cannot_create_them(): void
    {
        $salesRole = Role::firstOrCreate(['name' => 'Sucursal / Ventas', 'guard_name' => 'api']);
        $salesRole->syncPermissions(['listar_ventas', 'registrar_ventas']);

        $seller = User::factory()->create(['state' => 1]);
        $seller->assignRole($salesRole);

        $this->actingAs($seller, 'api')
            ->getJson('/api/brands')
            ->assertOk();

        $this->actingAs($seller, 'api')
            ->getJson('/api/categories')
            ->assertOk();

        $this->actingAs($seller, 'api')
            ->postJson('/api/brands', ['name' => 'HP'])
            ->assertForbidden();

        $this->actingAs($seller, 'api')
            ->postJson('/api/categories', ['name' => 'Tablets', 'code' => 'TAB'])
            ->assertForbidden();
    }

    public function test_customer_crud_and_unique_document_with_complement(): void
    {
        $adminRole = Role::firstOrCreate(['name' => 'Super-Admin', 'guard_name' => 'api']);
        $adminRole->givePermissionTo(['listar_clientes', 'registrar_clientes', 'editar_clientes', 'eliminar_clientes']);

        $admin = User::factory()->create(['state' => 1]);
        $admin->assignRole($adminRole);

        // 1. Crear cliente sin complemento
        $res1 = $this->actingAs($admin, 'api')->postJson('/api/customers', [
            'document_type' => 'CI',
            'document_number' => '6842145',
            'document_extension' => 'LP',
            'full_name' => 'Juan Perez',
            'phone' => '59170001111',
            'country' => 'BO',
        ]);
        $res1->assertCreated()
            ->assertJsonPath('data.formatted_document', '6842145 LP');
        $id1 = $res1->json('data.id');

        // 2. Mismo CI con distinto complemento debe permitirse
        $res2 = $this->actingAs($admin, 'api')->postJson('/api/customers', [
            'document_type' => 'CI',
            'document_number' => '6842145',
            'document_complement' => '1A',
            'document_extension' => 'LP',
            'full_name' => 'Maria Perez',
            'country' => 'BO',
        ]);
        $res2->assertCreated()
            ->assertJsonPath('data.formatted_document', '6842145-1A LP');

        // 3. Duplicado exacto (mismo CI + mismo complemento) debe ser bloqueado con 422
        $this->actingAs($admin, 'api')->postJson('/api/customers', [
            'document_type' => 'CI',
            'document_number' => '6842145',
            'document_complement' => '1a',
            'full_name' => 'Duplicado Complemento',
        ])->assertStatus(422)
            ->assertJsonValidationErrors(['document_number']);

        // 4. Duplicado exacto sin complemento debe ser bloqueado con 422
        $this->actingAs($admin, 'api')->postJson('/api/customers', [
            'document_type' => 'CI',
            'document_number' => '6842145',
            'full_name' => 'Duplicado Sin Complemento',
        ])->assertStatus(422)
            ->assertJsonValidationErrors(['document_number']);

        // 5. Actualizar ficha con datos de facturación
        $this->actingAs($admin, 'api')->putJson("/api/customers/{$id1}", [
            'document_type' => 'CI',
            'document_number' => '6842145',
            'document_extension' => 'LP',
            'full_name' => 'Juan Perez Actualizado',
            'requires_invoice' => true,
            'tax_id' => '1020304022',
            'business_name' => 'IMPORTADORA PEREZ S.R.L.',
        ])->assertOk()
            ->assertJsonPath('data.requires_invoice', true)
            ->assertJsonPath('data.tax_id', '1020304022');

        // 6. Detalle y eliminación (soft delete)
        $this->actingAs($admin, 'api')->getJson("/api/customers/{$id1}")
            ->assertOk()
            ->assertJsonPath('data.full_name', 'Juan Perez Actualizado');

        $this->actingAs($admin, 'api')->deleteJson("/api/customers/{$id1}")
            ->assertOk();

        $this->assertSoftDeleted('customers', ['id' => $id1]);
    }

    public function test_customer_lookup_by_ci_nit_and_business_name(): void
    {
        $salesRole = Role::firstOrCreate(['name' => 'Sucursal / Ventas', 'guard_name' => 'api']);
        $salesRole->syncPermissions(['listar_ventas', 'registrar_ventas']);

        $seller = User::factory()->create(['state' => 1]);
        $seller->assignRole($salesRole);

        Customer::create([
            'document_type' => 'CI',
            'document_number' => '7220819',
            'full_name' => 'Saul Zutara',
            'phone' => '71194549',
            'country' => 'BO',
            'requires_invoice' => true,
            'tax_id' => '9988776011',
            'business_name' => 'TECNOLOGIA ANDINA S.R.L.',
            'is_active' => true,
        ]);

        // Por CI
        $this->actingAs($seller, 'api')
            ->getJson('/api/customers/lookup?q=7220819')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.full_name', 'Saul Zutara');

        // Por NIT
        $this->actingAs($seller, 'api')
            ->getJson('/api/customers/lookup?q=9988776011')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.tax_id', '9988776011');

        // Por Razón Social
        $this->actingAs($seller, 'api')
            ->getJson('/api/customers/lookup?q=ANDINA')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.business_name', 'TECNOLOGIA ANDINA S.R.L.');
    }
}
