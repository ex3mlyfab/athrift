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
        ],
        'accounting' => [
            'accounting.dashboard.view' => 'View Accounting Dashboard',
            'accounting.suppliers.manage' => 'Manage Suppliers',
            'accounting.accounts.manage' => 'Manage Chart of Accounts',
            'accounting.vouchers.manage' => 'Manage Payment Vouchers',
            'accounting.ledger.view' => 'View General Ledger',
            'accounting.petty-cash.view' => 'View Petty Cash',
            'accounting.petty-cash.manage' => 'Manage Petty Cash',
            'accounting.journals.view' => 'View Journal Entries',
            'accounting.journals.manage' => 'Manage Journal Entries',
            'accounting.bills.view' => 'View Bills',
            'accounting.bills.manage' => 'Manage Bills',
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
                'members.view', 'members.create', 'members.edit', 'members.kyc.verify',
                'members.exit.view', 'members.exit.approve',
                'executives.view', 'executives.manage',
                'equity.view', 'equity.shares.manage', 'equity.dividends.manage', 'equity.fines.manage',
                'savings.plans.view', 'savings.contributions.view', 'savings.contributions.record',
                'savings.contributions.approve', 'savings.payouts.view', 'loans.view', 'loans.apply',
                'loans.disbursements.view', 'loans.disbursements.export',
                'reports.view', 'reports.financial', 'audit.view', 'accounting.dashboard.view', 'accounting.suppliers.manage',
                'accounting.accounts.manage', 'accounting.vouchers.manage', 'accounting.ledger.view',
                'accounting.petty-cash.view', 'accounting.petty-cash.manage', 'accounting.journals.view',
                'accounting.journals.manage', 'accounting.bills.view', 'accounting.bills.manage',
                'commerce.sales.view', 'commerce.sales.process', 'commerce.inventory.manage',
                'commerce.catalog.manage', 'commerce.orders.view', 'commerce.orders.manage',
                'commerce.orders.approve', 'commerce.returns.manage', 'commerce.stock.adjust', 'uploads.tsca.manage', 'uploads.tscc.manage',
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
                'reports.financial', 'audit.view', 'audit.export', 'accounting.ledger.view',
                'loans.disbursements.view', 'loans.disbursements.export',
                'executives.view', 'equity.view', 'commerce.orders.view', 'members.exit.view',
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
