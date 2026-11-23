<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreProductRequest;
use App\Http\Requests\UpdateProductRequest;
use App\Models\Product;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

class ProductController extends Controller
{
    /**
     * Listado administrativo de Fichas Técnicas / Modelos Master.
     */
    public function index(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'search' => ['sometimes', 'string', 'max:255'],
            'brand_id' => ['sometimes', 'integer', 'exists:brands,id'],
            'category_id' => ['sometimes', 'integer', 'exists:categories,id'],
            'commercial_tier' => ['sometimes', 'string', 'max:50'],
            'is_active' => ['sometimes', 'boolean'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ]);

        $products = Product::query()
            ->with(['brand', 'category'])
            ->withCount('variants')
            ->when(
                ! empty($filters['search']),
                fn ($query) => $query->where(function ($query) use ($filters) {
                    $query->where('model_name', 'like', '%'.$filters['search'].'%')
                        ->orWhere('sku_base', 'like', '%'.$filters['search'].'%')
                        ->orWhereHas('brand', fn ($q) => $q->where('name', 'like', '%'.$filters['search'].'%'))
                        ->orWhereHas('category', fn ($q) => $q->where('name', 'like', '%'.$filters['search'].'%'));
                })
            )
            ->when(
                ! empty($filters['brand_id']),
                fn ($query) => $query->where('brand_id', $filters['brand_id'])
            )
            ->when(
                ! empty($filters['category_id']),
                fn ($query) => $query->where('category_id', $filters['category_id'])
            )
            ->when(
                ! empty($filters['commercial_tier']),
                fn ($query) => $query->where('commercial_tier', $filters['commercial_tier'])
            )
            ->when(
                array_key_exists('is_active', $filters),
                fn ($query) => $query->where('is_active', $filters['is_active'])
            )
            ->orderBy('model_name')
            ->paginate($filters['per_page'] ?? 15);

        return response()->json([
            'data' => $products->through(fn (Product $product) => $this->productData($product)),
        ]);
    }

    /**
     * Crear una nueva Ficha Técnica.
     */
    public function store(StoreProductRequest $request): JsonResponse
    {
        $data = $request->validated();
        $coverImage = $request->file('cover_image');
        unset($data['cover_image']);

        if (empty($data['slug'])) {
            $data['slug'] = $this->generateUniqueSlug($data['model_name']);
        }

        if (empty($data['sku_base'])) {
            $data['sku_base'] = Str::slug($data['model_name']);
        }

        if ($coverImage !== null) {
            $path = $coverImage->store('products', 'public');
            if ($path === false) {
                throw new RuntimeException('No se pudo guardar la imagen oficial del producto.');
            }
            $data['cover_image_path'] = $path;
        }

        $product = Product::create($data);
        $product->load(['brand', 'category']);

        return response()->json([
            'message' => 'Ficha técnica creada correctamente.',
            'data' => $this->productData($product),
        ], 201);
    }

    /**
     * Ver Ficha Técnica con todas sus variantes de hardware (CAT A, B, C, D).
     */
    public function show(Product $product): JsonResponse
    {
        $product->load(['brand', 'category', 'variants' => fn ($q) => $q->orderBy('condition_grade')->orderBy('price')]);

        return response()->json([
            'data' => $this->productData($product, true),
        ]);
    }

    /**
     * Actualizar una Ficha Técnica.
     */
    public function update(UpdateProductRequest $request, Product $product): JsonResponse
    {
        $data = $request->validated();
        $coverImage = $request->file('cover_image');
        unset($data['cover_image']);

        $oldCoverPath = $product->cover_image_path;

        if ($coverImage !== null) {
            $path = $coverImage->store('products', 'public');
            if ($path === false) {
                throw new RuntimeException('No se pudo guardar la imagen oficial del producto.');
            }
            $data['cover_image_path'] = $path;
        }

        $product->update($data);

        if ($coverImage !== null && $oldCoverPath !== null
            && ! Storage::disk('public')->delete($oldCoverPath)) {
            throw new RuntimeException('No se pudo eliminar la imagen anterior del producto.');
        }

        $product->load(['brand', 'category'])->loadCount('variants');

        return response()->json([
            'message' => 'Ficha técnica actualizada correctamente.',
            'data' => $this->productData($product->refresh()),
        ]);
    }

    /**
     * Eliminar (soft delete) una Ficha Técnica y sus variantes.
     */
    public function destroy(Product $product): JsonResponse
    {
        if ($product->cover_image_path !== null
            && ! Storage::disk('public')->delete($product->cover_image_path)) {
            throw new RuntimeException('No se pudo eliminar la imagen del producto.');
        }

        $product->variants()->delete();
        $product->delete();

        return response()->json([
            'message' => 'Ficha técnica y sus variantes eliminadas correctamente.',
        ]);
    }

    /**
     * Formateador de datos de salida para la API.
     */
    private function productData(Product $product, bool $withVariants = false): array
    {
        $data = [
            'id' => $product->id,
            'brand_id' => $product->brand_id,
            'brand' => $product->brand ? [
                'id' => $product->brand->id,
                'name' => $product->brand->name,
                'slug' => $product->brand->slug,
            ] : null,
            'category_id' => $product->category_id,
            'category' => $product->category ? [
                'id' => $product->category->id,
                'code' => $product->category->code,
                'name' => $product->category->name,
                'requires_specs' => (bool) $product->category->requires_specs,
                'warranties' => [
                    'A' => $product->category->warranty_a_months,
                    'B' => $product->category->warranty_b_months,
                    'C' => $product->category->warranty_c_months,
                    'D' => $product->category->warranty_d_months,
                ],
            ] : null,
            'model_name' => $product->model_name,
            'slug' => $product->slug,
            'sku_base' => $product->sku_base,
            'commercial_tier' => $product->commercial_tier,
            'form_factor' => $product->form_factor,
            'screen_size' => $product->screen_size,
            'screen_resolution' => $product->screen_resolution,
            'screen_type' => $product->screen_type,
            'is_touch' => (bool) $product->is_touch,
            'keyboard_type' => $product->keyboard_type,
            'has_webcam' => (bool) $product->has_webcam,
            'connectivity_ports' => $product->connectivity_ports,
            'cover_image_url' => $product->cover_image_path !== null
                ? Storage::disk('public')->url($product->cover_image_path)
                : null,
            'commercial_description' => $product->commercial_description,
            'warranty_override_months' => $product->warranty_override_months,
            'is_active' => (bool) $product->is_active,
            'variants_count' => $product->variants_count ?? $product->variants()->count(),
            'created_at' => $product->created_at,
            'updated_at' => $product->updated_at,
        ];

        if ($withVariants) {
            $data['variants'] = $product->variants->map(fn ($v) => [
                'id' => $v->id,
                'product_id' => $v->product_id,
                'sku' => $v->sku,
                'cpu' => $v->cpu,
                'ram_gb' => $v->ram_gb,
                'storage_capacity' => $v->storage_capacity,
                'storage_type' => $v->storage_type,
                'gpu' => $v->gpu,
                'condition_grade' => $v->condition_grade,
                'price' => (float) $v->price,
                'warranty_months' => (int) $v->warranty_months,
                'is_active' => (bool) $v->is_active,
            ]);
        }

        return $data;
    }

    /**
     * Generador de slug único.
     */
    private function generateUniqueSlug(string $name): string
    {
        $baseSlug = Str::slug($name) ?: 'modelo';
        $slug = $baseSlug;
        $suffix = 2;

        while (Product::query()->where('slug', $slug)->exists()) {
            $slug = $baseSlug.'-'.$suffix++;
        }

        return $slug;
    }
}
