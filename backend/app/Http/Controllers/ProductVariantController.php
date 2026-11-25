<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreProductVariantRequest;
use App\Http\Requests\UpdateProductVariantRequest;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Services\VariantService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ProductVariantController extends Controller
{
    public function __construct(private readonly VariantService $variants)
    {
    }

    /**
     * Listado de variantes técnicas con filtro por producto.
     */
    public function index(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'product_id' => ['sometimes', 'integer', 'exists:products,id'],
            'is_active' => ['sometimes', 'boolean'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ]);

        $variants = ProductVariant::query()
            ->with(['product.brand', 'product.category', 'prices'])
            ->when(
                ! empty($filters['product_id']),
                fn ($query) => $query->where('product_id', $filters['product_id'])
            )
            ->when(
                array_key_exists('is_active', $filters),
                fn ($query) => $query->where('is_active', $filters['is_active'])
            )
            ->orderBy('product_id')
            ->orderBy('sku')
            ->paginate($filters['per_page'] ?? 30);

        return response()->json([
            'data' => $variants->through(fn (ProductVariant $v) => $this->variantData($v)),
        ]);
    }

    /**
     * Crear una variante técnica (solo hardware). Opcionalmente fija precios por CAT.
     */
    public function store(StoreProductVariantRequest $request): JsonResponse
    {
        $data = $request->validated();
        $product = Product::with('category')->findOrFail($data['product_id']);

        $variant = DB::transaction(function () use ($data, $product) {
            [$variant, $created] = $this->variants->findOrCreate(
                $product,
                $data,
                $data['sku'] ?? null,
                $data['is_active'] ?? true
            );

            if (! $created) {
                throw ValidationException::withMessages([
                    'variant' => 'Ya existe una variante con esa combinación técnica para este producto.',
                ]);
            }

            if (! empty($data['prices'])) {
                $this->variants->syncPrices($variant, $data['prices']);
            }

            return $variant;
        });

        return response()->json([
            'message' => 'Variante creada correctamente.',
            'data' => $this->variantData($variant->load('prices')),
        ], 201);
    }

    /**
     * Ver detalle de una variante.
     */
    public function show(ProductVariant $variant): JsonResponse
    {
        $variant->load(['product.brand', 'product.category', 'prices']);

        return response()->json([
            'data' => $this->variantData($variant),
        ]);
    }

    /**
     * Actualizar una variante.
     */
    public function update(UpdateProductVariantRequest $request, ProductVariant $variant): JsonResponse
    {
        $data = $request->validated();
        $prices = $data['prices'] ?? null;
        unset($data['prices']);

        DB::transaction(function () use ($variant, $data, $prices) {
            $variant->fill($data);

            $duplicate = ProductVariant::withTrashed()
                ->where('product_id', $variant->product_id)
                ->where('id', '!=', $variant->id)
                ->where('signature', ProductVariant::makeSignature($variant->only(ProductVariant::COLUMN_KEYS) + [
                    'variant_attrs' => $variant->variant_attrs,
                ]))
                ->exists();

            if ($duplicate) {
                throw ValidationException::withMessages([
                    'variant' => 'Ya existe otra variante con esa combinación técnica para este producto.',
                ]);
            }

            $variant->save();

            if ($prices) {
                $this->variants->syncPrices($variant, $prices);
            }
        });

        return response()->json([
            'message' => 'Variante actualizada correctamente.',
            'data' => $this->variantData($variant->refresh()->load('prices')),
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

    private function variantData(ProductVariant $variant): array
    {
        return [
            'id' => $variant->id,
            'product_id' => $variant->product_id,
            'product' => $variant->relationLoaded('product') && $variant->product ? [
                'id' => $variant->product->id,
                'model_name' => $variant->product->model_name,
                'brand_name' => $variant->product->brand?->name,
                'category_name' => $variant->product->category?->name,
            ] : null,
            'sku' => $variant->sku,
            'label' => $this->variants->label($variant),
            'cpu' => $variant->cpu,
            'ram_gb' => $variant->ram_gb,
            'storage_capacity' => $variant->storage_capacity,
            'storage_type' => $variant->storage_type,
            'gpu' => $variant->gpu,
            'variant_attrs' => $variant->variant_attrs ?? (object) [],
            'prices' => $variant->prices->mapWithKeys(fn ($p) => [$p->grade => $p->price]),
            'is_active' => (bool) $variant->is_active,
        ];
    }
}
