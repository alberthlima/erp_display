<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Brand;
use App\Models\Category;
use App\Models\InventoryBatch;
use App\Models\InventoryExit;
use App\Models\InventoryUnit;
use App\Models\Product;
use App\Models\Transfer;
use App\Models\User;
use Database\Seeders\PermissionsDemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class InventoryMovementTest extends TestCase
{
    use RefreshDatabase;

    private User $user;
    private Branch $warehouseA;
    private Branch $storeB;
    private Product $product;

    protected function setUp(): void
    {
        parent::setUp();

        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $this->seed(PermissionsDemoSeeder::class);

        $this->user = User::factory()->create();
        $this->user->assignRole('Super-Admin');
        $this->actingAs($this->user, 'api');

        $brand = Brand::create(['name' => 'Lenovo', 'slug' => 'lenovo', 'is_active' => true]);
        $category = Category::create(['code' => 'LAP', 'name' => 'Laptops', 'slug' => 'laptops', 'is_active' => true]);

        $this->warehouseA = Branch::create([
            'code' => 'DEP-C',
            'name' => 'Depósito Calatayud',
            'type' => 'warehouse',
            'city' => 'Cochabamba',
            'is_active' => true,
        ]);

        $this->storeB = Branch::create([
            'code' => 'LP T1',
            'name' => 'Tienda La Paz 1',
            'type' => 'store',
            'city' => 'La Paz',
            'is_active' => true,
        ]);

        $this->product = Product::create([
            'brand_id' => $brand->id,
            'category_id' => $category->id,
            'model_name' => 'ThinkPad T480',
            'slug' => 'thinkpad-t480',
            'sku_base' => 'TP-T480',
            'commercial_tier' => 'Empresarial',
            'form_factor' => 'Laptop',
            'specs' => ['screen_size' => '14"'],
            'is_active' => true,
        ]);
    }

    public function test_can_create_batch_and_preload_serials(): void
    {
        $batchResponse = $this->postJson('/api/inventory-batches', [
            'code' => 'LOT-2026-001',
            'supplier' => 'Alison Import Miami',
            'branch_id' => $this->warehouseA->id,
            'expected_quantity' => 2,
            'total_cost' => 4000.00,
            'notes' => 'Lote de prueba',
        ]);

        $batchResponse->assertStatus(201);
        $batchId = $batchResponse->json('data.id');

        $serialResponse = $this->postJson("/api/inventory-batches/{$batchId}/serials", [
            'product_id' => $this->product->id,
            'serials' => ['SN-T480-01', 'SN-T480-02'],
        ]);

        $serialResponse->assertStatus(200);
        $this->assertEquals(2, $serialResponse->json('created'));

        $this->assertDatabaseHas('inventory_units', [
            'serial' => 'SN-T480-01',
            'batch_id' => $batchId,
            'branch_id' => $this->warehouseA->id,
            'status' => 'EN_TESTEO',
        ]);
    }

    public function test_can_create_transfer_ship_and_receive(): void
    {
        $unit = InventoryUnit::create([
            'product_id' => $this->product->id,
            'branch_id' => $this->warehouseA->id,
            'serial' => 'SN-TRANS-01',
            'condition_grade' => 'A',
            'status' => 'DISPONIBLE',
        ]);

        // 1. Crear traspaso y despachar
        $transferResponse = $this->postJson('/api/transfers', [
            'code' => 'TRASP-001',
            'from_branch_id' => $this->warehouseA->id,
            'to_branch_id' => $this->storeB->id,
            'unit_ids' => [$unit->id],
            'dispatch_now' => true,
        ]);

        $transferResponse->assertStatus(201);
        $transferId = $transferResponse->json('data.id');

        $unit->refresh();
        $this->assertEquals('EN_TRANSITO', $unit->status);

        // 2. Recibir traspaso en Tienda B
        $receiveResponse = $this->postJson("/api/transfers/{$transferId}/receive");
        $receiveResponse->assertStatus(200);

        $unit->refresh();
        $this->assertEquals('DISPONIBLE', $unit->status);
        $this->assertEquals($this->storeB->id, $unit->branch_id);
    }

    public function test_can_create_inventory_exit_for_sale(): void
    {
        $unit = InventoryUnit::create([
            'product_id' => $this->product->id,
            'branch_id' => $this->storeB->id,
            'serial' => 'SN-SALE-01',
            'condition_grade' => 'A',
            'status' => 'DISPONIBLE',
            'is_approved' => true,
        ]);

        $exitResponse = $this->postJson('/api/inventory-exits', [
            'code' => 'SAL-2026-001',
            'branch_id' => $this->storeB->id,
            'type' => 'VENTA',
            'client_name' => 'Juan Perez',
            'client_document' => '1234567 LP',
            'items' => [
                [
                    'inventory_unit_id' => $unit->id,
                    'sale_price' => 2800.00,
                    'warranty_months' => 24,
                ],
            ],
        ]);

        $exitResponse->assertStatus(201);
        $unit->refresh();
        $this->assertEquals('VENDIDO', $unit->status);
    }
}
