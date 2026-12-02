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
use Illuminate\Http\UploadedFile;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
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

        // El lote pasa automaticamente a EN_TESTEO al recibir seriales
        $this->assertDatabaseHas('inventory_batches', [
            'id' => $batchId,
            'status' => 'EN_TESTEO',
            'received_quantity' => 2,
        ]);

        // Busqueda por codigo y proveedor funciona en SQLite y PostgreSQL
        $this->getJson('/api/inventory-batches?search=alison')
            ->assertOk()
            ->assertJsonPath('data.total', 1)
            ->assertJsonPath('data.data.0.code', 'LOT-2026-001');

        // Detalle devuelve las unidades del lote
        $this->getJson("/api/inventory-batches/{$batchId}")
            ->assertOk()
            ->assertJsonCount(2, 'data.units');

        // No se puede cambiar almacen ni eliminar un lote que ya tiene unidades
        $this->putJson("/api/inventory-batches/{$batchId}", [
            'branch_id' => $this->storeB->id,
        ])->assertUnprocessable()->assertJsonValidationErrors('branch_id');

        $this->deleteJson("/api/inventory-batches/{$batchId}")
            ->assertUnprocessable();

        // Finalizar lote bloquea nuevas cargas de seriales
        $this->putJson("/api/inventory-batches/{$batchId}", [
            'status' => 'FINALIZADO',
        ])->assertOk()->assertJsonPath('data.status', 'FINALIZADO');

        $this->postJson("/api/inventory-batches/{$batchId}/serials", [
            'product_id' => $this->product->id,
            'serials' => ['SN-T480-03'],
        ])->assertUnprocessable()->assertJsonValidationErrors('status');

        // Lote vacio si puede eliminarse
        $emptyBatchId = $this->postJson('/api/inventory-batches', [
            'code' => 'LOT-2026-EMPTY',
            'branch_id' => $this->warehouseA->id,
        ])->assertCreated()->json('data.id');

        $this->deleteJson("/api/inventory-batches/{$emptyBatchId}")->assertOk();
    }

    public function test_can_preview_and_commit_batch_import_from_alison_excel(): void
    {
        // Crear ficha HP EliteBook 650 G9 para probar match automático
        $hp = Brand::create(['name' => 'HP', 'slug' => 'hp', 'is_active' => true]);
        $cat = Category::first();
        $hp650 = Product::create([
            'brand_id' => $hp->id,
            'category_id' => $cat->id,
            'model_name' => 'EliteBook 650 G9',
            'slug' => 'elitebook-650-g9',
            'sku_base' => 'HP-ELITEBOOK-650-G9',
            'is_active' => true,
        ]);

        // Crear un serial previo para validar detección de duplicados
        InventoryUnit::create([
            'product_id' => $hp650->id,
            'branch_id' => $this->warehouseA->id,
            'serial' => '5CD2473Y9G',
            'condition_grade' => 'B',
            'status' => 'DISPONIBLE',
        ]);

        // Generar Excel con la estructura real de Alison (incluyendo fila de totales al final)
        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('IMPIDS- INVOICE');
        $sheet->fromArray([
            ['QTY', 'MFG', 'PART #', 'MODEL', 'CPU', 'CPUModel', 'RAM', 'HDD', 'SERIAL#', 'GRADE', 'DEFECTS'],
            [1, 'HP', '6C0Z6UT', 'ELITEBOOK 650 G9', 'CORE I5', '1245U', '16384', '256', '5CD2473Y9G', 'B', ''], // duplicado
            [1, 'HP', '6C0Z6UT', 'ELITEBOOK 650 G9', 'CORE I5', '1245U', '16384', '256', '5CD2473YBS', 'B', 'LIGHT SCRATCH/'],
            [1, 'HP', '6C0Z6UT', 'ELITEBOOK 650 G9', 'CORE I5', '1245U', '16384', '512', '5CD302G4TN', 'A', ''],
            [1, 'HP', '577W7UP', 'ZBOOK FIREFLY 14 G9', 'CORE I7', '1265U', '32768', '512', '5CG2236736', 'B', 'BASE CORNERS DENT/'],
            [4, null, null, null, null, null, null, null, null, null, null], // fila total a ignorar
        ]);

        $tempPath = tempnam(sys_get_temp_dir(), 'batch_excel_').'.xlsx';
        (new Xlsx($spreadsheet))->save($tempPath);

        $uploadedFile = new UploadedFile(
            $tempPath,
            '01 - HP 650 G9 - HP FIREFLY 14 G9 (16 Mayo LP).xlsx',
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            null,
            true
        );

        // 1. Preview calcula cantidad (4 equipos, 3 nuevos, 1 duplicado) e ignora fila de total
        $preview = $this->postJson('/api/inventory-batches/import-preview', [
            'excel_file' => $uploadedFile,
        ])->assertOk()
            ->assertJsonPath('data.summary.total_units', 4)
            ->assertJsonPath('data.summary.total_new_serials', 3)
            ->assertJsonPath('data.summary.total_duplicate_serials', 1)
            ->assertJsonPath('data.summary.total_groups', 2)
            ->assertJsonPath('data.summary.suggested_reference', '01 - HP 650 G9 - HP FIREFLY 14 G9 (16 Mayo LP)');

        $groups = $preview->json('data.groups');
        $hpGroup = collect($groups)->firstWhere('model_raw', 'ELITEBOOK 650 G9');
        $zbookGroup = collect($groups)->firstWhere('model_raw', 'ZBOOK FIREFLY 14 G9');

        $this->assertSame($hp650->id, $hpGroup['product_id']);
        $this->assertNull($zbookGroup['product_id']);

        // 2. Commit crea lote con cantidad calculada automáticamente (2 nuevos en HP, omitiendo ZBook)
        $commit = $this->postJson('/api/inventory-batches/import-commit', [
            'code' => 'LOT-2026-EXCEL',
            'branch_id' => $this->warehouseA->id,
            'reference' => '01 - HP 650 G9 (16 Mayo LP)',
            'groups' => [
                [
                    'action' => 'IMPORT',
                    'product_id' => $hp650->id,
                    'rows' => $hpGroup['rows'],
                ],
                [
                    'action' => 'SKIP',
                    'product_id' => null,
                    'rows' => $zbookGroup['rows'],
                ],
                [
                    // Grupo sin seriales nuevos (todos duplicados/faltantes) sin product_id no debe fallar con 422
                    'action' => 'IMPORT',
                    'product_id' => null,
                    'rows' => [],
                ],
            ],
        ])->assertCreated()
            ->assertJsonPath('data.created', 2)
            ->assertJsonPath('data.batch.expected_quantity', 2)
            ->assertJsonPath('data.batch.received_quantity', 2)
            ->assertJsonPath('data.batch.status', 'EN_TESTEO');

        $this->assertDatabaseHas('inventory_units', [
            'serial' => '5CD2473YBS',
            'product_id' => $hp650->id,
            'condition_grade' => 'B',
            'status' => 'EN_TESTEO',
        ]);

        @unlink($tempPath);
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
