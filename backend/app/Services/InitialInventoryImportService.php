<?php

namespace App\Services;

use App\Models\Branch;
use App\Models\InventoryBatch;
use App\Models\InventoryUnit;
use App\Models\Product;
use App\Models\ProductVariant;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\IOFactory;

class InitialInventoryImportService
{
    private const STAGING_DIR = 'initial_import_staging';

    public function __construct(
        private readonly VariantService $variantService,
        private readonly StockMovementService $movementService,
    ) {}

    /**
     * Analiza el Excel General (02 EXCEL GENERAL) con sus 5 hojas y colores XML,
     * guarda el staging temporal en disco y devuelve la previsualización agrupada.
     */
    public function extractPreview(string $filePath, ?string $originalFileName = null): array
    {
        // IMPORTANTE: setReadDataOnly(false) para poder leer los colores RGB de fondo de celda (estados)
        $reader = IOFactory::createReaderForFile($filePath);
        $reader->setReadDataOnly(false);
        $spreadsheet = $reader->load($filePath);

        $dbProducts = Product::with(['brand', 'category'])->get();
        $dbProductsById = $dbProducts->keyBy('id');
        $dbBranches = Branch::all();

        $existingSerials = InventoryUnit::withTrashed()
            ->pluck('serial')
            ->map(fn($s) => strtoupper(trim((string) $s)))
            ->flip()
            ->all();

        $rows = [];
        $modelGroups = [];
        $variantGroups = []; // "group_key::signature" => preview variant bucket
        $locationMap = []; // raw_location_key => { label, branch_id, count }
        $bySheet = [];
        $includedSheets = [];
        $skippedSheets = [];
        $byStatus = [];
        $sampleWarnings = [];
        $seenInFile = [];
        $catalogExtractor = app(ExcelCatalogExtractorService::class);

        $totalRows = 0;
        $totalNewSerials = 0;
        $totalDuplicateSerials = 0;
        $totalMissingSerials = 0;
        $totalSlashAliases = 0;
        $totalSkippedExited = 0;

        foreach ($spreadsheet->getSheetNames() as $sheetName) {
            $worksheet = $spreadsheet->getSheetByName($sheetName);
            if (! $worksheet) {
                continue;
            }

            if ($skipReason = $catalogExtractor->shouldSkipSheet($sheetName, $worksheet)) {
                $skippedSheets[] = [
                    'name' => $sheetName,
                    'reason' => $skipReason,
                ];
                continue;
            }

            $highestRow = $worksheet->getHighestDataRow();
            $highestCol = $worksheet->getHighestDataColumn();
            if ($highestRow < 2) {
                continue;
            }

            $maxColIndex = Coordinate::columnIndexFromString($highestCol);
            $headerRow = null;
            $cols = [];

            for ($r = 1; $r <= min(5, $highestRow); $r++) {
                $candidate = $this->detectColumns($worksheet, $r, $maxColIndex);
                if (($candidate['model'] !== null || $candidate['product_id'] !== null) && $candidate['serial'] !== null) {
                    $headerRow = $r;
                    $cols = $candidate;
                    break;
                }
            }

            if ($headerRow === null) {
                continue;
            }

            $includedSheets[] = $sheetName;

            $sheetCount = 0;

            for ($row = $headerRow + 1; $row <= $highestRow; $row++) {
                $rawProductId = $cols['product_id'] !== null ? $this->cellStr($worksheet, $cols['product_id'], $row) : '';
                $explicitProduct = (is_numeric($rawProductId) && (int) $rawProductId > 0)
                    ? $dbProductsById->get((int) $rawProductId)
                    : null;

                $rawModel = $cols['model'] !== null ? $this->cellStr($worksheet, $cols['model'], $row) : '';
                $rawSerial = $this->cellStr($worksheet, $cols['serial'], $row);

                if ($rawModel === '' && $rawSerial === '' && ! $explicitProduct) {
                    continue;
                }
                if (in_array(strtoupper($rawModel), ['TOTAL', 'SUBTOTAL', '-'], true)) {
                    continue;
                }

                $rawBrand = $cols['brand'] !== null ? $this->cellStr($worksheet, $cols['brand'], $row) : '';
                $rawType = $cols['type'] !== null ? $this->cellStr($worksheet, $cols['type'], $row) : '';
                $rawCpu = $cols['cpu'] !== null ? $this->cellStr($worksheet, $cols['cpu'], $row) : '';
                $rawRam = $cols['ram'] !== null ? $this->cellStr($worksheet, $cols['ram'], $row) : '';
                $rawDisk = $cols['disk'] !== null ? $this->cellStr($worksheet, $cols['disk'], $row) : '';
                $rawVideo = $cols['video'] !== null ? $this->cellStr($worksheet, $cols['video'], $row) : '';
                $rawCat = $cols['cat'] !== null ? $this->cellStr($worksheet, $cols['cat'], $row) : '';
                $rawDetails = $cols['details'] !== null ? $this->cellStr($worksheet, $cols['details'], $row) : '';
                $rawPrice = $cols['price'] !== null ? $this->parsePrice($worksheet->getCell(Coordinate::stringFromColumnIndex($cols['price']) . $row)->getCalculatedValue()) : null;
                $rawLocation = $cols['location'] !== null ? $this->cellStr($worksheet, $cols['location'], $row) : '';
                $rawStatusOverride = $cols['status_override'] !== null ? strtoupper(trim($this->cellStr($worksheet, $cols['status_override'], $row))) : '';
                $colATag = strtoupper(trim($this->cellStr($worksheet, 1, $row)));

                // Omitir automáticamente filas ya vendidas o salidas por garantía en hojas de stock activo
                if ($this->isExitedRowStatus($rawStatusOverride)) {
                    $totalSkippedExited++;
                    if (count($sampleWarnings) < 60) {
                        $sampleWarnings[] = [
                            'type' => 'SKIPPED_EXITED',
                            'sheet' => $sheetName,
                            'row' => $row,
                            'model' => $rawModel,
                            'serial' => $rawSerial ?: '(vacío)',
                            'message' => "Fila omitida automáticamente por estado '{$rawStatusOverride}' (equipo ya salido)",
                        ];
                    }
                    continue;
                }

                // Color de fondo en columna DETALLES (mapeo oficial de colores de estados)
                $cellColorRgb = $cols['details'] !== null
                    ? $this->getCellFillRgb($worksheet, $cols['details'], $row)
                    : null;

                // Resolver ubicación lógica (clave para mapear a branch_id) y moneda operativa (BOB / PEN)
                $locationKey = $this->resolveLocationKey($sheetName, $rawLocation);
                if (! isset($locationMap[$locationKey])) {
                    $matchedBranch = $this->matchBranch($locationKey, $dbBranches);
                    $locCurrency = strtoupper((string) ($matchedBranch?->currency ?: (preg_match('/PER[UÚ]/iu', $locationKey) ? 'PEN' : 'BOB')));
                    $locationMap[$locationKey] = [
                        'location_key' => $locationKey,
                        'branch_id' => $matchedBranch?->id,
                        'branch_name' => $matchedBranch?->name,
                        'currency' => $locCurrency,
                        'currency_symbol' => $locCurrency === 'PEN' ? 'S/' : 'Bs.',
                        'count' => 0,
                    ];
                }
                $locationMap[$locationKey]['count']++;
                $rowCurrency = $locationMap[$locationKey]['currency'];

                // Resolver estado operativo (ESTADO_ERP explícito > etiqueta Col A > color XML)
                $status = $this->normalizeExplicitStatus($rawStatusOverride)
                    ?? $this->resolveStatus($sheetName, $colATag, $cellColorRgb);
                $grade = $this->normalizeGrade($rawCat);

                // Limpiar y normalizar serial (preservando sufijos /G, /T, /G2 en serial_alias)
                [$cleanSerial, $serialAlias, $serialState] = $this->parseSerial($rawSerial);

                if ($serialState === 'MISSING') {
                    $totalMissingSerials++;
                    if (count($sampleWarnings) < 60) {
                        $sampleWarnings[] = [
                            'type' => 'MISSING_SERIAL',
                            'sheet' => $sheetName,
                            'row' => $row,
                            'model' => $rawModel,
                            'serial' => $rawSerial ?: '(vacío)',
                            'message' => 'Sin número de serie válido (se puede autogenerar código interno)',
                        ];
                    }
                } else {
                    if ($serialAlias !== null) {
                        $totalSlashAliases++;
                    }

                    // Si el serial base ya apareció en el mismo archivo o en BD, intentar usar el serial completo si tenía alias, o marcar duplicado
                    if (isset($existingSerials[$cleanSerial]) || isset($seenInFile[$cleanSerial])) {
                        if ($serialAlias !== null && ! isset($existingSerials[$serialAlias]) && ! isset($seenInFile[$serialAlias])) {
                            $cleanSerial = $serialAlias;
                            $seenInFile[$cleanSerial] = true;
                            $totalNewSerials++;
                        } else {
                            $serialState = 'DUPLICATE';
                            $totalDuplicateSerials++;
                            if (count($sampleWarnings) < 60) {
                                $sampleWarnings[] = [
                                    'type' => 'DUPLICATE',
                                    'sheet' => $sheetName,
                                    'row' => $row,
                                    'model' => $rawModel,
                                    'serial' => $cleanSerial,
                                    'message' => isset($existingSerials[$cleanSerial])
                                        ? 'Serial ya existe en el inventario del ERP (se omitirá)'
                                        : 'Serial duplicado dentro del mismo Excel (se omitirá)',
                                ];
                            }
                        }
                    } else {
                        $seenInFile[$cleanSerial] = true;
                        $totalNewSerials++;
                    }
                }

                // Agrupación de modelo (PRODUCT_ID explícito tiene prioridad 100% determinista)
                $cleanedModel = $this->cleanModelString($rawModel, $rawBrand);
                $groupKey = $explicitProduct
                    ? "PID::{$explicitProduct->id}"
                    : $this->generateClusterKey($rawBrand, $cleanedModel);

                if (! isset($modelGroups[$groupKey])) {
                    $matchedProduct = $explicitProduct ?? $this->matchProduct($cleanedModel, $rawBrand, $dbProducts);
                    $modelGroups[$groupKey] = [
                        'group_key' => $groupKey,
                        'brand_raw' => $rawBrand ?: ($explicitProduct?->brand?->name ?? ''),
                        'type_raw' => $rawType ?: ($explicitProduct?->category?->name ?? ''),
                        'model_raw' => $cleanedModel !== '' ? $cleanedModel : ($rawModel ?: ($explicitProduct?->model_name ?? '')),
                        'product_id' => $matchedProduct?->id,
                        'matched_product_name' => $matchedProduct
                            ? trim(($matchedProduct->brand?->name ? $matchedProduct->brand->name . ' ' : '') . $matchedProduct->model_name)
                            : null,
                        'total_units' => 0,
                        'ready_units' => 0,
                        'duplicate_units' => 0,
                        'missing_serial_units' => 0,
                        'action' => 'IMPORT',
                    ];
                }

                $modelGroups[$groupKey]['total_units']++;
                if ($serialState === 'OK') {
                    $modelGroups[$groupKey]['ready_units']++;
                } elseif ($serialState === 'DUPLICATE') {
                    $modelGroups[$groupKey]['duplicate_units']++;
                } else {
                    $modelGroups[$groupKey]['missing_serial_units']++;
                }

                $byStatus[$status] = ($byStatus[$status] ?? 0) + 1;
                $sheetCount++;
                $totalRows++;

                // Guardar fila normalizada para el commit (sin duplicados ya descartados)
                if ($serialState !== 'DUPLICATE') {
                    [$storageCap, $storageType] = $this->parseStorage($rawDisk);
                    $cpu = $this->normalizeHardwareText($rawCpu);
                    $ramGb = $this->parseRamGb($rawRam);
                    $gpu = $this->normalizeGpu($rawVideo);

                    $matchedForVar = $modelGroups[$groupKey]['product_id']
                        ? $dbProductsById->get($modelGroups[$groupKey]['product_id'])
                        : null;
                    $requiresSpecs = $matchedForVar?->category ? (bool) $matchedForVar->category->requires_specs : true;

                    $hasHardware = ($cpu !== null || $ramGb !== null || $storageCap !== null);
                    $effectiveGpu = $gpu ?? ($requiresSpecs && $hasHardware ? 'Integrada' : null);

                    $varAttrs = $requiresSpecs
                        ? [
                            'cpu' => $cpu,
                            'ram_gb' => $ramGb,
                            'storage_capacity' => $storageCap,
                            'storage_type' => $storageType,
                            'gpu' => $effectiveGpu,
                        ]
                        : [];
                    $varSignature = ProductVariant::makeSignature($this->variantService->normalize($varAttrs));
                    $variantKey = "{$groupKey}::{$varSignature}::{$rowCurrency}";

                    if (! isset($variantGroups[$variantKey])) {
                        $variantGroups[$variantKey] = [
                            'variant_key' => $variantKey,
                            'group_key' => $groupKey,
                            'product_id' => $modelGroups[$groupKey]['product_id'],
                            'matched_product_name' => $modelGroups[$groupKey]['matched_product_name'],
                            'brand_raw' => $modelGroups[$groupKey]['brand_raw'],
                            'model_raw' => $modelGroups[$groupKey]['model_raw'],
                            'currency' => $rowCurrency,
                            'currency_symbol' => $rowCurrency === 'PEN' ? 'S/' : 'Bs.',
                            'requires_specs' => $requiresSpecs,
                            'cpu' => $requiresSpecs ? $cpu : null,
                            'ram_gb' => $requiresSpecs ? $ramGb : null,
                            'storage_capacity' => $requiresSpecs ? $storageCap : null,
                            'storage_type' => $requiresSpecs ? $storageType : null,
                            'gpu' => $requiresSpecs ? $effectiveGpu : null,
                            'units_count' => 0,
                            'raw_prices' => ['A' => [], 'B' => [], 'C' => [], 'D' => []],
                        ];
                    }
                    $variantGroups[$variantKey]['units_count']++;
                    if ($rawPrice !== null && $rawPrice > 0) {
                        $variantGroups[$variantKey]['raw_prices'][$grade][] = (float) $rawPrice;
                    }

                    $rows[] = [
                        'sheet' => $sheetName,
                        'row' => $row,
                        'group_key' => $groupKey,
                        'variant_key' => $variantKey,
                        'location_key' => $locationKey,
                        'currency' => $rowCurrency,
                        'serial' => $cleanSerial,
                        'serial_alias' => $serialAlias,
                        'serial_state' => $serialState,
                        'grade' => $grade,
                        'status' => $status,
                        'details' => $rawDetails !== '' ? mb_substr($rawDetails, 0, 1000) : null,
                        'price' => $rawPrice,
                        'cpu' => $cpu,
                        'ram_gb' => $ramGb,
                        'storage_capacity' => $storageCap,
                        'storage_type' => $storageType,
                        'gpu' => $effectiveGpu,
                    ];
                }
            }

            if ($sheetCount > 0) {
                $bySheet[$sheetName] = $sheetCount;
            }
        }

        if ($totalRows === 0) {
            throw ValidationException::withMessages([
                'excel_file' => 'No se encontraron filas de inventario válidas. Verifique que el Excel contenga columnas MODELO y SERIAL.',
            ]);
        }

        // Ordenar grupos: primero los sin ficha asociada, luego por volumen descendente
        $groupList = array_values($modelGroups);
        usort($groupList, function ($a, $b) {
            $aMiss = $a['product_id'] === null ? 0 : 1;
            $bMiss = $b['product_id'] === null ? 0 : 1;
            if ($aMiss !== $bMiss) {
                return $aMiss <=> $bMiss;
            }

            return $b['total_units'] <=> $a['total_units'];
        });

        $locationsList = array_values($locationMap);

        // Detectar posibles variantes duplicadas (mismo modelo + misma RAM + mismo disco) y calcular precios modales por CAT
        $coreBuckets = [];
        foreach ($variantGroups as $vKey => $vg) {
            if (! $vg['requires_specs']) {
                continue;
            }
            $core = $vg['group_key'] . '::' . ($vg['ram_gb'] ?? '0') . '::' . strtoupper(trim(($vg['storage_capacity'] ?? '') . ' ' . ($vg['storage_type'] ?? '')));
            $coreBuckets[$core][] = $vKey;
        }
        $possibleDupKeys = [];
        foreach ($coreBuckets as $keys) {
            if (count($keys) > 1) {
                foreach ($keys as $k) {
                    $possibleDupKeys[$k] = true;
                }
            }
        }

        $variantList = [];
        foreach ($variantGroups as $vKey => $vg) {
            $pricesByGrade = [];
            $hasDispersion = false;
            foreach (['A', 'B', 'C', 'D'] as $g) {
                $pList = $vg['raw_prices'][$g] ?? [];
                if (empty($pList)) {
                    $pricesByGrade[$g] = null;
                    continue;
                }
                $freq = [];
                foreach ($pList as $pv) {
                    $pk = number_format($pv, 2, '.', '');
                    $freq[$pk] = ($freq[$pk] ?? 0) + 1;
                }
                uksort($freq, function ($ka, $kb) use ($freq) {
                    if ($freq[$ka] !== $freq[$kb]) {
                        return $freq[$kb] <=> $freq[$ka];
                    }

                    return (float) $kb <=> (float) $ka;
                });
                $modalPrice = (float) array_key_first($freq);
                $uniqueCount = count($freq);
                if ($uniqueCount > 1) {
                    $hasDispersion = true;
                }
                $pricesByGrade[$g] = [
                    'modal' => $modalPrice,
                    'unique_count' => $uniqueCount,
                ];
            }

            unset($vg['raw_prices']);
            $vg['prices_by_grade'] = $pricesByGrade;
            $vg['has_price_dispersion'] = $hasDispersion;
            $vg['possible_duplicate'] = isset($possibleDupKeys[$vKey]);
            $variantList[] = $vg;
        }

        usort($variantList, function ($a, $b) {
            $dupA = $a['possible_duplicate'] ? 0 : 1;
            $dupB = $b['possible_duplicate'] ? 0 : 1;
            if ($dupA !== $dupB) {
                return $dupA <=> $dupB;
            }
            $mCmp = strcmp((string) ($a['matched_product_name'] ?? $a['model_raw']), (string) ($b['matched_product_name'] ?? $b['model_raw']));

            return $mCmp !== 0 ? $mCmp : ($b['units_count'] <=> $a['units_count']);
        });

        // Guardar archivo temporal de staging para commit rápido
        $stagingToken = (string) Str::uuid();
        $stagingPayload = [
            'created_at' => now()->toIso8601String(),
            'file_name' => $originalFileName,
            'rows' => $rows,
            'default_locations' => collect($locationsList)->pluck('branch_id', 'location_key')->all(),
        ];

        Storage::disk('local')->put(
            self::STAGING_DIR . "/{$stagingToken}.json",
            json_encode($stagingPayload, JSON_UNESCAPED_UNICODE)
        );

        return [
            'staging_token' => $stagingToken,
            'summary' => [
                'file_name' => $originalFileName,
                'total_rows' => $totalRows,
                'total_new_serials' => $totalNewSerials,
                'total_duplicate_serials' => $totalDuplicateSerials,
                'total_missing_serials' => $totalMissingSerials,
                'total_slash_aliases' => $totalSlashAliases,
                'total_skipped_exited' => $totalSkippedExited,
                'total_model_groups' => count($groupList),
                'total_variant_groups' => count($variantList),
                'possible_duplicate_variants' => count(array_filter($variantList, fn($v) => $v['possible_duplicate'])),
                'unmatched_groups' => count(array_filter($groupList, fn($g) => $g['product_id'] === null)),
                'included_sheets' => $includedSheets,
                'skipped_sheets' => $skippedSheets,
                'by_sheet' => $bySheet,
                'by_status' => $byStatus,
            ],
            'branch_mappings' => $locationsList,
            'model_groups' => $groupList,
            'variant_groups' => $variantList,
            'sample_warnings' => $sampleWarnings,
        ];
    }

    /**
     * Ejecuta la carga masiva del inventario inicial en una transacción:
     * crea variantes técnicas, actualiza precios por CAT, crea unidades en sus sucursales
     * y registra trazabilidad en stock_movements.
     */
    public function commitImport(array $data, ?int $userId): array
    {
        $token = $data['staging_token'];
        $stagingPath = self::STAGING_DIR . "/{$token}.json";

        if (! Storage::disk('local')->exists($stagingPath)) {
            throw ValidationException::withMessages([
                'staging_token' => 'La sesión de previsualización expiró o no existe. Vuelve a subir el archivo Excel.',
            ]);
        }

        $staging = json_decode((string) Storage::disk('local')->get($stagingPath), true);
        $rows = $staging['rows'] ?? [];
        $defaultLocations = $staging['default_locations'] ?? [];

        // Aplicar overrides manuales de variantes editados en la Tab 2 del Staging (permite fusionar textos distintos antes del commit)
        $variantOverrides = is_array($data['variant_overrides'] ?? null) ? $data['variant_overrides'] : [];
        if (! empty($variantOverrides)) {
            foreach ($rows as &$r) {
                $vKey = $r['variant_key'] ?? null;
                if ($vKey !== null && isset($variantOverrides[$vKey]) && is_array($variantOverrides[$vKey])) {
                    $ov = $variantOverrides[$vKey];
                    if (array_key_exists('cpu', $ov)) {
                        $r['cpu'] = $ov['cpu'] !== null && trim((string) $ov['cpu']) !== '' ? mb_substr(trim((string) $ov['cpu']), 0, 120) : null;
                    }
                    if (array_key_exists('ram_gb', $ov)) {
                        $r['ram_gb'] = is_numeric($ov['ram_gb']) && (int) $ov['ram_gb'] > 0 ? (int) $ov['ram_gb'] : null;
                    }
                    if (array_key_exists('storage_capacity', $ov)) {
                        $r['storage_capacity'] = $ov['storage_capacity'] !== null && trim((string) $ov['storage_capacity']) !== '' ? strtoupper(trim((string) $ov['storage_capacity'])) : null;
                    }
                    if (array_key_exists('storage_type', $ov)) {
                        $r['storage_type'] = $ov['storage_type'] !== null && trim((string) $ov['storage_type']) !== '' ? trim((string) $ov['storage_type']) : null;
                    }
                    if (array_key_exists('gpu', $ov)) {
                        $r['gpu'] = $ov['gpu'] !== null && trim((string) $ov['gpu']) !== '' ? mb_substr(trim((string) $ov['gpu']), 0, 120) : null;
                    }
                }
            }
            unset($r);
        }

        // Mapa de decisiones del usuario por group_key
        $groupDecisions = [];
        foreach ($data['groups'] as $g) {
            $groupDecisions[$g['group_key']] = [
                'action' => $g['action'] ?? 'IMPORT',
                'product_id' => $g['product_id'] ?? null,
            ];
        }

        $branchOverrides = $data['branch_overrides'] ?? [];
        $generateInternalSerials = (bool) ($data['generate_internal_serials'] ?? true);
        $syncVariantPrices = (bool) ($data['sync_variant_prices'] ?? true);

        $fallbackBranch = Branch::where('code', 'DEP-C')->first()
            ?? Branch::where('type', 'warehouse')->first()
            ?? Branch::firstOrFail();
        $branchesById = Branch::all()->keyBy('id');

        $createdUnits = 0;
        $createdVariants = 0;
        $updatedPrices = 0;
        $skippedDuplicate = 0;
        $skippedUnmatched = 0;
        $skippedMissingSerial = 0;
        $generatedSerialsCount = 0;

        $batchCode = 'MIG-INICIAL-' . now()->format('Ymd-His');
        $productCache = [];
        $variantCache = []; // "productId::signature" => ProductVariant
        $priceRegistry = []; // "variantId::currency::grade" => price (evita múltiples writes iguales)

        // Pre-calcular la moda (precio más frecuente) por (producto + firma de variante + moneda + CAT)
        // para que nunca se mezclen Bs. (BOB) con Soles (PEN) ni un precio excepcional distorsione el tarifario.
        $modalPrices = []; // "productId::signature::currency::grade" => float
        if ($syncVariantPrices) {
            $priceCounts = []; // key => [priceStr => ['count' => int, 'price' => float]]
            foreach ($rows as $row) {
                $decision = $groupDecisions[$row['group_key']] ?? null;
                if (! $decision || $decision['action'] !== 'IMPORT' || empty($decision['product_id'])) {
                    continue;
                }
                $price = $row['price'] ?? null;
                if ($price === null || $price <= 0) {
                    continue;
                }
                if (($row['serial_state'] ?? '') === 'MISSING' && ! $generateInternalSerials) {
                    continue;
                }

                $locKey = $row['location_key'];
                $rowBranchId = (int) (($branchOverrides[$locKey] ?? $defaultLocations[$locKey] ?? $fallbackBranch->id) ?: $fallbackBranch->id);
                $rowCurrency = strtoupper((string) ($branchesById->get($rowBranchId)?->currency ?: ($row['currency'] ?? 'BOB')));

                $productId = (int) $decision['product_id'];
                if (! isset($productCache[$productId])) {
                    $productCache[$productId] = Product::with('category')->findOrFail($productId);
                }
                $variantData = $this->buildVariantPayload($productCache[$productId], $row);
                $signature = ProductVariant::makeSignature($this->variantService->normalize($variantData));
                $mKey = "{$productId}::{$signature}::{$rowCurrency}::{$row['grade']}";
                $priceKey = number_format((float) $price, 2, '.', '');

                if (! isset($priceCounts[$mKey][$priceKey])) {
                    $priceCounts[$mKey][$priceKey] = ['count' => 0, 'price' => (float) $price];
                }
                $priceCounts[$mKey][$priceKey]['count']++;
            }

            foreach ($priceCounts as $mKey => $entries) {
                uasort($entries, function (array $a, array $b) {
                    if ($a['count'] !== $b['count']) {
                        return $b['count'] <=> $a['count'];
                    }

                    return $b['price'] <=> $a['price'];
                });
                $best = reset($entries);
                if ($best !== false) {
                    $modalPrices[$mKey] = $best['price'];
                }
            }
        }

        $batch = DB::transaction(function () use (
            $rows,
            $groupDecisions,
            $defaultLocations,
            $branchOverrides,
            $fallbackBranch,
            $branchesById,
            $generateInternalSerials,
            $syncVariantPrices,
            $userId,
            $batchCode,
            $staging,
            $modalPrices,
            &$productCache,
            &$variantCache,
            &$priceRegistry,
            &$createdUnits,
            &$createdVariants,
            &$updatedPrices,
            &$skippedDuplicate,
            &$skippedUnmatched,
            &$skippedMissingSerial,
            &$generatedSerialsCount
        ) {
            // Crear lote técnico de auditoría para la migración inicial
            $auditBatch = InventoryBatch::create([
                'code' => $batchCode,
                'supplier' => 'Migración Inventario Inicial' . (! empty($staging['file_name']) ? ' - ' . pathinfo($staging['file_name'], PATHINFO_FILENAME) : ''),
                'branch_id' => $fallbackBranch->id,
                'received_by' => $userId,
                'received_at' => now(),
                'expected_quantity' => 0,
                'received_quantity' => 0,
                'status' => 'FINALIZADO',
                'notes' => 'Carga masiva de inventario inicial desde Excel General (5 hojas).',
            ]);

            foreach ($rows as $row) {
                $decision = $groupDecisions[$row['group_key']] ?? null;
                if (! $decision || $decision['action'] !== 'IMPORT' || empty($decision['product_id'])) {
                    $skippedUnmatched++;

                    continue;
                }

                $serial = $row['serial'] ?? '';
                $serialAlias = $row['serial_alias'] ?? null;

                if ($row['serial_state'] === 'MISSING' || $serial === '') {
                    if (! $generateInternalSerials) {
                        $skippedMissingSerial++;

                        continue;
                    }
                    $serial = $this->generateInternalSerial($row['sheet'], $row['row']);
                    $generatedSerialsCount++;
                }

                // Verificar duplicado en BD (por seguridad contra concurrencia)
                if (InventoryUnit::withTrashed()->where('serial', $serial)->exists()) {
                    $skippedDuplicate++;

                    continue;
                }

                // Cargar producto con caché en memoria
                $productId = (int) $decision['product_id'];
                if (! isset($productCache[$productId])) {
                    $productCache[$productId] = Product::with('category')->findOrFail($productId);
                }
                /** @var Product $product */
                $product = $productCache[$productId];

                // Resolver sucursal/almacén destino
                $locKey = $row['location_key'];
                $branchId = $branchOverrides[$locKey] ?? $defaultLocations[$locKey] ?? $fallbackBranch->id;
                $branchId = (int) ($branchId ?: $fallbackBranch->id);

                // Crear o reutilizar Variante Técnica (Nivel 2)
                $variantData = $this->buildVariantPayload($product, $row);
                $normalizedAttrs = $this->variantService->normalize($variantData);
                $signature = ProductVariant::makeSignature($normalizedAttrs);
                $vCacheKey = "{$product->id}::{$signature}";

                if (! isset($variantCache[$vCacheKey])) {
                    [$variant, $wasCreated] = $this->variantService->findOrCreate($product, $variantData);
                    $variantCache[$vCacheKey] = $variant;
                    if ($wasCreated) {
                        $createdVariants++;
                    }
                }
                /** @var ProductVariant $variant */
                $variant = $variantCache[$vCacheKey];

                $grade = $row['grade'];
                $price = $row['price'];
                $priceOverride = null;
                $currency = strtoupper((string) ($branchesById->get($branchId)?->currency ?: ($row['currency'] ?? 'BOB')));

                // Sincronizar matriz de precios (variante × moneda × CAT) usando el precio modal del grupo
                if ($syncVariantPrices && $price !== null && $price > 0) {
                    $pKey = "{$variant->id}::{$currency}::{$grade}";
                    $mKey = "{$product->id}::{$signature}::{$currency}::{$grade}";
                    $matrixPrice = $modalPrices[$mKey] ?? (float) $price;

                    if (! isset($priceRegistry[$pKey])) {
                        $this->variantService->syncPrices($variant, [
                            ['grade' => $grade, 'currency' => $currency, 'price' => $matrixPrice],
                        ], $currency);
                        $priceRegistry[$pKey] = $matrixPrice;
                        $updatedPrices++;
                    }

                    if (abs($priceRegistry[$pKey] - (float) $price) > 0.01) {
                        // Si esta unidad particular tenía un precio distinto al de la matriz, conservarlo en price_override
                        $priceOverride = (float) $price;
                    }
                }

                $status = $row['status'];
                $isApproved = in_array($status, ['DISPONIBLE', 'DISPONIBLE_CON_DETALLE'], true);

                $unit = InventoryUnit::create([
                    'product_id' => $product->id,
                    'variant_id' => $variant->id,
                    'branch_id' => $branchId,
                    'batch_id' => $auditBatch->id,
                    'serial' => $serial,
                    'serial_alias' => $serialAlias,
                    'condition_grade' => $grade,
                    'status' => $status,
                    'details' => $row['details'],
                    'price_override' => $priceOverride,
                    'tested_by' => $isApproved ? $userId : null,
                    'tested_at' => $isApproved ? now() : null,
                    'approved_by' => $isApproved ? $userId : null,
                    'approved_at' => $isApproved ? now() : null,
                    'is_approved' => $isApproved,
                ]);

                $this->movementService->recordMovement(
                    unit: $unit,
                    movementType: 'INGRESO_INICIAL',
                    toStatus: $status,
                    fromStatus: 'MIGRACION',
                    fromBranchId: $branchId,
                    toBranchId: $branchId,
                    userId: $userId,
                    reference: $auditBatch,
                    notes: "Carga inventario inicial ({$row['sheet']} fila {$row['row']})"
                );

                $createdUnits++;
            }

            $auditBatch->update([
                'expected_quantity' => $createdUnits,
                'received_quantity' => $createdUnits,
            ]);

            return $auditBatch;
        });

        // Limpiar archivo temporal de staging
        Storage::disk('local')->delete($stagingPath);

        return [
            'batch_id' => $batch->id,
            'batch_code' => $batch->code,
            'created_units' => $createdUnits,
            'created_variants' => $createdVariants,
            'updated_prices' => $updatedPrices,
            'generated_internal_serials' => $generatedSerialsCount,
            'skipped_duplicate' => $skippedDuplicate,
            'skipped_unmatched' => $skippedUnmatched,
            'skipped_missing_serial' => $skippedMissingSerial,
        ];
    }

    private function detectColumns($worksheet, int $row, int $maxColIndex): array
    {
        $cols = [
            'product_id' => null,
            'location' => null,
            'type' => null,
            'brand' => null,
            'model' => null,
            'cpu' => null,
            'ram' => null,
            'disk' => null,
            'video' => null,
            'serial' => null,
            'cat' => null,
            'details' => null,
            'price' => null,
            'status_override' => null,
        ];

        for ($c = 1; $c <= $maxColIndex; $c++) {
            $title = strtoupper(trim($this->cellStr($worksheet, $c, $row)));
            if ($title === '') {
                continue;
            }

            if ($cols['product_id'] === null && in_array($title, ['PRODUCT_ID', 'PRODUCT ID', 'ID_FICHA', 'FICHA_ID'], true)) {
                $cols['product_id'] = $c;
            } elseif ($cols['location'] === null && (str_contains($title, 'UBICACI') || str_contains($title, 'DEPOSITO'))) {
                $cols['location'] = $c;
            } elseif ($cols['type'] === null && (str_contains($title, 'EQUIPO') || str_contains($title, 'TIPO') || str_contains($title, 'CATEGOR'))) {
                $cols['type'] = $c;
            } elseif ($cols['brand'] === null && (str_contains($title, 'MARCA') || $title === 'MFG' || $title === 'BRAND')) {
                $cols['brand'] = $c;
            } elseif ($cols['model'] === null && (str_contains($title, 'MODELO') || $title === 'MODEL')) {
                $cols['model'] = $c;
            } elseif ($cols['cpu'] === null && (str_contains($title, 'PROCESADOR') || $title === 'CPU')) {
                $cols['cpu'] = $c;
            } elseif ($cols['ram'] === null && ($title === 'RAM' || str_contains($title, 'MEMORIA'))) {
                $cols['ram'] = $c;
            } elseif ($cols['disk'] === null && (str_contains($title, 'DISCO') || $title === 'HDD' || $title === 'SSD')) {
                $cols['disk'] = $c;
            } elseif ($cols['video'] === null && (str_contains($title, 'VIDEO') || $title === 'GPU')) {
                $cols['video'] = $c;
            } elseif ($cols['serial'] === null && (str_contains($title, 'SERIAL') || str_contains($title, 'SERIE'))) {
                $cols['serial'] = $c;
            } elseif ($cols['cat'] === null && (str_starts_with($title, 'CAT') || $title === 'GRADE' || $title === 'GRADO')) {
                $cols['cat'] = $c;
            } elseif ($cols['details'] === null && (str_contains($title, 'DETALLE') || str_contains($title, 'OBSERV'))) {
                $cols['details'] = $c;
            } elseif ($cols['price'] === null && (str_contains($title, 'PRECIO') || $title === 'PRICE')) {
                $cols['price'] = $c;
            } elseif ($cols['status_override'] === null && in_array($title, ['ESTADO_ERP', 'ESTADO'], true)) {
                $cols['status_override'] = $c;
            }
        }

        return $cols;
    }

    private function cellStr($worksheet, int $colIndex, int $row): string
    {
        $colLetter = Coordinate::stringFromColumnIndex($colIndex);
        $val = $worksheet->getCell($colLetter . $row)->getValue();
        if ($val instanceof \PhpOffice\PhpSpreadsheet\RichText\RichText) {
            $val = $val->getPlainText();
        }

        return trim((string) $val);
    }

    private function getCellFillRgb($worksheet, int $colIndex, int $row): ?string
    {
        $colLetter = Coordinate::stringFromColumnIndex($colIndex);
        $fill = $worksheet->getStyle($colLetter . $row)->getFill();
        if (! $fill || $fill->getFillType() === \PhpOffice\PhpSpreadsheet\Style\Fill::FILL_NONE) {
            return null;
        }

        $rgb = strtoupper((string) $fill->getStartColor()->getRGB());
        if ($rgb === '' || $rgb === '000000' || $rgb === 'FFFFFF') {
            return null;
        }

        return $rgb;
    }

    private function resolveLocationKey(string $sheetName, string $rawLocation): string
    {
        $sheetUpper = strtoupper(trim($sheetName));
        if ($sheetUpper === 'I.G.' || $sheetUpper === 'IG' || str_contains($sheetUpper, 'GENERAL')) {
            return $rawLocation !== '' ? trim($rawLocation) : 'Almacen';
        }

        return trim($sheetName);
    }

    private function matchBranch(string $locationKey, $dbBranches): ?Branch
    {
        $upper = strtoupper(trim($locationKey));

        $hints = [
            'DEPOSITO C' => ['codes' => ['DEP-C', 'DEP-1'], 'names' => ['CALATAYUD']],
            'DEPÓSITO C' => ['codes' => ['DEP-C', 'DEP-1'], 'names' => ['CALATAYUD']],
            'ALMACEN' => ['codes' => ['DEP-C', 'DEP-1'], 'names' => ['CALATAYUD']],
            'ALMACÉN' => ['codes' => ['DEP-C', 'DEP-1'], 'names' => ['CALATAYUD']],
            'DEPOSITO' => ['codes' => ['DEP-C', 'DEP-1'], 'names' => ['CALATAYUD']],
            'DEPÓSITO' => ['codes' => ['DEP-C', 'DEP-1'], 'names' => ['CALATAYUD']],
            'BAJAR' => ['codes' => ['DEP-C', 'DEP-1'], 'names' => ['CALATAYUD']],
            'DEPOSITO K' => ['codes' => ['DEP-K', 'DEP-2'], 'names' => ['KOLLASUYO']],
            'DEPÓSITO K' => ['codes' => ['DEP-K', 'DEP-2'], 'names' => ['KOLLASUYO']],
            'DEPOSITO 3' => ['codes' => ['DEP-3'], 'names' => ['EYZAGUIRRE']],
            'DEPÓSITO 3' => ['codes' => ['DEP-3'], 'names' => ['EYZAGUIRRE']],
            'LP T1' => ['codes' => ['LPZ-1'], 'names' => ['LA PAZ 1']],
            'LA PAZ 1' => ['codes' => ['LPZ-1'], 'names' => ['LA PAZ 1']],
            'LP T2' => ['codes' => ['LPZ-2'], 'names' => ['LA PAZ 2']],
            'LA PAZ 2' => ['codes' => ['LPZ-2'], 'names' => ['LA PAZ 2']],
            'CBBA' => ['codes' => ['CBBA-1'], 'names' => ['COCHABAMBA']],
            'COCHABAMBA' => ['codes' => ['CBBA-1'], 'names' => ['COCHABAMBA']],
            'SCZ' => ['codes' => ['SCZ-1'], 'names' => ['SANTA CRUZ']],
            'SANTA CRUZ' => ['codes' => ['SCZ-1'], 'names' => ['SANTA CRUZ']],
            'ALMACEN SCZ' => ['codes' => ['DEP-SCZ', 'SCZ-1'], 'names' => ['ALMACÉN SANTA CRUZ', 'ALMACEN SANTA CRUZ', 'SANTA CRUZ']],
            'ALMACÉN SCZ' => ['codes' => ['DEP-SCZ', 'SCZ-1'], 'names' => ['ALMACÉN SANTA CRUZ', 'ALMACEN SANTA CRUZ', 'SANTA CRUZ']],
            'ALMACEN SANTA CRUZ' => ['codes' => ['DEP-SCZ', 'SCZ-1'], 'names' => ['ALMACÉN SANTA CRUZ', 'ALMACEN SANTA CRUZ', 'SANTA CRUZ']],
            'ALMACÉN SANTA CRUZ' => ['codes' => ['DEP-SCZ', 'SCZ-1'], 'names' => ['ALMACÉN SANTA CRUZ', 'ALMACEN SANTA CRUZ', 'SANTA CRUZ']],
            'DEPOSITO SCZ' => ['codes' => ['DEP-SCZ', 'SCZ-1'], 'names' => ['ALMACÉN SANTA CRUZ', 'ALMACEN SANTA CRUZ', 'SANTA CRUZ']],
            'DEPÓSITO SCZ' => ['codes' => ['DEP-SCZ', 'SCZ-1'], 'names' => ['ALMACÉN SANTA CRUZ', 'ALMACEN SANTA CRUZ', 'SANTA CRUZ']],
            'DEPOSITO GLOBAL' => ['codes' => ['DEP-SCZ', 'SCZ-1'], 'names' => ['ALMACÉN SANTA CRUZ', 'ALMACEN SANTA CRUZ', 'SANTA CRUZ']],
            'DEPÓSITO GLOBAL' => ['codes' => ['DEP-SCZ', 'SCZ-1'], 'names' => ['ALMACÉN SANTA CRUZ', 'ALMACEN SANTA CRUZ', 'SANTA CRUZ']],
            'PERU' => ['codes' => ['PER-1'], 'names' => ['PERÚ', 'PERU']],
            'PERÚ' => ['codes' => ['PER-1'], 'names' => ['PERÚ', 'PERU']],
            'DISPLAY PERU' => ['codes' => ['PER-1'], 'names' => ['PERÚ', 'PERU']],
            'DISPLAY PERÚ' => ['codes' => ['PER-1'], 'names' => ['PERÚ', 'PERU']],
        ];

        $hint = $hints[$upper] ?? null;
        if ($hint !== null) {
            foreach ($hint['codes'] as $code) {
                foreach ($dbBranches as $b) {
                    if (strtoupper((string) $b->code) === $code) {
                        return $b;
                    }
                }
            }
            foreach ($hint['names'] as $needle) {
                foreach ($dbBranches as $b) {
                    $bName = strtoupper((string) $b->name);
                    if (str_contains($bName, $needle)) {
                        return $b;
                    }
                }
            }
        }

        foreach ($dbBranches as $b) {
            if (strtoupper((string) $b->code) === $upper || strtoupper((string) $b->name) === $upper) {
                return $b;
            }
            if (str_contains(strtoupper((string) $b->name), $upper) || str_contains($upper, strtoupper((string) $b->code))) {
                return $b;
            }
        }

        // Fallback a Depósito Calatayud o primer almacén
        foreach ($dbBranches as $b) {
            if (str_contains(strtoupper((string) $b->name), 'CALATAYUD')) {
                return $b;
            }
        }

        return $dbBranches->firstWhere('type', 'warehouse') ?? $dbBranches->first();
    }

    private function isExitedRowStatus(string $raw): bool
    {
        if ($raw === '') {
            return false;
        }

        return (bool) preg_match('/^(VENDID[OA]S?|S\.\s*GARANT[IÍ]A|SALIDA\s*(DE\s*|POR\s*)?GARANT[IÍ]A|BAJA|DEVUELT[OA])$/iu', $raw);
    }

    private function normalizeExplicitStatus(string $raw): ?string
    {
        $allowed = [
            'DISPONIBLE',
            'DISPONIBLE_CON_DETALLE',
            'EN_ESPERA_REPUESTO',
            'EN_TESTEO',
            'PARA_REPUESTO',
            'USADO_POR_GARANTIA',
            'SIN_SOLUCION',
            'EN_TRANSITO',
            'USO_INTERNO',
        ];

        return in_array($raw, $allowed, true) ? $raw : null;
    }

    private function isKnownColorRgb(?string $rgb): bool
    {
        if ($rgb === null) {
            return true;
        }

        return in_array($rgb, [
            'FFFF00',
            'FFF2CC',
            '92D050',
            '00B050',
            'C6EFCE',
            'FFC000',
            'F4B084',
            'ED7D31',
            'F2B4E5',
            'FF99CC',
            'F8CBAD',
            'CCCCFF',
            'C189F7',
            'D9D2E9',
            'FF5050',
            'FF0000',
            'C00000',
        ], true);
    }

    private function resolveStatus(string $sheetName, string $colATag, ?string $rgb): string
    {
        // 1. Etiquetas explícitas en columna A (tiendas: SCZ, CBBA, LP T2)
        if (strtoupper(trim($sheetName)) !== 'I.G.') {
            if ($colATag === 'USO') {
                return 'USO_INTERNO';
            }
            if ($colATag === 'MALO') {
                return 'SIN_SOLUCION';
            }
            if ($colATag === 'ENVIO' || $colATag === 'ENVÍO') {
                return 'EN_TRANSITO';
            }
            if (in_array($colATag, ['NO LISTO', 'SIN REVISAR', 'PENDIENTE', 'TESTEO'], true)) {
                return 'EN_TESTEO';
            }
            if (in_array($colATag, ['GARANTIA', 'GARANTÍA', 'E. GARANTÍA', 'E. GARANTIA', 'EG.T.'], true)) {
                return 'USADO_POR_GARANTIA';
            }
        }

        // 2. Mapeo oficial de colores en celda DETALLES
        if ($rgb !== null) {
            return match ($rgb) {
                'FFFF00', 'FFF2CC' => 'DISPONIBLE_CON_DETALLE', // Amarillo
                '92D050', '00B050', 'C6EFCE' => 'EN_ESPERA_REPUESTO', // Verde
                'FFC000', 'F4B084', 'ED7D31' => 'EN_TESTEO', // Naranja / Miel
                'F2B4E5', 'FF99CC', 'F8CBAD' => 'PARA_REPUESTO', // Rosado
                'CCCCFF', 'C189F7', 'D9D2E9' => 'USADO_POR_GARANTIA', // Lila
                'FF5050', 'FF0000', 'C00000' => 'SIN_SOLUCION', // Rojo
                default => 'DISPONIBLE',
            };
        }

        return 'DISPONIBLE';
    }

    /**
     * @return array{0: string, 1: ?string, 2: string} [serialLimpio, aliasConSufijo, estado('OK'|'MISSING')]
     */
    private function parseSerial(string $raw): array
    {
        // Tomar primera línea si viene con salto de línea y limpiar puntuación final accidental (ej. "1BW97H2.")
        $firstLine = trim(preg_split('/\r\n|\r|\n/', $raw)[0] ?? '');
        $firstLine = rtrim($firstLine, " \t.,;:");
        $upper = strtoupper(preg_replace('/\s+/', ' ', $firstLine));

        $invalidLiterals = [
            '',
            '-',
            'N/A',
            'NA',
            'S/N',
            'SN',
            'SIN REGISTRO',
            'SIN SERIAL',
            'SIN SERIE',
            'SIN SERIAL VISIBLE',
            'FOTO MAL TOMADA',
            'NO LEGIBLE',
            'ILEGIBLE',
            'BORROSO',
            'NO TIENE',
            'NO VISIBLE',
            'NO TIENE/NO VISIBLE',
            'SERVICE TAG/SN',
        ];
        if (in_array($upper, $invalidLiterals, true)) {
            return ['', null, 'MISSING'];
        }

        // Separar sufijos históricos tipo /G, /G2, /G-2, /T (incluyendo espacios antes de '/')
        if (preg_match('/^(.+?)\s*\/\s*([A-Z0-9\-]{1,6})$/', $upper, $matches)) {
            $base = trim($matches[1]);
            $suffix = trim($matches[2]);
            if ($base !== '' && ! in_array($base, $invalidLiterals, true)) {
                $canonicalAlias = "{$base}/{$suffix}";
                return [mb_substr($base, 0, 100), mb_substr($canonicalAlias, 0, 100), 'OK'];
            }
        }

        return [mb_substr($upper, 0, 100), null, 'OK'];
    }

    private function normalizeGrade(string $raw): string
    {
        $clean = strtoupper(trim(str_replace('?', '', $raw)));
        if ($clean === 'C+') {
            return 'C';
        }

        return in_array($clean, ['A', 'B', 'C', 'D'], true) ? $clean : 'B';
    }

    private function parsePrice(mixed $raw): ?float
    {
        if ($raw === null || $raw === '') {
            return null;
        }
        if (is_numeric($raw)) {
            $val = round((float) $raw, 2);

            return $val > 0 ? $val : null;
        }
        $clean = preg_replace('/[^0-9.]/', '', str_replace(',', '.', (string) $raw));
        if ($clean === '' || ! is_numeric($clean)) {
            return null;
        }
        $val = round((float) $clean, 2);

        return $val > 0 ? $val : null;
    }

    private function isHardwarePlaceholder(string $upper): bool
    {
        if ($upper === '' || $upper === '-' || $upper === '?') {
            return true;
        }

        foreach (
            [
                'NO APLICA',
                'SIN REVISAR',
                'SIN REGISTRO',
                'SIN VERIFICAR',
                'SIN PROCESADOR',
                'SIN VIDEO',
                'SIN GPU',
                'SIN DATOS',
                'POR REVISAR',
            ] as $needle
        ) {
            if (str_contains($upper, $needle)) {
                return true;
            }
        }

        return false;
    }

    private function parseRamGb(string $raw): ?int
    {
        $upper = strtoupper(trim($raw));
        if ($this->isHardwarePlaceholder($upper) || str_contains($upper, 'SIN RAM')) {
            return null;
        }
        if (preg_match('/(\d+)\s*MB/i', $upper)) {
            return null;
        }
        if (preg_match('/(\d+)/', $upper, $m)) {
            $num = (int) $m[1];
            if ($num >= 1024) {
                return (int) round($num / 1024);
            }

            return $num > 0 && $num <= 512 ? $num : null;
        }

        return null;
    }

    /**
     * @return array{0: ?string, 1: ?string} [storage_capacity, storage_type]
     */
    private function parseStorage(string $raw): array
    {
        $upper = strtoupper(trim($raw));
        if ($this->isHardwarePlaceholder($upper) || str_contains($upper, 'SIN DISCO')) {
            return [null, null];
        }

        $type = null;
        if (str_contains($upper, 'NVME')) {
            $type = 'SSD NVMe';
        } elseif (str_contains($upper, 'SSD')) {
            $type = 'SSD SATA';
        } elseif (str_contains($upper, 'HDD') || str_contains($upper, 'MEC')) {
            $type = 'HDD';
        } elseif (str_contains($upper, 'EMMC')) {
            $type = 'eMMC';
        }

        $capacity = null;
        if (preg_match('/(\d+(?:\.\d+)?)\s*(TB|GB)/i', $upper, $m)) {
            $capacity = strtoupper($m[1] . $m[2]);
        } elseif (preg_match('/(\d+)/', $upper, $m)) {
            $num = (int) $m[1];
            $capacity = $num >= 1 && $num <= 8 ? "{$num}TB" : "{$num}GB";
        }

        return [$capacity, $type];
    }

    private function normalizeHardwareText(string $raw): ?string
    {
        $clean = trim(preg_replace('/\s+/', ' ', $raw));
        $upper = strtoupper($clean);
        if ($this->isHardwarePlaceholder($upper) || preg_match('/^\d+(?:\.\d+)?\s*PLG$/i', $upper)) {
            return null;
        }

        // Estandarizar Intel Core (ej. "CORE I7 11VA", "INTEL CORE I5-10MA" -> "I7 11VA", "I5 10MA")
        if (preg_match('/^(?:INTEL\s+)?(?:CORE\s+)?(I[3579])[\s\-]+(\d{1,2}(?:TA|VA|MA|DA|RA|NA|VO|MO|TO)?)$/i', $upper, $m)) {
            return strtoupper($m[1].' '.$m[2]);
        }

        // Estandarizar AMD Ryzen (quitar prefijo redundante "AMD ")
        if (preg_match('/^AMD\s+(RYZEN\b.*)$/i', $upper, $m)) {
            return mb_substr(trim($m[1]), 0, 120);
        }

        // Estandarizar Apple Silicon (ej. "M1", "M2 PRO" -> "APPLE M1", "APPLE M2 PRO")
        if (preg_match('/^(?:APPLE\s+)?(M[1-4](?:\s+(?:PRO|MAX|ULTRA))?)$/i', $upper, $m)) {
            return 'APPLE '.strtoupper($m[1]);
        }

        return mb_substr($upper, 0, 120);
    }

    private function normalizeGpu(string $raw): ?string
    {
        $clean = trim(preg_replace('/\s+/', ' ', $raw));
        $upper = strtoupper($clean);
        if ($this->isHardwarePlaceholder($upper)) {
            return null;
        }
        if ($upper === 'INTEGRADO' || $upper === 'INTEGRADA') {
            return 'Integrada';
        }

        return mb_substr($clean, 0, 120);
    }

    private function buildVariantPayload(Product $product, array $row): array
    {
        if ($product->category && ! $product->category->requires_specs) {
            return [];
        }

        $hasHardware = ($row['cpu'] !== null || $row['ram_gb'] !== null || $row['storage_capacity'] !== null);

        return [
            'cpu' => $row['cpu'],
            'ram_gb' => $row['ram_gb'],
            'storage_capacity' => $row['storage_capacity'],
            'storage_type' => $row['storage_type'],
            'gpu' => $row['gpu'] ?? ($hasHardware ? 'Integrada' : null),
        ];
    }

    private function generateInternalSerial(string $sheet, int $row): string
    {
        $prefix = 'INT-' . strtoupper(preg_replace('/[^A-Z0-9]/', '', $sheet)) . '-R' . $row;
        $candidate = $prefix;
        $suffix = 1;
        while (InventoryUnit::withTrashed()->where('serial', $candidate)->exists()) {
            $candidate = $prefix . '-' . $suffix++;
        }

        return $candidate;
    }

    private function cleanModelString(string $modelRaw, string $brandRaw): string
    {
        $m = trim(preg_replace('/\s+/', ' ', $modelRaw));
        $b = trim($brandRaw);
        if ($b !== '') {
            $m = preg_replace('/^' . preg_quote($b, '/') . '[\s\-_]+/i', '', $m);
        }
        $m = preg_replace('/^EB\s+(?=(?:X360|8\d{2}|6\d{2}|10\d{2})\b)/i', 'ELITEBOOK ', $m);
        $m = preg_replace('/\b(GEN|GENERACION|LATE|MID|EARLY|A)(\d+)/i', '$1 $2', $m);

        return trim($m);
    }

    private function generateClusterKey(string $brandRaw, string $cleanedModel): string
    {
        $normalized = preg_replace('/\b(GEN|GENERACION)\s*(\d+)/i', 'GEN$2', $cleanedModel);
        $cleanTokens = preg_replace('/[^A-Za-z0-9]+/', ' ', strtoupper($normalized));
        $tokens = array_filter(explode(' ', trim($cleanTokens)));
        sort($tokens);
        $brandKey = strtoupper(trim(preg_replace('/[^A-Za-z0-9]+/', '', $brandRaw)));

        return ($brandKey ?: 'GENERIC') . '::' . implode(' ', $tokens);
    }

    private function matchProduct(string $cleanedModel, string $rawBrand, $dbProducts): ?Product
    {
        if ($cleanedModel === '') {
            return null;
        }

        $targetCluster = $this->generateClusterKey($rawBrand, $cleanedModel);
        $targetUpper = strtoupper($cleanedModel);
        $targetSlug = Str::slug($cleanedModel);
        $brandUpper = strtoupper(trim($rawBrand));

        // 1. Coincidencia exacta por cluster key (unifica 'MINI MAC 2018' con 'Mac mini 2018')
        foreach ($dbProducts as $p) {
            $pBrand = (string) $p->brand?->name;
            $pClean = $this->cleanModelString($p->model_name, $pBrand);
            if ($this->generateClusterKey($pBrand, $pClean) === $targetCluster) {
                return $p;
            }
        }

        // 2. Coincidencia exacta por slug o nombre dentro de misma marca (soporta 'ELO TOUCHSYSTEM' vs 'ELO')
        foreach ($dbProducts as $p) {
            $pBrand = strtoupper(trim((string) $p->brand?->name));
            $sameBrand = $brandUpper === '' || $pBrand === '' || $pBrand === $brandUpper || str_contains($pBrand, $brandUpper) || str_contains($brandUpper, $pBrand);
            if ($sameBrand && ($p->slug === $targetSlug || strtoupper(trim($p->model_name)) === $targetUpper)) {
                return $p;
            }
        }

        return null;
    }

    /**
     * Extrae todas las filas del Excel General en modo solo lectura para generar
     * reportes de auditoría de filas y variantes sin guardar archivos temporales ni escribir en BD.
     */
    public function extractAuditData(string $filePath, ?string $originalFileName = null): array
    {
        $reader = IOFactory::createReaderForFile($filePath);
        $reader->setReadDataOnly(false);
        $spreadsheet = $reader->load($filePath);

        $dbProducts = Product::with(['brand', 'category'])->get();
        $dbProductsById = $dbProducts->keyBy('id');
        $dbBranches = Branch::all();

        $existingSerials = InventoryUnit::withTrashed()
            ->pluck('serial')
            ->map(fn($s) => strtoupper(trim((string) $s)))
            ->flip()
            ->all();

        $seenInFile = [];
        $auditRows = [];
        $catalogExtractor = app(ExcelCatalogExtractorService::class);

        foreach ($spreadsheet->getSheetNames() as $sheetName) {
            $worksheet = $spreadsheet->getSheetByName($sheetName);
            if (! $worksheet) {
                continue;
            }

            if ($catalogExtractor->shouldSkipSheet($sheetName, $worksheet) !== null) {
                continue;
            }

            $highestRow = $worksheet->getHighestDataRow();
            $highestCol = $worksheet->getHighestDataColumn();
            if ($highestRow < 2) {
                continue;
            }

            $maxColIndex = Coordinate::columnIndexFromString($highestCol);
            $headerRow = null;
            $cols = [];

            for ($r = 1; $r <= min(5, $highestRow); $r++) {
                $candidate = $this->detectColumns($worksheet, $r, $maxColIndex);
                if (($candidate['model'] !== null || $candidate['product_id'] !== null) && $candidate['serial'] !== null) {
                    $headerRow = $r;
                    $cols = $candidate;
                    break;
                }
            }

            if ($headerRow === null) {
                continue;
            }

            for ($row = $headerRow + 1; $row <= $highestRow; $row++) {
                $rawProductId = $cols['product_id'] !== null ? $this->cellStr($worksheet, $cols['product_id'], $row) : '';
                $explicitProduct = (is_numeric($rawProductId) && (int) $rawProductId > 0)
                    ? $dbProductsById->get((int) $rawProductId)
                    : null;

                $rawModel = $cols['model'] !== null ? $this->cellStr($worksheet, $cols['model'], $row) : '';
                $rawSerial = $this->cellStr($worksheet, $cols['serial'], $row);

                if ($rawModel === '' && $rawSerial === '' && ! $explicitProduct) {
                    continue;
                }
                if (in_array(strtoupper($rawModel), ['TOTAL', 'SUBTOTAL', '-'], true)) {
                    continue;
                }

                $rawBrand = $cols['brand'] !== null ? $this->cellStr($worksheet, $cols['brand'], $row) : '';
                $rawCpu = $cols['cpu'] !== null ? $this->cellStr($worksheet, $cols['cpu'], $row) : '';
                $rawRam = $cols['ram'] !== null ? $this->cellStr($worksheet, $cols['ram'], $row) : '';
                $rawDisk = $cols['disk'] !== null ? $this->cellStr($worksheet, $cols['disk'], $row) : '';
                $rawVideo = $cols['video'] !== null ? $this->cellStr($worksheet, $cols['video'], $row) : '';
                $rawCat = $cols['cat'] !== null ? $this->cellStr($worksheet, $cols['cat'], $row) : '';
                $rawDetails = $cols['details'] !== null ? $this->cellStr($worksheet, $cols['details'], $row) : '';
                $rawPrice = $cols['price'] !== null ? $this->parsePrice($worksheet->getCell(Coordinate::stringFromColumnIndex($cols['price']) . $row)->getCalculatedValue()) : null;
                $rawLocation = $cols['location'] !== null ? $this->cellStr($worksheet, $cols['location'], $row) : '';
                $rawStatusOverride = $cols['status_override'] !== null ? strtoupper(trim($this->cellStr($worksheet, $cols['status_override'], $row))) : '';
                $colATag = strtoupper(trim($this->cellStr($worksheet, 1, $row)));

                // Omitir automáticamente filas ya vendidas o salidas por garantía en hojas de stock activo
                if ($this->isExitedRowStatus($rawStatusOverride)) {
                    $totalSkippedExited++;
                    if (count($sampleWarnings) < 60) {
                        $sampleWarnings[] = [
                            'type' => 'SKIPPED_EXITED',
                            'sheet' => $sheetName,
                            'row' => $row,
                            'model' => $rawModel,
                            'serial' => $rawSerial ?: '(vacío)',
                            'message' => "Fila omitida automáticamente por estado '{$rawStatusOverride}' (equipo ya salido)",
                        ];
                    }
                    continue;
                }

                $cellColorRgb = $cols['details'] !== null
                    ? $this->getCellFillRgb($worksheet, $cols['details'], $row)
                    : null;

                $locationKey = $this->resolveLocationKey($sheetName, $rawLocation);
                $matchedBranch = $this->matchBranch($locationKey, $dbBranches);

                $explicitStatus = $this->normalizeExplicitStatus($rawStatusOverride);
                $status = $explicitStatus ?? $this->resolveStatus($sheetName, $colATag, $cellColorRgb);
                $unmappedColor = $explicitStatus === null && $cellColorRgb !== null && ! $this->isKnownColorRgb($cellColorRgb);

                $grade = $this->normalizeGrade($rawCat);
                [$cleanSerial, $serialAlias, $serialState] = $this->parseSerial($rawSerial);

                if ($serialState !== 'MISSING') {
                    if (isset($existingSerials[$cleanSerial]) || isset($seenInFile[$cleanSerial])) {
                        if ($serialAlias !== null && ! isset($existingSerials[$serialAlias]) && ! isset($seenInFile[$serialAlias])) {
                            $cleanSerial = $serialAlias;
                            $seenInFile[$cleanSerial] = true;
                        } else {
                            $serialState = 'DUPLICATE';
                        }
                    } else {
                        $seenInFile[$cleanSerial] = true;
                    }
                }

                $cleanedModel = $this->cleanModelString($rawModel, $rawBrand);
                $matchedProduct = $explicitProduct ?? $this->matchProduct($cleanedModel, $rawBrand, $dbProducts);

                [$storageCap, $storageType] = $this->parseStorage($rawDisk);
                $cpu = $this->normalizeHardwareText($rawCpu);
                $ramGb = $this->parseRamGb($rawRam);
                $gpu = $this->normalizeGpu($rawVideo);

                $variantPayload = $matchedProduct
                    ? $this->buildVariantPayload($matchedProduct, [
                        'cpu' => $cpu,
                        'ram_gb' => $ramGb,
                        'storage_capacity' => $storageCap,
                        'storage_type' => $storageType,
                        'gpu' => $gpu,
                    ])
                    : [
                        'cpu' => $cpu,
                        'ram_gb' => $ramGb,
                        'storage_capacity' => $storageCap,
                        'storage_type' => $storageType,
                        'gpu' => $gpu,
                    ];

                $variantSignature = ProductVariant::makeSignature($this->variantService->normalize($variantPayload));

                $auditRows[] = [
                    'sheet' => $sheetName,
                    'row' => $row,
                    'location_key' => $locationKey,
                    'branch_id' => $matchedBranch?->id,
                    'product_id' => $matchedProduct?->id,
                    'matched_product_name' => $matchedProduct
                        ? trim(($matchedProduct->brand?->name ? $matchedProduct->brand->name . ' ' : '') . $matchedProduct->model_name)
                        : null,
                    'brand_raw' => $rawBrand ?: ($matchedProduct?->brand?->name ?? ''),
                    'model_raw' => $cleanedModel !== '' ? $cleanedModel : ($rawModel ?: ($matchedProduct?->model_name ?? '')),
                    'cpu' => $cpu,
                    'ram_gb' => $ramGb,
                    'storage_capacity' => $storageCap,
                    'storage_type' => $storageType,
                    'gpu' => $gpu,
                    'variant_signature' => $variantSignature,
                    'serial' => $cleanSerial,
                    'serial_alias' => $serialAlias,
                    'serial_state' => $serialState,
                    'grade' => $grade,
                    'color_rgb' => $cellColorRgb,
                    'unmapped_color' => $unmappedColor,
                    'status' => $status,
                    'details' => $rawDetails !== '' ? mb_substr($rawDetails, 0, 1000) : null,
                    'price' => $rawPrice,
                ];
            }
        }

        if ($auditRows === []) {
            throw ValidationException::withMessages([
                'excel_file' => 'No se encontraron filas de inventario válidas para auditar.',
            ]);
        }

        return [
            'file_name' => $originalFileName,
            'rows' => $auditRows,
        ];
    }
}
