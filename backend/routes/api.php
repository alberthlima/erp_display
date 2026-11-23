<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\BrandController;
use App\Http\Controllers\BranchController;
use App\Http\Controllers\CategoryController;
use App\Http\Controllers\InventoryUnitController;
use App\Http\Controllers\ProductController;
use App\Http\Controllers\ProductVariantController;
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

    // Testing y Recepción de Unidades Serializadas
    Route::get('testing/search', [TestingController::class, 'searchUnit']);
    Route::post('testing/process', [TestingController::class, 'processUnit']);
    Route::get('testing/stats', [TestingController::class, 'stats']);

    // Inventario Físico Serializado
    Route::apiResource('inventory-units', InventoryUnitController::class)->only(['index', 'show']);

    Route::get('user/get-roles', [UserController::class, 'getRoles']);
    Route::get('user', [UserController::class, 'index']);
    Route::post('user', [UserController::class, 'store']);
    Route::post('user/{id}', [UserController::class, 'update']);
    Route::delete('user/{id}', [UserController::class, 'destroy']);
});
