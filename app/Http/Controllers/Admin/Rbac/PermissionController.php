<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin\Rbac;

use App\Http\Controllers\Controller;
use App\Models\Permission;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Permission Controller — read-only listing for the RBAC matrix UI.
 * Permissions are seeded, not user-created.
 */
final class PermissionController extends Controller
{
    public function index(): Response
    {
        $permissions = Permission::query()
            ->orderBy('module')
            ->orderBy('label')
            ->get()
            ->groupBy('module');

        return Inertia::render('admin/rbac/permissions', [
            'permissionsByModule' => $permissions,
        ]);
    }
}
