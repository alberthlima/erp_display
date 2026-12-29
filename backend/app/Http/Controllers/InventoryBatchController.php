<?php

namespace App\Http\Controllers;

use App\Models\InventoryBatch;
use App\Models\InventoryUnit;
use App\Models\Product;
use App\Models\StockMovement;
use App\Services\BatchExcelImportService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\StreamedResponse;

class InventoryBatchController extends Controller
{
    public function __construct(
        private readonly BatchExcelImportService $excelImporter
    ) {
    }
    /**
     * Listado paginado de lotes de ingreso / manifiestos.
     */
    public function index(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'search' => ['sometimes', 'nullable', 'string', 'max:255'],
            'branch_id' => ['sometimes', 'nullable', 'integer', 'exists:branches,id'],
            'status' => ['sometimes', 'nullable', 'string', 'in:BORRADOR,RECIBIDO,EN_TESTEO,FINALIZADO'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ]);

        $likeOperator = DB::connection()->getDriverName() === 'pgsql' ? 'ilike' : 'like';

        $batches = InventoryBatch::query()
            ->with(['branch', 'receiver'])
            ->withCount('units')
            ->when(! empty($filters['search']), function ($query) use ($filters, $likeOperator) {
                $search = trim($filters['search']);
                $query->where(function ($q) use ($search, $likeOperator) {
                    $q->where('code', $likeOperator, "%{$search}%")
                        ->orWhere('supplier', $likeOperator, "%{$search}%")
                        ->orWhere('notes', $likeOperator, "%{$search}%");
                });
            })
            ->when(! empty($filters['branch_id']), fn ($q) => $q->where('branch_id', $filters['branch_id']))
            ->when(! empty($filters['status']), fn ($q) => $q->where('status', $filters['status']))
            ->latest('id')
            ->paginate($filters['per_page'] ?? 25);

        return response()->json([
            'data' => $batches,
        ]);
    }

    /**
     * Crear nuevo lote de mercadería.
     */
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'max:50', 'unique:inventory_batches,code'],
            'supplier' => ['sometimes', 'nullable', 'string', 'max:150'],
            'branch_id' => ['required', 'integer', 'exists:branches,id'],
            'expected_quantity' => ['sometimes', 'integer', 'min:0'],
            'received_quantity' => ['sometimes', 'integer', 'min:0'],
            'total_cost' => ['sometimes', 'nullable', 'numeric', 'min:0'],
            'status' => ['sometimes', 'string', 'in:BORRADOR,RECIBIDO,EN_TESTEO,FINALIZADO'],
            'received_at' => ['sometimes', 'nullable', 'date'],
            'notes' => ['sometimes', 'nullable', 'string'],
        ]);

        $data['code'] = strtoupper(trim($data['code']));
        $data['received_by'] = auth()->id();
        $data['received_at'] = $data['received_at'] ?? now();
        $data['status'] = $data['status'] ?? 'RECIBIDO';

        $batch = InventoryBatch::create($data);
        $batch->load(['branch', 'receiver']);

        return response()->json([
            'message' => 'Lote de ingreso registrado con éxito',
            'data' => $batch,
        ], 201);
    }

    /**
     * Ver ficha detallada de un lote.
     */
    public function show(InventoryBatch $inventory_batch): JsonResponse
    {
        $inventory_batch->load([
            'branch',
            'receiver',
            'units' => fn ($q) => $q->latest('id'),
            'units.product.brand',
            'units.variant',
            'units.branch',
        ])->loadCount('units');

        $unitIds = $inventory_batch->units->pluck('id')->all();
        $unitMap = $inventory_batch->units->keyBy('id');

        $discrepancyMovements = empty($unitIds)
            ? collect()
            : \App\Models\StockMovement::query()
                ->whereIn('inventory_unit_id', $unitIds)
                ->whereIn('movement_type', ['CORRECCION_MODELO_TESTEO', 'CORRECCION_SERIAL_TESTEO', 'RECLAMO_TESTEO_SUCURSAL'])
                ->with('user:id,name,surname')
                ->latest('id')
                ->get();

        $modelCorrections = $discrepancyMovements
            ->where('movement_type', 'CORRECCION_MODELO_TESTEO')
            ->map(fn ($m) => [
                'unit_id' => $m->inventory_unit_id,
                'serial' => $unitMap->get($m->inventory_unit_id)?->serial,
                'notes' => $m->notes,
                'user' => trim(($m->user?->name ?? '').' '.($m->user?->surname ?? '')) ?: 'Sistema',
                'created_at' => $m->created_at?->format('d/m/Y H:i'),
            ])->values()->all();

        $serialCorrections = $discrepancyMovements
            ->where('movement_type', 'CORRECCION_SERIAL_TESTEO')
            ->map(fn ($m) => [
                'unit_id' => $m->inventory_unit_id,
                'serial' => $unitMap->get($m->inventory_unit_id)?->serial,
                'serial_alias' => $unitMap->get($m->inventory_unit_id)?->serial_alias,
                'notes' => $m->notes,
                'user' => trim(($m->user?->name ?? '').' '.($m->user?->surname ?? '')) ?: 'Sistema',
                'created_at' => $m->created_at?->format('d/m/Y H:i'),
            ])->values()->all();

        $branchClaimsCount = $discrepancyMovements->where('movement_type', 'RECLAMO_TESTEO_SUCURSAL')->count();
        $pendingTesting = $inventory_batch->units->where('status', 'EN_TESTEO')->count();
        $totalUnits = $inventory_batch->units->count();

        return response()->json([
            'data' => $inventory_batch,
            'reconciliation' => [
                'expected' => $inventory_batch->expected_quantity ?: $totalUnits,
                'total_units' => $totalUnits,
                'pending_testing' => $pendingTesting,
                'tested_ok' => $totalUnits - $pendingTesting,
                'model_corrections_count' => count($modelCorrections),
                'model_corrections' => $modelCorrections,
                'serial_corrections_count' => count($serialCorrections),
                'serial_corrections' => $serialCorrections,
                'branch_claims_count' => $branchClaimsCount,
            ],
        ]);
    }

    /**
     * Actualizar datos del lote.
     */
    public function update(Request $request, InventoryBatch $inventory_batch): JsonResponse
    {
        $data = $request->validate([
            'code' => ['sometimes', 'string', 'max:50', 'unique:inventory_batches,code,'.$inventory_batch->id],
            'supplier' => ['sometimes', 'nullable', 'string', 'max:150'],
            'branch_id' => ['sometimes', 'integer', 'exists:branches,id'],
            'expected_quantity' => ['sometimes', 'integer', 'min:0'],
            'received_quantity' => ['sometimes', 'integer', 'min:0'],
            'total_cost' => ['sometimes', 'nullable', 'numeric', 'min:0'],
            'status' => ['sometimes', 'string', 'in:BORRADOR,RECIBIDO,EN_TESTEO,FINALIZADO'],
            'received_at' => ['sometimes', 'nullable', 'date'],
            'notes' => ['sometimes', 'nullable', 'string'],
        ]);

        if (
            isset($data['branch_id'])
            && (int) $data['branch_id'] !== (int) $inventory_batch->branch_id
            && $inventory_batch->units()->exists()
        ) {
            throw ValidationException::withMessages([
                'branch_id' => 'No se puede cambiar el almacén de un lote que ya tiene seriales registrados.',
            ]);
        }

        if (! empty($data['code'])) {
            $data['code'] = strtoupper(trim($data['code']));
        }

        $inventory_batch->update($data);
        $inventory_batch->load(['branch', 'receiver'])->loadCount('units');

        return response()->json([
            'message' => 'Lote actualizado correctamente',
            'data' => $inventory_batch,
        ]);
    }

    /**
     * Eliminar lote (soft delete). Super-Admin puede forzar reversión (?force=1)
     * siempre que ninguna unidad del lote tenga ventas, salidas o traspasos.
     */
    public function destroy(Request $request, InventoryBatch $inventory_batch): JsonResponse
    {
        $unitIds = $inventory_batch->units()->pluck('id');

        if ($unitIds->isNotEmpty()) {
            $isSuperAdmin = $request->user()?->hasRole('Super-Admin') ?? false;
            $force = $request->boolean('force');

            if (! $isSuperAdmin || ! $force) {
                return response()->json([
                    'message' => 'No se puede eliminar un lote que ya contiene unidades físicas registradas.',
                ], 422);
            }

            $hasSales = DB::table('sale_items')->whereIn('inventory_unit_id', $unitIds)->exists();
            $hasExits = DB::table('inventory_exit_units')->whereIn('inventory_unit_id', $unitIds)->exists();
            $hasTransfers = DB::table('transfer_units')->whereIn('inventory_unit_id', $unitIds)->exists();

            if ($hasSales || $hasExits || $hasTransfers) {
                return response()->json([
                    'message' => 'No se puede revertir este lote porque algunas de sus unidades ya registran ventas, salidas o traspasos.',
                ], 422);
            }

            DB::transaction(function () use ($inventory_batch, $unitIds) {
                DB::table('stock_movements')->whereIn('inventory_unit_id', $unitIds)->delete();
                DB::table('unit_grade_history')->whereIn('inventory_unit_id', $unitIds)->delete();
                DB::table('unit_photos')->whereIn('inventory_unit_id', $unitIds)->orWhere('batch_id', $inventory_batch->id)->delete();
                DB::table('correction_requests')->whereIn('inventory_unit_id', $unitIds)->delete();
                InventoryUnit::withTrashed()->whereIn('id', $unitIds)->forceDelete();
                $inventory_batch->delete();
            });

            return response()->json([
                'message' => "Lote y sus {$unitIds->count()} unidades eliminados correctamente.",
            ]);
        }

        $inventory_batch->delete();

        return response()->json([
            'message' => 'Lote eliminado correctamente',
        ]);
    }

    /**
     * Pre-cargar lista de seriales al lote para pasarlos a testing.
     */
    public function addSerials(Request $request, InventoryBatch $inventory_batch): JsonResponse
    {
        $data = $request->validate([
            'product_id' => ['required', 'integer', 'exists:products,id'],
            'serials' => ['required', 'array', 'min:1'],
            'serials.*' => ['required', 'string', 'max:100'],
            'cost' => ['sometimes', 'nullable', 'numeric', 'min:0'],
            'condition_grade' => ['sometimes', 'string', 'in:A,B,C+,C,D'],
        ]);

        if ($inventory_batch->status === 'FINALIZADO') {
            throw ValidationException::withMessages([
                'status' => 'No se pueden agregar seriales a un lote finalizado.',
            ]);
        }

        $product = Product::findOrFail($data['product_id']);
        $serials = array_values(array_unique(array_filter(array_map(
            fn ($serial) => strtoupper(trim($serial)),
            $data['serials']
        ))));

        if ($serials === []) {
            throw ValidationException::withMessages([
                'serials' => 'Debe enviar al menos un serial valido.',
            ]);
        }

        $unitCost = $data['cost'] ?? $this->estimateUnitCost($inventory_batch, count($serials));
        $grade = $data['condition_grade'] ?? 'A';

        $created = 0;
        $skipped = [];

        DB::transaction(function () use ($inventory_batch, $product, $serials, $unitCost, $grade, &$created, &$skipped) {
            foreach ($serials as $serial) {
                // withTrashed(): el indice unico de la base tambien cubre seriales eliminados.
                $existing = InventoryUnit::withTrashed()->where('serial', $serial)->first();

                if ($existing) {
                    $skipped[] = $serial;

                    continue;
                }

                $unit = InventoryUnit::create([
                    'product_id' => $product->id,
                    'variant_id' => null,
                    'branch_id' => $inventory_batch->branch_id,
                    'batch_id' => $inventory_batch->id,
                    'serial' => $serial,
                    'condition_grade' => $grade,
                    'status' => 'EN_TESTEO',
                    'is_approved' => false,
                    'cost' => $unitCost,
                ]);

                app(\App\Services\StockMovementService::class)->recordMovement(
                    unit: $unit,
                    movementType: 'INGRESO_LOTE',
                    toStatus: 'EN_TESTEO',
                    fromStatus: 'INGRESO',
                    fromBranchId: $inventory_batch->branch_id,
                    toBranchId: $inventory_batch->branch_id,
                    userId: auth()->id(),
                    reference: $inventory_batch,
                    notes: "Ingreso en lote {$inventory_batch->code}"
                );

                $created++;
            }

            // Actualizar cantidad contada del lote y pasarlo a EN_TESTEO
            if ($created > 0) {
                $inventory_batch->increment('received_quantity', $created);
                $inventory_batch->refresh();

                if ($inventory_batch->expected_quantity < $inventory_batch->received_quantity) {
                    $inventory_batch->update(['expected_quantity' => $inventory_batch->received_quantity]);
                }

                if (in_array($inventory_batch->status, ['BORRADOR', 'RECIBIDO'], true)) {
                    $inventory_batch->update(['status' => 'EN_TESTEO']);
                }
            }
        });

        return response()->json([
            'message' => "Se registraron {$created} unidades en el lote.",
            'created' => $created,
            'skipped' => $skipped,
        ]);
    }

    /**
     * Analiza un archivo Excel de manifiesto/ingreso y devuelve la previsualización
     * con cantidad calculada automáticamente y modelos agrupados.
     */
    public function importPreview(Request $request): JsonResponse
    {
        $request->validate([
            'excel_file' => ['required', 'file', 'mimes:xlsx,xls,csv,bin', 'max:51200'],
        ], [
            'excel_file.required' => 'Debe seleccionar un archivo Excel para importar.',
            'excel_file.mimes' => 'El archivo debe ser de formato .xlsx, .xls o .csv.',
            'excel_file.max' => 'El archivo no puede exceder los 50MB.',
        ]);

        $file = $request->file('excel_file');
        $result = $this->excelImporter->extractPreview(
            $file->getRealPath(),
            $file->getClientOriginalName()
        );

        return response()->json([
            'success' => true,
            'data' => $result,
        ]);
    }

    /**
     * Crea (o actualiza) el lote con la cantidad calculada del Excel y precarga sus seriales.
     */
    public function importCommit(Request $request): JsonResponse
    {
        $data = $request->validate([
            'batch_id' => ['sometimes', 'nullable', 'integer', 'exists:inventory_batches,id'],
            'code' => ['required_without:batch_id', 'nullable', 'string', 'max:50', 'unique:inventory_batches,code'],
            'branch_id' => ['required_without:batch_id', 'nullable', 'integer', 'exists:branches,id'],
            'reference' => ['sometimes', 'nullable', 'string', 'max:150'],
            'notes' => ['sometimes', 'nullable', 'string'],
            'received_at' => ['sometimes', 'nullable', 'date'],
            'groups' => ['required', 'array', 'min:1'],
            'groups.*.action' => ['required', 'string', 'in:IMPORT,SKIP'],
            'groups.*.product_id' => Rule::forEach(function ($value, $attribute) use ($request) {
                $index = explode('.', $attribute)[1] ?? null;
                $action = $request->input("groups.{$index}.action");
                $rows = $request->input("groups.{$index}.rows", []);
                $needsProduct = $action === 'IMPORT' && is_array($rows) && count($rows) > 0;

                return [
                    $needsProduct ? 'required' : 'nullable',
                    'integer',
                    'exists:products,id',
                ];
            }),
            'groups.*.rows' => ['sometimes', 'array'],
            'groups.*.rows.*.serial' => ['required', 'string', 'max:100'],
            'groups.*.rows.*.grade' => ['sometimes', 'nullable', 'string', 'max:10'],
            'groups.*.rows.*.details' => ['sometimes', 'nullable', 'string', 'max:1000'],
        ]);

        $result = $this->excelImporter->commitImport($data, auth()->id());

        return response()->json([
            'success' => true,
            'message' => "Lote {$result['batch']->code} listo: se importaron {$result['created']} equipos.",
            'data' => $result,
        ], ! empty($data['batch_id']) ? 200 : 201);
    }

    /**
     * Exporta un Excel (.xlsx) completo del lote con 3 hojas:
     * DETALLE_LOTE (unidad por unidad + trabajo de testers + referencia Excel),
     * RESUMEN_AVANCE (KPIs, estados, CAT, avance por tester y sucursal actual),
     * DIFERENCIAS_MANIFIESTO (discrepancias de seriales, modelos y reclamos).
     */
    public function exportExcel(InventoryBatch $inventory_batch): StreamedResponse
    {
        $inventory_batch->load([
            'branch',
            'receiver',
            'units' => fn ($q) => $q->orderBy('id'),
            'units.product.brand',
            'units.product.category',
            'units.variant',
            'units.branch',
            'units.tester',
            'units.approver',
        ]);

        $units = $inventory_batch->units;
        $unitIds = $units->pluck('id')->all();
        $unitMap = $units->keyBy('id');

        $discrepancyTypes = [
            'CORRECCION_SERIAL_TESTEO',
            'CORRECCION_MODELO_TESTEO',
            'CORRECCION_SERIAL',
            'RECLAMO_TESTEO_SUCURSAL',
        ];

        $discrepancyMovements = empty($unitIds)
            ? collect()
            : StockMovement::query()
                ->whereIn('inventory_unit_id', $unitIds)
                ->whereIn('movement_type', $discrepancyTypes)
                ->with('user:id,name,surname')
                ->latest('id')
                ->get();

        $discrepanciesByUnit = $discrepancyMovements->groupBy('inventory_unit_id');

        $spreadsheet = new Spreadsheet();

        // ============================================================
        // HOJA 1: DETALLE_LOTE
        // ============================================================
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('DETALLE_LOTE');

        $headers = [
            'SERIAL_ACTUAL',
            'SERIAL_EXCEL_ORIGINAL',
            'SERIAL_TAPA',
            'SUCURSAL_ACTUAL',
            'CATEGORIA',
            'MARCA',
            'MODELO',
            'AVANCE_TESTEO',
            'ESTADO_ACTUAL',
            'APROBADO_CALIDAD',
            'CAT',
            'CPU',
            'RAM_GB',
            'DISCO',
            'VIDEO',
            'BATERIA_%',
            'CICLOS_BAT',
            'DEFECTOS',
            'TESTER',
            'FECHA_TESTEO',
            'DURACION_MIN',
            'APROBADO_POR',
            'FECHA_APROBACION',
            'DIFERENCIAS_MANIFIESTO',
            'REFERENCIA_EXCEL_INICIAL',
            'NOTAS_TESTEO',
        ];

        $sheet->fromArray($headers, null, 'A1');
        $lastCol = Coordinate::stringFromColumnIndex(count($headers));
        $sheet->getStyle("A1:{$lastCol}1")->applyFromArray([
            'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF'], 'size' => 10],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '1F4E78']],
            'alignment' => ['vertical' => Alignment::VERTICAL_CENTER],
        ]);
        $sheet->getRowDimension(1)->setRowHeight(24);

        $statusColors = [
            'DISPONIBLE' => 'E2EFDA',
            'DISPONIBLE_CON_DETALLE' => 'FFF2CC',
            'EN_ESPERA_REPUESTO' => 'C6EFCE',
            'EN_TESTEO' => 'FCE4D6',
            'EN_REPARACION' => 'E1D5E7',
            'FALLA_SISTEMA' => 'DAE8FC',
            'EN_GARANTIA' => 'D9E1F2',
            'PARA_REPUESTO' => 'F8CBAD',
            'USADO_POR_GARANTIA' => 'D9E1F2',
            'SIN_SOLUCION' => 'FFC7CE',
            'EN_TRANSITO' => 'E4DFEC',
            'USO_INTERNO' => 'EDEDED',
            'VENDIDO' => 'D9D9D9',
        ];

        $byStatus = [];
        $byGrade = [];
        $byBranch = [];
        $byTester = [];
        $testedCount = 0;
        $approvedCount = 0;

        $rowNum = 2;
        foreach ($units as $unit) {
            $isTested = $unit->status !== 'EN_TESTEO';
            if ($isTested) {
                $testedCount++;
            }
            if ($unit->is_approved) {
                $approvedCount++;
            }

            $product = $unit->product;
            $variant = $unit->variant;
            $diskText = trim(($variant?->storage_capacity ?? '').' '.($variant?->storage_type ?? ''));
            $testerName = trim(($unit->tester?->name ?? '').' '.($unit->tester?->surname ?? ''));
            $approverName = trim(($unit->approver?->name ?? '').' '.($unit->approver?->surname ?? ''));
            $defectsText = is_array($unit->defects) ? implode(', ', array_filter($unit->defects)) : '';

            // Separar referencia inicial del Excel ("Ref. Excel: ...") de las notas del tester
            [$excelRef, $testerNotes] = $this->splitExcelReferenceAndNotes($unit->details);

            $unitDiffs = ($discrepanciesByUnit->get($unit->id) ?? collect())
                ->map(fn ($m) => '['.$this->discrepancyTypeLabel($m->movement_type).'] '.($m->notes ?? ''))
                ->implode(' | ');

            $durationMin = $unit->testing_duration_seconds !== null
                ? round($unit->testing_duration_seconds / 60, 1)
                : '';

            $sheet->fromArray([
                $unit->serial,
                $unit->serial_alias ?? '',
                $unit->serial_tapa ?? '',
                $unit->branch?->name ?? 'Sin Sucursal',
                $product?->category?->name ?? '',
                $product?->brand?->name ?? '',
                $product?->model_name ?? '',
                $isTested ? 'TESTEADO' : 'PENDIENTE',
                $unit->status,
                $unit->is_approved ? 'SI' : 'NO',
                $unit->condition_grade ?? '',
                $variant?->cpu ?? '',
                $variant?->ram_gb ?? '',
                $diskText,
                $variant?->gpu ?? '',
                $unit->battery_health ?? '',
                $unit->battery_cycles ?? '',
                $defectsText,
                $testerName,
                $unit->tested_at?->format('Y-m-d H:i') ?? '',
                $durationMin,
                $approverName,
                $unit->approved_at?->format('Y-m-d H:i') ?? '',
                $unitDiffs,
                $excelRef,
                $testerNotes,
            ], null, "A{$rowNum}");

            // Colorear avance y estado
            $sheet->getStyle("H{$rowNum}")->applyFromArray([
                'fill' => [
                    'fillType' => Fill::FILL_SOLID,
                    'startColor' => ['rgb' => $isTested ? 'E2EFDA' : 'FCE4D6'],
                ],
            ]);
            if (isset($statusColors[$unit->status])) {
                $sheet->getStyle("I{$rowNum}")->applyFromArray([
                    'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => $statusColors[$unit->status]]],
                ]);
            }
            if ($unitDiffs !== '') {
                $sheet->getStyle("X{$rowNum}")->applyFromArray([
                    'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'FFF2CC']],
                ]);
            }

            // Acumular métricas para hoja RESUMEN_AVANCE
            $byStatus[$unit->status] = ($byStatus[$unit->status] ?? 0) + 1;
            $gradeKey = $unit->condition_grade ? 'CAT '.$unit->condition_grade : 'Sin CAT';
            $byGrade[$gradeKey] = ($byGrade[$gradeKey] ?? 0) + 1;
            $branchKey = $unit->branch?->name ?? 'Sin Sucursal';
            $byBranch[$branchKey] = ($byBranch[$branchKey] ?? 0) + 1;

            if ($testerName !== '') {
                if (! isset($byTester[$testerName])) {
                    $byTester[$testerName] = [
                        'total' => 0,
                        'disponibles' => 0,
                        'taller_falla' => 0,
                        'aprobados' => 0,
                        'dur_sum' => 0,
                        'dur_count' => 0,
                    ];
                }
                $byTester[$testerName]['total']++;
                if (in_array($unit->status, ['DISPONIBLE', 'DISPONIBLE_CON_DETALLE', 'VENDIDO', 'EN_TRANSITO'], true)) {
                    $byTester[$testerName]['disponibles']++;
                } elseif ($unit->status !== 'EN_TESTEO') {
                    $byTester[$testerName]['taller_falla']++;
                }
                if ($unit->is_approved) {
                    $byTester[$testerName]['aprobados']++;
                }
                if ($unit->testing_duration_seconds !== null && $unit->testing_duration_seconds > 0) {
                    $byTester[$testerName]['dur_sum'] += $unit->testing_duration_seconds;
                    $byTester[$testerName]['dur_count']++;
                }
            }

            $rowNum++;
        }

        $lastRow = max(2, $rowNum - 1);
        $sheet->setAutoFilter("A1:{$lastCol}{$lastRow}");
        $sheet->freezePane('A2');

        foreach ([
            'A' => 18, 'B' => 22, 'C' => 16, 'D' => 20, 'E' => 16, 'F' => 14,
            'G' => 24, 'H' => 14, 'I' => 24, 'J' => 16, 'K' => 7,  'L' => 18,
            'M' => 9,  'N' => 18, 'O' => 20, 'P' => 11, 'Q' => 11, 'R' => 28,
            'S' => 24, 'T' => 18, 'U' => 13, 'V' => 22, 'W' => 18, 'X' => 38,
            'Y' => 45, 'Z' => 45,
        ] as $col => $width) {
            $sheet->getColumnDimension($col)->setWidth($width);
        }

        // ============================================================
        // HOJA 2: RESUMEN_AVANCE
        // ============================================================
        $summary = $spreadsheet->createSheet();
        $summary->setTitle('RESUMEN_AVANCE');

        $totalUnits = $units->count();
        $expected = $inventory_batch->expected_quantity ?: $totalUnits;
        $pendingCount = $totalUnits - $testedCount;
        $progressPct = $totalUnits > 0 ? round(($testedCount / $totalUnits) * 100, 1) : 0.0;
        $modelDiffCount = $discrepancyMovements->where('movement_type', 'CORRECCION_MODELO_TESTEO')->count();
        $serialDiffCount = $discrepancyMovements->whereIn('movement_type', ['CORRECCION_SERIAL_TESTEO', 'CORRECCION_SERIAL'])->count();
        $branchClaimCount = $discrepancyMovements->where('movement_type', 'RECLAMO_TESTEO_SUCURSAL')->count();
        $receiverName = trim(($inventory_batch->receiver?->name ?? '').' '.($inventory_batch->receiver?->surname ?? '')) ?: '—';

        $summary->setCellValue('A1', "REPORTE DE AVANCE Y CONCILIACIÓN — LOTE {$inventory_batch->code}");
        $summary->mergeCells('A1:F1');
        $summary->getStyle('A1:F1')->applyFromArray([
            'font' => ['bold' => true, 'size' => 13, 'color' => ['rgb' => 'FFFFFF']],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '1F4E78']],
            'alignment' => ['vertical' => Alignment::VERTICAL_CENTER],
        ]);
        $summary->getRowDimension(1)->setRowHeight(28);

        $metaRows = [
            ['Código de Lote', $inventory_batch->code, 'Estado del Lote', $inventory_batch->status],
            ['Referencia / Manifiesto', $inventory_batch->supplier ?: 'Sin referencia', 'Almacén de Ingreso', $inventory_batch->branch?->name ?? '—'],
            ['Fecha de Recepción', $inventory_batch->received_at?->format('Y-m-d H:i') ?? '—', 'Recibido por', $receiverName],
            ['Esperados (Excel)', $expected, 'Unidades Registradas', $totalUnits],
            ['Equipos Testeados', $testedCount, 'Pendientes de Testeo', $pendingCount],
            ['Avance de Testeo (%)', $progressPct.'%', 'Aprobados Calidad', $approvedCount],
            ['Seriales Corregidos', $serialDiffCount, 'Modelos Corregidos', $modelDiffCount],
            ['Reclamos Sucursal', $branchClaimCount, 'Fecha de Exportación', now()->format('Y-m-d H:i')],
        ];

        $r = 3;
        foreach ($metaRows as $mr) {
            $summary->fromArray($mr, null, "A{$r}");
            $summary->getStyle("A{$r}")->getFont()->setBold(true);
            $summary->getStyle("C{$r}")->getFont()->setBold(true);
            $r++;
        }

        // Tabla: Desglose por Estado Actual
        $r += 1;
        $summary->fromArray(['ESTADO ACTUAL', 'CANTIDAD', '% DEL LOTE'], null, "A{$r}");
        $summary->getStyle("A{$r}:C{$r}")->applyFromArray([
            'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '2F5597']],
        ]);
        $r++;
        arsort($byStatus);
        foreach ($byStatus as $st => $cnt) {
            $pct = $totalUnits > 0 ? round(($cnt / $totalUnits) * 100, 1).'%' : '0%';
            $summary->fromArray([$st, $cnt, $pct], null, "A{$r}");
            $r++;
        }

        // Tabla: Productividad / Trabajo por Tester
        $r += 1;
        $summary->fromArray([
            'TESTER',
            'EQUIPOS TESTEADOS',
            'DISPONIBLES / OPERATIVOS',
            'TALLER / REPUESTO / FALLA',
            'APROBADOS CALIDAD',
            'TIEMPO PROM. (MIN)',
        ], null, "A{$r}");
        $summary->getStyle("A{$r}:F{$r}")->applyFromArray([
            'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '385723']],
        ]);
        $r++;
        uasort($byTester, fn ($a, $b) => $b['total'] <=> $a['total']);
        if (empty($byTester)) {
            $summary->setCellValue("A{$r}", 'Sin testeos registrados aún');
            $r++;
        } else {
            foreach ($byTester as $tName => $tStats) {
                $avgMin = $tStats['dur_count'] > 0
                    ? round(($tStats['dur_sum'] / $tStats['dur_count']) / 60, 1)
                    : '—';
                $summary->fromArray([
                    $tName,
                    $tStats['total'],
                    $tStats['disponibles'],
                    $tStats['taller_falla'],
                    $tStats['aprobados'],
                    $avgMin,
                ], null, "A{$r}");
                $r++;
            }
        }

        // Tabla: Condición CAT y Ubicación Actual
        $r += 1;
        $summary->fromArray(['CONDICIÓN (CAT)', 'CANTIDAD', '', 'UBICACIÓN ACTUAL', 'CANTIDAD'], null, "A{$r}");
        $summary->getStyle("A{$r}:B{$r}")->applyFromArray([
            'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '595959']],
        ]);
        $summary->getStyle("D{$r}:E{$r}")->applyFromArray([
            'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '595959']],
        ]);
        $r++;
        ksort($byGrade);
        arsort($byBranch);
        $gradeEntries = array_map(fn ($k, $v) => [$k, $v], array_keys($byGrade), $byGrade);
        $branchEntries = array_map(fn ($k, $v) => [$k, $v], array_keys($byBranch), $byBranch);
        $maxSideRows = max(count($gradeEntries), count($branchEntries));
        for ($i = 0; $i < $maxSideRows; $i++) {
            if (isset($gradeEntries[$i])) {
                $summary->fromArray($gradeEntries[$i], null, "A{$r}");
            }
            if (isset($branchEntries[$i])) {
                $summary->fromArray($branchEntries[$i], null, "D{$r}");
            }
            $r++;
        }

        foreach (['A' => 28, 'B' => 24, 'C' => 24, 'D' => 26, 'E' => 20, 'F' => 20] as $col => $width) {
            $summary->getColumnDimension($col)->setWidth($width);
        }

        // ============================================================
        // HOJA 3: DIFERENCIAS_MANIFIESTO
        // ============================================================
        $diffSheet = $spreadsheet->createSheet();
        $diffSheet->setTitle('DIFERENCIAS_MANIFIESTO');

        $diffHeaders = [
            'TIPO_DIFERENCIA',
            'SERIAL_ACTUAL',
            'SERIAL_ORIGINAL_EXCEL',
            'MODELO_ACTUAL',
            'DETALLE_DEL_CAMBIO',
            'RESPONSABLE_TESTER',
            'FECHA',
        ];
        $diffSheet->fromArray($diffHeaders, null, 'A1');
        $diffSheet->getStyle('A1:G1')->applyFromArray([
            'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF'], 'size' => 10],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'C00000']],
            'alignment' => ['vertical' => Alignment::VERTICAL_CENTER],
        ]);
        $diffSheet->getRowDimension(1)->setRowHeight(24);

        $dr = 2;
        foreach ($discrepancyMovements as $m) {
            $u = $unitMap->get($m->inventory_unit_id);
            $diffSheet->fromArray([
                $this->discrepancyTypeLabel($m->movement_type),
                $u?->serial ?? '',
                $u?->serial_alias ?? '',
                trim(($u?->product?->brand?->name ?? '').' '.($u?->product?->model_name ?? '')),
                $m->notes ?? '',
                trim(($m->user?->name ?? '').' '.($m->user?->surname ?? '')) ?: 'Sistema',
                $m->created_at?->format('Y-m-d H:i') ?? '',
            ], null, "A{$dr}");
            $dr++;
        }
        if ($dr === 2) {
            $diffSheet->setCellValue('A2', 'No se registraron diferencias respecto al manifiesto inicial.');
        }

        $diffSheet->freezePane('A2');
        foreach (['A' => 24, 'B' => 18, 'C' => 22, 'D' => 26, 'E' => 52, 'F' => 24, 'G' => 18] as $col => $width) {
            $diffSheet->getColumnDimension($col)->setWidth($width);
        }

        $spreadsheet->setActiveSheetIndex(0);

        $safeCode = preg_replace('/[^A-Za-z0-9_-]+/', '_', $inventory_batch->code) ?: 'lote';
        $filename = "lote_{$safeCode}_".now()->format('Y-m-d').'.xlsx';

        return response()->streamDownload(function () use ($spreadsheet) {
            $writer = new Xlsx($spreadsheet);
            $writer->save('php://output');
        }, $filename, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }

    /**
     * Separa la línea "Ref. Excel: ..." cargada inicialmente del resto de notas agregadas en testeo.
     *
     * @return array{0: string, 1: string}
     */
    private function splitExcelReferenceAndNotes(?string $details): array
    {
        if (! $details) {
            return ['', ''];
        }

        $lines = preg_split('/\r\n|\r|\n/', trim($details)) ?: [];
        $excelLines = [];
        $noteLines = [];

        foreach ($lines as $line) {
            if (stripos(ltrim($line), 'Ref. Excel:') === 0) {
                $excelLines[] = trim($line);
            } else {
                $noteLines[] = $line;
            }
        }

        return [
            implode(' | ', $excelLines),
            trim(implode("\n", $noteLines)),
        ];
    }

    private function discrepancyTypeLabel(string $movementType): string
    {
        return match ($movementType) {
            'CORRECCION_SERIAL_TESTEO' => 'Serial corregido en testeo',
            'CORRECCION_SERIAL' => 'Serial corregido (auditado)',
            'CORRECCION_MODELO_TESTEO' => 'Modelo corregido en testeo',
            'RECLAMO_TESTEO_SUCURSAL' => 'Reclamo desde sucursal',
            default => $movementType,
        };
    }

    /**
     * Estima el costo unitario sin castigar cargas parciales del mismo lote.
     */
    private function estimateUnitCost(InventoryBatch $batch, int $newSerials): ?float
    {
        if ($batch->total_cost === null) {
            return null;
        }

        $expected = max((int) $batch->expected_quantity, (int) $batch->received_quantity + $newSerials);

        return $expected > 0 ? round($batch->total_cost / $expected, 2) : null;
    }
}
