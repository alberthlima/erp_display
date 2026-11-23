<?php

namespace App\Http\Controllers;

use App\Models\InventoryUnit;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class InventoryUnitController extends Controller
{
    /**
     * Listado general de unidades serializadas en inventario.
     */
    public function index(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'search' => ['sometimes', 'string', 'max:255'],
            'branch_id' => ['sometimes', 'integer', 'exists:branches,id'],
            'product_id' => ['sometimes', 'integer', 'exists:products,id'],
            'status' => ['sometimes', 'string'],
            'condition_grade' => ['sometimes', 'string', 'in:A,B,C,D'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ]);

        $units = InventoryUnit::query()
            ->with(['product.brand', 'product.category', 'variant', 'branch', 'tester'])
            ->when(
                ! empty($filters['search']),
                fn ($query) => $query->where(function ($query) use ($filters) {
                    $query->where('serial', 'like', '%'.$filters['search'].'%')
                        ->orWhere('serial_tapa', 'like', '%'.$filters['search'].'%')
                        ->orWhere('details', 'like', '%'.$filters['search'].'%')
                        ->orWhereHas('product', fn ($q) => $q->where('model_name', 'like', '%'.$filters['search'].'%'));
                })
            )
            ->when(! empty($filters['branch_id']), fn ($q) => $q->where('branch_id', $filters['branch_id']))
            ->when(! empty($filters['product_id']), fn ($q) => $q->where('product_id', $filters['product_id']))
            ->when(! empty($filters['status']), fn ($q) => $q->where('status', $filters['status']))
            ->when(! empty($filters['condition_grade']), fn ($q) => $q->where('condition_grade', $filters['condition_grade']))
            ->latest()
            ->paginate($filters['per_page'] ?? 30);

        return response()->json([
            'data' => $units,
        ]);
    }

    /**
     * Ver ficha de una unidad serializada específica.
     */
    public function show(InventoryUnit $unit): JsonResponse
    {
        $unit->load(['product.brand', 'product.category', 'variant', 'branch', 'tester', 'approver']);

        return response()->json([
            'data' => $unit,
        ]);
    }
}
