<?php

namespace App\Http\Controllers;

use App\Models\InventoryExit;
use App\Models\InventoryUnit;
use App\Models\Sale;
use App\Models\SaleReturn;
use App\Models\SaleReturnItem;
use App\Services\StockMovementService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class SaleReturnController extends Controller
{
    private const REENTRY_STATUSES = [
        'EN_TESTEO',
        'DISPONIBLE',
        'DISPONIBLE_CON_DETALLE',
        'EN_REPARACION',
        'FALLA_SISTEMA',
    ];

    private const REFUND_METHODS = [
        'EFECTIVO',
        'QR',
        'TRANSFERENCIA',
        'NOTA_CREDITO',
        'SIN_REEMBOLSO',
    ];

    private const MULTI_BRANCH_ROLES = ['Super-Admin', 'Gerencia General', 'Jefe de Inventario'];

    private function restrictedBranchId(): ?int
    {
        $user = auth()->user();
        if (! $user) {
            return null;
        }

        if ($user->hasAnyRole(self::MULTI_BRANCH_ROLES)) {
            return null;
        }

        return $user->branch_id ? (int) $user->branch_id : null;
    }

    /**
     * Buscar ventas originales (POS o Salidas Físicas tipo VENTA) por serial, código o cliente.
     */
    public function lookup(Request $request): JsonResponse
    {
        $data = $request->validate([
            'q' => ['required', 'string', 'min:2', 'max:120'],
        ]);

        $term = trim($data['q']);
        $restrictedBranchId = $this->restrictedBranchId();

        $sales = Sale::query()
            ->with([
                'branch',
                'items.inventoryUnit.product.brand',
                'items.inventoryUnit.variant',
            ])
            ->whereIn('status', ['COMPLETADO', 'DEVOLUCION_PARCIAL'])
            ->when($restrictedBranchId !== null, fn ($q) => $q->where('branch_id', $restrictedBranchId))
            ->where(function ($q) use ($term) {
                $q->where('code', 'ilike', "%{$term}%")
                    ->orWhere('customer_name', 'ilike', "%{$term}%")
                    ->orWhere('customer_document', 'ilike', "%{$term}%")
                    ->orWhereHas('items.inventoryUnit', function ($uq) use ($term) {
                        $uq->where('serial', 'ilike', "%{$term}%")
                            ->orWhere('serial_alias', 'ilike', "%{$term}%");
                    });
            })
            ->latest('id')
            ->take(10)
            ->get();

        $exits = InventoryExit::query()
            ->with([
                'branch',
                'items.inventoryUnit.product.brand',
                'items.inventoryUnit.variant',
            ])
            ->where('type', 'VENTA')
            ->whereIn('status', ['COMPLETADO', 'DEVOLUCION_PARCIAL'])
            ->when($restrictedBranchId !== null, fn ($q) => $q->where('branch_id', $restrictedBranchId))
            ->where(function ($q) use ($term) {
                $q->where('code', 'ilike', "%{$term}%")
                    ->orWhere('client_name', 'ilike', "%{$term}%")
                    ->orWhere('client_document', 'ilike', "%{$term}%")
                    ->orWhereHas('items.inventoryUnit', function ($uq) use ($term) {
                        $uq->where('serial', 'ilike', "%{$term}%")
                            ->orWhere('serial_alias', 'ilike', "%{$term}%");
                    });
            })
            ->latest('id')
            ->take(10)
            ->get();

        $saleItemIds = SaleReturnItem::whereIn(
            'sale_item_id',
            $sales->flatMap(fn (Sale $s) => $s->items->pluck('id'))->all()
        )->pluck('sale_item_id')->all();

        $exitItemIds = SaleReturnItem::whereIn(
            'inventory_exit_unit_id',
            $exits->flatMap(fn (InventoryExit $e) => $e->items->pluck('id'))->all()
        )->pluck('inventory_exit_unit_id')->all();

        $results = collect();

        foreach ($sales as $sale) {
            $items = $sale->items->map(function ($item) use ($saleItemIds) {
                $unit = $item->inventoryUnit;
                $alreadyReturned = in_array($item->id, $saleItemIds, true);
                $eligible = $unit && $unit->status === 'VENDIDO' && ! $alreadyReturned;

                return [
                    'source_item_id' => $item->id,
                    'inventory_unit_id' => $unit?->id,
                    'serial' => $unit?->serial,
                    'serial_alias' => $unit?->serial_alias,
                    'model_name' => $unit?->product?->model_name,
                    'brand_name' => $unit?->product?->brand?->name,
                    'condition_grade' => $unit?->condition_grade,
                    'current_status' => $unit?->status,
                    'sale_price' => (float) ($item->sale_price ?? 0),
                    'already_returned' => $alreadyReturned,
                    'eligible' => $eligible,
                ];
            })->values();

            $results->push([
                'source_type' => 'SALE',
                'source_id' => $sale->id,
                'code' => $sale->code,
                'sale_date' => $sale->sale_date?->format('Y-m-d') ?? $sale->created_at?->toDateString(),
                'branch_id' => $sale->branch_id,
                'branch_name' => $sale->branch?->name,
                'currency' => strtoupper((string) ($sale->currency ?: 'BOB')),
                'customer_name' => $sale->customer_name,
                'customer_document' => $sale->customer_document,
                'customer_phone' => $sale->customer_phone,
                'total' => (float) $sale->total,
                'status' => $sale->status,
                'items' => $items,
                'eligible_count' => $items->where('eligible', true)->count(),
                'sort_key' => ($sale->sale_date?->format('Y-m-d') ?? $sale->created_at?->toDateString()) . '-' . str_pad((string) $sale->id, 8, '0', STR_PAD_LEFT),
            ]);
        }

        foreach ($exits as $exit) {
            $currency = strtoupper((string) ($exit->branch?->currency ?: 'BOB'));
            $items = $exit->items->map(function ($item) use ($exitItemIds) {
                $unit = $item->inventoryUnit;
                $alreadyReturned = in_array($item->id, $exitItemIds, true);
                $eligible = $unit && $unit->status === 'VENDIDO' && ! $alreadyReturned;

                return [
                    'source_item_id' => $item->id,
                    'inventory_unit_id' => $unit?->id,
                    'serial' => $unit?->serial,
                    'serial_alias' => $unit?->serial_alias,
                    'model_name' => $unit?->product?->model_name,
                    'brand_name' => $unit?->product?->brand?->name,
                    'condition_grade' => $unit?->condition_grade,
                    'current_status' => $unit?->status,
                    'sale_price' => (float) ($item->sale_price ?? 0),
                    'already_returned' => $alreadyReturned,
                    'eligible' => $eligible,
                ];
            })->values();

            $results->push([
                'source_type' => 'EXIT',
                'source_id' => $exit->id,
                'code' => $exit->code,
                'sale_date' => $exit->exit_date?->format('Y-m-d') ?? $exit->created_at?->toDateString(),
                'branch_id' => $exit->branch_id,
                'branch_name' => $exit->branch?->name,
                'currency' => $currency,
                'customer_name' => $exit->client_name,
                'customer_document' => $exit->client_document,
                'customer_phone' => $exit->client_phone,
                'total' => (float) $exit->total_amount,
                'status' => $exit->status,
                'items' => $items,
                'eligible_count' => $items->where('eligible', true)->count(),
                'sort_key' => ($exit->exit_date?->format('Y-m-d') ?? $exit->created_at?->toDateString()) . '-' . str_pad((string) $exit->id, 8, '0', STR_PAD_LEFT),
            ]);
        }

        $sorted = $results
            ->sortByDesc('sort_key')
            ->take(15)
            ->map(function (array $row) {
                unset($row['sort_key']);
                return $row;
            })
            ->values();

        return response()->json([
            'data' => $sorted,
        ]);
    }

    /**
     * Resumen diario y mensual de devoluciones.
     */
    public function stats(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'branch_id' => ['sometimes', 'nullable', 'integer', 'exists:branches,id'],
            'date' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
        ]);

        $branchId = $this->restrictedBranchId() ?? ($filters['branch_id'] ?? null);
        $targetDate = $filters['date'] ?? now()->toDateString();
        $monthStart = Carbon::createFromFormat('Y-m-d', $targetDate)->startOfMonth()->toDateString();

        $baseQuery = SaleReturn::query()
            ->where('status', 'COMPLETADO')
            ->when(! empty($branchId), fn ($q) => $q->where('branch_id', $branchId));

        $todayReturns = (clone $baseQuery)
            ->where('return_date', $targetDate)
            ->get(['id', 'currency', 'refund_amount', 'refund_method']);
        $todayUnits = SaleReturnItem::whereIn('sale_return_id', $todayReturns->pluck('id'))->count();

        $monthReturns = (clone $baseQuery)
            ->where('return_date', '>=', $monthStart)
            ->get(['id', 'currency', 'refund_amount']);

        $byMethod = [];
        foreach (self::REFUND_METHODS as $m) {
            $byMethod[$m] = [
                'bob' => round((float) $todayReturns->where('refund_method', $m)->where('currency', 'BOB')->sum('refund_amount'), 2),
                'pen' => round((float) $todayReturns->where('refund_method', $m)->where('currency', 'PEN')->sum('refund_amount'), 2),
            ];
        }

        return response()->json([
            'data' => [
                'date' => $targetDate,
                'today_count' => $todayReturns->count(),
                'today_units' => $todayUnits,
                'today_refund_bob' => round((float) $todayReturns->where('currency', 'BOB')->sum('refund_amount'), 2),
                'today_refund_pen' => round((float) $todayReturns->where('currency', 'PEN')->sum('refund_amount'), 2),
                'today_by_method' => $byMethod,
                'month_count' => $monthReturns->count(),
                'month_refund_bob' => round((float) $monthReturns->where('currency', 'BOB')->sum('refund_amount'), 2),
                'month_refund_pen' => round((float) $monthReturns->where('currency', 'PEN')->sum('refund_amount'), 2),
            ],
        ]);
    }

    /**
     * Listado paginado de devoluciones.
     */
    public function index(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'search' => ['sometimes', 'nullable', 'string', 'max:255'],
            'branch_id' => ['sometimes', 'nullable', 'integer', 'exists:branches,id'],
            'refund_method' => ['sometimes', 'nullable', 'string', 'in:' . implode(',', self::REFUND_METHODS)],
            'date_from' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'date_to' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ]);

        $branchId = $this->restrictedBranchId() ?? ($filters['branch_id'] ?? null);

        $returns = SaleReturn::query()
            ->with([
                'branch',
                'user:id,name,surname,email',
                'sale:id,code,sale_date',
                'inventoryExit:id,code,exit_date',
                'items.inventoryUnit.product.brand',
                'items.returnBranch',
            ])
            ->withCount('items')
            ->when(! empty($filters['search']), function ($q) use ($filters) {
                $term = trim($filters['search']);
                $q->where(function ($sq) use ($term) {
                    $sq->where('code', 'ilike', "%{$term}%")
                        ->orWhere('customer_name', 'ilike', "%{$term}%")
                        ->orWhere('customer_document', 'ilike', "%{$term}%")
                        ->orWhere('reason', 'ilike', "%{$term}%")
                        ->orWhereHas('sale', fn ($s) => $s->where('code', 'ilike', "%{$term}%"))
                        ->orWhereHas('inventoryExit', fn ($e) => $e->where('code', 'ilike', "%{$term}%"))
                        ->orWhereHas('items.inventoryUnit', fn ($u) => $u->where('serial', 'ilike', "%{$term}%")->orWhere('serial_alias', 'ilike', "%{$term}%"));
                });
            })
            ->when(! empty($branchId), fn ($q) => $q->where('branch_id', $branchId))
            ->when(! empty($filters['refund_method']), fn ($q) => $q->where('refund_method', $filters['refund_method']))
            ->when(! empty($filters['date_from']), fn ($q) => $q->where('return_date', '>=', $filters['date_from']))
            ->when(! empty($filters['date_to']), fn ($q) => $q->where('return_date', '<=', $filters['date_to']))
            ->latest('id')
            ->paginate($filters['per_page'] ?? 20);

        return response()->json([
            'data' => $returns,
        ]);
    }

    /**
     * Ver comprobante detallado de una devolución.
     */
    public function show(SaleReturn $sale_return): JsonResponse
    {
        $restrictedBranchId = $this->restrictedBranchId();
        if ($restrictedBranchId !== null && (int) $sale_return->branch_id !== $restrictedBranchId) {
            abort(403, 'No tienes permiso para ver devoluciones de otra sucursal.');
        }

        $sale_return->load([
            'branch',
            'user:id,name,surname,email',
            'sale:id,code,sale_date,total,status',
            'inventoryExit:id,code,exit_date,total_amount,status',
            'items.inventoryUnit.product.brand',
            'items.inventoryUnit.variant',
            'items.returnBranch',
        ]);

        return response()->json([
            'data' => $sale_return,
        ]);
    }

    /**
     * Registrar devolución económica + reingreso físico de uno o más equipos.
     */
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'source_type' => ['required', 'string', 'in:SALE,EXIT'],
            'sale_id' => ['required_if:source_type,SALE', 'nullable', 'integer', 'exists:sales,id'],
            'inventory_exit_id' => ['required_if:source_type,EXIT', 'nullable', 'integer', 'exists:inventory_exits,id'],
            'return_date' => ['sometimes', 'nullable', 'date_format:Y-m-d', 'before_or_equal:today'],
            'refund_method' => ['required', 'string', 'in:' . implode(',', self::REFUND_METHODS)],
            'refund_reference' => ['sometimes', 'nullable', 'string', 'max:120'],
            'reason' => ['required', 'string', 'max:255'],
            'notes' => ['sometimes', 'nullable', 'string', 'max:1000'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.inventory_unit_id' => ['required', 'integer', 'exists:inventory_units,id'],
            'items.*.refund_amount' => ['required', 'numeric', 'min:0'],
            'items.*.return_branch_id' => ['required', 'integer', 'exists:branches,id'],
            'items.*.reentry_status' => ['required', 'string', 'in:' . implode(',', self::REENTRY_STATUSES)],
            'items.*.notes' => ['sometimes', 'nullable', 'string', 'max:255'],
        ]);

        $unitIds = array_column($data['items'], 'inventory_unit_id');
        if (count($unitIds) !== count(array_unique($unitIds))) {
            throw ValidationException::withMessages([
                'items' => 'Un mismo equipo no puede repetirse en la misma devolución.',
            ]);
        }

        return DB::transaction(function () use ($data) {
            $isSale = $data['source_type'] === 'SALE';
            $source = $isSale
                ? Sale::with(['items', 'branch'])->lockForUpdate()->findOrFail($data['sale_id'])
                : InventoryExit::with(['items', 'branch'])->where('type', 'VENTA')->lockForUpdate()->findOrFail($data['inventory_exit_id']);

            if (in_array($source->status, ['ANULADO', 'DEVUELTO'], true)) {
                throw ValidationException::withMessages([
                    'source_type' => "La venta {$source->code} no admite devoluciones en estado {$source->status}.",
                ]);
            }

            $restrictedBranchId = $this->restrictedBranchId();
            if ($restrictedBranchId !== null && (int) $source->branch_id !== $restrictedBranchId) {
                throw ValidationException::withMessages([
                    'source_type' => 'Solo puedes registrar devoluciones de tu sucursal asignada.',
                ]);
            }

            $returnDate = $data['return_date'] ?? now()->toDateString();
            $year = Carbon::createFromFormat('Y-m-d', $returnDate)->format('Y');
            $nextNumber = (SaleReturn::withTrashed()->where('code', 'like', "DEV-{$year}-%")->count()) + 1;
            $code = sprintf('DEV-%s-%04d', $year, $nextNumber);
            while (SaleReturn::withTrashed()->where('code', $code)->exists()) {
                $nextNumber++;
                $code = sprintf('DEV-%s-%04d', $year, $nextNumber);
            }

            $currency = $isSale
                ? strtoupper((string) ($source->currency ?: 'BOB'))
                : strtoupper((string) ($source->branch?->currency ?: 'BOB'));

            $saleReturn = SaleReturn::create([
                'code' => $code,
                'source_type' => $data['source_type'],
                'sale_id' => $isSale ? $source->id : null,
                'inventory_exit_id' => $isSale ? null : $source->id,
                'branch_id' => $source->branch_id,
                'user_id' => auth()->id(),
                'return_date' => $returnDate,
                'currency' => $currency,
                'customer_name' => $isSale ? $source->customer_name : $source->client_name,
                'customer_document' => $isSale ? $source->customer_document : $source->client_document,
                'customer_phone' => $isSale ? $source->customer_phone : $source->client_phone,
                'refund_method' => $data['refund_method'],
                'refund_reference' => isset($data['refund_reference']) && trim((string) $data['refund_reference']) !== ''
                    ? trim((string) $data['refund_reference'])
                    : null,
                'refund_amount' => 0,
                'reason' => trim($data['reason']),
                'notes' => isset($data['notes']) && trim((string) $data['notes']) !== '' ? trim((string) $data['notes']) : null,
                'status' => 'COMPLETADO',
            ]);

            $sourceItemsByUnitId = $source->items->keyBy('inventory_unit_id');
            $totalRefund = 0.0;
            $movementService = app(StockMovementService::class);

            foreach ($data['items'] as $row) {
                $sourceItem = $sourceItemsByUnitId->get($row['inventory_unit_id']);
                if (! $sourceItem) {
                    throw ValidationException::withMessages([
                        'items' => "El equipo ID {$row['inventory_unit_id']} no pertenece a la venta {$source->code}.",
                    ]);
                }

                $unit = InventoryUnit::lockForUpdate()->findOrFail($row['inventory_unit_id']);

                if ($unit->status !== 'VENDIDO') {
                    throw ValidationException::withMessages([
                        'items' => "El equipo {$unit->serial} no se encuentra en estado VENDIDO (actual: {$unit->status}).",
                    ]);
                }

                $alreadyReturned = SaleReturnItem::query()
                    ->when($isSale, fn ($q) => $q->where('sale_item_id', $sourceItem->id))
                    ->when(! $isSale, fn ($q) => $q->where('inventory_exit_unit_id', $sourceItem->id))
                    ->exists();

                if ($alreadyReturned) {
                    throw ValidationException::withMessages([
                        'items' => "El equipo {$unit->serial} ya fue devuelto anteriormente.",
                    ]);
                }

                $originalPrice = (float) ($sourceItem->sale_price ?? 0);
                $refundAmount = $data['refund_method'] === 'SIN_REEMBOLSO'
                    ? 0.0
                    : round((float) $row['refund_amount'], 2);
                $returnBranchId = (int) $row['return_branch_id'];
                $reentryStatus = $row['reentry_status'];

                SaleReturnItem::create([
                    'sale_return_id' => $saleReturn->id,
                    'inventory_unit_id' => $unit->id,
                    'sale_item_id' => $isSale ? $sourceItem->id : null,
                    'inventory_exit_unit_id' => $isSale ? null : $sourceItem->id,
                    'original_sale_price' => $originalPrice,
                    'refund_amount' => $refundAmount,
                    'return_branch_id' => $returnBranchId,
                    'reentry_status' => $reentryStatus,
                    'notes' => isset($row['notes']) && trim((string) $row['notes']) !== '' ? trim((string) $row['notes']) : null,
                ]);

                $totalRefund += $refundAmount;

                $unit->update([
                    'branch_id' => $returnBranchId,
                    'status' => $reentryStatus,
                    'is_approved' => in_array($reentryStatus, ['DISPONIBLE', 'DISPONIBLE_CON_DETALLE'], true),
                ]);

                $sym = $currency === 'PEN' ? 'S/' : 'Bs.';
                $movementService->recordMovement(
                    unit: $unit,
                    movementType: 'DEVOLUCION_VENTA',
                    toStatus: $reentryStatus,
                    fromStatus: 'VENDIDO',
                    fromBranchId: $source->branch_id,
                    toBranchId: $returnBranchId,
                    userId: auth()->id(),
                    reference: $saleReturn,
                    notes: "Devolución {$saleReturn->code} de {$source->code} — Reembolso: {$sym} {$refundAmount} ({$saleReturn->refund_method}) — Motivo: {$saleReturn->reason}"
                        . ($returnDate !== now()->toDateString() ? " [Fecha real: {$returnDate}]" : '')
                );
            }

            $saleReturn->update(['refund_amount' => round($totalRefund, 2)]);

            // Actualizar estado de la venta / salida original
            $totalSourceItems = $source->items->count();
            $returnedCount = $isSale
                ? SaleReturnItem::whereIn('sale_item_id', $source->items->pluck('id')->all())->count()
                : SaleReturnItem::whereIn('inventory_exit_unit_id', $source->items->pluck('id')->all())->count();

            $source->update([
                'status' => $returnedCount >= $totalSourceItems ? 'DEVUELTO' : 'DEVOLUCION_PARCIAL',
            ]);

            $saleReturn->load([
                'branch',
                'user:id,name,surname,email',
                'sale:id,code,sale_date,total,status',
                'inventoryExit:id,code,exit_date,total_amount,status',
                'items.inventoryUnit.product.brand',
                'items.inventoryUnit.variant',
                'items.returnBranch',
            ]);

            return response()->json([
                'message' => "Devolución {$saleReturn->code} registrada y equipo(s) reingresados correctamente.",
                'data' => $saleReturn,
            ], 201);
        });
    }
}
