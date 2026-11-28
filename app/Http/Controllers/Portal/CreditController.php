<?php

declare(strict_types=1);

namespace App\Http\Controllers\Portal;

use App\Http\Controllers\Controller;
use App\Models\MemberReceivable;
use App\Models\Sale;
use App\Models\SalePayment;
use App\Models\SaleReturn;
use App\Models\User;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Inertia\Inertia;
use Inertia\Response;

class CreditController extends Controller
{
    /**
     * Member-facing credit statement: every credit purchase with the part
     * payments received so far and the balance still owed.
     */
    public function index(Request $request): Response
    {
        [$from, $to] = $this->range($request);

        return Inertia::render('portal/credit', [
            ...$this->statementData($request->user(), $from, $to),
            'filters' => ['from' => $from, 'to' => $to],
        ]);
    }

    /**
     * Downloadable PDF version of the same credit statement.
     */
    public function statement(Request $request): HttpResponse
    {
        /** @var User $member */
        $member = $request->user();

        [$from, $to] = $this->range($request);

        $data = $this->statementData($member, $from, $to);

        $pdf = Pdf::loadView('pdf.credit-statement', [
            'member' => $member,
            'orders' => $data['orders'],
            'summary' => $data['summary'],
            'from' => $from,
            'to' => $to,
            'generatedAt' => now(),
        ]);

        $period = ($from !== null || $to !== null)
            ? '_'.($from ?? 'start').'_'.($to ?? 'end')
            : '';

        return $pdf->download('credit_statement_'.$member->id.$period.'.pdf');
    }

    /**
     * The optional sale-date range shared by the page and the PDF.
     *
     * @return array{0: string|null, 1: string|null}
     */
    private function range(Request $request): array
    {
        $rules = [
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d'],
        ];

        if ($request->filled('from')) {
            $rules['to'][] = 'after_or_equal:from';
        }

        $validated = $request->validate($rules);

        return [$validated['from'] ?? null, $validated['to'] ?? null];
    }

    /**
     * Build the statement rows and totals shared by the page and the PDF.
     *
     * @return array{orders: array<int, array<string, mixed>>, summary: array{purchased: float, paid: float, outstanding: float}}
     */
    private function statementData(User $member, ?string $from = null, ?string $to = null): array
    {
        /** @var Collection<int, Sale> $sales */
        $sales = Sale::query()
            ->where('member_id', $member->id)
            ->where('sale_type', 'CREDIT')
            ->when($from !== null, fn ($query) => $query->whereDate('sale_date', '>=', $from))
            ->when($to !== null, fn ($query) => $query->whereDate('sale_date', '<=', $to))
            ->with([
                'payments' => fn ($query) => $query->orderBy('created_at'),
                'returns',
            ])
            ->orderByDesc('sale_date')
            ->orderByDesc('created_at')
            ->get();

        $receivables = MemberReceivable::query()
            ->where('user_id', $member->id)
            ->where('type', MemberReceivable::TYPE_CREDIT_SALE)
            ->get()
            ->keyBy('source_id');

        $orders = $sales->map(function (Sale $sale) use ($receivables): array {
            $paid = (float) $sale->payments
                ->where('status', 'confirmed')
                ->sum('amount');

            $receivable = $receivables->get($sale->id);

            $outstanding = $receivable !== null
                ? (float) ($receivable->outstandingKobo() / 100)
                : max(0.0, round((float) $sale->total_amount - $paid, 2));

            return [
                'id' => $sale->id,
                'order_no' => $sale->order_no,
                'status' => $sale->status,
                'payment_status' => $sale->payment_status,
                'placed_at' => $sale->sale_date->toIso8601String(),
                'total_amount' => (float) $sale->total_amount,
                'paid_amount' => $paid,
                'outstanding' => $outstanding,
                'payments' => $sale->payments
                    ->sortBy(fn (SalePayment $payment): int => $payment->status === 'pending' ? 1 : 0)
                    ->values()
                    ->map(fn (SalePayment $payment): array => [
                        'id' => $payment->id,
                        'method' => $payment->method,
                        'amount' => (float) $payment->amount,
                        'status' => $payment->status,
                        'reference' => $payment->reference,
                        'confirmed_at' => $payment->confirmed_at?->toIso8601String(),
                    ])->all(),
                'returns' => $sale->returns->map(fn (SaleReturn $return): array => [
                    'return_no' => $return->return_no,
                    'status' => $return->status,
                    'refund_amount' => (float) $return->refund_amount,
                    'reason' => $return->reason,
                ])->all(),
            ];
        })->values();

        return [
            'orders' => $orders->all(),
            'summary' => [
                'purchased' => round((float) $sales->sum('total_amount'), 2),
                'paid' => round((float) $orders->sum('paid_amount'), 2),
                'outstanding' => round((float) $orders->sum('outstanding'), 2),
            ],
        ];
    }
}
