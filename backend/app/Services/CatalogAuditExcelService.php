<?php

namespace App\Services;

use App\Models\Branch;
use App\Models\Brand;
use App\Models\InventoryUnit;
use App\Models\Product;
use Illuminate\Support\Str;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\RichText\RichText;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class CatalogAuditExcelService
{
    private const COLOR_HEADER_BG = '1F4E78';
    private const COLOR_HEADER_FG = 'FFFFFF';
    private const COLOR_CRITICO = 'FFC7CE';
    private const COLOR_REVISAR = 'FFEB9C';
    private const COLOR_NUEVO = 'D9E1F2';
    private const COLOR_OK = 'C6EFCE';

    public function __construct(
        private readonly InitialInventoryImportService $initialImporter,
    ) {}

    /**
     * Genera el Excel de auditoría de Fichas Técnicas actuales en BD,
     * resaltando filas observadas y detallando cada observación.
     */
    public function generateProductsAuditSpreadsheet(): Spreadsheet
    {
        $products = Product::with(['brand', 'category'])
            ->withCount(['variants'])
            ->orderBy('brand_id')
            ->orderBy('model_name')
            ->get();

        $unitsCountByProduct = InventoryUnit::query()
            ->selectRaw('product_id, COUNT(*) as cnt')
            ->groupBy('product_id')
            ->pluck('cnt', 'product_id')
            ->all();

        // Pre-detectar pares de modelos contenidos dentro de la misma marca (posibles duplicados / sin generación)
        $containedMap = [];
        $byBrand = $products->groupBy('brand_id');
        foreach ($byBrand as $items) {
            $arr = $items->values()->all();
            $n = count($arr);
            for ($i = 0; $i < $n; $i++) {
                $a = strtoupper(trim($arr[$i]->model_name));
                if (strlen($a) < 4) {
                    continue;
                }
                for ($j = $i + 1; $j < $n; $j++) {
                    $b = strtoupper(trim($arr[$j]->model_name));
                    if (strlen($b) < 4 || $a === $b) {
                        continue;
                    }
                    if (str_contains($b, $a)) {
                        $containedMap[$arr[$i]->id][] = "#{$arr[$j]->id} {$arr[$j]->model_name}";
                    } elseif (str_contains($a, $b)) {
                        $containedMap[$arr[$j]->id][] = "#{$arr[$i]->id} {$arr[$i]->model_name}";
                    }
                }
            }
        }

        // Evaluar cada producto
        $rows = [];
        $counts = ['CRITICO' => 0, 'REVISAR' => 0, 'OK' => 0];
        $byCategory = [];

        foreach ($products as $p) {
            $catName = $p->category?->name ?? 'SIN CATEGORIA';
            $byCategory[$catName] = ($byCategory[$catName] ?? 0) + 1;

            $criticos = [];
            $revisar = [];

            if (! $p->brand_id) {
                $criticos[] = 'Sin marca asignada';
            }
            if (! $p->category_id) {
                $criticos[] = 'Sin categoría asignada';
            }

            $model = trim((string) $p->model_name);
            if (strlen($model) < 4) {
                $criticos[] = 'Nombre de modelo demasiado corto';
            }
            if (preg_match('/(revisar|sin modelo|generico|\bplg\b|pulgada|\/)/i', $model)) {
                $criticos[] = 'Nombre sucio/genérico (contiene texto de revisión, pulgadas o barra)';
            }
            if (preg_match('/^(monitor|laptop|pc |cpu |tablet)\b/i', $model)) {
                $criticos[] = 'El nombre incluye el tipo de equipo como prefijo (ej. Monitor/PC)';
            }

            // Verificar claves fuera del schema de la categoría
            $specs = is_array($p->specs) ? $p->specs : [];
            $schemaKeys = array_column(
                array_filter($p->category?->attributes_schema ?? [], fn($f) => is_array($f) && isset($f['key'])),
                'key'
            );
            $invalidKeys = array_diff(array_keys($specs), $schemaKeys);
            if (! empty($invalidKeys)) {
                $criticos[] = 'Claves en specs fuera de plantilla: ' . implode(', ', $invalidKeys);
            }

            // Posibles ambigüedades o modelos sin generación
            if (! empty($containedMap[$p->id])) {
                $others = array_slice($containedMap[$p->id], 0, 4);
                $revisar[] = 'Nombre genérico contenido en otro(s) modelo(s): ' . implode(', ', $others);
            }
            if (preg_match('/\(gen\s*\d+\)/i', $model)) {
                $revisar[] = 'Estandarizar formato de generación (ej. quitar paréntesis)';
            }

            if (! empty($criticos)) {
                $status = 'CRITICO';
                $obs = implode(' | ', array_merge($criticos, $revisar));
            } elseif (! empty($revisar)) {
                $status = 'REVISAR';
                $obs = implode(' | ', $revisar);
            } else {
                $status = 'OK';
                $obs = 'Ficha estructuralmente limpia';
            }

            $counts[$status]++;

            $rows[] = [
                'priority' => match ($status) {
                    'CRITICO' => 1,
                    'REVISAR' => 2,
                    default => 3,
                },
                'id' => $p->id,
                'sku_base' => $p->sku_base,
                'brand' => $p->brand?->name ?? '',
                'category' => $catName,
                'model_name' => $model,
                'has_photo' => $p->cover_image_path ? 'SI' : 'NO',
                'has_desc' => ! empty(trim((string) $p->commercial_description)) ? 'SI' : 'NO',
                'specs_count' => count($specs),
                'variants_count' => (int) ($p->variants_count ?? 0),
                'units_count' => (int) ($unitsCountByProduct[$p->id] ?? 0),
                'status' => $status,
                'observation' => $obs,
            ];
        }

        usort($rows, function ($a, $b) {
            if ($a['priority'] !== $b['priority']) {
                return $a['priority'] <=> $b['priority'];
            }
            $brandCmp = strcmp($a['brand'], $b['brand']);

            return $brandCmp !== 0 ? $brandCmp : strcmp($a['model_name'], $b['model_name']);
        });

        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('AUDITORIA_FICHAS');

        $headers = [
            'PRODUCT_ID',
            'SKU_BASE',
            'MARCA',
            'CATEGORIA',
            'MODEL_NAME_ACTUAL',
            'TIENE_FOTO',
            'TIENE_DESC_IA',
            'SPECS_CARGADAS',
            'VARIANTES',
            'UNIDADES',
            'ESTADO_AUDITORIA',
            'DETALLE_OBSERVACION',
            'MODEL_NAME_CORREGIDO',
            'CATEGORIA_CORREGIDA',
            'FUSIONAR_CON_PRODUCT_ID',
        ];

        $sheet->fromArray($headers, null, 'A1');
        $this->styleHeaderRow($sheet, 1, count($headers));

        $rowNum = 2;
        foreach ($rows as $r) {
            $sheet->fromArray([
                $r['id'],
                $r['sku_base'],
                $r['brand'],
                $r['category'],
                $r['model_name'],
                $r['has_photo'],
                $r['has_desc'],
                $r['specs_count'],
                $r['variants_count'],
                $r['units_count'],
                $r['status'],
                $r['observation'],
                '',
                '',
                '',
            ], null, "A{$rowNum}");

            $fillColor = match ($r['status']) {
                'CRITICO' => self::COLOR_CRITICO,
                'REVISAR' => self::COLOR_REVISAR,
                default => self::COLOR_OK,
            };
            $this->styleDataRow($sheet, $rowNum, count($headers), $fillColor);
            $rowNum++;
        }

        $lastRow = max(2, $rowNum - 1);
        $lastCol = Coordinate::stringFromColumnIndex(count($headers));
        $sheet->setAutoFilter("A1:{$lastCol}{$lastRow}");
        $sheet->freezePane('A2');
        $this->setColumnWidths($sheet, [
            'A' => 13,
            'B' => 26,
            'C' => 14,
            'D' => 22,
            'E' => 30,
            'F' => 12,
            'G' => 14,
            'H' => 15,
            'I' => 11,
            'J' => 11,
            'K' => 18,
            'L' => 54,
            'M' => 28,
            'N' => 22,
            'O' => 24,
        ]);

        // Hoja 2: Resumen
        $summarySheet = $spreadsheet->createSheet();
        $summarySheet->setTitle('RESUMEN_AUDITORIA');
        $summarySheet->fromArray([
            ['RESUMEN DE AUDITORÍA DE FICHAS TÉCNICAS', ''],
            ['Fecha de generación', now()->format('Y-m-d H:i')],
            ['Total de fichas en catálogo', count($rows)],
            ['', ''],
            ['ESTADO', 'CANTIDAD'],
            ['CRITICO (Rojo - corregir antes de stock inicial)', $counts['CRITICO']],
            ['REVISAR (Amarillo - verificar si es duplicado o falta generación)', $counts['REVISAR']],
            ['OK (Verde - ficha lista)', $counts['OK']],
            ['', ''],
            ['DISTRIBUCIÓN POR CATEGORÍA', 'FICHAS'],
        ], null, 'A1');

        $this->styleHeaderRow($summarySheet, 1, 2);
        $this->styleHeaderRow($summarySheet, 5, 2);
        $this->styleDataRow($summarySheet, 6, 2, self::COLOR_CRITICO);
        $this->styleDataRow($summarySheet, 7, 2, self::COLOR_REVISAR);
        $this->styleDataRow($summarySheet, 8, 2, self::COLOR_OK);
        $this->styleHeaderRow($summarySheet, 10, 2);

        $catRow = 11;
        arsort($byCategory);
        foreach ($byCategory as $cat => $qty) {
            $summarySheet->fromArray([$cat, $qty], null, "A{$catRow}");
            $catRow++;
        }

        $this->setColumnWidths($summarySheet, ['A' => 56, 'B' => 18]);
        $spreadsheet->setActiveSheetIndex(0);

        return $spreadsheet;
    }

    /**
     * Audita un archivo Excel General SIN escribir nada en la base de datos y genera un
     * libro con 3 pestañas: AUDITORIA_FILAS, AUDITORIA_VARIANTES y PLANTILLA_STOCK_LIMPIO.
     */
    public function generateInitialStockAuditSpreadsheet(string $filePath, ?string $originalFileName = null): Spreadsheet
    {
        $audit = $this->initialImporter->extractAuditData($filePath, $originalFileName);
        $rows = $audit['rows'];
        $branchesById = Branch::all()->keyBy('id');

        // Calcular precios modales y dispersión por (product_id + signature + grade)
        $variantBuckets = [];
        $pricesByVariantGrade = [];
        foreach ($rows as $r) {
            $vKey = ($r['product_id'] ?? 'NO_PROD') . '::' . $r['variant_signature'];
            if (! isset($variantBuckets[$vKey])) {
                $variantBuckets[$vKey] = [
                    'product_id' => $r['product_id'],
                    'product_name' => $r['matched_product_name'] ?? ('[SIN FICHA] ' . $r['model_raw']),
                    'brand' => $r['brand_raw'],
                    'cpu' => $r['cpu'] ?? '',
                    'ram_gb' => $r['ram_gb'],
                    'storage' => trim(($r['storage_capacity'] ?? '') . ' ' . ($r['storage_type'] ?? '')),
                    'gpu' => $r['gpu'] ?? '',
                    'units' => 0,
                    'prices_by_grade' => ['A' => [], 'B' => [], 'C' => [], 'D' => []],
                    'cpu_norm_loose' => preg_replace('/[^A-Z0-9]/', '', strtoupper((string) ($r['cpu'] ?? ''))),
                ];
            }
            $variantBuckets[$vKey]['units']++;
            if ($r['price'] !== null && $r['price'] > 0) {
                $variantBuckets[$vKey]['prices_by_grade'][$r['grade']][] = (float) $r['price'];
                $pgKey = $vKey . '::' . $r['grade'];
                $pricesByVariantGrade[$pgKey][] = (float) $r['price'];
            }
        }

        // Detectar posibles variantes duplicadas dentro del mismo product_id + misma RAM + mismo disco
        $similarVariantAlert = [];
        $groupedBySpecCore = [];
        foreach ($variantBuckets as $vKey => $vb) {
            if (! $vb['product_id']) {
                continue;
            }
            $core = $vb['product_id'] . '::' . ($vb['ram_gb'] ?? '0') . '::' . strtoupper($vb['storage']);
            $groupedBySpecCore[$core][] = $vKey;
        }
        foreach ($groupedBySpecCore as $keys) {
            if (count($keys) > 1) {
                foreach ($keys as $k) {
                    $similarVariantAlert[$k] = 'Revisar: existen ' . count($keys) . ' variantes con igual Modelo + RAM + Disco (posible diferencia de texto en CPU o GPU)';
                }
            }
        }

        $spreadsheet = new Spreadsheet();

        // === HOJA 1: AUDITORIA_FILAS ===
        $sheet1 = $spreadsheet->getActiveSheet();
        $sheet1->setTitle('AUDITORIA_FILAS');

        $h1 = [
            'HOJA',
            'FILA',
            'UBICACION_EXCEL',
            'SUCURSAL_ERP',
            'PRODUCT_ID',
            'FICHA_ERP',
            'MARCA_EXCEL',
            'MODELO_EXCEL',
            'CPU',
            'RAM_GB',
            'DISCO',
            'GPU',
            'SERIAL_LIMPIO',
            'SERIAL_ALIAS',
            'CAT',
            'COLOR_RGB',
            'ESTADO_ERP',
            'PRECIO',
            'NIVEL_ALERTA',
            'DETALLE_OBSERVACION',
        ];
        $sheet1->fromArray($h1, null, 'A1');
        $this->styleHeaderRow($sheet1, 1, count($h1));

        $rIdx = 2;
        foreach ($rows as $r) {
            $branchName = $r['branch_id'] ? ($branchesById[$r['branch_id']]->name ?? '') : 'SIN SUCURSAL';
            $alerts = [];
            $level = 'OK';

            if (! $r['product_id']) {
                $alerts[] = 'SIN FICHA TECNICA ASOCIADA';
                $level = 'CRITICO';
            }
            if ($r['serial_state'] === 'DUPLICATE') {
                $alerts[] = 'SERIAL DUPLICADO (SE OMITIRA)';
                $level = 'CRITICO';
            }
            if ($r['serial_state'] === 'MISSING') {
                $alerts[] = 'SIN SERIAL (SE GENERARA INT-...)';
                if ($level !== 'CRITICO') {
                    $level = 'REVISAR';
                }
            }
            if (! empty($r['unmapped_color'])) {
                $alerts[] = "COLOR RGB NO MAPEADO ({$r['color_rgb']}) -> cayo en DISPONIBLE";
                if ($level !== 'CRITICO') {
                    $level = 'REVISAR';
                }
            }
            if (! $r['branch_id']) {
                $alerts[] = 'UBICACION SIN SUCURSAL ASOCIADA';
                $level = 'CRITICO';
            }

            $storageText = trim(($r['storage_capacity'] ?? '') . ' ' . ($r['storage_type'] ?? ''));

            $sheet1->fromArray([
                $r['sheet'],
                $r['row'],
                $r['location_key'],
                $branchName,
                $r['product_id'] ?? '',
                $r['matched_product_name'] ?? '',
                $r['brand_raw'],
                $r['model_raw'],
                $r['cpu'] ?? '',
                $r['ram_gb'] ?? '',
                $storageText,
                $r['gpu'] ?? '',
                $r['serial'],
                $r['serial_alias'] ?? '',
                $r['grade'],
                $r['color_rgb'] ?? '',
                $r['status'],
                $r['price'] ?? '',
                $level,
                empty($alerts) ? 'OK' : implode(' | ', $alerts),
            ], null, "A{$rIdx}");

            if ($level === 'CRITICO') {
                $this->styleDataRow($sheet1, $rIdx, count($h1), self::COLOR_CRITICO);
            } elseif ($level === 'REVISAR') {
                $this->styleDataRow($sheet1, $rIdx, count($h1), self::COLOR_REVISAR);
            }
            $rIdx++;
        }

        $lastRow1 = max(2, $rIdx - 1);
        $lastCol1 = Coordinate::stringFromColumnIndex(count($h1));
        $sheet1->setAutoFilter("A1:{$lastCol1}{$lastRow1}");
        $sheet1->freezePane('A2');
        $this->setColumnWidths($sheet1, [
            'A' => 10,
            'B' => 7,
            'C' => 16,
            'D' => 20,
            'E' => 12,
            'F' => 28,
            'G' => 13,
            'H' => 24,
            'I' => 18,
            'J' => 9,
            'K' => 16,
            'L' => 16,
            'M' => 18,
            'N' => 18,
            'O' => 6,
            'P' => 11,
            'Q' => 22,
            'R' => 11,
            'S' => 13,
            'T' => 48,
        ]);

        // === HOJA 2: AUDITORIA_VARIANTES ===
        $sheet2 = $spreadsheet->createSheet();
        $sheet2->setTitle('AUDITORIA_VARIANTES');
        $h2 = [
            'PRODUCT_ID',
            'FICHA_ERP',
            'CPU',
            'RAM_GB',
            'DISCO',
            'GPU',
            'UNIDADES',
            'PRECIO_CAT_A',
            'PRECIO_CAT_B',
            'PRECIO_CAT_C',
            'PRECIO_CAT_D',
            'NIVEL_ALERTA',
            'OBSERVACION_VARIANTE',
        ];
        $sheet2->fromArray($h2, null, 'A1');
        $this->styleHeaderRow($sheet2, 1, count($h2));

        $vIdx = 2;
        foreach ($variantBuckets as $vKey => $vb) {
            $obs = [];
            $level = 'OK';

            if (! $vb['product_id']) {
                $obs[] = 'Modelo sin Ficha Técnica';
                $level = 'CRITICO';
            }
            if (isset($similarVariantAlert[$vKey])) {
                $obs[] = $similarVariantAlert[$vKey];
                if ($level !== 'CRITICO') {
                    $level = 'REVISAR';
                }
            }

            $gradeDisplays = [];
            foreach (['A', 'B', 'C', 'D'] as $g) {
                $list = $vb['prices_by_grade'][$g];
                if (empty($list)) {
                    $gradeDisplays[$g] = '';
                    continue;
                }
                $unique = array_values(array_unique($list));
                sort($unique);
                $gradeDisplays[$g] = implode(' / ', $unique);
                if (count($unique) > 1) {
                    $obs[] = "CAT {$g} tiene precios distintos ({$gradeDisplays[$g]})";
                    if ($level !== 'CRITICO') {
                        $level = 'REVISAR';
                    }
                }
            }

            $sheet2->fromArray([
                $vb['product_id'] ?? '',
                $vb['product_name'],
                $vb['cpu'],
                $vb['ram_gb'] ?? '',
                $vb['storage'],
                $vb['gpu'],
                $vb['units'],
                $gradeDisplays['A'],
                $gradeDisplays['B'],
                $gradeDisplays['C'],
                $gradeDisplays['D'],
                $level,
                empty($obs) ? 'Variante limpia' : implode(' | ', $obs),
            ], null, "A{$vIdx}");

            if ($level === 'CRITICO') {
                $this->styleDataRow($sheet2, $vIdx, count($h2), self::COLOR_CRITICO);
            } elseif ($level === 'REVISAR') {
                $this->styleDataRow($sheet2, $vIdx, count($h2), self::COLOR_REVISAR);
            } else {
                $this->styleDataRow($sheet2, $vIdx, count($h2), self::COLOR_OK);
            }
            $vIdx++;
        }

        $lastRow2 = max(2, $vIdx - 1);
        $lastCol2 = Coordinate::stringFromColumnIndex(count($h2));
        $sheet2->setAutoFilter("A1:{$lastCol2}{$lastRow2}");
        $sheet2->freezePane('A2');
        $this->setColumnWidths($sheet2, [
            'A' => 12,
            'B' => 30,
            'C' => 20,
            'D' => 10,
            'E' => 18,
            'F' => 18,
            'G' => 11,
            'H' => 16,
            'I' => 16,
            'J' => 16,
            'K' => 16,
            'L' => 13,
            'M' => 54,
        ]);

        // === HOJA 3: PLANTILLA_STOCK_LIMPIO (re-importable directo con PRODUCT_ID) ===
        $sheet3 = $spreadsheet->createSheet();
        $sheet3->setTitle('I.G.');
        $h3 = [
            'PRODUCT_ID',
            'UBICACIÓN',
            'MARCA',
            'MODELO',
            'PROCESADOR',
            'RAM',
            'DISCO',
            'VIDEO',
            'SERIAL',
            'CAT.',
            'DETALLES',
            'PRECIO',
            'ESTADO_ERP',
        ];
        $sheet3->fromArray($h3, null, 'A1');
        $this->styleHeaderRow($sheet3, 1, count($h3));

        $pIdx = 2;
        foreach ($rows as $r) {
            if ($r['serial_state'] === 'DUPLICATE') {
                continue;
            }
            $storageText = trim(($r['storage_capacity'] ?? '') . ' ' . ($r['storage_type'] ?? ''));
            $sheet3->fromArray([
                $r['product_id'] ?? '',
                $r['location_key'],
                $r['brand_raw'],
                $r['matched_product_name'] ?: $r['model_raw'],
                $r['cpu'] ?? '',
                $r['ram_gb'] ? $r['ram_gb'] . 'GB' : '',
                $storageText,
                $r['gpu'] ?? '',
                $r['serial_alias'] ?: ($r['serial'] ?: 'SIN REGISTRO'),
                $r['grade'],
                $r['details'] ?? '',
                $r['price'] ?? '',
                $r['status'],
            ], null, "A{$pIdx}");
            $pIdx++;
        }

        $lastRow3 = max(2, $pIdx - 1);
        $lastCol3 = Coordinate::stringFromColumnIndex(count($h3));
        $sheet3->setAutoFilter("A1:{$lastCol3}{$lastRow3}");
        $sheet3->freezePane('A2');
        $this->setColumnWidths($sheet3, [
            'A' => 12,
            'B' => 18,
            'C' => 14,
            'D' => 28,
            'E' => 18,
            'F' => 10,
            'G' => 18,
            'H' => 16,
            'I' => 20,
            'J' => 7,
            'K' => 36,
            'L' => 11,
            'M' => 22,
        ]);

        $spreadsheet->setActiveSheetIndex(0);

        return $spreadsheet;
    }

    private function styleHeaderRow($sheet, int $row, int $colCount): void
    {
        $lastCol = Coordinate::stringFromColumnIndex($colCount);
        $range = "A{$row}:{$lastCol}{$row}";
        $sheet->getStyle($range)->applyFromArray([
            'font' => ['bold' => true, 'color' => ['rgb' => self::COLOR_HEADER_FG], 'size' => 10],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => self::COLOR_HEADER_BG]],
            'alignment' => ['vertical' => Alignment::VERTICAL_CENTER, 'horizontal' => Alignment::HORIZONTAL_LEFT],
        ]);
        $sheet->getRowDimension($row)->setRowHeight(24);
    }

    private function styleDataRow($sheet, int $row, int $colCount, string $fillRgb): void
    {
        $lastCol = Coordinate::stringFromColumnIndex($colCount);
        $range = "A{$row}:{$lastCol}{$row}";
        $sheet->getStyle($range)->applyFromArray([
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => $fillRgb]],
            'borders' => [
                'bottom' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => 'D9D9D9']],
            ],
        ]);
    }

    private function setColumnWidths($sheet, array $widths): void
    {
        foreach ($widths as $col => $w) {
            $sheet->getColumnDimension($col)->setWidth($w);
        }
    }

    /**
     * Toma el MISMO Excel General subido (conservando todas sus hojas, columnas y los colores
     * de estado en DETALLES) y agrega 3 columnas de auditoría de Fichas Técnicas
     * resaltando las filas observadas para que sea verificado.
     */
    public function annotateExcelGeneralForCatalogAudit(string $filePath): Spreadsheet
    {
        $reader = IOFactory::createReaderForFile($filePath);
        $reader->setReadDataOnly(false);
        $spreadsheet = $reader->load($filePath);

        $dbBrands = Brand::all();
        $dbProducts = Product::with(['brand', 'category'])->get();

        // Pre-detectar fichas ambiguas (nombre contenido en otro modelo de la misma marca)
        $ambiguousProductIds = [];
        foreach ($dbProducts->groupBy('brand_id') as $items) {
            $arr = $items->values()->all();
            $n = count($arr);
            for ($i = 0; $i < $n; $i++) {
                $a = strtoupper(trim($arr[$i]->model_name));
                if (strlen($a) < 4) {
                    continue;
                }
                for ($j = $i + 1; $j < $n; $j++) {
                    $b = strtoupper(trim($arr[$j]->model_name));
                    if (strlen($b) < 4 || $a === $b) {
                        continue;
                    }
                    if (str_contains($b, $a)) {
                        $ambiguousProductIds[$arr[$i]->id][] = $arr[$j]->model_name;
                    } elseif (str_contains($a, $b)) {
                        $ambiguousProductIds[$arr[$j]->id][] = $arr[$i]->model_name;
                    }
                }
            }
        }

        $summaryBySheet = [];
        $skippedSheets = [];
        $totals = ['CORREGIR' => 0, 'REVISAR' => 0, 'NUEVO' => 0, 'OK' => 0];
        $extractor = app(ExcelCatalogExtractorService::class);

        foreach ($spreadsheet->getSheetNames() as $sheetName) {
            $worksheet = $spreadsheet->getSheetByName($sheetName);
            if (! $worksheet) {
                continue;
            }

            if ($skipReason = $extractor->shouldSkipSheet($sheetName, $worksheet)) {
                $skippedSheets[$sheetName] = $skipReason;
                continue;
            }

            $highestRow = $worksheet->getHighestDataRow();
            $highestColStr = $worksheet->getHighestDataColumn();
            if ($highestRow < 2) {
                continue;
            }

            $maxColIndex = Coordinate::columnIndexFromString($highestColStr);
            $headerRow = null;
            $modelCol = null;
            $brandCol = null;
            $detailsCol = null;
            $serialCol = null;

            for ($r = 1; $r <= min(5, $highestRow); $r++) {
                $cModel = null;
                $cBrand = null;
                $cDetails = null;
                $cSerial = null;

                for ($c = 1; $c <= $maxColIndex; $c++) {
                    $title = strtoupper($this->readCellPlain($worksheet, $c, $r));
                    if ($title === '') {
                        continue;
                    }
                    if ($cModel === null && (str_contains($title, 'MODELO') || $title === 'MODEL')) {
                        $cModel = $c;
                    }
                    if ($cBrand === null && (str_contains($title, 'MARCA') || $title === 'MFG' || $title === 'BRAND')) {
                        $cBrand = $c;
                    }
                    if ($cDetails === null && (str_contains($title, 'DETALLE') || str_contains($title, 'OBSERV'))) {
                        $cDetails = $c;
                    }
                    if ($cSerial === null && (str_contains($title, 'SERIAL') || str_contains($title, 'SERIE'))) {
                        $cSerial = $c;
                    }
                }

                if ($cModel !== null) {
                    $headerRow = $r;
                    $modelCol = $cModel;
                    $brandCol = $cBrand;
                    $detailsCol = $cDetails;
                    $serialCol = $cSerial;
                    break;
                }
            }

            if ($headerRow === null || $modelCol === null) {
                continue;
            }

            // Agregar 3 columnas de auditoría al final de la hoja original
            $colFicha = $maxColIndex + 1;
            $colEstado = $maxColIndex + 2;
            $colObs = $maxColIndex + 3;

            $fichaLetter = Coordinate::stringFromColumnIndex($colFicha);
            $estadoLetter = Coordinate::stringFromColumnIndex($colEstado);
            $obsLetter = Coordinate::stringFromColumnIndex($colObs);

            $worksheet->setCellValue("{$fichaLetter}{$headerRow}", 'FICHA_ERP_DETECTADA');
            $worksheet->setCellValue("{$estadoLetter}{$headerRow}", 'ESTADO_AUDITORIA_FICHA');
            $worksheet->setCellValue("{$obsLetter}{$headerRow}", 'OBSERVACIONES');

            $worksheet->getStyle("{$fichaLetter}{$headerRow}:{$obsLetter}{$headerRow}")->applyFromArray([
                'font' => ['bold' => true, 'color' => ['rgb' => self::COLOR_HEADER_FG], 'size' => 10],
                'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => self::COLOR_HEADER_BG]],
                'alignment' => ['vertical' => Alignment::VERTICAL_CENTER],
            ]);

            $worksheet->getColumnDimension($fichaLetter)->setWidth(28);
            $worksheet->getColumnDimension($estadoLetter)->setWidth(22);
            $worksheet->getColumnDimension($obsLetter)->setWidth(52);

            $sheetCounts = ['CORREGIR' => 0, 'REVISAR' => 0, 'NUEVO' => 0, 'OK' => 0];

            for ($row = $headerRow + 1; $row <= $highestRow; $row++) {
                $rawModel = $this->readCellPlain($worksheet, $modelCol, $row);
                $rawBrand = $brandCol !== null ? $this->readCellPlain($worksheet, $brandCol, $row) : '';
                $rawSerial = $serialCol !== null ? $this->readCellPlain($worksheet, $serialCol, $row) : '';

                // Saltar filas completamente vacías o de totales
                if ($rawModel === '' && $rawSerial === '' && $rawBrand === '') {
                    continue;
                }
                if (in_array(strtoupper($rawModel), ['TOTAL', 'SUBTOTAL'], true)) {
                    continue;
                }

                $corregirReasons = [];
                $revisarReasons = [];

                if ($rawModel === '' || $rawModel === '-' || strtolower($rawModel) === 'null') {
                    $corregirReasons[] = 'Falta el nombre del modelo';
                } else {
                    if (strlen($rawModel) < 4) {
                        $corregirReasons[] = "Modelo demasiado corto ('{$rawModel}') — indicar modelo completo";
                    }
                    if (preg_match('/(revisar|sin modelo|generico|\bplg\b|pulgada|\/)/i', $rawModel)) {
                        $corregirReasons[] = "Modelo genérico o por revisar ('{$rawModel}') — confirmar modelo exacto";
                    }
                    if (preg_match('/^(monitor|laptop|pc |cpu |tablet)\b/i', $rawModel)) {
                        $corregirReasons[] = "Incluye tipo de equipo en el modelo ('{$rawModel}') — dejar solo el modelo";
                    }
                }

                $matchedBrand = $this->findBrandMatch($rawBrand, $dbBrands);
                if ($rawBrand === '') {
                    $corregirReasons[] = 'Falta la marca del equipo';
                } elseif (! $matchedBrand) {
                    $corregirReasons[] = "Marca '{$rawBrand}' no existe en catálogo — verificar ortografía";
                }

                $cleanedModel = $this->cleanModelText($rawModel, $rawBrand);
                $matchedProduct = $cleanedModel !== ''
                    ? $this->findProductMatch($cleanedModel, $rawBrand, $dbProducts)
                    : null;

                if ($matchedProduct) {
                    $fichaLabel = "#{$matchedProduct->id} " . trim(($matchedProduct->brand?->name ? $matchedProduct->brand->name . ' ' : '') . $matchedProduct->model_name);

                    if (! empty($ambiguousProductIds[$matchedProduct->id])) {
                        $variants = implode(', ', array_slice($ambiguousProductIds[$matchedProduct->id], 0, 3));
                        $revisarReasons[] = "Modelo ambiguo/sin generación (existen: {$variants}) — confirmar versión exacta";
                    } elseif (strtoupper(trim($cleanedModel)) !== strtoupper(trim($matchedProduct->model_name))) {
                        $revisarReasons[] = "Texto distinto a la ficha oficial ('{$rawModel}' -> '{$matchedProduct->model_name}')";
                    }
                } else {
                    $fichaLabel = 'SIN FICHA';
                }

                if (! empty($corregirReasons)) {
                    $estado = 'CORREGIR';
                    $obs = implode(' | ', array_merge($corregirReasons, $revisarReasons));
                    $rowFill = self::COLOR_CRITICO;
                } elseif (! empty($revisarReasons)) {
                    $estado = 'REVISAR';
                    $obs = implode(' | ', $revisarReasons);
                    $rowFill = self::COLOR_REVISAR;
                } elseif (! $matchedProduct) {
                    $estado = 'NUEVO';
                    $obs = 'Modelo limpio no registrado aún en Fichas Técnicas (crear ficha en ERP)';
                    $rowFill = self::COLOR_NUEVO;
                } else {
                    $estado = 'OK';
                    $obs = 'OK';
                    $rowFill = self::COLOR_OK;
                }

                $worksheet->setCellValue("{$fichaLetter}{$row}", $fichaLabel);
                $worksheet->setCellValue("{$estadoLetter}{$row}", $estado);
                $worksheet->setCellValue("{$obsLetter}{$row}", $obs);

                // Pintar las 3 columnas de auditoría siempre
                $worksheet->getStyle("{$fichaLetter}{$row}:{$obsLetter}{$row}")->applyFromArray([
                    'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => $rowFill]],
                ]);

                // Si es CORREGIR o REVISAR, resaltar toda la fila original EXCEPTO la columna DETALLES
                // para preservar el código de colores de estado.
                if (in_array($estado, ['CORREGIR', 'REVISAR'], true)) {
                    for ($c = 1; $c <= $maxColIndex; $c++) {
                        if ($detailsCol !== null && $c === $detailsCol) {
                            continue;
                        }
                        $colLetter = Coordinate::stringFromColumnIndex($c);
                        $worksheet->getStyle("{$colLetter}{$row}")->applyFromArray([
                            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => $rowFill]],
                        ]);
                    }
                }

                $sheetCounts[$estado]++;
                $totals[$estado]++;
            }

            $summaryBySheet[$sheetName] = $sheetCounts;
        }

        // Insertar hoja de resumen al inicio del libro (posición 0)
        $summarySheet = new Worksheet($spreadsheet, 'RESUMEN_OBSERVACIONES');
        $spreadsheet->addSheet($summarySheet, 0);

        $summarySheet->fromArray([
            ['RESUMEN DE OBSERVACIONES DE FICHAS TÉCNICAS (EXCEL GENERAL)', '', '', '', '', ''],
            ['Fecha de auditoría', now()->format('Y-m-d H:i'), '', '', '', ''],
            ['', '', '', '', '', ''],
            ['HOJA / TIENDA', 'CORREGIR (Rojo)', 'REVISAR (Amarillo)', 'NUEVO (Celeste)', 'OK (Verde)', 'TOTAL FILAS'],
        ], null, 'A1');

        $this->styleHeaderRow($summarySheet, 1, 6);
        $this->styleHeaderRow($summarySheet, 4, 6);

        $sRow = 5;
        foreach ($summaryBySheet as $sName => $cnt) {
            $total = $cnt['CORREGIR'] + $cnt['REVISAR'] + $cnt['NUEVO'] + $cnt['OK'];
            $summarySheet->fromArray([
                $sName,
                $cnt['CORREGIR'],
                $cnt['REVISAR'],
                $cnt['NUEVO'],
                $cnt['OK'],
                $total,
            ], null, "A{$sRow}");
            $sRow++;
        }

        $grandTotal = $totals['CORREGIR'] + $totals['REVISAR'] + $totals['NUEVO'] + $totals['OK'];
        $summarySheet->fromArray([
            'TOTAL GENERAL',
            $totals['CORREGIR'],
            $totals['REVISAR'],
            $totals['NUEVO'],
            $totals['OK'],
            $grandTotal,
        ], null, "A{$sRow}");
        $summarySheet->getStyle("A{$sRow}:F{$sRow}")->getFont()->setBold(true);

        if (! empty($skippedSheets)) {
            $sRow += 2;
            $summarySheet->fromArray([
                ['HOJAS OMITIDAS AUTOMÁTICAMENTE (No corresponden a stock activo Bolivia)', 'MOTIVO'],
            ], null, "A{$sRow}");
            $this->styleHeaderRow($summarySheet, $sRow, 6);
            $sRow++;
            foreach ($skippedSheets as $skName => $skReason) {
                $summarySheet->fromArray([$skName, $skReason], null, "A{$sRow}");
                $sRow++;
            }
        }

        $legendStart = $sRow + 2;
        $summarySheet->fromArray([
            ['LEYENDA DE COLORES (los colores de estado en columna DETALLES se mantienen intactos)', ''],
            ['CORREGIR (Rojo)', 'Se debe revisar el equipo físico con su serial y corregir el MODELO o MARCA en la fila.'],
            ['REVISAR (Amarillo)', 'Confirmar generación/versión exacta del modelo o validar la unificación sugerida.'],
            ['NUEVO (Celeste)', 'Modelo limpio que aún no existe en el ERP; se creará al importar Fichas Técnicas.'],
            ['OK (Verde)', 'Coincide exactamente con una Ficha Técnica existente en el ERP.'],
        ], null, "A{$legendStart}");

        $this->styleHeaderRow($summarySheet, $legendStart, 6);
        $this->styleDataRow($summarySheet, $legendStart + 1, 2, self::COLOR_CRITICO);
        $this->styleDataRow($summarySheet, $legendStart + 2, 2, self::COLOR_REVISAR);
        $this->styleDataRow($summarySheet, $legendStart + 3, 2, self::COLOR_NUEVO);
        $this->styleDataRow($summarySheet, $legendStart + 4, 2, self::COLOR_OK);

        $this->setColumnWidths($summarySheet, [
            'A' => 24,
            'B' => 22,
            'C' => 22,
            'D' => 20,
            'E' => 16,
            'F' => 16,
        ]);

        $spreadsheet->setActiveSheetIndex(0);

        return $spreadsheet;
    }

    private function readCellPlain($worksheet, int $colIndex, int $row): string
    {
        $colLetter = Coordinate::stringFromColumnIndex($colIndex);
        $val = $worksheet->getCell($colLetter . $row)->getValue();
        if ($val instanceof RichText) {
            $val = $val->getPlainText();
        }

        return trim((string) $val);
    }

    private function findBrandMatch(string $brandRaw, $dbBrands): ?Brand
    {
        $clean = strtoupper(trim($brandRaw));
        if ($clean === '') {
            return null;
        }
        foreach ($dbBrands as $b) {
            if (strtoupper($b->name) === $clean) {
                return $b;
            }
        }
        foreach ($dbBrands as $b) {
            if (str_contains($clean, strtoupper($b->name)) || str_contains(strtoupper($b->name), $clean)) {
                return $b;
            }
        }

        return null;
    }

    private function cleanModelText(string $modelRaw, string $brandRaw): string
    {
        $m = trim(preg_replace('/\s+/', ' ', $modelRaw));
        $b = trim($brandRaw);
        if ($b !== '') {
            $m = preg_replace('/^' . preg_quote($b, '/') . '[\s\-_]+/i', '', $m);
        }
        $m = preg_replace('/\b(GEN|GENERACION|LATE|MID|EARLY|A)(\d+)/i', '$1 $2', $m);

        return trim($m);
    }

    private function makeClusterKey(string $brandRaw, string $cleanedModel): string
    {
        $normalized = preg_replace('/\b(GEN|GENERACION)\s*(\d+)/i', 'GEN$2', $cleanedModel);
        $cleanTokens = preg_replace('/[^A-Za-z0-9]+/', ' ', strtoupper($normalized));
        $tokens = array_filter(explode(' ', trim($cleanTokens)));
        sort($tokens);
        $brandKey = strtoupper(trim(preg_replace('/[^A-Za-z0-9]+/', '', $brandRaw)));

        return ($brandKey ?: 'GENERIC') . '::' . implode(' ', $tokens);
    }

    private function findProductMatch(string $cleanedModel, string $rawBrand, $dbProducts): ?Product
    {
        $targetCluster = $this->makeClusterKey($rawBrand, $cleanedModel);
        $targetUpper = strtoupper($cleanedModel);
        $targetSlug = Str::slug($cleanedModel);
        $brandUpper = strtoupper(trim($rawBrand));

        foreach ($dbProducts as $p) {
            $pBrand = (string) ($p->brand?->name ?? '');
            $pClean = $this->cleanModelText($p->model_name, $pBrand);
            if ($this->makeClusterKey($pBrand, $pClean) === $targetCluster) {
                return $p;
            }
        }

        foreach ($dbProducts as $p) {
            $pBrand = strtoupper(trim((string) ($p->brand?->name ?? '')));
            $sameBrand = $brandUpper === '' || $pBrand === '' || $pBrand === $brandUpper || str_contains($pBrand, $brandUpper);
            if ($sameBrand && ($p->slug === $targetSlug || strtoupper(trim($p->model_name)) === $targetUpper)) {
                return $p;
            }
        }

        return null;
    }
}
