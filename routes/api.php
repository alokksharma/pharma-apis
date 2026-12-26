<?php

use App\Http\Controllers\Api\ActivityLogController;
use App\Http\Controllers\Api\Admin\AdminAuthController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\BrandController;
use App\Http\Controllers\Api\CategoryController;
use App\Http\Controllers\Api\ProductController;
use App\Http\Controllers\Api\RoleController;
use App\Http\Controllers\Api\SignUpController;
use App\Http\Controllers\Api\TenantController;
use App\Http\Controllers\Api\UserController;
use App\Modules\Customer\Http\Controllers\CustomerController;
use App\Modules\Product\Http\Controllers\ManufacturerController;
use App\Modules\Product\Http\Controllers\ProductImportExportController;
use App\Modules\Sales\Http\Controllers\SalesQuotationController;
use App\Modules\Schemes\Http\Controllers\GiftController;
use App\Modules\Schemes\Http\Controllers\PromotionalIssueController;
use App\Modules\Schemes\Http\Controllers\SchemeController;
use App\Modules\Supplier\Http\Controllers\SupplierController;
use App\Modules\Tenant\Http\Controllers\BranchController;
use App\Modules\Tenant\Http\Controllers\CompanyController;
use App\Modules\Tenant\Http\Controllers\WarehouseController;
use App\Modules\Tenant\Services\OrgContextManager;
use App\Services\TenantManager;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API Routes - Multi-Tenant & Multi-Auth Base Architecture
|--------------------------------------------------------------------------
*/

// ==========================================
// 1. Regular User Authentication (Guard: api)
// ==========================================
// Public organization/workspace sign-up (creates Tenant + Admin User + Passport Token)
Route::post('/sign-up-free', [SignUpController::class, 'signUpFree']);

Route::prefix('user')->group(function () {
    Route::post('/sign-up-free', [SignUpController::class, 'signUpFree']);
    Route::post('/register', [AuthController::class, 'register']);
    Route::post('/login', [AuthController::class, 'login']);

    Route::middleware('auth:api')->group(function () {
        Route::get('/profile', [AuthController::class, 'user']);
        Route::post('/logout', [AuthController::class, 'logout']);
    });
});

// Top-level aliases for User Auth
Route::post('/register', [AuthController::class, 'register']);
Route::post('/login', [AuthController::class, 'login']);
Route::middleware('auth:api')->group(function () {
    Route::get('/user', [AuthController::class, 'user']);
    Route::post('/logout', [AuthController::class, 'logout']);

    // User Management CRUD
    Route::apiResource('users', UserController::class);
    Route::post('/users/{user}/roles', [UserController::class, 'assignRole']);

    // Activity Logs History
    Route::get('/activity-logs', [ActivityLogController::class, 'index']);
    Route::get('/activity-logs/{activityLog}', [ActivityLogController::class, 'show']);
});

// ==========================================
// 2. Multi-Tenant Scoped API (Core Catalog & App Modules)
// ==========================================
Route::middleware(['auth:api', 'tenant', 'org'])->group(function () {
    // Current Authenticated Tenant & Org Context Information
    Route::get('/tenant/info', function () {
        $org = app(OrgContextManager::class);

        return response()->json([
            'success' => true,
            'data' => [
                'tenant' => app(TenantManager::class)->getTenant(),
                'company' => $org->getCompany(),
                'branch' => $org->getBranch(),
                'warehouse' => $org->getWarehouse(),
            ],
        ]);
    });

    // Multi-Company, Branch & Warehouse Hierarchy
    Route::apiResource('companies', CompanyController::class)->only(['index', 'store', 'show', 'update']);
    Route::apiResource('branches', BranchController::class)->only(['index', 'store', 'update']);
    Route::apiResource('warehouses', WarehouseController::class)->only(['index', 'store', 'update']);

    // Core Tenant-Scoped Catalog CRUD + Excel/CSV Import & Export
    Route::get('/products/import-template', [ProductImportExportController::class, 'downloadTemplate']);
    Route::post('/products/import', [ProductImportExportController::class, 'import']);
    Route::get('/products/export', [ProductImportExportController::class, 'export']);
    Route::apiResource('products', ProductController::class);
    Route::apiResource('categories', CategoryController::class);
    Route::apiResource('brands', BrandController::class);
    Route::apiResource('manufacturers', ManufacturerController::class)->only(['index', 'store']);

    // CRM: Customers & Suppliers (with Drug Licences)
    Route::get('/customers/export', [CustomerController::class, 'export']);
    Route::apiResource('customers', CustomerController::class)->only(['index', 'store', 'update']);
    Route::apiResource('suppliers', SupplierController::class)->only(['index', 'store', 'update']);

    // Schemes, Promotional Offers, Samples & Gift Management
    Route::apiResource('gifts', GiftController::class)->only(['index', 'store']);
    Route::post('/gifts/{gift}/receive-stock', [GiftController::class, 'receiveStock']);
    Route::post('/schemes/evaluate', [SchemeController::class, 'evaluate']);
    Route::apiResource('schemes', SchemeController::class)->only(['index', 'store']);
    Route::apiResource('promotional-issues', PromotionalIssueController::class)->only(['index', 'store']);

    // Sales Quotations (with Tax Engine & Scheme Evaluation)
    Route::apiResource('sales/quotations', SalesQuotationController::class)->only(['index', 'store']);
});

// ==========================================
// 3. Super Admin Authentication & Management (Guard: admin-api)
// ==========================================
Route::prefix('admin')->group(function () {
    // Public Admin Auth
    Route::post('/login', [AdminAuthController::class, 'login']);
    Route::post('/register', [AdminAuthController::class, 'register']);

    // Protected Admin Routes (Requires admin-api Bearer Token)
    Route::middleware('auth:admin-api')->group(function () {
        Route::get('/me', [AdminAuthController::class, 'me']);
        Route::post('/logout', [AdminAuthController::class, 'logout']);

        // Global Tenant Management
        Route::apiResource('tenants', TenantController::class);

        // Role Management
        Route::get('/roles', [RoleController::class, 'index']);
        Route::post('/roles', [RoleController::class, 'store']);
        Route::get('/roles/{role}', [RoleController::class, 'show']);
        Route::put('/roles/{role}', [RoleController::class, 'update']);
        Route::delete('/roles/{role}', [RoleController::class, 'destroy']);

        // Permission Management
        Route::get('/permissions', [RoleController::class, 'permissions']);
        Route::post('/permissions', [RoleController::class, 'storePermission']);
        Route::put('/permissions/{permission}', [RoleController::class, 'updatePermission']);
        Route::delete('/permissions/{permission}', [RoleController::class, 'destroyPermission']);

        Route::post('/users/{user}/roles', [RoleController::class, 'assignRoleToUser']);
        Route::delete('/users/{user}/roles/{role}', [RoleController::class, 'removeRoleFromUser']);

        // Global Activity Logs
        Route::get('/activity-logs', [ActivityLogController::class, 'index']);
    });
});
