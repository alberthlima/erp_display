<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreProductRequest;
use App\Http\Requests\UpdateProductRequest;
use App\Models\Product;
use App\Services\VariantService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

class ProductController extends Controller
{
    public function __construct(private readonly VariantService $variants)
    {
    }

    /**
     * Listado administrativo de Fichas Técnicas / Modelos Master.
     */
    public function index(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'search' => ['sometimes', 'nullable', 'string', 'max:255'],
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
        $galleryImages = $request->file('gallery', []);
        unset($data['cover_image'], $data['gallery']);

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

        if (! empty($galleryImages)) {
            $galleryPaths = [];
            foreach ($galleryImages as $img) {
                $saved = $img->store('products/gallery', 'public');
                if ($saved) {
                    $galleryPaths[] = $saved;
                }
            }
            $data['official_images'] = $galleryPaths;
        }

        $product = Product::create($data);
        $product->load(['brand', 'category']);

        return response()->json([
            'message' => 'Ficha técnica creada correctamente.',
            'data' => $this->productData($product),
        ], 201);
    }

    /**
     * Ver Ficha Técnica con sus variantes técnicas y la matriz de precios por CAT.
     */
    public function show(Product $product): JsonResponse
    {
        $product->load([
            'brand',
            'category',
            'variants' => fn ($q) => $q->orderBy('sku'),
            'variants.prices',
        ]);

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
        $galleryImages = $request->file('gallery', []);
        unset($data['cover_image'], $data['gallery']);

        $oldCoverPath = $product->cover_image_path;

        if ($coverImage !== null) {
            $path = $coverImage->store('products', 'public');
            if ($path === false) {
                throw new RuntimeException('No se pudo guardar la imagen oficial del producto.');
            }
            $data['cover_image_path'] = $path;
        }

        if (! empty($galleryImages)) {
            if (is_array($product->official_images)) {
                foreach ($product->official_images as $oldP) {
                    Storage::disk('public')->delete($oldP);
                }
            }
            $galleryPaths = [];
            foreach ($galleryImages as $img) {
                $saved = $img->store('products/gallery', 'public');
                if ($saved) {
                    $galleryPaths[] = $saved;
                }
            }
            $data['official_images'] = $galleryPaths;
        }

        $product->update($data);

        if ($coverImage !== null && $oldCoverPath !== null && Storage::disk('public')->exists($oldCoverPath)) {
            Storage::disk('public')->delete($oldCoverPath);
        }

        $product->refresh()->load(['brand', 'category'])->loadCount('variants');

        return response()->json([
            'message' => 'Ficha técnica actualizada correctamente.',
            'data' => $this->productData($product),
        ]);
    }

    /**
     * Gestión directa y rápida de galería e imagen de portada desde el modal dedicado.
     */
    public function updateImages(Request $request, Product $product): JsonResponse
    {
        $request->validate([
            'cover_image' => ['sometimes', 'nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:10240'],
            'remove_cover' => ['sometimes', 'boolean'],
            'gallery' => ['sometimes', 'nullable', 'array', 'max:5'],
            'gallery.*' => ['image', 'mimes:jpg,jpeg,png,webp', 'max:10240'],
            'delete_gallery_urls' => ['sometimes', 'nullable', 'array'],
            'delete_gallery_urls.*' => ['string'],
        ]);

        // 1. Portada
        if ($request->boolean('remove_cover') && $product->cover_image_path) {
            Storage::disk('public')->delete($product->cover_image_path);
            $product->cover_image_path = null;
        } elseif ($request->hasFile('cover_image')) {
            if ($product->cover_image_path && Storage::disk('public')->exists($product->cover_image_path)) {
                Storage::disk('public')->delete($product->cover_image_path);
            }
            $product->cover_image_path = $request->file('cover_image')->store('products', 'public');
        }

        // 2. Galería de chasis
        $currentGallery = is_array($product->official_images) ? $product->official_images : [];

        // Eliminar fotos seleccionadas
        if ($request->has('delete_gallery_urls')) {
            $deleteUrls = $request->input('delete_gallery_urls', []);
            $remaining = [];
            foreach ($currentGallery as $path) {
                $url = Storage::disk('public')->url($path);
                if (in_array($url, $deleteUrls, true) || in_array($path, $deleteUrls, true)) {
                    Storage::disk('public')->delete($path);
                } else {
                    $remaining[] = $path;
                }
            }
            $currentGallery = $remaining;
        }

        // Agregar nuevas fotos a la galería
        if ($request->hasFile('gallery')) {
            foreach ($request->file('gallery') as $file) {
                $saved = $file->store('products/gallery', 'public');
                if ($saved) {
                    $currentGallery[] = $saved;
                }
            }
        }

        $product->official_images = array_values($currentGallery);
        $product->save();

        return response()->json([
            'message' => 'Galería de imágenes actualizada correctamente.',
            'data' => $this->productData($product->fresh(['brand', 'category'])),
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
        $category = $product->category;

        $data = [
            'id' => $product->id,
            'brand_id' => $product->brand_id,
            'brand' => $product->brand ? [
                'id' => $product->brand->id,
                'name' => $product->brand->name,
                'slug' => $product->brand->slug,
            ] : null,
            'category_id' => $product->category_id,
            'category' => $category ? [
                'id' => $category->id,
                'code' => $category->code,
                'name' => $category->name,
                'requires_specs' => (bool) $category->requires_specs,
                'attributes_schema' => $category->attributes_schema ?? [],
                'variant_schema' => $category->variant_schema ?? [],
                'warranties' => [
                    'A' => $product->calculateWarrantyForGrade('A'),
                    'B' => $product->calculateWarrantyForGrade('B'),
                    'C' => $product->calculateWarrantyForGrade('C'),
                    'D' => $product->calculateWarrantyForGrade('D'),
                ],
            ] : null,
            'model_name' => $product->model_name,
            'slug' => $product->slug,
            'sku_base' => $product->sku_base,
            'commercial_tier' => $product->commercial_tier,
            'form_factor' => $product->form_factor,
            'specs' => $product->specs ?? (object) [],
            'cover_image_url' => $product->cover_image_path !== null
                ? Storage::disk('public')->url($product->cover_image_path)
                : null,
            'official_images_urls' => is_array($product->official_images)
                ? array_values(array_map(fn ($p) => Storage::disk('public')->url($p), $product->official_images))
                : [],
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
                'label' => $this->variants->label($v),
                'cpu' => $v->cpu,
                'ram_gb' => $v->ram_gb,
                'storage_capacity' => $v->storage_capacity,
                'storage_type' => $v->storage_type,
                'gpu' => $v->gpu,
                'variant_attrs' => $v->variant_attrs ?? (object) [],
                'prices' => $v->prices->mapWithKeys(fn ($p) => [$p->grade => $p->price]),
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

    /**
     * Asistente inteligente para redactar descripción comercial, sugerir specs y dar enlace oficial.
     */
    public function aiSuggest(Request $request): JsonResponse
    {
        $data = $request->validate([
            'model_name' => ['required', 'string', 'max:150'],
            'brand_id' => ['sometimes', 'nullable', 'integer', 'exists:brands,id'],
            'category_id' => ['sometimes', 'nullable', 'integer', 'exists:categories,id'],
        ]);

        $modelName = trim($data['model_name']);
        $brand = ! empty($data['brand_id']) ? \App\Models\Brand::find($data['brand_id']) : null;
        $category = ! empty($data['category_id']) ? \App\Models\Category::find($data['category_id']) : null;

        $brandName = $brand?->name ?? 'Equipo Corporativo';
        $categoryName = $category?->name ?? 'Portátil';

        // Detección de tamaño de pantalla por nomenclatura habitual
        $screenSize = '14"';
        if (preg_match('/15|55\d{2}|35\d{2}|e5/i', $modelName)) {
            $screenSize = '15.6"';
        } elseif (preg_match('/13|x3|73\d{2}|yoga 13/i', $modelName)) {
            $screenSize = '13.3"';
        } elseif (preg_match('/12|x2/i', $modelName)) {
            $screenSize = '12.5"';
        } elseif (preg_match('/17/i', $modelName)) {
            $screenSize = '17.3"';
        }

        $resolution = '1920x1080 FHD Antirreflejo';
        if (preg_match('/4k|uhd/i', $modelName)) {
            $resolution = '3840x2160 4K UHD';
        } elseif (preg_match('/qhd|2k/i', $modelName)) {
            $resolution = '2560x1440 2K QHD';
        }

        // Párrafo comercial enriquecido
        $description = "El {$brandName} {$modelName} es un equipo de alto rendimiento diseñado para entornos corporativos y profesionales exigentes. "
            . "Destaca por su chasis de aleación de magnesio y aluminio con certificación de durabilidad de grado militar, ofreciendo máxima resistencia y portabilidad. "
            . "Cuenta con una pantalla nítida {$screenSize} de alta fidelidad visual, teclado ergonómico de precisión y avanzada conectividad con puertos USB-C Thunderbolt, USB 3.1 y salida HDMI de alta velocidad. "
            . "Una solución confiable, veloz y optimizada para multitarea intensiva, análisis de datos y trabajo híbrido.";

        // Specs dinámicas sugeridas
        $specs = [
            'pulgadas' => $screenSize,
            'resolucion' => $resolution,
            'teclado' => 'Español Latinoamericano / Retroiluminado',
            'puertos' => '2x USB 3.1, 1x USB-C / Thunderbolt, HDMI 1.4b, RJ-45 Gigabit, Lector MicroSD, Audio Combo',
            'camara' => '720p HD con obturador de privacidad ThinkShutter / Cámara Web integrada',
            'conectividad' => 'Wi-Fi 6 (802.11ax) + Bluetooth 5.1',
            'peso' => '1.5 kg aprox.',
            'materiales' => 'Polímero reforzado con fibra de vidrio y magnesio',
        ];

        // Enlaces oficiales de soporte / fabricante
        $cleanModel = urlencode($modelName);
        $officialUrl = match (strtoupper($brandName)) {
            'LENOVO' => "https://psref.lenovo.com/Search?q={$cleanModel}",
            'DELL' => "https://www.dell.com/support/home/es-bo/products?app=products&searchtext={$cleanModel}",
            'HP' => "https://www.google.com/search?q=" . urlencode("hp quickspecs {$modelName}"),
            'APPLE' => "https://support.apple.com/es-es/HT201300",
            default => "https://www.google.com/search?q=" . urlencode("{$brandName} {$modelName} technical specifications datasheet pdf"),
        };

        $imageSearchUrl = "https://www.google.com/search?tbm=isch&q=" . urlencode("{$brandName} {$modelName} white background png");

        return response()->json([
            'message' => 'Ficha sugerida generada con éxito.',
            'data' => [
                'commercial_description' => $description,
                'specs' => $specs,
                'official_url' => $officialUrl,
                'image_search_url' => $imageSearchUrl,
                'suggested_sku' => strtoupper(Str::slug("{$brandName}-{$modelName}")),
            ],
        ]);
    }
}
