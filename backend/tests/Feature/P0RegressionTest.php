<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Brand;
use App\Models\Category;
use App\Models\InventoryExit;
use App\Models\InventoryUnit;
use App\Models\Product;
use App\Models\Transfer;
use App\Models\User;
use Database\Seeders\PermissionsDemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class P0RegressionTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private Branch $warehouse;
    private Branch $store;
    private Product $product;
    private Product $otherProduct;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedPermissions();

        $this->admin = User::factory()->create(['email' => 'admin@test.local', 'state' => 1]);
        $this->admin->assignRole('Super-Admin');

        $brand = Brand::create(['name' => 'Lenovo', 'slug' => 'lenovo', 'is_active' => true]);
        $category = Category::create(['code' => 'LAPTOP', 'name' => 'Laptops', 'slug' => 'laptops', 'is_active' => true]);

        $this->warehouse = Branch::create([
            'code' => 'DEP-C',
            'name' => 'Deposito Calatayud',
            'type' => 'warehouse',
            'city' => 'Cochabamba',
            'is_active' => true,
        ]);

        $this->store = Branch::create([
            'code' => 'LP-T1',
            'name' => 'Tienda La Paz 1',
            'type' => 'store',
            'city' => 'La Paz',
            'is_active' => true,
        ]);

        $this->product = $this->createProduct($brand, $category, 'ThinkPad T480', 'thinkpad-t480', 'TP-T480');
        $this->otherProduct = $this->createProduct($brand, $category, 'ThinkPad T490', 'thinkpad-t490', 'TP-T490');
    }

    public function test_dashboard_returns_metrics_and_branch_stock(): void
    {
        $this->createUnit(['serial' => 'SN-DASH-01', 'status' => 'DISPONIBLE', 'is_approved' => true]);
        $this->createUnit(['serial' => 'SN-DASH-02', 'status' => 'DISPONIBLE', 'is_approved' => false]);

        $response = $this->actingAs($this->admin, 'api')->getJson('/api/dashboard/stats');

        $response->assertOk()
            ->assertJsonPath('inventory.total', 2)
            ->assertJsonPath('inventory.available', 1)
            ->assertJsonPath('inventory.pending_approval', 1)
            ->assertJsonPath('catalog.products', 2)
            ->assertJsonPath('catalog.branches', 2);

        $branch = collect($response->json('by_branch'))->firstWhere('id', $this->warehouse->id);
        $this->assertSame(2, $branch['stock_count']);
    }

    public function test_dashboard_requires_the_dashboard_permission(): void
    {
        $user = User::factory()->create(['state' => 1]);

        $this->actingAs($user, 'api')
            ->getJson('/api/dashboard/stats')
            ->assertForbidden();
    }

    public function test_register_requires_authentication_and_permission(): void
    {
        $payload = [
            'name' => 'Nuevo Usuario',
            'email' => 'nuevo@example.test',
            'password' => 'secret-password',
            'password_confirmation' => 'secret-password',
        ];

        $this->postJson('/api/auth/register', $payload)->assertUnauthorized();

        $operator = User::factory()->create(['state' => 1]);
        $this->actingAs($operator, 'api')
            ->postJson('/api/auth/register', $payload)
            ->assertForbidden();

        $this->actingAs($this->admin, 'api')
            ->postJson('/api/auth/register', $payload)
            ->assertCreated();

        $this->assertDatabaseHas('users', ['email' => 'nuevo@example.test']);
    }

    public function test_transfer_rejects_duplicated_units(): void
    {
        $unit = $this->createUnit(['serial' => 'SN-TR-DUP']);

        $this->actingAs($this->admin, 'api')
            ->postJson('/api/transfers', [
                'code' => 'TR-DUP-01',
                'from_branch_id' => $this->warehouse->id,
                'to_branch_id' => $this->store->id,
                'unit_ids' => [$unit->id, $unit->id],
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['unit_ids']);
    }

    public function test_transfer_rejects_units_from_another_branch_or_not_available(): void
    {
        $foreign = $this->createUnit(['serial' => 'SN-TR-FOREIGN', 'branch_id' => $this->store->id]);
        $sold = $this->createUnit(['serial' => 'SN-TR-SOLD', 'status' => 'VENDIDO']);

        $this->actingAs($this->admin, 'api')
            ->postJson('/api/transfers', [
                'code' => 'TR-FOREIGN-01',
                'from_branch_id' => $this->warehouse->id,
                'to_branch_id' => $this->store->id,
                'unit_ids' => [$foreign->id],
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['unit_ids']);

        $this->actingAs($this->admin, 'api')
            ->postJson('/api/transfers', [
                'code' => 'TR-SOLD-01',
                'from_branch_id' => $this->warehouse->id,
                'to_branch_id' => $this->store->id,
                'unit_ids' => [$sold->id],
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['unit_ids']);
    }

    public function test_transfer_allows_en_testeo_units_and_preserves_en_testeo_on_receive(): void
    {
        $testing = $this->createUnit(['serial' => 'SN-TR-TEST-01', 'status' => 'EN_TESTEO', 'is_approved' => false]);

        $res = $this->actingAs($this->admin, 'api')
            ->postJson('/api/transfers', [
                'code' => 'TR-TEST-SCZ-01',
                'from_branch_id' => $this->warehouse->id,
                'to_branch_id' => $this->store->id,
                'unit_ids' => [$testing->id],
                'dispatch_now' => true,
            ])
            ->assertCreated();

        $transferId = $res->json('data.id');
        $this->assertSame('EN_TRANSITO', $testing->fresh()->status);

        $this->actingAs($this->admin, 'api')
            ->postJson("/api/transfers/{$transferId}/receive")
            ->assertOk();

        $fresh = $testing->fresh();
        $this->assertSame($this->store->id, $fresh->branch_id);
        $this->assertSame('EN_TESTEO', $fresh->status);
        $this->assertFalse((bool) $fresh->is_approved);
    }

    public function test_correct_serial_updates_serial_preserves_alias_and_logs_audit(): void
    {
        $unit = $this->createUnit(['serial' => 'ABC-MANIFEST-01', 'status' => 'EN_TESTEO']);
        $other = $this->createUnit(['serial' => 'EXISTING-999']);

        // Reject collision with existing serial
        $this->actingAs($this->admin, 'api')
            ->patchJson("/api/inventory-units/{$unit->id}/serial", [
                'new_serial' => 'EXISTING-999',
                'reason' => 'Prueba colisión',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['new_serial']);

        // Valid correction preserves old serial in serial_alias and records audit movement
        $this->actingAs($this->admin, 'api')
            ->patchJson("/api/inventory-units/{$unit->id}/serial", [
                'new_serial' => 'ERT-BIOS-01',
                'reason' => 'Error de manifiesto del proveedor',
                'save_old_as_alias' => true,
            ])
            ->assertOk()
            ->assertJsonPath('data.serial', 'ERT-BIOS-01')
            ->assertJsonPath('data.serial_alias', 'ABC-MANIFEST-01');

        $this->assertDatabaseHas('stock_movements', [
            'inventory_unit_id' => $unit->id,
            'movement_type' => 'CORRECCION_SERIAL',
        ]);
    }

    public function test_cancelling_a_transfer_restores_the_previous_status_and_branch(): void
    {
        $unit = $this->createUnit([
            'serial' => 'SN-TR-CANCEL',
            'status' => 'DISPONIBLE_CON_DETALLE',
            'is_approved' => true,
        ]);

        $response = $this->actingAs($this->admin, 'api')->postJson('/api/transfers', [
            'code' => 'TR-CANCEL-01',
            'from_branch_id' => $this->warehouse->id,
            'to_branch_id' => $this->store->id,
            'unit_ids' => [$unit->id],
            'dispatch_now' => true,
        ]);

        $response->assertCreated();
        $transferId = $response->json('data.id');

        $this->assertSame('EN_TRANSITO', $unit->fresh()->status);

        $this->actingAs($this->admin, 'api')
            ->postJson("/api/transfers/{$transferId}/cancel")
            ->assertOk();

        $unit->refresh();
        $this->assertSame('DISPONIBLE_CON_DETALLE', $unit->status);
        $this->assertSame($this->warehouse->id, $unit->branch_id);
        $this->assertSame('CANCELADO', Transfer::findOrFail($transferId)->status);
    }

    public function test_exit_rejects_duplicated_units(): void
    {
        $unit = $this->createUnit(['serial' => 'SN-EX-DUP', 'is_approved' => true]);

        $this->actingAs($this->admin, 'api')
            ->postJson('/api/inventory-exits', [
                'code' => 'SAL-DUP-01',
                'branch_id' => $this->warehouse->id,
                'type' => 'VENTA',
                'items' => [
                    ['inventory_unit_id' => $unit->id],
                    ['inventory_unit_id' => $unit->id],
                ],
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['items']);
    }

    public function test_sale_requires_an_approved_available_unit(): void
    {
        $unapproved = $this->createUnit(['serial' => 'SN-EX-UNAPPROVED', 'is_approved' => false]);
        $testing = $this->createUnit([
            'serial' => 'SN-EX-TESTING',
            'status' => 'EN_TESTEO',
            'is_approved' => true,
        ]);

        foreach ([['SAL-UNAPP-01', $unapproved], ['SAL-TEST-01', $testing]] as [$code, $unit]) {
            $this->actingAs($this->admin, 'api')
                ->postJson('/api/inventory-exits', [
                    'code' => $code,
                    'branch_id' => $this->warehouse->id,
                    'type' => 'VENTA',
                    'items' => [['inventory_unit_id' => $unit->id]],
                ])
                ->assertUnprocessable()
                ->assertJsonValidationErrors(['items']);
        }
    }

    public function test_cancelling_an_exit_restores_the_previous_unit_status(): void
    {
        $unit = $this->createUnit([
            'serial' => 'SN-EX-CANCEL',
            'status' => 'DISPONIBLE_CON_DETALLE',
            'is_approved' => true,
        ]);

        $response = $this->actingAs($this->admin, 'api')->postJson('/api/inventory-exits', [
            'code' => 'SAL-CANCEL-01',
            'branch_id' => $this->warehouse->id,
            'type' => 'VENTA',
            'client_name' => 'Cliente Prueba',
            'items' => [['inventory_unit_id' => $unit->id, 'sale_price' => 3000]],
        ]);

        $response->assertCreated();
        $exitId = $response->json('data.id');
        $this->assertSame('VENDIDO', $unit->fresh()->status);

        $this->actingAs($this->admin, 'api')
            ->postJson("/api/inventory-exits/{$exitId}/cancel")
            ->assertOk();

        $unit->refresh();
        $this->assertSame('DISPONIBLE_CON_DETALLE', $unit->status);
        $this->assertSame('ANULADO', InventoryExit::findOrFail($exitId)->status);
    }

    public function test_testing_process_directly_approves_available_unit_under_opcion_a(): void
    {
        $response = $this->actingAs($this->admin, 'api')->postJson('/api/testing/process', [
            'serial' => 'SN-TEST-APPROVE',
            'product_id' => $this->product->id,
            'branch_id' => $this->warehouse->id,
            'condition_grade' => 'A',
            'status' => 'DISPONIBLE',
            'cpu' => 'Intel Core i5',
            'ram_gb' => 16,
            'storage_capacity' => '512GB',
        ]);

        $response->assertOk();

        $unit = InventoryUnit::where('serial', 'SN-TEST-APPROVE')->firstOrFail();
        $this->assertTrue((bool) $unit->is_approved);
        $this->assertNotNull($unit->approved_at);

        $this->actingAs($this->admin, 'api')
            ->getJson('/api/testing/stats')
            ->assertOk()
            ->assertJsonPath('stats.available_today', 1)
            ->assertJsonPath('stats.pending_approval_today', 0);

        $this->assertDatabaseHas('stock_movements', [
            'inventory_unit_id' => $unit->id,
            'movement_type' => 'TESTEO_INICIAL',
        ]);

        $this->actingAs($this->admin, 'api')
            ->getJson("/api/inventory-units/{$unit->id}/movements")
            ->assertOk()
            ->assertJsonCount(1, 'data.movements');
    }

    public function test_testing_reject_keeps_the_unit_unapproved_and_records_the_reason(): void
    {
        $unit = $this->createUnit(['serial' => 'SN-TEST-REJECT', 'status' => 'DISPONIBLE']);
        $unit->update(['tested_at' => now()]);

        $this->actingAs($this->admin, 'api')
            ->postJson("/api/testing/{$unit->id}/reject", ['reason' => 'Pantalla con rayones profundos'])
            ->assertOk()
            ->assertJsonPath('data.is_approved', false);

        $unit->refresh();
        $this->assertFalse((bool) $unit->is_approved);
        $this->assertStringContainsString('Pantalla con rayones profundos', $unit->details);
    }

    public function test_testing_rejects_a_serial_registered_for_another_model(): void
    {
        $this->createUnit(['serial' => 'SN-OTHER-MODEL', 'product_id' => $this->otherProduct->id]);

        $this->actingAs($this->admin, 'api')
            ->postJson('/api/testing/process', [
                'serial' => 'SN-OTHER-MODEL',
                'product_id' => $this->product->id,
                'branch_id' => $this->warehouse->id,
                'condition_grade' => 'A',
                'status' => 'DISPONIBLE',
                'cpu' => 'Intel Core i5',
                'ram_gb' => 16,
                'storage_capacity' => '512GB',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['serial']);
    }

    public function test_testing_blocks_terminal_statuses(): void
    {
        $this->createUnit(['serial' => 'SN-TERMINAL', 'status' => 'VENDIDO']);

        $this->actingAs($this->admin, 'api')
            ->postJson('/api/testing/process', [
                'serial' => 'SN-TERMINAL',
                'product_id' => $this->product->id,
                'branch_id' => $this->warehouse->id,
                'condition_grade' => 'A',
                'status' => 'DISPONIBLE',
                'cpu' => 'Intel Core i5',
                'ram_gb' => 16,
                'storage_capacity' => '512GB',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['serial']);
    }

    private function seedPermissions(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $email = config('app.initial_admin_email');
        $password = config('app.initial_admin_password');

        config([
            'app.initial_admin_email' => null,
            'app.initial_admin_password' => null,
        ]);

        $this->seed(PermissionsDemoSeeder::class);

        config([
            'app.initial_admin_email' => $email,
            'app.initial_admin_password' => $password,
        ]);

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    private function createProduct(Brand $brand, Category $category, string $model, string $slug, string $sku): Product
    {
        return Product::create([
            'brand_id' => $brand->id,
            'category_id' => $category->id,
            'model_name' => $model,
            'slug' => $slug,
            'sku_base' => $sku,
            'commercial_tier' => 'Empresarial',
            'form_factor' => 'Laptop',
            'specs' => ['screen_size' => '14"'],
            'is_active' => true,
        ]);
    }

    private function createUnit(array $attributes = []): InventoryUnit
    {
        return InventoryUnit::create(array_merge([
            'product_id' => $this->product->id,
            'branch_id' => $this->warehouse->id,
            'serial' => 'SN-' . uniqid(),
            'condition_grade' => 'A',
            'status' => 'DISPONIBLE',
            'is_approved' => false,
        ], $attributes));
    }
}
