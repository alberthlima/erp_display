<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreProductRequest;
use App\Http\Requests\UpdateProductRequest;
use App\Models\Brand;
use App\Models\Category;
use App\Models\Product;
use App\Services\VariantService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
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
        $removeCover = $request->boolean('remove_cover');
        $deleteGalleryUrls = $request->input('delete_gallery_urls', []);
        unset($data['cover_image'], $data['gallery'], $data['remove_cover'], $data['delete_gallery_urls']);

        $oldCoverPath = $product->cover_image_path;

        if ($coverImage !== null) {
            $path = $coverImage->store('products', 'public');
            if ($path === false) {
                throw new RuntimeException('No se pudo guardar la imagen oficial del producto.');
            }
            $data['cover_image_path'] = $path;
        } elseif ($removeCover) {
            $data['cover_image_path'] = null;
        }

        $currentGallery = is_array($product->official_images) ? $product->official_images : [];
        $galleryChanged = false;

        if (! empty($deleteGalleryUrls) && is_array($deleteGalleryUrls)) {
            $remaining = [];
            foreach ($currentGallery as $path) {
                $url = $this->publicDisk()->url($path);
                if (in_array($url, $deleteGalleryUrls, true) || in_array($path, $deleteGalleryUrls, true)) {
                    Storage::disk('public')->delete($path);
                    $galleryChanged = true;
                } else {
                    $remaining[] = $path;
                }
            }
            $currentGallery = $remaining;
        }

        if (! empty($galleryImages)) {
            foreach ($galleryImages as $img) {
                if (count($currentGallery) >= 4) {
                    break;
                }
                $saved = $img->store('products/gallery', 'public');
                if ($saved) {
                    $currentGallery[] = $saved;
                    $galleryChanged = true;
                }
            }
        }

        if ($galleryChanged) {
            $data['official_images'] = array_values($currentGallery);
        }

        $product->update($data);

        if (($coverImage !== null || $removeCover) && $oldCoverPath !== null && Storage::disk('public')->exists($oldCoverPath)) {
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
            'gallery' => ['sometimes', 'nullable', 'array', 'max:4'],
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
                $url = $this->publicDisk()->url($path);
                if (in_array($url, $deleteUrls, true) || in_array($path, $deleteUrls, true)) {
                    Storage::disk('public')->delete($path);
                } else {
                    $remaining[] = $path;
                }
            }
            $currentGallery = $remaining;
        }

        // Agregar nuevas fotos a la galería (máximo 4 en total)
        if ($request->hasFile('gallery')) {
            foreach ($request->file('gallery') as $file) {
                if (count($currentGallery) >= 4) {
                    break;
                }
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
                ? $this->publicDisk()->url($product->cover_image_path)
                : null,
            'official_images_urls' => is_array($product->official_images)
                ? array_values(array_map(fn ($p) => $this->publicDisk()->url($p), $product->official_images))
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
        $brand = ! empty($data['brand_id']) ? Brand::find($data['brand_id']) : null;
        $category = ! empty($data['category_id']) ? Category::find($data['category_id']) : null;

        $brandName = $brand?->name ?? 'Equipo Corporativo';
        $categoryName = $category?->name ?? 'Portátil';
        $categorySchema = is_array($category?->attributes_schema) ? $category->attributes_schema : [];

        // Si existe Webhook configurado de n8n para enriquecimiento con IA en vivo
        $n8nWebhookUrl = config('services.n8n.enrich_webhook_url');
        if (! empty($n8nWebhookUrl)) {
            try {
                $http = Http::timeout((int) config('services.n8n.timeout', 35));
                $token = config('services.n8n.enrich_webhook_token');
                if (! empty($token)) {
                    $http = $http->withHeaders(['X-ERP-Token' => $token]);
                }

                $response = $http->post($n8nWebhookUrl, [
                    'brand' => $brandName,
                    'model' => $modelName,
                    'category' => $categoryName,
                    'category_schema' => $categorySchema,
                ]);

                if ($response->successful()) {
                    $json = $response->json();
                    $payload = is_array($json) ? ($json['data'] ?? $json) : [];

                    if (! empty($payload['commercial_description'])) {
                        $rawSpecs = is_array($payload['specs'] ?? null) ? $payload['specs'] : [];
                        $cleanSpecs = $this->filterSpecsToSchema($rawSpecs, $categorySchema);

                        return response()->json([
                            'message' => 'Ficha técnica enriquecida con éxito mediante IA (n8n).',
                            'data' => [
                                'canonical_model' => $payload['canonical_model'] ?? $modelName,
                                'commercial_tier' => $this->normalizeCommercialTier($payload['commercial_tier'] ?? null, $payload['canonical_model'] ?? $modelName),
                                'commercial_description' => $payload['commercial_description'],
                                'specs' => $cleanSpecs,
                                'official_url' => $payload['official_url'] ?? ('https://www.google.com/search?q='.urlencode("{$brandName} {$modelName}").'&ie=UTF-8'),
                                'google_search_url' => $payload['google_search_url'] ?? ('https://www.google.com/search?q='.urlencode("{$brandName} {$modelName}").'&ie=UTF-8'),
                                'image_search_url' => $payload['image_search_url'] ?? ('https://www.google.com/search?tbm=isch&q='.urlencode("{$brandName} {$modelName} fondo blanco png")),
                                'suggested_sku' => strtoupper(Str::slug("{$brandName}-{$modelName}")),
                                'source' => 'n8n_ai',
                            ],
                        ]);
                    }
                }
            } catch (\Throwable $e) {
                Log::warning('Fallo llamada a n8n AI webhook, usando generador de respaldo:', [
                    'error' => $e->getMessage(),
                ]);
            }
        }

        $isMonitor = str_contains(strtoupper($categoryName), 'MONITOR');

        // Detección de tamaño de pantalla por nomenclatura habitual
        if ($isMonitor) {
            $screenSize = '24.0"';
            if (preg_match('/27\d{2}|27"/i', $modelName)) {
                $screenSize = '27.0"';
            } elseif (preg_match('/24\d{2}|23\.8/i', $modelName)) {
                $screenSize = '23.8"';
            } elseif (preg_match('/22\d{2}|21\.5/i', $modelName)) {
                $screenSize = '21.5"';
            } elseif (preg_match('/19\d{2}/i', $modelName)) {
                $screenSize = '19.0"';
            }
        } else {
            $screenSize = '14.0"';
            if (preg_match('/15|55\d{2}|35\d{2}|e5/i', $modelName)) {
                $screenSize = '15.6"';
            } elseif (preg_match('/13|x3|73\d{2}|yoga 13/i', $modelName)) {
                $screenSize = '13.3"';
            } elseif (preg_match('/12|x2/i', $modelName)) {
                $screenSize = '12.5"';
            } elseif (preg_match('/17/i', $modelName)) {
                $screenSize = '17.3"';
            }
        }

        $resolution = 'FHD (1920x1080)';
        if (preg_match('/4k|uhd/i', $modelName)) {
            $resolution = '4K UHD (3840x2160)';
        } elseif (preg_match('/qhd|2k/i', $modelName)) {
            $resolution = '2K QHD (2560x1440)';
        }

        // Párrafos comerciales orientados a ventas y gamas de aplicación (sin emojis, con viñetas)
        if ($isMonitor) {
            $description = "El {$brandName} {$modelName} es un monitor profesional diseñado para ofrecer comodidad visual, productividad y alta confiabilidad en entornos de trabajo continuo y oficina moderna.\n\n"
                ."Gamas de aplicación y escenarios recomendados:\n"
                ."• Puestos de trabajo corporativos, oficinas administrativas y despachos profesionales.\n"
                ."• Estaciones de trabajo multitarea, hojas de cálculo extensas y análisis de datos.\n"
                ."• Teletrabajo, educación virtual y configuraciones multipantalla optimizadas.\n\n"
                ."Ventajas clave de rendimiento:\n"
                ."• Panel de alta fidelidad con ángulos de visión amplios y tratamiento antirreflejo para reducir la fatiga ocular.\n"
                ."• Conectividad versátil compatible con PCs de escritorio, laptops corporativas y adaptadores modernos.\n"
                ."• Eficiencia energética certificada y diseño sobrio que optimiza el espacio de trabajo.";

            $candidateSpecs = [
                'screen_size' => $screenSize,
                'screen_resolution' => $resolution,
                'panel_type' => 'IPS',
                'refresh_rate' => '60 Hz',
                'video_inputs' => ['HDMI', 'DisplayPort'],
                'base_type' => 'Inclinable Estándar',
                'vesa_compatible' => true,
            ];
        } else {
            $description = "El {$brandName} {$modelName} es un equipo de alto rendimiento diseñado para satisfacer las demandas operativas de empresas, profesionales y usuarios que requieren confiabilidad y velocidad.\n\n"
                ."Gamas de aplicación y escenarios recomendados:\n"
                ."• Entornos corporativos, gestión empresarial (ERP, CRM) y trabajo híbrido/remoto.\n"
                ."• Análisis de datos, programación, labores académicas y multitarea intensiva.\n"
                ."• Puestos operativos que requieren estabilidad continua y durabilidad comprobada.\n\n"
                ."Ventajas clave de rendimiento:\n"
                ."• Chasis robusto con ingeniería de durabilidad profesional y disipación térmica eficiente.\n"
                ."• Conectividad completa para periféricos de alta velocidad y redes corporativas seguras.\n"
                ."• Excelente relación costo-beneficio para renovación tecnológica y escalabilidad.";

            $candidateSpecs = [
                'screen_size' => $screenSize,
                'screen_resolution' => $resolution,
                'is_touch' => false,
                'keyboard_type' => 'Retroiluminado',
                'has_webcam' => true,
                'ports' => '2x USB 3.1, 1x USB-C, HDMI, RJ-45 Gigabit, Audio Combo',
                'connectivity' => 'Wi-Fi Dual Band + Bluetooth',
            ];
        }

        // Filtrar specs sugeridas contra el schema real de la categoría para evitar 422 al guardar
        $specs = $this->filterSpecsToSchema($candidateSpecs, $categorySchema);

        // Enlaces oficiales de soporte / fabricante
        $cleanModel = urlencode($modelName);
        $officialUrl = match (strtoupper($brandName)) {
            'LENOVO' => "https://psref.lenovo.com/Search?q={$cleanModel}",
            'DELL' => "https://www.dell.com/support/home/es-bo/products?app=products&searchtext={$cleanModel}",
            'HP' => 'https://www.google.com/search?q='.urlencode("hp quickspecs {$modelName}"),
            'APPLE' => 'https://support.apple.com/es-es/HT201300',
            default => 'https://www.google.com/search?q='.urlencode("{$brandName} {$modelName} technical specifications datasheet pdf"),
        };

        $googleSearchUrl = 'https://www.google.com/search?q='.urlencode("{$brandName} {$modelName}").'&ie=UTF-8';
        $imageSearchUrl = 'https://www.google.com/search?tbm=isch&q='.urlencode("{$brandName} {$modelName} fondo blanco png");

        return response()->json([
            'message' => 'Ficha sugerida generada con éxito.',
            'data' => [
                'commercial_tier' => $this->normalizeCommercialTier(null, $modelName),
                'commercial_description' => $description,
                'specs' => $specs,
                'official_url' => $officialUrl,
                'google_search_url' => $googleSearchUrl,
                'image_search_url' => $imageSearchUrl,
                'suggested_sku' => strtoupper(Str::slug("{$brandName}-{$modelName}")),
                'source' => 'fallback',
            ],
        ]);
    }

    /**
     * Normaliza o infiere la gama comercial oficial dentro de las 4 opciones del ERP.
     */
    private function normalizeCommercialTier(?string $rawTier, string $modelName): string
    {
        $allowed = [
            'Entrada / Económica',
            'Media / Corporativa',
            'Alta / Workstation',
            'Gamer',
        ];

        if ($rawTier !== null && trim($rawTier) !== '') {
            $clean = trim($rawTier);
            foreach ($allowed as $tier) {
                if (mb_strtolower($tier) === mb_strtolower($clean)) {
                    return $tier;
                }
            }
            if (preg_match('/gamer|gaming/i', $clean)) {
                return 'Gamer';
            }
            if (preg_match('/alta|workstation|profesional|ejecutiva/i', $clean)) {
                return 'Alta / Workstation';
            }
            if (preg_match('/entrada|econ[oó]mica|b[aá]sica/i', $clean)) {
                return 'Entrada / Económica';
            }
            if (preg_match('/media|corporativa|empresarial/i', $clean)) {
                return 'Media / Corporativa';
            }
        }

        // Inferencia de respaldo según familia/modelo
        if (preg_match('/\b(rog|legion|alienware|omen|predator|nitro|tuf|victus|msi\s+gf|144\s*hz|gaming)\b/i', $modelName)) {
            return 'Gamer';
        }
        if (preg_match('/\b(zbook|precision|thinkpad\s+p\d|x1\s+carbon|x1\s+extreme|macbook\s+pro|imac\s+pro|mac\s+pro|ultrasharp|xps|spectre|4k|uhd)\b/i', $modelName)) {
            return 'Alta / Workstation';
        }
        if (preg_match('/\b(chromebook|celeron|pentium|latitude\s+3\d{3}|e19\d{2}|e20\d{2}|va19|la19)\b/i', $modelName)) {
            return 'Entrada / Económica';
        }

        return 'Media / Corporativa';
    }

    /**
     * Filtra un arreglo de especificaciones conservando únicamente las claves
     * definidas en `attributes_schema` (si la categoría tiene plantilla).
     */
    private function filterSpecsToSchema(array $rawSpecs, array $schema): array
    {
        if (empty($schema)) {
            return $rawSpecs;
        }

        $allowed = [];
        foreach ($schema as $field) {
            if (! is_array($field) || empty($field['key'])) {
                continue;
            }
            $key = $field['key'];
            if (! array_key_exists($key, $rawSpecs)) {
                continue;
            }

            $value = $rawSpecs[$key];
            if ($value === null || $value === '') {
                continue;
            }

            $type = $field['type'] ?? 'text';
            $options = array_map('strval', $field['options'] ?? []);

            if ($type === 'select' && ! empty($options)) {
                $strVal = (string) $value;
                if (in_array($strVal, $options, true)) {
                    $allowed[$key] = $strVal;
                }
            } elseif ($type === 'multiselect') {
                if (is_array($value)) {
                    $strValues = array_map('strval', $value);
                    $allowed[$key] = ! empty($options)
                        ? array_values(array_intersect($strValues, $options))
                        : array_values($strValues);
                }
            } elseif ($type === 'boolean') {
                if (is_bool($value)) {
                    $allowed[$key] = $value;
                } elseif (in_array(strtolower((string) $value), ['true', '1', 'si', 'sí', 'yes'], true)) {
                    $allowed[$key] = true;
                } elseif (in_array(strtolower((string) $value), ['false', '0', 'no'], true)) {
                    $allowed[$key] = false;
                }
            } else {
                $allowed[$key] = $value;
            }
        }

        return $allowed;
    }
}
