<?php

namespace App\Http\Controllers;

use App\Models\InventoryExitUnit;
use App\Models\InventoryUnit;
use App\Models\SaleItem;
use App\Models\WarrantyClaim;
use App\Services\StockMovementService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class WarrantyClaimController extends Controller
{
    private const OPEN_STATUSES = [
        'RECIBIDO',
        'EN_DIAGNOSTICO',
        'EN_REPARACION',
        'ESPERA_REPUESTO',
        'LISTO_PARA_ENTREGA',
    ];

    private const CLOSED_STATUSES = [
        'ENTREGADO_REPARADO',
        'CAMBIO_EQUIPO',
        'RECHAZADO_ENTREGADO',
        'CANCELADO',
    ];

    /**
     * Buscar un equipo por serial y calcular automáticamente vigencia de garantía.
     */
    public function lookupUnit(Request $request): JsonResponse
    {
        $data = $request->validate([
            'q' => ['required', 'string', 'min:2', 'max:120'],
        ]);

        $term = trim($data['q']);

        $units = InventoryUnit::query()
            ->with(['product.brand', 'product.category', 'variant.prices', 'branch'])
            ->where(function ($q) use ($term) {
                $q->where('serial', 'ilike', "%{$term}%")
                    ->orWhere('serial_alias', 'ilike', "%{$term}%");
            })
            ->orderByRaw("CASE WHEN status IN ('VENDIDO', 'USADO_POR_GARANTIA') THEN 0 ELSE 1 END")
            ->latest('id')
            ->take(15)
            ->get();

        $results = $units->map(function (InventoryUnit $unit) {
            $openClaim = WarrantyClaim::query()
                ->where('inventory_unit_id', $unit->id)
                ->whereIn('status', self::OPEN_STATUSES)
                ->latest('id')
                ->first(['id', 'code', 'status']);

            $origin = $this->resolveWarrantyOrigin($unit);
            $eligible = in_array($unit->status, ['VENDIDO', 'USADO_POR_GARANTIA'], true) && ! $openClaim;

            return array_merge([
                'inventory_unit_id' => $unit->id,
                'serial' => $unit->serial,
                'serial_alias' => $unit->serial_alias,
                'model_name' => $unit->product?->model_name,
                'brand_name' => $unit->product?->brand?->name,
                'condition_grade' => $unit->condition_grade,
                'current_status' => $unit->status,
                'branch_id' => $unit->branch_id,
                'branch_name' => $unit->branch?->name,
                'variant_summary' => $unit->variant
                    ? trim(implode(' • ', array_filter([
                        $unit->variant->cpu,
                        $unit->variant->ram_gb ? "{$unit->variant->ram_gb}GB RAM" : null,
                        trim(implode(' ', array_filter([$unit->variant->storage_capacity, $unit->variant->storage_type]))),
                    ])))
                    : null,
                'active_claim_code' => $openClaim?->code,
                'active_claim_status' => $openClaim?->status,
                'eligible' => $eligible,
            ], $origin);
        })->values();

        return response()->json([
            'data' => $results,
        ]);
    }

    /**
     * Estadísticas rápidas de ejecución de garantías.
     */
    public function stats(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'branch_id' => ['sometimes', 'nullable', 'integer', 'exists:branches,id'],
        ]);

        $branchId = $filters['branch_id'] ?? null;
        $monthStart = now()->startOfMonth()->toDateString();

        $base = WarrantyClaim::query()
            ->when(! empty($branchId), fn ($q) => $q->where(function ($sq) use ($branchId) {
                $sq->where('current_branch_id', $branchId)
                    ->orWhere('received_branch_id', $branchId);
            }));

        return response()->json([
            'data' => [
                'open_total' => (clone $base)->whereIn('status', self::OPEN_STATUSES)->count(),
                'recibido' => (clone $base)->where('status', 'RECIBIDO')->count(),
                'en_taller' => (clone $base)->whereIn('status', ['EN_DIAGNOSTICO', 'EN_REPARACION', 'ESPERA_REPUESTO'])->count(),
                'listo_para_entrega' => (clone $base)->where('status', 'LISTO_PARA_ENTREGA')->count(),
                'closed_month' => (clone $base)->whereIn('status', ['ENTREGADO_REPARADO', 'CAMBIO_EQUIPO', 'RECHAZADO_ENTREGADO'])
                    ->where('delivered_date', '>=', $monthStart)->count(),
                'replacements_month' => (clone $base)->where('status', 'CAMBIO_EQUIPO')
                    ->where('delivered_date', '>=', $monthStart)->count(),
            ],
        ]);
    }

    /**
     * Listado paginado de casos de garantía.
     */
    public function index(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'search' => ['sometimes', 'nullable', 'string', 'max:255'],
            'status' => ['sometimes', 'nullable', 'string', 'in:' . implode(',', array_merge(self::OPEN_STATUSES, self::CLOSED_STATUSES))],
            'branch_id' => ['sometimes', 'nullable', 'integer', 'exists:branches,id'],
            'date_from' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'date_to' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ]);

        $claims = WarrantyClaim::query()
            ->with([
                'inventoryUnit.product.brand',
                'replacementUnit.product.brand',
                'receivedBranch',
                'currentBranch',
                'receiver:id,name,surname',
                'technician:id,name,surname',
                'deliverer:id,name,surname',
                'sale:id,code',
                'inventoryExit:id,code',
            ])
            ->when(! empty($filters['search']), function ($q) use ($filters) {
                $term = trim($filters['search']);
                $q->where(function ($sq) use ($term) {
                    $sq->where('code', 'ilike', "%{$term}%")
                        ->orWhere('customer_name', 'ilike', "%{$term}%")
                        ->orWhere('customer_document', 'ilike', "%{$term}%")
                        ->orWhere('reported_issue', 'ilike', "%{$term}%")
                        ->orWhereHas('inventoryUnit', fn ($u) => $u->where('serial', 'ilike', "%{$term}%")->orWhere('serial_alias', 'ilike', "%{$term}%"))
                        ->orWhereHas('replacementUnit', fn ($u) => $u->where('serial', 'ilike', "%{$term}%"));
                });
            })
            ->when(! empty($filters['status']), fn ($q) => $q->where('status', $filters['status']))
            ->when(! empty($filters['branch_id']), fn ($q) => $q->where(function ($sq) use ($filters) {
                $sq->where('current_branch_id', $filters['branch_id'])
                    ->orWhere('received_branch_id', $filters['branch_id']);
            }))
            ->when(! empty($filters['date_from']), fn ($q) => $q->where('received_date', '>=', $filters['date_from']))
            ->when(! empty($filters['date_to']), fn ($q) => $q->where('received_date', '<=', $filters['date_to']))
            ->latest('id')
            ->paginate($filters['per_page'] ?? 20);

        return response()->json([
            'data' => $claims,
        ]);
    }

    /**
     * Ver detalle completo de un caso de garantía.
     */
    public function show(WarrantyClaim $warranty_claim): JsonResponse
    {
        $warranty_claim->load([
            'inventoryUnit.product.brand',
            'inventoryUnit.variant',
            'inventoryUnit.photos',
            'replacementUnit.product.brand',
            'replacementUnit.variant',
            'sale:id,code,sale_date,total,status',
            'inventoryExit:id,code,exit_date,total_amount,status',
            'receivedBranch',
            'currentBranch',
            'receiver:id,name,surname,email',
            'technician:id,name,surname,email',
            'deliverer:id,name,surname,email',
        ]);

        return response()->json([
            'data' => $warranty_claim,
        ]);
    }

    /**
     * Registrar ingreso de equipo por garantía (cambia el serial a EN_GARANTIA).
     */
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'inventory_unit_id' => ['required', 'integer', 'exists:inventory_units,id'],
            'received_branch_id' => ['required', 'integer', 'exists:branches,id'],
            'received_date' => ['sometimes', 'nullable', 'date_format:Y-m-d', 'before_or_equal:today'],
            'claim_type' => ['required', 'string', 'in:HARDWARE,BATERIA,SISTEMA'],
            'customer_name' => ['required', 'string', 'max:150'],
            'customer_document' => ['sometimes', 'nullable', 'string', 'max:50'],
            'customer_phone' => ['sometimes', 'nullable', 'string', 'max:50'],
            'reported_issue' => ['required', 'string', 'max:2000'],
            'accessories_received' => ['sometimes', 'nullable', 'string', 'max:255'],
            'physical_condition' => ['sometimes', 'nullable', 'string', 'max:255'],
            'sale_date' => ['sometimes', 'nullable', 'date_format:Y-m-d', 'before_or_equal:today'],
            'warranty_months' => ['sometimes', 'nullable', 'integer', 'min:0', 'max:60'],
        ]);

        return DB::transaction(function () use ($data) {
            $unit = InventoryUnit::with(['product.category', 'variant.prices', 'branch'])
                ->lockForUpdate()
                ->findOrFail($data['inventory_unit_id']);

            if (! in_array($unit->status, ['VENDIDO', 'USADO_POR_GARANTIA'], true)) {
                throw ValidationException::withMessages([
                    'inventory_unit_id' => "Solo equipos vendidos o entregados por garantía pueden ingresar a garantía (estado actual: {$unit->status}).",
                ]);
            }

            $existingOpen = WarrantyClaim::query()
                ->where('inventory_unit_id', $unit->id)
                ->whereIn('status', self::OPEN_STATUSES)
                ->first(['code']);

            if ($existingOpen) {
                throw ValidationException::withMessages([
                    'inventory_unit_id' => "Este equipo ya tiene un caso de garantía abierto ({$existingOpen->code}).",
                ]);
            }

            $origin = $this->resolveWarrantyOrigin($unit);
            $receivedDate = $data['received_date'] ?? now()->toDateString();
            $saleDate = $origin['sale_date'] ?? ($data['sale_date'] ?? null);
            $warrantyMonths = $origin['warranty_months'] ?? ($data['warranty_months'] ?? null);
            $batteryMonths = $origin['battery_warranty_months'];

            $expiresAt = null;
            $isWithinWarranty = true;
            if ($saleDate && $warrantyMonths !== null && $warrantyMonths > 0) {
                $expiresAt = Carbon::createFromFormat('Y-m-d', $saleDate)->addMonths((int) $warrantyMonths)->toDateString();
                $isWithinWarranty = $receivedDate <= $expiresAt;
            } elseif ($origin['is_within_warranty'] !== null) {
                $isWithinWarranty = (bool) $origin['is_within_warranty'];
            }

            $year = Carbon::createFromFormat('Y-m-d', $receivedDate)->format('Y');
            $nextNumber = (WarrantyClaim::withTrashed()->where('code', 'like', "GAR-{$year}-%")->count()) + 1;
            $code = sprintf('GAR-%s-%04d', $year, $nextNumber);
            while (WarrantyClaim::withTrashed()->where('code', $code)->exists()) {
                $nextNumber++;
                $code = sprintf('GAR-%s-%04d', $year, $nextNumber);
            }

            $claim = WarrantyClaim::create([
                'code' => $code,
                'inventory_unit_id' => $unit->id,
                'source_type' => $origin['source_type'],
                'sale_id' => $origin['source_type'] === 'SALE' ? $origin['source_id'] : null,
                'inventory_exit_id' => $origin['source_type'] === 'EXIT' ? $origin['source_id'] : null,
                'received_branch_id' => $data['received_branch_id'],
                'current_branch_id' => $data['received_branch_id'],
                'received_by' => auth()->id(),
                'received_date' => $receivedDate,
                'sale_date' => $saleDate,
                'warranty_months' => $warrantyMonths,
                'battery_warranty_months' => $batteryMonths,
                'warranty_expires_at' => $expiresAt,
                'is_within_warranty' => $isWithinWarranty,
                'claim_type' => $data['claim_type'],
                'customer_name' => trim($data['customer_name']),
                'customer_document' => isset($data['customer_document']) && trim((string) $data['customer_document']) !== '' ? trim((string) $data['customer_document']) : null,
                'customer_phone' => isset($data['customer_phone']) && trim((string) $data['customer_phone']) !== '' ? trim((string) $data['customer_phone']) : null,
                'reported_issue' => trim($data['reported_issue']),
                'accessories_received' => isset($data['accessories_received']) && trim((string) $data['accessories_received']) !== '' ? trim((string) $data['accessories_received']) : null,
                'physical_condition' => isset($data['physical_condition']) && trim((string) $data['physical_condition']) !== '' ? trim((string) $data['physical_condition']) : null,
                'status' => 'RECIBIDO',
            ]);

            $prevStatus = $unit->status;
            $prevBranchId = $unit->branch_id;
            $unit->update([
                'status' => 'EN_GARANTIA',
                'branch_id' => $data['received_branch_id'],
                'is_approved' => false,
            ]);

            app(StockMovementService::class)->recordMovement(
                unit: $unit,
                movementType: 'GARANTIA_INGRESO',
                toStatus: 'EN_GARANTIA',
                fromStatus: $prevStatus,
                fromBranchId: $prevBranchId,
                toBranchId: $data['received_branch_id'],
                userId: auth()->id(),
                reference: $claim,
                notes: "Ingreso por garantía {$claim->code} — Cliente: {$claim->customer_name} — Falla: {$claim->reported_issue}"
                    . ($receivedDate !== now()->toDateString() ? " [Fecha real: {$receivedDate}]" : '')
            );

            $claim->load([
                'inventoryUnit.product.brand',
                'inventoryUnit.variant',
                'receivedBranch',
                'currentBranch',
                'receiver:id,name,surname,email',
                'sale:id,code',
                'inventoryExit:id,code',
            ]);

            return response()->json([
                'message' => "Caso de garantía {$claim->code} registrado. Equipo en custodia (EN_GARANTIA).",
                'data' => $claim,
            ], 201);
        });
    }

    /**
     * Actualizar diagnóstico, reparación, ubicación o estado del caso de garantía.
     */
    public function updateDiagnosis(Request $request, WarrantyClaim $warranty_claim): JsonResponse
    {
        if (! in_array($warranty_claim->status, self::OPEN_STATUSES, true)) {
            throw ValidationException::withMessages([
                'status' => "El caso {$warranty_claim->code} ya está cerrado ({$warranty_claim->status}).",
            ]);
        }

        $data = $request->validate([
            'status' => ['required', 'string', 'in:' . implode(',', self::OPEN_STATUSES)],
            'coverage_decision' => ['sometimes', 'nullable', 'string', 'in:CUBIERTO,NO_CUBIERTO,EXCEPCION_GERENCIA'],
            'diagnosis' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'repair_work' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'current_branch_id' => ['sometimes', 'integer', 'exists:branches,id'],
        ]);

        return DB::transaction(function () use ($data, $warranty_claim) {
            $oldStatus = $warranty_claim->status;
            $oldBranchId = (int) $warranty_claim->current_branch_id;
            $newBranchId = (int) ($data['current_branch_id'] ?? $oldBranchId);
            $unit = InventoryUnit::lockForUpdate()->findOrFail($warranty_claim->inventory_unit_id);

            $updates = [
                'status' => $data['status'],
                'coverage_decision' => $data['coverage_decision'] ?? $warranty_claim->coverage_decision,
                'diagnosis' => array_key_exists('diagnosis', $data) ? $data['diagnosis'] : $warranty_claim->diagnosis,
                'repair_work' => array_key_exists('repair_work', $data) ? $data['repair_work'] : $warranty_claim->repair_work,
                'current_branch_id' => $newBranchId,
                'technician_id' => $warranty_claim->technician_id ?? auth()->id(),
            ];

            if (! empty($data['diagnosis']) && ! $warranty_claim->diagnosed_at) {
                $updates['diagnosed_at'] = now();
            }
            if ($data['status'] === 'LISTO_PARA_ENTREGA' && ! $warranty_claim->repaired_at) {
                $updates['repaired_at'] = now();
            }

            $warranty_claim->update($updates);
            $movementService = app(StockMovementService::class);

            if ($newBranchId !== $oldBranchId) {
                $unit->update(['branch_id' => $newBranchId]);
                $movementService->recordMovement(
                    unit: $unit,
                    movementType: 'GARANTIA_TRASLADO',
                    toStatus: 'EN_GARANTIA',
                    fromStatus: 'EN_GARANTIA',
                    fromBranchId: $oldBranchId,
                    toBranchId: $newBranchId,
                    userId: auth()->id(),
                    reference: $warranty_claim,
                    notes: "Traslado interno en garantía {$warranty_claim->code}"
                );
            }

            if ($data['status'] !== $oldStatus) {
                $summary = $updates['diagnosis'] ? ' — Diagnóstico: ' . mb_substr((string) $updates['diagnosis'], 0, 120) : '';
                $movementService->recordMovement(
                    unit: $unit,
                    movementType: 'GARANTIA_ACTUALIZACION',
                    toStatus: 'EN_GARANTIA',
                    fromStatus: 'EN_GARANTIA',
                    fromBranchId: $newBranchId,
                    toBranchId: $newBranchId,
                    userId: auth()->id(),
                    reference: $warranty_claim,
                    notes: "Garantía {$warranty_claim->code}: {$oldStatus} → {$data['status']}{$summary}"
                );
            }

            return response()->json([
                'message' => "Avance guardado en {$warranty_claim->code}.",
                'data' => $warranty_claim->fresh([
                    'inventoryUnit.product.brand',
                    'inventoryUnit.variant',
                    'replacementUnit.product.brand',
                    'receivedBranch',
                    'currentBranch',
                    'receiver:id,name,surname,email',
                    'technician:id,name,surname,email',
                    'deliverer:id,name,surname,email',
                    'sale:id,code',
                    'inventoryExit:id,code',
                ]),
            ]);
        });
    }

    /**
     * Salida / ejecución de garantía (SIN generar venta).
     */
    public function deliver(Request $request, WarrantyClaim $warranty_claim): JsonResponse
    {
        if (! in_array($warranty_claim->status, self::OPEN_STATUSES, true)) {
            throw ValidationException::withMessages([
                'status' => "El caso {$warranty_claim->code} ya está cerrado ({$warranty_claim->status}).",
            ]);
        }

        $data = $request->validate([
            'resolution' => ['required', 'string', 'in:ENTREGADO_REPARADO,CAMBIO_EQUIPO,RECHAZADO_ENTREGADO'],
            'delivered_date' => ['sometimes', 'nullable', 'date_format:Y-m-d', 'before_or_equal:today'],
            'resolution_notes' => ['sometimes', 'nullable', 'string', 'max:1000'],
            'replacement_unit_id' => ['required_if:resolution,CAMBIO_EQUIPO', 'nullable', 'integer', 'exists:inventory_units,id'],
            'defective_unit_final_status' => ['required_if:resolution,CAMBIO_EQUIPO', 'nullable', 'string', 'in:EN_REPARACION,PARA_REPUESTO,SIN_SOLUCION'],
            'defective_unit_branch_id' => ['sometimes', 'nullable', 'integer', 'exists:branches,id'],
        ]);

        $deliveredDate = $data['delivered_date'] ?? now()->toDateString();
        $receivedDate = $warranty_claim->received_date?->format('Y-m-d');
        if ($receivedDate && $deliveredDate < $receivedDate) {
            throw ValidationException::withMessages([
                'delivered_date' => 'La fecha de entrega no puede ser anterior a la fecha de ingreso.',
            ]);
        }

        return DB::transaction(function () use ($data, $warranty_claim, $deliveredDate) {
            $unit = InventoryUnit::lockForUpdate()->findOrFail($warranty_claim->inventory_unit_id);
            $movementService = app(StockMovementService::class);
            $resolution = $data['resolution'];
            $notesSuffix = ($deliveredDate !== now()->toDateString() ? " [Fecha real: {$deliveredDate}]" : '')
                . (! empty($data['resolution_notes']) ? " — {$data['resolution_notes']}" : '');

            $replacementId = null;
            $defectiveFinalStatus = null;

            if ($resolution === 'CAMBIO_EQUIPO') {
                $replacement = InventoryUnit::lockForUpdate()->findOrFail($data['replacement_unit_id']);

                if ($replacement->id === $unit->id) {
                    throw ValidationException::withMessages([
                        'replacement_unit_id' => 'El equipo de reemplazo debe ser diferente al equipo defectuoso.',
                    ]);
                }

                if (! in_array($replacement->status, ['DISPONIBLE', 'DISPONIBLE_CON_DETALLE'], true) || ! $replacement->is_approved) {
                    throw ValidationException::withMessages([
                        'replacement_unit_id' => "El equipo reemplazo {$replacement->serial} no está disponible y aprobado.",
                    ]);
                }

                $defectiveFinalStatus = $data['defective_unit_final_status'];
                $defectiveBranchId = (int) ($data['defective_unit_branch_id'] ?? $warranty_claim->current_branch_id);
                $replacementId = $replacement->id;

                $unit->update([
                    'status' => $defectiveFinalStatus,
                    'branch_id' => $defectiveBranchId,
                    'is_approved' => false,
                ]);

                $movementService->recordMovement(
                    unit: $unit,
                    movementType: 'GARANTIA_RETENCION_DEFECTUOSO',
                    toStatus: $defectiveFinalStatus,
                    fromStatus: 'EN_GARANTIA',
                    fromBranchId: $warranty_claim->current_branch_id,
                    toBranchId: $defectiveBranchId,
                    userId: auth()->id(),
                    reference: $warranty_claim,
                    notes: "Retenido por cambio en garantía {$warranty_claim->code} (reemplazado por {$replacement->serial}){$notesSuffix}"
                );

                $repPrevStatus = $replacement->status;
                $replacement->update(['status' => 'USADO_POR_GARANTIA']);

                $movementService->recordMovement(
                    unit: $replacement,
                    movementType: 'GARANTIA_REEMPLAZO',
                    toStatus: 'USADO_POR_GARANTIA',
                    fromStatus: $repPrevStatus,
                    fromBranchId: $replacement->branch_id,
                    toBranchId: $replacement->branch_id,
                    userId: auth()->id(),
                    reference: $warranty_claim,
                    notes: "Ejecución de garantía {$warranty_claim->code} (sin costo de venta) — Reemplaza a S/N {$unit->serial}{$notesSuffix}"
                );
            } else {
                $unit->update(['status' => 'VENDIDO']);

                $movementType = $resolution === 'ENTREGADO_REPARADO'
                    ? 'GARANTIA_ENTREGA'
                    : 'GARANTIA_RECHAZADA';

                $label = $resolution === 'ENTREGADO_REPARADO'
                    ? 'Salida por garantía reparado (sin costo de venta)'
                    : 'Devuelto sin reparación / fuera de cobertura';

                $movementService->recordMovement(
                    unit: $unit,
                    movementType: $movementType,
                    toStatus: 'VENDIDO',
                    fromStatus: 'EN_GARANTIA',
                    fromBranchId: $warranty_claim->current_branch_id,
                    toBranchId: $warranty_claim->current_branch_id,
                    userId: auth()->id(),
                    reference: $warranty_claim,
                    notes: "{$label} — {$warranty_claim->code}{$notesSuffix}"
                );
            }

            $warranty_claim->update([
                'status' => $resolution,
                'delivered_by' => auth()->id(),
                'delivered_date' => $deliveredDate,
                'delivered_at' => now(),
                'resolution_notes' => $data['resolution_notes'] ?? $warranty_claim->resolution_notes,
                'replacement_unit_id' => $replacementId,
                'defective_unit_final_status' => $defectiveFinalStatus,
            ]);

            return response()->json([
                'message' => "Ejecución de garantía {$warranty_claim->code} finalizada ({$resolution}).",
                'data' => $warranty_claim->fresh([
                    'inventoryUnit.product.brand',
                    'inventoryUnit.variant',
                    'replacementUnit.product.brand',
                    'replacementUnit.variant',
                    'receivedBranch',
                    'currentBranch',
                    'receiver:id,name,surname,email',
                    'technician:id,name,surname,email',
                    'deliverer:id,name,surname,email',
                    'sale:id,code',
                    'inventoryExit:id,code',
                ]),
            ]);
        });
    }

    /**
     * Anular un caso de garantía abierto y restaurar el equipo a estado VENDIDO.
     */
    public function cancel(Request $request, WarrantyClaim $warranty_claim): JsonResponse
    {
        if (! in_array($warranty_claim->status, self::OPEN_STATUSES, true)) {
            throw ValidationException::withMessages([
                'status' => 'Solo se pueden anular casos de garantía abiertos.',
            ]);
        }

        $data = $request->validate([
            'reason' => ['sometimes', 'nullable', 'string', 'max:500'],
        ]);

        DB::transaction(function () use ($warranty_claim, $data) {
            $unit = InventoryUnit::lockForUpdate()->findOrFail($warranty_claim->inventory_unit_id);
            $unit->update(['status' => 'VENDIDO']);

            $warranty_claim->update([
                'status' => 'CANCELADO',
                'resolution_notes' => $data['reason'] ?? 'Caso de garantía anulado',
                'delivered_by' => auth()->id(),
                'delivered_date' => now()->toDateString(),
                'delivered_at' => now(),
            ]);

            app(StockMovementService::class)->recordMovement(
                unit: $unit,
                movementType: 'GARANTIA_CANCELADA',
                toStatus: 'VENDIDO',
                fromStatus: 'EN_GARANTIA',
                fromBranchId: $warranty_claim->current_branch_id,
                toBranchId: $warranty_claim->current_branch_id,
                userId: auth()->id(),
                reference: $warranty_claim,
                notes: "Caso de garantía {$warranty_claim->code} anulado" . (! empty($data['reason']) ? " — {$data['reason']}" : '')
            );
        });

        return response()->json([
            'message' => "Caso de garantía {$warranty_claim->code} anulado.",
            'data' => $warranty_claim->fresh(['inventoryUnit.product.brand', 'currentBranch', 'receivedBranch']),
        ]);
    }

    /**
     * Determina la venta original y vigencia de garantía de un equipo.
     */
    private function resolveWarrantyOrigin(InventoryUnit $unit): array
    {
        $today = now()->toDateString();

        // 1. Buscar en Ventas POS
        $saleItem = SaleItem::query()
            ->with('sale')
            ->where('inventory_unit_id', $unit->id)
            ->whereHas('sale', fn ($q) => $q->whereIn('status', ['COMPLETADO', 'DEVOLUCION_PARCIAL']))
            ->latest('id')
            ->first();

        if ($saleItem && $saleItem->sale) {
            $saleDate = $saleItem->sale->sale_date?->format('Y-m-d') ?? $saleItem->sale->created_at?->toDateString();
            $hwMonths = $saleItem->warranty_months ?? $unit->warrantyInfo()['hardware_months'] ?? 0;
            $batMonths = $saleItem->battery_warranty_months ?? $unit->warrantyInfo()['battery_months'] ?? null;
            $expiresAt = $saleItem->warranty_expires_at?->format('Y-m-d')
                ?? ($saleDate && $hwMonths > 0 ? Carbon::createFromFormat('Y-m-d', $saleDate)->addMonths((int) $hwMonths)->toDateString() : null);

            return [
                'source_type' => 'SALE',
                'source_id' => $saleItem->sale->id,
                'source_code' => $saleItem->sale->code,
                'sale_date' => $saleDate,
                'warranty_months' => (int) $hwMonths,
                'battery_warranty_months' => $batMonths,
                'warranty_expires_at' => $expiresAt,
                'days_remaining' => $expiresAt ? Carbon::createFromFormat('Y-m-d', $today)->diffInDays(Carbon::createFromFormat('Y-m-d', $expiresAt), false) : null,
                'is_within_warranty' => $expiresAt ? $today <= $expiresAt : null,
                'customer_name' => $saleItem->sale->customer_name,
                'customer_document' => $saleItem->sale->customer_document,
                'customer_phone' => $saleItem->sale->customer_phone,
            ];
        }

        // 2. Buscar en Salidas Físicas tipo VENTA
        $exitItem = InventoryExitUnit::query()
            ->with('exit')
            ->where('inventory_unit_id', $unit->id)
            ->whereHas('exit', fn ($q) => $q->where('type', 'VENTA')->whereIn('status', ['COMPLETADO', 'DEVOLUCION_PARCIAL']))
            ->latest('id')
            ->first();

        if ($exitItem && $exitItem->exit) {
            $saleDate = $exitItem->exit->exit_date?->format('Y-m-d') ?? $exitItem->exit->created_at?->toDateString();
            $calcInfo = $unit->warrantyInfo();
            $hwMonths = $exitItem->warranty_months ?? $calcInfo['hardware_months'] ?? 0;
            $batMonths = $calcInfo['battery_months'] ?? null;
            $expiresAt = $saleDate && $hwMonths > 0
                ? Carbon::createFromFormat('Y-m-d', $saleDate)->addMonths((int) $hwMonths)->toDateString()
                : null;

            return [
                'source_type' => 'EXIT',
                'source_id' => $exitItem->exit->id,
                'source_code' => $exitItem->exit->code,
                'sale_date' => $saleDate,
                'warranty_months' => (int) $hwMonths,
                'battery_warranty_months' => $batMonths,
                'warranty_expires_at' => $expiresAt,
                'days_remaining' => $expiresAt ? Carbon::createFromFormat('Y-m-d', $today)->diffInDays(Carbon::createFromFormat('Y-m-d', $expiresAt), false) : null,
                'is_within_warranty' => $expiresAt ? $today <= $expiresAt : null,
                'customer_name' => $exitItem->exit->client_name,
                'customer_document' => $exitItem->exit->client_document,
                'customer_phone' => $exitItem->exit->client_phone,
            ];
        }

        // 3. Si fue entregado como reemplazo en una garantía anterior (hereda vigencia)
        $previousClaim = WarrantyClaim::query()
            ->where('replacement_unit_id', $unit->id)
            ->where('status', 'CAMBIO_EQUIPO')
            ->latest('id')
            ->first();

        if ($previousClaim) {
            $expiresAt = $previousClaim->warranty_expires_at?->format('Y-m-d');

            return [
                'source_type' => $previousClaim->source_type ?? 'MANUAL',
                'source_id' => $previousClaim->source_type === 'SALE' ? $previousClaim->sale_id : $previousClaim->inventory_exit_id,
                'source_code' => "Reemplazo {$previousClaim->code}",
                'sale_date' => $previousClaim->sale_date?->format('Y-m-d'),
                'warranty_months' => $previousClaim->warranty_months,
                'battery_warranty_months' => $previousClaim->battery_warranty_months,
                'warranty_expires_at' => $expiresAt,
                'days_remaining' => $expiresAt ? Carbon::createFromFormat('Y-m-d', $today)->diffInDays(Carbon::createFromFormat('Y-m-d', $expiresAt), false) : null,
                'is_within_warranty' => $expiresAt ? $today <= $expiresAt : null,
                'customer_name' => $previousClaim->customer_name,
                'customer_document' => $previousClaim->customer_document,
                'customer_phone' => $previousClaim->customer_phone,
            ];
        }

        // 4. Equipo sin venta registrada en el sistema (ej. venta histórica Excel)
        $calcInfo = $unit->warrantyInfo();

        return [
            'source_type' => 'MANUAL',
            'source_id' => null,
            'source_code' => null,
            'sale_date' => null,
            'warranty_months' => (int) ($calcInfo['hardware_months'] ?? 0),
            'battery_warranty_months' => $calcInfo['battery_months'] ?? null,
            'warranty_expires_at' => null,
            'days_remaining' => null,
            'is_within_warranty' => null,
            'customer_name' => null,
            'customer_document' => null,
            'customer_phone' => null,
        ];
    }
}
