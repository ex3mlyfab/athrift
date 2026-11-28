<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Commerce\MarketplaceReportService;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class MarketplaceReportController extends Controller
{
    public function __construct(private readonly MarketplaceReportService $reports) {}

    public function index(Request $request): Response
    {
        $filters = $request->validate([
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date'],
        ]);

        $admin = $request->user('admin');

        return Inertia::render('admin/commerce/reports', [
            'report' => $this->reports->overview($filters['from'] ?? null, $filters['to'] ?? null),
            'filters' => $filters,
            'can' => [
                'export' => $admin !== null && Gate::forUser($admin)->allows('reports.export'),
            ],
        ]);
    }

    public function export(Request $request): StreamedResponse
    {
        $filters = $request->validate([
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date'],
        ]);

        $report = $this->reports->overview($filters['from'] ?? null, $filters['to'] ?? null);

        $rows = [
            ['Summary', 'Orders', $report['totals']['orders'], '', '', '', ''],
            ['Summary', 'Units sold', $report['totals']['units'], '', '', '', ''],
            ['Summary', 'Goods revenue', '', $report['totals']['revenue'], $report['totals']['cogs'], $report['totals']['margin'], $report['totals']['margin_rate']],
        ];

        foreach ($report['by_channel'] as $channel) {
            $rows[] = ['Channel', $channel['channel'], '', $channel['revenue'], '', $channel['margin'], ''];
        }

        foreach ($report['by_category'] as $category) {
            $rows[] = ['Category', $category['category'], $category['units'], $category['revenue'], '', $category['margin'], ''];
        }

        foreach ($report['by_product'] as $product) {
            $rows[] = ['Product', $product['product'], $product['units'], $product['revenue'], $product['cogs'], $product['margin'], $product['margin_rate']];
        }

        $filename = 'marketplace-report-'.$report['period']['start'].'-to-'.$report['period']['end'].'.csv';

        return response()->streamDownload(function () use ($rows): void {
            $handle = fopen('php://output', 'w');

            if ($handle === false) {
                return;
            }

            fputcsv($handle, ['Section', 'Item', 'Units', 'Revenue', 'COGS', 'Margin', 'Margin %']);

            foreach ($rows as $row) {
                fputcsv($handle, $row);
            }

            fclose($handle);
        }, $filename, ['Content-Type' => 'text/csv']);
    }
}
