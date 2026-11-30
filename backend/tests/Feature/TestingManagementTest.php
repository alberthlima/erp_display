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

    public function test_testing_reuses_one_variant_across_grades_and_resolves_warranty_and_price(): void
    {
        $admin = $this->createAdminUser();
        $branch = Branch::create(['name' => 'Depósito C', 'code' => 'DEP-C', 'city' => 'La Paz', 'type' => 'warehouse']);
        $brand = Brand::create(['name' => 'Lenovo', 'slug' => 'lenovo']);
        $category = Category::create(['code' => 'LAPTOP', 'name' => 'Laptops', 'slug' => 'laptops']);
        \App\Models\WarrantyRule::create([
            'category_id' => $category->id,
            'condition_grade' => 'B',
            'hardware_months' => 18,
            'priority' => 10,
            'is_active' => true,
        ]);

        $product = Product::create([
            'brand_id' => $brand->id,
            'category_id' => $category->id,
            'model_name' => 'ThinkPad T490',
            'slug' => 'thinkpad-t490',
            'sku_base' => 'LEN-T490',
        ]);

        $this->assertEquals(0, ProductVariant::count());

        $base = [
            'product_id' => $product->id,
            'branch_id' => $branch->id,
            'cpu' => 'Intel Core i7-8565U',
            'ram_gb' => 32,
            'storage_capacity' => '1TB',
            'storage_type' => 'SSD NVMe',
            'status' => 'DISPONIBLE',
        ];

        // 1. Primera unidad CAT A: crea la variante al vuelo
        $this->actingAs($admin, 'api')->postJson('/api/testing/process', $base + [
            'serial' => 'PF123456', 'condition_grade' => 'A', 'battery_health' => 92,
        ])->assertOk()
            ->assertJsonPath('variant_created', true)
            ->assertJsonPath('data.variant.ram_gb', 32)
            ->assertJsonPath('data.warranty_months', 24)
            ->assertJsonPath('data.price', null);

        $variant = ProductVariant::firstOrFail();

        // 2. Misma configuración pero CAT B: reutiliza la MISMA variante (el CAT no la multiplica)
        $this->actingAs($admin, 'api')->postJson('/api/testing/process', $base + [
            'serial' => 'PF123457', 'condition_grade' => 'B',
        ])->assertOk()
            ->assertJsonPath('variant_created', false)
            ->assertJsonPath('data.warranty_months', 18)
            ->assertJsonPath('data.publish_web', true);

        $this->assertEquals(1, ProductVariant::count());
        $this->assertEquals(2, InventoryUnit::where('variant_id', $variant->id)->count());

        // 3. Al fijar el precio en la matriz, las unidades existentes lo reflejan sin tocar cada una
        $this->actingAs($admin, 'api')->putJson("/api/products/{$product->id}/price-matrix", [
            'prices' => [['variant_id' => $variant->id, 'grade' => 'A', 'price' => 5200]],
        ])->assertOk();

        $this->actingAs($admin, 'api')->getJson('/api/testing/search?serial=PF123456')
            ->assertOk()
            ->assertJsonPath('data.price', 5200);

        // 4. Disco distinto → nueva variante
        $this->actingAs($admin, 'api')->postJson('/api/testing/process', array_merge($base, [
            'storage_capacity' => '512GB', 'serial' => 'PF123458', 'condition_grade' => 'A',
        ]))->assertOk()->assertJsonPath('variant_created', true);

        $this->assertEquals(2, ProductVariant::count());
    }

    private function createAdminUser(): User
    {
        $user = User::factory()->create(['email' => 'admin@test.local', 'state' => 1]);
        $user->assignRole('Super-Admin');

        return $user;
    }
}
