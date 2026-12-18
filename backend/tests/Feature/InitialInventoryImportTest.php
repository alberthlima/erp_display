<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Brand;
use App\Models\Category;
use App\Models\InventoryUnit;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\StockMovement;
use App\Models\User;
use Database\Seeders\PermissionsDemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class InitialInventoryImportTest extends TestCase
{
    use RefreshDatabase;

    private User $user;
    private Branch $depC;
    private Branch $lpz1;
    private Branch $scz1;
    private Product $thinkpad;
    private Product $macMini;

    protected function setUp(): void
    {
        parent::setUp();

        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $this->seed(PermissionsDemoSeeder::class);

        $this->user = User::factory()->create();
        $this->user->assignRole('Super-Admin');
        $this->actingAs($this->user, 'api');

        $this->depC = Branch::create(['code' => 'DEP-C', 'name' => 'Depósito Calatayud', 'type' => 'warehouse', 'city' => 'La Paz', 'is_active' => true]);
        $this->lpz1 = Branch::create(['code' => 'LPZ-1', 'name' => 'La Paz 1', 'type' => 'store', 'city' => 'La Paz', 'is_active' => true]);
        $this->scz1 = Branch::create(['code' => 'SCZ-1', 'name' => 'Santa Cruz', 'type' => 'store', 'city' => 'Santa Cruz', 'is_active' => true]);

        $lenovo = Brand::create(['name' => 'Lenovo', 'slug' => 'lenovo', 'is_active' => true]);
        $apple = Brand::create(['name' => 'Apple', 'slug' => 'apple', 'is_active' => true]);
        $catLaptop = Category::create(['code' => 'LAPTOPS', 'name' => 'Laptops', 'slug' => 'laptops', 'requires_specs' => true, 'is_active' => true]);
        $catPc = Category::create(['code' => 'PCS', 'name' => 'PCs', 'slug' => 'pcs', 'requires_specs' => true, 'is_active' => true]);

        $this->thinkpad = Product::create([
            'brand_id' => $lenovo->id,
            'category_id' => $catLaptop->id,
            'model_name' => 'ThinkPad T490',
            'slug' => 'thinkpad-t490',
            'sku_base' => 'LENO-THINKPAD-T490',
            'is_active' => true,
        ]);

        $this->macMini = Product::create([
            'brand_id' => $apple->id,
            'category_id' => $catPc->id,
            'model_name' => 'Mac mini 2018',
            'slug' => 'mac-mini-2018',
            'sku_base' => 'APPL-MAC-MINI-2018',
            'is_active' => true,
        ]);
    }

    public function test_initial_inventory_preview_and_commit_reads_colors_locations_aliases_and_prices(): void
    {
        $spreadsheet = new Spreadsheet();

        // Hoja 1: I.G. con colores oficiales en DETALLES (col M = 13)
        $ig = $spreadsheet->getActiveSheet();
        $ig->setTitle('I.G.');
        $ig->fromArray([
            ['FECHA', 'UBICACIÓN', 'EQUIPO', 'MARCA', 'DIM', 'MODELO', 'PROCESADOR', 'RAM', 'DISCO', 'VIDEO', 'SERIAL', 'CAT.', 'DETALLES', 'PRECIO'],
            ['2026-05-06', 'Deposito C', 'LAPTOP', 'LENOVO', null, 'THINKPAD T490', 'I5 8VA', '16GB', '256SSD', 'INTEGRADO', 'PF1ABCD1/G', 'B', 'LEVE DESGASTE EN TAPA', 3500],
            ['2026-05-06', 'Deposito C', 'LAPTOP', 'LENOVO', null, 'THINKPAD T490', 'I5 8VA', '16GB', '256SSD', 'INTEGRADO', 'PF1ABCD2', 'C+', 'A LA ESPERA DE BATERIA', 2900],
            ['2026-05-06', 'Deposito C', 'LAPTOP', 'LENOVO', null, 'THINKPAD T490', 'I5 8VA', '16GB', '256SSD', 'INTEGRADO', 'SIN REGISTRO', 'D', 'SIN SOLUCION', 1200],
        ]);
        // Pintar M2 amarillo (DISPONIBLE_CON_DETALLE), M3 verde (EN_ESPERA_REPUESTO), M4 rojo (SIN_SOLUCION)
        $ig->getStyle('M2')->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('FFFF00');
        $ig->getStyle('M3')->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('92D050');
        $ig->getStyle('M4')->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('FF5050');

        // Hoja 2: LP T1 (variación invertida MINI MAC 2018 -> Mac mini 2018)
        $lp1 = $spreadsheet->createSheet();
        $lp1->setTitle('LP T1');
        $lp1->fromArray([
            ['Columna2', 'N°', 'FECHA', 'EQUIPO', 'MARCA', 'DIM', 'MODELO', 'PROCESADOR', 'RAM', 'DISCO', 'VIDEO', 'SERIAL', 'CAT.', 'DETALLES', 'PRECIO'],
            [null, 1, '2026-05-22', 'CPU', 'APPLE', null, 'MINI MAC 2018', 'I7 6NUCLEOS', '8GB', '250SSD', 'INTEGRADO', 'C07Z725FJYW0', 'B', 'BUEN ESTADO', 5140],
        ]);

        // Hoja 3: SCZ con etiqueta USO en columna A
        $scz = $spreadsheet->createSheet();
        $scz->setTitle('SCZ');
        $scz->fromArray([
            ['TIENDA', 'N°', 'FECHA', 'EQUIPO', 'MARCA', 'DIM', 'MODELO', 'PROCESADOR', 'RAM', 'DISCO', 'VIDEO', 'SERIAL', 'CAT.', 'DETALLES', 'PRECIO'],
            ['USO', 1, '2026-06-06', 'CPU', 'APPLE', null, 'MAC MINI 2018', 'I7 6NUCLEOS', '8GB', '250SSD', 'INTEGRADO', 'C07Z725FJYW9', 'D', 'USO CORPORATIVO', 4000],
        ]);

        $tempPath = tempnam(sys_get_temp_dir(), 'excel_general_') . '.xlsx';
        (new Xlsx($spreadsheet))->save($tempPath);

        $uploadedFile = new UploadedFile(
            $tempPath,
            '02 EXCEL GENERAL-1.xlsx',
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            null,
            true
        );

        // 1. Preview
        $preview = $this->postJson('/api/inventory-units/import-initial-preview', [
            'excel_file' => $uploadedFile,
        ])->assertOk()
            ->assertJsonPath('data.summary.total_rows', 5)
            ->assertJsonPath('data.summary.total_new_serials', 4)
            ->assertJsonPath('data.summary.total_missing_serials', 1)
            ->assertJsonPath('data.summary.total_slash_aliases', 1)
            ->assertJsonPath('data.summary.unmatched_groups', 0)
            ->assertJsonPath('data.summary.by_status.DISPONIBLE_CON_DETALLE', 1)
            ->assertJsonPath('data.summary.by_status.EN_ESPERA_REPUESTO', 1)
            ->assertJsonPath('data.summary.by_status.SIN_SOLUCION', 1)
            ->assertJsonPath('data.summary.by_status.DISPONIBLE', 1)
            ->assertJsonPath('data.summary.by_status.USO_INTERNO', 1);

        $token = $preview->json('data.staging_token');
        $groups = $preview->json('data.model_groups');

        // 2. Commit
        $commit = $this->postJson('/api/inventory-units/import-initial-commit', [
            'staging_token' => $token,
            'generate_internal_serials' => true,
            'sync_variant_prices' => true,
            'groups' => array_map(fn($g) => [
                'group_key' => $g['group_key'],
                'product_id' => $g['product_id'],
                'action' => 'IMPORT',
            ], $groups),
        ])->assertCreated()
            ->assertJsonPath('data.created_units', 5)
            ->assertJsonPath('data.created_variants', 2)
            ->assertJsonPath('data.generated_internal_serials', 1);

        // Verificar alias /G, normalizacion C+ -> C, colores -> estados y sucursales
        $this->assertDatabaseHas('inventory_units', [
            'serial' => 'PF1ABCD1',
            'serial_alias' => 'PF1ABCD1/G',
            'branch_id' => $this->depC->id,
            'condition_grade' => 'B',
            'status' => 'DISPONIBLE_CON_DETALLE',
            'is_approved' => true,
        ]);

        $this->assertDatabaseHas('inventory_units', [
            'serial' => 'PF1ABCD2',
            'condition_grade' => 'C',
            'status' => 'EN_ESPERA_REPUESTO',
            'is_approved' => false,
        ]);

        $this->assertDatabaseHas('inventory_units', [
            'serial' => 'C07Z725FJYW0',
            'product_id' => $this->macMini->id,
            'branch_id' => $this->lpz1->id,
            'status' => 'DISPONIBLE',
            'is_approved' => true,
        ]);

        $this->assertDatabaseHas('inventory_units', [
            'serial' => 'C07Z725FJYW9',
            'product_id' => $this->macMini->id,
            'branch_id' => $this->scz1->id,
            'status' => 'USO_INTERNO',
        ]);

        // Verificar que se creo la variante y se sincronizo el precio CAT B = 5140
        $macVariant = ProductVariant::where('product_id', $this->macMini->id)->firstOrFail();
        $this->assertEquals(5140.0, $macVariant->priceForGrade('B'));

        // Verificar trazabilidad en stock_movements
        $this->assertEquals(5, StockMovement::where('movement_type', 'INGRESO_INICIAL')->count());

        @unlink($tempPath);
    }

    public function test_commit_rejects_non_uuid_staging_token(): void
    {
        $this->postJson('/api/inventory-units/import-initial-commit', [
            'staging_token' => '../../.env',
            'groups' => [
                [
                    'group_key' => 'LENOVO::T490',
                    'action' => 'IMPORT',
                    'product_id' => $this->thinkpad->id,
                ],
            ],
        ])->assertStatus(422)
            ->assertJsonValidationErrors(['staging_token']);
    }

    public function test_commit_uses_modal_price_for_variant_matrix_and_preserves_outlier_override(): void
    {
        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('I.G.');
        $sheet->fromArray([
            ['FECHA', 'UBICACIÓN', 'EQUIPO', 'MARCA', 'DIM', 'MODELO', 'PROCESADOR', 'RAM', 'DISCO', 'VIDEO', 'SERIAL', 'CAT.', 'DETALLES', 'PRECIO'],
            ['2026-05-06', 'Deposito C', 'LAPTOP', 'LENOVO', '14"', 'THINKPAD T490', 'I5 8VA', '16GB', '256SSD', 'INTEGRADO', 'MODA-01', 'B', 'PRECIO ESPECIAL', 3100],
            ['2026-05-06', 'Deposito C', 'LAPTOP', 'LENOVO', '14"', 'THINKPAD T490', 'I5 8VA', '16GB', '256SSD', 'INTEGRADO', 'MODA-02', 'B', 'NORMAL', 3500],
            ['2026-05-06', 'Deposito C', 'LAPTOP', 'LENOVO', '14"', 'THINKPAD T490', 'I5 8VA', '16GB', '256SSD', 'INTEGRADO', 'MODA-03', 'B', 'NORMAL', 3500],
        ]);

        $tempPath = tempnam(sys_get_temp_dir(), 'excel_moda_') . '.xlsx';
        (new Xlsx($spreadsheet))->save($tempPath);

        $uploadedFile = new UploadedFile(
            $tempPath,
            'moda_prices.xlsx',
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            null,
            true
        );

        $preview = $this->postJson('/api/inventory-units/import-initial-preview', [
            'excel_file' => $uploadedFile,
        ])->assertOk();

        $this->postJson('/api/inventory-units/import-initial-commit', [
            'staging_token' => $preview->json('data.staging_token'),
            'sync_variant_prices' => true,
            'groups' => array_map(fn($g) => [
                'group_key' => $g['group_key'],
                'product_id' => $g['product_id'],
                'action' => 'IMPORT',
            ], $preview->json('data.model_groups')),
        ])->assertCreated();

        $variant = ProductVariant::where('product_id', $this->thinkpad->id)->firstOrFail();
        // La moda (3500, 2 repeticiones) debe ganar sobre la primera fila (3100, 1 repetición)
        $this->assertEquals(3500.0, $variant->priceForGrade('B'));

        $this->assertDatabaseHas('inventory_units', [
            'serial' => 'MODA-01',
            'price_override' => 3100.0,
        ]);
        $this->assertDatabaseHas('inventory_units', [
            'serial' => 'MODA-02',
            'price_override' => null,
        ]);

        @unlink($tempPath);
    }

    public function test_supports_explicit_product_id_and_status_and_exports_stock_audit_excel(): void
    {
        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('I.G.');
        $sheet->fromArray([
            ['PRODUCT_ID', 'UBICACIÓN', 'MARCA', 'MODELO', 'PROCESADOR', 'RAM', 'DISCO', 'VIDEO', 'SERIAL', 'CAT.', 'DETALLES', 'PRECIO', 'ESTADO_ERP'],
            [$this->thinkpad->id, 'Deposito C', 'LENOVO', 'NOMBRE DISTINTO EN EXCEL', 'I5 8VA', '16GB', '256SSD', 'INTEGRADO', 'PID-SN-001', 'A', 'OK', 3800, 'DISPONIBLE_CON_DETALLE'],
        ]);

        $tempPath = tempnam(sys_get_temp_dir(), 'excel_pid_') . '.xlsx';
        (new Xlsx($spreadsheet))->save($tempPath);

        $uploadedFile = new UploadedFile(
            $tempPath,
            'plantilla_limpia.xlsx',
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            null,
            true
        );

        // 1. Exportar auditoria Excel sin escribir en BD
        $auditRes = $this->post('/api/inventory-units/audit-initial-excel', [
            'excel_file' => $uploadedFile,
        ]);
        $auditRes->assertOk();
        $this->assertStringContainsString(
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            (string) $auditRes->headers->get('content-type')
        );
        $this->assertSame(0, InventoryUnit::count());

        // 2. Preview y Commit usando PRODUCT_ID explícito y ESTADO_ERP
        $uploadedFile2 = new UploadedFile(
            $tempPath,
            'plantilla_limpia.xlsx',
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            null,
            true
        );
        $preview = $this->postJson('/api/inventory-units/import-initial-preview', [
            'excel_file' => $uploadedFile2,
        ])->assertOk()
            ->assertJsonPath('data.summary.unmatched_groups', 0)
            ->assertJsonPath('data.model_groups.0.product_id', $this->thinkpad->id);

        $this->postJson('/api/inventory-units/import-initial-commit', [
            'staging_token' => $preview->json('data.staging_token'),
            'groups' => array_map(fn($g) => [
                'group_key' => $g['group_key'],
                'product_id' => $g['product_id'],
                'action' => 'IMPORT',
            ], $preview->json('data.model_groups')),
        ])->assertCreated();

        $this->assertDatabaseHas('inventory_units', [
            'serial' => 'PID-SN-001',
            'product_id' => $this->thinkpad->id,
            'status' => 'DISPONIBLE_CON_DETALLE',
        ]);

        // storage_type unificado como 'SSD SATA'
        $variant = ProductVariant::where('product_id', $this->thinkpad->id)->firstOrFail();
        $this->assertSame('SSD SATA', $variant->storage_type);

        @unlink($tempPath);
    }

    public function test_preview_returns_variant_groups_and_commit_fuses_overridden_variants(): void
    {
        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('I.G.');
        $sheet->fromArray([
            ['PRODUCT_ID', 'UBICACIÓN', 'MARCA', 'MODELO', 'PROCESADOR', 'RAM', 'DISCO', 'VIDEO', 'SERIAL', 'CAT.', 'DETALLES', 'PRECIO'],
            [$this->thinkpad->id, 'Deposito C', 'LENOVO', 'THINKPAD T490', 'I5 8VA', '16GB', '256SSD', 'INTEGRADO', 'FUSE-01', 'B', 'OK', 3500],
            [$this->thinkpad->id, 'Deposito C', 'LENOVO', 'THINKPAD T490', 'CORE I5 8VA', '16GB', '256SSD', '', 'FUSE-02', 'B', 'OK', 3500],
            [$this->thinkpad->id, 'Deposito C', 'LENOVO', 'THINKPAD T490', 'I5-8365U 8VA', '16GB', '256SSD', 'INTEGRADO', 'FUSE-03', 'B', 'OK', 3500],
        ]);

        $tempPath = tempnam(sys_get_temp_dir(), 'excel_fuse_') . '.xlsx';
        (new Xlsx($spreadsheet))->save($tempPath);

        $uploadedFile = new UploadedFile(
            $tempPath,
            'fuse_variants.xlsx',
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            null,
            true
        );

        // FUSE-01 (I5 8VA + INTEGRADO) y FUSE-02 (CORE I5 8VA + video vacio) se fusionan solos en 1 variante;
        // FUSE-03 (I5-8365U 8VA) queda como 2da variante posible duplicada para fusion manual en Staging.
        $preview = $this->postJson('/api/inventory-units/import-initial-preview', [
            'excel_file' => $uploadedFile,
        ])->assertOk()
            ->assertJsonPath('data.summary.total_variant_groups', 2)
            ->assertJsonPath('data.summary.possible_duplicate_variants', 2);

        $variants = collect($preview->json('data.variant_groups'));
        $coreVariant = $variants->firstWhere('cpu', 'I5-8365U 8VA');
        $this->assertNotNull($coreVariant);
        $this->assertTrue($coreVariant['possible_duplicate']);

        // En el commit, unificamos I5-8365U 8VA -> I5 8VA mediante variant_overrides
        $this->postJson('/api/inventory-units/import-initial-commit', [
            'staging_token' => $preview->json('data.staging_token'),
            'variant_overrides' => [
                $coreVariant['variant_key'] => [
                    'cpu' => 'I5 8VA',
                    'ram_gb' => 16,
                    'storage_capacity' => '256GB',
                    'storage_type' => 'SSD SATA',
                    'gpu' => 'Integrada',
                ],
            ],
            'groups' => array_map(fn($g) => [
                'group_key' => $g['group_key'],
                'product_id' => $g['product_id'],
                'action' => 'IMPORT',
            ], $preview->json('data.model_groups')),
        ])->assertCreated()
            ->assertJsonPath('data.created_units', 3)
            ->assertJsonPath('data.created_variants', 1);

        // Debe existir 1 sola variante fusionada con las 3 unidades
        $this->assertSame(1, ProductVariant::where('product_id', $this->thinkpad->id)->count());
        $this->assertSame(3, InventoryUnit::where('product_id', $this->thinkpad->id)->count());

        @unlink($tempPath);
    }
}
