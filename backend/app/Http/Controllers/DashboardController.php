<?php

namespace App\Http\Controllers;

use App\Models\Branch;
use App\Models\Brand;
use App\Models\Category;
use App\Models\InventoryBatch;
use App\Models\InventoryExit;
use App\Models\InventoryUnit;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Transfer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DashboardController extends Controller
{
    /**
     * Métricas consolidadas del sistema para el panel ejecutivo de la Fase I.
     */
    public function stats(Request $request): JsonResponse
    {
        // 1. Inventario Físico
        $unitsBase = InventoryUnit::query();
        $totalUnits = (clone $unitsBase)->count();
        $availableUnits = (clone $unitsBase)
            ->whereIn('status', ['DISPONIBLE', 'DISPONIBLE_CON_DETALLE'])
            ->where('is_approved', true)
            ->count();
        $pendingApprovalUnits = (clone $unitsBase)
            ->whereIn('status', ['DISPONIBLE', 'DISPONIBLE_CON_DETALLE'])
            ->where('is_approved', false)
            ->count();
        $testingUnits = (clone $unitsBase)->whereIn('status', ['EN_TESTEO', 'EN_ESPERA_REPUESTO', 'EN_REPARACION', 'FALLA_SISTEMA'])->count();
        $inTransitUnits = (clone $unitsBase)->where('status', 'EN_TRANSITO')->count();
        $soldUnits = (clone $unitsBase)->where('status', 'VENDIDO')->count();
        $donorOrScrap = (clone $unitsBase)->whereIn('status', ['PARA_REPUESTO', 'SIN_SOLUCION'])->count();

        // 2. Catálogo y Maestro
        $totalProducts = Product::count();
        $totalVariants = ProductVariant::count();
        $totalBrands = Brand::count();
        $totalCategories = Category::count();
        $totalBranches = Branch::count();

        // 3. Distribución por Almacén / Sucursal
        $unitsByBranch = Branch::query()
            ->withCount(['units' => function ($q) {
                $q->whereIn('status', ['DISPONIBLE', 'DISPONIBLE_CON_DETALLE', 'EN_TESTEO', 'EN_ESPERA_REPUESTO', 'EN_REPARACION', 'FALLA_SISTEMA']);
            }])
            ->get()
            ->map(fn ($b) => [
                'id' => $b->id,
                'name' => $b->name,
                'code' => $b->code,
                'type' => $b->type,
                'city' => $b->city,
                'stock_count' => $b->units_count,
            ]);

        // 4. Distribución por Condición CAT
        $unitsByGrade = (clone $unitsBase)
            ->whereIn('status', ['DISPONIBLE', 'DISPONIBLE_CON_DETALLE'])
            ->selectRaw('condition_grade, count(*) as count')
            ->groupBy('condition_grade')
            ->pluck('count', 'condition_grade');

        // 5. Movimientos Recientes
        $recentBatches = InventoryBatch::with('branch')
            ->latest('id')
            ->take(5)
            ->get();

        $recentTransfers = Transfer::with(['fromBranch', 'toBranch'])
            ->latest('id')
            ->take(5)
            ->get();

        $recentExits = InventoryExit::with('branch')
            ->latest('id')
            ->take(5)
            ->get();

        return response()->json([
            'inventory' => [
                'total' => $totalUnits,
                'available' => $availableUnits,
                'pending_approval' => $pendingApprovalUnits,
                'testing' => $testingUnits,
                'in_transit' => $inTransitUnits,
                'sold' => $soldUnits,
                'scrap' => $donorOrScrap,
            ],
            'catalog' => [
                'products' => $totalProducts,
                'variants' => $totalVariants,
                'brands' => $totalBrands,
                'categories' => $totalCategories,
                'branches' => $totalBranches,
            ],
            'by_branch' => $unitsByBranch,
            'by_grade' => $unitsByGrade,
            'recent' => [
                'batches' => $recentBatches,
                'transfers' => $recentTransfers,
                'exits' => $recentExits,
            ],
        ]);
    }
}
