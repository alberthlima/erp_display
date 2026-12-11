<?php

namespace Tests\Feature;

use App\Models\Brand;
use App\Models\Category;
use App\Models\Product;
use App\Models\User;
use Database\Seeders\PermissionsDemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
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

    private function laptopCategory(): Category
    {
        $category = Category::create([
            'code' => 'LAPTOPS',
            'name' => 'Laptops',
            'slug' => 'laptops',
            'attributes_schema' => [
                ['key' => 'screen_size', 'label' => 'Pulgadas', 'type' => 'select', 'options' => ['14.0"', '15.6"'], 'required' => true],
                ['key' => 'is_touch', 'label' => 'Táctil', 'type' => 'boolean'],
                ['key' => 'ports', 'label' => 'Puertos', 'type' => 'multiselect', 'options' => ['HDMI', 'USB-C']],
            ],
            'variant_schema' => [
                ['key' => 'cpu', 'label' => 'CPU', 'type' => 'combobox'],
                ['key' => 'ram_gb', 'label' => 'RAM', 'type' => 'select', 'options' => ['8', '16', '32']],
                ['key' => 'storage_capacity', 'label' => 'Disco', 'type' => 'combobox'],
            ],
        ]);

        return $category;
    }

    private function product(Category $category, string $name = 'ThinkPad T490'): Product
    {
        $brand = Brand::firstOrCreate(['name' => 'Lenovo'], ['slug' => 'lenovo']);

        return Product::create([
            'brand_id' => $brand->id,
            'category_id' => $category->id,
            'model_name' => $name,
            'slug' => str($name)->slug(),
            'specs' => ['screen_size' => '14.0"'],
        ]);
    }

    public function test_can_create_product_with_valid_dynamic_specs(): void
    {
        $admin = $this->createAdminUser();
        $category = $this->laptopCategory();
        $brand = Brand::create(['name' => 'HP', 'slug' => 'hp']);

        $this->actingAs($admin, 'api')->postJson('/api/products', [
            'brand_id' => $brand->id,
            'category_id' => $category->id,
            'model_name' => 'EliteBook 840 G6',
            'specs' => ['screen_size' => '14.0"', 'is_touch' => false, 'ports' => ['HDMI', 'USB-C']],
        ])->assertCreated()
            ->assertJsonPath('data.specs.screen_size', '14.0"')
            ->assertJsonPath('data.category.warranties.A', 24);

        $this->assertEquals(['HDMI', 'USB-C'], Product::first()->specs['ports']);
    }

    public function test_rejects_invalid_unknown_or_missing_specs(): void
    {
        $admin = $this->createAdminUser();
        $category = $this->laptopCategory();
        $brand = Brand::create(['name' => 'HP', 'slug' => 'hp']);
        $base = ['brand_id' => $brand->id, 'category_id' => $category->id, 'model_name' => 'X'];

        // Opción fuera de la lista
        $this->actingAs($admin, 'api')->postJson('/api/products', $base + ['specs' => ['screen_size' => '99"']])
            ->assertUnprocessable()->assertJsonValidationErrors('specs.screen_size');

        // Campo requerido ausente
        $this->actingAs($admin, 'api')->postJson('/api/products', $base + ['specs' => ['is_touch' => true]])
            ->assertUnprocessable()->assertJsonValidationErrors('specs.screen_size');

        // Clave que la plantilla no define
        $this->actingAs($admin, 'api')->postJson('/api/products', $base + ['specs' => ['screen_size' => '14.0"', 'foo' => 'bar']])
            ->assertUnprocessable()->assertJsonValidationErrors('specs');

        $this->assertDatabaseCount('products', 0);
    }

    public function test_variant_is_pure_hardware_and_dedupes_by_signature(): void
    {
        $admin = $this->createAdminUser();
        $product = $this->product($this->laptopCategory());

        $payload = [
            'product_id' => $product->id,
            'cpu' => 'Intel Core i5-8365U',
            'ram_gb' => 16,
            'storage_capacity' => '256GB',
            'prices' => [['grade' => 'A', 'price' => 3800], ['grade' => 'B', 'price' => 3400]],
        ];

        $this->actingAs($admin, 'api')->postJson('/api/variants', $payload)
            ->assertCreated()
            ->assertJsonPath('data.ram_gb', 16)
            ->assertJsonPath('data.prices.A', 3800)
            ->assertJsonPath('data.prices.B', 3400)
            ->assertJsonMissingPath('data.condition_grade')
            ->assertJsonMissingPath('data.warranty_months');

        // Misma combinación (distinto formato) → rechazada
        $this->actingAs($admin, 'api')->postJson('/api/variants', ['cpu' => ' intel core i5-8365u '] + $payload)
            ->assertUnprocessable()->assertJsonValidationErrors('variant');

        // RAM fuera de la plantilla
        $this->actingAs($admin, 'api')->postJson('/api/variants', ['ram_gb' => 12] + $payload)
            ->assertUnprocessable()->assertJsonValidationErrors('ram_gb');

        $this->assertDatabaseCount('product_variants', 1);
    }

    public function test_price_matrix_can_be_read_and_updated(): void
    {
        $admin = $this->createAdminUser();
        $product = $this->product($this->laptopCategory());

        $variantId = $this->actingAs($admin, 'api')->postJson('/api/variants', [
            'product_id' => $product->id, 'cpu' => 'i5', 'ram_gb' => 8,
        ])->assertCreated()->json('data.id');

        $this->actingAs($admin, 'api')->putJson("/api/products/{$product->id}/price-matrix", [
            'prices' => [
                ['variant_id' => $variantId, 'grade' => 'A', 'price' => 3700],
                ['variant_id' => $variantId, 'grade' => 'C', 'price' => 3000],
            ],
        ])->assertOk()
            ->assertJsonPath('data.variants.0.prices.A', 3700)
            ->assertJsonPath('data.variants.0.prices.B', null)
            ->assertJsonPath('data.grades.0.warranty_months', 24)
            ->assertJsonPath('data.grades.2.publish_web', false);

        // Variante ajena al producto
        $other = $this->product($product->category, 'Otro Modelo');
        $foreign = $this->actingAs($admin, 'api')->postJson('/api/variants', ['product_id' => $other->id, 'cpu' => 'i7'])
            ->json('data.id');

        $this->actingAs($admin, 'api')->putJson("/api/products/{$product->id}/price-matrix", [
            'prices' => [['variant_id' => $foreign, 'grade' => 'A', 'price' => 1]],
        ])->assertUnprocessable();
    }

    public function test_product_warranty_override_beats_category_rule(): void
    {
        $category = $this->laptopCategory();
        $product = $this->product($category);

        $this->assertEquals(12, $product->calculateWarrantyForGrade('B'));

        $product->update(['warranty_override_months' => 36]);
        $this->assertEquals(36, $product->fresh('category')->calculateWarrantyForGrade('B'));
    }

    public function test_ai_suggest_returns_503_when_n8n_is_not_configured(): void
    {
        config()->set('services.n8n.enrich_webhook_url', null);

        $admin = $this->createAdminUser();
        $category = $this->laptopCategory();
        $brand = \App\Models\Brand::create(['name' => 'Lenovo', 'slug' => 'lenovo']);

        $response = $this->actingAs($admin, 'api')->postJson('/api/products/ai-suggest', [
            'model_name' => 'ThinkPad T490',
            'brand_id' => $brand->id,
            'category_id' => $category->id,
        ]);

        $response->assertStatus(503)
            ->assertJsonPath('error_code', 'N8N_NOT_CONFIGURED');
    }

    public function test_ai_suggest_returns_503_when_n8n_fails_without_fallback_data(): void
    {
        $admin = $this->createAdminUser();
        $category = $this->laptopCategory();
        $brand = Brand::create(['name' => 'HP', 'slug' => 'hp']);

        config()->set('services.n8n.enrich_webhook_url', 'https://n8n.test/webhook/enrich-hardware');

        Http::fake([
            'https://n8n.test/webhook/enrich-hardware' => Http::response('Bad Gateway', 502),
        ]);

        $response = $this->actingAs($admin, 'api')->postJson('/api/products/ai-suggest', [
            'model_name' => 'EliteBook 840 G7',
            'brand_id' => $brand->id,
            'category_id' => $category->id,
        ]);

        $response->assertStatus(503)
            ->assertJsonPath('error_code', 'N8N_HTTP_ERROR')
            ->assertJsonMissingPath('data.commercial_description');
    }

    public function test_ai_suggest_returns_warning_when_model_does_not_exist(): void
    {
        $admin = $this->createAdminUser();
        $category = $this->laptopCategory();
        $brand = Brand::create(['name' => 'Apple', 'slug' => 'apple']);

        config()->set('services.n8n.enrich_webhook_url', 'https://n8n.test/webhook/enrich-hardware');

        Http::fake([
            'https://n8n.test/webhook/enrich-hardware' => Http::response([
                'success' => true,
                'data' => [
                    'model_exists' => false,
                    'model_warning' => 'El modelo MacBook Air 11-2024 no existe en el catálogo oficial de Apple.',
                    'canonical_model' => null,
                    'commercial_description' => null,
                    'specs' => [],
                ],
            ], 200),
        ]);

        $response = $this->actingAs($admin, 'api')->postJson('/api/products/ai-suggest', [
            'model_name' => 'MACBOOK AIR 11-2024',
            'brand_id' => $brand->id,
            'category_id' => $category->id,
        ]);

        $response->assertOk()
            ->assertJsonPath('data.model_exists', false)
            ->assertJsonPath('data.commercial_description', null)
            ->assertJsonPath('data.specs', []);
    }

    public function test_price_matrix_supports_separate_bob_and_pen_currencies(): void
    {
        $admin = $this->createAdminUser();
        $category = $this->laptopCategory();
        $product = $this->product($category, 'ThinkPad T14 Gen 2');
        $variant = \App\Models\ProductVariant::create([
            'product_id' => $product->id,
            'sku' => 'LENO-T14-G2-I5-16',
            'cpu' => 'Core i5 11va',
            'ram_gb' => 16,
            'storage_capacity' => '512GB',
            'storage_type' => 'SSD NVMe',
        ]);

        $this->actingAs($admin, 'api')->putJson("/api/products/{$product->id}/price-matrix", [
            'currency' => 'BOB',
            'prices' => [['variant_id' => $variant->id, 'grade' => 'A', 'price' => 4200]],
        ])->assertOk()->assertJsonPath('data.currency', 'BOB');

        $this->actingAs($admin, 'api')->putJson("/api/products/{$product->id}/price-matrix", [
            'currency' => 'PEN',
            'prices' => [['variant_id' => $variant->id, 'grade' => 'A', 'price' => 1850]],
        ])->assertOk()->assertJsonPath('data.currency', 'PEN');

        $this->actingAs($admin, 'api')->getJson("/api/products/{$product->id}/price-matrix?currency=BOB")
            ->assertOk()
            ->assertJsonPath('data.variants.0.prices.A', 4200);

        $this->actingAs($admin, 'api')->getJson("/api/products/{$product->id}/price-matrix?currency=PEN")
            ->assertOk()
            ->assertJsonPath('data.variants.0.prices.A', 1850);
    }

    public function test_ai_suggest_uses_n8n_webhook_with_token_and_sanitizes_unknown_specs(): void
    {
        $admin = $this->createAdminUser();
        $category = $this->laptopCategory();
        $brand = Brand::create(['name' => 'Dell', 'slug' => 'dell']);

        config()->set('services.n8n.enrich_webhook_url', 'https://n8n.test/webhook/enrich-hardware');
        config()->set('services.n8n.enrich_webhook_token', 'secret-token-123');

        Http::fake([
            'https://n8n.test/webhook/enrich-hardware' => Http::response([
                'success' => true,
                'data' => [
                    'canonical_model' => 'Latitude 5420',
                    'commercial_tier' => 'Alta / Workstation',
                    'commercial_description' => 'Descripción oficial corporativa Dell Latitude 5420.',
                    'official_url' => 'https://www.dell.com/latitude-5420',
                    'specs' => [
                        'screen_size' => '14.0"',
                        'is_touch' => true,
                        'ports' => ['HDMI', 'VGA_NO_VALIDO'],
                        'invented_key' => 'basura',
                    ],
                ],
            ], 200),
        ]);

        $response = $this->actingAs($admin, 'api')->postJson('/api/products/ai-suggest', [
            'model_name' => '5420',
            'brand_id' => $brand->id,
            'category_id' => $category->id,
        ]);

        $response->assertOk()
            ->assertJsonPath('data.source', 'n8n_ai')
            ->assertJsonPath('data.canonical_model', 'Latitude 5420')
            ->assertJsonPath('data.commercial_tier', 'Alta / Workstation')
            ->assertJsonPath('data.specs.screen_size', '14.0"')
            ->assertJsonPath('data.specs.is_touch', true)
            ->assertJsonPath('data.specs.ports', ['HDMI']);

        $this->assertArrayNotHasKey('invented_key', $response->json('data.specs'));

        Http::assertSent(fn ($req) => $req->hasHeader('X-ERP-Token', 'secret-token-123'));
    }

    public function test_update_appends_and_removes_gallery_images_incrementally_and_clears_warranty(): void
    {
        Storage::fake('public');

        $admin = $this->createAdminUser();
        $category = $this->laptopCategory();
        $product = $this->product($category, 'ThinkPad X1 Carbon');
        $product->update([
            'warranty_override_months' => 36,
            'official_images' => ['products/gallery/existing1.jpg', 'products/gallery/existing2.jpg'],
        ]);
        Storage::disk('public')->put('products/gallery/existing1.jpg', 'img1');
        Storage::disk('public')->put('products/gallery/existing2.jpg', 'img2');

        $tinyPng = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==');
        $newImg = UploadedFile::fake()->createWithContent('extra.png', $tinyPng);

        $response = $this->actingAs($admin, 'api')->post("/api/products/{$product->id}", [
            'warranty_override_months' => '',
            'delete_gallery_urls' => [Storage::disk('public')->url('products/gallery/existing1.jpg')],
            'gallery' => [$newImg],
        ]);

        $response->assertOk()
            ->assertJsonPath('data.warranty_override_months', null);

        $fresh = $product->fresh();
        $this->assertNull($fresh->warranty_override_months);
        $this->assertCount(2, $fresh->official_images);
        $this->assertContains('products/gallery/existing2.jpg', $fresh->official_images);
        Storage::disk('public')->assertMissing('products/gallery/existing1.jpg');
        Storage::disk('public')->assertExists('products/gallery/existing2.jpg');
    }

    private function createAdminUser(): User
    {
        $user = User::factory()->create(['email' => 'admin@test.local', 'state' => 1]);
        $user->assignRole('Super-Admin');

        return $user;
    }
}
