<?php

namespace App\Http\Controllers;

use App\Models\Branch;
use App\Models\InventoryUnit;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\SaleReturn;
use App\Services\StockMovementService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class SaleController extends Controller
{
    private const SELLABLE_STATUSES = ['DISPONIBLE', 'DISPONIBLE_CON_DETALLE'];

    private const MULTI_BRANCH_ROLES = ['Super-Admin', 'Gerencia General', 'Jefe de Inventario'];

    /**
     * Si el usuario tiene sucursal asignada y no pertenece a roles multi-sucursal,
     * restringe toda la operación POS a su sucursal asignada.
     */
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
     * Catálogo rápido para POS móvil: equipos disponibles y aprobados en la sucursal.
     */
    public function catalog(Request $request): JsonResponse
    {
        $restrictedBranchId = $this->restrictedBranchId();

        $filters = $request->validate([
            'branch_id' => [$restrictedBranchId ? 'sometimes' : 'required', 'nullable', 'integer', 'exists:branches,id'],
            'search' => ['sometimes', 'nullable', 'string', 'max:255'],
            'category_id' => ['sometimes', 'nullable', 'integer', 'exists:categories,id'],
            'grade' => ['sometimes', 'nullable', 'string', 'in:A,B,C+,C,D'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:60'],
        ]);

        $branchId = $restrictedBranchId ?? (int) $filters['branch_id'];
        $branch = Branch::findOrFail($branchId);
        $currency = strtoupper((string) ($branch->currency ?: 'BOB'));
        $currencySymbol = $currency === 'PEN' ? 'S/' : 'Bs.';

        $query = InventoryUnit::query()
            ->with([
                'product.brand',
                'product.category',
                'variant.prices',
                'branch',
            ])
            ->where('branch_id', $branch->id)
            ->whereIn('status', self::SELLABLE_STATUSES)
            ->where('is_approved', true)
            ->when(! empty($filters['category_id']), function ($q) use ($filters) {
                $q->whereHas('product', fn ($pq) => $pq->where('category_id', $filters['category_id']));
            })
            ->when(! empty($filters['grade']), function ($q) use ($filters) {
                $q->where('condition_grade', $filters['grade']);
            })
            ->when(! empty($filters['search']), function ($q) use ($filters) {
                $term = trim($filters['search']);
                $q->where(function ($sq) use ($term) {
                    $sq->where('serial', 'ilike', "%{$term}%")
                        ->orWhere('serial_alias', 'ilike', "%{$term}%")
                        ->orWhereHas('product', function ($pq) use ($term) {
                            $pq->where('model_name', 'ilike', "%{$term}%")
                                ->orWhere('sku_base', 'ilike', "%{$term}%")
                                ->orWhereHas('brand', fn ($bq) => $bq->where('name', 'ilike', "%{$term}%"));
                        })
                        ->orWhereHas('variant', function ($vq) use ($term) {
                            $vq->where('cpu', 'ilike', "%{$term}%")
                                ->orWhereRaw('CAST(ram_gb AS TEXT) ilike ?', ["%{$term}%"])
                                ->orWhere('storage_capacity', 'ilike', "%{$term}%")
                                ->orWhere('storage_type', 'ilike', "%{$term}%")
                                ->orWhere('gpu', 'ilike', "%{$term}%");
                        });
                });
            })
            ->orderByDesc('id');

        $paginated = $query->paginate($filters['per_page'] ?? 24);

        $items = collect($paginated->items())->map(function (InventoryUnit $unit) use ($currency, $currencySymbol) {
            $price = $unit->effectivePrice();
            $warranty = $unit->warrantyInfo();
            $images = is_array($unit->product?->images) ? $unit->product->images : [];
            $firstImg = $images[0] ?? null;
            if (is_array($firstImg)) {
                $firstImg = $firstImg['url'] ?? $firstImg['path'] ?? null;
            }

            $ramLabel = $unit->variant?->ram_gb ? "{$unit->variant->ram_gb}GB RAM" : null;
            $storageLabel = $unit->variant
                ? trim(implode(' ', array_filter([$unit->variant->storage_capacity, $unit->variant->storage_type])))
                : null;

            return [
                'id' => $unit->id,
                'serial' => $unit->serial,
                'serial_alias' => $unit->serial_alias,
                'condition_grade' => $unit->condition_grade,
                'status' => $unit->status,
                'battery_health' => $unit->battery_health,
                'defects' => $unit->defects ?? [],
                'details' => $unit->details,
                'effective_price' => $price !== null ? (float) $price : 0.0,
                'has_price' => $price !== null && $price > 0,
                'currency' => $currency,
                'currency_symbol' => $currencySymbol,
                'warranty_months' => $warranty['hardware_months'] ?? null,
                'battery_warranty_months' => $warranty['battery_months'] ?? null,
                'warranty_label' => $warranty['summary'] ?? null,
                'battery_warranty_label' => $warranty['battery_label'] ?? null,
                'product' => [
                    'id' => $unit->product?->id,
                    'model_name' => $unit->product?->model_name,
                    'brand' => $unit->product?->brand?->name,
                    'category' => $unit->product?->category?->name,
                    'image_url' => $firstImg,
                ],
                'variant' => $unit->variant ? [
                    'id' => $unit->variant->id,
                    'sku' => $unit->variant->sku,
                    'cpu' => $unit->variant->cpu,
                    'ram_gb' => $unit->variant->ram_gb,
                    'ram' => $ramLabel,
                    'storage_capacity' => $unit->variant->storage_capacity,
                    'storage_type' => $unit->variant->storage_type,
                    'storage' => $storageLabel ?: null,
                    'gpu' => $unit->variant->gpu,
                ] : null,
            ];
        })->values();

        return response()->json([
            'branch' => [
                'id' => $branch->id,
                'code' => $branch->code,
                'name' => $branch->name,
                'city' => $branch->city,
                'currency' => $currency,
                'currency_symbol' => $currencySymbol,
            ],
            'data' => [
                'data' => $items,
                'current_page' => $paginated->currentPage(),
                'last_page' => $paginated->lastPage(),
                'per_page' => $paginated->perPage(),
                'total' => $paginated->total(),
            ],
        ]);
    }

    /**
     * Resumen diario y mensual de ventas para el POS (incluye arqueo por método de pago).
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

        $baseQuery = Sale::query()
            ->whereIn('status', ['COMPLETADO', 'DEVOLUCION_PARCIAL'])
            ->when(! empty($branchId), fn ($q) => $q->where('branch_id', $branchId));

        $todaySales = (clone $baseQuery)
            ->whereRaw('COALESCE(sale_date, DATE(created_at)) = ?', [$targetDate])
            ->get(['id', 'currency', 'total', 'payment_method', 'payment_breakdown']);
        $todayUnits = SaleItem::whereIn('sale_id', $todaySales->pluck('id'))->count();

        $monthSales = (clone $baseQuery)
            ->whereRaw('COALESCE(sale_date, DATE(created_at)) >= ?', [$monthStart])
            ->get(['id', 'currency', 'total']);

        $methodsTemplate = [
            'EFECTIVO' => ['bob' => 0.0, 'pen' => 0.0],
            'QR' => ['bob' => 0.0, 'pen' => 0.0],
            'TRANSFERENCIA' => ['bob' => 0.0, 'pen' => 0.0],
            'TARJETA' => ['bob' => 0.0, 'pen' => 0.0],
        ];

        foreach ($todaySales as $s) {
            $currKey = strtoupper((string) $s->currency) === 'PEN' ? 'pen' : 'bob';
            $breakdown = is_array($s->payment_breakdown) ? $s->payment_breakdown : [];

            if ($s->payment_method === 'MIXTO' && count($breakdown) > 0) {
                foreach ($breakdown as $entry) {
                    $m = strtoupper((string) ($entry['method'] ?? 'EFECTIVO'));
                    if (isset($methodsTemplate[$m])) {
                        $methodsTemplate[$m][$currKey] += (float) ($entry['amount'] ?? 0);
                    }
                }
            } else {
                $m = strtoupper((string) $s->payment_method);
                if (isset($methodsTemplate[$m])) {
                    $methodsTemplate[$m][$currKey] += (float) $s->total;
                }
            }
        }

        foreach ($methodsTemplate as $k => $vals) {
            $methodsTemplate[$k]['bob'] = round($vals['bob'], 2);
            $methodsTemplate[$k]['pen'] = round($vals['pen'], 2);
        }

        $todayReturns = SaleReturn::query()
            ->where('status', 'COMPLETADO')
            ->where('source_type', 'SALE')
            ->where('return_date', $targetDate)
            ->when(! empty($branchId), fn ($q) => $q->where('branch_id', $branchId))
            ->get(['currency', 'refund_amount']);

        $todayGrossBob = round((float) $todaySales->where('currency', 'BOB')->sum('total'), 2);
        $todayGrossPen = round((float) $todaySales->where('currency', 'PEN')->sum('total'), 2);
        $todayRefundBob = round((float) $todayReturns->where('currency', 'BOB')->sum('refund_amount'), 2);
        $todayRefundPen = round((float) $todayReturns->where('currency', 'PEN')->sum('refund_amount'), 2);

        return response()->json([
            'data' => [
                'date' => $targetDate,
                'today_count' => $todaySales->count(),
                'today_units' => $todayUnits,
                'today_total_bob' => $todayGrossBob,
                'today_total_pen' => $todayGrossPen,
                'today_refund_bob' => $todayRefundBob,
                'today_refund_pen' => $todayRefundPen,
                'today_net_bob' => round($todayGrossBob - $todayRefundBob, 2),
                'today_net_pen' => round($todayGrossPen - $todayRefundPen, 2),
                'today_by_method' => $methodsTemplate,
                'month_count' => $monthSales->count(),
                'month_total_bob' => round((float) $monthSales->where('currency', 'BOB')->sum('total'), 2),
                'month_total_pen' => round((float) $monthSales->where('currency', 'PEN')->sum('total'), 2),
            ],
        ]);
    }

    /**
     * Historial de ventas POS.
     */
    public function index(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'search' => ['sometimes', 'nullable', 'string', 'max:255'],
            'branch_id' => ['sometimes', 'nullable', 'integer', 'exists:branches,id'],
            'status' => ['sometimes', 'nullable', 'string', 'in:COMPLETADO,ANULADO,DEVOLUCION_PARCIAL,DEVUELTO'],
            'payment_method' => ['sometimes', 'nullable', 'string', 'in:EFECTIVO,QR,TRANSFERENCIA,TARJETA,MIXTO'],
            'date_from' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'date_to' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ]);

        $branchId = $this->restrictedBranchId() ?? ($filters['branch_id'] ?? null);

        $sales = Sale::query()
            ->with([
                'branch',
                'user:id,name,surname,email',
                'items.inventoryUnit.product.brand',
                'items.inventoryUnit.variant',
            ])
            ->withCount('items')
            ->when(! empty($filters['search']), function ($q) use ($filters) {
                $term = trim($filters['search']);
                $q->where(function ($sq) use ($term) {
                    $sq->where('code', 'ilike', "%{$term}%")
                        ->orWhere('customer_name', 'ilike', "%{$term}%")
                        ->orWhere('customer_document', 'ilike', "%{$term}%")
                        ->orWhere('customer_phone', 'ilike', "%{$term}%")
                        ->orWhereHas('items.inventoryUnit', fn ($uq) => $uq->where('serial', 'ilike', "%{$term}%"));
                });
            })
            ->when(! empty($branchId), fn ($q) => $q->where('branch_id', $branchId))
            ->when(! empty($filters['status']), fn ($q) => $q->where('status', $filters['status']))
            ->when(! empty($filters['payment_method']), fn ($q) => $q->where('payment_method', $filters['payment_method']))
            ->when(! empty($filters['date_from']), fn ($q) => $q->whereRaw('COALESCE(sale_date, DATE(created_at)) >= ?', [$filters['date_from']]))
            ->when(! empty($filters['date_to']), fn ($q) => $q->whereRaw('COALESCE(sale_date, DATE(created_at)) <= ?', [$filters['date_to']]))
            ->latest('id')
            ->paginate($filters['per_page'] ?? 20);

        return response()->json([
            'data' => $sales,
        ]);
    }

    /**
     * Registrar una nueva venta desde el POS móvil o escritorio.
     */
    public function store(Request $request): JsonResponse
    {
        $restrictedBranchId = $this->restrictedBranchId();

        $data = $request->validate([
            'branch_id' => ['required', 'integer', 'exists:branches,id'],
            'sale_date' => ['sometimes', 'nullable', 'date_format:Y-m-d', 'before_or_equal:today'],
            'customer_name' => ['sometimes', 'nullable', 'string', 'max:150'],
            'customer_document' => ['sometimes', 'nullable', 'string', 'max:50'],
            'customer_phone' => ['sometimes', 'nullable', 'string', 'max:50'],
            'payment_method' => ['required', 'string', 'in:EFECTIVO,QR,TRANSFERENCIA,TARJETA,MIXTO'],
            'payment_reference' => ['sometimes', 'nullable', 'string', 'max:120'],
            'payment_breakdown' => ['sometimes', 'nullable', 'array'],
            'payment_breakdown.*.method' => ['required_with:payment_breakdown', 'string', 'in:EFECTIVO,QR,TRANSFERENCIA,TARJETA'],
            'payment_breakdown.*.amount' => ['required_with:payment_breakdown', 'numeric', 'min:0.01'],
            'payment_breakdown.*.reference' => ['sometimes', 'nullable', 'string', 'max:120'],
            'discount' => ['sometimes', 'nullable', 'numeric', 'min:0'],
            'notes' => ['sometimes', 'nullable', 'string', 'max:1000'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.inventory_unit_id' => ['required', 'integer', 'exists:inventory_units,id'],
            'items.*.sale_price' => ['sometimes', 'nullable', 'numeric', 'min:0'],
            'items.*.warranty_months' => ['sometimes', 'nullable', 'integer', 'min:0', 'max:60'],
            'items.*.notes' => ['sometimes', 'nullable', 'string', 'max:255'],
        ]);

        if ($restrictedBranchId !== null && (int) $data['branch_id'] !== $restrictedBranchId) {
            throw ValidationException::withMessages([
                'branch_id' => 'Solo puedes registrar ventas en tu sucursal asignada.',
            ]);
        }

        $unitIds = array_column($data['items'], 'inventory_unit_id');
        if (count($unitIds) !== count(array_unique($unitIds))) {
            throw ValidationException::withMessages([
                'items' => 'Un mismo equipo no puede repetirse dos veces en la misma venta.',
            ]);
        }

        return DB::transaction(function () use ($data) {
            $branch = Branch::findOrFail($data['branch_id']);
            $currency = strtoupper((string) ($branch->currency ?: 'BOB'));
            $saleDate = $data['sale_date'] ?? now()->toDateString();

            $year = Carbon::createFromFormat('Y-m-d', $saleDate)->format('Y');
            $nextNumber = (Sale::withTrashed()->where('code', 'like', "VTA-{$year}-%")->count()) + 1;
            $code = sprintf('VTA-%s-%04d', $year, $nextNumber);
            while (Sale::withTrashed()->where('code', $code)->exists()) {
                $nextNumber++;
                $code = sprintf('VTA-%s-%04d', $year, $nextNumber);
            }

            $paymentBreakdown = null;
            if ($data['payment_method'] === 'MIXTO' && ! empty($data['payment_breakdown'])) {
                $paymentBreakdown = array_values(array_map(fn ($row) => [
                    'method' => strtoupper((string) $row['method']),
                    'amount' => round((float) $row['amount'], 2),
                    'reference' => isset($row['reference']) && trim((string) $row['reference']) !== ''
                        ? trim((string) $row['reference'])
                        : null,
                ], $data['payment_breakdown']));
            }

            $sale = Sale::create([
                'code' => $code,
                'branch_id' => $branch->id,
                'user_id' => auth()->id(),
                'sale_date' => $saleDate,
                'currency' => $currency,
                'customer_name' => $data['customer_name'] ?? null,
                'customer_document' => $data['customer_document'] ?? null,
                'customer_phone' => $data['customer_phone'] ?? null,
                'payment_method' => $data['payment_method'],
                'payment_reference' => $data['payment_reference'] ?? null,
                'payment_breakdown' => $paymentBreakdown,
                'subtotal' => 0,
                'discount' => 0,
                'total' => 0,
                'status' => 'COMPLETADO',
                'notes' => isset($data['notes']) && trim((string) $data['notes']) !== '' ? trim((string) $data['notes']) : null,
            ]);

            $subtotal = 0.0;
            $hasPriceReduction = false;
            $movementService = app(StockMovementService::class);

            foreach ($data['items'] as $item) {
                $unit = InventoryUnit::with(['variant.prices', 'branch', 'product.category'])
                    ->lockForUpdate()
                    ->findOrFail($item['inventory_unit_id']);

                if ((int) $unit->branch_id !== (int) $branch->id) {
                    throw ValidationException::withMessages([
                        'items' => "El equipo {$unit->serial} no pertenece a la sucursal {$branch->name}.",
                    ]);
                }

                if (! in_array($unit->status, self::SELLABLE_STATUSES, true) || ! $unit->is_approved) {
                    throw ValidationException::withMessages([
                        'items' => "El equipo {$unit->serial} no está disponible y aprobado para la venta.",
                    ]);
                }

                $previousStatus = $unit->status;
                $listPrice = (float) ($unit->effectivePrice() ?? 0);
                $salePrice = array_key_exists('sale_price', $item) && $item['sale_price'] !== null
                    ? (float) $item['sale_price']
                    : $listPrice;

                if ($listPrice > 0 && $salePrice < $listPrice) {
                    $hasPriceReduction = true;
                }

                $warrantyInfo = $unit->warrantyInfo();
                $warrantyMonths = array_key_exists('warranty_months', $item) && $item['warranty_months'] !== null
                    ? (int) $item['warranty_months']
                    : (int) ($warrantyInfo['hardware_months'] ?? 0);
                $batteryWarrantyMonths = $warrantyInfo['battery_months'] ?? null;
                $warrantyExpiresAt = $warrantyMonths > 0
                    ? Carbon::createFromFormat('Y-m-d', $saleDate)->addMonths($warrantyMonths)->toDateString()
                    : null;

                SaleItem::create([
                    'sale_id' => $sale->id,
                    'inventory_unit_id' => $unit->id,
                    'previous_status' => $previousStatus,
                    'list_price' => $listPrice,
                    'sale_price' => $salePrice,
                    'warranty_months' => $warrantyMonths,
                    'battery_warranty_months' => $batteryWarrantyMonths,
                    'warranty_expires_at' => $warrantyExpiresAt,
                    'notes' => $item['notes'] ?? null,
                ]);

                $subtotal += $salePrice;

                $unit->update(['status' => 'VENDIDO']);

                $movementService->recordMovement(
                    unit: $unit,
                    movementType: 'VENTA',
                    toStatus: 'VENDIDO',
                    fromStatus: $previousStatus,
                    fromBranchId: $branch->id,
                    toBranchId: $branch->id,
                    userId: auth()->id(),
                    reference: $sale,
                    notes: "Venta POS {$sale->code} ({$sale->payment_method})"
                        . ($sale->customer_name ? " - Cliente: {$sale->customer_name}" : '')
                        . ($saleDate !== now()->toDateString() ? " [Fecha real: {$saleDate}]" : '')
                );
            }

            $discount = round((float) ($data['discount'] ?? 0), 2);
            if ($discount > $subtotal) {
                throw ValidationException::withMessages([
                    'discount' => 'El descuento no puede ser mayor al subtotal de la venta.',
                ]);
            }

            if (($discount > 0 || $hasPriceReduction) && empty($sale->notes)) {
                throw ValidationException::withMessages([
                    'notes' => 'Para aplicar descuento o reducir el precio de lista, indica en Observaciones quién autorizó (ej: Autorizado por Gerencia).',
                ]);
            }

            $total = round($subtotal - $discount, 2);

            if ($paymentBreakdown !== null) {
                $breakdownSum = round(array_sum(array_column($paymentBreakdown, 'amount')), 2);
                if (abs($breakdownSum - $total) > 0.01) {
                    throw ValidationException::withMessages([
                        'payment_breakdown' => "La suma del desglose de pago mixto ({$breakdownSum}) debe coincidir con el total ({$total}).",
                    ]);
                }
            }

            $sale->update([
                'subtotal' => round($subtotal, 2),
                'discount' => $discount,
                'total' => $total,
            ]);

            $sale->load([
                'branch',
                'user:id,name,surname,email',
                'items.inventoryUnit.product.brand',
                'items.inventoryUnit.product.category',
                'items.inventoryUnit.variant',
            ]);

            return response()->json([
                'message' => "Venta {$sale->code} registrada correctamente.",
                'data' => $sale,
            ], 201);
        });
    }

    /**
     * Ver comprobante detallado de una venta.
     */
    public function show(Sale $sale): JsonResponse
    {
        $restrictedBranchId = $this->restrictedBranchId();
        if ($restrictedBranchId !== null && (int) $sale->branch_id !== $restrictedBranchId) {
            abort(403, 'No tienes permiso para ver ventas de otra sucursal.');
        }

        $sale->load([
            'branch',
            'user:id,name,surname,email',
            'cancelledBy:id,name,surname,email',
            'items.inventoryUnit.product.brand',
            'items.inventoryUnit.product.category',
            'items.inventoryUnit.variant',
        ]);

        return response()->json([
            'data' => $sale,
        ]);
    }

    /**
     * Anular venta y devolver equipos a su estado anterior en la sucursal.
     */
    public function cancel(Request $request, Sale $sale): JsonResponse
    {
        $restrictedBranchId = $this->restrictedBranchId();
        if ($restrictedBranchId !== null && (int) $sale->branch_id !== $restrictedBranchId) {
            abort(403, 'No tienes permiso para anular ventas de otra sucursal.');
        }
        if ($sale->status === 'ANULADO') {
            throw ValidationException::withMessages([
                'status' => 'Esta venta ya se encuentra anulada.',
            ]);
        }

        $data = $request->validate([
            'cancel_reason' => ['sometimes', 'nullable', 'string', 'max:255'],
        ]);

        DB::transaction(function () use ($sale, $data) {
            $sale->update([
                'status' => 'ANULADO',
                'cancelled_at' => now(),
                'cancelled_by' => auth()->id(),
                'cancel_reason' => $data['cancel_reason'] ?? 'Anulación manual de venta POS',
            ]);

            $movementService = app(StockMovementService::class);

            $sale->items()->with('inventoryUnit')->get()->each(function (SaleItem $item) use ($sale, $movementService) {
                $unit = $item->inventoryUnit;
                if (! $unit) {
                    return;
                }

                $previousStatus = $unit->status;
                $restoredStatus = in_array($item->previous_status, self::SELLABLE_STATUSES, true)
                    ? $item->previous_status
                    : 'DISPONIBLE';

                $unit->update(['status' => $restoredStatus]);

                $movementService->recordMovement(
                    unit: $unit,
                    movementType: 'VENTA_ANULADA',
                    toStatus: $restoredStatus,
                    fromStatus: $previousStatus,
                    fromBranchId: $sale->branch_id,
                    toBranchId: $sale->branch_id,
                    userId: auth()->id(),
                    reference: $sale,
                    notes: "Venta anulada {$sale->code}" . ($sale->cancel_reason ? " - Motivo: {$sale->cancel_reason}" : '')
                );
            });
        });

        return response()->json([
            'message' => "Venta {$sale->code} anulada y equipos devueltos al inventario.",
            'data' => $sale->fresh(['branch', 'user:id,name,surname,email', 'items.inventoryUnit.product']),
        ]);
    }
}
