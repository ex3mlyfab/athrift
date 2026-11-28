<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\LoanDisbursement;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class LoanDisbursementController extends Controller
{
    private const SORTS = [
        'reference',
        'gross_amount',
        'flat_interest',
        'processing_fee',
        'net_amount',
        'status',
        'prepared_at',
        'completed_at',
    ];

    public function index(Request $request): Response
    {
        $query = $this->filtered($request);
        $query->orderBy($this->sortField($request), $this->sortDirection($request));

        $perPage = min(100, max(1, (int) $request->input('perPage', 20)));

        $admin = $request->user('admin');
        $monthStart = now()->startOfMonth();

        return Inertia::render('admin/loans/disbursements', [
            'disbursements' => $query->paginate($perPage)->withQueryString(),
            'filters' => $request->only(['search', 'status', 'from', 'to', 'sortField', 'sortDirection', 'perPage']),
            'summary' => [
                'prepared_count' => LoanDisbursement::where('status', LoanDisbursement::STATUS_PREPARED)->count(),
                'prepared_value' => (string) LoanDisbursement::where('status', LoanDisbursement::STATUS_PREPARED)->sum('net_amount'),
                'completed_this_month_count' => LoanDisbursement::where('status', LoanDisbursement::STATUS_COMPLETED)
                    ->where('completed_at', '>=', $monthStart)
                    ->count(),
                'lifetime_net_paid' => (string) LoanDisbursement::where('status', LoanDisbursement::STATUS_COMPLETED)->sum('net_amount'),
            ],
            'can' => [
                'export' => $admin !== null && Gate::forUser($admin)->allows('loans.disbursements.export'),
            ],
        ]);
    }

    public function export(Request $request): StreamedResponse
    {
        $request->validate([
            'search' => ['nullable', 'string', 'max:255'],
            'status' => ['nullable', 'in:prepared,completed'],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date'],
        ]);

        $query = $this->filtered($request);
        $query->orderBy($this->sortField($request), $this->sortDirection($request));

        $filename = 'loan-disbursements-'.now()->format('Y-m-d').'.csv';

        return response()->streamDownload(function () use ($query): void {
            $handle = fopen('php://output', 'w');

            if ($handle === false) {
                return;
            }

            fputcsv($handle, [
                'Reference',
                'Loan ID',
                'Member',
                'Email',
                'Bank',
                'Account Name',
                'Account Number',
                'Gross',
                'Flat Interest',
                'Processing Fee',
                'Net Payout',
                'Status',
                'Prepared By',
                'Prepared At',
                'Completed By',
                'Completed At',
            ]);

            $query->lazy(200)->each(function (LoanDisbursement $disbursement) use ($handle): void {
                $member = $disbursement->loan->user;

                fputcsv($handle, [
                    $this->safe($disbursement->reference),
                    $disbursement->loan_id,
                    $this->safe(trim($member->first_name.' '.$member->last_name)),
                    $this->safe($member->email),
                    $this->safe($disbursement->bank_name),
                    $this->safe($disbursement->account_name),
                    $this->safe($disbursement->account_number),
                    $disbursement->gross_amount,
                    $disbursement->flat_interest,
                    $disbursement->processing_fee,
                    $disbursement->net_amount,
                    $disbursement->status,
                    $this->safe($this->actorName($disbursement->preparedBy)),
                    $disbursement->prepared_at?->toDateTimeString(),
                    $this->safe($this->actorName($disbursement->completedBy)),
                    $disbursement->completed_at?->toDateTimeString(),
                ]);
            });

            fclose($handle);
        }, $filename, ['Content-Type' => 'text/csv']);
    }

    public function updateBankDetails(Request $request, LoanDisbursement $disbursement): RedirectResponse
    {
        if ($disbursement->status !== LoanDisbursement::STATUS_PREPARED) {
            return back()->withErrors(['error' => 'Bank details can only be changed before the payout is completed.']);
        }

        $validated = $request->validate([
            'bank_name' => ['required', 'string', 'max:100'],
            'account_name' => ['required', 'string', 'max:120'],
            'account_number' => ['required', 'digits:10'],
        ]);

        $disbursement->update($validated);

        return back()->with('success', 'Bank details updated.');
    }

    /**
     * @return Builder<LoanDisbursement>
     */
    private function filtered(Request $request): Builder
    {
        $query = LoanDisbursement::query()
            ->with([
                'loan.user:id,first_name,last_name,email',
                'preparedBy:id,first_name,last_name',
                'completedBy:id,first_name,last_name',
            ]);

        if ($request->filled('search')) {
            $search = $request->string('search')->toString();

            $query->where(function (Builder $query) use ($search): void {
                $query->where('reference', 'like', "%{$search}%")
                    ->orWhere('account_number', 'like', "%{$search}%")
                    ->orWhere('bank_name', 'like', "%{$search}%")
                    ->orWhereHas('loan', fn (Builder $loan) => $loan->where('id', 'like', "%{$search}%"))
                    ->orWhereHas('loan.user', function (Builder $user) use ($search): void {
                        $user->where('first_name', 'like', "%{$search}%")
                            ->orWhere('last_name', 'like', "%{$search}%")
                            ->orWhere('email', 'like', "%{$search}%");
                    });
            });
        }

        if ($request->filled('status')) {
            $query->where('status', $request->input('status'));
        }

        if ($request->filled('from')) {
            $query->whereDate('prepared_at', '>=', $request->input('from'));
        }

        if ($request->filled('to')) {
            $query->whereDate('prepared_at', '<=', $request->input('to'));
        }

        return $query;
    }

    private function sortField(Request $request): string
    {
        $field = (string) $request->input('sortField', 'prepared_at');

        return in_array($field, self::SORTS, true) ? $field : 'prepared_at';
    }

    /**
     * @return 'asc'|'desc'
     */
    private function sortDirection(Request $request): string
    {
        return $request->input('sortDirection') === 'asc' ? 'asc' : 'desc';
    }

    private function actorName(?User $actor): string
    {
        if ($actor === null) {
            return '';
        }

        return trim($actor->first_name.' '.$actor->last_name);
    }

    /**
     * Prevent CSV formula injection from member-supplied text.
     */
    private function safe(mixed $value): mixed
    {
        if (! is_string($value) || $value === '') {
            return $value;
        }

        return preg_match('/^[=+\-@]/', $value) === 1 ? "'".$value : $value;
    }
}
