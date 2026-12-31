<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Brand;
use App\Models\Category;
use App\Models\InventoryUnit;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\UnitReservation;
use App\Models\User;
use App\Models\VariantPrice;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class ReservationManagementTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        app()[PermissionRegistrar::class]->forgetCachedPermissions();

        foreach ([
            'listar_ventas',
            'registrar_ventas',
            'anular_ventas',
            'listar_reservas',
            'registrar_reservas',
            'cancelar_reservas',
        ] as $perm) {
            Permission::firstOrCreate(['name' => $perm, 'guard_name' => 'api']);
        }
    }

    private function createFixture(): array
    {
        $role = Role::firstOrCreate(['name' => 'Super-Admin', 'guard_name' => 'api']);
        $role->givePermissionTo([
            'listar_ventas',
            'registrar_ventas',
            'anular_ventas',
            'listar_reservas',
            'registrar_reservas',
            'cancelar_reservas',
        ]);

        $user = User::factory()->create(['state' => 1]);
        $user->assignRole($role);

        $branch = Branch::create([
            'code' => 'LPZ-RES',
            'name' => 'La Paz Reservas',
            'city' => 'La Paz',
            'type' => 'store',
            'currency' => 'BOB',
            'is_active' => true,
        ]);

        $brand = Brand::create(['name' => 'LENOVO', 'slug' => 'lenovo-res', 'is_active' => true]);
        $category = Category::create(['name' => 'Laptops', 'code' => 'LAP-R', 'slug' => 'laptops-r', 'is_active' => true]);
        $product = Product::create([
            'brand_id' => $brand->id,
            'category_id' => $category->id,
            'model_name' => 'THINKPAD T14',
            'sku_base' => 'LEN-T14-RES',
            'slug' => 'len-t14-res',
            'is_active' => true,
        ]);

        $units = [];
        foreach ([2000, 2500] as $i => $price) {
            $variant = ProductVariant::create([
                'product_id' => $product->id,
                'sku' => 'SKU-RES-' . $i,
                'cpu' => 'I5 11VA #' . $i,
                'ram_gb' => 8 * ($i + 1),
                'storage_capacity' => '256GB',
                'storage_type' => 'SSD',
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
                'serial' => 'RES-SN-00' . ($i + 1),
                'condition_grade' => 'B',
                'status' => 'DISPONIBLE',
                'is_approved' => true,
            ]);
        }

        return [$user, $branch, $units];
    }

    public function test_reservation_requires_min_deposit_locks_units_renders_pdf_and_converts_to_pos_sale(): void
    {
        [$user, $branch, $units] = $this->createFixture();
        $day1 = now()->startOfMonth()->addDays(2)->toDateString();
        $day2 = now()->startOfMonth()->addDays(5)->toDateString();

        // 1. Adelanto < 50 rechazado
        $this->actingAs($user, 'api')->postJson('/api/reservations', [
            'branch_id' => $branch->id,
            'reserved_date' => $day1,
            'customer_name' => 'Cliente Reserva',
            'deposit_amount' => 30,
            'deposit_method' => 'EFECTIVO',
            'items' => [['inventory_unit_id' => $units[0]->id, 'agreed_price' => 2000]],
        ])->assertStatus(422)->assertJsonValidationErrors(['deposit_amount']);

        // 2. Reserva de 2 equipos (2,000 + 2,500 = 4,500) con adelanto Bs 500
        $res = $this->actingAs($user, 'api')->postJson('/api/reservations', [
            'branch_id' => $branch->id,
            'reserved_date' => $day1,
            'customer_name' => 'Empresa Compradora',
            'customer_document' => '7001122',
            'customer_phone' => '59170011223',
            'deposit_amount' => 500,
            'deposit_method' => 'QR',
            'deposit_reference' => 'QR-500',
            'items' => [
                ['inventory_unit_id' => $units[0]->id, 'agreed_price' => 2000],
                ['inventory_unit_id' => $units[1]->id, 'agreed_price' => 2500],
            ],
        ]);

        $res->assertCreated()
            ->assertJsonPath('data.status', 'ACTIVA')
            ->assertJsonPath('data.total_agreed_price', 4500)
            ->assertJsonPath('data.deposit_amount', 500)
            ->assertJsonPath('data.balance_due', 4000);

        $resId = $res->json('data.id');
        $this->assertEquals('RESERVADO', $units[0]->fresh()->status);
        $this->assertEquals('RESERVADO', $units[1]->fresh()->status);

        // Boleta PDF 200
        $this->actingAs($user, 'api')
            ->get("/api/reservations/{$resId}/pdf")
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf');

        // Arqueo día 1: adelanto de Bs 500 visible en Total General Caja Hoy sin inflar ventas
        $this->actingAs($user, 'api')
            ->getJson("/api/sales/stats?branch_id={$branch->id}&date={$day1}")
            ->assertOk()
            ->assertJsonPath('data.today_net_bob', 0)
            ->assertJsonPath('data.today_reservation_deposits_bob', 500)
            ->assertJsonPath('data.today_cash_grand_total_bob', 500);

        // 3. Día 2: Convertir reserva a venta POS pagando saldo Bs 4,000 en efectivo
        $saleRes = $this->actingAs($user, 'api')->postJson('/api/sales', [
            'branch_id' => $branch->id,
            'sale_date' => $day2,
            'reservation_id' => $resId,
            'customer_name' => 'Empresa Compradora',
            'customer_document' => '7001122',
            'payment_method' => 'EFECTIVO',
            'items' => [
                ['inventory_unit_id' => $units[0]->id, 'sale_price' => 2000],
                ['inventory_unit_id' => $units[1]->id, 'sale_price' => 2500],
            ],
        ]);

        $saleRes->assertCreated()
            ->assertJsonPath('data.reservation_deposit_amount', 500)
            ->assertJsonPath('data.total', 4500);

        $this->assertEquals('CONVERTIDA', UnitReservation::find($resId)->status);
        $this->assertEquals('VENDIDO', $units[0]->fresh()->status);
        $this->assertEquals('VENDIDO', $units[1]->fresh()->status);

        // Arqueo día 2: caja del día 2 solo cuenta Bs 4,000 (saldo real), mes total = Bs 4,500
        $this->actingAs($user, 'api')
            ->getJson("/api/sales/stats?branch_id={$branch->id}&date={$day2}")
            ->assertOk()
            ->assertJsonPath('data.today_net_bob', 4000)
            ->assertJsonPath('data.month_total_bob', 4500);
    }

    public function test_cancelling_reservation_releases_units_and_records_deposit_refund(): void
    {
        [$user, $branch, $units] = $this->createFixture();
        $date = now()->toDateString();

        $res = $this->actingAs($user, 'api')->postJson('/api/reservations', [
            'branch_id' => $branch->id,
            'reserved_date' => $date,
            'customer_name' => 'Cliente Cancela',
            'deposit_amount' => 200,
            'deposit_method' => 'EFECTIVO',
            'items' => [['inventory_unit_id' => $units[0]->id, 'agreed_price' => 2000]],
        ]);
        $res->assertCreated();
        $resId = $res->json('data.id');

        $cancel = $this->actingAs($user, 'api')->postJson("/api/reservations/{$resId}/cancel", [
            'refund_method' => 'EFECTIVO',
            'refund_date' => $date,
            'cancel_reason' => 'Cliente desistio de la compra',
        ]);
        $cancel->assertOk()->assertJsonPath('data.status', 'CANCELADA');

        $this->assertEquals('DISPONIBLE', $units[0]->fresh()->status);

        // Mismo día: +200 adelanto - 200 devolución = 0 neto en caja
        $this->actingAs($user, 'api')
            ->getJson("/api/sales/stats?branch_id={$branch->id}&date={$date}")
            ->assertOk()
            ->assertJsonPath('data.today_reservation_deposits_bob', 200)
            ->assertJsonPath('data.today_reservation_refunds_bob', 200)
            ->assertJsonPath('data.today_reservation_net_bob', 0)
            ->assertJsonPath('data.today_cash_grand_total_bob', 0);
    }
}
