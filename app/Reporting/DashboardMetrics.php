<?php

declare(strict_types=1);

namespace App\Reporting;

use App\Accounting\Exceptions\UnmappedPurposeException;
use App\Accounting\LedgerService;
use App\Models\ActivityLog;
use App\Models\GoodsReceivedNote;
use App\Models\JournalEntry;
use App\Models\LedgerLine;
use App\Models\Loan;
use App\Models\LoanRepayment;
use App\Models\MemberProfile;
use App\Models\Sale;
use App\Models\User;
use App\Models\UserSavingsAccount;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

/**
 * Single definition of dashboard figures for the admin and member portals.
 *
 * Every number is traceable: balances come from posted ledger lines (or the
 * matching subledger), counts from domain tables. Missing data yields zero.
 */
final class DashboardMetrics
{
    public function __construct(private readonly LedgerService $ledger) {}

    /**
     * @return array<string, mixed>
     */
    public function forAdmin(bool $includeRecentActivity = true): array
    {
        $now = CarbonImmutable::now();

        return [
            'total_members' => User::query()->where('type', 'member')->count(),
            'total_contributions' => $this->format($this->balance('savings.control')),
            'active_loans' => Loan::query()->where('status', 'active')->count(),
            'overdue_repayments' => $this->overdueRepayments(),
            'revenue_over_time' => $this->revenueByMonth(6),
            'total_savings' => $this->balance('savings.control'),
            'loans_outstanding' => $this->balance('loan.receivable'),
            'cash_position' => $this->cashPosition(),
            'income_month' => $this->format($this->revenueBetween($now->startOfMonth(), $now)),
            'income_ytd' => $this->format($this->revenueBetween($now->startOfYear(), $now)),
            'pending_approvals' => [
                'loans' => Loan::query()->where('status', 'pending')->count(),
                'kyc' => MemberProfile::query()->where('kyc_status', 'submitted')->count(),
                'grns' => GoodsReceivedNote::query()->where('status', 'received')->count(),
                'orders' => Sale::query()->where('status', 'pending_payment')->count(),
            ],
            'recent_activity' => $includeRecentActivity ? $this->recentActivity() : [],
        ];
    }

    /**
     * @return array{total_savings: float, active_loans: float, wallet_balance: float}
     */
    public function forMember(User $member): array
    {
        return [
            'total_savings' => (float) UserSavingsAccount::query()
                ->where('user_id', $member->id)
                ->sum('balance'),
            'active_loans' => (float) Loan::query()
                ->where('user_id', $member->id)
                ->where('status', 'active')
                ->sum('balance'),
            'wallet_balance' => 0.0,
        ];
    }

    private function cashPosition(): string
    {
        $cash = (float) $this->balance('cash.bank') + (float) $this->balance('cash.petty');

        return number_format(round($cash, 2), 2, '.', '');
    }

    private function balance(string $purpose): string
    {
        try {
            return $this->ledger->balance($purpose);
        } catch (UnmappedPurposeException) {
            return '0.00';
        }
    }

    private function overdueRepayments(): int
    {
        return LoanRepayment::query()
            ->whereNotIn('status', ['paid', 'waived'])
            ->whereDate('due_date', '<', CarbonImmutable::now()->toDateString())
            ->count();
    }

    private function revenueBetween(CarbonImmutable $start, CarbonImmutable $end): string
    {
        $net = LedgerLine::query()
            ->whereHas('account', fn (Builder $query) => $query->where('type', 'revenue'))
            ->whereHas('journalEntry', fn (Builder $query) => $query
                ->whereIn('status', JournalEntry::LEDGER_STATUSES)
                ->whereDate('transaction_date', '>=', $start->toDateString())
                ->whereDate('transaction_date', '<=', $end->toDateString()))
            ->get()
            ->sum(fn (LedgerLine $line): float => $line->type === 'credit'
                ? (float) $line->amount
                : -(float) $line->amount);

        return number_format(round((float) $net, 2), 2, '.', '');
    }

    /**
     * @return list<array{name: string, revenue: float}>
     */
    private function revenueByMonth(int $months): array
    {
        $current = CarbonImmutable::now()->startOfMonth();

        return array_values(collect(range($months - 1, 0))
            ->map(function (int $offset) use ($current): array {
                $start = $current->subMonths($offset);

                return [
                    'name' => $start->format('M'),
                    'revenue' => (float) $this->revenueBetween($start, $start->endOfMonth()),
                ];
            })
            ->all());
    }

    /**
     * @return list<array{id: string, action: string, actor: string, occurred_at: string|null}>
     */
    private function recentActivity(): array
    {
        return array_values(ActivityLog::query()
            ->orderByDesc('occurred_at')
            ->take(10)
            ->get()
            ->map(fn (ActivityLog $log): array => [
                'id' => $log->id,
                'action' => $log->action,
                'actor' => $log->actor_type,
                'occurred_at' => $log->occurred_at->toIso8601String(),
            ])
            ->all());
    }

    private function format(string $amount): string
    {
        return '₦'.number_format((float) $amount, 2);
    }
}
