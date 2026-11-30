<?php

namespace App\Http\Controllers;

use App\Models\InventoryUnit;
use App\Services\VariantService;
use App\Services\WarrantyCalculatorService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class InventoryUnitController extends Controller
{
    public function __construct(
        private readonly WarrantyCalculatorService $warrantyCalculator,
        private readonly VariantService $variantService
    ) {
    }

    /**
     * Métricas y estadísticas de inventario físico por estado de Vania y grado.
     */
    public function stats(Request $request): JsonResponse
    {
        $branchId = $request->query('branch_id');

        $base = InventoryUnit::query()
            ->when($branchId, fn ($q) => $q->where('branch_id', $branchId));

        $total = (clone $base)->count();
        $disponibles = (clone $base)
            ->whereIn('status', ['DISPONIBLE', 'DISPONIBLE_CON_DETALLE'])
            ->where('is_approved', true)
            ->count();
        $pendientes = (clone $base)
            ->whereIn('status', ['DISPONIBLE', 'DISPONIBLE_CON_DETALLE'])
            ->where('is_approved', false)
            ->count();
        $taller = (clone $base)->whereIn('status', ['EN_ESPERA_REPUESTO', 'EN_TESTEO'])->count();
        $baja = (clone $base)->whereIn('status', ['PARA_REPUESTO', 'SIN_SOLUCION'])->count();
        $transito = (clone $base)->where('status', 'EN_TRANSITO')->count();
        $vendidos = (clone $base)->where('status', 'VENDIDO')->count();

        return response()->json([
            'total' => $total,
            'disponibles' => $disponibles,
            'pendientes_aprobacion' => $pendientes,
            'taller' => $taller,
            'baja' => $baja,
            'transito' => $transito,
            'vendidos' => $vendidos,
        ]);
    }

    /**
     * Listado general de unidades serializadas en inventario con filtros de almacén, modelo, CAT y estados de Vania.
     */
    public function index(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'search' => ['sometimes', 'nullable', 'string', 'max:255'],
            'branch_id' => ['sometimes', 'nullable', 'integer', 'exists:branches,id'],
            'category_id' => ['sometimes', 'nullable', 'integer', 'exists:categories,id'],
            'brand_id' => ['sometimes', 'nullable', 'integer', 'exists:brands,id'],
            'product_id' => ['sometimes', 'nullable', 'integer', 'exists:products,id'],
            'status' => ['sometimes', 'nullable', 'string'],
            'condition_grade' => ['sometimes', 'nullable', 'string', 'in:A,B,C+,C,D'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ]);

        $units = InventoryUnit::query()
            ->with(['product.brand', 'product.category', 'variant.prices', 'branch', 'tester', 'approver'])
            ->when(! empty($filters['search']), function ($query) use ($filters) {
                $search = trim($filters['search']);
                $query->where(function ($q) use ($search) {
                    $q->where('serial', 'ilike', "%{$search}%")
                      ->orWhere('serial_tapa', 'ilike', "%{$search}%")
                      ->orWhere('serial_alias', 'ilike', "%{$search}%")
                      ->orWhere('details', 'ilike', "%{$search}%")
                      ->orWhereHas('product', fn ($p) => $p->where('model_name', 'ilike', "%{$search}%")->orWhere('sku_base', 'ilike', "%{$search}%"))
                      ->orWhereHas('variant', fn ($v) => $v->where('sku', 'ilike', "%{$search}%")->orWhere('cpu', 'ilike', "%{$search}%"));
                });
            })
            ->when(! empty($filters['branch_id']), fn ($q) => $q->where('branch_id', $filters['branch_id']))
            ->when(! empty($filters['product_id']), fn ($q) => $q->where('product_id', $filters['product_id']))
            ->when(! empty($filters['category_id']), fn ($q) => $q->whereHas('product', fn ($p) => $p->where('category_id', $filters['category_id'])))
            ->when(! empty($filters['brand_id']), fn ($q) => $q->whereHas('product', fn ($p) => $p->where('brand_id', $filters['brand_id'])))
            ->when(! empty($filters['status']), fn ($q) => $q->where('status', $filters['status']))
            ->when(! empty($filters['condition_grade']), fn ($q) => $q->where('condition_grade', $filters['condition_grade']))
            ->latest('id')
            ->paginate($filters['per_page'] ?? 25);

        return response()->json([
            'data' => $units->through(fn (InventoryUnit $unit) => $this->formatUnit($unit)),
        ]);
    }

    /**
     * Ver ficha de una unidad serializada específica.
     */
    public function show(InventoryUnit $inventory_unit): JsonResponse
    {
        $inventory_unit->load(['product.brand', 'product.category', 'variant.prices', 'branch', 'tester', 'approver']);

        return response()->json([
            'data' => $this->formatUnit($inventory_unit, true),
        ]);
    }

    /**
     * Historial unificado de movimientos y reclasificaciones de grado de una unidad.
     */
    public function movements(InventoryUnit $inventory_unit): JsonResponse
    {
        $movements = $inventory_unit->movements()
            ->with(['user:id,name,email', 'fromBranch:id,name,code', 'toBranch:id,name,code'])
            ->get();

        $gradeHistory = $inventory_unit->gradeHistory()
            ->with('user:id,name,email')
            ->get();

        return response()->json([
            'data' => [
                'movements' => $movements,
                'grade_history' => $gradeHistory,
            ],
        ]);
    }

    /**
     * Formateador enriquecido con cálculo automático de garantía y precio vigente.
     */
    private function formatUnit(InventoryUnit $unit, bool $detailed = false): array
    {
        $product = $unit->product;
        $variant = $unit->variant;
        $effectivePrice = $unit->effectivePrice();

        // Cálculo dinámico de garantía
        $warrantyInfo = $this->warrantyCalculator->calculate(
            categoryId: $product?->category_id,
            grade: $unit->condition_grade,
            price: $effectivePrice,
            productId: $unit->product_id
        );

        $data = [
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
            'price' => $effectivePrice,
            'price_override' => $unit->price_override,
            'cost' => $unit->cost,
            'is_approved' => (bool) $unit->is_approved,
            'tested_at' => $unit->tested_at?->format('d/m/Y H:i'),
            'approved_at' => $unit->approved_at?->format('d/m/Y H:i'),

            // Coberturas de garantía calculadas
            'warranty' => [
                'hardware_months' => $warrantyInfo['hardware_months'],
                'battery_months' => $warrantyInfo['battery_months'],
                'battery_label' => $warrantyInfo['battery_label'],
                'summary' => $warrantyInfo['summary'],
                'observations' => $warrantyInfo['observations'],
            ],

            // Sucursal / Almacén actual
            'branch' => $unit->branch ? [
                'id' => $unit->branch->id,
                'name' => $unit->branch->name,
                'code' => $unit->branch->code,
                'city' => $unit->branch->city,
                'type' => $unit->branch->type,
            ] : null,

            // Producto Master (Ficha Técnica)
            'product' => $product ? [
                'id' => $product->id,
                'model_name' => $product->model_name,
                'sku_base' => $product->sku_base,
                'commercial_tier' => $product->commercial_tier,
                'form_factor' => $product->form_factor,
                'brand_name' => $product->brand?->name,
                'category_name' => $product->category?->name,
                'cover_image_url' => $product->cover_image_path ? Storage::disk('public')->url($product->cover_image_path) : null,
                'specs' => $product->specs ?? (object) [],
            ] : null,

            // Variante Técnica (Hardware)
            'variant' => $variant ? [
                'id' => $variant->id,
                'sku' => $variant->sku,
                'label' => $this->variantService->label($variant),
                'cpu' => $variant->cpu,
                'ram_gb' => $variant->ram_gb,
                'storage_capacity' => $variant->storage_capacity,
                'storage_type' => $variant->storage_type,
                'gpu' => $variant->gpu,
                'variant_attrs' => $variant->variant_attrs ?? (object) [],
            ] : null,

            // Trazabilidad humana
            'tester' => $unit->tester ? [
                'id' => $unit->tester->id,
                'name' => $unit->tester->name,
                'email' => $unit->tester->email,
            ] : null,
            'approver' => $unit->approver ? [
                'id' => $unit->approver->id,
                'name' => $unit->approver->name,
                'email' => $unit->approver->email,
            ] : null,
        ];

        return $data;
    }
}
