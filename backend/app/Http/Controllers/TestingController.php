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
    private const RE_TEST_BLOCKED_STATUSES = ['VENDIDO', 'EN_TRANSITO', 'SIN_SOLUCION', 'USO_INTERNO', 'USADO_POR_GARANTIA'];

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
            ->with(['product.brand', 'product.category', 'variant.prices', 'branch'])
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

            if ($unit && $unit->product_id !== $product->id) {
                throw ValidationException::withMessages([
                    'serial' => 'El serial ya esta registrado para otro modelo. Verifique el serial o el modelo master.',
                ]);
            }

            if ($unit && in_array($unit->status, self::RE_TEST_BLOCKED_STATUSES, true)) {
                throw ValidationException::withMessages([
                    'serial' => "El serial ya se encuentra en un estado no testeable ({$unit->status}).",
                ]);
            }

            $isNew = ! $unit;
            $previousStatus = $unit ? $unit->status : 'EN_TESTEO';
            $previousGrade = $unit ? $unit->condition_grade : null;

            $unit ??= new InventoryUnit(['serial' => $serial]);

            $readyForSale = in_array($data['status'], ['DISPONIBLE', 'DISPONIBLE_CON_DETALLE'], true);
            $startedAt = ! empty($data['testing_started_at'])
                ? \Illuminate\Support\Carbon::parse($data['testing_started_at'])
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
            if (! $isNew && $previousGrade && $previousGrade !== $grade) {
                $movementService->recordGradeChange(
                    unit: $unit,
                    newGrade: $grade,
                    previousGrade: $previousGrade,
                    reason: 'Actualización en testeo técnico'
                );
            }

            $movementService->recordMovement(
                unit: $unit,
                movementType: $isNew ? 'TESTEO_INICIAL' : 'RETESTEO',
                toStatus: $unit->status,
                fromStatus: $previousStatus,
                fromBranchId: $unit->branch_id,
                toBranchId: $unit->branch_id,
                userId: auth()->id(),
                notes: $data['details'] ?? 'Testeo técnico procesado'
            );

            $unit->load(['product.brand', 'product.category', 'variant.prices', 'branch', 'tester']);

            return response()->json([
                'message' => 'Equipo procesado e ingresado al inventario correctamente. Queda pendiente de aprobacion de calidad.',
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
     * Métricas rápidas de la mesa de testeo del día actual.
     */
    public function stats(): JsonResponse
    {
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
            ->where('status', 'EN_ESPERA_REPUESTO')
            ->count();
        $donorToday = InventoryUnit::where('tested_at', '>=', $today)
            ->where('status', 'PARA_REPUESTO')
            ->count();

        $recentUnits = InventoryUnit::query()
            ->whereNotNull('tested_at')
            ->with(['product.brand', 'product.category', 'variant.prices', 'branch'])
            ->latest('tested_at')
            ->limit(15)
            ->get()
            ->map(fn ($u) => $this->unitData($u));

        $pendingQueue = InventoryUnit::query()
            ->where('status', 'EN_TESTEO')
            ->with(['product.brand', 'product.category', 'variant.prices', 'branch'])
            ->latest('id')
            ->limit(25)
            ->get()
            ->map(fn ($u) => $this->unitData($u));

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
        ];
    }
}
