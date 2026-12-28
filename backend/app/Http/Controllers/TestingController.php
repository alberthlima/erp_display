<?php

namespace App\Http\Controllers;

use App\Http\Requests\ProcessTestingRequest;
use App\Models\Branch;
use App\Models\InventoryUnit;
use App\Models\Product;
use App\Services\VariantService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

class TestingController extends Controller
{
    /**
     * Estados terminales: un serial en estos estados no puede volver a testearse.
     */
    private const RE_TEST_BLOCKED_STATUSES = ['VENDIDO', 'EN_GARANTIA', 'EN_TRANSITO', 'SIN_SOLUCION', 'USO_INTERNO', 'USADO_POR_GARANTIA'];

    public function __construct(private readonly VariantService $variants)
    {
    }

    /**
     * Búsqueda rápida de serial en la mesa de testeo.
     */
    public function searchUnit(Request $request): JsonResponse
    {
        $request->validate([
            'serial' => ['required', 'string', 'max:100'],
        ]);

        $serial = strtoupper(trim($request->serial));

        $unit = InventoryUnit::query()
            ->where('serial', $serial)
            ->orWhere('serial_tapa', $serial)
            ->orWhere('serial_alias', $serial)
            ->with([
                'product.brand',
                'product.category',
                'variant.prices',
                'branch',
                'batch',
                'photos',
                'movements' => fn ($q) => $q->with('user:id,name,surname')->latest('id')->limit(8),
            ])
            ->first();

        if (! $unit) {
            $suggestions = [];
            if (mb_strlen($serial) >= 2) {
                $like = '%'.str_replace(['%', '_'], ['\\%', '\\_'], $serial).'%';
                $suggestions = InventoryUnit::query()
                    ->where(function ($q) use ($like) {
                        $q->where('serial', 'ilike', $like)
                            ->orWhere('serial_tapa', 'ilike', $like)
                            ->orWhere('serial_alias', 'ilike', $like);
                    })
                    ->with(['product.brand', 'product.category', 'variant.prices', 'branch'])
                    ->orderByRaw("CASE WHEN status = 'EN_TESTEO' THEN 0 WHEN status = 'EN_ESPERA_REPUESTO' THEN 1 ELSE 2 END")
                    ->latest('id')
                    ->limit(12)
                    ->get()
                    ->map(fn ($u) => $this->unitData($u))
                    ->values()
                    ->all();
            }

            return response()->json([
                'found' => false,
                'serial' => $serial,
                'suggestions' => $suggestions,
                'message' => count($suggestions) > 0
                    ? 'No se encontró coincidencia exacta, pero existen seriales similares en inventario.'
                    : 'Serial no encontrado en pre-carga. Confirma antes de registrarlo como equipo nuevo.',
            ]);
        }

        return response()->json([
            'found' => true,
            'suggestions' => [],
            'data' => $this->unitData($unit),
        ]);
    }

    /**
     * Procesar equipo en mesa de testeo:
     * detecta/crea la variante técnica al vuelo y asigna la unidad física con su CAT.
     */
    public function processUnit(ProcessTestingRequest $request): JsonResponse
    {
        $data = $request->validated();
        $serial = strtoupper(trim($data['serial']));

        return DB::transaction(function () use ($data, $serial) {
            $product = Product::with('category')->findOrFail($data['product_id']);

            // 1. Almacén destino (por defecto Almacén Calatayud DEP-C)
            $branchId = $data['branch_id'] ?? null;
            if (! $branchId) {
                $defaultBranch = Branch::where('code', 'DEP-C')->first()
                    ?? Branch::where('type', 'warehouse')->first()
                    ?? Branch::first();
                $branchId = $defaultBranch->id;
            }

            // 2. Variante técnica (solo hardware): se reutiliza o se crea al vuelo
            [$variant, $variantCreated] = $this->variants->findOrCreate($product, $data);

            // 3. Unidad física: aquí vive el CAT
            $grade = strtoupper($data['condition_grade']);

            $unit = InventoryUnit::where('serial', $serial)->first();
            $serialReplacedFrom = null;
            $modelChangedFrom = null;
            $claimedFromBranch = null;

            // Si no existe con el serial nuevo pero se indicó reemplazar una unidad errónea del manifiesto
            if (! $unit && ! empty($data['replace_unit_id'])) {
                $targetUnit = InventoryUnit::with(['product', 'branch'])->findOrFail($data['replace_unit_id']);
                if (! in_array($targetUnit->status, ['EN_TESTEO', 'EN_ESPERA_REPUESTO', 'EN_REPARACION', 'FALLA_SISTEMA'], true)) {
                    throw ValidationException::withMessages([
                        'replace_unit_id' => "Solo se puede reemplazar el serial de unidades EN_TESTEO, EN_ESPERA_REPUESTO, EN_REPARACION o FALLA_SISTEMA (actual: {$targetUnit->status}).",
                    ]);
                }

                $serialReplacedFrom = strtoupper(trim((string) $targetUnit->serial));
                $existingAliases = array_filter(array_map('trim', explode(' / ', (string) $targetUnit->serial_alias)));
                if ($serialReplacedFrom !== '' && ! in_array($serialReplacedFrom, $existingAliases, true)) {
                    $existingAliases[] = $serialReplacedFrom;
                }
                $targetUnit->serial_alias = mb_substr(implode(' / ', $existingAliases), 0, 250);
                $targetUnit->serial = $serial;
                $unit = $targetUnit;
            }

            if ($unit && (int) $unit->product_id !== (int) $product->id) {
                $canChangeModel = ! empty($data['allow_model_change'])
                    && in_array($unit->status, ['EN_TESTEO', 'EN_ESPERA_REPUESTO', 'EN_REPARACION', 'FALLA_SISTEMA'], true);

                if (! $canChangeModel) {
                    throw ValidationException::withMessages([
                        'serial' => 'El serial ya esta registrado para otro modelo. Marca la confirmación de cambio de modelo respecto al manifiesto si el equipo físico difiere.',
                    ]);
                }

                $oldProd = Product::find($unit->product_id);
                $modelChangedFrom = $oldProd?->model_name ?? "ID {$unit->product_id}";
            }

            if ($unit && in_array($unit->status, self::RE_TEST_BLOCKED_STATUSES, true)) {
                throw ValidationException::withMessages([
                    'serial' => "El serial ya se encuentra en un estado no testeable ({$unit->status}).",
                ]);
            }

            $isNew = ! $unit;
            $previousStatus = $unit ? $unit->status : 'EN_TESTEO';
            $previousGrade = $unit ? $unit->condition_grade : null;
            $previousBranchId = $unit ? $unit->branch_id : null;

            if ($unit && $previousBranchId && (int) $previousBranchId !== (int) $branchId && $previousStatus === 'EN_TESTEO') {
                $oldBranch = Branch::find($previousBranchId);
                $newBranch = Branch::find($branchId);
                $claimedFromBranch = [
                    'from_id' => $previousBranchId,
                    'from_label' => $oldBranch?->code ?? $oldBranch?->name ?? "ID {$previousBranchId}",
                    'to_label' => $newBranch?->code ?? $newBranch?->name ?? "ID {$branchId}",
                ];
            }

            $unit?->loadMissing('variant');
            $previousVariantLabel = $unit?->variant ? $this->variants->label($unit->variant) : 'Sin specs';
            $previousDetails = trim((string) ($unit?->details ?? ''));

            $unit ??= new InventoryUnit(['serial' => $serial]);

            $readyForSale = in_array($data['status'], ['DISPONIBLE', 'DISPONIBLE_CON_DETALLE'], true);
            $startedAt = ! empty($data['testing_started_at'])
                ? \Illuminate\Support\Carbon::parse($data['testing_started_at'])->timezone(config('app.timezone'))
                : ($unit->testing_started_at ?? now());
            $finishedAt = now();
            $durationSeconds = max(1, (int) $startedAt->diffInSeconds($finishedAt));

            $unit->fill([
                'product_id' => $product->id,
                'variant_id' => $variant->id,
                'branch_id' => $branchId,
                'condition_grade' => $grade,
                'status' => $data['status'],
                'defects' => $data['defects'] ?? [],
                'details' => $data['details'] ?? null,
                'battery_health' => $data['battery_health'] ?? null,
                'battery_cycles' => $data['battery_cycles'] ?? null,
                'tested_by' => auth()->id(),
                'assigned_to' => $unit->assigned_to ?: auth()->id(),
                'tested_at' => $finishedAt,
                'testing_started_at' => $startedAt,
                'testing_duration_seconds' => $durationSeconds,
                'approved_by' => $readyForSale ? auth()->id() : null,
                'approved_at' => $readyForSale ? $finishedAt : null,
                'is_approved' => $readyForSale,
            ]);

            $unit->save();

            $movementService = app(\App\Services\StockMovementService::class);
            if ($serialReplacedFrom !== null) {
                $movementService->recordMovement(
                    unit: $unit,
                    movementType: 'CORRECCION_SERIAL_TESTEO',
                    toStatus: $unit->status,
                    fromStatus: $previousStatus,
                    fromBranchId: $previousBranchId ?? $branchId,
                    toBranchId: $branchId,
                    userId: auth()->id(),
                    notes: "Serial manifiesto {$serialReplacedFrom} reemplazado por {$serial} en mesa de testeo"
                );
            }

            if ($modelChangedFrom !== null) {
                $movementService->recordMovement(
                    unit: $unit,
                    movementType: 'CORRECCION_MODELO_TESTEO',
                    toStatus: $unit->status,
                    fromStatus: $previousStatus,
                    fromBranchId: $previousBranchId ?? $branchId,
                    toBranchId: $branchId,
                    userId: auth()->id(),
                    notes: "Modelo manifiesto ({$modelChangedFrom}) corregido a ({$product->model_name}) en mesa de testeo"
                );
            }

            if ($claimedFromBranch !== null) {
                $movementService->recordMovement(
                    unit: $unit,
                    movementType: 'RECLAMO_TESTEO_SUCURSAL',
                    toStatus: $unit->status,
                    fromStatus: $previousStatus,
                    fromBranchId: $claimedFromBranch['from_id'],
                    toBranchId: $branchId,
                    userId: auth()->id(),
                    notes: "Reclamo automático en testeo: {$claimedFromBranch['from_label']} → {$claimedFromBranch['to_label']}"
                );
            }

            if (! $isNew && $previousGrade && $previousGrade !== $grade) {
                $movementService->recordGradeChange(
                    unit: $unit,
                    newGrade: $grade,
                    previousGrade: $previousGrade,
                    reason: 'Actualización en testeo técnico'
                );
            }

            $newVariantLabel = $this->variants->label($variant);
            $newDetails = trim((string) ($data['details'] ?? ''));

            if (! $isNew) {
                $noteParts = [];
                if ($previousVariantLabel !== $newVariantLabel) {
                    $noteParts[] = "Hardware: {$previousVariantLabel} → {$newVariantLabel}";
                }
                if ($previousGrade && $previousGrade !== $grade) {
                    $noteParts[] = "CAT: {$previousGrade} → {$grade}";
                }
                if ($newDetails !== '') {
                    $noteParts[] = "Obs.: {$newDetails}";
                }
                if ($previousDetails !== '' && $previousDetails !== $newDetails) {
                    $noteParts[] = "Obs. anterior: {$previousDetails}";
                }
                $movementNotes = count($noteParts) > 0
                    ? implode(' | ', $noteParts)
                    : 'Re-testeo técnico procesado';
            } else {
                $movementNotes = "Hardware: {$newVariantLabel} | CAT: {$grade}"
                    . ($newDetails !== '' ? " | Obs.: {$newDetails}" : '');
            }

            $movementService->recordMovement(
                unit: $unit,
                movementType: $isNew ? 'TESTEO_INICIAL' : 'RETESTEO',
                toStatus: $unit->status,
                fromStatus: $previousStatus,
                fromBranchId: $unit->branch_id,
                toBranchId: $unit->branch_id,
                userId: auth()->id(),
                notes: $movementNotes
            );

            $unit->load([
                'product.brand',
                'product.category',
                'variant.prices',
                'branch',
                'batch',
                'photos',
                'tester',
                'movements' => fn ($q) => $q->with('user:id,name,surname')->latest('id')->limit(8),
            ]);

            return response()->json([
                'message' => 'Equipo procesado e ingresado al inventario correctamente.',
                'data' => $this->unitData($unit),
                'variant_created' => $variantCreated,
            ], 200);
        });
    }

    /**
     * Aprobar una unidad tras la revision de calidad (Wendy 95/5).
     */
    public function approve(InventoryUnit $inventory_unit): JsonResponse
    {
        if (! $inventory_unit->tested_at) {
            throw ValidationException::withMessages([
                'unit' => 'La unidad aun no fue testeada por un tecnico.',
            ]);
        }

        if (! in_array($inventory_unit->status, ['DISPONIBLE', 'DISPONIBLE_CON_DETALLE'], true)) {
            throw ValidationException::withMessages([
                'unit' => 'Solo se pueden aprobar unidades en estado disponible o disponible con detalle.',
            ]);
        }

        $inventory_unit->update([
            'is_approved' => true,
            'approved_by' => auth()->id(),
            'approved_at' => now(),
        ]);

        app(\App\Services\StockMovementService::class)->recordMovement(
            unit: $inventory_unit,
            movementType: 'APROBACION_CALIDAD',
            toStatus: $inventory_unit->status,
            fromStatus: $inventory_unit->status,
            fromBranchId: $inventory_unit->branch_id,
            toBranchId: $inventory_unit->branch_id,
            userId: auth()->id(),
            notes: 'Aprobación de calidad 95/5 (Wendy)'
        );

        $inventory_unit->load(['product.brand', 'product.category', 'variant.prices', 'branch', 'tester', 'approver']);

        return response()->json([
            'message' => 'Unidad aprobada para la venta.',
            'data' => $this->unitData($inventory_unit),
        ]);
    }

    /**
     * Rechazar una unidad en la revision de calidad, dejando el motivo registrado.
     */
    public function reject(Request $request, InventoryUnit $inventory_unit): JsonResponse
    {
        $data = $request->validate([
            'reason' => ['required', 'string', 'max:500'],
        ]);

        $details = trim(($inventory_unit->details ? $inventory_unit->details . ' | ' : '') . $data['reason']);

        $inventory_unit->update([
            'is_approved' => false,
            'approved_by' => auth()->id(),
            'approved_at' => now(),
            'details' => $details,
        ]);

        app(\App\Services\StockMovementService::class)->recordMovement(
            unit: $inventory_unit,
            movementType: 'RECHAZO_CALIDAD',
            toStatus: $inventory_unit->status,
            fromStatus: $inventory_unit->status,
            fromBranchId: $inventory_unit->branch_id,
            toBranchId: $inventory_unit->branch_id,
            userId: auth()->id(),
            notes: 'Rechazo de calidad: ' . $data['reason']
        );

        $inventory_unit->load(['product.brand', 'product.category', 'variant.prices', 'branch', 'tester', 'approver']);

        return response()->json([
            'message' => 'Unidad rechazada. El motivo quedo registrado para el tecnico.',
            'data' => $this->unitData($inventory_unit),
        ]);
    }

    /**
     * Métricas rápidas de la mesa de testeo del día actual (filtrable por almacén y lote).
     */
    public function stats(Request $request): JsonResponse
    {
        $branchId = $request->query('branch_id');
        $batchId = $request->query('batch_id');
        $today = now()->startOfDay();

        $testedToday = InventoryUnit::where('tested_at', '>=', $today)->count();
        $availableToday = InventoryUnit::where('tested_at', '>=', $today)
            ->whereIn('status', ['DISPONIBLE', 'DISPONIBLE_CON_DETALLE'])
            ->where('is_approved', true)
            ->count();
        $pendingApprovalToday = InventoryUnit::where('tested_at', '>=', $today)
            ->whereIn('status', ['DISPONIBLE', 'DISPONIBLE_CON_DETALLE'])
            ->where('is_approved', false)
            ->count();
        $waitingPartsToday = InventoryUnit::where('tested_at', '>=', $today)
            ->whereIn('status', ['EN_ESPERA_REPUESTO', 'EN_REPARACION', 'FALLA_SISTEMA'])
            ->count();
        $donorToday = InventoryUnit::where('tested_at', '>=', $today)
            ->where('status', 'PARA_REPUESTO')
            ->count();

        $recentUnits = InventoryUnit::query()
            ->whereNotNull('tested_at')
            ->when($branchId, fn ($q) => $q->where('branch_id', $branchId))
            ->when($batchId, fn ($q) => $q->where('batch_id', $batchId))
            ->with(['product.brand', 'product.category', 'variant.prices', 'branch', 'batch', 'photos'])
            ->latest('tested_at')
            ->limit(15)
            ->get()
            ->map(fn ($u) => $this->unitData($u));

        $pendingLimit = ($branchId || $batchId) ? 500 : 100;
        $pendingQueue = InventoryUnit::query()
            ->where('status', 'EN_TESTEO')
            ->when($branchId, fn ($q) => $q->where('branch_id', $branchId))
            ->when($batchId, fn ($q) => $q->where('batch_id', $batchId))
            ->with(['product.brand', 'product.category', 'variant.prices', 'branch', 'batch', 'photos'])
            ->latest('id')
            ->limit($pendingLimit)
            ->get()
            ->map(fn ($u) => $this->unitData($u));

        $activeBatches = \App\Models\InventoryBatch::query()
            ->whereHas('units', fn ($q) => $q->where('status', 'EN_TESTEO'))
            ->withCount(['units as pending_count' => fn ($q) => $q->where('status', 'EN_TESTEO')])
            ->latest('id')
            ->limit(30)
            ->get(['id', 'code', 'supplier', 'branch_id']);

        return response()->json([
            'stats' => [
                'tested_today' => $testedToday,
                'available_today' => $availableToday,
                'pending_approval_today' => $pendingApprovalToday,
                'waiting_parts_today' => $waitingPartsToday,
                'donor_today' => $donorToday,
            ],
            'recent' => $recentUnits,
            'pending_queue' => $pendingQueue,
            'active_batches' => $activeBatches,
        ]);
    }

    private function unitData(InventoryUnit $unit): array
    {
        return [
            'id' => $unit->id,
            'serial' => $unit->serial,
            'serial_tapa' => $unit->serial_tapa,
            'serial_alias' => $unit->serial_alias,
            'condition_grade' => $unit->condition_grade,
            'status' => $unit->status,
            'defects' => $unit->defects ?: [],
            'details' => $unit->details,
            'battery_health' => $unit->battery_health,
            'battery_cycles' => $unit->battery_cycles,
            'is_approved' => (bool) $unit->is_approved,
            'tested_at' => $unit->tested_at?->format('d/m/Y H:i'),
            'price' => $unit->effectivePrice(),
            'warranty_months' => $unit->warrantyMonths(),
            'publish_web' => (bool) $unit->product?->category?->publishesGrade($unit->condition_grade),
            'product' => $unit->product ? [
                'id' => $unit->product->id,
                'model_name' => $unit->product->model_name,
                'sku_base' => $unit->product->sku_base,
                'brand_name' => $unit->product->brand?->name,
                'category_name' => $unit->product->category?->name,
                'cover_image_url' => $unit->product->cover_image_path
                    ? $this->publicDisk()->url($unit->product->cover_image_path)
                    : null,
            ] : null,
            'variant' => $unit->variant ? [
                'id' => $unit->variant->id,
                'sku' => $unit->variant->sku,
                'label' => $this->variants->label($unit->variant),
                'cpu' => $unit->variant->cpu,
                'ram_gb' => $unit->variant->ram_gb,
                'storage_capacity' => $unit->variant->storage_capacity,
                'storage_type' => $unit->variant->storage_type,
                'gpu' => $unit->variant->gpu,
                'variant_attrs' => $unit->variant->variant_attrs ?? (object) [],
            ] : null,
            'branch' => $unit->branch ? [
                'id' => $unit->branch->id,
                'code' => $unit->branch->code,
                'name' => $unit->branch->name,
                'city' => $unit->branch->city,
            ] : null,
            'batch_id' => $unit->batch_id,
            'batch_code' => $unit->relationLoaded('batch') ? $unit->batch?->code : null,
            'photos' => $unit->relationLoaded('photos')
                ? $unit->photos->map(fn ($p) => [
                    'id' => $p->id,
                    'url' => $p->url,
                    'stage' => $p->stage,
                    'caption' => $p->caption,
                    'created_at' => $p->created_at?->format('d/m/Y H:i'),
                ])->values()->all()
                : [],
            'history' => $unit->relationLoaded('movements')
                ? $unit->movements->map(fn ($m) => [
                    'id' => $m->id,
                    'movement_type' => $m->movement_type,
                    'from_status' => $m->from_status,
                    'to_status' => $m->to_status,
                    'notes' => $m->notes,
                    'user' => $m->relationLoaded('user') && $m->user
                        ? (trim(($m->user->name ?? '').' '.($m->user->surname ?? '')) ?: 'Sistema')
                        : 'Sistema',
                    'created_at' => $m->created_at?->format('d/m/Y H:i'),
                ])->values()->all()
                : [],
        ];
    }
}
