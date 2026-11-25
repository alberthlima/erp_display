<?php

namespace App\Http\Controllers;

use App\Models\Category;
use App\Models\Product;
use App\Models\WarrantyRule;
use App\Services\WarrantyCalculatorService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class WarrantyRuleController extends Controller
{
    public function __construct(private readonly WarrantyCalculatorService $calculator)
    {
    }

    /**
     * Listado completo de reglas de garantía.
     */
    public function index(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'category_id' => ['sometimes', 'nullable', 'integer', 'exists:categories,id'],
            'product_id' => ['sometimes', 'nullable', 'integer', 'exists:products,id'],
            'condition_grade' => ['sometimes', 'nullable', 'string', 'max:10'],
            'is_active' => ['sometimes', 'boolean'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ]);

        $rules = WarrantyRule::query()
            ->with(['category:id,name,code', 'product:id,model_name,sku_base'])
            ->when(! empty($filters['category_id']), fn ($q) => $q->where('category_id', $filters['category_id']))
            ->when(! empty($filters['product_id']), fn ($q) => $q->where('product_id', $filters['product_id']))
            ->when(! empty($filters['condition_grade']), fn ($q) => $q->where('condition_grade', $filters['condition_grade']))
            ->when(array_key_exists('is_active', $filters), fn ($q) => $q->where('is_active', $filters['is_active']))
            ->orderByDesc('priority')
            ->orderBy('category_id')
            ->orderBy('min_price')
            ->paginate($filters['per_page'] ?? 50);

        return response()->json([
            'data' => $rules,
        ]);
    }

    /**
     * Crear una nueva regla de garantía.
     */
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'category_id' => ['nullable', 'exists:categories,id'],
            'product_id' => ['nullable', 'exists:products,id'],
            'condition_grade' => ['required', 'string', 'max:10'],
            'min_price' => ['nullable', 'numeric', 'min:0'],
            'max_price' => ['nullable', 'numeric', 'min:0'],
            'hardware_months' => ['required', 'integer', 'min:0', 'max:120'],
            'battery_months' => ['nullable', 'integer', 'min:0', 'max:120'],
            'battery_override_only' => ['sometimes', 'boolean'],
            'observations' => ['nullable', 'string', 'max:255'],
            'priority' => ['sometimes', 'integer'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        $rule = WarrantyRule::create($data);
        $rule->load(['category:id,name,code', 'product:id,model_name,sku_base']);

        return response()->json([
            'message' => 'Regla de garantía creada correctamente.',
            'data' => $rule,
        ], 201);
    }

    /**
     * Ver detalle de una regla.
     */
    public function show(WarrantyRule $warrantyRule): JsonResponse
    {
        $warrantyRule->load(['category:id,name,code', 'product:id,model_name,sku_base']);

        return response()->json([
            'data' => $warrantyRule,
        ]);
    }

    /**
     * Actualizar una regla existente.
     */
    public function update(Request $request, WarrantyRule $warrantyRule): JsonResponse
    {
        $data = $request->validate([
            'category_id' => ['nullable', 'exists:categories,id'],
            'product_id' => ['nullable', 'exists:products,id'],
            'condition_grade' => ['sometimes', 'required', 'string', 'max:10'],
            'min_price' => ['nullable', 'numeric', 'min:0'],
            'max_price' => ['nullable', 'numeric', 'min:0'],
            'hardware_months' => ['sometimes', 'required', 'integer', 'min:0', 'max:120'],
            'battery_months' => ['nullable', 'integer', 'min:0', 'max:120'],
            'battery_override_only' => ['sometimes', 'boolean'],
            'observations' => ['nullable', 'string', 'max:255'],
            'priority' => ['sometimes', 'integer'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        $warrantyRule->update($data);
        $warrantyRule->load(['category:id,name,code', 'product:id,model_name,sku_base']);

        return response()->json([
            'message' => 'Regla de garantía actualizada correctamente.',
            'data' => $warrantyRule,
        ]);
    }

    /**
     * Eliminar (soft delete) una regla.
     */
    public function destroy(WarrantyRule $warrantyRule): JsonResponse
    {
        $warrantyRule->delete();

        return response()->json([
            'message' => 'Regla de garantía eliminada correctamente.',
        ]);
    }

    /**
     * Endpoint simulador / calculador de garantía para pruebas o visualización al vuelo.
     */
    public function calculate(Request $request): JsonResponse
    {
        $data = $request->validate([
            'category_id' => ['nullable', 'integer', 'exists:categories,id'],
            'product_id' => ['nullable', 'integer', 'exists:products,id'],
            'condition_grade' => ['required', 'string', 'max:10'],
            'price' => ['nullable', 'numeric', 'min:0'],
        ]);

        $result = $this->calculator->calculate(
            categoryId: $data['category_id'] ?? null,
            grade: $data['condition_grade'],
            price: isset($data['price']) ? (float) $data['price'] : null,
            productId: $data['product_id'] ?? null
        );

        return response()->json([
            'data' => $result,
        ]);
    }
}
