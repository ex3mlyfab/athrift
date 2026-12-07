<?php

declare(strict_types=1);

use App\Http\Controllers\Admin\Accounting\AccountController;
use App\Http\Controllers\Admin\Accounting\BillController;
use App\Http\Controllers\Admin\Accounting\JournalEntryController;
use App\Http\Controllers\Admin\Accounting\LedgerController;
use App\Http\Controllers\Admin\Accounting\PaymentVoucherController;
use App\Http\Controllers\Admin\Accounting\PettyCashController;
use App\Http\Controllers\Admin\Accounting\ProcurementReportController;
use App\Http\Controllers\Admin\Accounting\SupplierAdvanceController;
use App\Http\Controllers\Admin\Accounting\SupplierController;
use App\Http\Controllers\Admin\Accounting\SupplierCreditController;
use App\Http\Controllers\Admin\Accounting\SupplierPaymentController;
use App\Http\Controllers\Admin\Accounting\SupplierWhtController;
use App\Http\Controllers\Admin\AdminUserController;
use App\Http\Controllers\Admin\AuditLogController;
use App\Http\Controllers\Admin\Auth\AdminLoginController;
use App\Http\Controllers\Admin\Auth\AdminLogoutController;
use App\Http\Controllers\Admin\Commerce\CatalogController;
use App\Http\Controllers\Admin\CommerceController;
use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Admin\DividendController;
use App\Http\Controllers\Admin\EquityController;
use App\Http\Controllers\Admin\ExecutiveController;
use App\Http\Controllers\Admin\FineController;
use App\Http\Controllers\Admin\ImpersonationController;
use App\Http\Controllers\Admin\LandingPageController;
use App\Http\Controllers\Admin\LegacyDataMigrationController;
use App\Http\Controllers\Admin\LoanController;
use App\Http\Controllers\Admin\LoanDisbursementController;
use App\Http\Controllers\Admin\MarketplaceReportController;
use App\Http\Controllers\Admin\MemberController;
use App\Http\Controllers\Admin\MembershipExitController;
use App\Http\Controllers\Admin\OrderController;
use App\Http\Controllers\Admin\Procurement\PurchaseOrderController;
use App\Http\Controllers\Admin\Rbac\PermissionController;
use App\Http\Controllers\Admin\Rbac\RoleController;
use App\Http\Controllers\Admin\ReportingController;
use App\Http\Controllers\Admin\SavingsController;
use App\Http\Controllers\Admin\SettingController;
use App\Http\Controllers\Admin\ShareController;
use App\Http\Controllers\Auth\ForcePasswordChangeController;
use App\Http\Controllers\Commerce\GoodsReceivedNoteController;
use App\Http\Controllers\Commerce\POSController;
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
        Route::post('/login', [AdminLoginController::class, 'store'])
            ->middleware(['audit', 'throttle:5,1'])
            ->name('login.attempt');
    });

    // -------------------------------------------------------------------------
    // Authenticated Admin Routes
    // -------------------------------------------------------------------------
    Route::middleware(['auth:admin', AdminGuard::class, AuditRequest::class])
        ->group(function (): void {

            Route::post('/logout', [AdminLogoutController::class, 'destroy'])->name('logout');

            // Forced password change — reachable while the flag is set.
            Route::get('/force-password-change', [ForcePasswordChangeController::class, 'create'])
                ->name('password.change');
            Route::post('/force-password-change', [ForcePasswordChangeController::class, 'store'])
                ->name('password.change.store');

            // Dashboard
            Route::get('/dashboard', [DashboardController::class, 'index'])
                ->name('dashboard')
                ->middleware('can:reports.view');
            Route::get('/', fn () => redirect()->route('admin.dashboard'))->name('home');

            Route::prefix('audit')->name('audit.')->group(function (): void {
                Route::get('/', [AuditLogController::class, 'index'])
                    ->name('index')
                    ->middleware('can:audit.view');
                Route::get('/export', [AuditLogController::class, 'export'])
                    ->name('export')
                    ->middleware(['can:audit.view', 'can:audit.export']);
            });

            // ---------------------------------------------------------------
            // RBAC Management
            // ---------------------------------------------------------------
            Route::prefix('rbac')->name('rbac.')->group(function (): void {
                Route::resource('roles', RoleController::class)
                    ->except(['show'])
                    ->middleware('can:rbac.roles.manage');
                Route::resource('permissions', PermissionController::class)
                    ->only(['index'])
                    ->middleware('can:rbac.permissions.view');
                Route::post('roles/{role}/permissions', [RoleController::class, 'syncPermissions'])
                    ->name('roles.permissions.sync')
                    ->middleware('can:rbac.roles.manage');
                Route::post('roles/{role}/users/{user}', [RoleController::class, 'assignToUser'])
                    ->name('roles.users.assign')
                    ->middleware('can:rbac.roles.manage');
                Route::delete('roles/{role}/users/{user}', [RoleController::class, 'removeFromUser'])
                    ->name('roles.users.remove')
                    ->middleware('can:rbac.roles.manage');
            });

            // ---------------------------------------------------------------
            // Admin User Management
            // ---------------------------------------------------------------
            Route::resource('users', AdminUserController::class)
                ->middleware('can:users.admins.manage');

            // ---------------------------------------------------------------
            // Cooperative Members
            // ---------------------------------------------------------------
            Route::get('/members', [MemberController::class, 'index'])
                ->name('members.index')
                ->middleware('can:members.view');
            Route::post('/members', [MemberController::class, 'store'])
                ->name('members.store')
                ->middleware('can:members.create');
            Route::post('/members/import', [MemberController::class, 'import'])
                ->name('members.import')
                ->middleware('can:members.create');
            Route::get('/members/import/template', [LegacyDataMigrationController::class, 'memberTemplate'])
                ->name('members.import.template')
                ->middleware('can:members.create');
            Route::get('/members/{member}/edit', [MemberController::class, 'edit'])
                ->name('members.edit')
                ->middleware('can:members.edit');
            Route::put('/members/{member}', [MemberController::class, 'update'])
                ->name('members.update')
                ->middleware('can:members.edit');
            Route::patch('/members/{member}/suspend', [MemberController::class, 'suspend'])
                ->name('members.suspend')
                ->middleware('can:members.suspend');
            Route::patch('/members/{member}/reactivate', [MemberController::class, 'reactivate'])
                ->name('members.reactivate')
                ->middleware('can:members.suspend');
            Route::get('/members/{member}', [MemberController::class, 'show'])
                ->name('members.show')
                ->middleware('can:members.view');
            Route::get('/members/{member}/documents/{type}', [MemberController::class, 'document'])
                ->name('members.documents.show')
                ->middleware('can:members.kyc.verify')
                ->whereIn('type', ['identification', 'guarantors']);
            Route::post('/members/{member}/kyc', [MemberController::class, 'verifyKyc'])
                ->name('members.verifyKyc')
                ->middleware('can:members.kyc.verify');

            // ---------------------------------------------------------------
            // Membership Exit Applications
            // ---------------------------------------------------------------
            Route::get('/membership-exits', [MembershipExitController::class, 'index'])
                ->name('membership-exits.index')
                ->middleware('can:members.exit.view');
            Route::post('/membership-exits/{exitRequest}/approve', [MembershipExitController::class, 'approve'])
                ->name('membership-exits.approve')
                ->middleware('can:members.exit.approve');
            Route::post('/membership-exits/{exitRequest}/payout', [MembershipExitController::class, 'confirm'])
                ->name('membership-exits.pay')
                ->middleware('can:members.exit.approve');
            Route::post('/membership-exits/{exitRequest}/reverse-payout', [MembershipExitController::class, 'reversePayout'])
                ->name('membership-exits.reverse-payout')
                ->middleware('can:members.exit.approve');
            Route::post('/membership-exits/{exitRequest}/reject', [MembershipExitController::class, 'reject'])
                ->name('membership-exits.reject')
                ->middleware('can:members.exit.approve');

            // Legacy data migration
            Route::prefix('migrations')->name('migrations.')->group(function (): void {
                Route::get('/', [LegacyDataMigrationController::class, 'index'])
                    ->name('index');

                Route::prefix('members')->name('members.')->middleware('can:members.create')->group(function (): void {
                    Route::get('/', [LegacyDataMigrationController::class, 'members'])->name('index');
                    Route::post('/', [LegacyDataMigrationController::class, 'importMembers'])->name('import');
                    Route::get('/template', [LegacyDataMigrationController::class, 'memberTemplate'])->name('template');
                });

                Route::prefix('savings')->name('savings.')->middleware('can:savings.contributions.record')->group(function (): void {
                    Route::get('/', [LegacyDataMigrationController::class, 'savings'])->name('index');
                    Route::post('/', [LegacyDataMigrationController::class, 'importSavings'])->name('import');
                    Route::get('/template', [LegacyDataMigrationController::class, 'savingsTemplate'])->name('template');
                });

                Route::prefix('loans')->name('loans.')->middleware('can:loans.repayments.record')->group(function (): void {
                    Route::get('/', [LegacyDataMigrationController::class, 'loans'])->name('index');
                    Route::post('/', [LegacyDataMigrationController::class, 'importLoans'])->name('import');
                    Route::get('/template', [LegacyDataMigrationController::class, 'loanTemplate'])->name('template');
                });
            });

            // ---------------------------------------------------------------
            // Cooperative Settings
            // ---------------------------------------------------------------
            Route::get('/settings', [SettingController::class, 'edit'])
                ->name('settings.edit')
                ->middleware('can:settings.view');
            Route::post('/settings', [SettingController::class, 'update'])
                ->name('settings.update')
                ->middleware('can:settings.edit');

            // ---------------------------------------------------------------
            // Landing Page Content
            // ---------------------------------------------------------------
            Route::get('/landing', [LandingPageController::class, 'edit'])
                ->name('landing.edit')
                ->middleware('can:settings.view');
            Route::post('/landing', [LandingPageController::class, 'update'])
                ->name('landing.update')
                ->middleware('can:settings.edit');

            // ---------------------------------------------------------------
            // Accounting & ERP
            // ---------------------------------------------------------------
            Route::prefix('accounting')->name('accounting.')->group(function (): void {
                Route::get('/', [App\Http\Controllers\Admin\Accounting\DashboardController::class, 'index'])
                    ->name('dashboard')
                    ->middleware('can:accounting.dashboard.view');

                Route::resource('journals', JournalEntryController::class)
                    ->only(['index', 'create', 'store'])
                    ->middlewareFor('index', 'can:accounting.journals.view')
                    ->middlewareFor(['create', 'store'], 'can:accounting.journals.manage');

                Route::get('petty-cash', [PettyCashController::class, 'index'])
                    ->name('petty-cash.index')
                    ->middleware('can:accounting.petty-cash.view');

                Route::post('petty-cash/fund', [PettyCashController::class, 'fund'])
                    ->name('petty-cash.fund')
                    ->middleware('can:accounting.petty-cash.manage');

                Route::post('petty-cash/expenses', [PettyCashController::class, 'disburse'])
                    ->name('petty-cash.expenses.store')
                    ->middleware('can:accounting.petty-cash.manage');

                Route::get('bills/grn-lines', [BillController::class, 'grnLines'])
                    ->name('bills.grn-lines')
                    ->middleware('can:accounting.bills.manage');
                Route::resource('bills', BillController::class)
                    ->only(['index', 'create', 'store', 'show', 'edit', 'update'])
                    ->middlewareFor(['index', 'show'], 'can:accounting.bills.view')
                    ->middlewareFor(['create', 'store', 'edit', 'update'], 'can:accounting.bills.manage');
                Route::post('bills/{bill}/submit', [BillController::class, 'submit'])
                    ->name('bills.submit')
                    ->middleware('can:accounting.bills.manage');
                Route::post('bills/{bill}/approve', [BillController::class, 'approve'])
                    ->name('bills.approve')
                    ->middleware('can:accounting.bills.approve');
                Route::post('bills/{bill}/post', [BillController::class, 'post'])
                    ->name('bills.post')
                    ->middleware('can:accounting.bills.manage');
                Route::post('bills/{bill}/dispute', [BillController::class, 'dispute'])
                    ->name('bills.dispute')
                    ->middleware('can:accounting.bills.manage');
                Route::post('bills/{bill}/cancel', [BillController::class, 'cancel'])
                    ->name('bills.cancel')
                    ->middleware('can:accounting.bills.manage');
                Route::patch('bills/{bill}/due-date', [BillController::class, 'changeDueDate'])
                    ->name('bills.due-date')
                    ->middleware('can:accounting.bills.manage');
                Route::post('bills/{bill}/attachments', [BillController::class, 'attach'])
                    ->name('bills.attachments.store')
                    ->middleware('can:accounting.bills.manage');
                Route::get('bills/{bill}/attachments/{attachment}', [BillController::class, 'downloadAttachment'])
                    ->name('bills.attachments.download')
                    ->middleware('can:accounting.bills.view');

                Route::resource('supplier-advances', SupplierAdvanceController::class)
                    ->only(['index', 'create', 'store', 'show'])
                    ->parameters(['supplier-advances' => 'advance'])
                    ->middlewareFor(['index', 'show'], 'can:accounting.supplier-advances.view')
                    ->middlewareFor(['create', 'store'], 'can:accounting.supplier-advances.manage');
                Route::post('supplier-advances/{advance}/submit', [SupplierAdvanceController::class, 'submit'])
                    ->name('supplier-advances.submit')
                    ->middleware('can:accounting.supplier-advances.manage');
                Route::post('supplier-advances/{advance}/approve', [SupplierAdvanceController::class, 'approve'])
                    ->name('supplier-advances.approve')
                    ->middleware('can:accounting.supplier-advances.approve');
                Route::post('supplier-advances/{advance}/cancel', [SupplierAdvanceController::class, 'cancel'])
                    ->name('supplier-advances.cancel')
                    ->middleware('can:accounting.supplier-advances.manage');
                Route::post('supplier-advances/{advance}/apply', [SupplierAdvanceController::class, 'apply'])
                    ->name('supplier-advances.apply')
                    ->middleware('can:accounting.supplier-advances.apply');
                Route::post('supplier-advances/{advance}/refund', [SupplierAdvanceController::class, 'refund'])
                    ->name('supplier-advances.refund')
                    ->middleware('can:accounting.supplier-advances.apply');

                Route::resource('supplier-credits', SupplierCreditController::class)
                    ->only(['index', 'create', 'store', 'show'])
                    ->parameters(['supplier-credits' => 'credit'])
                    ->middlewareFor(['index', 'show'], 'can:accounting.supplier-credits.view')
                    ->middlewareFor(['create', 'store'], 'can:accounting.supplier-credits.manage');
                Route::post('supplier-credits/{credit}/submit', [SupplierCreditController::class, 'submit'])
                    ->name('supplier-credits.submit')
                    ->middleware('can:accounting.supplier-credits.manage');
                Route::post('supplier-credits/{credit}/approve', [SupplierCreditController::class, 'approve'])
                    ->name('supplier-credits.approve')
                    ->middleware('can:accounting.supplier-credits.approve');
                Route::post('supplier-credits/{credit}/cancel', [SupplierCreditController::class, 'cancel'])
                    ->name('supplier-credits.cancel')
                    ->middleware('can:accounting.supplier-credits.manage');
                Route::post('supplier-credits/{credit}/reverse', [SupplierCreditController::class, 'reverse'])
                    ->name('supplier-credits.reverse')
                    ->middleware('can:accounting.supplier-credits.approve');
                Route::post('supplier-credits/{credit}/apply', [SupplierCreditController::class, 'apply'])
                    ->name('supplier-credits.apply')
                    ->middleware('can:accounting.supplier-credits.apply');
                Route::post('supplier-credits/{credit}/refund', [SupplierCreditController::class, 'refund'])
                    ->name('supplier-credits.refund')
                    ->middleware('can:accounting.supplier-credits.apply');

                Route::get('suppliers/{supplier}/statement', [SupplierController::class, 'statement'])
                    ->name('suppliers.statement')
                    ->middleware('can:accounting.suppliers.view');
                Route::get('suppliers/{supplier}/banking', [SupplierController::class, 'banking'])
                    ->name('suppliers.banking')
                    ->middleware(['can:accounting.suppliers.manage', 'can:accounting.suppliers.banking.view']);
                Route::put('suppliers/{supplier}/banking', [SupplierController::class, 'updateBanking'])
                    ->name('suppliers.banking.update')
                    ->middleware(['can:accounting.suppliers.manage', 'can:accounting.suppliers.banking.view']);
                Route::post('suppliers/{supplier}/approve-banking', [SupplierController::class, 'approveBanking'])
                    ->name('suppliers.banking.approve')
                    ->middleware('can:accounting.suppliers.banking.approve');
                Route::resource('suppliers', SupplierController::class)
                    ->only(['index', 'create', 'store', 'show', 'edit', 'update'])
                    ->middlewareFor(['index', 'show'], 'can:accounting.suppliers.view')
                    ->middlewareFor(['create', 'store', 'edit', 'update'], 'can:accounting.suppliers.manage');
                Route::resource('accounts', AccountController::class)
                    ->only(['index', 'update'])
                    ->middleware('can:accounting.accounts.manage');
                Route::prefix('supplier-payments/wht')->name('supplier-payments.wht.')->group(function (): void {
                    Route::get('/', [SupplierWhtController::class, 'index'])->name('index')->middleware('can:accounting.supplier-wht.view');
                    Route::get('/remittances/create', [SupplierWhtController::class, 'create'])->name('create')->middleware('can:accounting.supplier-wht.remit');
                    Route::post('/remittances', [SupplierWhtController::class, 'store'])->name('store')->middleware('can:accounting.supplier-wht.remit');
                });
                Route::resource('supplier-payments', SupplierPaymentController::class)
                    ->only(['index', 'create', 'store', 'show'])
                    ->parameters(['supplier-payments' => 'payment'])
                    ->middlewareFor(['index', 'show'], 'can:accounting.supplier-payments.view')
                    ->middlewareFor(['create', 'store'], 'can:accounting.supplier-payments.prepare');
                Route::get('supplier-payments/{payment}/print', [SupplierPaymentController::class, 'print'])->name('supplier-payments.print')->middleware('can:accounting.supplier-payments.view');
                Route::post('supplier-payments/{payment}/submit', [SupplierPaymentController::class, 'submit'])->name('supplier-payments.submit')->middleware('can:accounting.supplier-payments.prepare');
                Route::post('supplier-payments/{payment}/approve', [SupplierPaymentController::class, 'approve'])->name('supplier-payments.approve')->middleware('can:accounting.supplier-payments.approve');
                Route::post('supplier-payments/{payment}/confirm', [SupplierPaymentController::class, 'confirm'])->name('supplier-payments.confirm')->middleware('can:accounting.supplier-payments.confirm');
                Route::post('supplier-payments/{payment}/fail', [SupplierPaymentController::class, 'fail'])->name('supplier-payments.fail')->middleware('can:accounting.supplier-payments.confirm');
                Route::post('supplier-payments/{payment}/reverse', [SupplierPaymentController::class, 'reverse'])->name('supplier-payments.reverse')->middleware('can:accounting.supplier-payments.reverse');
                Route::resource('vouchers', PaymentVoucherController::class)
                    ->only(['index', 'create', 'store'])
                    ->middleware('can:accounting.vouchers.manage');
                Route::get('ledger', [LedgerController::class, 'index'])
                    ->name('ledger.index')
                    ->middleware('can:accounting.ledger.view');
            });

            // ---------------------------------------------------------------
            // Reporting
            // ---------------------------------------------------------------
            Route::prefix('reports')->name('reports.')->group(function (): void {
                Route::get('/procurement', [ProcurementReportController::class, 'index'])
                    ->name('procurement.index')
                    ->middleware('can:reports.procurement.view');
                Route::get('/procurement/show', [ProcurementReportController::class, 'show'])
                    ->name('procurement.show')
                    ->middleware('can:reports.procurement.view');
                Route::get('/procurement/export', [ProcurementReportController::class, 'export'])
                    ->name('procurement.export')
                    ->middleware(['can:reports.procurement.view', 'can:reports.procurement.export']);
                Route::get('/', [ReportingController::class, 'index'])
                    ->name('index')
                    ->middleware('can:reports.view');
                Route::get('/trial-balance', [ReportingController::class, 'trialBalance'])
                    ->name('trial-balance')
                    ->middleware('can:reports.financial');
                Route::get('/income-statement', [ReportingController::class, 'incomeStatement'])
                    ->name('income-statement')
                    ->middleware('can:reports.financial');
                Route::get('/balance-sheet', [ReportingController::class, 'balanceSheet'])
                    ->name('balance-sheet')
                    ->middleware('can:reports.financial');
                Route::get('/trial-balance/export', [ReportingController::class, 'exportTrialBalance'])
                    ->name('trial-balance.export')
                    ->middleware('can:reports.export');
                Route::get('/income-statement/export', [ReportingController::class, 'exportIncomeStatement'])
                    ->name('income-statement.export')
                    ->middleware('can:reports.export');
                Route::get('/balance-sheet/export', [ReportingController::class, 'exportBalanceSheet'])
                    ->name('balance-sheet.export')
                    ->middleware('can:reports.export');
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
                Route::get('/pos', [POSController::class, 'index'])
                    ->name('pos')
                    ->middleware('can:commerce.sales.process');

                Route::post('/pos/checkout', [POSController::class, 'checkout'])
                    ->name('pos.checkout')
                    ->middleware('can:commerce.sales.process');

                Route::get('/sales', [CommerceController::class, 'sales'])
                    ->name('sales')
                    ->middleware('can:commerce.sales.view');

                // Orders
                Route::get('/orders', [OrderController::class, 'index'])
                    ->name('orders.index')
                    ->middleware('can:commerce.orders.view');

                Route::get('/returns', [OrderController::class, 'returns'])
                    ->name('returns.index')
                    ->middleware('can:commerce.returns.manage');

                Route::get('/orders/{sale}', [OrderController::class, 'show'])
                    ->name('orders.show')
                    ->middleware('can:commerce.orders.view');

                Route::post('/orders/{sale}/confirm-payment', [OrderController::class, 'confirmPayment'])
                    ->name('orders.confirm-payment')
                    ->middleware('can:commerce.orders.manage');

                Route::post('/orders/{sale}/approve-loan', [OrderController::class, 'approveLoan'])
                    ->name('orders.approve-loan')
                    ->middleware('can:loans.approve');

                Route::post('/orders/{sale}/reject-loan', [OrderController::class, 'rejectLoan'])
                    ->name('orders.reject-loan')
                    ->middleware('can:loans.approve');

                Route::post('/orders/{sale}/cancel', [OrderController::class, 'cancel'])
                    ->name('orders.cancel')
                    ->middleware('can:commerce.orders.manage');

                Route::post('/orders/{sale}/ready', [OrderController::class, 'markReady'])
                    ->name('orders.ready')
                    ->middleware('can:commerce.orders.manage');

                Route::post('/orders/{sale}/dispatch', [OrderController::class, 'dispatch'])
                    ->name('orders.dispatch')
                    ->middleware('can:commerce.orders.manage');

                Route::post('/orders/{sale}/fulfil', [OrderController::class, 'fulfil'])
                    ->name('orders.fulfil')
                    ->middleware('can:commerce.orders.manage');

                Route::post('/orders/{sale}/refund', [OrderController::class, 'refund'])
                    ->name('orders.refund')
                    ->middleware('can:commerce.orders.approve');

                Route::post('/orders/{sale}/returns', [OrderController::class, 'requestReturn'])
                    ->name('orders.returns.store')
                    ->middleware('can:commerce.orders.manage');

                Route::post('/returns/{saleReturn}/approve', [OrderController::class, 'approveReturn'])
                    ->name('returns.approve')
                    ->middleware('can:commerce.orders.approve');

                Route::post('/returns/{saleReturn}/reject', [OrderController::class, 'rejectReturn'])
                    ->name('returns.reject')
                    ->middleware('can:commerce.orders.approve');

                Route::get('/inventory', [CommerceController::class, 'inventory'])
                    ->name('inventory')
                    ->middleware('can:commerce.inventory.manage');

                Route::post('/inventory/adjust', [CommerceController::class, 'adjustStock'])
                    ->name('inventory.adjust')
                    ->middleware('can:commerce.stock.adjust');

                Route::get('/reports', [MarketplaceReportController::class, 'index'])
                    ->name('reports.index')
                    ->middleware('can:reports.view');

                Route::get('/reports/export', [MarketplaceReportController::class, 'export'])
                    ->name('reports.export')
                    ->middleware('can:reports.export');

                // GRN Sub-Module
                Route::prefix('grn')->name('grn.')->group(function (): void {
                    Route::get('/', [GoodsReceivedNoteController::class, 'index'])
                        ->name('index')
                        ->middleware('can:commerce.grn.view');
                    Route::get('/create', [GoodsReceivedNoteController::class, 'create'])
                        ->name('create')
                        ->middleware('can:commerce.grn.manage');
                    Route::post('/', [GoodsReceivedNoteController::class, 'store'])
                        ->name('store')
                        ->middleware('can:commerce.grn.manage');
                    Route::get('/{grn}/print', [GoodsReceivedNoteController::class, 'print'])
                        ->name('print')
                        ->middleware('can:commerce.grn.view');
                    Route::get('/{grn}/edit', [GoodsReceivedNoteController::class, 'edit'])
                        ->name('edit')
                        ->middleware('can:commerce.grn.manage');
                    Route::patch('/{grn}', [GoodsReceivedNoteController::class, 'update'])
                        ->name('update')
                        ->middleware('can:commerce.grn.manage');
                    Route::get('/{grn}', [GoodsReceivedNoteController::class, 'show'])
                        ->name('show')
                        ->middleware('can:commerce.grn.view');
                    Route::post('/{grn}/confirm', [GoodsReceivedNoteController::class, 'confirm'])
                        ->name('confirm')
                        ->middleware('can:commerce.grn.confirm');
                    Route::post('/{grn}/cancel', [GoodsReceivedNoteController::class, 'cancel'])
                        ->name('cancel')
                        ->middleware('can:commerce.grn.manage');
                    Route::post('/{grn}/reverse', [GoodsReceivedNoteController::class, 'reverse'])
                        ->name('reverse')
                        ->middleware('can:commerce.grn.reverse');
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

            // Procurement Module
            Route::prefix('procurement')->name('procurement.')->group(function (): void {
                Route::prefix('orders')->name('orders.')->group(function (): void {
                    Route::get('/', [PurchaseOrderController::class, 'index'])
                        ->name('index')
                        ->middleware('can:procurement.orders.view');
                    Route::get('/create', [PurchaseOrderController::class, 'create'])
                        ->name('create')
                        ->middleware('can:procurement.orders.manage');
                    Route::post('/', [PurchaseOrderController::class, 'store'])
                        ->name('store')
                        ->middleware('can:procurement.orders.manage');
                    Route::get('/{order}/print', [PurchaseOrderController::class, 'print'])
                        ->name('print')
                        ->middleware('can:procurement.orders.view');
                    Route::get('/{order}/revisions/create', [PurchaseOrderController::class, 'revisionCreate'])
                        ->name('revisions.create')
                        ->middleware('can:procurement.orders.manage');
                    Route::post('/{order}/revisions', [PurchaseOrderController::class, 'revisionStore'])
                        ->name('revisions.store')
                        ->middleware('can:procurement.orders.manage');
                    Route::post('/{order}/submit', [PurchaseOrderController::class, 'submit'])
                        ->name('submit')
                        ->middleware('can:procurement.orders.manage');
                    Route::post('/{order}/approve', [PurchaseOrderController::class, 'approve'])
                        ->name('approve')
                        ->middleware('can:procurement.orders.approve');
                    Route::post('/{order}/reject', [PurchaseOrderController::class, 'reject'])
                        ->name('reject')
                        ->middleware('can:procurement.orders.approve');
                    Route::post('/{order}/approve-revision', [PurchaseOrderController::class, 'approveRevision'])
                        ->name('approve-revision')
                        ->middleware('can:procurement.orders.approve');
                    Route::post('/{order}/reject-revision', [PurchaseOrderController::class, 'rejectRevision'])
                        ->name('reject-revision')
                        ->middleware('can:procurement.orders.approve');
                    Route::post('/{order}/cancel', [PurchaseOrderController::class, 'cancel'])
                        ->name('cancel')
                        ->middleware('can:procurement.orders.cancel');
                    Route::post('/{order}/close', [PurchaseOrderController::class, 'close'])
                        ->name('close')
                        ->middleware('can:procurement.orders.cancel');
                    Route::get('/{order}', [PurchaseOrderController::class, 'show'])
                        ->name('show')
                        ->middleware('can:procurement.orders.view');
                    Route::get('/{order}/edit', [PurchaseOrderController::class, 'edit'])
                        ->name('edit')
                        ->middleware('can:procurement.orders.manage');
                    Route::put('/{order}', [PurchaseOrderController::class, 'update'])
                        ->name('update')
                        ->middleware('can:procurement.orders.manage');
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

                Route::get('/contributions/pending', [SavingsController::class, 'pending'])
                    ->name('contributions.pending')
                    ->middleware('can:savings.contributions.approve');

                Route::post('/contributions/{contribution}/confirm', [SavingsController::class, 'confirmContribution'])
                    ->name('contributions.confirm')
                    ->middleware('can:savings.contributions.approve');

                Route::post('/contributions/{contribution}/reject', [SavingsController::class, 'rejectContribution'])
                    ->name('contributions.reject')
                    ->middleware('can:savings.contributions.approve');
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

                Route::get('/disbursements', [LoanDisbursementController::class, 'index'])
                    ->name('disbursements.index')
                    ->middleware('can:loans.disbursements.view');

                Route::get('/disbursements/export', [LoanDisbursementController::class, 'export'])
                    ->name('disbursements.export')
                    ->middleware('can:loans.disbursements.export');

                Route::patch('/disbursements/{disbursement}/bank-details', [LoanDisbursementController::class, 'updateBankDetails'])
                    ->name('disbursements.bank-details')
                    ->middleware('can:loans.disburse');

                Route::post('/repayments/{repayment}/record', [LoanController::class, 'recordRepayment'])
                    ->name('repayments.record')
                    ->middleware('can:loans.repayments.record');

                Route::post('/{loan}/approve', [LoanController::class, 'approve'])
                    ->name('approve')
                    ->middleware('can:loans.approve');

                Route::post('/{loan}/reject', [LoanController::class, 'reject'])
                    ->name('reject')
                    ->middleware('can:loans.reject');

                Route::post('/{loan}/disburse', [LoanController::class, 'disburse'])
                    ->name('disburse')
                    ->middleware('can:loans.disburse');

                Route::post('/{loan}/penalties', [LoanController::class, 'chargePenalty'])
                    ->name('penalties.store')
                    ->middleware('can:loans.repayments.record');

                Route::post('/{loan}/write-off', [LoanController::class, 'writeOff'])
                    ->name('write-off')
                    ->middleware('can:loans.approve');

                Route::post('/{loan}/recoveries', [LoanController::class, 'recordRecovery'])
                    ->name('recoveries.store')
                    ->middleware('can:loans.repayments.record');

                Route::post('/{loan}/payoff', [LoanController::class, 'payOff'])
                    ->name('payoff')
                    ->middleware('can:loans.repayments.record');
            });

            // Executive Registry
            Route::prefix('executives')->name('executives.')->group(function (): void {
                Route::get('/', [ExecutiveController::class, 'index'])
                    ->name('index')
                    ->middleware('can:executives.view');

                Route::post('/', [ExecutiveController::class, 'store'])
                    ->name('store')
                    ->middleware('can:executives.manage');

                Route::patch('/{executive}', [ExecutiveController::class, 'update'])
                    ->name('update')
                    ->middleware('can:executives.manage');

                Route::post('/{executive}/end-term', [ExecutiveController::class, 'endTerm'])
                    ->name('end-term')
                    ->middleware('can:executives.manage');
            });

            // Equity Module
            Route::prefix('equity')->name('equity.')->group(function (): void {
                Route::get('/', [EquityController::class, 'index'])
                    ->name('index')
                    ->middleware('can:equity.view');

                Route::get('/shares', [ShareController::class, 'index'])
                    ->name('shares.index')
                    ->middleware('can:equity.view');

                Route::post('/shares', [ShareController::class, 'store'])
                    ->name('shares.store')
                    ->middleware('can:equity.shares.manage');

                Route::get('/dividends', [DividendController::class, 'index'])
                    ->name('dividends.index')
                    ->middleware('can:equity.view');

                Route::post('/dividends', [DividendController::class, 'store'])
                    ->name('dividends.store')
                    ->middleware('can:equity.dividends.manage');

                Route::post('/dividends/{dividend}/allocations/{allocation}/pay', [DividendController::class, 'payAllocation'])
                    ->name('dividends.allocations.pay')
                    ->middleware('can:equity.dividends.manage');

                Route::post('/dividends/{dividend}/pay-pending', [DividendController::class, 'payPending'])
                    ->name('dividends.pay-pending')
                    ->middleware('can:equity.dividends.manage');

                Route::post('/dividends/{dividend}/remit-wht', [DividendController::class, 'remitWht'])
                    ->name('dividends.remit-wht')
                    ->middleware('can:equity.dividends.manage');

                Route::get('/dividends/{dividend}', [DividendController::class, 'show'])
                    ->name('dividends.show')
                    ->middleware('can:equity.view');

                Route::get('/fines', [FineController::class, 'index'])
                    ->name('fines.index')
                    ->middleware('can:equity.view');

                Route::post('/fines', [FineController::class, 'store'])
                    ->name('fines.store')
                    ->middleware('can:equity.fines.manage');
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
