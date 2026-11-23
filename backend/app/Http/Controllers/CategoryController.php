<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreCategoryRequest;
use App\Http\Requests\UpdateCategoryRequest;
use App\Models\Category;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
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
            'search' => ['sometimes', 'string', 'max:255'],
            'requires_specs' => ['sometimes', 'boolean'],
            'is_active' => ['sometimes', 'boolean'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ]);

        $categories = Category::query()
            ->when(
                ! empty($filters['search']),
                fn ($query) => $query->where(function ($query) use ($filters) {
                    $query->where('name', 'like', '%'.$filters['search'].'%')
                        ->orWhere('code', 'like', '%'.$filters['search'].'%')
                        ->orWhere('description', 'like', '%'.$filters['search'].'%');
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
        unset($data['image']);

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

        $category = Category::create($data);

        return response()->json([
            'message' => 'Categoría creada correctamente.',
            'data' => $this->categoryData($category),
        ], 201);
    }

    /**
     * Ver detalle de una categoría.
     */
    public function show(Category $category): JsonResponse
    {
        return response()->json([
            'data' => $this->categoryData($category),
        ]);
    }

    /**
     * Actualizar una categoría existente.
     */
    public function update(UpdateCategoryRequest $request, Category $category): JsonResponse
    {
        $data = $request->validated();
        $image = $request->file('image');
        unset($data['image']);

        $oldImagePath = $category->image_path;

        if ($image !== null) {
            $imagePath = $image->store('categories', 'public');

            if ($imagePath === false) {
                throw new RuntimeException('No se pudo guardar la imagen de la categoría.');
            }

            $data['image_path'] = $imagePath;
        }

        $category->update($data);

        if ($image !== null && $oldImagePath !== null
            && ! Storage::disk('public')->delete($oldImagePath)) {
            throw new RuntimeException('No se pudo eliminar la imagen anterior de la categoría.');
        }

        return response()->json([
            'message' => 'Categoría actualizada correctamente.',
            'data' => $this->categoryData($category->refresh()),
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
        return [
            'id' => $category->id,
            'code' => $category->code,
            'name' => $category->name,
            'slug' => $category->slug,
            'description' => $category->description,
            'image_url' => $category->image_path !== null
                ? Storage::disk('public')->url($category->image_path)
                : null,
            'warranty_a_months' => $category->warranty_a_months,
            'warranty_b_months' => $category->warranty_b_months,
            'warranty_c_months' => $category->warranty_c_months,
            'warranty_d_months' => $category->warranty_d_months,
            'requires_specs' => (bool) $category->requires_specs,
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
