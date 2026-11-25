<?php

namespace App\Http\Controllers;

use App\Models\InventoryUnit;
use App\Models\Transfer;
use App\Models\TransferUnit;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class TransferController extends Controller
{
    /**
     * Listado de traspasos entre almacenes/tiendas.
     */
    public function index(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'search' => ['sometimes', 'nullable', 'string', 'max:255'],
            'from_branch_id' => ['sometimes', 'nullable', 'integer', 'exists:branches,id'],
            'to_branch_id' => ['sometimes', 'nullable', 'integer', 'exists:branches,id'],
            'status' => ['sometimes', 'nullable', 'string', 'in:BORRADOR,EN_TRANSITO,RECIBIDO,CANCELADO'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ]);

        $transfers = Transfer::query()
            ->with(['fromBranch', 'toBranch', 'creator', 'receiver'])
            ->withCount('items')
            ->when(! empty($filters['search']), function ($query) use ($filters) {
                $search = trim($filters['search']);
                $query->where(function ($q) use ($search) {
                    $q->where('code', 'ilike', "%{$search}%")
                      ->orWhere('notes', 'ilike', "%{$search}%");
                });
            })
            ->when(! empty($filters['from_branch_id']), fn ($q) => $q->where('from_branch_id', $filters['from_branch_id']))
            ->when(! empty($filters['to_branch_id']), fn ($q) => $q->where('to_branch_id', $filters['to_branch_id']))
            ->when(! empty($filters['status']), fn ($q) => $q->where('status', $filters['status']))
            ->latest('id')
            ->paginate($filters['per_page'] ?? 25);

        return response()->json([
            'data' => $transfers,
        ]);
    }

    /**
     * Crear traspaso y asociar unidades serializadas.
     */
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'max:50', 'unique:transfers,code'],
            'from_branch_id' => ['required', 'integer', 'exists:branches,id'],
            'to_branch_id' => ['required', 'integer', 'different:from_branch_id', 'exists:branches,id'],
            'unit_ids' => ['required', 'array', 'min:1'],
            'unit_ids.*' => ['required', 'integer', 'exists:inventory_units,id'],
            'notes' => ['sometimes', 'nullable', 'string'],
            'dispatch_now' => ['sometimes', 'boolean'],
        ]);

        $dispatchNow = (bool) ($data['dispatch_now'] ?? true);

        return DB::transaction(function () use ($data, $dispatchNow) {
            $transfer = Transfer::create([
                'code' => strtoupper(trim($data['code'])),
                'from_branch_id' => $data['from_branch_id'],
                'to_branch_id' => $data['to_branch_id'],
                'created_by' => auth()->id(),
                'status' => $dispatchNow ? 'EN_TRANSITO' : 'BORRADOR',
                'shipped_at' => $dispatchNow ? now() : null,
                'notes' => $data['notes'] ?? null,
            ]);

            foreach ($data['unit_ids'] as $unitId) {
                $unit = InventoryUnit::findOrFail($unitId);

                // Validar que la unidad pertenece al almacén origen
                if ($unit->branch_id !== $data['from_branch_id']) {
                    throw new \InvalidArgumentException("La unidad {$unit->serial} no pertenece al almacén origen seleccionado.");
                }

                TransferUnit::create([
                    'transfer_id' => $transfer->id,
                    'inventory_unit_id' => $unit->id,
                    'status' => 'EN_TRANSITO',
                ]);

                if ($dispatchNow) {
                    $unit->update(['status' => 'EN_TRANSITO']);
                }
            }

            $transfer->load(['fromBranch', 'toBranch', 'creator', 'items.inventoryUnit.product']);

            return response()->json([
                'message' => 'Traspaso registrado exitosamente' . ($dispatchNow ? ' y despachado en tránsito.' : '.'),
                'data' => $transfer,
            ], 201);
        });
    }

    /**
     * Ver ficha y lista de seriales del traspaso.
     */
    public function show(Transfer $transfer): JsonResponse
    {
        $transfer->load([
            'fromBranch',
            'toBranch',
            'creator',
            'receiver',
            'items.inventoryUnit.product.brand',
            'items.inventoryUnit.variant',
        ]);

        return response()->json([
            'data' => $transfer,
        ]);
    }

    /**
     * Despachar un traspaso en borrador.
     */
    public function ship(Transfer $transfer): JsonResponse
    {
        if ($transfer->status !== 'BORRADOR') {
            return response()->json(['message' => 'El traspaso no está en estado borrador.'], 422);
        }

        DB::transaction(function () use ($transfer) {
            $transfer->update([
                'status' => 'EN_TRANSITO',
                'shipped_at' => now(),
            ]);

            $unitIds = $transfer->items()->pluck('inventory_unit_id');
            InventoryUnit::whereIn('id', $unitIds)->update(['status' => 'EN_TRANSITO']);
        });

        return response()->json([
            'message' => 'Traspaso despachado exitosamente. Unidades en tránsito.',
            'data' => $transfer->fresh(['fromBranch', 'toBranch', 'items.inventoryUnit']),
        ]);
    }

    /**
     * Confirmar recepción física en destino (tienda / almacén).
     */
    public function receive(Transfer $transfer): JsonResponse
    {
        if ($transfer->status !== 'EN_TRANSITO') {
            return response()->json(['message' => 'Solo se pueden recibir traspasos en tránsito.'], 422);
        }

        DB::transaction(function () use ($transfer) {
            $transfer->update([
                'status' => 'RECIBIDO',
                'received_by' => auth()->id(),
                'received_at' => now(),
            ]);

            $transfer->items()->update(['status' => 'RECIBIDO']);

            // Mover las unidades al almacén destino y dejarlas listas / disponibles
            $unitIds = $transfer->items()->pluck('inventory_unit_id');
            InventoryUnit::whereIn('id', $unitIds)->update([
                'branch_id' => $transfer->to_branch_id,
                'status' => 'DISPONIBLE',
            ]);
        });

        return response()->json([
            'message' => 'Traspaso recibido y unidades ingresadas a inventario destino.',
            'data' => $transfer->fresh(['fromBranch', 'toBranch', 'receiver', 'items.inventoryUnit']),
        ]);
    }

    /**
     * Cancelar traspaso (restaura unidades al origen).
     */
    public function cancel(Transfer $transfer): JsonResponse
    {
        if ($transfer->status === 'RECIBIDO') {
            return response()->json(['message' => 'No se puede cancelar un traspaso ya recibido.'], 422);
        }

        DB::transaction(function () use ($transfer) {
            $transfer->update(['status' => 'CANCELADO']);

            $unitIds = $transfer->items()->pluck('inventory_unit_id');
            InventoryUnit::whereIn('id', $unitIds)->update([
                'branch_id' => $transfer->from_branch_id,
                'status' => 'DISPONIBLE',
            ]);
        });

        return response()->json([
            'message' => 'Traspaso cancelado y unidades restauradas.',
            'data' => $transfer->fresh(),
        ]);
    }
}
