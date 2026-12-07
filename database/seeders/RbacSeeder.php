<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\Concerns\ReportsProgress;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

/**
 * RBAC Seeder — seeds the canonical roles, permissions, and the Super Admin account.
 *
 * This seeder is idempotent — it uses firstOrCreate to avoid duplicates.
 * Safe to run multiple times (e.g., after adding new permissions).
 */
final class RbacSeeder extends Seeder
{
    use ReportsProgress;

    /**
     * All platform permissions, grouped by module.
     * Format: 'module.action' => 'Human-readable label'
     *
     * @var array<string, array<string, string>>
     */
    private const PERMISSIONS = [
        'members' => [
            'members.view' => 'View Members',
            'members.create' => 'Create Members',
            'members.edit' => 'Edit Members',
            'members.suspend' => 'Suspend Members',
            'members.delete' => 'Delete Members',
            'members.impersonate' => 'Impersonate Members',
            'members.kyc.verify' => 'Verify Member KYC',
            'members.exit.view' => 'View Membership Exits',
            'members.exit.approve' => 'Approve Membership Exits',
        ],
        'executives' => [
            'executives.view' => 'View Executives',
            'executives.manage' => 'Manage Executives',
        ],
        'equity' => [
            'equity.view' => 'View Equity',
            'equity.shares.manage' => 'Manage Share Transactions',
            'equity.dividends.manage' => 'Manage Dividends',
            'equity.fines.manage' => 'Record Fines',
        ],
        'savings' => [
            'savings.plans.view' => 'View Savings Plans',
            'savings.plans.create' => 'Create Savings Plans',
            'savings.plans.edit' => 'Edit Savings Plans',
            'savings.contributions.view' => 'View Contributions',
            'savings.contributions.record' => 'Record Contributions',
            'savings.contributions.approve' => 'Approve Contributions',
            'savings.contributions.reverse' => 'Reverse Contributions',
            'savings.payouts.view' => 'View Payouts',
            'savings.payouts.process' => 'Process Payouts',
        ],
        'loans' => [
            'loans.view' => 'View Loans',
            'loans.apply' => 'Process Loan Applications',
            'loans.approve' => 'Approve Loans',
            'loans.reject' => 'Reject Loans',
            'loans.disburse' => 'Disburse Loans',
            'loans.disbursements.view' => 'View Loan Disbursements',
            'loans.disbursements.export' => 'Export Loan Disbursements',
            'loans.repayments.record' => 'Record Loan Repayments',
        ],
        'reports' => [
            'reports.view' => 'View Reports',
            'reports.export' => 'Export Reports',
            'reports.financial' => 'Access Financial Reports',
            'reports.procurement.view' => 'View Procurement Reports',
            'reports.procurement.export' => 'Export Procurement Reports',
        ],
        'audit' => [
            'audit.view' => 'View Audit Logs',
            'audit.export' => 'Export Audit Logs',
        ],
        'uploads' => [
            'uploads.tsca.manage' => 'Manage TSCA Uploads',
            'uploads.tscc.manage' => 'Manage TSCC Uploads',
        ],
        'commerce' => [
            'commerce.sales.view' => 'View Sales',
            'commerce.sales.process' => 'Process Sales',
            'commerce.inventory.manage' => 'Manage Inventory',
            'commerce.catalog.manage' => 'Manage Catalog',
            'commerce.orders.view' => 'View Orders',
            'commerce.orders.manage' => 'Manage Orders',
            'commerce.orders.approve' => 'Approve Order Refunds',
            'commerce.returns.manage' => 'Manage Returns',
            'commerce.stock.adjust' => 'Adjust Stock',
            'commerce.grn.view' => 'View Goods Received Notes',
            'commerce.grn.manage' => 'Manage Goods Received Notes',
            'commerce.grn.confirm' => 'Confirm Goods Received Notes',
            'commerce.grn.reverse' => 'Reverse Goods Received Notes',
            'commerce.grn.non-po' => 'Receive Goods Without Purchase Orders',
        ],
        'procurement' => [
            'procurement.orders.view' => 'View Purchase Orders',
            'procurement.orders.manage' => 'Manage Purchase Orders',
            'procurement.orders.approve' => 'Approve Purchase Orders',
            'procurement.orders.cancel' => 'Cancel Purchase Orders',
        ],
        'accounting' => [
            'accounting.dashboard.view' => 'View Accounting Dashboard',
            'accounting.suppliers.view' => 'View Suppliers',
            'accounting.suppliers.manage' => 'Manage Suppliers',
            'accounting.suppliers.banking.view' => 'View Supplier Banking Details',
            'accounting.suppliers.banking.approve' => 'Approve Supplier Banking Details',
            'accounting.accounts.manage' => 'Manage Chart of Accounts',
            'accounting.vouchers.manage' => 'Manage Payment Vouchers',
            'accounting.ledger.view' => 'View General Ledger',
            'accounting.petty-cash.view' => 'View Petty Cash',
            'accounting.petty-cash.manage' => 'Manage Petty Cash',
            'accounting.journals.view' => 'View Journal Entries',
            'accounting.journals.manage' => 'Manage Journal Entries',
            'accounting.bills.view' => 'View Bills',
            'accounting.bills.manage' => 'Manage Bills',
            'accounting.bills.approve' => 'Approve Bills',
            'accounting.supplier-advances.view' => 'View Supplier Advances',
            'accounting.supplier-advances.manage' => 'Manage Supplier Advances',
            'accounting.supplier-advances.approve' => 'Approve Supplier Advances',
            'accounting.supplier-advances.apply' => 'Apply Supplier Advances',
            'accounting.supplier-credits.view' => 'View Supplier Credits',
            'accounting.supplier-credits.manage' => 'Manage Supplier Credits',
            'accounting.supplier-credits.approve' => 'Approve Supplier Credits',
            'accounting.supplier-credits.apply' => 'Apply Supplier Credits',
            'accounting.supplier-payments.view' => 'View Supplier Payments',
            'accounting.supplier-payments.prepare' => 'Prepare Supplier Payments',
            'accounting.supplier-payments.approve' => 'Approve Supplier Payments',
            'accounting.supplier-payments.confirm' => 'Confirm Supplier Payments',
            'accounting.supplier-payments.reverse' => 'Reverse Supplier Payments',
            'accounting.supplier-wht.view' => 'View Supplier Withholding Tax',
            'accounting.supplier-wht.remit' => 'Remit Supplier Withholding Tax',
        ],
        'rbac' => [
            'rbac.roles.manage' => 'Manage Roles',
            'rbac.permissions.view' => 'View Permissions',
        ],
        'settings' => [
            'settings.view' => 'View Settings',
            'settings.edit' => 'Edit Settings',
        ],
        'users' => [
            'users.admins.manage' => 'Manage Admin Accounts',
        ],
    ];

    /**
     * Role definitions.
     *
     * @var array<string, array{label: string, guard: string, is_system: bool, description: string, permissions: list<string>}>
     */
    private const ROLES = [
        'super_admin' => [
            'label' => 'Super Administrator',
            'guard' => 'admin',
            'is_system' => true,
            'description' => 'Full platform access. Cannot be modified.',
            'permissions' => [], // Super admin gets ALL permissions — handled separately.
        ],
        'admin' => [
            'label' => 'Administrator',
            'guard' => 'admin',
            'is_system' => true,
            'description' => 'General administrative access.',
            'permissions' => [
                'members.view', 'members.create', 'members.edit', 'members.suspend', 'members.kyc.verify',
                'members.exit.view', 'members.exit.approve',
                'executives.view', 'executives.manage',
                'equity.view', 'equity.shares.manage', 'equity.dividends.manage', 'equity.fines.manage',
                'savings.plans.view', 'savings.contributions.view', 'savings.contributions.record',
                'savings.contributions.approve', 'savings.payouts.view', 'loans.view', 'loans.apply',
                'loans.disbursements.view', 'loans.disbursements.export',
                'reports.view', 'reports.financial', 'reports.procurement.view', 'audit.view', 'accounting.dashboard.view',
                'accounting.suppliers.view', 'accounting.suppliers.manage', 'accounting.suppliers.banking.view', 'accounting.suppliers.banking.approve',
                'accounting.accounts.manage', 'accounting.vouchers.manage', 'accounting.ledger.view',
                'accounting.petty-cash.view', 'accounting.petty-cash.manage', 'accounting.journals.view',
                'accounting.journals.manage', 'accounting.bills.view', 'accounting.bills.manage', 'accounting.bills.approve',
                'accounting.supplier-advances.view', 'accounting.supplier-advances.approve',
                'accounting.supplier-credits.view', 'accounting.supplier-credits.approve',
                'accounting.supplier-payments.view', 'accounting.supplier-payments.approve', 'accounting.supplier-payments.confirm', 'accounting.supplier-payments.reverse',
                'accounting.supplier-wht.view',
                'commerce.sales.view', 'commerce.sales.process', 'commerce.inventory.manage',
                'commerce.catalog.manage', 'commerce.orders.view', 'commerce.orders.manage',
                'commerce.orders.approve', 'commerce.returns.manage', 'commerce.stock.adjust',
                'commerce.grn.view', 'commerce.grn.manage', 'commerce.grn.confirm', 'commerce.grn.reverse', 'commerce.grn.non-po',
                'procurement.orders.view', 'procurement.orders.manage', 'procurement.orders.approve', 'procurement.orders.cancel',
                'uploads.tsca.manage', 'uploads.tscc.manage',
            ],
        ],
        'loan_officer' => [
            'label' => 'Loan Officer',
            'guard' => 'admin',
            'is_system' => true,
            'description' => 'Manages loan applications and disbursements.',
            'permissions' => [
                'members.view', 'loans.view', 'loans.apply', 'loans.approve',
                'loans.reject', 'loans.disburse', 'loans.repayments.record',
                'loans.disbursements.view', 'loans.disbursements.export',
                'executives.view', 'commerce.orders.view', 'reports.view',
            ],
        ],
        'auditor' => [
            'label' => 'Auditor',
            'guard' => 'admin',
            'is_system' => true,
            'description' => 'Read-only access to all records and audit trails.',
            'permissions' => [
                'members.view', 'savings.plans.view', 'savings.contributions.view',
                'savings.payouts.view', 'loans.view', 'reports.view', 'reports.export',
                'reports.financial', 'reports.procurement.view', 'reports.procurement.export', 'audit.view', 'audit.export', 'accounting.ledger.view',
                'loans.disbursements.view', 'loans.disbursements.export',
                'executives.view', 'equity.view', 'commerce.orders.view', 'members.exit.view',
                'accounting.suppliers.view', 'accounting.bills.view',
                'accounting.supplier-advances.view', 'accounting.supplier-credits.view',
                'accounting.supplier-payments.view', 'accounting.supplier-wht.view',
                'commerce.grn.view', 'procurement.orders.view',
            ],
        ],
        'procurement_officer' => [
            'label' => 'Procurement Officer',
            'guard' => 'admin',
            'is_system' => true,
            'description' => 'Onboards suppliers and prepares purchase orders.',
            'permissions' => [
                'accounting.suppliers.view', 'accounting.suppliers.manage',
                'procurement.orders.view', 'procurement.orders.manage',
                'commerce.grn.view', 'reports.procurement.view',
            ],
        ],
        'storekeeper' => [
            'label' => 'Storekeeper',
            'guard' => 'admin',
            'is_system' => true,
            'description' => 'Receives, records, and confirms goods into inventory.',
            'permissions' => [
                'accounting.suppliers.view', 'procurement.orders.view',
                'commerce.grn.view', 'commerce.grn.manage', 'commerce.grn.confirm',
                'reports.procurement.view',
            ],
        ],
        'accountant' => [
            'label' => 'Accountant',
            'guard' => 'admin',
            'is_system' => true,
            'description' => 'Matches invoices and prepares supplier credits, advances, and payments.',
            'permissions' => [
                'accounting.dashboard.view', 'accounting.ledger.view',
                'accounting.suppliers.view', 'accounting.suppliers.banking.view',
                'accounting.bills.view', 'accounting.bills.manage',
                'accounting.supplier-advances.view', 'accounting.supplier-advances.manage', 'accounting.supplier-advances.apply',
                'accounting.supplier-credits.view', 'accounting.supplier-credits.manage', 'accounting.supplier-credits.apply',
                'accounting.supplier-payments.view', 'accounting.supplier-payments.prepare',
                'accounting.supplier-wht.view', 'procurement.orders.view', 'commerce.grn.view',
                'reports.procurement.view',
            ],
        ],
        'finance_manager' => [
            'label' => 'Finance Manager',
            'guard' => 'admin',
            'is_system' => true,
            'description' => 'Approves procurement documents and controls supplier settlements and tax remittances.',
            'permissions' => [
                'accounting.dashboard.view', 'accounting.ledger.view',
                'accounting.suppliers.view', 'accounting.suppliers.banking.view', 'accounting.suppliers.banking.approve',
                'accounting.bills.view', 'accounting.bills.approve',
                'accounting.supplier-advances.view', 'accounting.supplier-advances.approve', 'accounting.supplier-advances.apply',
                'accounting.supplier-credits.view', 'accounting.supplier-credits.approve', 'accounting.supplier-credits.apply',
                'accounting.supplier-payments.view', 'accounting.supplier-payments.approve', 'accounting.supplier-payments.confirm', 'accounting.supplier-payments.reverse',
                'accounting.supplier-wht.view', 'accounting.supplier-wht.remit',
                'procurement.orders.view', 'procurement.orders.approve', 'procurement.orders.cancel',
                'commerce.grn.view', 'commerce.grn.reverse', 'reports.procurement.view', 'reports.procurement.export',
            ],
        ],
        'member' => [
            'label' => 'Member',
            'guard' => 'portal',
            'is_system' => true,
            'description' => 'Standard cooperative member — self-service portal access.',
            'permissions' => [],
        ],
    ];

    public function run(): void
    {
        // 1. Seed all permissions.
        $permissionMap = collect();

        foreach (self::PERMISSIONS as $module => $permissions) {
            foreach ($permissions as $name => $label) {
                $permission = Permission::firstOrCreate(
                    ['name' => $name],
                    [
                        'module' => $module,
                        'label' => $label,
                        'description' => null,
                    ]
                );
                $permissionMap->put($name, $permission);
            }
        }

        $allPermissionIds = $permissionMap->pluck('id')->all();

        // 2. Seed all roles and sync their permissions.
        foreach (self::ROLES as $roleName => $config) {
            $role = Role::firstOrCreate(
                ['name' => $roleName],
                [
                    'label' => $config['label'],
                    'guard' => $config['guard'],
                    'is_system' => $config['is_system'],
                    'description' => $config['description'],
                ]
            );

            // Super admin gets every permission.
            if ($roleName === 'super_admin') {
                $role->permissions()->sync($allPermissionIds);
            } else {
                $permissionIds = $permissionMap
                    ->only($config['permissions'])
                    ->pluck('id')
                    ->all();

                $role->permissions()->sync($permissionIds);
            }
        }

        // 3. Seed the initial Super Admin user (if no admin exists).
        $email = (string) (config('seed.admin.email') ?? 'admin@athrift.local');
        $password = config('seed.admin.password');

        if ($password === null && app()->environment('production')) {
            $this->consoleCommand()?->warn('No SEED_ADMIN_PASSWORD/SUPER_ADMIN_PASSWORD set; skipping super admin creation.');

            return;
        }

        $password = $password ?? 'Admin@12345!';

        if (! User::where('type', 'admin')->exists()) {
            $superAdmin = User::create([
                'first_name' => 'Super',
                'last_name' => 'Administrator',
                'email' => $email,
                'password' => Hash::make($password),
                'type' => 'admin',
                'status' => 'active',
                'email_verified_at' => now(),
            ]);

            $superAdminRole = Role::where('name', 'super_admin')->first();

            if ($superAdminRole) {
                $superAdmin->roles()->attach($superAdminRole->id, [
                    'assigned_at' => now(),
                    'assigned_by' => null,
                ]);
            }

            $this->consoleCommand()?->info("Super Admin created: {$superAdmin->email}");
            $this->consoleCommand()?->warn('Change the Super Admin password immediately after first login!');
        }
    }
}
