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

class TestingController extends Controller
{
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
            ->with(['product.brand', 'product.category.gradeRules', 'variant.prices', 'branch'])
            ->first();

        if (! $unit) {
            return response()->json([
                'found' => false,
                'serial' => $serial,
                'message' => 'Serial no encontrado en pre-carga. Se registrará como equipo nuevo.',
            ]);
        }

        return response()->json([
            'found' => true,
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
            $product = Product::with('category.gradeRules')->findOrFail($data['product_id']);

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
            $isApproved = in_array($data['status'], ['DISPONIBLE', 'DISPONIBLE_CON_DETALLE']);

            $unit = InventoryUnit::updateOrCreate(
                ['serial' => $serial],
                [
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
                    'tested_at' => now(),
                    'approved_by' => $isApproved ? auth()->id() : null,
                    'approved_at' => $isApproved ? now() : null,
                    'is_approved' => $isApproved,
                ]
            );

            $unit->load(['product.brand', 'product.category.gradeRules', 'variant.prices', 'branch', 'tester']);

            return response()->json([
                'message' => 'Equipo procesado e ingresado al inventario correctamente.',
                'data' => $this->unitData($unit),
                'variant_created' => $variantCreated,
            ], 200);
        });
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
            ->count();
        $waitingPartsToday = InventoryUnit::where('tested_at', '>=', $today)
            ->where('status', 'EN_ESPERA_REPUESTO')
            ->count();
        $donorToday = InventoryUnit::where('tested_at', '>=', $today)
            ->where('status', 'PARA_REPUESTO')
            ->count();

        $recentUnits = InventoryUnit::query()
            ->with(['product.brand', 'product.category.gradeRules', 'variant.prices', 'branch'])
            ->latest('tested_at')
            ->limit(15)
            ->get()
            ->map(fn ($u) => $this->unitData($u));

        return response()->json([
            'stats' => [
                'tested_today' => $testedToday,
                'available_today' => $availableToday,
                'waiting_parts_today' => $waitingPartsToday,
                'donor_today' => $donorToday,
            ],
            'recent' => $recentUnits,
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
                    ? Storage::disk('public')->url($unit->product->cover_image_path)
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
