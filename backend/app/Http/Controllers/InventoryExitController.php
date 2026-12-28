<?php

namespace App\Http\Controllers;

use App\Models\InventoryExit;
use App\Models\InventoryExitUnit;
use App\Models\InventoryUnit;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class InventoryExitController extends Controller
{
    /**
     * Estados desde los que una unidad puede egresar segun el tipo de salida.
     */
    private const AVAILABLE_STATUSES = ['DISPONIBLE', 'DISPONIBLE_CON_DETALLE'];

    /**
     * Estados terminales: la unidad ya salio del inventario operativo.
     */
    private const TERMINAL_STATUSES = ['EN_TRANSITO', 'VENDIDO', 'EN_GARANTIA', 'SIN_SOLUCION', 'USO_INTERNO', 'USADO_POR_GARANTIA'];

    /**
     * Listado de salidas fisicas (Ventas, Bajas, Donantes, Garantias, Uso Interno).
     */
    public function index(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'search' => ['sometimes', 'nullable', 'string', 'max:255'],
            'branch_id' => ['sometimes', 'nullable', 'integer', 'exists:branches,id'],
            'type' => ['sometimes', 'nullable', 'string', 'in:VENTA,BAJA_TECNICA,USO_DONANTE,CAMBIO_GARANTIA,USO_INTERNO'],
            'status' => ['sometimes', 'nullable', 'string', 'in:COMPLETADO,ANULADO,DEVOLUCION_PARCIAL,DEVUELTO'],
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
     * Registrar salida fisica.
     */
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'max:50', 'unique:inventory_exits,code'],
            'branch_id' => ['required', 'integer', 'exists:branches,id'],
            'type' => ['required', 'string', 'in:VENTA,BAJA_TECNICA,USO_DONANTE,CAMBIO_GARANTIA,USO_INTERNO'],
            'exit_date' => ['sometimes', 'nullable', 'date_format:Y-m-d', 'before_or_equal:today'],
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

        $unitIds = array_column($data['items'], 'inventory_unit_id');

        if (count($unitIds) !== count(array_unique($unitIds))) {
            throw ValidationException::withMessages([
                'items' => 'Una misma unidad no puede repetirse en la misma salida.',
            ]);
        }

        return DB::transaction(function () use ($data) {
            $type = $data['type'];
            $totalAmount = 0;

            $unitNewStatus = match ($type) {
                'VENTA' => 'VENDIDO',
                'BAJA_TECNICA' => 'SIN_SOLUCION',
                'USO_DONANTE' => 'PARA_REPUESTO',
                'CAMBIO_GARANTIA' => 'USADO_POR_GARANTIA',
                'USO_INTERNO' => 'USO_INTERNO',
            };

            $exitDate = $data['exit_date'] ?? now()->toDateString();

            $exit = InventoryExit::create([
                'code' => strtoupper(trim($data['code'])),
                'branch_id' => $data['branch_id'],
                'user_id' => auth()->id(),
                'type' => $type,
                'exit_date' => $exitDate,
                'client_name' => $data['client_name'] ?? null,
                'client_document' => $data['client_document'] ?? null,
                'client_phone' => $data['client_phone'] ?? null,
                'total_amount' => 0,
                'status' => 'COMPLETADO',
                'notes' => $data['notes'] ?? null,
            ]);

            foreach ($data['items'] as $item) {
                $unit = InventoryUnit::with('variant')->findOrFail($item['inventory_unit_id']);

                if ($unit->branch_id !== $data['branch_id']) {
                    throw ValidationException::withMessages([
                        'items' => "La unidad serial {$unit->serial} no pertenece a la sucursal seleccionada.",
                    ]);
                }

                $this->assertUnitCanExit($unit, $type);

                $previousStatus = $unit->status;
                $salePrice = $item['sale_price'] ?? $unit->effectivePrice() ?? 0;
                $warrantyMonths = $item['warranty_months'] ?? $unit->warrantyMonths();

                InventoryExitUnit::create([
                    'exit_id' => $exit->id,
                    'inventory_unit_id' => $unit->id,
                    'previous_status' => $previousStatus,
                    'sale_price' => $salePrice,
                    'warranty_months' => $warrantyMonths,
                    'notes' => $item['notes'] ?? null,
                ]);

                $totalAmount += $salePrice;

                $unit->update([
                    'status' => $unitNewStatus,
                ]);

                app(\App\Services\StockMovementService::class)->recordMovement(
                    unit: $unit,
                    movementType: $type,
                    toStatus: $unitNewStatus,
                    fromStatus: $previousStatus,
                    fromBranchId: $data['branch_id'],
                    toBranchId: $data['branch_id'],
                    userId: auth()->id(),
                    reference: $exit,
                    notes: "Salida {$type} ({$exit->code})"
                        . ($exit->client_name ? " - Cliente: {$exit->client_name}" : '')
                        . ($exitDate !== now()->toDateString() ? " [Fecha real: {$exitDate}]" : '')
                );
            }

            $exit->update(['total_amount' => $totalAmount]);
            $exit->load(['branch', 'user', 'items.inventoryUnit.product']);

            return response()->json([
                'message' => 'Salida fisica registrada exitosamente.',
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
     * Anular salida fisica (revierte cada unidad al estado que tenia antes).
     */
    public function cancel(InventoryExit $inventory_exit): JsonResponse
    {
        if ($inventory_exit->status === 'ANULADO') {
            throw ValidationException::withMessages([
                'status' => 'Esta salida ya se encuentra anulada.',
            ]);
        }

        DB::transaction(function () use ($inventory_exit) {
            $inventory_exit->update(['status' => 'ANULADO']);

            $inventory_exit->items()->with('inventoryUnit')->get()->each(function (InventoryExitUnit $item) use ($inventory_exit) {
                if (! $item->inventoryUnit) {
                    return;
                }

                $previousStatus = $item->inventoryUnit->status;
                $restoredStatus = $this->restorableStatus($item->previous_status);
                $item->inventoryUnit->update([
                    'status' => $restoredStatus,
                ]);

                app(\App\Services\StockMovementService::class)->recordMovement(
                    unit: $item->inventoryUnit,
                    movementType: 'SALIDA_ANULADA',
                    toStatus: $restoredStatus,
                    fromStatus: $previousStatus,
                    fromBranchId: $inventory_exit->branch_id,
                    toBranchId: $inventory_exit->branch_id,
                    userId: auth()->id(),
                    reference: $inventory_exit,
                    notes: "Salida anulada {$inventory_exit->code}"
                );
            });
        });

        return response()->json([
            'message' => 'Salida anulada correctamente y unidades reincorporadas a inventario.',
            'data' => $inventory_exit->fresh(),
        ]);
    }

    /**
     * Valida que la unidad pueda egresar segun el tipo de salida.
     */
    private function assertUnitCanExit(InventoryUnit $unit, string $type): void
    {
        if (in_array($type, ['VENTA', 'CAMBIO_GARANTIA'], true)) {
            if (! in_array($unit->status, self::AVAILABLE_STATUSES, true) || ! $unit->is_approved) {
                throw ValidationException::withMessages([
                    'items' => "La unidad serial {$unit->serial} no esta disponible y aprobada para entregarse al cliente.",
                ]);
            }

            return;
        }

        if (in_array($unit->status, self::TERMINAL_STATUSES, true)) {
            throw ValidationException::withMessages([
                'items' => "La unidad serial {$unit->serial} ya no se encuentra en inventario operativo.",
            ]);
        }
    }

    /**
     * Devuelve el estado previo solo si es un estado operativo valido.
     */
    private function restorableStatus(?string $previousStatus): string
    {
        return $previousStatus && in_array($previousStatus, [
            'DISPONIBLE',
            'DISPONIBLE_CON_DETALLE',
            'EN_REPARACION',
            'FALLA_SISTEMA',
            'EN_ESPERA_REPUESTO',
            'EN_TESTEO',
            'PARA_REPUESTO',
        ], true)
            ? $previousStatus
            : 'DISPONIBLE';
    }
}
