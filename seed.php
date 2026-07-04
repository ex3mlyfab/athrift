<?php

use App\Models\Account;
use App\Models\Permission;
use App\Models\Role;

$account = Account::firstOrCreate(['code' => '1100'], ['name' => 'Petty Cash', 'type' => 'asset', 'is_active' => true]);
$role = Role::where('name', 'super_admin')->first();
$perms = ['accounting.dashboard', 'accounting.journals.view', 'accounting.journals.create', 'accounting.petty-cash.view', 'accounting.bills.view', 'accounting.bills.create'];
foreach ($perms as $p) {
    $perm = Permission::firstOrCreate(['name' => $p], ['label' => ucwords(str_replace(['.', '-'], ' ', $p))]);
    if ($role) {
        $role->permissions()->syncWithoutDetaching([$perm->id]);
    }
}
echo "Done\n";
