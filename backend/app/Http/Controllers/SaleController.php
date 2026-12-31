<?php

namespace App\Http\Controllers;

use App\Models\Branch;
use App\Models\Customer;
use App\Models\InventoryUnit;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\SaleReturn;
use App\Models\UnitReservation;
use App\Models\User;
use App\Models\WarrantyClaim;
use App\Services\StockMovementService;
use App\Support\Code128Barcode;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\StreamedResponse;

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
     * Lista liviana de vendedores activos para selector de comisiones en POS.
     */
    public function sellers(): JsonResponse
    {
        $users = User::query()
            ->where('state', 1)
            ->orderBy('name')
            ->get(['id', 'name', 'surname', 'branch_id'])
            ->map(fn (User $u) => [
                'id' => $u->id,
                'full_name' => trim($u->name . ' ' . ($u->surname ?? '')),
                'branch_id' => $u->branch_id,
            ])
            ->values();

        return response()->json([
            'data' => $users,
        ]);
    }

    /**
     * Notas de Crédito (DEV-XXXX) disponibles y aún no canjeadas en ninguna venta activa.
     */
    public function availableCreditNotes(Request $request): JsonResponse
    {
        $q = trim((string) $request->query('q', ''));
        $currency = $request->query('currency') ? strtoupper((string) $request->query('currency')) : null;

        $returns = SaleReturn::query()
            ->with([
                'sale:id,code,user_id,seller_id',
                'sale.seller:id,name,surname',
                'sale.user:id,name,surname',
                'inventoryExit:id,code,user_id',
                'inventoryExit.user:id,name,surname',
                'warrantyClaim:id,code',
                'items.inventoryUnit:id,serial',
            ])
            ->where('refund_method', 'NOTA_CREDITO')
            ->where('status', 'COMPLETADO')
            ->whereNull('consumed_by_sale_id')
            ->when($currency, fn ($query) => $query->where('currency', $currency))
            ->when($q !== '', function ($query) use ($q) {
                $query->where(function ($sq) use ($q) {
                    $sq->where('code', 'ilike', "%{$q}%")
                        ->orWhere('customer_name', 'ilike', "%{$q}%")
                        ->orWhere('customer_document', 'ilike', "%{$q}%")
                        ->orWhereHas('warrantyClaim', fn ($w) => $w->where('code', 'ilike', "%{$q}%"))
                        ->orWhereHas('items.inventoryUnit', fn ($u) => $u->where('serial', 'ilike', "%{$q}%"));
                });
            })
            ->latest('id')
            ->take(30)
            ->get();

        $data = $returns->map(function (SaleReturn $ret) {
            $origSeller = $ret->sale?->seller ?? $ret->sale?->user ?? $ret->inventoryExit?->user;
            $serials = $ret->items->map(fn ($i) => $i->inventoryUnit?->serial)->filter()->values()->all();

            return [
                'id' => $ret->id,
                'code' => $ret->code,
                'return_date' => $ret->return_date?->format('Y-m-d'),
                'currency' => strtoupper((string) ($ret->currency ?: 'BOB')),
                'refund_amount' => (float) $ret->refund_amount,
                'customer_name' => $ret->customer_name,
                'customer_document' => $ret->customer_document,
                'customer_phone' => $ret->customer_phone,
                'warranty_claim_id' => $ret->warranty_claim_id,
                'warranty_claim_code' => $ret->warrantyClaim?->code,
                'origin_code' => $ret->sale?->code ?? $ret->inventoryExit?->code,
                'returned_serials' => $serials,
                'original_seller_id' => $origSeller?->id,
                'original_seller_name' => $origSeller ? trim($origSeller->name . ' ' . ($origSeller->surname ?? '')) : null,
            ];
        })->values();

        return response()->json([
            'data' => $data,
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
            ->whereIn('status', ['COMPLETADO', 'DEVOLUCION_PARCIAL', 'DEVUELTO'])
            ->when(! empty($branchId), fn ($q) => $q->where('branch_id', $branchId));

        $todaySales = (clone $baseQuery)
            ->whereRaw('COALESCE(sale_date, DATE(created_at)) = ?', [$targetDate])
            ->get(['id', 'currency', 'total', 'payment_method', 'payment_breakdown']);
        $todayUnits = SaleItem::whereIn('sale_id', $todaySales->pluck('id'))->count();

        $monthSales = (clone $baseQuery)
            ->whereRaw('COALESCE(sale_date, DATE(created_at)) >= ?', [$monthStart])
            ->get(['id', 'currency', 'total', 'credit_note_amount']);

        $methodsTemplate = [
            'EFECTIVO' => ['bob' => 0.0, 'pen' => 0.0],
            'QR' => ['bob' => 0.0, 'pen' => 0.0],
            'TRANSFERENCIA' => ['bob' => 0.0, 'pen' => 0.0],
            'TARJETA' => ['bob' => 0.0, 'pen' => 0.0],
            'NOTA_CREDITO' => ['bob' => 0.0, 'pen' => 0.0],
            'ADELANTO_RESERVA' => ['bob' => 0.0, 'pen' => 0.0],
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
            ->where('refund_method', '!=', 'NOTA_CREDITO')
            ->whereDate('return_date', $targetDate)
            ->when(! empty($branchId), fn ($q) => $q->where('branch_id', $branchId))
            ->get(['currency', 'refund_amount']);

        $monthReturns = SaleReturn::query()
            ->where('status', 'COMPLETADO')
            ->where('source_type', 'SALE')
            ->where('refund_method', '!=', 'NOTA_CREDITO')
            ->whereDate('return_date', '>=', $monthStart)
            ->when(! empty($branchId), fn ($q) => $q->where('branch_id', $branchId))
            ->get(['currency', 'refund_amount']);

        $warrantyCashStatuses = ['ENTREGADO_CON_COSTO', 'CAMBIO_EQUIPO', 'RECHAZADO_ENTREGADO'];

        $todayWarrantyClaims = WarrantyClaim::query()
            ->whereIn('status', $warrantyCashStatuses)
            ->where('service_cost', '!=', 0)
            ->whereDate('delivered_date', $targetDate)
            ->when(! empty($branchId), fn ($q) => $q->where('current_branch_id', $branchId))
            ->get(['currency', 'service_cost', 'payment_method']);

        $monthWarrantyClaims = WarrantyClaim::query()
            ->whereIn('status', $warrantyCashStatuses)
            ->where('service_cost', '!=', 0)
            ->whereDate('delivered_date', '>=', $monthStart)
            ->when(! empty($branchId), fn ($q) => $q->where('current_branch_id', $branchId))
            ->get(['currency', 'service_cost']);

        $warrantyMethodsTemplate = [
            'EFECTIVO' => ['bob' => 0.0, 'pen' => 0.0],
            'QR' => ['bob' => 0.0, 'pen' => 0.0],
            'TRANSFERENCIA' => ['bob' => 0.0, 'pen' => 0.0],
            'TARJETA' => ['bob' => 0.0, 'pen' => 0.0],
        ];

        foreach ($todayWarrantyClaims as $wc) {
            $currKey = strtoupper((string) ($wc->currency ?: 'BOB')) === 'PEN' ? 'pen' : 'bob';
            $m = strtoupper((string) ($wc->payment_method ?: 'EFECTIVO'));
            if (! isset($warrantyMethodsTemplate[$m])) {
                $m = 'EFECTIVO';
            }
            $warrantyMethodsTemplate[$m][$currKey] += (float) $wc->service_cost;
        }

        foreach ($warrantyMethodsTemplate as $k => $vals) {
            $warrantyMethodsTemplate[$k]['bob'] = round($vals['bob'], 2);
            $warrantyMethodsTemplate[$k]['pen'] = round($vals['pen'], 2);
        }

        $todayGrossBob = round((float) $todaySales->where('currency', 'BOB')->sum('total'), 2);
        $todayGrossPen = round((float) $todaySales->where('currency', 'PEN')->sum('total'), 2);
        $todayCreditBob = $methodsTemplate['NOTA_CREDITO']['bob'];
        $todayCreditPen = $methodsTemplate['NOTA_CREDITO']['pen'];
        $todayResAppliedBob = $methodsTemplate['ADELANTO_RESERVA']['bob'];
        $todayResAppliedPen = $methodsTemplate['ADELANTO_RESERVA']['pen'];
        $todayRefundBob = round((float) $todayReturns->where('currency', 'BOB')->sum('refund_amount'), 2);
        $todayRefundPen = round((float) $todayReturns->where('currency', 'PEN')->sum('refund_amount'), 2);
        $todayNetBob = round($todayGrossBob - $todayCreditBob - $todayResAppliedBob - $todayRefundBob, 2);
        $todayNetPen = round($todayGrossPen - $todayCreditPen - $todayResAppliedPen - $todayRefundPen, 2);

        $todayWarrantyBob = round((float) $todayWarrantyClaims->filter(fn ($w) => strtoupper((string) ($w->currency ?: 'BOB')) !== 'PEN')->sum('service_cost'), 2);
        $todayWarrantyPen = round((float) $todayWarrantyClaims->filter(fn ($w) => strtoupper((string) ($w->currency ?: 'BOB')) === 'PEN')->sum('service_cost'), 2);

        $todayResDeposits = UnitReservation::query()
            ->whereDate('reserved_date', $targetDate)
            ->where('deposit_amount', '>', 0)
            ->when(! empty($branchId), fn ($q) => $q->where('branch_id', $branchId))
            ->get(['currency', 'deposit_amount', 'deposit_method']);

        $todayResRefunds = UnitReservation::query()
            ->where('status', 'CANCELADA')
            ->whereDate('refund_date', $targetDate)
            ->where('refund_amount', '>', 0)
            ->when(! empty($branchId), fn ($q) => $q->where('branch_id', $branchId))
            ->get(['currency', 'refund_amount']);

        $todayResDepBob = round((float) $todayResDeposits->filter(fn ($r) => strtoupper((string) ($r->currency ?: 'BOB')) !== 'PEN')->sum('deposit_amount'), 2);
        $todayResDepPen = round((float) $todayResDeposits->filter(fn ($r) => strtoupper((string) ($r->currency ?: 'BOB')) === 'PEN')->sum('deposit_amount'), 2);
        $todayResRefBob = round((float) $todayResRefunds->filter(fn ($r) => strtoupper((string) ($r->currency ?: 'BOB')) !== 'PEN')->sum('refund_amount'), 2);
        $todayResRefPen = round((float) $todayResRefunds->filter(fn ($r) => strtoupper((string) ($r->currency ?: 'BOB')) === 'PEN')->sum('refund_amount'), 2);
        $todayResNetBob = round($todayResDepBob - $todayResRefBob, 2);
        $todayResNetPen = round($todayResDepPen - $todayResRefPen, 2);

        $monthGrossBob = round((float) $monthSales->where('currency', 'BOB')->sum('total'), 2);
        $monthGrossPen = round((float) $monthSales->where('currency', 'PEN')->sum('total'), 2);
        $monthCreditBob = round((float) $monthSales->where('currency', 'BOB')->sum('credit_note_amount'), 2);
        $monthCreditPen = round((float) $monthSales->where('currency', 'PEN')->sum('credit_note_amount'), 2);
        $monthRefundBob = round((float) $monthReturns->where('currency', 'BOB')->sum('refund_amount'), 2);
        $monthRefundPen = round((float) $monthReturns->where('currency', 'PEN')->sum('refund_amount'), 2);
        $monthNetBob = round($monthGrossBob - $monthCreditBob - $monthRefundBob, 2);
        $monthNetPen = round($monthGrossPen - $monthCreditPen - $monthRefundPen, 2);

        $monthWarrantyBob = round((float) $monthWarrantyClaims->filter(fn ($w) => strtoupper((string) ($w->currency ?: 'BOB')) !== 'PEN')->sum('service_cost'), 2);
        $monthWarrantyPen = round((float) $monthWarrantyClaims->filter(fn ($w) => strtoupper((string) ($w->currency ?: 'BOB')) === 'PEN')->sum('service_cost'), 2);

        return response()->json([
            'data' => [
                'date' => $targetDate,
                'today_count' => $todaySales->count(),
                'today_units' => $todayUnits,
                'today_total_bob' => $todayGrossBob,
                'today_total_pen' => $todayGrossPen,
                'today_credit_note_bob' => $todayCreditBob,
                'today_credit_note_pen' => $todayCreditPen,
                'today_refund_bob' => $todayRefundBob,
                'today_refund_pen' => $todayRefundPen,
                'today_net_bob' => $todayNetBob,
                'today_net_pen' => $todayNetPen,
                'today_warranty_service_bob' => $todayWarrantyBob,
                'today_warranty_service_pen' => $todayWarrantyPen,
                'today_warranty_by_method' => $warrantyMethodsTemplate,
                'today_reservation_deposits_bob' => $todayResDepBob,
                'today_reservation_deposits_pen' => $todayResDepPen,
                'today_reservation_refunds_bob' => $todayResRefBob,
                'today_reservation_refunds_pen' => $todayResRefPen,
                'today_reservation_net_bob' => $todayResNetBob,
                'today_reservation_net_pen' => $todayResNetPen,
                'today_cash_grand_total_bob' => round($todayNetBob + $todayWarrantyBob + $todayResNetBob, 2),
                'today_cash_grand_total_pen' => round($todayNetPen + $todayWarrantyPen + $todayResNetPen, 2),
                'today_by_method' => $methodsTemplate,
                'month_count' => $monthSales->count(),
                'month_gross_bob' => $monthGrossBob,
                'month_gross_pen' => $monthGrossPen,
                'month_credit_note_bob' => $monthCreditBob,
                'month_credit_note_pen' => $monthCreditPen,
                'month_refund_bob' => $monthRefundBob,
                'month_refund_pen' => $monthRefundPen,
                'month_net_bob' => $monthNetBob,
                'month_net_pen' => $monthNetPen,
                'month_total_bob' => $monthNetBob,
                'month_total_pen' => $monthNetPen,
                'month_warranty_service_bob' => $monthWarrantyBob,
                'month_warranty_service_pen' => $monthWarrantyPen,
            ],
        ]);
    }

    /**
     * Construir query filtrada compartida entre index() y exportExcel().
     */
    private function buildFilteredSalesQuery(Request $request): array
    {
        $filters = $request->validate([
            'search' => ['sometimes', 'nullable', 'string', 'max:255'],
            'branch_id' => ['sometimes', 'nullable', 'integer', 'exists:branches,id'],
            'seller_id' => ['sometimes', 'nullable', 'integer', 'exists:users,id'],
            'status' => ['sometimes', 'nullable', 'string', 'in:COMPLETADO,ANULADO,DEVOLUCION_PARCIAL,DEVUELTO'],
            'payment_method' => ['sometimes', 'nullable', 'string', 'in:EFECTIVO,QR,TRANSFERENCIA,TARJETA,MIXTO,NOTA_CREDITO,ADELANTO_RESERVA'],
            'requires_invoice' => ['sometimes', 'nullable', 'in:true,false,1,0'],
            'date_from' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'date_to' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ]);

        $branchId = $this->restrictedBranchId() ?? ($filters['branch_id'] ?? null);
        $likeOp = DB::getDriverName() === 'pgsql' ? 'ilike' : 'like';

        $query = Sale::query()
            ->with([
                'branch',
                'user:id,name,surname,email',
                'seller:id,name,surname,email',
                'sourceReturn:id,code,refund_amount,currency',
                'warrantyClaim:id,code',
                'customer:id,document_type,document_number,document_complement,document_extension,full_name,phone,requires_invoice,tax_id,business_name',
                'items.inventoryUnit.product.brand',
                'items.inventoryUnit.variant',
            ])
            ->withCount('items')
            ->when(! empty($filters['search']), function ($q) use ($filters, $likeOp) {
                $term = trim($filters['search']);
                $q->where(function ($sq) use ($term, $likeOp) {
                    $sq->where('code', $likeOp, "%{$term}%")
                        ->orWhere('customer_name', $likeOp, "%{$term}%")
                        ->orWhere('customer_document', $likeOp, "%{$term}%")
                        ->orWhere('customer_phone', $likeOp, "%{$term}%")
                        ->orWhere('invoice_tax_id', $likeOp, "%{$term}%")
                        ->orWhere('invoice_business_name', $likeOp, "%{$term}%")
                        ->orWhereHas('items.inventoryUnit', fn ($uq) => $uq->where('serial', $likeOp, "%{$term}%"));
                });
            })
            ->when(! empty($branchId), fn ($q) => $q->where('branch_id', $branchId))
            ->when(! empty($filters['seller_id']), fn ($q) => $q->where('seller_id', $filters['seller_id']))
            ->when(! empty($filters['status']), fn ($q) => $q->where('status', $filters['status']))
            ->when(! empty($filters['payment_method']), fn ($q) => $q->where('payment_method', $filters['payment_method']))
            ->when(array_key_exists('requires_invoice', $filters) && $filters['requires_invoice'] !== null && $filters['requires_invoice'] !== '', function ($q) use ($filters) {
                $val = filter_var($filters['requires_invoice'], FILTER_VALIDATE_BOOLEAN);
                $q->where('requires_invoice', $val);
            })
            ->when(! empty($filters['date_from']), fn ($q) => $q->whereRaw('COALESCE(sale_date, DATE(created_at)) >= ?', [$filters['date_from']]))
            ->when(! empty($filters['date_to']), fn ($q) => $q->whereRaw('COALESCE(sale_date, DATE(created_at)) <= ?', [$filters['date_to']]))
            ->latest('id');

        return [$query, $filters];
    }

    /**
     * Historial de ventas POS.
     */
    public function index(Request $request): JsonResponse
    {
        [$query, $filters] = $this->buildFilteredSalesQuery($request);

        return response()->json([
            'data' => $query->paginate($filters['per_page'] ?? 20),
        ]);
    }

    /**
     * Exportar historial filtrado de ventas POS a Excel (.xlsx).
     */
    public function exportExcel(Request $request): StreamedResponse
    {
        [$query] = $this->buildFilteredSalesQuery($request);
        $sales = $query->limit(2000)->get();

        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Historial Ventas POS');

        $headers = [
            'Folio',
            'Fecha',
            'Sucursal',
            'Vendedor (Comisión)',
            'Cajero',
            'Cliente',
            'CI / Documento',
            'WhatsApp',
            'Factura',
            'NIT / RUC',
            'Razón Social',
            'Equipos / Seriales',
            'Cant.',
            'Método Pago',
            'Moneda',
            'Subtotal',
            'Descuento',
            'Nota Crédito',
            'Total',
            'Estado',
            'Observaciones',
        ];
        $sheet->fromArray($headers, null, 'A1');

        $row = 2;
        foreach ($sales as $sale) {
            $seller = $sale->seller ?? $sale->user;
            $sellerName = $seller ? trim($seller->name . ' ' . ($seller->surname ?? '')) : '';
            $cashierName = $sale->user ? trim($sale->user->name . ' ' . ($sale->user->surname ?? '')) : '';

            $itemsText = $sale->items->map(function ($it) {
                $u = $it->inventoryUnit;
                $model = trim(($u?->product?->brand?->name ?? '') . ' ' . ($u?->product?->model_name ?? 'Equipo'));

                return "{$model} [S/N: " . ($u?->serial ?? '—') . ']';
            })->implode(' | ');

            $sheet->fromArray([
                $sale->code,
                $sale->sale_date ? $sale->sale_date->format('Y-m-d') : ($sale->created_at?->format('Y-m-d') ?? ''),
                $sale->branch?->name ?? '',
                $sellerName,
                $cashierName,
                $sale->customer_name ?: 'Cliente Mostrador',
                $sale->customer_document ?: '',
                $sale->customer_phone ?: '',
                $sale->requires_invoice ? 'SI' : 'NO',
                $sale->invoice_tax_id ?: '',
                $sale->invoice_business_name ?: '',
                $itemsText,
                $sale->items->count(),
                $sale->payment_method,
                strtoupper((string) ($sale->currency ?: 'BOB')),
                (float) $sale->subtotal,
                (float) $sale->discount,
                (float) ($sale->credit_note_amount ?? 0),
                (float) $sale->total,
                $sale->status,
                $sale->notes ?: '',
            ], null, "A{$row}");
            $row++;
        }

        foreach (range('A', 'U') as $col) {
            $sheet->getColumnDimension($col)->setAutoSize(true);
        }

        $filename = 'Historial-Ventas-POS-' . now()->format('Y-m-d') . '.xlsx';

        return response()->streamDownload(function () use ($spreadsheet) {
            $writer = new Xlsx($spreadsheet);
            $writer->save('php://output');
        }, $filename, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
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
            'seller_id' => ['sometimes', 'nullable', 'integer', 'exists:users,id'],
            'source_return_id' => ['sometimes', 'nullable', 'integer', 'exists:sale_returns,id'],
            'reservation_id' => ['sometimes', 'nullable', 'integer', 'exists:unit_reservations,id'],
            'customer_id' => ['sometimes', 'nullable', 'integer', 'exists:customers,id'],
            'customer_name' => ['sometimes', 'nullable', 'string', 'max:150'],
            'customer_document' => ['sometimes', 'nullable', 'string', 'max:50'],
            'customer_document_type' => ['sometimes', 'nullable', 'string', 'in:CI,NIT,DNI,RUC,PASAPORTE,CEX'],
            'customer_document_complement' => ['sometimes', 'nullable', 'string', 'max:10'],
            'customer_document_extension' => ['sometimes', 'nullable', 'string', 'in:LP,CB,SC,OR,PT,TJ,CH,BE,PD'],
            'customer_phone' => ['sometimes', 'nullable', 'string', 'max:50'],
            'customer_email' => ['sometimes', 'nullable', 'email', 'max:150'],
            'requires_invoice' => ['sometimes', 'boolean'],
            'invoice_tax_id' => ['required_if:requires_invoice,true,1', 'nullable', 'string', 'max:40'],
            'invoice_business_name' => ['required_if:requires_invoice,true,1', 'nullable', 'string', 'max:180'],
            'invoice_email' => ['sometimes', 'nullable', 'email', 'max:150'],
            'payment_method' => ['required', 'string', 'in:EFECTIVO,QR,TRANSFERENCIA,TARJETA,MIXTO,NOTA_CREDITO,ADELANTO_RESERVA'],
            'payment_reference' => ['sometimes', 'nullable', 'string', 'max:120'],
            'payment_breakdown' => ['sometimes', 'nullable', 'array'],
            'payment_breakdown.*.method' => ['required_with:payment_breakdown', 'string', 'in:EFECTIVO,QR,TRANSFERENCIA,TARJETA,NOTA_CREDITO,ADELANTO_RESERVA'],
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

            $sourceReturn = null;
            $reservation = null;
            $reservationUnitIds = [];
            $reservationDepositAmount = 0.0;
            $warrantyClaimId = null;
            $creditNoteAmount = 0.0;
            $sellerId = $data['seller_id'] ?? null;

            if (! empty($data['source_return_id']) && ! empty($data['reservation_id'])) {
                throw ValidationException::withMessages([
                    'reservation_id' => 'No se puede combinar una Nota de Crédito y una Reserva en la misma operación.',
                ]);
            }

            if (! empty($data['reservation_id'])) {
                $reservation = UnitReservation::with('items')
                    ->lockForUpdate()
                    ->findOrFail($data['reservation_id']);

                if ($reservation->status !== 'ACTIVA') {
                    throw ValidationException::withMessages([
                        'reservation_id' => "La reserva {$reservation->code} no está activa ({$reservation->status}).",
                    ]);
                }

                if ((int) $reservation->branch_id !== (int) $branch->id) {
                    throw ValidationException::withMessages([
                        'reservation_id' => "La reserva {$reservation->code} pertenece a otra sucursal.",
                    ]);
                }

                $reservationUnitIds = $reservation->items->pluck('inventory_unit_id')->map(fn ($id) => (int) $id)->all();
                $requestedUnitIds = array_map('intval', array_column($data['items'], 'inventory_unit_id'));
                sort($reservationUnitIds);
                $sortedRequested = $requestedUnitIds;
                sort($sortedRequested);

                if ($reservationUnitIds !== $sortedRequested) {
                    throw ValidationException::withMessages([
                        'items' => "La venta debe incluir exactamente los equipos apartados en la reserva {$reservation->code}.",
                    ]);
                }

                $reservationDepositAmount = round((float) $reservation->deposit_amount, 2);
                if (! $sellerId && $reservation->seller_id) {
                    $sellerId = $reservation->seller_id;
                }
            }

            if (! empty($data['source_return_id'])) {
                $sourceReturn = SaleReturn::with(['sale', 'inventoryExit'])
                    ->lockForUpdate()
                    ->findOrFail($data['source_return_id']);

                if ($sourceReturn->refund_method !== 'NOTA_CREDITO' || $sourceReturn->status !== 'COMPLETADO') {
                    throw ValidationException::withMessages([
                        'source_return_id' => "La devolución {$sourceReturn->code} no es una Nota de Crédito válida.",
                    ]);
                }

                if ($sourceReturn->consumed_by_sale_id !== null) {
                    throw ValidationException::withMessages([
                        'source_return_id' => "La Nota de Crédito {$sourceReturn->code} ya fue utilizada en otra venta.",
                    ]);
                }

                $retCurrency = strtoupper((string) ($sourceReturn->currency ?: 'BOB'));
                if ($retCurrency !== $currency) {
                    throw ValidationException::withMessages([
                        'source_return_id' => "La Nota de Crédito {$sourceReturn->code} ({$retCurrency}) no coincide con la moneda de esta sucursal ({$currency}).",
                    ]);
                }

                $warrantyClaimId = $sourceReturn->warranty_claim_id;
                $creditNoteAmount = round((float) $sourceReturn->refund_amount, 2);

                if (! $sellerId) {
                    $sellerId = $sourceReturn->sale?->seller_id
                        ?? $sourceReturn->sale?->user_id
                        ?? $sourceReturn->inventoryExit?->user_id;
                }
            }

            $sellerId = $sellerId ?? auth()->id();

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

            // Resolución, sincronización o auto-registro transparente de Cliente + snapshot de facturación
            $requiresInvoice = (bool) ($data['requires_invoice'] ?? false);
            $invoiceTaxId = isset($data['invoice_tax_id']) && trim((string) $data['invoice_tax_id']) !== '' ? trim((string) $data['invoice_tax_id']) : null;
            $invoiceBusinessName = isset($data['invoice_business_name']) && trim((string) $data['invoice_business_name']) !== '' ? trim((string) $data['invoice_business_name']) : null;
            $invoiceEmail = isset($data['invoice_email']) && trim((string) $data['invoice_email']) !== '' ? trim((string) $data['invoice_email']) : null;

            $rawName = isset($data['customer_name']) && trim((string) $data['customer_name']) !== ''
                ? trim((string) $data['customer_name'])
                : ($sourceReturn?->customer_name ?: null);
            $rawDoc = isset($data['customer_document']) && trim((string) $data['customer_document']) !== ''
                ? trim((string) $data['customer_document'])
                : ($sourceReturn?->customer_document ?: null);
            $rawPhone = isset($data['customer_phone']) && trim((string) $data['customer_phone']) !== ''
                ? trim((string) $data['customer_phone'])
                : ($sourceReturn?->customer_phone ?: null);
            $rawEmail = isset($data['customer_email']) && trim((string) $data['customer_email']) !== ''
                ? trim((string) $data['customer_email'])
                : null;

            $normDoc = Customer::normalizeDocumentNumber($rawDoc);
            $normComp = Customer::normalizeComplement($data['customer_document_complement'] ?? null);
            $normExt = Customer::normalizeExtension($data['customer_document_extension'] ?? null);

            $customer = null;
            if (! empty($data['customer_id'])) {
                $customer = Customer::find($data['customer_id']);
                if ($customer) {
                    $customerUpdates = [];
                    if ($rawPhone && $rawPhone !== $customer->phone) {
                        $customerUpdates['phone'] = $rawPhone;
                    }
                    if ($rawEmail && $rawEmail !== $customer->email) {
                        $customerUpdates['email'] = $rawEmail;
                    }
                    if ($normComp && ! $customer->document_complement) {
                        $customerUpdates['document_complement'] = $normComp;
                    }
                    if ($normExt && ! $customer->document_extension) {
                        $customerUpdates['document_extension'] = $normExt;
                    }
                    if ($requiresInvoice) {
                        $customerUpdates['requires_invoice'] = true;
                        if ($invoiceTaxId) {
                            $customerUpdates['tax_id'] = $invoiceTaxId;
                        }
                        if ($invoiceBusinessName) {
                            $customerUpdates['business_name'] = $invoiceBusinessName;
                        }
                        if ($invoiceEmail) {
                            $customerUpdates['tax_email'] = $invoiceEmail;
                        }
                    }
                    if (! empty($customerUpdates)) {
                        $customer->update($customerUpdates);
                    }
                }
            } elseif ($normDoc !== '') {
                $customer = Customer::query()
                    ->whereRaw('LOWER(document_number) = ?', [strtolower($normDoc)])
                    ->whereRaw("COALESCE(LOWER(document_complement), '') = ?", [strtolower((string) ($normComp ?? ''))])
                    ->first();

                if ($customer) {
                    $customerUpdates = [];
                    if ($rawPhone && ! $customer->phone) {
                        $customerUpdates['phone'] = $rawPhone;
                    }
                    if ($rawEmail && ! $customer->email) {
                        $customerUpdates['email'] = $rawEmail;
                    }
                    if ($requiresInvoice) {
                        $customerUpdates['requires_invoice'] = true;
                        if ($invoiceTaxId) {
                            $customerUpdates['tax_id'] = $invoiceTaxId;
                        }
                        if ($invoiceBusinessName) {
                            $customerUpdates['business_name'] = $invoiceBusinessName;
                        }
                        if ($invoiceEmail) {
                            $customerUpdates['tax_email'] = $invoiceEmail;
                        }
                    }
                    if (! empty($customerUpdates)) {
                        $customer->update($customerUpdates);
                    }
                } elseif ($rawName) {
                    $customer = Customer::create([
                        'document_type' => strtoupper((string) ($data['customer_document_type'] ?? ($currency === 'PEN' ? 'DNI' : 'CI'))),
                        'document_number' => $normDoc,
                        'document_complement' => $normComp,
                        'document_extension' => $normExt,
                        'full_name' => $rawName,
                        'phone' => $rawPhone,
                        'email' => $rawEmail,
                        'country' => $currency === 'PEN' ? 'PE' : 'BO',
                        'city' => $branch->city,
                        'customer_type' => 'PERSONA',
                        'requires_invoice' => $requiresInvoice,
                        'tax_id' => $invoiceTaxId,
                        'business_name' => $invoiceBusinessName,
                        'tax_email' => $invoiceEmail,
                        'is_active' => true,
                        'created_by' => auth()->id(),
                    ]);
                }
            }

            $snapshotName = $rawName ?: $customer?->full_name;
            $snapshotPhone = $rawPhone ?: $customer?->phone;
            if ($normDoc !== '') {
                $snapshotDoc = $normDoc
                    . ($normComp ? "-{$normComp}" : '')
                    . ($normExt ? " {$normExt}" : '');
            } else {
                $snapshotDoc = $customer?->formatted_document ?: $rawDoc;
            }

            $sale = Sale::create([
                'code' => $code,
                'branch_id' => $branch->id,
                'user_id' => auth()->id(),
                'seller_id' => $sellerId,
                'source_return_id' => $sourceReturn?->id,
                'warranty_claim_id' => $warrantyClaimId,
                'reservation_id' => $reservation?->id,
                'customer_id' => $customer?->id,
                'sale_date' => $saleDate,
                'currency' => $currency,
                'customer_name' => $snapshotName,
                'customer_document' => $snapshotDoc,
                'customer_phone' => $snapshotPhone,
                'requires_invoice' => $requiresInvoice,
                'invoice_tax_id' => $requiresInvoice ? $invoiceTaxId : null,
                'invoice_business_name' => $requiresInvoice ? $invoiceBusinessName : null,
                'invoice_email' => $requiresInvoice ? $invoiceEmail : null,
                'payment_method' => $data['payment_method'],
                'payment_reference' => $data['payment_reference'] ?? null,
                'payment_breakdown' => $paymentBreakdown,
                'subtotal' => 0,
                'discount' => 0,
                'credit_note_amount' => 0,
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

                $isReservedForThisSale = $reservation !== null && $unit->status === 'RESERVADO' && in_array((int) $unit->id, $reservationUnitIds, true);
                if (! $isReservedForThisSale && (! in_array($unit->status, self::SELLABLE_STATUSES, true) || ! $unit->is_approved)) {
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
            $finalPaymentMethod = $data['payment_method'];
            $finalPaymentBreakdown = $paymentBreakdown;
            $appliedCredit = 0.0;
            $notes = $sale->notes;

            if ($sourceReturn !== null) {
                if ($total + 0.001 < $creditNoteAmount) {
                    throw ValidationException::withMessages([
                        'source_return_id' => "El total de la nueva venta ({$total}) no puede ser menor al monto de la Nota de Crédito ({$creditNoteAmount}). Para devoluciones parciales de efectivo usa el módulo de Devoluciones.",
                    ]);
                }

                $appliedCredit = $creditNoteAmount;
                $diffToPay = round($total - $appliedCredit, 2);

                if ($diffToPay <= 0.01) {
                    $finalPaymentMethod = 'NOTA_CREDITO';
                    $finalPaymentBreakdown = [[
                        'method' => 'NOTA_CREDITO',
                        'amount' => $appliedCredit,
                        'reference' => $sourceReturn->code,
                    ]];
                } elseif ($finalPaymentMethod === 'MIXTO' && $finalPaymentBreakdown !== null) {
                    // Asegurar que el desglose incluya la NOTA_CREDITO y sume el total exacto
                    $hasCreditRow = collect($finalPaymentBreakdown)->contains(fn ($r) => $r['method'] === 'NOTA_CREDITO');
                    if (! $hasCreditRow) {
                        array_unshift($finalPaymentBreakdown, [
                            'method' => 'NOTA_CREDITO',
                            'amount' => $appliedCredit,
                            'reference' => $sourceReturn->code,
                        ]);
                    }
                    $breakdownSum = round(array_sum(array_column($finalPaymentBreakdown, 'amount')), 2);
                    if (abs($breakdownSum - $total) > 0.01) {
                        throw ValidationException::withMessages([
                            'payment_breakdown' => "La suma del desglose ({$breakdownSum}) debe coincidir con el total ({$total}).",
                        ]);
                    }
                } else {
                    // Pago único de la diferencia (ej. EFECTIVO o QR) -> se guarda como MIXTO con NOTA_CREDITO + diferencia real
                    $diffMethod = in_array($finalPaymentMethod, ['EFECTIVO', 'QR', 'TRANSFERENCIA', 'TARJETA'], true)
                        ? $finalPaymentMethod
                        : 'EFECTIVO';
                    $finalPaymentMethod = 'MIXTO';
                    $finalPaymentBreakdown = [
                        [
                            'method' => 'NOTA_CREDITO',
                            'amount' => $appliedCredit,
                            'reference' => $sourceReturn->code,
                        ],
                        [
                            'method' => $diffMethod,
                            'amount' => $diffToPay,
                            'reference' => $data['payment_reference'] ?? null,
                        ],
                    ];
                }

                $sourceReturn->update(['consumed_by_sale_id' => $sale->id]);
            } elseif ($reservation !== null) {
                if ($total + 0.001 < $reservationDepositAmount) {
                    throw ValidationException::withMessages([
                        'reservation_id' => "El total de la venta ({$total}) no puede ser menor al adelanto de reserva ({$reservationDepositAmount}).",
                    ]);
                }

                $diffToPay = round($total - $reservationDepositAmount, 2);
                if ($diffToPay <= 0.01) {
                    $finalPaymentMethod = 'ADELANTO_RESERVA';
                    $finalPaymentBreakdown = [[
                        'method' => 'ADELANTO_RESERVA',
                        'amount' => $reservationDepositAmount,
                        'reference' => $reservation->code,
                    ]];
                } elseif ($finalPaymentMethod === 'MIXTO' && $finalPaymentBreakdown !== null) {
                    $hasResRow = collect($finalPaymentBreakdown)->contains(fn ($r) => $r['method'] === 'ADELANTO_RESERVA');
                    if (! $hasResRow) {
                        array_unshift($finalPaymentBreakdown, [
                            'method' => 'ADELANTO_RESERVA',
                            'amount' => $reservationDepositAmount,
                            'reference' => $reservation->code,
                        ]);
                    }
                    $breakdownSum = round(array_sum(array_column($finalPaymentBreakdown, 'amount')), 2);
                    if (abs($breakdownSum - $total) > 0.01) {
                        throw ValidationException::withMessages([
                            'payment_breakdown' => "La suma del desglose ({$breakdownSum}) debe coincidir con el total ({$total}).",
                        ]);
                    }
                } else {
                    $diffMethod = in_array($finalPaymentMethod, ['EFECTIVO', 'QR', 'TRANSFERENCIA', 'TARJETA'], true)
                        ? $finalPaymentMethod
                        : 'EFECTIVO';
                    $finalPaymentMethod = 'MIXTO';
                    $finalPaymentBreakdown = [
                        [
                            'method' => 'ADELANTO_RESERVA',
                            'amount' => $reservationDepositAmount,
                            'reference' => $reservation->code,
                        ],
                        [
                            'method' => $diffMethod,
                            'amount' => $diffToPay,
                            'reference' => $data['payment_reference'] ?? null,
                        ],
                    ];
                }

                $reservation->update([
                    'status' => 'CONVERTIDA',
                    'converted_sale_id' => $sale->id,
                ]);
            } elseif ($finalPaymentBreakdown !== null) {
                $breakdownSum = round(array_sum(array_column($finalPaymentBreakdown, 'amount')), 2);
                if (abs($breakdownSum - $total) > 0.01) {
                    throw ValidationException::withMessages([
                        'payment_breakdown' => "La suma del desglose de pago mixto ({$breakdownSum}) debe coincidir con el total ({$total}).",
                    ]);
                }
            }

            $sale->update([
                'payment_method' => $finalPaymentMethod,
                'payment_breakdown' => $finalPaymentBreakdown,
                'subtotal' => round($subtotal, 2),
                'discount' => $discount,
                'credit_note_amount' => $appliedCredit,
                'reservation_deposit_amount' => $reservationDepositAmount,
                'total' => $total,
                'notes' => $notes,
            ]);

            $sale->load([
                'branch',
                'user:id,name,surname,email',
                'seller:id,name,surname,email',
                'sourceReturn:id,code,refund_amount,currency',
                'warrantyClaim:id,code',
                'customer:id,document_type,document_number,document_complement,document_extension,full_name,phone,requires_invoice,tax_id,business_name',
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
            'seller:id,name,surname,email',
            'sourceReturn:id,code,refund_amount,currency',
            'warrantyClaim:id,code',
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
     * Generar Boleta de Venta y Garantía en formato PDF (inline o descarga).
     */
    public function pdf(Request $request, Sale $sale): Response
    {
        $restrictedBranchId = $this->restrictedBranchId();
        if ($restrictedBranchId !== null && (int) $sale->branch_id !== $restrictedBranchId) {
            abort(403, 'No tienes permiso para ver ventas de otra sucursal.');
        }

        $sale->load([
            'branch',
            'user:id,name,surname,email',
            'seller:id,name,surname,email',
            'sourceReturn:id,code,refund_amount,currency',
            'warrantyClaim:id,code',
            'items.inventoryUnit.product.brand',
            'items.inventoryUnit.product.category',
            'items.inventoryUnit.variant',
        ]);

        $currencyCode = strtoupper((string) ($sale->currency ?: ($sale->branch?->currency ?: 'BOB')));
        $currencySymbol = $currencyCode === 'PEN' ? 'S/' : 'Bs.';

        $paymentLabels = [
            'EFECTIVO' => 'Efectivo',
            'QR' => 'Pago QR',
            'TRANSFERENCIA' => 'Transferencia',
            'TARJETA' => 'Tarjeta',
            'MIXTO' => 'Pago Mixto',
            'NOTA_CREDITO' => 'Nota de Crédito',
            'ADELANTO_RESERVA' => 'Adelanto Reserva',
        ];

        $sellerUser = $sale->seller ?? $sale->user;
        $sellerName = $sellerUser ? trim($sellerUser->name . ' ' . ($sellerUser->surname ?? '')) : '—';
        $cashierName = $sale->user ? trim($sale->user->name . ' ' . ($sale->user->surname ?? '')) : null;

        $formattedSaleDate = $sale->sale_date
            ? $sale->sale_date->format('d/m/Y')
            : ($sale->created_at ? $sale->created_at->format('d/m/Y') : now()->format('d/m/Y'));

        $items = $sale->items->map(function (SaleItem $item) {
            $unit = $item->inventoryUnit;
            $product = $unit?->product;
            $variant = $unit?->variant;

            $brand = $product?->brand?->name ? trim($product->brand->name) : '';
            $model = $product?->model_name ? trim($product->model_name) : 'Equipo';
            $title = trim($brand . ' ' . $model);

            $ram = $variant?->ram_gb ? "{$variant->ram_gb}GB RAM" : null;
            $storage = $variant
                ? trim(implode(' ', array_filter([$variant->storage_capacity, $variant->storage_type])))
                : null;
            $specs = implode(' • ', array_filter([
                $variant?->cpu,
                $ram,
                $storage ?: null,
                $variant?->gpu,
            ]));

            $expires = $item->warranty_expires_at
                ? Carbon::parse($item->warranty_expires_at)->format('d/m/Y')
                : null;

            return [
                'title' => $title,
                'serial' => $unit?->serial ?: '—',
                'grade' => $unit?->condition_grade ?: '—',
                'specs' => $specs,
                'notes' => $item->notes,
                'warranty_months' => (int) ($item->warranty_months ?? 0),
                'battery_warranty_months' => (int) ($item->battery_warranty_months ?? 0),
                'warranty_expires' => $expires,
                'sale_price' => (float) $item->sale_price,
            ];
        })->values()->all();

        $paymentBreakdown = collect(is_array($sale->payment_breakdown) ? $sale->payment_breakdown : [])
            ->map(function ($entry) use ($paymentLabels) {
                $m = strtoupper((string) ($entry['method'] ?? 'EFECTIVO'));

                return [
                    'method' => $m,
                    'label' => $paymentLabels[$m] ?? $m,
                    'amount' => (float) ($entry['amount'] ?? 0),
                    'reference' => $entry['reference'] ?? null,
                ];
            })
            ->values()
            ->all();

        $logoSvg = '<svg xmlns="http://www.w3.org/2000/svg" width="48" height="48" viewBox="0 0 48 48">'
            . '<g transform="translate(1.6 42.5) scale(0.042 -0.042)">'
            . '<path fill="#00a0f0" d="M844.613 343.752c-186.757-147.823-435.317-147.823-622.052 0-17.565 14.782-20.934 38.304-8.695 50.586v0c12.282 12.282 33.825 10.435 49.108-2.435 163.714-128.258 377.427-128.258 541.162 0 15.217 12.869 36.804 14.717 49.086 2.435v0c12.326-12.282 8.956-35.804-8.609-50.586zM340.515 751.526v0c-82.193 0-148.823-66.63-148.823-148.823v0 0c0-82.193 66.63-148.823 148.823-148.823v0 0c82.193 0 148.823 66.63 148.823 148.823v0 0c0 82.193-66.63 148.823-148.823 148.823v0zM340.515 625.572c-64.955 1.152-75.238-64.412-75.238-22.869 0 41.553 33.685 75.238 75.238 75.238s75.238-33.685 75.238-75.238v0c0-41.543-10.304 21.695-75.238 22.869zM726.68 751.526v0c-82.188-0.012-148.811-66.635-148.823-148.822v-0.001c0.012-82.195 66.648-148.823 148.845-148.823v0c82.193 0 148.823 66.63 148.823 148.823v0 0c0 82.193-66.63 148.823-148.823 148.823-0.008 0-0.015 0-0.023 0h0.001zM726.68 625.572c-64.955 1.152-75.238-64.412-75.238-22.869 0 41.553 33.685 75.238 75.238 75.238s75.238-33.685 75.238-75.238v0c0-41.543-10.304 21.695-75.238 22.869zM1012.479 960h-957.784c-30.192-0.037-54.657-24.502-54.694-54.691v-796.313c0.086-30.155 24.533-54.571 54.691-54.608h440.885v-52.412h-326.732c-0.252 0.007-0.549 0.011-0.846 0.011-18.201 0-32.956-14.755-32.956-32.956s14.755-32.956 32.956-32.956c0.298 0 0.594 0.004 0.89 0.012l-0.044-0.001h729.506c0.252-0.007 0.549-0.011 0.846-0.011 18.201 0 32.956 14.755 32.956 32.956s-14.755 32.956-32.956 32.956c-0.298 0-0.594-0.004-0.89-0.012l0.044 0.001h-326.732v52.412h440.86c30.192 0.037 54.657 24.502 54.694 54.691v796.226c-0.037 30.192-24.502 54.657-54.691 54.694h-0.004zM1023.696 108.996c0-6.195-5.022-11.217-11.217-11.217v0h-957.784c-6.19 0.012-11.205 5.027-11.217 11.216v796.31c0.012 6.19 5.027 11.205 11.216 11.217h957.785c6.195 0 11.217-5.022 11.217-11.217v0z"/>'
            . '</g></svg>';

        $pdf = Pdf::loadView('pdf.sale-warranty-receipt', [
            'sale' => $sale,
            'currencyCode' => $currencyCode,
            'currencySymbol' => $currencySymbol,
            'paymentMethodLabel' => $paymentLabels[$sale->payment_method] ?? $sale->payment_method,
            'sellerName' => $sellerName,
            'cashierName' => $cashierName,
            'formattedSaleDate' => $formattedSaleDate,
            'items' => $items,
            'paymentBreakdown' => $paymentBreakdown,
            'logoDataUri' => 'data:image/svg+xml;base64,' . base64_encode($logoSvg),
            'barcodeDataUri' => Code128Barcode::toDataUri($sale->code, 34, '#0f172a'),
            'generatedAt' => now()->timezone('America/La_Paz')->format('d/m/Y H:i'),
        ])->setPaper('a4', 'portrait');

        $safeCode = preg_replace('/[^A-Za-z0-9_-]/', '-', $sale->code) ?: ('venta-' . $sale->id);
        $filename = "Boleta-Garantia-{$safeCode}.pdf";
        $disposition = $request->boolean('download') ? 'attachment' : 'inline';

        return response($pdf->output(), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => "{$disposition}; filename=\"{$filename}\"",
            'Cache-Control' => 'no-store, no-cache, must-revalidate',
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

            if ($sale->source_return_id) {
                SaleReturn::where('id', $sale->source_return_id)
                    ->where('consumed_by_sale_id', $sale->id)
                    ->update(['consumed_by_sale_id' => null]);
            }

            if ($sale->reservation_id) {
                UnitReservation::where('id', $sale->reservation_id)
                    ->where('converted_sale_id', $sale->id)
                    ->update([
                        'status' => 'ACTIVA',
                        'converted_sale_id' => null,
                    ]);
            }

            $movementService = app(StockMovementService::class);

            $sale->items()->with('inventoryUnit')->get()->each(function (SaleItem $item) use ($sale, $movementService) {
                $unit = $item->inventoryUnit;
                if (! $unit) {
                    return;
                }

                $previousStatus = $unit->status;
                $restoredStatus = $sale->reservation_id
                    ? 'RESERVADO'
                    : (in_array($item->previous_status, self::SELLABLE_STATUSES, true)
                        ? $item->previous_status
                        : 'DISPONIBLE');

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
