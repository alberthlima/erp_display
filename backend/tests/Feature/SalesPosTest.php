<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Brand;
use App\Models\Category;
use App\Models\Customer;
use App\Models\InventoryUnit;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Sale;
use App\Models\SaleReturn;
use App\Models\StockMovement;
use App\Models\User;
use App\Models\VariantPrice;
use App\Models\WarrantyClaim;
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

        foreach (['listar_ventas', 'registrar_ventas', 'anular_ventas', 'listar_devoluciones', 'registrar_devoluciones', 'gestionar_garantias'] as $perm) {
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
                'notes' => 'Autorizado por Gerencia',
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

    /**
     * Helper para crear escenario base (usuario admin, sucursal BOB y unidades vendibles).
     */
    private function createPosFixture(array $unitPrices): array
    {
        $adminRole = Role::firstOrCreate(['name' => 'Super-Admin', 'guard_name' => 'api']);
        $adminRole->givePermissionTo([
            'listar_ventas',
            'registrar_ventas',
            'anular_ventas',
            'listar_devoluciones',
            'registrar_devoluciones',
            'gestionar_garantias',
        ]);

        $admin = User::factory()->create(['state' => 1]);
        $admin->assignRole($adminRole);

        $branch = Branch::create([
            'code' => 'LPZ-ACCT-' . rand(100, 999),
            'name' => 'La Paz Contable',
            'city' => 'La Paz',
            'type' => 'store',
            'currency' => 'BOB',
            'is_active' => true,
        ]);

        $brand = Brand::create(['name' => 'DELL', 'slug' => 'dell-' . rand(100, 999), 'is_active' => true]);
        $category = Category::create(['name' => 'Laptops', 'code' => 'LAP-' . rand(10, 99), 'slug' => 'laptops-' . rand(100, 999), 'is_active' => true]);
        $product = Product::create([
            'brand_id' => $brand->id,
            'category_id' => $category->id,
            'model_name' => 'LATITUDE 5420',
            'sku_base' => 'DELL-LAT-5420-' . rand(100, 999),
            'slug' => 'dell-lat-5420-' . rand(100, 999),
            'is_active' => true,
        ]);

        $units = [];
        foreach ($unitPrices as $idx => $price) {
            $variant = ProductVariant::create([
                'product_id' => $product->id,
                'sku' => 'SKU-ACCT-' . $idx . '-' . rand(1000, 9999),
                'cpu' => 'I5 11VA GEN-' . ($idx + 1),
                'ram_gb' => 8 * ($idx + 1),
                'storage_capacity' => '256GB',
                'storage_type' => 'SSD NVMe',
                'is_active' => true,
            ]);

            VariantPrice::create([
                'variant_id' => $variant->id,
                'grade' => 'B',
                'currency' => 'BOB',
                'price' => $price,
            ]);

            $units[] = InventoryUnit::create([
                'product_id' => $product->id,
                'variant_id' => $variant->id,
                'branch_id' => $branch->id,
                'serial' => 'SN-ACCT-' . $idx . '-' . rand(1000, 9999),
                'condition_grade' => 'B',
                'status' => 'DISPONIBLE',
                'is_approved' => true,
            ]);
        }

        return [$admin, $branch, $units];
    }

    public function test_same_day_sale_and_cash_refund_yields_zero_net_and_month_total(): void
    {
        [$admin, $branch, $units] = $this->createPosFixture([3000]);
        $date = now()->startOfMonth()->addDays(5)->toDateString();

        $saleRes = $this->actingAs($admin, 'api')->postJson('/api/sales', [
            'branch_id' => $branch->id,
            'sale_date' => $date,
            'customer_name' => 'Cliente Devolucion',
            'payment_method' => 'EFECTIVO',
            'items' => [['inventory_unit_id' => $units[0]->id, 'sale_price' => 3000]],
        ]);
        $saleRes->assertCreated();
        $saleId = $saleRes->json('data.id');

        $retRes = $this->actingAs($admin, 'api')->postJson('/api/sale-returns', [
            'source_type' => 'SALE',
            'sale_id' => $saleId,
            'return_date' => $date,
            'refund_method' => 'EFECTIVO',
            'reason' => 'Cliente desistio mismo dia',
            'items' => [[
                'inventory_unit_id' => $units[0]->id,
                'refund_amount' => 3000,
                'return_branch_id' => $branch->id,
                'reentry_status' => 'EN_TESTEO',
            ]],
        ]);
        $retRes->assertCreated();

        $this->assertEquals('DEVUELTO', Sale::find($saleId)->status);

        $stats = $this->actingAs($admin, 'api')
            ->getJson("/api/sales/stats?branch_id={$branch->id}&date={$date}");

        $stats->assertOk()
            ->assertJsonPath('data.today_net_bob', 0)
            ->assertJsonPath('data.month_total_bob', 0)
            ->assertJsonPath('data.month_net_bob', 0);
    }

    public function test_same_day_sale_and_upgrade_with_credit_note_avoids_double_subtraction(): void
    {
        [$admin, $branch, $units] = $this->createPosFixture([3000, 4500]);
        $date = now()->startOfMonth()->addDays(6)->toDateString();

        $sale1 = $this->actingAs($admin, 'api')->postJson('/api/sales', [
            'branch_id' => $branch->id,
            'sale_date' => $date,
            'customer_name' => 'Cliente Upgrade',
            'payment_method' => 'EFECTIVO',
            'items' => [['inventory_unit_id' => $units[0]->id, 'sale_price' => 3000]],
        ]);
        $sale1->assertCreated();

        $claimRes = $this->actingAs($admin, 'api')->postJson('/api/warranty-claims', [
            'inventory_unit_id' => $units[0]->id,
            'received_branch_id' => $branch->id,
            'received_date' => $date,
            'claim_type' => 'HARDWARE',
            'customer_name' => 'Cliente Upgrade',
            'reported_issue' => 'Cliente solicita upgrade el mismo dia',
        ]);
        $claimRes->assertCreated();
        $claimId = $claimRes->json('data.id');

        $deliverRes = $this->actingAs($admin, 'api')->postJson("/api/warranty-claims/{$claimId}/deliver", [
            'resolution' => 'APROBADO_UPGRADE',
            'delivered_date' => $date,
            'resolution_notes' => 'Equipo en perfecto estado para upgrade',
        ]);
        $deliverRes->assertOk();
        $creditNoteId = $deliverRes->json('data.sale_return.id') ?? $deliverRes->json('credit_note.id');
        $this->assertNotNull($creditNoteId);

        $sale2 = $this->actingAs($admin, 'api')->postJson('/api/sales', [
            'branch_id' => $branch->id,
            'sale_date' => $date,
            'source_return_id' => $creditNoteId,
            'payment_method' => 'EFECTIVO',
            'items' => [['inventory_unit_id' => $units[1]->id, 'sale_price' => 4500]],
        ]);
        $sale2->assertCreated();

        $stats = $this->actingAs($admin, 'api')
            ->getJson("/api/sales/stats?branch_id={$branch->id}&date={$date}");

        $stats->assertOk()
            ->assertJsonPath('data.today_net_bob', 4500)
            ->assertJsonPath('data.month_total_bob', 4500)
            ->assertJsonPath('data.month_net_bob', 4500);
    }

    public function test_two_unit_sale_and_partial_upgrade_on_another_day_computes_exact_daily_and_monthly_net(): void
    {
        [$admin, $branch, $units] = $this->createPosFixture([3000, 2500, 4500]);
        $day1 = now()->startOfMonth()->addDays(2)->toDateString();
        $day2 = now()->startOfMonth()->addDays(7)->toDateString();

        // Dia 1: Venta de 2 equipos (3,000 + 2,500 = 5,500)
        $sale1 = $this->actingAs($admin, 'api')->postJson('/api/sales', [
            'branch_id' => $branch->id,
            'sale_date' => $day1,
            'customer_name' => 'Cliente Dos Equipos',
            'payment_method' => 'QR',
            'payment_reference' => 'QR-100',
            'items' => [
                ['inventory_unit_id' => $units[0]->id, 'sale_price' => 3000],
                ['inventory_unit_id' => $units[1]->id, 'sale_price' => 2500],
            ],
        ]);
        $sale1->assertCreated();

        // Dia 2: Upgrade parcial del equipo 1 (3,000 -> 4,500)
        $claimRes = $this->actingAs($admin, 'api')->postJson('/api/warranty-claims', [
            'inventory_unit_id' => $units[0]->id,
            'received_branch_id' => $branch->id,
            'received_date' => $day2,
            'claim_type' => 'HARDWARE',
            'customer_name' => 'Cliente Dos Equipos',
            'reported_issue' => 'Upgrade parcial de 1 equipo',
        ]);
        $claimRes->assertCreated();
        $claimId = $claimRes->json('data.id');

        $deliverRes = $this->actingAs($admin, 'api')->postJson("/api/warranty-claims/{$claimId}/deliver", [
            'resolution' => 'APROBADO_UPGRADE',
            'delivered_date' => $day2,
        ]);
        $deliverRes->assertOk();
        $creditNoteId = $deliverRes->json('data.sale_return.id') ?? $deliverRes->json('credit_note.id');

        $sale2 = $this->actingAs($admin, 'api')->postJson('/api/sales', [
            'branch_id' => $branch->id,
            'sale_date' => $day2,
            'source_return_id' => $creditNoteId,
            'payment_method' => 'EFECTIVO',
            'items' => [['inventory_unit_id' => $units[2]->id, 'sale_price' => 4500]],
        ]);
        $sale2->assertCreated();

        $stats = $this->actingAs($admin, 'api')
            ->getJson("/api/sales/stats?branch_id={$branch->id}&date={$day2}");

        $stats->assertOk()
            ->assertJsonPath('data.today_net_bob', 1500)
            ->assertJsonPath('data.month_total_bob', 7000)
            ->assertJsonPath('data.month_net_bob', 7000);
    }

    public function test_downgrade_with_credit_note_greater_than_new_sale_is_rejected_with_422(): void
    {
        [$admin, $branch, $units] = $this->createPosFixture([3200]);
        $date = now()->startOfMonth()->addDays(8)->toDateString();

        $creditNote = SaleReturn::create([
            'code' => 'DEV-2026-9901',
            'source_type' => 'SALE',
            'branch_id' => $branch->id,
            'reentry_branch_id' => $branch->id,
            'user_id' => $admin->id,
            'return_date' => $date,
            'currency' => 'BOB',
            'refund_amount' => 4000,
            'refund_method' => 'NOTA_CREDITO',
            'customer_name' => 'Cliente Downgrade',
            'reason' => 'Upgrade comercial de prueba',
            'status' => 'COMPLETADO',
        ]);

        $res = $this->actingAs($admin, 'api')->postJson('/api/sales', [
            'branch_id' => $branch->id,
            'sale_date' => $date,
            'source_return_id' => $creditNote->id,
            'payment_method' => 'NOTA_CREDITO',
            'items' => [['inventory_unit_id' => $units[0]->id, 'sale_price' => 3200]],
        ]);

        $res->assertStatus(422)
            ->assertJsonValidationErrors(['source_return_id']);

        $this->assertNull($creditNote->fresh()->consumed_by_sale_id);
        $this->assertEquals('DISPONIBLE', $units[0]->fresh()->status);
    }

    public function test_warranty_paid_service_cost_is_reflected_in_pos_cash_stats(): void
    {
        [$admin, $branch, $units] = $this->createPosFixture([3000]);
        $date = now()->startOfMonth()->addDays(9)->toDateString();

        WarrantyClaim::create([
            'code' => 'GAR-2026-8801',
            'inventory_unit_id' => $units[0]->id,
            'source_type' => 'SALE',
            'received_branch_id' => $branch->id,
            'current_branch_id' => $branch->id,
            'received_by' => $admin->id,
            'delivered_by' => $admin->id,
            'received_date' => $date,
            'delivered_date' => $date,
            'delivered_at' => now(),
            'is_within_warranty' => false,
            'claim_type' => 'HARDWARE',
            'customer_name' => 'Cliente Servicio Tecnico',
            'reported_issue' => 'Teclado danado por liquido',
            'status' => 'ENTREGADO_CON_COSTO',
            'coverage_decision' => 'NO_CUBIERTO_DANO_FISICO',
            'service_cost' => 250,
            'currency' => 'BOB',
            'payment_method' => 'QR',
            'payment_reference' => 'QR-ST-250',
        ]);

        $stats = $this->actingAs($admin, 'api')
            ->getJson("/api/sales/stats?branch_id={$branch->id}&date={$date}");

        $stats->assertOk()
            ->assertJsonPath('data.today_net_bob', 0)
            ->assertJsonPath('data.today_warranty_service_bob', 250)
            ->assertJsonPath('data.today_warranty_by_method.QR.bob', 250)
            ->assertJsonPath('data.month_warranty_service_bob', 250)
            ->assertJsonPath('data.today_cash_grand_total_bob', 250);
    }

    public function test_pos_sale_with_new_customer_and_invoice_auto_creates_customer_saves_snapshot_and_renders_pdf(): void
    {
        [$admin, $branch, $units] = $this->createPosFixture([4200]);
        $date = now()->toDateString();

        $saleRes = $this->actingAs($admin, 'api')->postJson('/api/sales', [
            'branch_id' => $branch->id,
            'sale_date' => $date,
            'customer_name' => 'Andrea Quispe',
            'customer_document' => '8345612',
            'customer_document_complement' => '1B',
            'customer_document_extension' => 'LP',
            'customer_phone' => '59177778888',
            'requires_invoice' => true,
            'invoice_tax_id' => '8345612015',
            'invoice_business_name' => 'QUISPE CONSULTORES S.R.L.',
            'invoice_email' => 'facturas@quispe.bo',
            'payment_method' => 'QR',
            'payment_reference' => 'QR-INV-01',
            'items' => [['inventory_unit_id' => $units[0]->id, 'sale_price' => 4200]],
        ]);

        $saleRes->assertCreated()
            ->assertJsonPath('data.requires_invoice', true)
            ->assertJsonPath('data.invoice_tax_id', '8345612015')
            ->assertJsonPath('data.invoice_business_name', 'QUISPE CONSULTORES S.R.L.')
            ->assertJsonPath('data.customer_document', '8345612-1B LP');

        $saleId = $saleRes->json('data.id');
        $customerId = $saleRes->json('data.customer_id');
        $this->assertNotNull($customerId);

        $this->assertDatabaseHas('customers', [
            'id' => $customerId,
            'document_number' => '8345612',
            'document_complement' => '1B',
            'document_extension' => 'LP',
            'full_name' => 'Andrea Quispe',
            'tax_id' => '8345612015',
            'business_name' => 'QUISPE CONSULTORES S.R.L.',
        ]);

        $pdfRes = $this->actingAs($admin, 'api')->get("/api/sales/{$saleId}/pdf");
        $pdfRes->assertOk()
            ->assertHeader('content-type', 'application/pdf');
    }

    public function test_pos_sale_reusing_existing_customer_and_requiring_invoice_fields(): void
    {
        [$admin, $branch, $units] = $this->createPosFixture([3500, 3600]);
        $date = now()->toDateString();

        $customer = Customer::create([
            'document_type' => 'CI',
            'document_number' => '5544332',
            'full_name' => 'Roberto Mamani',
            'phone' => '59171234567',
            'country' => 'BO',
            'is_active' => true,
        ]);

        // 1. requires_invoice = true sin NIT ni Razón Social -> 422
        $this->actingAs($admin, 'api')->postJson('/api/sales', [
            'branch_id' => $branch->id,
            'sale_date' => $date,
            'customer_id' => $customer->id,
            'requires_invoice' => true,
            'payment_method' => 'EFECTIVO',
            'items' => [['inventory_unit_id' => $units[0]->id, 'sale_price' => 3500]],
        ])->assertStatus(422)
            ->assertJsonValidationErrors(['invoice_tax_id', 'invoice_business_name']);

        // 2. Reutilizando customer_id con datos fiscales completos -> 201 sin duplicar cliente
        $okRes = $this->actingAs($admin, 'api')->postJson('/api/sales', [
            'branch_id' => $branch->id,
            'sale_date' => $date,
            'customer_id' => $customer->id,
            'customer_name' => 'Roberto Mamani',
            'customer_document' => '5544332',
            'requires_invoice' => true,
            'invoice_tax_id' => '5544332018',
            'invoice_business_name' => 'MAMANI TECH',
            'payment_method' => 'EFECTIVO',
            'items' => [['inventory_unit_id' => $units[0]->id, 'sale_price' => 3500]],
        ]);

        $okRes->assertCreated()
            ->assertJsonPath('data.customer_id', $customer->id)
            ->assertJsonPath('data.invoice_tax_id', '5544332018');

        $this->assertEquals(1, Customer::where('document_number', '5544332')->count());
        $this->assertEquals('5544332018', $customer->fresh()->tax_id);
        $this->assertEquals('MAMANI TECH', $customer->fresh()->business_name);
    }
}
