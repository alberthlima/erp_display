<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreProductVariantRequest;
use App\Http\Requests\UpdateProductVariantRequest;
use App\Models\Product;
use App\Models\ProductVariant;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class ProductVariantController extends Controller
{
    /**
     * Listado de variantes de hardware con filtro por producto o grado.
     */
    public function index(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'product_id' => ['sometimes', 'integer', 'exists:products,id'],
            'condition_grade' => ['sometimes', 'string', 'in:A,B,C,D'],
            'is_active' => ['sometimes', 'boolean'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ]);

        $variants = ProductVariant::query()
            ->with(['product.brand', 'product.category'])
            ->when(
                ! empty($filters['product_id']),
                fn ($query) => $query->where('product_id', $filters['product_id'])
            )
            ->when(
                ! empty($filters['condition_grade']),
                fn ($query) => $query->where('condition_grade', $filters['condition_grade'])
            )
            ->when(
                array_key_exists('is_active', $filters),
                fn ($query) => $query->where('is_active', $filters['is_active'])
            )
            ->orderBy('product_id')
            ->orderBy('condition_grade')
            ->paginate($filters['per_page'] ?? 30);

        return response()->json([
            'data' => $variants,
        ]);
    }

    /**
     * Crear una nueva variante comercial (Hardware + CAT A, B, C, D + Precio).
     */
    public function store(StoreProductVariantRequest $request): JsonResponse
    {
        $data = $request->validated();
        $product = Product::with('category')->findOrFail($data['product_id']);

        // Calcular garantía si no viene explícita
        if (empty($data['warranty_months'])) {
            $data['warranty_months'] = $product->calculateWarrantyForGrade($data['condition_grade']);
        }

        // Auto-generar SKU si no viene
        if (empty($data['sku'])) {
            $parts = [
                $product->sku_base ?: Str::slug($product->model_name),
                $data['cpu'] ? Str::slug($data['cpu']) : null,
                $data['ram_gb'] ? $data['ram_gb'].'GB' : null,
                $data['storage_capacity'] ? Str::slug($data['storage_capacity']) : null,
                'CAT-'.$data['condition_grade'],
            ];
            $baseSku = strtoupper(implode('-', array_filter($parts)));
            $sku = $baseSku;
            $suffix = 2;
            while (ProductVariant::where('sku', $sku)->exists()) {
                $sku = $baseSku.'-'.$suffix++;
            }
            $data['sku'] = $sku;
        }

        $variant = ProductVariant::create($data);

        return response()->json([
            'message' => 'Variante creada correctamente.',
            'data' => $variant,
        ], 201);
    }

    /**
     * Ver detalle de una variante.
     */
    public function show(ProductVariant $variant): JsonResponse
    {
        $variant->load(['product.brand', 'product.category']);

        return response()->json([
            'data' => $variant,
        ]);
    }

    /**
     * Actualizar una variante.
     */
    public function update(UpdateProductVariantRequest $request, ProductVariant $variant): JsonResponse
    {
        $data = $request->validated();

        // Si cambia el grado y no se envió garantía manual, recalcularla
        if (! empty($data['condition_grade']) && empty($data['warranty_months'])) {
            $product = $variant->product()->with('category')->first();
            if ($product) {
                $data['warranty_months'] = $product->calculateWarrantyForGrade($data['condition_grade']);
            }
        }

        $variant->update($data);

        return response()->json([
            'message' => 'Variante actualizada correctamente.',
            'data' => $variant->refresh(),
        ]);
    }

    /**
     * Eliminar (soft delete) una variante.
     */
    public function destroy(ProductVariant $variant): JsonResponse
    {
        $variant->delete();

        return response()->json([
            'message' => 'Variante eliminada correctamente.',
        ]);
    }
}
