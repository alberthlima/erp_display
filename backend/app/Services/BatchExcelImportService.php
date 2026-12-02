<?php

namespace App\Services;

use App\Models\InventoryBatch;
use App\Models\InventoryUnit;
use App\Models\Product;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use PhpOffice\PhpSpreadsheet\IOFactory;

class BatchExcelImportService
{
    /**
     * Analiza un archivo Excel de manifiesto/ingreso (formato Alison 01 o español)
     * y devuelve un resumen agrupado por modelo con la cantidad calculada automáticamente.
     */
    public function extractPreview(string $filePath, ?string $originalFileName = null): array
    {
        $reader = IOFactory::createReaderForFile($filePath);
        $reader->setReadDataOnly(true);
        $spreadsheet = $reader->load($filePath);

        $dbProducts = Product::with('brand')->get();
        $existingSerials = InventoryUnit::withTrashed()
            ->pluck('serial')
            ->map(fn ($s) => strtoupper(trim((string) $s)))
            ->flip()
            ->all();

        $groups = [];
        $totalUnits = 0;
        $totalNewSerials = 0;
        $totalDuplicateSerials = 0;
        $totalMissingSerials = 0;
        $sheetsProcessed = [];
        $seenInFile = [];

        foreach ($spreadsheet->getSheetNames() as $sheetName) {
            $worksheet = $spreadsheet->getSheetByName($sheetName);
            if (! $worksheet) {
                continue;
            }

            $highestRow = $worksheet->getHighestDataRow();
            $highestCol = $worksheet->getHighestDataColumn();
            if ($highestRow < 2) {
                continue;
            }

            // Buscar la fila de encabezados en las primeras 5 filas
            $headerRow = null;
            $cols = [];
            $maxColIndex = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::columnIndexFromString($highestCol);

            for ($r = 1; $r <= min(5, $highestRow); $r++) {
                $candidate = $this->detectColumns($worksheet, $r, $maxColIndex);
                if ($candidate['model'] !== null || $candidate['serial'] !== null) {
                    $headerRow = $r;
                    $cols = $candidate;
                    break;
                }
            }

            if ($headerRow === null || ($cols['model'] === null && $cols['serial'] === null)) {
                continue;
            }

            $sheetHadRows = false;

            for ($row = $headerRow + 1; $row <= $highestRow; $row++) {
                $rawModel = $cols['model'] !== null ? $this->cellStr($worksheet, $cols['model'], $row) : '';
                $rawBrand = $cols['brand'] !== null ? $this->cellStr($worksheet, $cols['brand'], $row) : '';
                $rawSerial = $cols['serial'] !== null ? strtoupper($this->cellStr($worksheet, $cols['serial'], $row)) : '';

                // Ignorar filas vacías o filas de totales (ej. solo QTY=103 sin modelo ni serial)
                if ($rawModel === '' && $rawSerial === '') {
                    continue;
                }
                if (in_array(strtoupper($rawModel), ['TOTAL', 'SUBTOTAL', '-'], true)) {
                    continue;
                }

                $sheetHadRows = true;
                $totalUnits++;

                $rawGrade = $cols['grade'] !== null ? strtoupper($this->cellStr($worksheet, $cols['grade'], $row)) : '';
                $grade = $this->normalizeGrade($rawGrade);

                $details = $this->buildRowDetails($worksheet, $cols, $row);

                // Validar estado del serial
                $serialStatus = 'NEW';
                if ($rawSerial === '' || in_array($rawSerial, ['-', 'N/A', 'SIN SERIAL', 'SIN REGISTRO'], true)) {
                    $rawSerial = '';
                    $serialStatus = 'MISSING';
                    $totalMissingSerials++;
                } elseif (isset($existingSerials[$rawSerial]) || isset($seenInFile[$rawSerial])) {
                    $serialStatus = 'DUPLICATE';
                    $totalDuplicateSerials++;
                } else {
                    $seenInFile[$rawSerial] = true;
                    $totalNewSerials++;
                }

                $cleanModel = $this->cleanModel($rawModel, $rawBrand);
                $groupKey = strtoupper(trim($rawBrand)).'::'.strtoupper($cleanModel !== '' ? $cleanModel : 'SIN MODELO');

                if (! isset($groups[$groupKey])) {
                    $matchedProduct = $this->matchProduct($cleanModel, $rawBrand, $dbProducts);

                    $groups[$groupKey] = [
                        'group_key' => $groupKey,
                        'brand_raw' => $rawBrand,
                        'model_raw' => $cleanModel !== '' ? $cleanModel : ($rawModel ?: 'Sin modelo'),
                        'product_id' => $matchedProduct?->id,
                        'matched_product_name' => $matchedProduct
                            ? trim(($matchedProduct->brand?->name ? $matchedProduct->brand->name.' ' : '').$matchedProduct->model_name)
                            : null,
                        'total_units' => 0,
                        'new_serials_count' => 0,
                        'duplicate_serials_count' => 0,
                        'missing_serials_count' => 0,
                        'action' => 'IMPORT',
                        'rows' => [],
                    ];
                }

                $groups[$groupKey]['total_units']++;
                if ($serialStatus === 'NEW') {
                    $groups[$groupKey]['new_serials_count']++;
                } elseif ($serialStatus === 'DUPLICATE') {
                    $groups[$groupKey]['duplicate_serials_count']++;
                } else {
                    $groups[$groupKey]['missing_serials_count']++;
                }

                if ($serialStatus === 'NEW') {
                    $groups[$groupKey]['rows'][] = [
                        'serial' => $rawSerial,
                        'grade' => $grade,
                        'details' => $details,
                    ];
                }
            }

            if ($sheetHadRows) {
                $sheetsProcessed[] = $sheetName;
            }
        }

        if ($totalUnits === 0) {
            throw ValidationException::withMessages([
                'excel_file' => 'No se encontraron filas de equipos válidas en el archivo Excel. Verifique que tenga columnas MODEL/MODELO y SERIAL#/SERIAL.',
            ]);
        }

        $groupList = array_values($groups);
        usort($groupList, function ($a, $b) {
            // Primero los que faltan asociar a ficha técnica, luego por cantidad descendente
            $aMissing = $a['product_id'] === null ? 0 : 1;
            $bMissing = $b['product_id'] === null ? 0 : 1;
            if ($aMissing !== $bMissing) {
                return $aMissing <=> $bMissing;
            }

            return $b['total_units'] <=> $a['total_units'];
        });

        $suggestedReference = $originalFileName
            ? trim(pathinfo($originalFileName, PATHINFO_FILENAME))
            : null;

        return [
            'summary' => [
                'sheets_processed' => $sheetsProcessed,
                'total_units' => $totalUnits,
                'total_groups' => count($groupList),
                'total_new_serials' => $totalNewSerials,
                'total_duplicate_serials' => $totalDuplicateSerials,
                'total_missing_serials' => $totalMissingSerials,
                'unmatched_groups' => count(array_filter($groupList, fn ($g) => $g['product_id'] === null)),
                'suggested_reference' => $suggestedReference,
            ],
            'groups' => $groupList,
        ];
    }

    /**
     * Crea (o usa) un lote con la cantidad calculada automáticamente del Excel
     * e inserta todos los seriales aprobados en una transacción.
     */
    public function commitImport(array $data, ?int $userId): array
    {
        $importGroups = array_values(array_filter(
            $data['groups'],
            fn ($g) => ($g['action'] ?? 'IMPORT') === 'IMPORT' && ! empty($g['rows'])
        ));

        if ($importGroups === []) {
            throw ValidationException::withMessages([
                'groups' => 'No hay grupos con seriales nuevos seleccionados para importar.',
            ]);
        }

        $totalExpectedFromExcel = 0;
        foreach ($importGroups as $g) {
            $totalExpectedFromExcel += count($g['rows']);
        }

        $created = 0;
        $skipped = [];

        $batch = DB::transaction(function () use ($data, $importGroups, $totalExpectedFromExcel, $userId, &$created, &$skipped) {
            if (! empty($data['batch_id'])) {
                $batch = InventoryBatch::findOrFail($data['batch_id']);
                if ($batch->status === 'FINALIZADO') {
                    throw ValidationException::withMessages([
                        'batch_id' => 'No se puede importar en un lote finalizado.',
                    ]);
                }
            } else {
                $code = strtoupper(trim($data['code']));
                $batch = InventoryBatch::create([
                    'code' => $code,
                    'supplier' => ! empty($data['reference']) ? trim($data['reference']) : null,
                    'branch_id' => $data['branch_id'],
                    'received_by' => $userId,
                    'received_at' => $data['received_at'] ?? now(),
                    'expected_quantity' => $totalExpectedFromExcel,
                    'received_quantity' => 0,
                    'total_cost' => null,
                    'status' => 'RECIBIDO',
                    'notes' => ! empty($data['notes']) ? trim($data['notes']) : null,
                ]);
            }

            $movementService = app(StockMovementService::class);

            foreach ($importGroups as $group) {
                $product = Product::findOrFail($group['product_id']);

                foreach ($group['rows'] as $row) {
                    $serial = strtoupper(trim((string) ($row['serial'] ?? '')));
                    if ($serial === '') {
                        continue;
                    }

                    $exists = InventoryUnit::withTrashed()->where('serial', $serial)->exists();
                    if ($exists) {
                        $skipped[] = $serial;

                        continue;
                    }

                    $grade = $this->normalizeGrade((string) ($row['grade'] ?? ''));

                    $unit = InventoryUnit::create([
                        'product_id' => $product->id,
                        'variant_id' => null,
                        'branch_id' => $batch->branch_id,
                        'batch_id' => $batch->id,
                        'serial' => $serial,
                        'condition_grade' => $grade,
                        'status' => 'EN_TESTEO',
                        'details' => ! empty($row['details']) ? mb_substr(trim((string) $row['details']), 0, 1000) : null,
                        'is_approved' => false,
                        'cost' => null,
                    ]);

                    $movementService->recordMovement(
                        unit: $unit,
                        movementType: 'INGRESO_LOTE',
                        toStatus: 'EN_TESTEO',
                        fromStatus: 'INGRESO',
                        fromBranchId: $batch->branch_id,
                        toBranchId: $batch->branch_id,
                        userId: $userId,
                        reference: $batch,
                        notes: "Importación Excel en lote {$batch->code}"
                    );

                    $created++;
                }
            }

            if ($created > 0) {
                $batch->increment('received_quantity', $created);
                $batch->refresh();

                if ($batch->expected_quantity < $batch->received_quantity) {
                    $batch->update(['expected_quantity' => $batch->received_quantity]);
                }

                if (in_array($batch->status, ['BORRADOR', 'RECIBIDO'], true)) {
                    $batch->update(['status' => 'EN_TESTEO']);
                }
            }

            return $batch->fresh(['branch', 'receiver'])->loadCount('units');
        });

        return [
            'batch' => $batch,
            'created' => $created,
            'skipped' => $skipped,
        ];
    }

    private function detectColumns($worksheet, int $row, int $maxColIndex): array
    {
        $cols = [
            'brand' => null,
            'model' => null,
            'serial' => null,
            'grade' => null,
            'cpu' => null,
            'cpu_model' => null,
            'ram' => null,
            'hdd' => null,
            'video' => null,
            'defects' => null,
            'config' => null,
        ];

        for ($c = 1; $c <= $maxColIndex; $c++) {
            $title = strtoupper(trim($this->cellStr($worksheet, $c, $row)));
            if ($title === '') {
                continue;
            }

            if ($cols['brand'] === null && (in_array($title, ['MFG', 'BRAND', 'MARCA'], true) || str_contains($title, 'MARCA'))) {
                $cols['brand'] = $c;
            } elseif ($cols['model'] === null && (in_array($title, ['MODEL', 'MODELO'], true) || (str_contains($title, 'MODEL') && ! str_contains($title, 'CPU')))) {
                $cols['model'] = $c;
            } elseif ($cols['serial'] === null && (str_contains($title, 'SERIAL') || str_contains($title, 'SERIE') || $title === 'S/N' || $title === 'SN')) {
                $cols['serial'] = $c;
            } elseif ($cols['grade'] === null && (in_array($title, ['GRADE', 'CAT', 'GRADO', 'CAT_GRADO'], true))) {
                $cols['grade'] = $c;
            } elseif ($cols['cpu_model'] === null && ($title === 'CPUMODEL' || $title === 'CPU MODEL')) {
                $cols['cpu_model'] = $c;
            } elseif ($cols['cpu'] === null && (in_array($title, ['CPU', 'PROCESADOR'], true) || str_contains($title, 'PROCESADOR'))) {
                $cols['cpu'] = $c;
            } elseif ($cols['ram'] === null && ($title === 'RAM' || str_contains($title, 'MEMORIA'))) {
                $cols['ram'] = $c;
            } elseif ($cols['hdd'] === null && (in_array($title, ['HDD', 'SSD', 'DISCO', 'STORAGE'], true) || str_contains($title, 'DISCO'))) {
                $cols['hdd'] = $c;
            } elseif ($cols['video'] === null && (str_contains($title, 'VIDEO') || $title === 'GPU')) {
                $cols['video'] = $c;
            } elseif ($cols['defects'] === null && (str_contains($title, 'DEFECT') || str_contains($title, 'DETALLE') || str_contains($title, 'OBSERV'))) {
                $cols['defects'] = $c;
            } elseif ($cols['config'] === null && str_contains($title, 'CONFIG')) {
                $cols['config'] = $c;
            }
        }

        return $cols;
    }

    private function buildRowDetails($worksheet, array $cols, int $row): ?string
    {
        $parts = [];

        $cpu = $cols['cpu'] !== null ? $this->cellStr($worksheet, $cols['cpu'], $row) : '';
        $cpuModel = $cols['cpu_model'] !== null ? $this->cellStr($worksheet, $cols['cpu_model'], $row) : '';
        $ramRaw = $cols['ram'] !== null ? $this->cellStr($worksheet, $cols['ram'], $row) : '';
        $hddRaw = $cols['hdd'] !== null ? $this->cellStr($worksheet, $cols['hdd'], $row) : '';
        $defects = $cols['defects'] !== null ? $this->cellStr($worksheet, $cols['defects'], $row) : '';

        $specs = [];
        if ($cpu !== '' || $cpuModel !== '') {
            $specs[] = trim("{$cpu} {$cpuModel}");
        }
        if ($ramRaw !== '') {
            if (is_numeric($ramRaw) && (int) $ramRaw >= 1024) {
                $specs[] = round(((int) $ramRaw) / 1024).'GB RAM';
            } else {
                $specs[] = str_ends_with(strtoupper($ramRaw), 'GB') ? $ramRaw : "{$ramRaw}GB RAM";
            }
        }
        if ($hddRaw !== '') {
            $specs[] = is_numeric($hddRaw) ? "{$hddRaw}GB" : $hddRaw;
        }

        if ($specs !== []) {
            $parts[] = 'Ref. Excel: '.implode(' / ', $specs);
        }

        if ($defects !== '' && $defects !== '-') {
            $parts[] = 'Obs. proveedor: '.rtrim($defects, '/ ');
        }

        return $parts !== [] ? implode(' | ', $parts) : null;
    }

    private function cellStr($worksheet, int $colIndex, int $row): string
    {
        $colLetter = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($colIndex);

        return trim((string) $worksheet->getCell($colLetter.$row)->getValue());
    }

    private function cleanModel(string $modelRaw, string $brandRaw): string
    {
        $m = trim(preg_replace('/\s+/', ' ', $modelRaw));
        $b = trim($brandRaw);
        if ($b !== '') {
            $m = preg_replace('/^'.preg_quote($b, '/').'[\s\-_]+/i', '', $m);
        }

        return trim($m);
    }

    private function normalizeGrade(string $raw): string
    {
        $clean = strtoupper(trim($raw));
        if ($clean === 'C+') {
            return 'C';
        }

        return in_array($clean, ['A', 'B', 'C', 'D'], true) ? $clean : 'A';
    }

    private function matchProduct(string $cleanModel, string $rawBrand, $dbProducts): ?Product
    {
        if ($cleanModel === '') {
            return null;
        }

        $targetUpper = strtoupper($cleanModel);
        $targetSlug = Str::slug($cleanModel);
        $brandUpper = strtoupper(trim($rawBrand));

        // 1. Coincidencia exacta por nombre o slug (priorizando misma marca)
        foreach ($dbProducts as $p) {
            $pName = strtoupper(trim($p->model_name));
            $pBrand = strtoupper(trim((string) $p->brand?->name));
            $sameBrand = $brandUpper === '' || $pBrand === '' || $pBrand === $brandUpper || str_contains($pBrand, $brandUpper);

            if ($sameBrand && ($pName === $targetUpper || $p->slug === $targetSlug)) {
                return $p;
            }
        }

        // 2. Coincidencia sin prefijo de marca en model_name
        foreach ($dbProducts as $p) {
            $pClean = strtoupper($this->cleanModel($p->model_name, (string) $p->brand?->name));
            $pBrand = strtoupper(trim((string) $p->brand?->name));
            $sameBrand = $brandUpper === '' || $pBrand === '' || $pBrand === $brandUpper;

            if ($sameBrand && ($pClean === $targetUpper || Str::slug($pClean) === $targetSlug)) {
                return $p;
            }
        }

        // 3. Coincidencia por contención (ej: 'ZBOOK FIREFLY 14 G9' vs 'ZBook Firefly 14 G9 Mobile Workstation')
        foreach ($dbProducts as $p) {
            $pName = strtoupper(trim($p->model_name));
            $pBrand = strtoupper(trim((string) $p->brand?->name));
            $sameBrand = $brandUpper === '' || $pBrand === '' || $pBrand === $brandUpper;

            if ($sameBrand && (str_contains($pName, $targetUpper) || str_contains($targetUpper, $pName))) {
                return $p;
            }
        }

        return null;
    }
}
