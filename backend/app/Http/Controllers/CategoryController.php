<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreCategoryRequest;
use App\Http\Requests\UpdateCategoryRequest;
use App\Models\Category;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

class CategoryController extends Controller
{
    /**
     * Listado administrativo de categorías y tipos de productos.
     */
    public function index(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'search' => ['sometimes', 'nullable', 'string', 'max:255'],
            'requires_specs' => ['sometimes', 'boolean'],
            'is_active' => ['sometimes', 'boolean'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ]);

        $categories = Category::query()
            ->with('gradeRules')
            ->when(
                ! empty($filters['search']),
                fn ($query) => $query->where(function ($query) use ($filters) {
                    $query->where('name', 'ilike', '%'.$filters['search'].'%')
                        ->orWhere('code', 'ilike', '%'.$filters['search'].'%')
                        ->orWhere('description', 'ilike', '%'.$filters['search'].'%');
                })
            )
            ->when(
                array_key_exists('requires_specs', $filters),
                fn ($query) => $query->where('requires_specs', $filters['requires_specs'])
            )
            ->when(
                array_key_exists('is_active', $filters),
                fn ($query) => $query->where('is_active', $filters['is_active'])
            )
            ->orderBy('name')
            ->paginate($filters['per_page'] ?? 15);

        return response()->json([
            'data' => $categories->through(fn (Category $category) => $this->categoryData($category)),
        ]);
    }

    /**
     * Crear una nueva categoría / tipo de producto.
     */
    public function store(StoreCategoryRequest $request): JsonResponse
    {
        $data = $request->validated();
        $image = $request->file('image');
        $gradeRules = $data['grade_rules'] ?? [];
        unset($data['image'], $data['grade_rules']);

        if (empty($data['slug'])) {
            $data['slug'] = $this->generateUniqueSlug($data['name']);
        }

        if ($image !== null) {
            $imagePath = $image->store('categories', 'public');

            if ($imagePath === false) {
                throw new RuntimeException('No se pudo guardar la imagen de la categoría.');
            }

            $data['image_path'] = $imagePath;
        }

        $category = DB::transaction(function () use ($data, $gradeRules) {
            $category = Category::create($data);
            $category->syncGradeRules($gradeRules);

            return $category;
        });

        return response()->json([
            'message' => 'Categoría creada correctamente.',
            'data' => $this->categoryData($category->load('gradeRules')),
        ], 201);
    }

    /**
     * Ver detalle de una categoría.
     */
    public function show(Category $category): JsonResponse
    {
        return response()->json([
            'data' => $this->categoryData($category->load('gradeRules')),
        ]);
    }

    /**
     * Actualizar una categoría existente.
     */
    public function update(UpdateCategoryRequest $request, Category $category): JsonResponse
    {
        $data = $request->validated();
        $image = $request->file('image');
        $hasGradeRules = array_key_exists('grade_rules', $data);
        $gradeRules = $data['grade_rules'] ?? [];
        unset($data['image'], $data['grade_rules']);

        $oldImagePath = $category->image_path;

        if ($image !== null) {
            $imagePath = $image->store('categories', 'public');

            if ($imagePath === false) {
                throw new RuntimeException('No se pudo guardar la imagen de la categoría.');
            }

            $data['image_path'] = $imagePath;
        }

        DB::transaction(function () use ($category, $data, $hasGradeRules, $gradeRules) {
            $category->update($data);

            if ($hasGradeRules) {
                $category->syncGradeRules($gradeRules);
            }
        });

        if ($image !== null && $oldImagePath !== null && Storage::disk('public')->exists($oldImagePath)) {
            Storage::disk('public')->delete($oldImagePath);
        }

        return response()->json([
            'message' => 'Categoría actualizada correctamente.',
            'data' => $this->categoryData($category->refresh()->load('gradeRules')),
        ]);
    }

    /**
     * Eliminar (soft delete) una categoría.
     */
    public function destroy(Category $category): JsonResponse
    {
        if ($category->image_path !== null
            && ! Storage::disk('public')->delete($category->image_path)) {
            throw new RuntimeException('No se pudo eliminar la imagen de la categoría.');
        }

        $category->delete();

        return response()->json([
            'message' => 'Categoría eliminada correctamente.',
        ]);
    }

    /**
     * Formateador de datos de salida para la API.
     */
    private function categoryData(Category $category): array
    {
        $rules = $category->gradeRules;

        return [
            'id' => $category->id,
            'code' => $category->code,
            'name' => $category->name,
            'slug' => $category->slug,
            'description' => $category->description,
            'image_url' => $category->image_path !== null
                ? Storage::disk('public')->url($category->image_path)
                : null,
            'requires_specs' => (bool) $category->requires_specs,
            'attributes_schema' => $category->attributes_schema ?? [],
            'variant_schema' => $category->variant_schema ?? [],
            'grade_rules' => $rules->map(fn ($r) => [
                'grade' => $r->grade,
                'name' => $r->name,
                'warranty_months' => $r->warranty_months,
                'publish_web' => (bool) $r->publish_web,
            ])->values(),
            'warranties' => $rules->pluck('warranty_months', 'grade'),
            'is_active' => (bool) $category->is_active,
            'created_at' => $category->created_at,
            'updated_at' => $category->updated_at,
        ];
    }

    /**
     * Generador de slug único.
     */
    private function generateUniqueSlug(string $name): string
    {
        $baseSlug = Str::slug($name) ?: 'categoria';
        $slug = $baseSlug;
        $suffix = 2;

        while (Category::query()->where('slug', $slug)->exists()) {
            $slug = $baseSlug.'-'.$suffix++;
        }

        return $slug;
    }
}
