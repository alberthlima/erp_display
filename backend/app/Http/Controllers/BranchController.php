<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreBranchRequest;
use App\Http\Requests\UpdateBranchRequest;
use App\Models\Branch;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class BranchController extends Controller
{
    /**
     * Listado administrativo de sucursales y almacenes (ERP).
     */
    public function index(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'search' => ['sometimes', 'nullable', 'string', 'max:255'],
            'type' => ['sometimes', 'string', 'in:warehouse,store,workshop'],
            'city' => ['sometimes', 'string', 'max:100'],
            'is_active' => ['sometimes', 'boolean'],
            'allows_sales' => ['sometimes', 'boolean'],
            'is_public' => ['sometimes', 'boolean'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ]);

        $branches = Branch::query()
            ->when(
                ! empty($filters['search']),
                fn ($query) => $query->where(function ($query) use ($filters) {
                    $query->where('name', 'ilike', '%'.$filters['search'].'%')
                        ->orWhere('code', 'ilike', '%'.$filters['search'].'%')
                        ->orWhere('city', 'ilike', '%'.$filters['search'].'%')
                        ->orWhere('address', 'ilike', '%'.$filters['search'].'%');
                })
            )
            ->when(
                ! empty($filters['type']),
                fn ($query) => $query->where('type', $filters['type'])
            )
            ->when(
                ! empty($filters['city']),
                fn ($query) => $query->where('city', $filters['city'])
            )
            ->when(
                array_key_exists('is_active', $filters),
                fn ($query) => $query->where('is_active', $filters['is_active'])
            )
            ->when(
                array_key_exists('allows_sales', $filters),
                fn ($query) => $query->where('allows_sales', $filters['allows_sales'])
            )
            ->when(
                array_key_exists('is_public', $filters),
                fn ($query) => $query->where('is_public', $filters['is_public'])
            )
            ->orderBy('type')
            ->orderBy('name')
            ->paginate($filters['per_page'] ?? 20);

        return response()->json([
            'data' => $branches->through(fn (Branch $branch) => $this->branchData($branch)),
        ]);
    }

    /**
     * Listado público de sucursales para el sitio web y agentes de IA comercial.
     * Reemplaza directamente el endpoint de Strapi: /api/branches
     */
    public function publicList(): JsonResponse
    {
        $branches = Branch::public()
            ->orderBy('city')
            ->orderBy('name')
            ->get();

        return response()->json([
            'data' => $branches->map(fn (Branch $branch) => $this->branchData($branch, true)),
        ]);
    }

    /**
     * Crear una nueva sucursal o almacén.
     */
    public function store(StoreBranchRequest $request): JsonResponse
    {
        $branch = Branch::create($request->validated());

        return response()->json([
            'message' => 'Sucursal/Almacén creado correctamente.',
            'data' => $this->branchData($branch),
        ], 201);
    }

    /**
     * Mostrar detalle de una sucursal o almacén.
     */
    public function show(Branch $branch): JsonResponse
    {
        return response()->json([
            'data' => $this->branchData($branch),
        ]);
    }

    /**
     * Actualizar una sucursal o almacén.
     */
    public function update(UpdateBranchRequest $request, Branch $branch): JsonResponse
    {
        $branch->update($request->validated());

        return response()->json([
            'message' => 'Sucursal/Almacén actualizado correctamente.',
            'data' => $this->branchData($branch->refresh()),
        ]);
    }

    /**
     * Eliminar (soft delete) una sucursal o almacén.
     */
    public function destroy(Branch $branch): JsonResponse
    {
        $branch->delete();

        return response()->json([
            'message' => 'Sucursal/Almacén eliminado correctamente.',
        ]);
    }

    /**
     * Mapeo unificado del recurso Branch.
     */
    private function branchData(Branch $branch, bool $publicOnly = false): array
    {
        $data = [
            'id' => $branch->id,
            'code' => $branch->code,
            'name' => $branch->name,
            'type' => $branch->type,
            'city' => $branch->city,
            'country' => $branch->country,
            'currency' => $branch->currency ?? 'BOB',
            'currency_symbol' => $branch->currencySymbol(),
            'zone' => $branch->zone,
            'street' => $branch->address,
            'address' => $branch->address,
            'googleMaps' => $branch->google_maps_url,
            'mapEmbed' => $branch->map_embed,
            'phone' => $branch->phone,
            'email' => $branch->email,
            'facebook' => $branch->facebook_url,
            'scheduleWeekdays' => $branch->schedule_weekdays,
            'scheduleSaturday' => $branch->schedule_saturday,
            'scheduleSunday' => $branch->schedule_sunday,
        ];

        if (! $publicOnly) {
            $data['is_active'] = $branch->is_active;
            $data['allows_sales'] = $branch->allows_sales;
            $data['is_public'] = $branch->is_public;
            $data['created_at'] = $branch->created_at;
            $data['updated_at'] = $branch->updated_at;
        }

        return $data;
    }
}
