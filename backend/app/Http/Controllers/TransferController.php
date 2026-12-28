<?php

namespace App\Http\Controllers;

use App\Models\InventoryUnit;
use App\Models\Transfer;
use App\Models\TransferUnit;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class TransferController extends Controller
{
    /**
     * Estados desde los que una unidad puede trasladarse entre sucursales.
     * Incluye EN_TESTEO para despachar lotes recién llegados a sucursales con técnicos (ej. SCZ / CBBA)
     * preservando su estado EN_TESTEO al recibirse en destino.
     */
    private const AVAILABLE_STATUSES = ['DISPONIBLE', 'DISPONIBLE_CON_DETALLE', 'EN_TESTEO'];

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
            'carrier_name' => ['sometimes', 'nullable', 'string', 'max:120'],
            'tracking_number' => ['sometimes', 'nullable', 'string', 'max:100'],
            'packages_count' => ['sometimes', 'nullable', 'integer', 'min:1', 'max:999'],
            'shipping_notes' => ['sometimes', 'nullable', 'string', 'max:1000'],
            'dispatch_now' => ['sometimes', 'boolean'],
            'shipped_at' => ['sometimes', 'nullable', 'date_format:Y-m-d', 'before_or_equal:today'],
        ]);

        $unitIds = array_values(array_unique($data['unit_ids']));

        if (count($unitIds) !== count($data['unit_ids'])) {
            throw ValidationException::withMessages([
                'unit_ids' => 'Una misma unidad no puede repetirse en el mismo traspaso.',
            ]);
        }

        $dispatchNow = (bool) ($data['dispatch_now'] ?? true);

        return DB::transaction(function () use ($data, $unitIds, $dispatchNow) {
            $units = $this->availableUnitsForTransfer($unitIds, $data['from_branch_id']);
            $shippedAt = $dispatchNow ? $this->resolveTransferTimestamp($data['shipped_at'] ?? null) : null;

            $transfer = Transfer::create([
                'code' => strtoupper(trim($data['code'])),
                'from_branch_id' => $data['from_branch_id'],
                'to_branch_id' => $data['to_branch_id'],
                'created_by' => auth()->id(),
                'status' => $dispatchNow ? 'EN_TRANSITO' : 'BORRADOR',
                'shipped_at' => $shippedAt,
                'notes' => $data['notes'] ?? null,
                'carrier_name' => $data['carrier_name'] ?? null,
                'tracking_number' => $data['tracking_number'] ?? null,
                'packages_count' => $data['packages_count'] ?? null,
                'shipping_notes' => $data['shipping_notes'] ?? null,
            ]);

            foreach ($units as $unit) {
                TransferUnit::create([
                    'transfer_id' => $transfer->id,
                    'inventory_unit_id' => $unit->id,
                    'previous_status' => $unit->status,
                    'status' => $dispatchNow ? 'EN_TRANSITO' : 'BORRADOR',
                ]);

                if ($dispatchNow) {
                    $prevStatus = $unit->status;
                    $unit->update(['status' => 'EN_TRANSITO']);

                    app(\App\Services\StockMovementService::class)->recordMovement(
                        unit: $unit,
                        movementType: 'TRASPASO_DESPACHO',
                        toStatus: 'EN_TRANSITO',
                        fromStatus: $prevStatus,
                        fromBranchId: $data['from_branch_id'],
                        toBranchId: $data['to_branch_id'],
                        userId: auth()->id(),
                        reference: $transfer,
                        notes: "Despachado en traspaso {$transfer->code}"
                            . ($shippedAt && $shippedAt->toDateString() !== now()->toDateString() ? " [Fecha real: {$shippedAt->toDateString()}]" : '')
                    );
                }
            }

            $transfer->load(['fromBranch', 'toBranch', 'creator', 'items.inventoryUnit.product']);

            return response()->json([
                'message' => 'Traspaso registrado exitosamente' . ($dispatchNow ? ' y despachado en transito.' : '.'),
                'data' => $transfer,
            ], 201);
        });
    }

    /**
     * Actualizar datos de transporte / guía de despacho (Vania / Isabel).
     */
    public function updateShipping(Request $request, Transfer $transfer): JsonResponse
    {
        $data = $request->validate([
            'carrier_name' => ['sometimes', 'nullable', 'string', 'max:120'],
            'tracking_number' => ['sometimes', 'nullable', 'string', 'max:100'],
            'packages_count' => ['sometimes', 'nullable', 'integer', 'min:1', 'max:999'],
            'shipping_notes' => ['sometimes', 'nullable', 'string', 'max:1000'],
        ]);

        $transfer->update($data);

        return response()->json([
            'message' => 'Datos de envío y guía actualizados correctamente.',
            'data' => $transfer->fresh(['fromBranch', 'toBranch', 'creator', 'receiver', 'items.inventoryUnit.product.brand']),
        ]);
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
    public function ship(Request $request, Transfer $transfer): JsonResponse
    {
        if ($transfer->status !== 'BORRADOR') {
            throw ValidationException::withMessages([
                'status' => 'El traspaso no esta en estado borrador.',
            ]);
        }

        $data = $request->validate([
            'shipped_at' => ['sometimes', 'nullable', 'date_format:Y-m-d', 'before_or_equal:today'],
        ]);

        $shippedAt = $this->resolveTransferTimestamp($data['shipped_at'] ?? null);

        DB::transaction(function () use ($transfer, $shippedAt) {
            $unitIds = $transfer->items()->pluck('inventory_unit_id')->all();
            $units = $this->availableUnitsForTransfer($unitIds, $transfer->from_branch_id);

            $transfer->update([
                'status' => 'EN_TRANSITO',
                'shipped_at' => $shippedAt,
            ]);

            $transfer->items()->update(['status' => 'EN_TRANSITO']);
            foreach ($units as $unit) {
                $prevStatus = $unit->status;
                $unit->update(['status' => 'EN_TRANSITO']);

                app(\App\Services\StockMovementService::class)->recordMovement(
                    unit: $unit,
                    movementType: 'TRASPASO_DESPACHO',
                    toStatus: 'EN_TRANSITO',
                    fromStatus: $prevStatus,
                    fromBranchId: $transfer->from_branch_id,
                    toBranchId: $transfer->to_branch_id,
                    userId: auth()->id(),
                    reference: $transfer,
                    notes: "Despachado en traspaso {$transfer->code}"
                        . ($shippedAt->toDateString() !== now()->toDateString() ? " [Fecha real: {$shippedAt->toDateString()}]" : '')
                );
            }
        });

        return response()->json([
            'message' => 'Traspaso despachado exitosamente. Unidades en transito.',
            'data' => $transfer->fresh(['fromBranch', 'toBranch', 'items.inventoryUnit']),
        ]);
    }

    /**
     * Confirmar recepcion fisica en destino (tienda / almacen).
     */
    public function receive(Request $request, Transfer $transfer): JsonResponse
    {
        if ($transfer->status !== 'EN_TRANSITO') {
            throw ValidationException::withMessages([
                'status' => 'Solo se pueden recibir traspasos en transito.',
            ]);
        }

        $data = $request->validate([
            'received_at' => ['sometimes', 'nullable', 'date_format:Y-m-d', 'before_or_equal:today'],
        ]);

        if (! empty($data['received_at']) && $transfer->shipped_at && $data['received_at'] < $transfer->shipped_at->toDateString()) {
            throw ValidationException::withMessages([
                'received_at' => 'La fecha de recepción no puede ser anterior a la fecha de despacho.',
            ]);
        }

        $receivedAt = $this->resolveTransferTimestamp($data['received_at'] ?? null);
        if ($transfer->shipped_at && $receivedAt->lt($transfer->shipped_at)) {
            $receivedAt = $transfer->shipped_at->copy();
        }

        DB::transaction(function () use ($transfer, $receivedAt) {
            $transfer->update([
                'status' => 'RECIBIDO',
                'received_by' => auth()->id(),
                'received_at' => $receivedAt,
            ]);

            $transfer->items()->with('inventoryUnit')->get()->each(function (TransferUnit $item) use ($transfer, $receivedAt) {
                $transfer->items()->whereKey($item->id)->update(['status' => 'RECIBIDO']);

                if (! $item->inventoryUnit) {
                    return;
                }

                $newStatus = $this->restorableStatus($item->previous_status);
                $item->inventoryUnit->update([
                    'branch_id' => $transfer->to_branch_id,
                    'status' => $newStatus,
                ]);

                app(\App\Services\StockMovementService::class)->recordMovement(
                    unit: $item->inventoryUnit,
                    movementType: 'TRASPASO_RECEPCION',
                    toStatus: $newStatus,
                    fromStatus: 'EN_TRANSITO',
                    fromBranchId: $transfer->from_branch_id,
                    toBranchId: $transfer->to_branch_id,
                    userId: auth()->id(),
                    reference: $transfer,
                    notes: "Recibido en destino traspaso {$transfer->code}"
                        . ($receivedAt->toDateString() !== now()->toDateString() ? " [Fecha real: {$receivedAt->toDateString()}]" : '')
                );
            });
        });

        return response()->json([
            'message' => 'Traspaso recibido y unidades ingresadas a inventario destino.',
            'data' => $transfer->fresh(['fromBranch', 'toBranch', 'receiver', 'items.inventoryUnit']),
        ]);
    }

    private function resolveTransferTimestamp(?string $date): Carbon
    {
        $today = now()->toDateString();
        if (empty($date) || $date === $today) {
            return now();
        }

        return Carbon::createFromFormat('Y-m-d', $date)->setTime(12, 0, 0);
    }

    /**
     * Cancelar traspaso (restaura las unidades a su estado y sucursal de origen).
     */
    public function cancel(Transfer $transfer): JsonResponse
    {
        if ($transfer->status === 'RECIBIDO') {
            throw ValidationException::withMessages([
                'status' => 'No se puede cancelar un traspaso ya recibido.',
            ]);
        }

        if ($transfer->status === 'CANCELADO') {
            throw ValidationException::withMessages([
                'status' => 'Este traspaso ya se encuentra cancelado.',
            ]);
        }

        DB::transaction(function () use ($transfer) {
            $wasShipped = $transfer->status === 'EN_TRANSITO';

            $transfer->update(['status' => 'CANCELADO']);

            $transfer->items()->with('inventoryUnit')->get()->each(function (TransferUnit $item) use ($transfer, $wasShipped) {
                $transfer->items()->whereKey($item->id)->update(['status' => 'CANCELADO']);

                if (! $wasShipped || ! $item->inventoryUnit) {
                    return;
                }

                $restoredStatus = $this->restorableStatus($item->previous_status);
                $item->inventoryUnit->update([
                    'branch_id' => $transfer->from_branch_id,
                    'status' => $restoredStatus,
                ]);

                app(\App\Services\StockMovementService::class)->recordMovement(
                    unit: $item->inventoryUnit,
                    movementType: 'TRASPASO_CANCELADO',
                    toStatus: $restoredStatus,
                    fromStatus: 'EN_TRANSITO',
                    fromBranchId: $transfer->from_branch_id,
                    toBranchId: $transfer->from_branch_id,
                    userId: auth()->id(),
                    reference: $transfer,
                    notes: "Traspaso cancelado {$transfer->code}"
                );
            });
        });

        return response()->json([
            'message' => 'Traspaso cancelado y unidades restauradas.',
            'data' => $transfer->fresh(),
        ]);
    }

    /**
     * Obtiene y valida que las unidades existan, pertenezcan al origen y esten disponibles.
     */
    private function availableUnitsForTransfer(array $unitIds, int $fromBranchId)
    {
        $units = InventoryUnit::whereIn('id', $unitIds)->get();

        if ($units->count() !== count($unitIds)) {
            throw ValidationException::withMessages([
                'unit_ids' => 'Una o mas unidades no existen.',
            ]);
        }

        foreach ($units as $unit) {
            if ($unit->branch_id !== $fromBranchId) {
                throw ValidationException::withMessages([
                    'unit_ids' => "La unidad {$unit->serial} no pertenece al almacen origen seleccionado.",
                ]);
            }

            if (! in_array($unit->status, self::AVAILABLE_STATUSES, true)) {
                throw ValidationException::withMessages([
                    'unit_ids' => "La unidad {$unit->serial} no esta disponible para traspaso (estado actual: {$unit->status}).",
                ]);
            }
        }

        return $units;
    }

    /**
     * Devuelve el estado previo solo si es un estado operativo valido.
     */
    private function restorableStatus(?string $previousStatus): string
    {
        return $previousStatus && in_array($previousStatus, self::AVAILABLE_STATUSES, true)
            ? $previousStatus
            : 'DISPONIBLE';
    }
}
