<?php

namespace App\Http\Controllers;

use App\Http\Requests\ProcessTestingRequest;
use App\Models\Branch;
use App\Models\InventoryUnit;
use App\Models\Product;
use App\Models\ProductVariant;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class TestingController extends Controller
{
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
            ->with(['product.brand', 'product.category', 'variant', 'branch'])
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
     * Compara / Crea variante al vuelo y asigna la unidad física en inventario.
     */
    public function processUnit(ProcessTestingRequest $request): JsonResponse
    {
        $data = $request->validated();
        $serial = strtoupper(trim($data['serial']));

        return DB::transaction(function () use ($data, $serial) {
            $product = Product::with('category')->findOrFail($data['product_id']);

            // 1. Determinar el almacén destino (por defecto Almacén Calatayud DEP-C)
            $branchId = $data['branch_id'] ?? null;
            if (! $branchId) {
                $defaultBranch = Branch::where('code', 'DEP-C')->first()
                    ?? Branch::where('type', 'warehouse')->first()
                    ?? Branch::first();
                $branchId = $defaultBranch->id;
            }

            // 2. COMPARATIVA Y CREACIÓN AL VUELO DE LA VARIANTE
            $cpu = ! empty($data['cpu']) ? trim($data['cpu']) : null;
            $ramGb = ! empty($data['ram_gb']) ? (int) $data['ram_gb'] : null;
            $storageCapacity = ! empty($data['storage_capacity']) ? trim($data['storage_capacity']) : null;
            $grade = strtoupper($data['condition_grade']);

            // Buscar si ya existe la variante con esa combinación técnica exacta
            $variant = ProductVariant::firstOrCreate(
                [
                    'product_id' => $product->id,
                    'cpu' => $cpu,
                    'ram_gb' => $ramGb,
                    'storage_capacity' => $storageCapacity,
                    'condition_grade' => $grade,
                ],
                [
                    'sku' => $this->generateVariantSku($product, $cpu, $ramGb, $storageCapacity, $grade),
                    'storage_type' => $data['storage_type'] ?? 'SSD NVMe',
                    'gpu' => ! empty($data['gpu']) ? trim($data['gpu']) : 'Integrada',
                    'warranty_months' => $product->calculateWarrantyForGrade($grade),
                    'price' => 0.00, // Queda lista para fijación masiva de precios
                    'is_active' => true,
                ]
            );

            // 3. REGISTRO / ACTUALIZACIÓN DE LA UNIDAD FÍSICA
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

            $unit->load(['product.brand', 'product.category', 'variant', 'branch', 'tester']);

            return response()->json([
                'message' => 'Equipo procesado e ingresado al inventario correctamente.',
                'data' => $this->unitData($unit),
                'variant_created' => $variant->wasRecentlyCreated,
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
            ->with(['product.brand', 'variant', 'branch'])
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

    private function generateVariantSku(Product $product, ?string $cpu, ?int $ramGb, ?string $storage, string $grade): string
    {
        $parts = [
            $product->sku_base ?: Str::slug($product->model_name),
            $cpu ? Str::slug($cpu) : null,
            $ramGb ? $ramGb.'GB' : null,
            $storage ? Str::slug($storage) : null,
            'CAT-'.$grade,
        ];

        $baseSku = strtoupper(implode('-', array_filter($parts)));
        $sku = $baseSku;
        $suffix = 2;

        while (ProductVariant::where('sku', $sku)->exists()) {
            $sku = $baseSku.'-'.$suffix++;
        }

        return $sku;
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
            'product' => $unit->product ? [
                'id' => $unit->product->id,
                'model_name' => $unit->product->model_name,
                'sku_base' => $unit->product->sku_base,
                'brand_name' => $unit->product->brand?->name,
                'category_name' => $unit->product->category?->name,
                'cover_image_url' => $unit->product->cover_image_path ? \Storage::disk('public')->url($unit->product->cover_image_path) : null,
            ] : null,
            'variant' => $unit->variant ? [
                'id' => $unit->variant->id,
                'sku' => $unit->variant->sku,
                'cpu' => $unit->variant->cpu,
                'ram_gb' => $unit->variant->ram_gb,
                'storage_capacity' => $unit->variant->storage_capacity,
                'storage_type' => $unit->variant->storage_type,
                'price' => (float) $unit->variant->price,
                'warranty_months' => (int) $unit->variant->warranty_months,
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
