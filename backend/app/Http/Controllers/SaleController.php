<?php

namespace App\Http\Controllers;

use App\Models\Branch;
use App\Models\InventoryUnit;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Services\StockMovementService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class SaleController extends Controller
{
    private const SELLABLE_STATUSES = ['DISPONIBLE', 'DISPONIBLE_CON_DETALLE'];

    /**
     * Catálogo rápido para POS móvil: equipos disponibles y aprobados en la sucursal.
     */
    public function catalog(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'branch_id' => ['required', 'integer', 'exists:branches,id'],
            'search' => ['sometimes', 'nullable', 'string', 'max:255'],
            'category_id' => ['sometimes', 'nullable', 'integer', 'exists:categories,id'],
            'grade' => ['sometimes', 'nullable', 'string', 'in:A,B,C+,C,D'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:60'],
        ]);

        $branch = Branch::findOrFail($filters['branch_id']);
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
                                ->orWhere('ram', 'ilike', "%{$term}%")
                                ->orWhere('storage', 'ilike', "%{$term}%")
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
                'warranty_months' => $warranty['months'] ?? null,
                'warranty_label' => $warranty['label'] ?? null,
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
                    'ram' => $unit->variant->ram,
                    'storage' => $unit->variant->storage,
                    'storage_type' => $unit->variant->storage_type,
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
     * Resumen diario y mensual de ventas para el POS.
     */
    public function stats(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'branch_id' => ['sometimes', 'nullable', 'integer', 'exists:branches,id'],
        ]);

        $baseQuery = Sale::query()
            ->where('status', 'COMPLETADO')
            ->when(! empty($filters['branch_id']), fn ($q) => $q->where('branch_id', $filters['branch_id']));

        $todayStart = now()->startOfDay();
        $monthStart = now()->startOfMonth();

        $todaySales = (clone $baseQuery)->where('created_at', '>=', $todayStart)->get(['id', 'currency', 'total']);
        $todayUnits = SaleItem::whereIn('sale_id', $todaySales->pluck('id'))->count();

        $monthSales = (clone $baseQuery)->where('created_at', '>=', $monthStart)->get(['id', 'currency', 'total']);

        return response()->json([
            'data' => [
                'today_count' => $todaySales->count(),
                'today_units' => $todayUnits,
                'today_total_bob' => round((float) $todaySales->where('currency', 'BOB')->sum('total'), 2),
                'today_total_pen' => round((float) $todaySales->where('currency', 'PEN')->sum('total'), 2),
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
            'status' => ['sometimes', 'nullable', 'string', 'in:COMPLETADO,ANULADO'],
            'payment_method' => ['sometimes', 'nullable', 'string', 'in:EFECTIVO,QR,TRANSFERENCIA,TARJETA,MIXTO'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ]);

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
            ->when(! empty($filters['branch_id']), fn ($q) => $q->where('branch_id', $filters['branch_id']))
            ->when(! empty($filters['status']), fn ($q) => $q->where('status', $filters['status']))
            ->when(! empty($filters['payment_method']), fn ($q) => $q->where('payment_method', $filters['payment_method']))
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
        $data = $request->validate([
            'branch_id' => ['required', 'integer', 'exists:branches,id'],
            'customer_name' => ['sometimes', 'nullable', 'string', 'max:150'],
            'customer_document' => ['sometimes', 'nullable', 'string', 'max:50'],
            'customer_phone' => ['sometimes', 'nullable', 'string', 'max:50'],
            'payment_method' => ['required', 'string', 'in:EFECTIVO,QR,TRANSFERENCIA,TARJETA,MIXTO'],
            'payment_reference' => ['sometimes', 'nullable', 'string', 'max:120'],
            'discount' => ['sometimes', 'nullable', 'numeric', 'min:0'],
            'notes' => ['sometimes', 'nullable', 'string', 'max:1000'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.inventory_unit_id' => ['required', 'integer', 'exists:inventory_units,id'],
            'items.*.sale_price' => ['sometimes', 'nullable', 'numeric', 'min:0'],
            'items.*.warranty_months' => ['sometimes', 'nullable', 'integer', 'min:0', 'max:60'],
            'items.*.notes' => ['sometimes', 'nullable', 'string', 'max:255'],
        ]);

        $unitIds = array_column($data['items'], 'inventory_unit_id');
        if (count($unitIds) !== count(array_unique($unitIds))) {
            throw ValidationException::withMessages([
                'items' => 'Un mismo equipo no puede repetirse dos veces en la misma venta.',
            ]);
        }

        return DB::transaction(function () use ($data) {
            $branch = Branch::findOrFail($data['branch_id']);
            $currency = strtoupper((string) ($branch->currency ?: 'BOB'));

            $year = now()->format('Y');
            $nextNumber = (Sale::withTrashed()->where('code', 'like', "VTA-{$year}-%")->count()) + 1;
            $code = sprintf('VTA-%s-%04d', $year, $nextNumber);
            while (Sale::withTrashed()->where('code', $code)->exists()) {
                $nextNumber++;
                $code = sprintf('VTA-%s-%04d', $year, $nextNumber);
            }

            $sale = Sale::create([
                'code' => $code,
                'branch_id' => $branch->id,
                'user_id' => auth()->id(),
                'currency' => $currency,
                'customer_name' => $data['customer_name'] ?? null,
                'customer_document' => $data['customer_document'] ?? null,
                'customer_phone' => $data['customer_phone'] ?? null,
                'payment_method' => $data['payment_method'],
                'payment_reference' => $data['payment_reference'] ?? null,
                'subtotal' => 0,
                'discount' => 0,
                'total' => 0,
                'status' => 'COMPLETADO',
                'notes' => $data['notes'] ?? null,
            ]);

            $subtotal = 0.0;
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
                $warrantyMonths = $item['warranty_months'] ?? $unit->warrantyMonths();

                SaleItem::create([
                    'sale_id' => $sale->id,
                    'inventory_unit_id' => $unit->id,
                    'previous_status' => $previousStatus,
                    'list_price' => $listPrice,
                    'sale_price' => $salePrice,
                    'warranty_months' => $warrantyMonths,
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
                    notes: "Venta POS {$sale->code} ({$sale->payment_method})" . ($sale->customer_name ? " - Cliente: {$sale->customer_name}" : '')
                );
            }

            $discount = round((float) ($data['discount'] ?? 0), 2);
            if ($discount > $subtotal) {
                throw ValidationException::withMessages([
                    'discount' => 'El descuento no puede ser mayor al subtotal de la venta.',
                ]);
            }

            $sale->update([
                'subtotal' => round($subtotal, 2),
                'discount' => $discount,
                'total' => round($subtotal - $discount, 2),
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
