<?php

namespace App\Services;

use App\Models\Account;
use App\Models\GoodsReceivedNote;
use App\Models\JournalEntry;
use App\Models\LedgerLine;
use App\Models\PaymentVoucher;
use App\Models\Sale;
use Illuminate\Support\Str;

class AccountingService
{
    /**
     * Get or create a default account by its code and type.
     */
    protected function getOrCreateAccount(string $code, string $name, string $type): Account
    {
        return Account::firstOrCreate(
            ['code' => $code],
            [
                'name' => $name,
                'type' => $type,
                'is_active' => true,
            ]
        );
    }

    /**
     * Record the financial impact of a Goods Received Note.
     * Debit Inventory Asset, Credit Accounts Payable.
     */
    public function recordGRN(GoodsReceivedNote $grn): void
    {
        $totalAmount = $grn->items->sum(function ($item) {
            return $item->quantity * $item->unit_cost;
        });

        if ($totalAmount <= 0) {
            return;
        }

        $inventoryAccount = $this->getOrCreateAccount('1200', 'Inventory Asset', 'asset');
        $accountsPayable = $this->getOrCreateAccount('2100', 'Accounts Payable', 'liability');

        $journalEntry = JournalEntry::create([
            'reference' => 'GRN-'.$grn->grn_number,
            'description' => 'Goods received from supplier: '.$grn->supplier->name,
            'transaction_date' => now(),
            'status' => 'posted',
            'created_by' => $grn->confirmed_by_id,
            'posted_at' => now(),
        ]);

        // Debit Inventory
        LedgerLine::create([
            'journal_entry_id' => $journalEntry->id,
            'account_id' => $inventoryAccount->id,
            'type' => 'debit',
            'amount' => $totalAmount,
            'currency' => 'NGN', // Assuming NGN, could be dynamically fetched from settings
            'reference_type' => GoodsReceivedNote::class,
            'reference_id' => $grn->id,
            'balance_after' => 0, // In a real system, you'd calculate this based on previous balance
            'recorded_at' => now(),
        ]);

        // Credit Accounts Payable
        LedgerLine::create([
            'journal_entry_id' => $journalEntry->id,
            'account_id' => $accountsPayable->id,
            'type' => 'credit',
            'amount' => $totalAmount,
            'currency' => 'NGN',
            'reference_type' => GoodsReceivedNote::class,
            'reference_id' => $grn->id,
            'balance_after' => 0,
            'recorded_at' => now(),
        ]);
    }

    /**
     * Record the financial impact of a Sale.
     * Debit Cash/Receivables, Credit Sales Revenue.
     * Debit COGS, Credit Inventory.
     */
    public function recordSale(Sale $sale, float $totalCogs): void
    {
        if ($sale->total_amount <= 0 && $totalCogs <= 0) {
            return;
        }

        $cashAccount = $this->getOrCreateAccount('1000', 'Cash and Bank', 'asset');
        $salesRevenueAccount = $this->getOrCreateAccount('4000', 'Sales Revenue', 'revenue');
        $cogsAccount = $this->getOrCreateAccount('5000', 'Cost of Goods Sold', 'expense');
        $inventoryAccount = $this->getOrCreateAccount('1200', 'Inventory Asset', 'asset');

        $journalEntry = JournalEntry::create([
            'reference' => 'SALE-'.Str::upper(Str::random(6)),
            'description' => 'Sale to member ID: '.$sale->member_id,
            'transaction_date' => now(),
            'status' => 'posted',
            'created_by' => auth()->id() ?? User::first()->id, // Ideally passed in or handled by auth
            'posted_at' => now(),
        ]);

        if ($sale->total_amount > 0) {
            // Debit Cash
            LedgerLine::create([
                'journal_entry_id' => $journalEntry->id,
                'account_id' => $cashAccount->id,
                'type' => 'debit',
                'amount' => $sale->total_amount,
                'currency' => 'NGN',
                'reference_type' => Sale::class,
                'reference_id' => $sale->id,
                'balance_after' => 0,
                'recorded_at' => now(),
            ]);

            // Credit Sales Revenue
            LedgerLine::create([
                'journal_entry_id' => $journalEntry->id,
                'account_id' => $salesRevenueAccount->id,
                'type' => 'credit',
                'amount' => $sale->total_amount,
                'currency' => 'NGN',
                'reference_type' => Sale::class,
                'reference_id' => $sale->id,
                'balance_after' => 0,
                'recorded_at' => now(),
            ]);
        }

        if ($totalCogs > 0) {
            // Debit COGS
            LedgerLine::create([
                'journal_entry_id' => $journalEntry->id,
                'account_id' => $cogsAccount->id,
                'type' => 'debit',
                'amount' => $totalCogs,
                'currency' => 'NGN',
                'reference_type' => Sale::class,
                'reference_id' => $sale->id,
                'balance_after' => 0,
                'recorded_at' => now(),
            ]);

            // Credit Inventory
            LedgerLine::create([
                'journal_entry_id' => $journalEntry->id,
                'account_id' => $inventoryAccount->id,
                'type' => 'credit',
                'amount' => $totalCogs,
                'currency' => 'NGN',
                'reference_type' => Sale::class,
                'reference_id' => $sale->id,
                'balance_after' => 0,
                'recorded_at' => now(),
            ]);
        }
    }

    /**
     * Record the financial impact of a Payment Voucher.
     * Debit Accounts Payable, Credit Asset (Bank/Cash).
     */
    public function recordPaymentVoucher(PaymentVoucher $voucher): void
    {
        if ($voucher->amount <= 0) {
            return;
        }

        $accountsPayable = $this->getOrCreateAccount('2100', 'Accounts Payable', 'liability');
        // The asset account is selected on the voucher
        $assetAccount = $voucher->account;

        $journalEntry = JournalEntry::create([
            'reference' => 'PAY-'.$voucher->voucher_number,
            'description' => 'Payment Voucher to supplier: '.($voucher->supplier->name ?? 'Unknown'),
            'transaction_date' => $voucher->paid_at ?? now(),
            'status' => 'posted',
            'created_by' => auth()->id() ?? (\App\Models\User::first()->id ?? null),
            'posted_at' => now(),
        ]);

        // Debit Accounts Payable (decreasing liability)
        LedgerLine::create([
            'journal_entry_id' => $journalEntry->id,
            'account_id' => $accountsPayable->id,
            'type' => 'debit',
            'amount' => $voucher->amount,
            'currency' => $voucher->currency ?? 'NGN',
            'reference_type' => PaymentVoucher::class,
            'reference_id' => $voucher->id,
            'balance_after' => 0,
            'recorded_at' => now(),
        ]);

        // Credit Asset Account (decreasing asset)
        LedgerLine::create([
            'journal_entry_id' => $journalEntry->id,
            'account_id' => $assetAccount->id,
            'type' => 'credit',
            'amount' => $voucher->amount,
            'currency' => $voucher->currency ?? 'NGN',
            'reference_type' => PaymentVoucher::class,
            'reference_id' => $voucher->id,
            'balance_after' => 0,
            'recorded_at' => now(),
        ]);
    }
}
