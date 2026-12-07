<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Reporting\DashboardMetrics;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Inertia\Response;

final class DashboardController extends Controller
{
    public function __construct(private readonly DashboardMetrics $metrics) {}

    public function index(): Response
    {
        $admin = Auth::guard('admin')->user();
        $canViewAudit = $admin?->can('audit.view') ?? false;

        return Inertia::render('admin/dashboard', [
            'admin' => [
                'name' => $admin?->name,
                'email' => $admin?->email,
                'roles' => $admin?->roles->pluck('label'),
            ],
            'metrics' => $this->metrics->forAdmin($canViewAudit),
            'canViewAudit' => $canViewAudit,
        ]);
    }
}
