<?php

namespace App\Http\Controllers;

use App\Models\InventoryBatch;
use App\Models\InventoryUnit;
use App\Models\Product;
use App\Services\BatchExcelImportService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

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
