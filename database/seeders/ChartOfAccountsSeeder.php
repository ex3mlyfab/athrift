<?php

namespace Database\Seeders;

use App\Models\Account;
use Illuminate\Database\Seeder;

class ChartOfAccountsSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $accounts = [
            // Assets (1000 - 1999)
            ['code' => '1000', 'name' => 'Cash in Bank', 'type' => 'asset', 'description' => 'Main operational bank account'],
            ['code' => '1100', 'name' => 'Petty Cash', 'type' => 'asset', 'description' => 'Small physical cash on hand'],
            ['code' => '1200', 'name' => 'Accounts Receivable', 'type' => 'asset', 'description' => 'Money owed to the cooperative by members or third parties'],
            ['code' => '1300', 'name' => 'Loans Receivable', 'type' => 'asset', 'description' => 'Outstanding principal of member loans'],
            ['code' => '1400', 'name' => 'Inventory', 'type' => 'asset', 'description' => 'Goods available for sale to members'],
            ['code' => '1150', 'name' => 'Input VAT', 'type' => 'asset', 'description' => 'Recoverable value added tax charged by suppliers'],
            ['code' => '1500', 'name' => 'Supplier Advances', 'type' => 'asset', 'description' => 'Prepayments and unapplied credits held for suppliers'],

            // Liabilities (2000 - 2999)
            ['code' => '2000', 'name' => 'Accounts Payable', 'type' => 'liability', 'description' => 'Money owed by the cooperative to suppliers'],
            ['code' => '2100', 'name' => 'Member Savings Control', 'type' => 'liability', 'description' => 'Total savings held on behalf of members'],
            ['code' => '2200', 'name' => 'Unearned Revenue', 'type' => 'liability', 'description' => 'Revenue received in advance'],
            ['code' => '2300', 'name' => 'Dividends Payable', 'type' => 'liability', 'description' => 'Dividends declared but not yet paid to members'],
            ['code' => '2400', 'name' => 'Members Payable', 'type' => 'liability', 'description' => 'Approved membership exits awaiting bank payout'],
            ['code' => '2500', 'name' => 'Withholding Tax Payable', 'type' => 'liability', 'description' => 'Tax withheld from dividends and owed to the tax authority'],
            ['code' => '2600', 'name' => 'Supplier Withholding Tax Payable', 'type' => 'liability', 'description' => 'Tax withheld from supplier settlements and owed to the tax authority'],

            // Equity (3000 - 3999)
            ['code' => '3000', 'name' => 'Share Capital', 'type' => 'equity', 'description' => 'Mandatory shares purchased by members'],
            ['code' => '3100', 'name' => 'Retained Earnings', 'type' => 'equity', 'description' => 'Cumulative net income retained in the cooperative'],
            ['code' => '3200', 'name' => 'Statutory Reserve', 'type' => 'equity', 'description' => 'Mandatory regulatory reserve fund'],

            // Revenue (4000 - 4999)
            ['code' => '4000', 'name' => 'Loan Interest Income', 'type' => 'revenue', 'description' => 'Interest earned on member loans'],
            ['code' => '4100', 'name' => 'Processing Fees', 'type' => 'revenue', 'description' => 'Fees charged for loan processing or other services'],
            ['code' => '4200', 'name' => 'Fines and Penalties', 'type' => 'revenue', 'description' => 'Income from late payments or defaulted loans'],
            ['code' => '4300', 'name' => 'Sales Revenue', 'type' => 'revenue', 'description' => 'Income from sale of goods and services'],
            ['code' => '4400', 'name' => 'Investment Income', 'type' => 'revenue', 'description' => 'Returns from external investments or fixed deposits'],
            ['code' => '4500', 'name' => 'Inventory Adjustments', 'type' => 'revenue', 'description' => 'Gains from inventory count corrections'],
            ['code' => '4600', 'name' => 'Delivery Income', 'type' => 'revenue', 'description' => 'Courier and delivery fees charged on marketplace orders'],

            // Expenses (5000 - 5999)
            ['code' => '5000', 'name' => 'Administrative Expenses', 'type' => 'expense', 'description' => 'General running costs of the cooperative'],
            ['code' => '5100', 'name' => 'Bank Charges', 'type' => 'expense', 'description' => 'Fees charged by financial institutions'],
            ['code' => '5200', 'name' => 'Interest Expense', 'type' => 'expense', 'description' => 'Interest paid on member savings or external borrowings'],
            ['code' => '5300', 'name' => 'Cost of Goods Sold', 'type' => 'expense', 'description' => 'Direct costs attributable to the production of goods sold'],
            ['code' => '5400', 'name' => 'Provision for Bad Debts', 'type' => 'expense', 'description' => 'Expense recognizing uncollectible loans'],
            ['code' => '5500', 'name' => 'Software & Hosting', 'type' => 'expense', 'description' => 'IT and infrastructure costs'],
            ['code' => '5600', 'name' => 'Inventory Shrinkage', 'type' => 'expense', 'description' => 'Losses from damaged, expired, or missing stock'],
            ['code' => '5700', 'name' => 'Purchase Variance', 'type' => 'expense', 'description' => 'Approved differences between purchase orders, receipts, and supplier invoices'],
        ];

        foreach ($accounts as $account) {
            Account::updateOrCreate(
                ['code' => $account['code']],
                [
                    'name' => $account['name'],
                    'type' => $account['type'],
                    'description' => $account['description'],
                    'normal_balance' => in_array($account['type'], ['liability', 'equity', 'revenue'], true) ? 'credit' : 'debit',
                    'is_postable' => true,
                    'is_active' => true,
                ]
            );
        }
    }
}
