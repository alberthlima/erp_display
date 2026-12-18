<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Brand;
use App\Models\Category;
use App\Models\InventoryUnit;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Sale;
use App\Models\StockMovement;
use App\Models\User;
use App\Models\VariantPrice;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class SalesPosTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        app()[PermissionRegistrar::class]->forgetCachedPermissions();

        foreach (['listar_ventas', 'registrar_ventas', 'anular_ventas'] as $perm) {
            Permission::firstOrCreate(['name' => $perm, 'guard_name' => 'api']);
        }
    }

    public function test_pos_catalog_sale_creation_double_sell_block_and_cancel_restoration(): void
    {
        $adminRole = Role::firstOrCreate(['name' => 'Super-Admin', 'guard_name' => 'api']);
        $adminRole->givePermissionTo(['listar_ventas', 'registrar_ventas', 'anular_ventas']);

        $sellerRole = Role::firstOrCreate(['name' => 'Sucursal / Ventas', 'guard_name' => 'api']);
        $sellerRole->givePermissionTo(['listar_ventas', 'registrar_ventas']);

        $admin = User::factory()->create(['state' => 1]);
        $admin->assignRole($adminRole);

        $seller = User::factory()->create(['state' => 1]);
        $seller->assignRole($sellerRole);

        $branch = Branch::create([
            'code' => 'LPZ-POS',
            'name' => 'La Paz POS',
            'city' => 'La Paz',
            'type' => 'store',
            'currency' => 'BOB',
            'is_active' => true,
        ]);

        $brand = Brand::create(['name' => 'DELL', 'slug' => 'dell', 'is_active' => true]);
        $category = Category::create(['name' => 'Laptops', 'code' => 'LAP', 'slug' => 'laptops', 'is_active' => true]);
        $product = Product::create([
            'brand_id' => $brand->id,
            'category_id' => $category->id,
            'model_name' => 'LATITUDE 7420',
            'sku_base' => 'DELL-LATITUDE-7420',
            'slug' => 'dell-latitude-7420',
            'is_active' => true,
        ]);

        $variant = ProductVariant::create([
            'product_id' => $product->id,
            'sku' => 'DELL-LATITUDE-7420-I7-16-256',
            'cpu' => 'I7 11VA',
            'ram' => '16GB',
            'storage' => '256GB',
            'is_active' => true,
        ]);

        VariantPrice::create([
            'variant_id' => $variant->id,
            'grade' => 'B',
            'currency' => 'BOB',
            'price' => 5190.00,
        ]);

        $sellable = InventoryUnit::create([
            'product_id' => $product->id,
            'variant_id' => $variant->id,
            'branch_id' => $branch->id,
            'serial' => 'POS-SN-001',
            'condition_grade' => 'B',
            'status' => 'DISPONIBLE_CON_DETALLE',
            'is_approved' => true,
        ]);

        $unapproved = InventoryUnit::create([
            'product_id' => $product->id,
            'variant_id' => $variant->id,
            'branch_id' => $branch->id,
            'serial' => 'POS-SN-002',
            'condition_grade' => 'B',
            'status' => 'EN_TESTEO',
            'is_approved' => false,
        ]);

        // 1. Catalogo solo muestra equipos disponibles y aprobados con su precio
        $catalogRes = $this->actingAs($seller, 'api')
            ->getJson("/api/sales/catalog?branch_id={$branch->id}");

        $catalogRes->assertOk()
            ->assertJsonPath('branch.currency', 'BOB')
            ->assertJsonCount(1, 'data.data')
            ->assertJsonPath('data.data.0.serial', 'POS-SN-001')
            ->assertJsonPath('data.data.0.effective_price', 5190);

        // 2. Vendedor registra venta con descuento
        $saleRes = $this->actingAs($seller, 'api')
            ->postJson('/api/sales', [
                'branch_id' => $branch->id,
                'customer_name' => 'Carlos Perez',
                'customer_phone' => '59170000001',
                'payment_method' => 'QR',
                'payment_reference' => 'QR-9988',
                'discount' => 190,
                'items' => [
                    ['inventory_unit_id' => $sellable->id],
                ],
            ]);

        $saleRes->assertCreated()
            ->assertJsonPath('data.currency', 'BOB')
            ->assertJsonPath('data.subtotal', 5190)
            ->assertJsonPath('data.discount', 190)
            ->assertJsonPath('data.total', 5000)
            ->assertJsonPath('data.status', 'COMPLETADO');

        $saleId = $saleRes->json('data.id');
        $this->assertEquals('VENDIDO', $sellable->fresh()->status);
        $this->assertDatabaseHas('stock_movements', [
            'inventory_unit_id' => $sellable->id,
            'movement_type' => 'VENTA',
            'from_status' => 'DISPONIBLE_CON_DETALLE',
            'to_status' => 'VENDIDO',
            'reference_type' => Sale::class,
            'reference_id' => $saleId,
        ]);

        // 3. Bloqueo de doble venta
        $doubleRes = $this->actingAs($seller, 'api')
            ->postJson('/api/sales', [
                'branch_id' => $branch->id,
                'payment_method' => 'EFECTIVO',
                'items' => [
                    ['inventory_unit_id' => $sellable->id],
                ],
            ]);
        $doubleRes->assertStatus(422);

        // 4. Vendedor sin permiso anular_ventas recibe 403
        $this->actingAs($seller, 'api')
            ->postJson("/api/sales/{$saleId}/cancel")
            ->assertForbidden();

        // 5. Admin anula la venta y la unidad vuelve exactamente a DISPONIBLE_CON_DETALLE
        $cancelRes = $this->actingAs($admin, 'api')
            ->postJson("/api/sales/{$saleId}/cancel", [
                'cancel_reason' => 'Error de cobro QR',
            ]);

        $cancelRes->assertOk()
            ->assertJsonPath('data.status', 'ANULADO');

        $this->assertEquals('DISPONIBLE_CON_DETALLE', $sellable->fresh()->status);
        $this->assertDatabaseHas('stock_movements', [
            'inventory_unit_id' => $sellable->id,
            'movement_type' => 'VENTA_ANULADA',
            'from_status' => 'VENDIDO',
            'to_status' => 'DISPONIBLE_CON_DETALLE',
            'reference_id' => $saleId,
        ]);

        // Confirmar que la unidad en EN_TESTEO sigue intacta
        $this->assertEquals('EN_TESTEO', $unapproved->fresh()->status);
    }
}
