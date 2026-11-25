<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreBrandRequest;
use App\Http\Requests\UpdateBrandRequest;
use App\Models\Brand;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

class BrandController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'search' => ['sometimes', 'nullable', 'string', 'max:255'],
            'is_active' => ['sometimes', 'boolean'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ]);

        $brands = Brand::query()
            ->when(
                ! empty($filters['search']),
                fn ($query) => $query->where(function ($query) use ($filters) {
                    $query->where('name', 'ilike', '%'.$filters['search'].'%')
                        ->orWhere('slug', 'ilike', '%'.$filters['search'].'%');
                })
            )
            ->when(
                array_key_exists('is_active', $filters),
                fn ($query) => $query->where('is_active', $filters['is_active'])
            )
            ->orderBy('name')
            ->paginate($filters['per_page'] ?? 15);

        return response()->json([
            'data' => $brands->through(fn (Brand $brand) => $this->brandData($brand)),
        ]);
    }

    public function store(StoreBrandRequest $request): JsonResponse
    {
        $data = $request->validated();
        $logo = $request->file('logo');
        unset($data['logo']);

        $data['name'] = mb_strtoupper(trim($data['name']), 'UTF-8');

        if (empty($data['slug'])) {
            $data['slug'] = $this->generateUniqueSlug($data['name']);
        } else {
            $data['slug'] = Str::slug($data['slug']);
        }

        if ($logo !== null) {
            $logoPath = $logo->store('brands', 'public');

            if ($logoPath === false) {
                throw new RuntimeException('No se pudo guardar el logo de la marca.');
            }

            $data['logo_path'] = $logoPath;
        }

        $brand = Brand::create($data);

        return response()->json([
            'message' => 'Marca creada correctamente.',
            'data' => $this->brandData($brand),
        ], 201);
    }

    public function show(Brand $brand): JsonResponse
    {
        return response()->json([
            'data' => $this->brandData($brand),
        ]);
    }

    public function update(UpdateBrandRequest $request, Brand $brand): JsonResponse
    {
        $data = $request->validated();
        $logo = $request->file('logo');
        unset($data['logo']);

        if (isset($data['name'])) {
            $data['name'] = mb_strtoupper(trim($data['name']), 'UTF-8');
        }
        if (isset($data['slug']) && !empty($data['slug'])) {
            $data['slug'] = Str::slug($data['slug']);
        }

        $oldLogoPath = $brand->logo_path;

        if ($logo !== null) {
            $logoPath = $logo->store('brands', 'public');

            if ($logoPath === false) {
                throw new RuntimeException('No se pudo guardar el logo de la marca.');
            }

            $data['logo_path'] = $logoPath;
        }

        $brand->update($data);

        if ($logo !== null && $oldLogoPath !== null && Storage::disk('public')->exists($oldLogoPath)) {
            Storage::disk('public')->delete($oldLogoPath);
        }

        return response()->json([
            'message' => 'Marca actualizada correctamente.',
            'data' => $this->brandData($brand->refresh()),
        ]);
    }

    public function destroy(Brand $brand): JsonResponse
    {
        if ($brand->logo_path !== null
            && ! Storage::disk('public')->delete($brand->logo_path)) {
            throw new RuntimeException('No se pudo eliminar el logo de la marca.');
        }

        $brand->delete();

        return response()->json([
            'message' => 'Marca eliminada correctamente.',
        ]);
    }

    private function brandData(Brand $brand): array
    {
        return [
            'id' => $brand->id,
            'name' => $brand->name,
            'slug' => $brand->slug,
            'logo_url' => $brand->logo_path !== null
                ? Storage::disk('public')->url($brand->logo_path)
                : null,
            'is_active' => $brand->is_active,
            'created_at' => $brand->created_at,
            'updated_at' => $brand->updated_at,
        ];
    }

    private function generateUniqueSlug(string $name): string
    {
        $baseSlug = Str::slug($name) ?: 'marca';
        $slug = $baseSlug;
        $suffix = 2;

        while (Brand::query()->where('slug', $slug)->exists()) {
            $slug = $baseSlug.'-'.$suffix++;
        }

        return $slug;
    }
}
