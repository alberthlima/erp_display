<?php

namespace Tests\Feature;

use App\Models\Brand;
use App\Models\Category;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\User;
use Database\Seeders\PermissionsDemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class ProductManagementTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $this->seed(PermissionsDemoSeeder::class);
    }

    public function test_can_list_products_with_variants_count(): void
    {
        $admin = $this->createAdminUser();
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

        ProductVariant::create([
            'product_id' => $product->id,
            'sku' => 'LEN-T490-I5-16-256-A',
            'cpu' => 'Intel Core i5-8365U',
            'ram_gb' => 16,
            'storage_capacity' => '256GB',
            'condition_grade' => 'A',
            'price' => 3800.00,
            'warranty_months' => 24,
        ]);

        $response = $this->actingAs($admin, 'api')->getJson('/api/products');

        $response->assertOk()
            ->assertJsonPath('data.data.0.model_name', 'ThinkPad T490')
            ->assertJsonPath('data.data.0.variants_count', 1);
    }

    public function test_can_create_a_product_master(): void
    {
        $admin = $this->createAdminUser();
        $brand = Brand::create(['name' => 'Dell', 'slug' => 'dell']);
        $category = Category::create([
            'code' => 'DESKTOP',
            'name' => 'PCs Desktop',
            'slug' => 'pcs-desktop',
            'warranty_a_months' => 24,
            'warranty_b_months' => 12,
            'warranty_c_months' => 6,
            'warranty_d_months' => 3,
            'requires_specs' => true,
        ]);

        $response = $this->actingAs($admin, 'api')->postJson('/api/products', [
            'brand_id' => $brand->id,
            'category_id' => $category->id,
            'model_name' => 'OptiPlex 7070 Micro',
            'sku_base' => 'DEL-OPT7070M',
            'commercial_tier' => 'Media / Corporativa',
            'form_factor' => 'Tiny / Micro',
        ]);

        $response->assertCreated()
            ->assertJsonPath('data.model_name', 'OptiPlex 7070 Micro')
            ->assertJsonPath('data.slug', 'optiplex-7070-micro');

        $this->assertDatabaseHas('products', [
            'model_name' => 'OptiPlex 7070 Micro',
            'sku_base' => 'DEL-OPT7070M',
        ]);
    }

    public function test_can_create_variant_with_auto_calculated_warranty(): void
    {
        $admin = $this->createAdminUser();
        $brand = Brand::create(['name' => 'HP', 'slug' => 'hp']);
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
            'model_name' => 'EliteBook 840 G6',
            'slug' => 'elitebook-840-g6',
            'sku_base' => 'HP-EB840G6',
        ]);

        // Crear variante CAT B (debe autocalcular 12 meses de garantía)
        $response = $this->actingAs($admin, 'api')->postJson('/api/variants', [
            'product_id' => $product->id,
            'condition_grade' => 'B',
            'cpu' => 'Intel Core i5-8265U',
            'ram_gb' => 16,
            'storage_capacity' => '256GB',
            'price' => 3200.00,
        ]);

        $response->assertCreated()
            ->assertJsonPath('data.condition_grade', 'B')
            ->assertJsonPath('data.warranty_months', 12)
            ->assertJsonPath('data.price', 3200);

        $this->assertDatabaseHas('product_variants', [
            'product_id' => $product->id,
            'condition_grade' => 'B',
            'warranty_months' => 12,
        ]);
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
