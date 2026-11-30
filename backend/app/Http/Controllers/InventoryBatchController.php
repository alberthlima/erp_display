<?php

namespace App\Http\Controllers;

use App\Models\InventoryBatch;
use App\Models\InventoryUnit;
use App\Models\Product;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class InventoryBatchController extends Controller
{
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

        $batches = InventoryBatch::query()
            ->with(['branch', 'receiver'])
            ->withCount('units')
            ->when(! empty($filters['search']), function ($query) use ($filters) {
                $search = trim($filters['search']);
                $query->where(function ($q) use ($search) {
                    $q->where('code', 'ilike', "%{$search}%")
                      ->orWhere('supplier', 'ilike', "%{$search}%")
                      ->orWhere('notes', 'ilike', "%{$search}%");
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
            'units.product.brand',
            'units.variant',
        ]);

        return response()->json([
            'data' => $inventory_batch,
        ]);
    }

    /**
     * Actualizar datos del lote.
     */
    public function update(Request $request, InventoryBatch $inventory_batch): JsonResponse
    {
        $data = $request->validate([
            'code' => ['sometimes', 'string', 'max:50', 'unique:inventory_batches,code,' . $inventory_batch->id],
            'supplier' => ['sometimes', 'nullable', 'string', 'max:150'],
            'branch_id' => ['sometimes', 'integer', 'exists:branches,id'],
            'expected_quantity' => ['sometimes', 'integer', 'min:0'],
            'received_quantity' => ['sometimes', 'integer', 'min:0'],
            'total_cost' => ['sometimes', 'nullable', 'numeric', 'min:0'],
            'status' => ['sometimes', 'string', 'in:BORRADOR,RECIBIDO,EN_TESTEO,FINALIZADO'],
            'notes' => ['sometimes', 'nullable', 'string'],
        ]);

        if (! empty($data['code'])) {
            $data['code'] = strtoupper(trim($data['code']));
        }

        $inventory_batch->update($data);
        $inventory_batch->load(['branch', 'receiver']);

        return response()->json([
            'message' => 'Lote actualizado correctamente',
            'data' => $inventory_batch,
        ]);
    }

    /**
     * Eliminar lote (soft delete).
     */
    public function destroy(InventoryBatch $inventory_batch): JsonResponse
    {
        if ($inventory_batch->units()->count() > 0) {
            return response()->json([
                'message' => 'No se puede eliminar un lote que ya contiene unidades físicas registradas.',
            ], 422);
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

            // Actualizar cantidad contada del lote
            if ($created > 0) {
                $inventory_batch->increment('received_quantity', $created);
            }

            if ($inventory_batch->status === 'BORRADOR') {
                $inventory_batch->update(['status' => 'RECIBIDO']);
            }
        });

        return response()->json([
            'message' => "Se registraron {$created} unidades en el lote.",
            'created' => $created,
            'skipped' => $skipped,
        ]);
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
