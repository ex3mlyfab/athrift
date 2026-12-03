<?php

namespace Database\Seeders;

use App\Models\Account;
use App\Models\AccountMapping;
use Illuminate\Database\Seeder;

class AccountMappingSeeder extends Seeder
{
    /**
     * Map every accounting purpose to its canonical account code.
     */
    public function run(): void
    {
        $mappings = [
            'cash.bank' => '1000',
            'cash.petty' => '1100',
            'receivable.members' => '1200',
            'loan.receivable' => '1300',
            'inventory' => '1400',
            'tax.input_vat' => '1150',
            'advance.suppliers' => '1500',
            'payable.suppliers' => '2000',
            'savings.control' => '2100',
            'revenue.advance' => '2200',
            'dividend.payable' => '2300',
            'payable.members' => '2400',
            'dividend.wht_payable' => '2500',
            'tax.supplier_wht_payable' => '2600',
            'equity.share_capital' => '3000',
            'equity.retained' => '3100',
            'equity.reserve' => '3200',
            'revenue.loan_interest' => '4000',
            'revenue.fees' => '4100',
            'revenue.fines' => '4200',
            'revenue.sales' => '4300',
            'revenue.investment' => '4400',
            'revenue.inventory_adjustment' => '4500',
            'revenue.delivery' => '4600',
            'expense.admin' => '5000',
            'expense.bank_charges' => '5100',
            'expense.interest' => '5200',
            'expense.cogs' => '5300',
            'expense.bad_debt' => '5400',
            'expense.software' => '5500',
            'expense.inventory_shrinkage' => '5600',
            'expense.purchase_variance' => '5700',
        ];

        foreach ($mappings as $purpose => $code) {
            $account = Account::where('code', $code)->firstOrFail();

            AccountMapping::updateOrCreate(
                ['purpose' => $purpose],
                ['account_id' => $account->id]
            );
        }
    }
}
