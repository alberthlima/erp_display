<?php

namespace App\Http\Controllers;

use App\Models\InventoryExit;
use App\Models\InventoryExitUnit;
use App\Models\InventoryUnit;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class InventoryExitController extends Controller
{
    /**
     * Listado de salidas físicas (Ventas, Bajas, Donantes, Garantías, Uso Interno).
     */
    public function index(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'search' => ['sometimes', 'nullable', 'string', 'max:255'],
            'branch_id' => ['sometimes', 'nullable', 'integer', 'exists:branches,id'],
            'type' => ['sometimes', 'nullable', 'string', 'in:VENTA,BAJA_TECNICA,USO_DONANTE,CAMBIO_GARANTIA,USO_INTERNO'],
            'status' => ['sometimes', 'nullable', 'string', 'in:COMPLETADO,ANULADO'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ]);

        $exits = InventoryExit::query()
            ->with(['branch', 'user'])
            ->withCount('items')
            ->when(! empty($filters['search']), function ($query) use ($filters) {
                $search = trim($filters['search']);
                $query->where(function ($q) use ($search) {
                    $q->where('code', 'ilike', "%{$search}%")
                      ->orWhere('client_name', 'ilike', "%{$search}%")
                      ->orWhere('client_document', 'ilike', "%{$search}%")
                      ->orWhere('notes', 'ilike', "%{$search}%");
                });
            })
            ->when(! empty($filters['branch_id']), fn ($q) => $q->where('branch_id', $filters['branch_id']))
            ->when(! empty($filters['type']), fn ($q) => $q->where('type', $filters['type']))
            ->when(! empty($filters['status']), fn ($q) => $q->where('status', $filters['status']))
            ->latest('id')
            ->paginate($filters['per_page'] ?? 25);

        return response()->json([
            'data' => $exits,
        ]);
    }

    /**
     * Registrar salida física.
     */
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'max:50', 'unique:inventory_exits,code'],
            'branch_id' => ['required', 'integer', 'exists:branches,id'],
            'type' => ['required', 'string', 'in:VENTA,BAJA_TECNICA,USO_DONANTE,CAMBIO_GARANTIA,USO_INTERNO'],
            'client_name' => ['sometimes', 'nullable', 'string', 'max:150'],
            'client_document' => ['sometimes', 'nullable', 'string', 'max:50'],
            'client_phone' => ['sometimes', 'nullable', 'string', 'max:50'],
            'notes' => ['sometimes', 'nullable', 'string'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.inventory_unit_id' => ['required', 'integer', 'exists:inventory_units,id'],
            'items.*.sale_price' => ['sometimes', 'nullable', 'numeric', 'min:0'],
            'items.*.warranty_months' => ['sometimes', 'nullable', 'integer', 'min:0'],
            'items.*.notes' => ['sometimes', 'nullable', 'string', 'max:255'],
        ]);

        return DB::transaction(function () use ($data) {
            $type = $data['type'];
            $totalAmount = 0;

            // Determinar nuevo estado de la unidad según el tipo de salida
            $unitNewStatus = match ($type) {
                'VENTA' => 'VENDIDO',
                'BAJA_TECNICA' => 'SIN_SOLUCION',
                'USO_DONANTE' => 'PARA_REPUESTO',
                'CAMBIO_GARANTIA' => 'USADO_POR_GARANTIA',
                'USO_INTERNO' => 'USO_INTERNO',
            };

            $exit = InventoryExit::create([
                'code' => strtoupper(trim($data['code'])),
                'branch_id' => $data['branch_id'],
                'user_id' => auth()->id(),
                'type' => $type,
                'client_name' => $data['client_name'] ?? null,
                'client_document' => $data['client_document'] ?? null,
                'client_phone' => $data['client_phone'] ?? null,
                'total_amount' => 0,
                'status' => 'COMPLETADO',
                'notes' => $data['notes'] ?? null,
            ]);

            foreach ($data['items'] as $item) {
                $unit = InventoryUnit::findOrFail($item['inventory_unit_id']);

                if ($unit->branch_id !== $data['branch_id']) {
                    throw new \InvalidArgumentException("La unidad serial {$unit->serial} no pertenece a la sucursal seleccionada.");
                }

                $salePrice = $item['sale_price'] ?? $unit->effectivePrice() ?? 0;
                $warrantyMonths = $item['warranty_months'] ?? $unit->warrantyMonths();

                InventoryExitUnit::create([
                    'exit_id' => $exit->id,
                    'inventory_unit_id' => $unit->id,
                    'sale_price' => $salePrice,
                    'warranty_months' => $warrantyMonths,
                    'notes' => $item['notes'] ?? null,
                ]);

                $totalAmount += $salePrice;

                // Actualizar estado de ciclo de vida de la unidad
                $unit->update([
                    'status' => $unitNewStatus,
                ]);
            }

            $exit->update(['total_amount' => $totalAmount]);
            $exit->load(['branch', 'user', 'items.inventoryUnit.product']);

            return response()->json([
                'message' => 'Salida física registrada exitosamente.',
                'data' => $exit,
            ], 201);
        });
    }

    /**
     * Ver ficha detallada de salida.
     */
    public function show(InventoryExit $inventory_exit): JsonResponse
    {
        $inventory_exit->load([
            'branch',
            'user',
            'items.inventoryUnit.product.brand',
            'items.inventoryUnit.variant',
        ]);

        return response()->json([
            'data' => $inventory_exit,
        ]);
    }

    /**
     * Anular salida física (revierte unidades a estado disponible).
     */
    public function cancel(InventoryExit $inventory_exit): JsonResponse
    {
        if ($inventory_exit->status === 'ANULADO') {
            return response()->json(['message' => 'Esta salida ya se encuentra anulada.'], 422);
        }

        DB::transaction(function () use ($inventory_exit) {
            $inventory_exit->update(['status' => 'ANULADO']);

            $unitIds = $inventory_exit->items()->pluck('inventory_unit_id');
            InventoryUnit::whereIn('id', $unitIds)->update([
                'status' => 'DISPONIBLE',
            ]);
        });

        return response()->json([
            'message' => 'Salida anulada correctamente y unidades reincorporadas a inventario.',
            'data' => $inventory_exit->fresh(),
        ]);
    }
}
