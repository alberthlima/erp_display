<?php

namespace App\Http\Controllers;

use App\Models\Branch;
use App\Models\Customer;
use App\Models\InventoryUnit;
use App\Models\UnitReservation;
use App\Models\UnitReservationItem;
use App\Services\StockMovementService;
use App\Support\Code128Barcode;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ReservationController extends Controller
{
    private const RESERVABLE_STATUSES = ['DISPONIBLE', 'DISPONIBLE_CON_DETALLE'];
    private const MULTI_BRANCH_ROLES = ['Super-Admin', 'Gerencia General', 'Jefe de Inventario'];
    private const MIN_DEPOSIT = 50.0;
    private const DEFAULT_RESERVATION_DAYS = 15;

    private function restrictedBranchId(): ?int
    {
        $user = auth()->user();
        if (! $user || $user->hasAnyRole(self::MULTI_BRANCH_ROLES)) {
            return null;
        }

        return $user->branch_id ? (int) $user->branch_id : null;
    }

    /**
     * Listado paginado de reservas + KPIs rápidos.
     */
    public function index(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'search' => ['sometimes', 'nullable', 'string', 'max:255'],
            'branch_id' => ['sometimes', 'nullable', 'integer', 'exists:branches,id'],
            'seller_id' => ['sometimes', 'nullable', 'integer', 'exists:users,id'],
            'status' => ['sometimes', 'nullable', 'string', 'in:ACTIVA,VENCIDA,CONVERTIDA,CANCELADA'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ]);

        $branchId = $this->restrictedBranchId() ?? ($filters['branch_id'] ?? null);
        $likeOp = DB::getDriverName() === 'pgsql' ? 'ilike' : 'like';
        $today = now()->toDateString();

        $query = UnitReservation::query()
            ->with([
                'branch:id,code,name,city,currency',
                'customer:id,document_number,document_complement,document_extension,full_name,phone',
                'seller:id,name,surname',
                'user:id,name,surname',
                'convertedSale:id,code',
                'items.inventoryUnit.product.brand',
                'items.inventoryUnit.variant',
            ])
            ->withCount('items')
            ->when(! empty($branchId), fn ($q) => $q->where('branch_id', $branchId))
            ->when(! empty($filters['seller_id']), fn ($q) => $q->where('seller_id', $filters['seller_id']))
            ->when(! empty($filters['status']), function ($q) use ($filters, $today) {
                if ($filters['status'] === 'VENCIDA') {
                    $q->where('status', 'ACTIVA')->whereDate('expires_at', '<', $today);
                } else {
                    $q->where('status', $filters['status']);
                }
            })
            ->when(! empty($filters['search']), function ($q) use ($filters, $likeOp) {
                $term = trim($filters['search']);
                $q->where(function ($sq) use ($term, $likeOp) {
                    $sq->where('code', $likeOp, "%{$term}%")
                        ->orWhere('customer_name', $likeOp, "%{$term}%")
                        ->orWhere('customer_document', $likeOp, "%{$term}%")
                        ->orWhere('customer_phone', $likeOp, "%{$term}%")
                        ->orWhereHas('items.inventoryUnit', fn ($uq) => $uq->where('serial', $likeOp, "%{$term}%"));
                });
            })
            ->latest('id');

        $activeAll = UnitReservation::query()
            ->where('status', 'ACTIVA')
            ->when(! empty($branchId), fn ($q) => $q->where('branch_id', $branchId))
            ->withCount('items')
            ->get(['id', 'currency', 'total_agreed_price', 'deposit_amount', 'expires_at']);

        $expiredCount = $activeAll->filter(fn ($r) => $r->expires_at && $r->expires_at->toDateString() < $today)->count();

        return response()->json([
            'data' => $query->paginate($filters['per_page'] ?? 20),
            'stats' => [
                'active_count' => $activeAll->count(),
                'expired_count' => $expiredCount,
                'active_units' => (int) $activeAll->sum('items_count'),
                'active_deposits_bob' => round((float) $activeAll->where('currency', 'BOB')->sum('deposit_amount'), 2),
                'active_deposits_pen' => round((float) $activeAll->where('currency', 'PEN')->sum('deposit_amount'), 2),
                'active_balance_bob' => round((float) $activeAll->where('currency', 'BOB')->sum(fn ($r) => max(0, $r->total_agreed_price - $r->deposit_amount)), 2),
                'active_balance_pen' => round((float) $activeAll->where('currency', 'PEN')->sum(fn ($r) => max(0, $r->total_agreed_price - $r->deposit_amount)), 2),
            ],
        ]);
    }

    /**
     * Ver detalle de una reserva (también usado por POS al cargar ?reservation=RES-XXXX).
     */
    public function show(UnitReservation $reservation): JsonResponse
    {
        $restrictedBranchId = $this->restrictedBranchId();
        if ($restrictedBranchId !== null && (int) $reservation->branch_id !== $restrictedBranchId) {
            abort(403, 'No tienes permiso para ver reservas de otra sucursal.');
        }

        $reservation->load([
            'branch',
            'customer',
            'seller:id,name,surname,email',
            'user:id,name,surname,email',
            'cancelledBy:id,name,surname',
            'convertedSale:id,code,sale_date,total,status',
            'items.inventoryUnit.product.brand',
            'items.inventoryUnit.product.category',
            'items.inventoryUnit.variant.prices',
        ]);

        return response()->json([
            'data' => $reservation,
        ]);
    }

    /**
     * Crear nueva reserva (1 o más equipos, adelanto obligatorio >= 50, plazo default 15 días).
     */
    public function store(Request $request): JsonResponse
    {
        $restrictedBranchId = $this->restrictedBranchId();

        $data = $request->validate([
            'branch_id' => ['required', 'integer', 'exists:branches,id'],
            'reserved_date' => ['sometimes', 'nullable', 'date_format:Y-m-d', 'before_or_equal:today'],
            'expires_at' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'seller_id' => ['sometimes', 'nullable', 'integer', 'exists:users,id'],
            'customer_id' => ['sometimes', 'nullable', 'integer', 'exists:customers,id'],
            'customer_name' => ['required', 'string', 'max:150'],
            'customer_document' => ['sometimes', 'nullable', 'string', 'max:50'],
            'customer_phone' => ['sometimes', 'nullable', 'string', 'max:50'],
            'deposit_amount' => ['required', 'numeric', 'min:' . self::MIN_DEPOSIT],
            'deposit_method' => ['required', 'string', 'in:EFECTIVO,QR,TRANSFERENCIA,TARJETA'],
            'deposit_reference' => ['sometimes', 'nullable', 'string', 'max:120'],
            'notes' => ['sometimes', 'nullable', 'string', 'max:1000'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.inventory_unit_id' => ['required', 'integer', 'exists:inventory_units,id'],
            'items.*.agreed_price' => ['sometimes', 'nullable', 'numeric', 'min:0'],
            'items.*.notes' => ['sometimes', 'nullable', 'string', 'max:255'],
        ]);

        if ($restrictedBranchId !== null && (int) $data['branch_id'] !== $restrictedBranchId) {
            throw ValidationException::withMessages([
                'branch_id' => 'Solo puedes registrar reservas en tu sucursal asignada.',
            ]);
        }

        $unitIds = array_column($data['items'], 'inventory_unit_id');
        if (count($unitIds) !== count(array_unique($unitIds))) {
            throw ValidationException::withMessages([
                'items' => 'Un mismo equipo no puede repetirse dos veces en la misma reserva.',
            ]);
        }

        return DB::transaction(function () use ($data) {
            $branch = Branch::findOrFail($data['branch_id']);
            $currency = strtoupper((string) ($branch->currency ?: 'BOB'));
            $reservedDate = $data['reserved_date'] ?? now()->toDateString();
            $expiresAt = ! empty($data['expires_at'])
                ? $data['expires_at']
                : Carbon::createFromFormat('Y-m-d', $reservedDate)->addDays(self::DEFAULT_RESERVATION_DAYS)->toDateString();

            if ($expiresAt < $reservedDate) {
                throw ValidationException::withMessages([
                    'expires_at' => 'La fecha límite de reserva no puede ser anterior a la fecha de reserva.',
                ]);
            }

            $year = Carbon::createFromFormat('Y-m-d', $reservedDate)->format('Y');
            $nextNumber = (UnitReservation::withTrashed()->where('code', 'like', "RES-{$year}-%")->count()) + 1;
            $code = sprintf('RES-%s-%04d', $year, $nextNumber);
            while (UnitReservation::withTrashed()->where('code', $code)->exists()) {
                $nextNumber++;
                $code = sprintf('RES-%s-%04d', $year, $nextNumber);
            }

            // Resolver o auto-crear cliente
            $rawName = trim($data['customer_name']);
            $rawDoc = isset($data['customer_document']) && trim((string) $data['customer_document']) !== ''
                ? trim((string) $data['customer_document'])
                : null;
            $rawPhone = isset($data['customer_phone']) && trim((string) $data['customer_phone']) !== ''
                ? trim((string) $data['customer_phone'])
                : null;
            $normDoc = Customer::normalizeDocumentNumber($rawDoc);

            $customer = null;
            if (! empty($data['customer_id'])) {
                $customer = Customer::find($data['customer_id']);
            } elseif ($normDoc !== '') {
                $customer = Customer::query()
                    ->whereRaw('LOWER(document_number) = ?', [strtolower($normDoc)])
                    ->first();
                if (! $customer) {
                    $customer = Customer::create([
                        'document_type' => $currency === 'PEN' ? 'DNI' : 'CI',
                        'document_number' => $normDoc,
                        'full_name' => $rawName,
                        'phone' => $rawPhone,
                        'country' => $currency === 'PEN' ? 'PE' : 'BO',
                        'city' => $branch->city,
                        'customer_type' => 'PERSONA',
                        'is_active' => true,
                        'created_by' => auth()->id(),
                    ]);
                }
            }

            $reservation = UnitReservation::create([
                'code' => $code,
                'branch_id' => $branch->id,
                'customer_id' => $customer?->id,
                'seller_id' => $data['seller_id'] ?? auth()->id(),
                'user_id' => auth()->id(),
                'customer_name' => $rawName,
                'customer_document' => $rawDoc ?: $customer?->formatted_document,
                'customer_phone' => $rawPhone ?: $customer?->phone,
                'currency' => $currency,
                'total_agreed_price' => 0,
                'deposit_amount' => round((float) $data['deposit_amount'], 2),
                'deposit_method' => strtoupper((string) $data['deposit_method']),
                'deposit_reference' => isset($data['deposit_reference']) && trim((string) $data['deposit_reference']) !== ''
                    ? trim((string) $data['deposit_reference'])
                    : null,
                'reserved_date' => $reservedDate,
                'expires_at' => $expiresAt,
                'status' => 'ACTIVA',
                'notes' => isset($data['notes']) && trim((string) $data['notes']) !== '' ? trim((string) $data['notes']) : null,
            ]);

            $totalAgreed = 0.0;
            $movementService = app(StockMovementService::class);

            foreach ($data['items'] as $item) {
                $unit = InventoryUnit::with(['variant.prices', 'branch'])
                    ->lockForUpdate()
                    ->findOrFail($item['inventory_unit_id']);

                if ((int) $unit->branch_id !== (int) $branch->id) {
                    throw ValidationException::withMessages([
                        'items' => "El equipo {$unit->serial} no pertenece a la sucursal {$branch->name}.",
                    ]);
                }

                if (! in_array($unit->status, self::RESERVABLE_STATUSES, true) || ! $unit->is_approved) {
                    throw ValidationException::withMessages([
                        'items' => "El equipo {$unit->serial} no está disponible y aprobado para reservar.",
                    ]);
                }

                $agreedPrice = array_key_exists('agreed_price', $item) && $item['agreed_price'] !== null && (float) $item['agreed_price'] > 0
                    ? round((float) $item['agreed_price'], 2)
                    : round((float) ($unit->effectivePrice() ?? 0), 2);

                if ($agreedPrice <= 0) {
                    throw ValidationException::withMessages([
                        'items' => "Debes indicar un precio acordado mayor a 0 para el equipo {$unit->serial}.",
                    ]);
                }

                $previousStatus = $unit->status;
                UnitReservationItem::create([
                    'reservation_id' => $reservation->id,
                    'inventory_unit_id' => $unit->id,
                    'previous_status' => $previousStatus,
                    'agreed_price' => $agreedPrice,
                    'notes' => $item['notes'] ?? null,
                ]);

                $totalAgreed += $agreedPrice;
                $unit->update(['status' => 'RESERVADO']);

                $movementService->recordMovement(
                    unit: $unit,
                    movementType: 'RESERVA_CREADA',
                    toStatus: 'RESERVADO',
                    fromStatus: $previousStatus,
                    fromBranchId: $branch->id,
                    toBranchId: $branch->id,
                    userId: auth()->id(),
                    reference: $reservation,
                    notes: "Reserva {$reservation->code} — Cliente: {$rawName} — Adelanto: {$currency} {$reservation->deposit_amount} (Vence: {$expiresAt})"
                );
            }

            $deposit = round((float) $data['deposit_amount'], 2);
            if ($deposit >= $totalAgreed) {
                throw ValidationException::withMessages([
                    'deposit_amount' => "El adelanto ({$deposit}) debe ser menor al precio total ({$totalAgreed}). Si el cliente paga el 100%, regístralo como venta directa en el POS.",
                ]);
            }

            $reservation->update(['total_agreed_price' => round($totalAgreed, 2)]);

            $reservation->load([
                'branch',
                'customer',
                'seller:id,name,surname',
                'user:id,name,surname',
                'items.inventoryUnit.product.brand',
                'items.inventoryUnit.variant',
            ]);

            return response()->json([
                'message' => "Reserva {$reservation->code} registrada correctamente.",
                'data' => $reservation,
            ], 201);
        });
    }

    /**
     * Extender plazo de una reserva activa.
     */
    public function extend(Request $request, UnitReservation $reservation): JsonResponse
    {
        $restrictedBranchId = $this->restrictedBranchId();
        if ($restrictedBranchId !== null && (int) $reservation->branch_id !== $restrictedBranchId) {
            abort(403, 'No tienes permiso para modificar reservas de otra sucursal.');
        }

        if ($reservation->status !== 'ACTIVA') {
            throw ValidationException::withMessages([
                'status' => "La reserva {$reservation->code} ya no está activa ({$reservation->status}).",
            ]);
        }

        $data = $request->validate([
            'expires_at' => ['required', 'date_format:Y-m-d', 'after_or_equal:' . $reservation->reserved_date->toDateString()],
            'notes' => ['sometimes', 'nullable', 'string', 'max:1000'],
        ]);

        $reservation->update([
            'expires_at' => $data['expires_at'],
            'notes' => array_key_exists('notes', $data) && trim((string) $data['notes']) !== ''
                ? trim((string) $data['notes'])
                : $reservation->notes,
        ]);

        return response()->json([
            'message' => "Plazo de {$reservation->code} actualizado hasta {$data['expires_at']}.",
            'data' => $reservation->fresh(['branch', 'seller:id,name,surname', 'items.inventoryUnit.product.brand']),
        ]);
    }

    /**
     * Cancelar reserva, liberar todos los equipos y registrar devolución del adelanto.
     */
    public function cancel(Request $request, UnitReservation $reservation): JsonResponse
    {
        $restrictedBranchId = $this->restrictedBranchId();
        if ($restrictedBranchId !== null && (int) $reservation->branch_id !== $restrictedBranchId) {
            abort(403, 'No tienes permiso para cancelar reservas de otra sucursal.');
        }

        if ($reservation->status !== 'ACTIVA') {
            throw ValidationException::withMessages([
                'status' => "La reserva {$reservation->code} ya no está activa ({$reservation->status}).",
            ]);
        }

        $data = $request->validate([
            'refund_method' => ['required', 'string', 'in:EFECTIVO,QR,TRANSFERENCIA,TARJETA'],
            'refund_date' => ['sometimes', 'nullable', 'date_format:Y-m-d', 'before_or_equal:today'],
            'cancel_reason' => ['required', 'string', 'max:500'],
        ]);

        $refundDate = $data['refund_date'] ?? now()->toDateString();

        DB::transaction(function () use ($reservation, $data, $refundDate) {
            $reservation->update([
                'status' => 'CANCELADA',
                'refund_amount' => round((float) $reservation->deposit_amount, 2),
                'refund_method' => strtoupper((string) $data['refund_method']),
                'refund_date' => $refundDate,
                'cancelled_at' => now(),
                'cancelled_by' => auth()->id(),
                'cancel_reason' => trim($data['cancel_reason']),
            ]);

            $movementService = app(StockMovementService::class);

            $reservation->items()->with('inventoryUnit')->get()->each(function (UnitReservationItem $item) use ($reservation, $movementService, $data) {
                $unit = $item->inventoryUnit;
                if (! $unit) {
                    return;
                }

                $prevStatus = $unit->status;
                $restoredStatus = in_array($item->previous_status, self::RESERVABLE_STATUSES, true)
                    ? $item->previous_status
                    : 'DISPONIBLE';

                $unit->update(['status' => $restoredStatus]);

                $movementService->recordMovement(
                    unit: $unit,
                    movementType: 'RESERVA_CANCELADA',
                    toStatus: $restoredStatus,
                    fromStatus: $prevStatus,
                    fromBranchId: $reservation->branch_id,
                    toBranchId: $reservation->branch_id,
                    userId: auth()->id(),
                    reference: $reservation,
                    notes: "Reserva {$reservation->code} cancelada (adelanto devuelto por {$data['refund_method']}) — Motivo: " . trim($data['cancel_reason'])
                );
            });
        });

        return response()->json([
            'message' => "Reserva {$reservation->code} cancelada. Equipos liberados y devolución de adelanto registrada.",
            'data' => $reservation->fresh(['branch', 'items.inventoryUnit.product.brand']),
        ]);
    }

    /**
     * Comprobante PDF de Reserva (Boleta de Apartado con logo SVG y código de barras).
     */
    public function pdf(Request $request, UnitReservation $reservation): Response
    {
        $restrictedBranchId = $this->restrictedBranchId();
        if ($restrictedBranchId !== null && (int) $reservation->branch_id !== $restrictedBranchId) {
            abort(403, 'No tienes permiso para ver reservas de otra sucursal.');
        }

        $reservation->load([
            'branch',
            'seller:id,name,surname',
            'user:id,name,surname',
            'items.inventoryUnit.product.brand',
            'items.inventoryUnit.variant',
        ]);

        $currencyCode = strtoupper((string) ($reservation->currency ?: ($reservation->branch?->currency ?: 'BOB')));
        $currencySymbol = $currencyCode === 'PEN' ? 'S/' : 'Bs.';

        $paymentLabels = [
            'EFECTIVO' => 'Efectivo',
            'QR' => 'Pago QR',
            'TRANSFERENCIA' => 'Transferencia',
            'TARJETA' => 'Tarjeta',
        ];

        $sellerUser = $reservation->seller ?? $reservation->user;
        $sellerName = $sellerUser ? trim($sellerUser->name . ' ' . ($sellerUser->surname ?? '')) : '—';

        $items = $reservation->items->map(function (UnitReservationItem $item) {
            $unit = $item->inventoryUnit;
            $product = $unit?->product;
            $variant = $unit?->variant;
            $title = trim(($product?->brand?->name ?? '') . ' ' . ($product?->model_name ?? 'Equipo'));
            $ram = $variant?->ram_gb ? "{$variant->ram_gb}GB RAM" : null;
            $storage = $variant
                ? trim(implode(' ', array_filter([$variant->storage_capacity, $variant->storage_type])))
                : null;
            $specs = implode(' • ', array_filter([$variant?->cpu, $ram, $storage ?: null, $variant?->gpu]));

            return [
                'title' => $title,
                'serial' => $unit?->serial ?: '—',
                'grade' => $unit?->condition_grade ?: '—',
                'specs' => $specs,
                'agreed_price' => (float) $item->agreed_price,
            ];
        })->values()->all();

        $logoSvg = '<svg xmlns="http://www.w3.org/2000/svg" width="48" height="48" viewBox="0 0 48 48">'
            . '<g transform="translate(1.6 42.5) scale(0.042 -0.042)">'
            . '<path fill="#00a0f0" d="M844.613 343.752c-186.757-147.823-435.317-147.823-622.052 0-17.565 14.782-20.934 38.304-8.695 50.586v0c12.282 12.282 33.825 10.435 49.108-2.435 163.714-128.258 377.427-128.258 541.162 0 15.217 12.869 36.804 14.717 49.086 2.435v0c12.326-12.282 8.956-35.804-8.609-50.586zM340.515 751.526v0c-82.193 0-148.823-66.63-148.823-148.823v0 0c0-82.193 66.63-148.823 148.823-148.823v0 0c82.193 0 148.823 66.63 148.823 148.823v0 0c0 82.193-66.63 148.823-148.823 148.823v0zM340.515 625.572c-64.955 1.152-75.238-64.412-75.238-22.869 0 41.553 33.685 75.238 75.238 75.238s75.238-33.685 75.238-75.238v0c0-41.543-10.304 21.695-75.238 22.869zM726.68 751.526v0c-82.188-0.012-148.811-66.635-148.823-148.822v-0.001c0.012-82.195 66.648-148.823 148.845-148.823v0c82.193 0 148.823 66.63 148.823 148.823v0 0c0 82.193-66.63 148.823-148.823 148.823-0.008 0-0.015 0-0.023 0h0.001zM726.68 625.572c-64.955 1.152-75.238-64.412-75.238-22.869 0 41.553 33.685 75.238 75.238 75.238s75.238-33.685 75.238-75.238v0c0-41.543-10.304 21.695-75.238 22.869zM1012.479 960h-957.784c-30.192-0.037-54.657-24.502-54.694-54.691v-796.313c0.086-30.155 24.533-54.571 54.691-54.608h440.885v-52.412h-326.732c-0.252 0.007-0.549 0.011-0.846 0.011-18.201 0-32.956-14.755-32.956-32.956s14.755-32.956 32.956-32.956c0.298 0 0.594 0.004 0.89 0.012l-0.044-0.001h729.506c0.252-0.007 0.549-0.011 0.846-0.011 18.201 0 32.956 14.755 32.956 32.956s-14.755 32.956-32.956 32.956c-0.298 0-0.594-0.004-0.89-0.012l0.044 0.001h-326.732v52.412h440.86c30.192 0.037 54.657 24.502 54.694 54.691v796.226c-0.037 30.192-24.502 54.657-54.691 54.694h-0.004zM1023.696 108.996c0-6.195-5.022-11.217-11.217-11.217v0h-957.784c-6.19 0.012-11.205 5.027-11.217 11.216v796.31c0.012 6.19 5.027 11.205 11.216 11.217h957.785c6.195 0 11.217-5.022 11.217-11.217v0z"/>'
            . '</g></svg>';

        $pdf = Pdf::loadView('pdf.reservation-receipt', [
            'reservation' => $reservation,
            'currencyCode' => $currencyCode,
            'currencySymbol' => $currencySymbol,
            'depositMethodLabel' => $paymentLabels[$reservation->deposit_method] ?? $reservation->deposit_method,
            'sellerName' => $sellerName,
            'reservedDate' => $reservation->reserved_date?->format('d/m/Y') ?? '—',
            'expiresAt' => $reservation->expires_at?->format('d/m/Y') ?? '—',
            'items' => $items,
            'logoDataUri' => 'data:image/svg+xml;base64,' . base64_encode($logoSvg),
            'barcodeDataUri' => Code128Barcode::toDataUri($reservation->code, 34, '#0f172a'),
            'generatedAt' => now()->timezone('America/La_Paz')->format('d/m/Y H:i'),
        ])->setPaper('a4', 'portrait');

        $safeCode = preg_replace('/[^A-Za-z0-9_-]/', '-', $reservation->code) ?: ('reserva-' . $reservation->id);
        $disposition = $request->boolean('download') ? 'attachment' : 'inline';

        return response($pdf->output(), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => "{$disposition}; filename=\"Boleta-Reserva-{$safeCode}.pdf\"",
            'Cache-Control' => 'no-store, no-cache, must-revalidate',
        ]);
    }
}
