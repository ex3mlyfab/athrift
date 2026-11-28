<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\ActivityLog;
use App\Models\Dividend;
use App\Models\DividendAllocation;
use App\Models\User;
use Athrift\Shared\Domain\Money;
use Carbon\CarbonInterface;
use DomainException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Declares dividends and pays member allocations from the share register.
 */
class DividendService
{
    public function __construct(
        private readonly EquityService $equity,
        private readonly ShareService $shares,
    ) {}

    public function declare(
        string $financialYear,
        CarbonInterface $basisDate,
        float $amount,
        User $admin,
        ?string $notes = null,
    ): Dividend {
        $financialYear = trim($financialYear);

        if (preg_match('/^\d{4}$/', $financialYear) !== 1) {
            throw new DomainException('Enter the financial year as four digits, e.g. 2026.');
        }

        if ($basisDate->isAfter(today())) {
            throw new DomainException('The dividend basis date cannot be in the future.');
        }

        if ($amount <= 0) {
            throw new DomainException('The dividend amount must be greater than zero.');
        }

        $totalKobo = Money::ofNaira($amount)->amountInKobo;
        $holdings = $this->shares->holdingsByMember($basisDate);
        $totalShares = array_sum($holdings);

        if ($totalShares <= 0) {
            throw new DomainException('No member holds shares at the chosen basis date.');
        }

        $allocationKobo = $this->allocate($totalKobo, $holdings);

        return DB::transaction(function () use ($financialYear, $basisDate, $totalKobo, $totalShares, $holdings, $allocationKobo, $admin, $notes): Dividend {
            if (Dividend::where('financial_year', $financialYear)->exists()) {
                throw new DomainException('A dividend has already been declared for '.$financialYear.'.');
            }

            $dividend = Dividend::create([
                'reference' => 'DIV-'.Str::ulid(),
                'financial_year' => $financialYear,
                'basis_date' => $basisDate->toDateString(),
                'total_amount' => Money::ofKobo($totalKobo)->toDecimal(),
                'total_shares' => $totalShares,
                'status' => Dividend::STATUS_DECLARED,
                'declared_by_id' => $admin->id,
                'notes' => $notes,
            ]);

            foreach ($allocationKobo as $userId => $amountKobo) {
                $dividend->allocations()->create([
                    'user_id' => $userId,
                    'shares_held' => $holdings[$userId],
                    'amount' => Money::ofKobo($amountKobo)->toDecimal(),
                    'status' => DividendAllocation::STATUS_PENDING,
                ]);
            }

            $entry = $this->equity->declareDividend($totalKobo / 100, $dividend->reference);

            $dividend->update(['journal_entry_id' => $entry->id]);

            ActivityLog::create([
                'actor_id' => $admin->id,
                'actor_type' => 'admin',
                'action' => 'equity.dividend.declared',
                'subject_type' => Dividend::class,
                'subject_id' => $dividend->id,
                'new_values' => [
                    'financial_year' => $financialYear,
                    'basis_date' => $basisDate->toDateString(),
                    'total_amount' => $dividend->total_amount,
                    'total_shares' => $totalShares,
                    'members' => count($allocationKobo),
                ],
                'occurred_at' => now(),
            ]);

            return $dividend->fresh(['allocations.user', 'declaredBy', 'journalEntry']);
        });
    }

    public function payAllocation(DividendAllocation $allocation, User $admin): DividendAllocation
    {
        return DB::transaction(function () use ($allocation, $admin): DividendAllocation {
            $locked = DividendAllocation::query()
                ->whereKey($allocation->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($locked->status === DividendAllocation::STATUS_PAID) {
                throw new DomainException('This dividend allocation has already been paid.');
            }

            $dividend = Dividend::query()->whereKey($locked->dividend_id)->firstOrFail();

            $entry = $this->equity->payDividendTo(
                $locked->user_id,
                (float) $locked->amount,
                $dividend->reference,
                'dividend.paid:'.$locked->id,
            );

            $locked->update([
                'status' => DividendAllocation::STATUS_PAID,
                'paid_at' => now(),
                'journal_entry_id' => $entry->id,
            ]);

            if (! $dividend->allocations()->where('status', DividendAllocation::STATUS_PENDING)->exists()) {
                $dividend->update(['status' => Dividend::STATUS_COMPLETED]);
            }

            ActivityLog::create([
                'actor_id' => $admin->id,
                'actor_type' => 'admin',
                'action' => 'equity.dividend.paid',
                'subject_type' => DividendAllocation::class,
                'subject_id' => $locked->id,
                'new_values' => [
                    'dividend_id' => $dividend->id,
                    'member_id' => $locked->user_id,
                    'amount' => $locked->amount,
                ],
                'occurred_at' => now(),
            ]);

            return $locked->fresh(['user', 'journalEntry']);
        });
    }

    /**
     * Pay every pending allocation on a dividend.
     */
    public function payPending(Dividend $dividend, User $admin): int
    {
        $ids = $dividend->allocations()
            ->where('status', DividendAllocation::STATUS_PENDING)
            ->orderBy('created_at')
            ->pluck('id');

        $paid = 0;

        foreach ($ids as $id) {
            $allocation = DividendAllocation::query()->whereKey($id)->first();

            if ($allocation === null) {
                continue;
            }

            try {
                $this->payAllocation($allocation, $admin);
                $paid++;
            } catch (DomainException) {
                // Already paid by a concurrent request; the lock check won.
            }
        }

        return $paid;
    }

    /**
     * Split the declared amount across holders in whole kobo using the
     * largest-remainder method, so allocations always sum to the total.
     *
     * @param  array<string, int>  $holdings
     * @return array<string, int>
     */
    private function allocate(int $totalKobo, array $holdings): array
    {
        $totalShares = array_sum($holdings);
        $allocated = [];
        $remainders = [];
        $assigned = 0;

        foreach ($holdings as $userId => $shares) {
            $numerator = $totalKobo * $shares;
            $base = intdiv($numerator, $totalShares);

            $allocated[$userId] = $base;
            $remainders[$userId] = $numerator % $totalShares;
            $assigned += $base;
        }

        $leftover = $totalKobo - $assigned;

        arsort($remainders);

        foreach (array_keys($remainders) as $userId) {
            if ($leftover <= 0) {
                break;
            }

            $allocated[$userId]++;
            $leftover--;
        }

        return array_filter($allocated, fn (int $kobo): bool => $kobo > 0);
    }
}
