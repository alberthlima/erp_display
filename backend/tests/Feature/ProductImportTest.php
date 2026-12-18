<?php

namespace Tests\Feature;

use App\Models\Brand;
use App\Models\Category;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class ProductImportTest extends TestCase
{
    use RefreshDatabase;

    protected User $user;
    protected Brand $brandApple;
    protected Brand $brandDell;
    protected Category $catLaptop;
    protected Category $catDesktop;

    protected function setUp(): void
    {
        parent::setUp();

        Permission::findOrCreate('registrar_ficha_tecnica', 'api');
        Permission::findOrCreate('listar_ficha_tecnica', 'api');

        $this->user = User::factory()->create();
        $this->user->givePermissionTo(['registrar_ficha_tecnica', 'listar_ficha_tecnica']);

        $this->brandApple = Brand::create(['name' => 'Apple', 'slug' => 'apple', 'is_active' => true]);
        $this->brandDell = Brand::create(['name' => 'Dell', 'slug' => 'dell', 'is_active' => true]);

        $this->catLaptop = Category::create(['code' => 'LAP', 'name' => 'Laptops / Portátiles', 'slug' => 'laptops', 'is_active' => true]);
        $this->catDesktop = Category::create(['code' => 'PC', 'name' => 'PCs de Escritorio', 'slug' => 'pcs-de-escritorio', 'is_active' => true]);
    }

    public function test_import_preview_extracts_and_clusters_models(): void
    {
        $spreadsheet = new Spreadsheet();

        // Hoja 1: Tienda LP
        $sheet1 = $spreadsheet->getActiveSheet();
        $sheet1->setTitle('LP T1');
        $sheet1->fromArray([
            ['FECHA', 'EQUIPO', 'MARCA', 'MODELO', 'PROCESADOR', 'SERIAL'],
            ['2026-05-01', 'CPU', 'APPLE', 'MINI MAC 2018', 'I7', 'SER001'],
            ['2026-05-02', 'CPU', 'APPLE', 'MINI MAC 2018', 'I7', 'SER002'],
            ['2026-05-03', 'LAPTOP', 'DELL', 'LATITUDE 5420', 'I5 11VA', 'SER003'],
        ]);

        // Hoja 2: Tienda CBBA (variación de nombre invertido)
        $sheet2 = $spreadsheet->createSheet();
        $sheet2->setTitle('CBBA');
        $sheet2->fromArray([
            ['FECHA', 'EQUIPO', 'MARCA', 'MODELO', 'PROCESADOR', 'SERIAL'],
            ['2026-05-04', 'CPU', 'APPLE', 'MAC MINI 2018', 'I7', 'SER004'],
        ]);

        $tempPath = tempnam(sys_get_temp_dir(), 'test_excel_') . '.xlsx';
        $writer = new Xlsx($spreadsheet);
        $writer->save($tempPath);

        $uploadedFile = new UploadedFile($tempPath, 'test_catalogo.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);

        $response = $this->actingAs($this->user, 'api')
            ->postJson('/api/products/import-preview', [
                'excel_file' => $uploadedFile,
            ]);

        $response->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.summary.total_sheets', 2)
            ->assertJsonPath('data.summary.total_rows_read', 4)
            ->assertJsonPath('data.summary.total_unique_clusters', 2)
            ->assertJsonPath('data.summary.total_grouped_variations', 1);

        $items = $response->json('data.items');
        $macCluster = collect($items)->firstWhere('canonical_model', 'Mac mini 2018');
        $this->assertNotNull($macCluster);
        $this->assertEquals(3, $macCluster['total_units']);
        $this->assertEquals('GROUPED', $macCluster['status']);
        $this->assertCount(2, $macCluster['raw_variations']);

        @unlink($tempPath);
    }

    public function test_import_commit_creates_products_in_database(): void
    {
        $payload = [
            'items' => [
                [
                    'canonical_model' => 'Mac mini 2018',
                    'brand_id' => $this->brandApple->id,
                    'category_id' => $this->catDesktop->id,
                    'commercial_tier' => 'Media / Corporativa',
                    'action' => 'CREATE',
                    'common_processors' => ['I7 6NUCLEOS'],
                ],
                [
                    'canonical_model' => 'Latitude 5420',
                    'brand_id' => $this->brandDell->id,
                    'category_id' => $this->catLaptop->id,
                    'commercial_tier' => 'Media / Corporativa',
                    'action' => 'CREATE',
                    'common_processors' => ['I5 11VA'],
                ],
                [
                    'canonical_model' => 'Modelo Omitido',
                    'brand_id' => $this->brandDell->id,
                    'category_id' => $this->catLaptop->id,
                    'commercial_tier' => 'Media / Corporativa',
                    'action' => 'IGNORE',
                ],
            ],
        ];

        $response = $this->actingAs($this->user, 'api')
            ->postJson('/api/products/import-commit', $payload);

        $response->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.created_count', 2)
            ->assertJsonPath('data.skipped_count', 1);

        $this->assertDatabaseHas('products', [
            'model_name' => 'Mac mini 2018',
            'brand_id' => $this->brandApple->id,
            'category_id' => $this->catDesktop->id,
            'sku_base' => 'APPL-MAC-MINI-2018',
        ]);

        $this->assertDatabaseHas('products', [
            'model_name' => 'Latitude 5420',
            'brand_id' => $this->brandDell->id,
            'category_id' => $this->catLaptop->id,
            'sku_base' => 'DELL-LATITUDE-5420',
        ]);
    }

    public function test_import_commit_allows_ignored_items_with_null_brand_and_sanitizes_specs(): void
    {
        $this->catLaptop->update([
            'attributes_schema' => [
                ['key' => 'screen_size', 'label' => 'Pulgadas', 'type' => 'select', 'options' => ['14.0"'], 'required' => true],
            ],
        ]);

        $payload = [
            'items' => [
                [
                    'canonical_model' => 'Sin Marca Ignorado',
                    'brand_id' => null,
                    'category_id' => null,
                    'action' => 'IGNORE',
                ],
                [
                    'canonical_model' => 'Latitude 5430',
                    'brand_id' => $this->brandDell->id,
                    'category_id' => $this->catLaptop->id,
                    'action' => 'CREATE',
                    'common_processors' => ['I5 12VA'],
                ],
            ],
        ];

        $this->actingAs($this->user, 'api')
            ->postJson('/api/products/import-commit', $payload)
            ->assertOk()
            ->assertJsonPath('data.created_count', 1)
            ->assertJsonPath('data.skipped_count', 1);

        $created = Product::where('model_name', 'Latitude 5430')->firstOrFail();
        $this->assertSame([], $created->specs);
    }

    public function test_import_preview_reads_headers_on_row_2_and_avoids_substring_false_positive(): void
    {
        // Ya existe Latitude 7390 2-in-1 en BD; Latitude 7390 NO debe marcarse como existente
        Product::create([
            'brand_id' => $this->brandDell->id,
            'category_id' => $this->catLaptop->id,
            'model_name' => 'Latitude 7390 2-in-1',
            'slug' => 'latitude-7390-2-in-1',
            'sku_base' => 'DELL-LATITUDE-7390-2-IN-1',
            'is_active' => true,
        ]);

        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('LP T1');
        $sheet->fromArray([
            ['INVENTARIO GENERAL DISPLAY IMPORTADOR'],
            ['EQUIPO', 'MARCA', 'MODELO', 'PROCESADOR'],
            ['LAPTOP', 'DELL', 'LATITUDE 7390', 'I5 8VA'],
            ['LAPTOP', 'DELL', 'LATITUDE 7390 2-IN-1', 'I7 8VA'],
        ]);

        $tempPath = sys_get_temp_dir() . '/test_row2_' . uniqid() . '.xlsx';
        (new Xlsx($spreadsheet))->save($tempPath);

        $file = new UploadedFile(
            $tempPath,
            'inventario_row2.xlsx',
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            null,
            true
        );

        $response = $this->actingAs($this->user, 'api')
            ->post('/api/products/import-preview', ['excel_file' => $file]);

        $response->assertOk();
        $items = collect($response->json('data.items'));
        $plain7390 = $items->firstWhere('canonical_model', 'Latitude 7390');
        $twoInOne = $items->firstWhere('canonical_model', 'Latitude 7390 2-in-1');

        $this->assertNotNull($plain7390);
        $this->assertFalse($plain7390['already_exists']);
        $this->assertEquals('CREATE', $plain7390['action']);

        $this->assertNotNull($twoInOne);
        $this->assertTrue($twoInOne['already_exists']);
        $this->assertEquals('IGNORE', $twoInOne['action']);

        @unlink($tempPath);
    }

    public function test_can_export_products_audit_excel(): void
    {
        Product::create([
            'brand_id' => $this->brandDell->id,
            'category_id' => $this->catLaptop->id,
            'model_name' => 'Latitude 5420',
            'slug' => 'latitude-5420',
            'sku_base' => 'DELL-LATITUDE-5420',
            'is_active' => true,
        ]);

        $response = $this->actingAs($this->user, 'api')
            ->get('/api/products/export-audit');

        $response->assertOk();
        $this->assertStringContainsString(
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            (string) $response->headers->get('content-type')
        );
    }

    public function test_can_export_observed_excel_general_preserving_details_colors(): void
    {
        Product::create([
            'brand_id' => $this->brandDell->id,
            'category_id' => $this->catLaptop->id,
            'model_name' => 'Latitude 5420',
            'slug' => 'latitude-5420',
            'sku_base' => 'DELL-LATITUDE-5420',
            'is_active' => true,
        ]);

        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('I.G.');
        $sheet->fromArray([
            ['EQUIPO', 'MARCA', 'MODELO', 'SERIAL', 'DETALLES'],
            ['LAPTOP', 'DELL', 'LATITUDE 5420', 'SN-OK-1', 'BUEN ESTADO'],
            ['MONITOR', 'DELL', '24 PLG', 'SN-BAD-1', 'LEVE RAYON'],
        ]);
        // Pintar DETALLES (E3) de amarillo (color) y verificar que NO se destruye al resaltar la fila roja
        $sheet->getStyle('E3')->getFill()
            ->setFillType(\PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID)
            ->getStartColor()->setRGB('FFFF00');

        $tempPath = sys_get_temp_dir() . '/test_observed_' . uniqid() . '.xlsx';
        (new Xlsx($spreadsheet))->save($tempPath);

        $file = new UploadedFile(
            $tempPath,
            '02 EXCEL GENERAL.xlsx',
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            null,
            true
        );

        $response = $this->actingAs($this->user, 'api')
            ->post('/api/products/import-audit-excel', ['excel_file' => $file]);

        $response->assertOk();

        // Leer el Excel resultante y verificar hojas, observaciones y preservación del color en DETALLES
        $outPath = sys_get_temp_dir() . '/out_observed_' . uniqid() . '.xlsx';
        file_put_contents($outPath, $response->streamedContent());
        $resultBook = \PhpOffice\PhpSpreadsheet\IOFactory::load($outPath);

        $this->assertNotNull($resultBook->getSheetByName('RESUMEN_OBSERVACIONES'));
        $ig = $resultBook->getSheetByName('I.G.');
        $this->assertNotNull($ig);
        $this->assertSame('OK', $ig->getCell('G2')->getValue());
        $this->assertSame('CORREGIR', $ig->getCell('G3')->getValue());
        // Color amarillo original de DETALLES (E3) preservado intacto
        $this->assertSame('FFFF00', strtoupper($ig->getStyle('E3')->getFill()->getStartColor()->getRGB()));

        @unlink($tempPath);
        @unlink($outPath);
    }
}
