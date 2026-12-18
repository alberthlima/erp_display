<?php

namespace App\Services;

use App\Models\Brand;
use App\Models\Category;
use App\Models\Product;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\IOFactory;

class ExcelCatalogExtractorService
{
    /**
     * Mapeo de sinónimos de Tipo/Equipo en Excel a nombres o códigos de categorías del ERP.
     */
    protected array $typeMapping = [
        'LAPTOP'   => 'Laptops / Portátiles',
        'PORTATIL' => 'Laptops / Portátiles',
        'NOTEBOOK' => 'Laptops / Portátiles',
        'CPU'      => 'PCs de Escritorio',
        'DESKTOP'  => 'PCs de Escritorio',
        'MINI PC'  => 'PCs de Escritorio',
        'PC'       => 'PCs de Escritorio',
        'MONITOR'  => 'Monitores',
        'PANTALLA' => 'Monitores',
        'TABLET'   => 'Tablets',
        'IPAD'     => 'Tablets',
        'AIO'      => 'All-in-One (Todo en Uno)',
        'ALL IN ONE' => 'All-in-One (Todo en Uno)',
        'CELULAR'  => 'Celulares / Smartphones',
        'SMARTPHONE' => 'Celulares / Smartphones',
    ];

    /**
     * Analiza el archivo Excel (todas sus hojas) y extrae los modelos agrupados para el Staging.
     */
    public function extractPreview(string $filePath): array
    {
        $reader = IOFactory::createReaderForFile($filePath);
        $reader->setReadDataOnly(true);
        $spreadsheet = $reader->load($filePath);

        $sheetNames = $spreadsheet->getSheetNames();
        $includedSheets = [];
        $skippedSheets = [];
        $totalRowsRead = 0;

        // Cargar marcas y categorías existentes de la base de datos
        $dbBrands = Brand::all();
        $dbCategories = Category::all();
        $dbProducts = Product::with('brand:id,name')
            ->select('id', 'model_name', 'sku_base', 'slug', 'brand_id', 'category_id')
            ->get();

        $clusters = []; // Key -> Cluster Data

        foreach ($sheetNames as $sheetName) {
            $worksheet = $spreadsheet->getSheetByName($sheetName);
            if (!$worksheet) continue;

            if ($skipReason = $this->shouldSkipSheet($sheetName, $worksheet)) {
                $skippedSheets[] = [
                    'name' => $sheetName,
                    'reason' => $skipReason,
                ];
                continue;
            }

            $highestRow = $worksheet->getHighestDataRow();
            $highestColumn = $worksheet->getHighestDataColumn();

            if ($highestRow < 2) continue;

            $includedSheets[] = $sheetName;

            // Buscar encabezados en las primeras 5 filas (alineado con InitialInventoryImportService)
            $headerRow = null;
            $modelCol = null;
            $brandCol = null;
            $typeCol = null;
            $procCol = null;
            $serialCol = null;

            $maxColIndex = Coordinate::columnIndexFromString($highestColumn);

            for ($r = 1; $r <= min(5, $highestRow); $r++) {
                $candidateModel = null;
                $candidateBrand = null;
                $candidateType = null;
                $candidateProc = null;
                $candidateSerial = null;

                for ($c = 1; $c <= $maxColIndex; $c++) {
                    $col = Coordinate::stringFromColumnIndex($c);
                    $title = strtoupper(trim((string) $worksheet->getCell($col.$r)->getValue()));
                    if ($title === '') {
                        continue;
                    }
                    if ($candidateModel === null && (str_contains($title, 'MODELO') || $title === 'MODEL')) {
                        $candidateModel = $col;
                    }
                    if ($candidateBrand === null && (str_contains($title, 'MARCA') || $title === 'MFG' || $title === 'BRAND')) {
                        $candidateBrand = $col;
                    }
                    if ($candidateType === null && (str_contains($title, 'EQUIPO') || str_contains($title, 'TIPO') || str_contains($title, 'CATEGOR'))) {
                        $candidateType = $col;
                    }
                    if ($candidateProc === null && (str_contains($title, 'PROCESADOR') || $title === 'CPU')) {
                        $candidateProc = $col;
                    }
                    if ($candidateSerial === null && (str_contains($title, 'SERIAL') || str_contains($title, 'SERIE'))) {
                        $candidateSerial = $col;
                    }
                }

                if ($candidateModel !== null) {
                    $headerRow = $r;
                    $modelCol = $candidateModel;
                    $brandCol = $candidateBrand;
                    $typeCol = $candidateType;
                    $procCol = $candidateProc;
                    $serialCol = $candidateSerial;
                    break;
                }
            }

            if ($headerRow === null || ! $modelCol) {
                continue;
            }

            for ($row = $headerRow + 1; $row <= $highestRow; $row++) {
                $rawModel = trim((string)$worksheet->getCell($modelCol . $row)->getValue());
                if ($rawModel === '' || $rawModel === '-' || strtolower($rawModel) === 'null') {
                    continue;
                }

                $rawBrand = $brandCol ? trim((string)$worksheet->getCell($brandCol . $row)->getValue()) : '';
                $rawType = $typeCol ? trim((string)$worksheet->getCell($typeCol . $row)->getValue()) : '';
                $rawProc = $procCol ? trim((string)$worksheet->getCell($procCol . $row)->getValue()) : '';
                $rawSerial = $serialCol ? trim((string)$worksheet->getCell($serialCol . $row)->getValue()) : '';

                $totalRowsRead++;

                // Limpiar modelo y marca
                $cleanedModel = $this->cleanModelString($rawModel, $rawBrand);
                $clusterKey = $this->generateClusterKey($rawBrand, $cleanedModel);

                if (!isset($clusters[$clusterKey])) {
                    $clusters[$clusterKey] = [
                        'cluster_key' => $clusterKey,
                        'detected_brand_raw' => $rawBrand,
                        'detected_type_raw' => $rawType,
                        'raw_models' => [],
                        'processors' => [],
                        'sheets' => [],
                        'total_units' => 0,
                    ];
                }

                $clusters[$clusterKey]['total_units']++;
                $clusters[$clusterKey]['raw_models'][$rawModel] = ($clusters[$clusterKey]['raw_models'][$rawModel] ?? 0) + 1;

                if ($rawProc !== '' && $rawProc !== 'NO APLICA') {
                    $clusters[$clusterKey]['processors'][$rawProc] = ($clusters[$clusterKey]['processors'][$rawProc] ?? 0) + 1;
                }

                if (!in_array($sheetName, $clusters[$clusterKey]['sheets'])) {
                    $clusters[$clusterKey]['sheets'][] = $sheetName;
                }
            }
        }

        // Formatear los clusters para el Staging UI
        $stagedItems = [];
        $totalGroupedVariations = 0;
        $totalAlreadyInDb = 0;
        $totalNew = 0;
        $totalObserved = 0;

        $index = 1;
        foreach ($clusters as $key => $cluster) {
            // Seleccionar el modelo canónico sugerido
            // Priorizamos la variante con más apariciones y aplicamos Title Case
            arsort($cluster['raw_models']);
            $mostFrequentRaw = array_key_first($cluster['raw_models']);
            $suggestedCanonical = $this->formatCanonicalName($this->cleanModelString($mostFrequentRaw, $cluster['detected_brand_raw']));

            // Asociar Marca
            $matchedBrand = $this->matchBrand($cluster['detected_brand_raw'], $dbBrands);

            // Asociar Categoría
            $matchedCategory = $this->matchCategory($cluster['detected_type_raw'], $dbCategories);

            // Comprobar si ya existe en la Base de Datos
            $existingProduct = $this->findExistingProduct(
                $suggestedCanonical,
                $matchedBrand?->id,
                $matchedBrand?->name ?? $cluster['detected_brand_raw'],
                $dbProducts
            );

            $hasMultipleVariations = count($cluster['raw_models']) > 1;
            if ($hasMultipleVariations) {
                $totalGroupedVariations++;
            }

            $observationReason = $existingProduct
                ? null
                : $this->detectModelObservation($mostFrequentRaw, $cluster['detected_brand_raw'], $matchedBrand);

            $status = 'NEW';
            $defaultAction = 'CREATE';
            if ($existingProduct) {
                $status = 'EXISTING';
                $defaultAction = 'IGNORE';
                $totalAlreadyInDb++;
            } elseif ($observationReason !== null) {
                $status = 'OBSERVED';
                $defaultAction = 'IGNORE'; // No ensuciar el catálogo con modelos observados por defecto
                $totalObserved++;
            } elseif ($hasMultipleVariations) {
                $status = 'GROUPED';
                $totalNew++;
            } else {
                $totalNew++;
            }

            // Variaciones formateadas para UI
            $rawList = [];
            foreach ($cluster['raw_models'] as $rModel => $qty) {
                $rawList[] = [
                    'text' => $rModel,
                    'count' => $qty,
                ];
            }

            $stagedItems[] = [
                'staging_id' => 'stg_' . $index++,
                'canonical_model' => $suggestedCanonical,
                'brand_id' => $matchedBrand?->id,
                'brand_name' => $matchedBrand?->name ?? ($cluster['detected_brand_raw'] ?: 'Genérico'),
                'category_id' => $matchedCategory?->id,
                'category_name' => $matchedCategory?->name ?? ($cluster['detected_type_raw'] ?: 'Laptops / Portátiles'),
                'commercial_tier' => 'Media / Corporativa',
                'total_units' => $cluster['total_units'],
                'sheets' => $cluster['sheets'],
                'raw_variations' => $rawList,
                'common_processors' => array_keys(array_slice($cluster['processors'], 0, 3, true)),
                'already_exists' => (bool)$existingProduct,
                'existing_product_id' => $existingProduct?->id,
                'is_observed' => $observationReason !== null,
                'observation_reason' => $observationReason,
                'status' => $status,
                'action' => $defaultAction,
            ];
        }

        // Ordenar: primero agrupados, luego nuevos limpios, luego observados, luego existentes
        usort($stagedItems, function ($a, $b) {
            $priority = ['GROUPED' => 1, 'NEW' => 2, 'OBSERVED' => 3, 'EXISTING' => 4];
            $pA = $priority[$a['status']] ?? 5;
            $pB = $priority[$b['status']] ?? 5;
            if ($pA !== $pB) return $pA <=> $pB;
            return $b['total_units'] <=> $a['total_units'];
        });

        return [
            'summary' => [
                'total_sheets' => count($includedSheets),
                'total_sheets_in_file' => count($sheetNames),
                'sheet_names' => $includedSheets,
                'skipped_sheets' => $skippedSheets,
                'total_rows_read' => $totalRowsRead,
                'total_unique_clusters' => count($stagedItems),
                'total_grouped_variations' => $totalGroupedVariations,
                'total_already_in_db' => $totalAlreadyInDb,
                'total_observed' => $totalObserved,
                'total_new_to_create' => $totalNew,
            ],
            'items' => $stagedItems,
        ];
    }

    /**
     * Confirma e inserta en la base de datos las Fichas Técnicas aprobadas en el Staging.
     */
    public function commitImport(array $items): array
    {
        $created = [];
        $skipped = [];
        $errors = [];

        DB::beginTransaction();
        try {
            $dbProducts = Product::with('brand:id,name')
                ->select('id', 'model_name', 'sku_base', 'slug', 'brand_id', 'category_id')
                ->get();
            $brandsById = Brand::all()->keyBy('id');
            $seenBatchKeys = [];

            foreach ($items as $item) {
                $action = $item['action'] ?? 'CREATE';

                if ($action !== 'CREATE') {
                    $skipped[] = [
                        'model_name' => $item['canonical_model'] ?? 'Desconocido',
                        'reason' => 'Omitido por el usuario o ya existente',
                    ];
                    continue;
                }

                $modelName = trim($item['canonical_model'] ?? '');
                $brandId = $item['brand_id'] ?? null;
                $categoryId = $item['category_id'] ?? null;

                if (empty($modelName) || empty($brandId) || empty($categoryId)) {
                    $errors[] = [
                        'item' => $item,
                        'error' => 'Faltan campos obligatorios (Modelo, Marca o Categoría)',
                    ];
                    continue;
                }

                $brand = $brandsById->get($brandId) ?? Brand::find($brandId);
                $brandName = (string) ($brand?->name ?? '');

                // Escudo anti-duplicados: verificar contra BD existente y contra el mismo lote
                $existing = $this->findExistingProduct($modelName, (int) $brandId, $brandName, $dbProducts);
                if ($existing) {
                    $skipped[] = [
                        'model_name' => $modelName,
                        'reason' => "Ya existe en el catálogo (#{$existing->id} {$existing->model_name})",
                    ];
                    continue;
                }

                $batchKey = $brandId.'::'.$this->generateClusterKey($brandName, $this->cleanModelString($modelName, $brandName));
                if (isset($seenBatchKeys[$batchKey])) {
                    $skipped[] = [
                        'model_name' => $modelName,
                        'reason' => 'Duplicado detectado dentro de la misma importación',
                    ];
                    continue;
                }
                $seenBatchKeys[$batchKey] = true;

                // Generar SKU Base
                $brandPrefix = $brand ? strtoupper(substr(preg_replace('/[^A-Za-z0-9]/', '', $brand->name), 0, 4)) . '-' : '';
                $cleanModelSlug = strtoupper(trim(preg_replace('/[^A-Za-z0-9]+/', '-', $modelName), '-'));
                $skuBase = $brandPrefix . $cleanModelSlug;

                // Generar Slug único (incluyendo registros soft-deleted para evitar colisión 23505 en PostgreSQL)
                $baseSlug = Str::slug($modelName) ?: 'modelo';
                $slug = $baseSlug;
                $suffix = 1;
                while (Product::withTrashed()->where('slug', $slug)->exists()) {
                    $slug = $baseSlug . '-' . $suffix++;
                }

                // Asegurar unicidad de SKU Base (incluyendo registros soft-deleted)
                $originalSku = $skuBase;
                $skuSuffix = 1;
                while (Product::withTrashed()->where('sku_base', $skuBase)->exists()) {
                    $skuBase = $originalSku . '-' . $skuSuffix++;
                }

                // Filtrar specs permitidas por la plantilla de la categoría (evita 422 al editar luego)
                $category = Category::find($categoryId);
                $allowedSpecKeys = array_column(
                    array_filter($category?->attributes_schema ?? [], fn ($f) => is_array($f) && isset($f['key'])),
                    'key'
                );
                $rawSpecs = is_array($item['specs'] ?? null) ? $item['specs'] : [];
                $sanitizedSpecs = $allowedSpecKeys
                    ? array_intersect_key($rawSpecs, array_flip($allowedSpecKeys))
                    : [];

                // Crear Ficha Técnica
                $product = Product::create([
                    'brand_id' => $brandId,
                    'category_id' => $categoryId,
                    'model_name' => $modelName,
                    'sku_base' => $skuBase,
                    'slug' => $slug,
                    'commercial_tier' => $item['commercial_tier'] ?? 'Media / Corporativa',
                    'specs' => $sanitizedSpecs,
                    'is_active' => true,
                ]);

                $created[] = [
                    'id' => $product->id,
                    'model_name' => $product->model_name,
                    'sku_base' => $product->sku_base,
                ];

                $product->setRelation('brand', $brand);
                $dbProducts->push($product);
            }

            DB::commit();

            return [
                'success' => true,
                'created_count' => count($created),
                'skipped_count' => count($skipped),
                'errors_count' => count($errors),
                'created' => $created,
                'skipped' => $skipped,
                'errors' => $errors,
            ];
        } catch (\Throwable $e) {
            DB::rollBack();
            throw $e;
        }
    }

    /**
     * Determina si una pestaña del Excel NO corresponde a stock activo
     * (Adelantos, Extravíos, Extras/Obsequios). Perú SÍ se procesa como sucursal en Soles (PEN).
     * Retorna el motivo o null si debe procesarse.
     */
    public function shouldSkipSheet(string $sheetName, $worksheet): ?string
    {
        $nameUpper = strtoupper(trim($sheetName));

        if (preg_match('/^A\.\s*/', $nameUpper) || str_contains($nameUpper, 'ADELANTO')) {
            return 'Planilla de Adelantos (reservas)';
        }
        if (preg_match('/\bE$/', $nameUpper) || str_contains($nameUpper, 'EXTRAVI')) {
            return 'Equipos extraviados';
        }
        if (preg_match('/^(EXTRAS|OBSEQUIO|VENTA|RESUMEN)/', $nameUpper)) {
            return 'Hoja auxiliar (obsequios/ventas/resumen)';
        }

        // Detectar por título en fila 1 (por si renombran la pestaña de Adelantos)
        $firstCell = strtoupper(trim((string) $worksheet->getCell('A1')->getValue()));
        if (str_contains($firstCell, 'PLANILLA DE ADELANTOS')) {
            return 'Planilla de Adelantos (reservas)';
        }

        return null;
    }

    /**
     * Detecta si un modelo del Excel está sucio/observado y no debería crearse automáticamente.
     */
    protected function detectModelObservation(string $rawModel, string $rawBrand, ?Brand $matchedBrand): ?string
    {
        $reasons = [];

        if (strlen($rawModel) < 4) {
            $reasons[] = "Modelo demasiado corto ('{$rawModel}')";
        }
        if (preg_match('/(revisar|sin modelo|generico|\bplg\b|pulgada|\/)/i', $rawModel)) {
            $reasons[] = 'Nombre genérico o por revisar (pulgadas/barra)';
        }
        if (preg_match('/^(monitor|laptop|pc |cpu |tablet)\b/i', $rawModel)) {
            $reasons[] = 'Incluye tipo de equipo como prefijo';
        }
        if (preg_match('/^\d+\s*(equipos?|combos?|unidades?)\b/i', $rawModel)) {
            $reasons[] = 'Texto de lote/combo, no es un modelo';
        }
        if (trim($rawBrand) === '') {
            $reasons[] = 'Falta la marca';
        } elseif (! $matchedBrand) {
            $reasons[] = "Marca '{$rawBrand}' no registrada en catálogo";
        }

        return empty($reasons) ? null : implode(' | ', $reasons);
    }

    /**
     * Limpia el modelo eliminando el prefijo repetido de marca (ej: 'HP ZBOOK' -> 'ZBOOK').
     */
    protected function cleanModelString(string $modelRaw, string $brandRaw): string
    {
        $m = trim(preg_replace('/\s+/', ' ', $modelRaw));
        $b = trim($brandRaw);

        if ($b !== '') {
            $pattern = '/^' . preg_quote($b, '/') . '[\s\-_]+/i';
            $m = preg_replace($pattern, '', $m);
        }

        // Expandir abreviatura común de HP EliteBook ('EB X360 830 G8' -> 'ELITEBOOK X360 830 G8')
        $m = preg_replace('/^EB\s+(?=(?:X360|8\d{2}|6\d{2}|10\d{2})\b)/i', 'ELITEBOOK ', $m);

        // Separar palabras clave pegadas a números (ej: 'GEN1' -> 'GEN 1') sin romper códigos de modelo como T14 o G8
        $m = preg_replace('/\b(GEN|GENERACION|LATE|MID|EARLY|A)(\d+)/i', '$1 $2', $m);

        return trim($m);
    }

    /**
     * Genera una clave de cluster ordenando tokens alfabéticamente para agrupar palabras invertidas
     * (ej: 'MINI MAC 2018' y 'MAC MINI 2018' -> 'APPLE::2018 MAC MINI').
     */
    protected function generateClusterKey(string $brandRaw, string $cleanedModel): string
    {
        // Normalizar casos específicos como GEN 1 vs GEN1
        $normalized = preg_replace('/\b(GEN|GENERACION)\s*(\d+)/i', 'GEN$2', $cleanedModel);
        $cleanTokens = preg_replace('/[^A-Za-z0-9]+/', ' ', strtoupper($normalized));
        $tokens = array_filter(explode(' ', trim($cleanTokens)));
        sort($tokens);
        $sortedTokensStr = implode(' ', $tokens);

        $brandKey = strtoupper(trim(preg_replace('/[^A-Za-z0-9]+/', '', $brandRaw)));
        return ($brandKey ?: 'GENERIC') . '::' . $sortedTokensStr;
    }

    /**
     * Formatea el nombre canónico en Title Case manteniendo acrónimos conocidos (G8, FHD, T14, etc.).
     */
    protected function formatCanonicalName(string $model): string
    {
        // Palabras que deben mantenerse en mayúsculas
        $acronyms = [
            'G1', 'G2', 'G3', 'G4', 'G5', 'G6', 'G7', 'G8', 'G9', 'G10', 
            'GEN', 'FHD', 'UHD', 'AIO', 'RGB', 'LED', 'IPS', 'OLED', 'SSD', 'HDD',
            'CPU', 'GPU', 'RAM', 'PC', 'T14', 'T15', 'T480', 'T490', 'T470', 'X1'
        ];

        // Correcciones directas de orden común
        if (preg_match('/^MINI MAC\b/i', $model)) {
            $model = preg_replace('/^MINI MAC\b/i', 'Mac mini', $model);
        }

        $words = explode(' ', $model);
        $formatted = [];

        foreach ($words as $w) {
            $upper = strtoupper($w);
            if (in_array($upper, $acronyms) || preg_match('/^[A-Z]\d+$/', $upper) || preg_match('/^\d+[A-Z]+$/', $upper)) {
                $formatted[] = $upper;
            } else {
                $formatted[] = ucfirst(strtolower($w));
            }
        }

        $result = implode(' ', $formatted);
        // Ajuste elegante para Apple 'Mac mini'
        return str_ireplace('Mac Mini', 'Mac mini', $result);
    }

    /**
     * Mapea un texto de marca del Excel a un modelo Brand de la BD.
     */
    protected function matchBrand(string $brandRaw, $dbBrands): ?Brand
    {
        $clean = strtoupper(trim($brandRaw));
        if ($clean === '') return null;

        // Búsqueda exacta
        foreach ($dbBrands as $b) {
            if (strtoupper($b->name) === $clean) return $b;
        }

        // Búsqueda por substring
        foreach ($dbBrands as $b) {
            if (str_contains($clean, strtoupper($b->name)) || str_contains(strtoupper($b->name), $clean)) {
                return $b;
            }
        }

        return null;
    }

    /**
     * Mapea el tipo de equipo del Excel a una categoría de la BD.
     */
    protected function matchCategory(string $typeRaw, $dbCategories): ?Category
    {
        $clean = strtoupper(trim($typeRaw));
        $targetName = $this->typeMapping[$clean] ?? null;

        if ($targetName) {
            foreach ($dbCategories as $cat) {
                if (strtoupper($cat->name) === strtoupper($targetName)) return $cat;
            }
        }

        // Búsqueda por coincidencia en nombre o código
        foreach ($dbCategories as $cat) {
            if (strtoupper($cat->code) === $clean || str_contains(strtoupper($cat->name), $clean)) {
                return $cat;
            }
        }

        // Si es vacío o no coincide, retornar la primera categoría (Laptops)
        return $dbCategories->first();
    }

    /**
     * Comprueba si un modelo ya existe en la base de datos de productos sin falsos positivos por substring.
     */
    protected function findExistingProduct(string $canonicalModel, ?int $brandId, string $brandName, $dbProducts): ?Product
    {
        $targetSlug = Str::slug($canonicalModel);
        $targetUpper = strtoupper(trim($canonicalModel));
        $targetCluster = $this->generateClusterKey($brandName, $this->cleanModelString($canonicalModel, $brandName));

        foreach ($dbProducts as $p) {
            $sameBrand = $brandId === null || $p->brand_id === $brandId;
            if (! $sameBrand) {
                continue;
            }

            if ($p->slug === $targetSlug || strtoupper(trim($p->model_name)) === $targetUpper) {
                return $p;
            }

            $pBrand = (string) ($p->brand?->name ?? '');
            $pCluster = $this->generateClusterKey($pBrand, $this->cleanModelString($p->model_name, $pBrand));
            if ($pCluster === $targetCluster) {
                return $p;
            }
        }

        return null;
    }
}
