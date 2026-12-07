<?php

declare(strict_types=1);

use App\Http\Controllers\Admin\ImpersonationController;
use App\Http\Controllers\Auth\ForcePasswordChangeController;
use App\Http\Controllers\Portal\Auth\LoginController;
use App\Http\Controllers\Portal\Auth\LogoutController;
use App\Http\Controllers\Portal\CreditController;
use App\Http\Controllers\Portal\DashboardController;
use App\Http\Controllers\Portal\KycController;
use App\Http\Controllers\Portal\LoanController;
use App\Http\Controllers\Portal\MembershipExitController;
use App\Http\Controllers\Portal\NotificationController;
use App\Http\Controllers\Portal\PushSubscriptionController;
use App\Http\Controllers\Portal\SavingsController;
use App\Http\Controllers\Portal\ShopController;
use App\Http\Controllers\Portal\StatementController;
use App\Http\Controllers\Portal\TransactionController;
use App\Http\Middleware\MemberActive;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Member Portal Routes — /portal/*
|--------------------------------------------------------------------------
|
| All routes in this file are:
|   1. Prefixed with /portal
|   2. Named with the portal.* prefix
|   3. Protected by the 'auth' guard + MemberActive middleware
|
| The member portal is the self-service interface for cooperative members.
|
*/

Route::prefix('portal')->name('portal.')->group(function (): void {

    // -------------------------------------------------------------------------
    // Portal Authentication
    // -------------------------------------------------------------------------
    Route::middleware('guest')->group(function (): void {
        Route::get('/login', [LoginController::class, 'create'])->name('login');
        Route::post('/login', [LoginController::class, 'store'])
            ->middleware(['audit', 'throttle:5,1'])
            ->name('login.attempt');
    });

    // Account pending activation (accessible while logged in but not active)
    Route::middleware('auth')->get('/pending', function () {
        return inertia('portal/pending-activation');
    })->name('pending');

    Route::middleware('auth')->group(function (): void {
        Route::get('/force-password-change', [ForcePasswordChangeController::class, 'create'])->name('password.change');
        Route::post('/force-password-change', [ForcePasswordChangeController::class, 'store'])->name('password.change.store');

        // Member-facing exit from an admin impersonation session.
        Route::post('/impersonation/stop', [ImpersonationController::class, 'stopFromPortal'])
            ->name('impersonation.stop');
    });

    // -------------------------------------------------------------------------
    // Authenticated Member Routes
    // -------------------------------------------------------------------------
    Route::middleware(['auth', MemberActive::class])
        ->group(function (): void {

            Route::post('/logout', [LogoutController::class, 'destroy'])->name('logout');

            // Dashboard & Transactions
            Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');
            Route::get('/transactions', [TransactionController::class, 'index'])->name('transactions');
            Route::get('/', fn () => redirect()->route('portal.dashboard'));

            // KYC
            Route::get('/kyc', [KycController::class, 'edit'])->name('kyc.edit');
            Route::post('/kyc', [KycController::class, 'update'])->name('kyc.update');
            Route::get('/kyc/guarantors/print', [KycController::class, 'printGuarantors'])->name('kyc.guarantors.print');

            // Savings Module
            Route::prefix('savings')->name('savings.')->group(function (): void {
                Route::get('/', [SavingsController::class, 'index'])->name('index');
                Route::post('/accounts', [SavingsController::class, 'storeAccount'])->name('accounts.store');
                Route::post('/{account}/deposit', [SavingsController::class, 'deposit'])->name('deposits.store');
                Route::post('/{account}/commitment', [SavingsController::class, 'updateCommitment'])->name('commitment.update');
                Route::get('/{account}/statement', [StatementController::class, 'savingsStatement'])->name('statement');
                Route::get('/{account}', [SavingsController::class, 'show'])->name('show');
            });

            // Membership exit — the only path for a member to withdraw savings.
            Route::prefix('membership')->name('membership.')->group(function (): void {
                Route::get('/exit', [MembershipExitController::class, 'index'])->name('exit.index');
                Route::post('/exit', [MembershipExitController::class, 'store'])->name('exit.store');
                Route::delete('/exit', [MembershipExitController::class, 'destroy'])->name('exit.destroy');
            });

            // Loans Module
            Route::prefix('loans')->name('loans.')->group(function (): void {
                Route::get('/', [LoanController::class, 'index'])->name('index');
                Route::post('/', [LoanController::class, 'store'])->name('store');
                Route::get('/guarantors/search', [LoanController::class, 'searchGuarantors'])
                    ->middleware('throttle:30,1')
                    ->name('guarantors.search');
                Route::get('/{loan}', [LoanController::class, 'show'])->name('show');
                Route::post('/repayments/{repayment}/pay', [LoanController::class, 'pay'])->name('repayments.pay');
                Route::post('/{loan}/payoff', [LoanController::class, 'requestPayoff'])->name('payoff');
                Route::get('/{loan}/statement', [StatementController::class, 'loanStatement'])->name('statement');
            });

            // Marketplace
            Route::prefix('shop')->name('shop.')->group(function (): void {
                Route::get('/', [ShopController::class, 'index'])->name('index');
                Route::get('/cart', [ShopController::class, 'cart'])->name('cart');
                Route::post('/cart', [ShopController::class, 'updateCart'])->name('cart.update');
                Route::delete('/cart/{product}', [ShopController::class, 'removeFromCart'])->name('cart.remove');
                Route::post('/checkout', [ShopController::class, 'checkout'])
                    ->middleware('throttle:10,1')
                    ->name('checkout');
                Route::get('/{product}', [ShopController::class, 'show'])->name('show');
            });

            // Push subscriptions
            Route::post('/push/subscriptions', [PushSubscriptionController::class, 'store'])->name('push.subscriptions.store');
            Route::delete('/push/subscriptions', [PushSubscriptionController::class, 'destroy'])->name('push.subscriptions.destroy');

            // Notification inbox
            Route::get('/notifications', [NotificationController::class, 'index'])->name('notifications.index');
            Route::post('/notifications/read-all', [NotificationController::class, 'markAllRead'])->name('notifications.read-all');
            Route::post('/notifications/{notification}/read', [NotificationController::class, 'markRead'])->name('notifications.read');

            Route::get('/orders', [ShopController::class, 'orders'])->name('orders.index');
            Route::get('/credit', [CreditController::class, 'index'])->name('credit.index');
            Route::get('/credit/statement', [CreditController::class, 'statement'])->name('credit.statement');
            Route::post('/orders/{sale}/returns', [ShopController::class, 'requestReturn'])
                ->middleware('throttle:10,1')
                ->name('orders.returns.store');
            Route::get('/orders/{sale}', [ShopController::class, 'order'])->name('orders.show');
        });
});
