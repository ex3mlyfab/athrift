<?php

declare(strict_types=1);

use App\Http\Controllers\Admin\Accounting\AccountController;
use App\Http\Controllers\Admin\Accounting\BillController;
use App\Http\Controllers\Admin\Accounting\JournalEntryController;
use App\Http\Controllers\Admin\Accounting\LedgerController;
use App\Http\Controllers\Admin\Accounting\PaymentVoucherController;
use App\Http\Controllers\Admin\Accounting\PettyCashController;
use App\Http\Controllers\Admin\Accounting\SupplierController;
use App\Http\Controllers\Admin\Auth\AdminLoginController;
use App\Http\Controllers\Admin\Auth\AdminLogoutController;
use App\Http\Controllers\Admin\Commerce\CatalogController;
use App\Http\Controllers\Admin\CommerceController;
use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Admin\ImpersonationController;
use App\Http\Controllers\Admin\LoanController;
use App\Http\Controllers\Admin\MemberController;
use App\Http\Controllers\Admin\Rbac\PermissionController;
use App\Http\Controllers\Admin\Rbac\RoleController;
use App\Http\Controllers\Admin\ReportingController;
use App\Http\Controllers\Admin\SavingsController;
use App\Http\Controllers\Admin\SettingController;
use App\Http\Controllers\Commerce\GoodsReceivedNoteController;
use App\Http\Controllers\Uploads\TscaUploadController;
use App\Http\Controllers\Uploads\TsccUploadController;
use App\Http\Middleware\AdminGuard;
use App\Http\Middleware\AuditRequest;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Admin Routes — /admin/*
|--------------------------------------------------------------------------
|
| All routes in this file are:
|   1. Prefixed with /admin
|   2. Named with the admin.* prefix
|   3. Protected by the 'auth:admin' guard + AdminGuard + AuditRequest
|
| The AuditRequest middleware stamps every request with a correlation ID
| so that all domain event listeners can link audit records together.
|
*/

// -------------------------------------------------------------------------
// Admin Authentication (no guard required)
// -------------------------------------------------------------------------
Route::prefix('admin')->name('admin.')->group(function (): void {

    Route::middleware('guest:admin')->group(function (): void {
        Route::get('/login', [AdminLoginController::class, 'create'])->name('login');
        Route::post('/login', [AdminLoginController::class, 'store'])->name('login.attempt');
    });

    // -------------------------------------------------------------------------
    // Authenticated Admin Routes
    // -------------------------------------------------------------------------
    Route::middleware(['auth:admin', AdminGuard::class, AuditRequest::class])
        ->group(function (): void {

            Route::post('/logout', [AdminLogoutController::class, 'destroy'])->name('logout');

            // Dashboard
            Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');
            Route::get('/', fn () => redirect()->route('admin.dashboard'));

            // ---------------------------------------------------------------
            // RBAC Management
            // ---------------------------------------------------------------
            Route::prefix('rbac')->name('rbac.')->group(function (): void {
                Route::resource('roles', RoleController::class);
                Route::resource('permissions', PermissionController::class)->only(['index']);
                Route::post('roles/{role}/permissions', [RoleController::class, 'syncPermissions'])
                    ->name('roles.permissions.sync');
                Route::post('roles/{role}/users/{user}', [RoleController::class, 'assignToUser'])
                    ->name('roles.users.assign');
                Route::delete('roles/{role}/users/{user}', [RoleController::class, 'removeFromUser'])
                    ->name('roles.users.remove');
            });

            // ---------------------------------------------------------------
            // Cooperative Members
            // ---------------------------------------------------------------
            Route::get('/members', [MemberController::class, 'index'])->name('members.index');
            Route::post('/members', [MemberController::class, 'store'])->name('members.store');
            Route::post('/members/import', [MemberController::class, 'import'])->name('members.import');
            Route::get('/members/{member}', [MemberController::class, 'show'])->name('members.show');
            Route::post('/members/{member}/kyc', [MemberController::class, 'verifyKyc'])->name('members.verifyKyc');

            // ---------------------------------------------------------------
            // Cooperative Settings
            // ---------------------------------------------------------------
            Route::get('/settings', [SettingController::class, 'edit'])->name('settings.edit');
            Route::post('/settings', [SettingController::class, 'update'])->name('settings.update');

            // ---------------------------------------------------------------
            // Accounting & ERP
            // ---------------------------------------------------------------
            Route::prefix('accounting')->name('accounting.')->group(function (): void {
                Route::get('/', [App\Http\Controllers\Admin\Accounting\DashboardController::class, 'index'])->name('dashboard');
                Route::resource('journals', JournalEntryController::class);
                Route::get('petty-cash', [PettyCashController::class, 'index'])->name('petty-cash.index');
                Route::resource('bills', BillController::class);

                Route::resource('suppliers', SupplierController::class);
                Route::resource('accounts', AccountController::class);
                Route::resource('vouchers', PaymentVoucherController::class);
                Route::get('ledger', [LedgerController::class, 'index'])->name('ledger.index');
            });

            // ---------------------------------------------------------------
            // Reporting
            // ---------------------------------------------------------------
            Route::prefix('reports')->name('reports.')->group(function (): void {
                Route::get('/', [ReportingController::class, 'index'])->name('index');
                Route::get('/trial-balance', [ReportingController::class, 'trialBalance'])->name('trial-balance');
                Route::get('/income-statement', [ReportingController::class, 'incomeStatement'])->name('income-statement');
                Route::get('/balance-sheet', [ReportingController::class, 'balanceSheet'])->name('balance-sheet');
            });

            // ---------------------------------------------------------------
            // Impersonation
            // ---------------------------------------------------------------
            Route::prefix('impersonate')->name('impersonate.')->group(function (): void {
                Route::post('/member/{user}', [ImpersonationController::class, 'start'])
                    ->name('start')
                    ->middleware('permission:members.impersonate');
                Route::delete('/stop', [ImpersonationController::class, 'stop'])
                    ->name('stop');
            });

            // Commerce Module
            Route::prefix('commerce')->name('commerce.')->group(function (): void {
                Route::get('/pos', [CommerceController::class, 'pos'])
                    ->name('pos')
                    ->middleware('can:commerce.sales.process');

                Route::get('/sales', [CommerceController::class, 'sales'])
                    ->name('sales')
                    ->middleware('can:commerce.sales.view');

                Route::get('/inventory', [CommerceController::class, 'inventory'])
                    ->name('inventory')
                    ->middleware('can:commerce.inventory.manage');

                // GRN Sub-Module
                Route::prefix('grn')->name('grn.')->middleware('can:commerce.inventory.manage')->group(function (): void {
                    Route::get('/', [GoodsReceivedNoteController::class, 'index'])->name('index');
                    Route::get('/create', [GoodsReceivedNoteController::class, 'create'])->name('create');
                    Route::post('/', [GoodsReceivedNoteController::class, 'store'])->name('store');
                    Route::get('/{grn}', [GoodsReceivedNoteController::class, 'show'])->name('show');
                    Route::post('/{grn}/confirm', [GoodsReceivedNoteController::class, 'confirm'])->name('confirm');
                });

                // Catalog Sub-Module
                Route::prefix('catalog')->name('catalog.')->middleware('can:commerce.catalog.manage')->group(function (): void {
                    Route::get('/products', [CatalogController::class, 'products'])->name('products');
                    Route::post('/products', [CatalogController::class, 'storeProduct'])->name('products.store');
                    Route::patch('/products/{product}', [CatalogController::class, 'updateProduct'])->name('products.update');
                    Route::get('/categories', [CatalogController::class, 'categories'])->name('categories');
                    Route::get('/units', [CatalogController::class, 'units'])->name('units');
                });
            });

            // Savings Module
            Route::prefix('savings')->name('savings.')->group(function (): void {
                Route::get('/', [SavingsController::class, 'index'])
                    ->name('index')
                    ->middleware('can:savings.plans.view');

                Route::post('/plans', [SavingsController::class, 'storePlan'])
                    ->name('plans.store')
                    ->middleware('can:savings.plans.create');

                Route::get('/accounts/{account}', [SavingsController::class, 'show'])
                    ->name('accounts.show')
                    ->middleware('can:savings.plans.view');
            });

            // Loans Module
            Route::prefix('loans')->name('loans.')->group(function (): void {
                Route::get('/', [LoanController::class, 'index'])
                    ->name('index')
                    ->middleware('can:loans.view');

                Route::post('/import', [LoanController::class, 'import'])
                    ->name('import')
                    ->middleware('can:loans.apply');

                Route::post('/products', [LoanController::class, 'storeProduct'])
                    ->name('products.store')
                    ->middleware('can:loans.apply');

                Route::post('/{loan}/approve', [LoanController::class, 'approve'])
                    ->name('approve')
                    ->middleware('can:loans.approve');

                Route::post('/{loan}/reject', [LoanController::class, 'reject'])
                    ->name('reject')
                    ->middleware('can:loans.reject');

                Route::post('/{loan}/disburse', [LoanController::class, 'disburse'])
                    ->name('disburse')
                    ->middleware('can:loans.disburse');
            });
            // Uploads Module
            Route::prefix('uploads')->name('uploads.')->group(function (): void {
                Route::middleware('can:uploads.tsca.manage')->group(function (): void {
                    Route::get('tsca', [TscaUploadController::class, 'index'])->name('tsca.index');
                    Route::post('tsca', [TscaUploadController::class, 'store'])->name('tsca.store');
                    Route::get('tsca/template', [TscaUploadController::class, 'downloadTemplate'])->name('tsca.template');
                    Route::get('tsca/{tscaUpload}', [TscaUploadController::class, 'show'])->name('tsca.show');
                    Route::post('tsca/{tscaUpload}/approve', [TscaUploadController::class, 'approve'])->name('tsca.approve');
                });

                Route::middleware('can:uploads.tscc.manage')->group(function (): void {
                    Route::get('tscc', [TsccUploadController::class, 'index'])->name('tscc.index');
                    Route::post('tscc', [TsccUploadController::class, 'store'])->name('tscc.store');
                    Route::get('tscc/template', [TsccUploadController::class, 'downloadTemplate'])->name('tscc.template');
                    Route::get('tscc/{tsccUpload}', [TsccUploadController::class, 'show'])->name('tscc.show');
                    Route::post('tscc/{tsccUpload}/approve', [TsccUploadController::class, 'approve'])->name('tscc.approve');
                });
            });
        });
});
