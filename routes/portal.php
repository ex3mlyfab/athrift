<?php

declare(strict_types=1);

use App\Http\Controllers\Portal\Auth\LoginController;
use App\Http\Controllers\Portal\Auth\LogoutController;
use App\Http\Controllers\Portal\DashboardController;
use App\Http\Controllers\Portal\KycController;
use App\Http\Controllers\Portal\LoanController;
use App\Http\Controllers\Portal\SavingsController;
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
        Route::post('/login', [LoginController::class, 'store'])->name('login.attempt');
    });

    // Account pending activation (accessible while logged in but not active)
    Route::middleware('auth')->get('/pending', function () {
        return inertia('portal/pending-activation');
    })->name('pending');

    Route::middleware('auth')->group(function (): void {
        Route::get('/force-password-change', [App\Http\Controllers\Portal\Auth\ForcePasswordChangeController::class, 'create'])->name('password.change');
        Route::post('/force-password-change', [App\Http\Controllers\Portal\Auth\ForcePasswordChangeController::class, 'store'])->name('password.change.store');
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

            // Savings Module
            Route::prefix('savings')->name('savings.')->group(function (): void {
                Route::get('/', [App\Http\Controllers\Portal\SavingsController::class, 'index'])->name('index');
                Route::post('/accounts', [App\Http\Controllers\Portal\SavingsController::class, 'storeAccount'])->name('accounts.store');
                Route::post('/{account}/deposit', [App\Http\Controllers\Portal\SavingsController::class, 'deposit'])->name('deposits.store');
                Route::post('/{account}/withdraw', [App\Http\Controllers\Portal\SavingsController::class, 'withdraw'])->name('withdraw');
                Route::get('/{account}/statement', [\App\Http\Controllers\Portal\StatementController::class, 'savingsStatement'])->name('statement');
            });

            // Loans Module
            Route::prefix('loans')->name('loans.')->group(function (): void {
                Route::get('/', [LoanController::class, 'index'])->name('index');
                Route::post('/', [LoanController::class, 'store'])->name('store');
                Route::get('/{loan}', [LoanController::class, 'show'])->name('show');
                Route::post('/repayments/{repayment}/pay', [LoanController::class, 'pay'])->name('repayments.pay');
                Route::get('/{loan}/statement', [StatementController::class, 'loanStatement'])->name('statement');
            });
        });
});
