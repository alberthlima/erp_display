<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Brand;
use App\Models\Category;
use App\Models\InventoryUnit;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Transfer;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class Phase1GerenciaControlsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        app()[PermissionRegistrar::class]->forgetCachedPermissions();

        foreach ([
            'solicitar_correcciones',
            'aprobar_correcciones',
            'registrar_testing',
            'editar_ficha_tecnica',
            'listar_ficha_tecnica',
            'registrar_traspasos',
            'recibir_traspasos',
        ] as $p) {
            Permission::firstOrCreate(['name' => $p, 'guard_name' => 'api']);
        }
    }

    public function test_phase1_correction_approval_testing_timer_price_audit_and_shipping_guide(): void
    {
        $gerenciaRole = Role::firstOrCreate(['name' => 'Gerencia General', 'guard_name' => 'api']);
        $gerenciaRole->givePermissionTo(['solicitar_correcciones', 'aprobar_correcciones']);

        $vaniaRole = Role::firstOrCreate(['name' => 'Jefe de Inventario', 'guard_name' => 'api']);
        $vaniaRole->givePermissionTo([
            'solicitar_correcciones',
            'registrar_testing',
            'editar_ficha_tecnica',
            'listar_ficha_tecnica',
            'registrar_traspasos',
            'recibir_traspasos',
        ]);

        $gerencia = User::factory()->create(['name' => 'Gabriela', 'state' => 1]);
        $gerencia->assignRole($gerenciaRole);

        $vania = User::factory()->create(['name' => 'Vania', 'state' => 1]);
        $vania->assignRole($vaniaRole);

        $b1 = Branch::create(['code' => 'DEP-1', 'name' => 'Depósito Central', 'city' => 'La Paz', 'type' => 'warehouse', 'currency' => 'BOB', 'is_active' => true]);
        $b2 = Branch::create(['code' => 'SCZ-1', 'name' => 'Santa Cruz', 'city' => 'Santa Cruz', 'type' => 'store', 'currency' => 'BOB', 'is_active' => true]);
        $brand = Brand::create(['name' => 'DELL', 'slug' => 'dell', 'is_active' => true]);
        $cat = Category::create(['name' => 'Laptops', 'code' => 'LAP', 'slug' => 'laptops', 'is_active' => true]);
        $product = Product::create([
            'brand_id' => $brand->id,
            'category_id' => $cat->id,
            'model_name' => 'LATITUDE 7420',
            'sku_base' => 'DELL-LATITUDE-7420',
            'slug' => 'dell-latitude-7420',
            'is_active' => true,
        ]);
        $variant = ProductVariant::create([
            'product_id' => $product->id,
            'sku' => 'DELL-LATITUDE-7420-I5-16-256',
            'cpu' => 'I5 11VA',
            'ram' => '16GB',
            'storage' => '256GB',
            'is_active' => true,
        ]);
        $unit = InventoryUnit::create([
            'product_id' => $product->id,
            'variant_id' => $variant->id,
            'branch_id' => $b1->id,
            'serial' => 'OLD-SN-100',
            'condition_grade' => 'B',
            'status' => 'DISPONIBLE',
            'is_approved' => true,
        ]);

        // 1. Vania NO puede corregir serial directamente (403)
        $this->actingAs($vania, 'api')
            ->patchJson("/api/inventory-units/{$unit->id}/serial", [
                'new_serial' => 'NEW-SN-999',
                'reason' => 'Error de manifiesto',
            ])
            ->assertForbidden();

        // 2. Vania crea Solicitud de Correccion -> 201 PENDIENTE
        $reqRes = $this->actingAs($vania, 'api')
            ->postJson('/api/correction-requests', [
                'type' => 'CORRECCION_SERIAL',
                'inventory_unit_id' => $unit->id,
                'new_value' => 'NEW-SN-999',
                'reason' => 'Etiqueta fisica difiere del manifiesto',
            ]);
        $reqRes->assertCreated()->assertJsonPath('data.status', 'PENDIENTE');
        $reqId = $reqRes->json('data.id');

        // Vania NO puede aprobar su propia solicitud (403)
        $this->actingAs($vania, 'api')
            ->postJson("/api/correction-requests/{$reqId}/approve")
            ->assertForbidden();

        // 3. Gerencia General aprueba -> ejecuta cambio, guarda alias y audita
        $this->actingAs($gerencia, 'api')
            ->postJson("/api/correction-requests/{$reqId}/approve", [
                'review_notes' => 'Verificado con foto de etiqueta',
            ])
            ->assertOk()
            ->assertJsonPath('data.status', 'APROBADO');

        $freshUnit = $unit->fresh();
        $this->assertEquals('NEW-SN-999', $freshUnit->serial);
        $this->assertEquals('OLD-SN-100', $freshUnit->serial_alias);

        // 4. Testeo guarda tiempo individual inicio/fin por equipo
        $this->actingAs($vania, 'api')
            ->postJson('/api/testing/process', [
                'serial' => 'NEW-SN-999',
                'product_id' => $product->id,
                'branch_id' => $b1->id,
                'condition_grade' => 'B',
                'status' => 'DISPONIBLE',
                'cpu' => 'I5 11VA',
                'ram_gb' => 16,
                'storage_capacity' => '256GB',
                'testing_started_at' => now()->subSeconds(95)->toIso8601String(),
            ])
            ->assertOk();

        $this->assertGreaterThanOrEqual(90, $unit->fresh()->testing_duration_seconds);

        // 5. Cambio de precio registra auditoria en price_audit_logs
        $this->actingAs($vania, 'api')
            ->putJson("/api/products/{$product->id}/price-matrix", [
                'currency' => 'BOB',
                'prices' => [
                    ['variant_id' => $variant->id, 'grade' => 'B', 'price' => 5200],
                ],
            ])
            ->assertOk();

        $this->assertDatabaseHas('price_audit_logs', [
            'product_id' => $product->id,
            'variant_id' => $variant->id,
            'grade' => 'B',
            'currency' => 'BOB',
            'new_price' => 5200,
            'user_id' => $vania->id,
        ]);

        // 6. Traspaso con guia y transportista
        $transfer = Transfer::create([
            'code' => 'TRASP-GUIA-01',
            'from_branch_id' => $b1->id,
            'to_branch_id' => $b2->id,
            'created_by' => $vania->id,
            'status' => 'EN_TRANSITO',
        ]);

        $this->actingAs($vania, 'api')
            ->patchJson("/api/transfers/{$transfer->id}/shipping", [
                'carrier_name' => 'BOA Cargo',
                'tracking_number' => 'GUIA-77889',
                'packages_count' => 3,
                'shipping_notes' => 'Caja sellada con cinta de seguridad',
            ])
            ->assertOk()
            ->assertJsonPath('data.carrier_name', 'BOA Cargo')
            ->assertJsonPath('data.tracking_number', 'GUIA-77889')
            ->assertJsonPath('data.packages_count', 3);
    }
}
