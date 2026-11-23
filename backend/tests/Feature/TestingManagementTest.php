<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Brand;
use App\Models\Category;
use App\Models\InventoryUnit;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\User;
use Database\Seeders\PermissionsDemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class TestingManagementTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $this->seed(PermissionsDemoSeeder::class);
    }

    public function test_testing_creates_variant_on_the_fly_and_assigns_unit(): void
    {
        $admin = $this->createAdminUser();
        $branch = Branch::create(['name' => 'Depósito C', 'code' => 'DEP-C', 'city' => 'La Paz', 'type' => 'warehouse']);
        $brand = Brand::create(['name' => 'Lenovo', 'slug' => 'lenovo']);
        $category = Category::create([
            'code' => 'LAPTOP',
            'name' => 'Laptops',
            'slug' => 'laptops',
            'warranty_a_months' => 24,
            'warranty_b_months' => 12,
            'warranty_c_months' => 6,
            'warranty_d_months' => 3,
            'requires_specs' => true,
        ]);

        $product = Product::create([
            'brand_id' => $brand->id,
            'category_id' => $category->id,
            'model_name' => 'ThinkPad T490',
            'slug' => 'thinkpad-t490',
            'sku_base' => 'LEN-T490',
        ]);

        // Verificar que inicialmente hay 0 variantes
        $this->assertEquals(0, ProductVariant::where('product_id', $product->id)->count());

        // 1. Técnico escanea un serial que viene con i7 / 32GB / 1TB SSD / CAT A
        $response = $this->actingAs($admin, 'api')->postJson('/api/testing/process', [
            'serial' => 'PF123456',
            'product_id' => $product->id,
            'branch_id' => $branch->id,
            'cpu' => 'Intel Core i7-8565U',
            'ram_gb' => 32,
            'storage_capacity' => '1TB',
            'storage_type' => 'SSD NVMe',
            'condition_grade' => 'A',
            'status' => 'DISPONIBLE',
            'battery_health' => 92,
        ]);

        $response->assertOk()
            ->assertJsonPath('variant_created', true)
            ->assertJsonPath('data.serial', 'PF123456')
            ->assertJsonPath('data.status', 'DISPONIBLE')
            ->assertJsonPath('data.variant.ram_gb', 32)
            ->assertJsonPath('data.variant.storage_capacity', '1TB');

        // La variante se creó automáticamente por detrás
        $this->assertEquals(1, ProductVariant::where('product_id', $product->id)->count());
        $variant = ProductVariant::where('product_id', $product->id)->first();
        $this->assertEquals(24, $variant->warranty_months); // CAT A = 24 meses

        // La unidad física existe en inventario
        $this->assertDatabaseHas('inventory_units', [
            'serial' => 'PF123456',
            'variant_id' => $variant->id,
            'condition_grade' => 'A',
            'status' => 'DISPONIBLE',
            'battery_health' => 92,
        ]);

        // 2. Técnico escanea una 2da laptop con la MISMA configuración (debe reutilizar la variante, no duplicar)
        $response2 = $this->actingAs($admin, 'api')->postJson('/api/testing/process', [
            'serial' => 'PF654321',
            'product_id' => $product->id,
            'branch_id' => $branch->id,
            'cpu' => 'Intel Core i7-8565U',
            'ram_gb' => 32,
            'storage_capacity' => '1TB',
            'storage_type' => 'SSD NVMe',
            'condition_grade' => 'A',
            'status' => 'DISPONIBLE',
        ]);

        $response2->assertOk()
            ->assertJsonPath('variant_created', false);

        // La cantidad de variantes sigue siendo 1
        $this->assertEquals(1, ProductVariant::where('product_id', $product->id)->count());
        // Pero hay 2 unidades físicas en inventario
        $this->assertEquals(2, InventoryUnit::where('variant_id', $variant->id)->count());
    }

    public function test_can_search_unit_by_serial(): void
    {
        $admin = $this->createAdminUser();

        // Buscar serial que no existe
        $response = $this->actingAs($admin, 'api')->getJson('/api/testing/search?serial=INEXISTENTE123');

        $response->assertOk()
            ->assertJsonPath('found', false)
            ->assertJsonPath('serial', 'INEXISTENTE123');
    }

    private function createAdminUser(): User
    {
        $user = User::factory()->create([
            'email' => 'admin@test.local',
            'state' => 1,
        ]);

        $user->assignRole('Super-Admin');

        return $user;
    }
}
