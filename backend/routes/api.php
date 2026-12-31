<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\BranchController;
use App\Http\Controllers\BrandController;
use App\Http\Controllers\CategoryController;
use App\Http\Controllers\CorrectionRequestController;
use App\Http\Controllers\CustomerController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\InventoryBatchController;
use App\Http\Controllers\InventoryExitController;
use App\Http\Controllers\InventoryImportController;
use App\Http\Controllers\InventoryUnitController;
use App\Http\Controllers\ProductController;
use App\Http\Controllers\ProductImportController;
use App\Http\Controllers\ProductVariantController;
use App\Http\Controllers\ReservationController;
use App\Http\Controllers\SaleController;
use App\Http\Controllers\SaleReturnController;
use App\Http\Controllers\WarrantyClaimController;
use App\Http\Controllers\TransferController;
use App\Http\Controllers\UnitPhotoController;
use App\Http\Controllers\VariantPriceController;
use App\Http\Controllers\WarrantyRuleController;
use App\Http\Controllers\Roles\RoleController;
use App\Http\Controllers\TestingController;
use App\Http\Controllers\User\UserController;
use Illuminate\Support\Facades\Route;

// Rutas publicas (compatibles con catalogo web y agentes IA)
Route::get('public/branches', [BranchController::class, 'publicList']);

Route::prefix('auth')->group(function () {
    Route::post('/login', [AuthController::class, 'login'])
        ->middleware('throttle:10,1')
        ->name('login');
});

Route::middleware('auth:api')->group(function () {
    // Sesion
    Route::post('auth/logout', [AuthController::class, 'logout'])->name('logout');
    Route::post('auth/refresh', [AuthController::class, 'refresh'])->name('refresh');
    Route::post('auth/me', [AuthController::class, 'me'])->name('me');
    Route::post('auth/register', [AuthController::class, 'register'])
        ->middleware('permission:registrar_usuario,api')
        ->name('register');

    // Panel ejecutivo
    Route::get('dashboard/stats', [DashboardController::class, 'stats'])
        ->middleware('permission:escritorio,api');

    // Roles y permisos
    Route::get('role', [RoleController::class, 'index'])->middleware('permission:listar_rol,api');
    Route::post('role', [RoleController::class, 'store'])->middleware('permission:registrar_rol,api');
    Route::get('role/{id}', [RoleController::class, 'show'])->middleware('permission:listar_rol,api');
    Route::match(['put', 'patch'], 'role/{id}', [RoleController::class, 'update'])->middleware('permission:editar_rol,api');
    Route::delete('role/{id}', [RoleController::class, 'destroy'])->middleware('permission:eliminar_rol,api');

    // Usuarios
    Route::get('user/get-roles', [UserController::class, 'getRoles'])->middleware('permission:listar_rol,api');
    Route::get('user', [UserController::class, 'index'])->middleware('permission:listar_usuario,api');
    Route::post('user', [UserController::class, 'store'])->middleware('permission:registrar_usuario,api');
    Route::post('user/{id}', [UserController::class, 'update'])->middleware('permission:editar_usuario,api');
    Route::delete('user/{id}', [UserController::class, 'destroy'])->middleware('permission:eliminar_usuario,api');

    // Marcas
    Route::get('brands', [BrandController::class, 'index'])->middleware('permission:listar_marca|listar_ficha_tecnica|listar_inventario|listar_ventas|listar_testing|listar_garantias,api');
    Route::post('brands', [BrandController::class, 'store'])->middleware('permission:registrar_marca,api');
    Route::get('brands/{brand}', [BrandController::class, 'show'])->middleware('permission:listar_marca,api');
    Route::post('brands/{brand}', [BrandController::class, 'update'])->middleware('permission:editar_marca,api');
    Route::match(['put', 'patch'], 'brands/{brand}', [BrandController::class, 'update'])->middleware('permission:editar_marca,api');
    Route::delete('brands/{brand}', [BrandController::class, 'destroy'])->middleware('permission:eliminar_marca,api');

    // Sucursales y almacenes
    Route::get('branches', [BranchController::class, 'index'])->middleware('permission:listar_sucursal|listar_almacen,api');
    Route::post('branches', [BranchController::class, 'store'])->middleware('permission:registrar_sucursal|registrar_almacen,api');
    Route::get('branches/{branch}', [BranchController::class, 'show'])->middleware('permission:listar_sucursal|listar_almacen,api');
    Route::post('branches/{branch}', [BranchController::class, 'update'])->middleware('permission:editar_sucursal|editar_almacen,api');
    Route::match(['put', 'patch'], 'branches/{branch}', [BranchController::class, 'update'])->middleware('permission:editar_sucursal|editar_almacen,api');
    Route::delete('branches/{branch}', [BranchController::class, 'destroy'])->middleware('permission:eliminar_sucursal|eliminar_almacen,api');

    // Categorias / tipos de producto
    Route::get('categories', [CategoryController::class, 'index'])->middleware('permission:listar_categoria|listar_ficha_tecnica|listar_inventario|listar_ventas|listar_testing|listar_garantias,api');
    Route::post('categories', [CategoryController::class, 'store'])->middleware('permission:registrar_categoria,api');
    Route::get('categories/{category}', [CategoryController::class, 'show'])->middleware('permission:listar_categoria,api');
    Route::post('categories/{category}', [CategoryController::class, 'update'])->middleware('permission:editar_categoria,api');
    Route::match(['put', 'patch'], 'categories/{category}', [CategoryController::class, 'update'])->middleware('permission:editar_categoria,api');
    Route::delete('categories/{category}', [CategoryController::class, 'destroy'])->middleware('permission:eliminar_categoria,api');

    // Fichas tecnicas (modelos master)
    Route::get('products/export-audit', [ProductImportController::class, 'exportAudit'])->middleware('permission:listar_ficha_tecnica,api');
    Route::post('products/import-audit-excel', [ProductImportController::class, 'exportObservedExcel'])->middleware('permission:registrar_ficha_tecnica,api');
    Route::post('products/import-preview', [ProductImportController::class, 'preview'])->middleware('permission:registrar_ficha_tecnica,api');
    Route::post('products/import-commit', [ProductImportController::class, 'commit'])->middleware('permission:registrar_ficha_tecnica,api');
    Route::get('products', [ProductController::class, 'index'])->middleware('permission:listar_ficha_tecnica,api');
    Route::post('products', [ProductController::class, 'store'])->middleware('permission:registrar_ficha_tecnica,api');
    Route::post('products/ai-suggest', [ProductController::class, 'aiSuggest'])->middleware('permission:registrar_ficha_tecnica|editar_ficha_tecnica,api');
    Route::get('products/{product}', [ProductController::class, 'show'])->middleware('permission:listar_ficha_tecnica,api');
    Route::post('products/{product}/images', [ProductController::class, 'updateImages'])->middleware('permission:editar_ficha_tecnica,api');
    Route::post('products/{product}', [ProductController::class, 'update'])->middleware('permission:editar_ficha_tecnica,api');
    Route::match(['put', 'patch'], 'products/{product}', [ProductController::class, 'update'])->middleware('permission:editar_ficha_tecnica,api');
    Route::delete('products/{product}', [ProductController::class, 'destroy'])->middleware('permission:eliminar_ficha_tecnica,api');

    // Variantes de hardware
    Route::get('variants', [ProductVariantController::class, 'index'])->middleware('permission:listar_ficha_tecnica,api');
    Route::post('variants', [ProductVariantController::class, 'store'])->middleware('permission:registrar_ficha_tecnica,api');
    Route::get('variants/{variant}', [ProductVariantController::class, 'show'])->middleware('permission:listar_ficha_tecnica,api');
    Route::match(['put', 'patch'], 'variants/{variant}', [ProductVariantController::class, 'update'])->middleware('permission:editar_ficha_tecnica,api');
    Route::delete('variants/{variant}', [ProductVariantController::class, 'destroy'])->middleware('permission:eliminar_ficha_tecnica,api');

    // Matriz de precios variante x CAT
    Route::get('products/{product}/price-matrix', [VariantPriceController::class, 'show'])->middleware('permission:listar_ficha_tecnica,api');
    Route::put('products/{product}/price-matrix', [VariantPriceController::class, 'update'])->middleware('permission:editar_ficha_tecnica,api');

    // Reglas de garantia
    Route::get('warranty-rules', [WarrantyRuleController::class, 'index'])->middleware('permission:listar_garantias,api');
    Route::post('warranty-rules/calculate', [WarrantyRuleController::class, 'calculate'])->middleware('permission:listar_garantias,api');
    Route::post('warranty-rules', [WarrantyRuleController::class, 'store'])->middleware('permission:gestionar_garantias,api');
    Route::get('warranty-rules/{warranty_rule}', [WarrantyRuleController::class, 'show'])->middleware('permission:listar_garantias,api');
    Route::match(['put', 'patch'], 'warranty-rules/{warranty_rule}', [WarrantyRuleController::class, 'update'])->middleware('permission:gestionar_garantias,api');
    Route::delete('warranty-rules/{warranty_rule}', [WarrantyRuleController::class, 'destroy'])->middleware('permission:gestionar_garantias,api');

    // Ejecucion de garantias (RMA / Servicio tecnico)
    Route::get('warranty-claims/lookup', [WarrantyClaimController::class, 'lookupUnit'])->middleware('permission:listar_garantias|gestionar_garantias,api');
    Route::get('warranty-claims/stats', [WarrantyClaimController::class, 'stats'])->middleware('permission:listar_garantias,api');
    Route::get('warranty-claims', [WarrantyClaimController::class, 'index'])->middleware('permission:listar_garantias,api');
    Route::post('warranty-claims', [WarrantyClaimController::class, 'store'])->middleware('permission:gestionar_garantias,api');
    Route::get('warranty-claims/{warranty_claim}', [WarrantyClaimController::class, 'show'])->middleware('permission:listar_garantias,api');
    Route::patch('warranty-claims/{warranty_claim}/diagnosis', [WarrantyClaimController::class, 'updateDiagnosis'])->middleware('permission:gestionar_garantias,api');
    Route::post('warranty-claims/{warranty_claim}/deliver', [WarrantyClaimController::class, 'deliver'])->middleware('permission:gestionar_garantias,api');
    Route::post('warranty-claims/{warranty_claim}/cancel', [WarrantyClaimController::class, 'cancel'])->middleware('permission:gestionar_garantias,api');

    // Testing de mesa y aprobacion de calidad
    Route::get('testing/search', [TestingController::class, 'searchUnit'])->middleware('permission:listar_testing,api');
    Route::get('testing/stats', [TestingController::class, 'stats'])->middleware('permission:listar_testing,api');
    Route::post('testing/process', [TestingController::class, 'processUnit'])->middleware('permission:registrar_testing,api');
    Route::post('testing/{inventory_unit}/approve', [TestingController::class, 'approve'])->middleware('permission:aprobar_testing,api');
    Route::post('testing/{inventory_unit}/reject', [TestingController::class, 'reject'])->middleware('permission:aprobar_testing,api');

    // Inventario fisico serializado
    Route::get('inventory-units/stats', [InventoryUnitController::class, 'stats'])->middleware('permission:listar_inventario,api');
    Route::get('inventory-units/export-excel', [InventoryUnitController::class, 'exportExcel'])->middleware('permission:listar_inventario,api');
    Route::post('inventory-units/audit-initial-excel', [InventoryImportController::class, 'exportAudit'])->middleware('permission:registrar_lotes,api');
    Route::post('inventory-units/import-initial-preview', [InventoryImportController::class, 'preview'])->middleware('permission:registrar_lotes,api');
    Route::post('inventory-units/import-initial-commit', [InventoryImportController::class, 'commit'])->middleware('permission:registrar_lotes,api');
    Route::get('inventory-units', [InventoryUnitController::class, 'index'])->middleware('permission:listar_inventario,api');
    Route::get('inventory-units/{inventory_unit}', [InventoryUnitController::class, 'show'])->middleware('permission:listar_inventario,api');
    Route::get('inventory-units/{inventory_unit}/movements', [InventoryUnitController::class, 'movements'])->middleware('permission:listar_inventario,api');
    Route::get('inventory-units/{inventory_unit}/photos', [UnitPhotoController::class, 'index'])->middleware('permission:listar_inventario|listar_testing,api');
    Route::post('inventory-units/{inventory_unit}/photos', [UnitPhotoController::class, 'store'])->middleware('permission:registrar_testing|registrar_lotes|editar_lotes,api');
    Route::patch('inventory-units/{inventory_unit}/serial', [InventoryUnitController::class, 'correctSerial'])->middleware('permission:aprobar_correcciones,api');

    // Lotes / ingresos de mercaderia
    Route::get('inventory-batches', [InventoryBatchController::class, 'index'])->middleware('permission:listar_lotes,api');
    Route::post('inventory-batches/import-preview', [InventoryBatchController::class, 'importPreview'])->middleware('permission:registrar_lotes,api');
    Route::post('inventory-batches/import-commit', [InventoryBatchController::class, 'importCommit'])->middleware('permission:registrar_lotes,api');
    Route::post('inventory-batches', [InventoryBatchController::class, 'store'])->middleware('permission:registrar_lotes,api');
    Route::get('inventory-batches/{inventory_batch}/export-excel', [InventoryBatchController::class, 'exportExcel'])->middleware('permission:listar_lotes,api');
    Route::get('inventory-batches/{inventory_batch}', [InventoryBatchController::class, 'show'])->middleware('permission:listar_lotes,api');
    Route::post('inventory-batches/{inventory_batch}/serials', [InventoryBatchController::class, 'addSerials'])->middleware('permission:registrar_lotes,api');
    Route::match(['put', 'patch'], 'inventory-batches/{inventory_batch}', [InventoryBatchController::class, 'update'])->middleware('permission:editar_lotes,api');
    Route::delete('inventory-batches/{inventory_batch}', [InventoryBatchController::class, 'destroy'])->middleware('permission:editar_lotes,api');

    // Traspasos entre almacenes y tiendas
    Route::get('transfers', [TransferController::class, 'index'])->middleware('permission:listar_traspasos,api');
    Route::post('transfers', [TransferController::class, 'store'])->middleware('permission:registrar_traspasos,api');
    Route::get('transfers/{transfer}', [TransferController::class, 'show'])->middleware('permission:listar_traspasos,api');
    Route::post('transfers/{transfer}/ship', [TransferController::class, 'ship'])->middleware('permission:registrar_traspasos,api');
    Route::post('transfers/{transfer}/receive', [TransferController::class, 'receive'])->middleware('permission:recibir_traspasos,api');
    Route::post('transfers/{transfer}/cancel', [TransferController::class, 'cancel'])->middleware('permission:registrar_traspasos,api');
    Route::patch('transfers/{transfer}/shipping', [TransferController::class, 'updateShipping'])->middleware('permission:registrar_traspasos|recibir_traspasos,api');

    // Salidas fisicas (ventas, bajas, donantes, garantias, uso interno)
    Route::get('inventory-exits', [InventoryExitController::class, 'index'])->middleware('permission:listar_salidas,api');
    Route::post('inventory-exits', [InventoryExitController::class, 'store'])->middleware('permission:registrar_salidas,api');
    Route::get('inventory-exits/{inventory_exit}', [InventoryExitController::class, 'show'])->middleware('permission:listar_salidas,api');
    Route::post('inventory-exits/{inventory_exit}/cancel', [InventoryExitController::class, 'cancel'])->middleware('permission:registrar_salidas,api');

    // Modulo de Ventas / POS Movil
    Route::get('customers/lookup', [CustomerController::class, 'lookup'])->middleware('permission:listar_clientes|listar_ventas|registrar_ventas,api');
    Route::get('customers', [CustomerController::class, 'index'])->middleware('permission:listar_clientes,api');
    Route::post('customers', [CustomerController::class, 'store'])->middleware('permission:registrar_clientes,api');
    Route::get('customers/{customer}', [CustomerController::class, 'show'])->middleware('permission:listar_clientes,api');
    Route::match(['put', 'patch'], 'customers/{customer}', [CustomerController::class, 'update'])->middleware('permission:editar_clientes,api');
    Route::delete('customers/{customer}', [CustomerController::class, 'destroy'])->middleware('permission:eliminar_clientes,api');

    Route::get('sales/catalog', [SaleController::class, 'catalog'])->middleware('permission:listar_ventas,api');
    Route::get('sales/stats', [SaleController::class, 'stats'])->middleware('permission:listar_ventas,api');
    Route::get('sales/sellers', [SaleController::class, 'sellers'])->middleware('permission:listar_ventas,api');
    Route::get('sales/credit-notes', [SaleController::class, 'availableCreditNotes'])->middleware('permission:listar_ventas|registrar_ventas,api');
    Route::get('sales/export-excel', [SaleController::class, 'exportExcel'])->middleware('permission:listar_ventas,api');
    Route::get('sales', [SaleController::class, 'index'])->middleware('permission:listar_ventas,api');
    Route::post('sales', [SaleController::class, 'store'])->middleware('permission:registrar_ventas,api');
    Route::get('sales/{sale}', [SaleController::class, 'show'])->middleware('permission:listar_ventas,api');
    Route::get('sales/{sale}/pdf', [SaleController::class, 'pdf'])->middleware('permission:listar_ventas|registrar_ventas,api');
    Route::post('sales/{sale}/cancel', [SaleController::class, 'cancel'])->middleware('permission:anular_ventas,api');

    // Modulo de Reservas / Apartados
    Route::get('reservations', [ReservationController::class, 'index'])->middleware('permission:listar_reservas,api');
    Route::post('reservations', [ReservationController::class, 'store'])->middleware('permission:registrar_reservas,api');
    Route::get('reservations/{reservation}', [ReservationController::class, 'show'])->middleware('permission:listar_reservas,api');
    Route::get('reservations/{reservation}/pdf', [ReservationController::class, 'pdf'])->middleware('permission:listar_reservas|registrar_reservas,api');
    Route::patch('reservations/{reservation}/extend', [ReservationController::class, 'extend'])->middleware('permission:registrar_reservas|cancelar_reservas,api');
    Route::post('reservations/{reservation}/cancel', [ReservationController::class, 'cancel'])->middleware('permission:cancelar_reservas,api');

    // Modulo de Devoluciones (Economicas + Reingreso fisico)
    Route::get('sale-returns/lookup', [SaleReturnController::class, 'lookup'])->middleware('permission:listar_devoluciones|registrar_devoluciones,api');
    Route::get('sale-returns/stats', [SaleReturnController::class, 'stats'])->middleware('permission:listar_devoluciones,api');
    Route::get('sale-returns', [SaleReturnController::class, 'index'])->middleware('permission:listar_devoluciones,api');
    Route::post('sale-returns', [SaleReturnController::class, 'store'])->middleware('permission:registrar_devoluciones,api');
    Route::get('sale-returns/{sale_return}', [SaleReturnController::class, 'show'])->middleware('permission:listar_devoluciones,api');

    // Bandeja de Solicitudes de Correccion Definitiva (Autorizacion exclusiva Gerencia General)
    Route::get('correction-requests', [CorrectionRequestController::class, 'index'])->middleware('permission:solicitar_correcciones|aprobar_correcciones,api');
    Route::post('correction-requests', [CorrectionRequestController::class, 'store'])->middleware('permission:solicitar_correcciones|aprobar_correcciones,api');
    Route::post('correction-requests/{correction_request}/approve', [CorrectionRequestController::class, 'approve'])->middleware('permission:aprobar_correcciones,api');
    Route::post('correction-requests/{correction_request}/reject', [CorrectionRequestController::class, 'reject'])->middleware('permission:aprobar_correcciones,api');
});
