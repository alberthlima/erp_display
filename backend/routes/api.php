<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\BrandController;
use App\Http\Controllers\BranchController;
use App\Http\Controllers\CategoryController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\InventoryBatchController;
use App\Http\Controllers\InventoryExitController;
use App\Http\Controllers\InventoryUnitController;
use App\Http\Controllers\ProductController;
use App\Http\Controllers\ProductVariantController;
use App\Http\Controllers\TransferController;
use App\Http\Controllers\VariantPriceController;
use App\Http\Controllers\WarrantyRuleController;
use App\Http\Controllers\Roles\RoleController;
use App\Http\Controllers\TestingController;
use App\Http\Controllers\User\UserController;
use Illuminate\Support\Facades\Route;

// Rutas Públicas (compatibles con Catálogo Web y Agentes IA)
Route::get('public/branches', [BranchController::class, 'publicList']);

Route::group([
    // 'middleware' => 'auth:api',
    'prefix' => 'auth',
], function ($router) {
    Route::post('/register', [AuthController::class, 'register'])->name('register');
    Route::post('/login', [AuthController::class, 'login'])->name('login');
    Route::post('/logout', [AuthController::class, 'logout'])->middleware('auth:api')->name('logout');
    Route::post('/refresh', [AuthController::class, 'refresh'])->middleware('auth:api')->name('refresh');
    Route::post('/me', [AuthController::class, 'me'])->middleware('auth:api')->name('me');
});

Route::group([
    'middleware' => ['auth:api'],
], function ($router) {
    Route::get('dashboard/stats', [DashboardController::class, 'stats']);
    Route::resource('role', RoleController::class);
    Route::post('brands/{brand}', [BrandController::class, 'update']);
    Route::apiResource('brands', BrandController::class);
    Route::post('branches/{branch}', [BranchController::class, 'update']);
    Route::apiResource('branches', BranchController::class);
    Route::post('categories/{category}', [CategoryController::class, 'update']);
    Route::apiResource('categories', CategoryController::class);
    Route::post('products/{product}', [ProductController::class, 'update']);
    Route::apiResource('products', ProductController::class);
    Route::apiResource('variants', ProductVariantController::class);
    Route::post('warranty-rules/calculate', [WarrantyRuleController::class, 'calculate']);
    Route::apiResource('warranty-rules', WarrantyRuleController::class);
    Route::get('products/{product}/price-matrix', [VariantPriceController::class, 'show']);
    Route::put('products/{product}/price-matrix', [VariantPriceController::class, 'update']);

    // Testing y Recepción de Unidades Serializadas
    Route::get('testing/search', [TestingController::class, 'searchUnit']);
    Route::post('testing/process', [TestingController::class, 'processUnit']);
    Route::get('testing/stats', [TestingController::class, 'stats']);

    // Inventario Físico Serializado
    Route::get('inventory-units/stats', [InventoryUnitController::class, 'stats']);
    Route::apiResource('inventory-units', InventoryUnitController::class)->only(['index', 'show']);

    // Lotes / Ingresos de Mercadería (Alison / Importación)
    Route::post('inventory-batches/{inventory_batch}/serials', [InventoryBatchController::class, 'addSerials']);
    Route::apiResource('inventory-batches', InventoryBatchController::class);

    // Traspasos entre Almacenes y Tiendas
    Route::post('transfers/{transfer}/ship', [TransferController::class, 'ship']);
    Route::post('transfers/{transfer}/receive', [TransferController::class, 'receive']);
    Route::post('transfers/{transfer}/cancel', [TransferController::class, 'cancel']);
    Route::apiResource('transfers', TransferController::class);

    // Salidas Físicas (Ventas, Bajas Técnicas, Donantes, Garantías, Uso Interno)
    Route::post('inventory-exits/{inventory_exit}/cancel', [InventoryExitController::class, 'cancel']);
    Route::apiResource('inventory-exits', InventoryExitController::class);

    Route::get('user/get-roles', [UserController::class, 'getRoles']);
    Route::get('user', [UserController::class, 'index']);
    Route::post('user', [UserController::class, 'store']);
    Route::post('user/{id}', [UserController::class, 'update']);
    Route::delete('user/{id}', [UserController::class, 'destroy']);
});
