<?php

namespace App\Console\Commands;

use App\Accounting\AccountMappingResolver;
use App\Models\LedgerLine;
use App\Models\MemberReceivable;
use App\Services\MemberReceivableService;
use Illuminate\Console\Command;

class BackfillReceivables extends Command
{
    protected $signature = 'athrift:backfill-receivables';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Create or top up opening member-receivable rows to match the receivable control balances';

    /**
     * Charges posted before the receivables register existed left debit
     * balances on `receivable.members` with no register rows behind them.
     */
    public function handle(AccountMappingResolver $mappings, MemberReceivableService $receivables): int
    {
        $accountId = $mappings->resolve('receivable.members')->id;

        /** @var array<string, int> $registered */
        $registered = MemberReceivable::query()
            ->selectRaw('user_id, SUM(amount - settled_amount) as total')
            ->groupBy('user_id')
            ->toBase()
            ->get()
            ->mapWithKeys(fn (object $row): array => [
                (string) $row->user_id => (int) round((float) $row->total * 100),
            ])
            ->all();

        $balances = LedgerLine::query()
            ->posted()
            ->where('account_id', $accountId)
            ->whereNotNull('member_id')
            ->selectRaw("member_id, SUM(CASE WHEN type = 'debit' THEN amount ELSE -amount END) as balance")
            ->groupBy('member_id')
            ->toBase()
            ->get()
            ->mapWithKeys(fn (object $row): array => [
                (string) $row->member_id => (int) round((float) $row->balance * 100),
            ])
            ->all();

        $created = 0;
        $toppedUp = 0;
        $warned = 0;

        foreach (array_unique([...array_keys($balances), ...array_keys($registered)]) as $memberId) {
            $ledgerKobo = $balances[$memberId] ?? 0;
            $registerKobo = $registered[$memberId] ?? 0;
            $gapKobo = $ledgerKobo - $registerKobo;

            if ($gapKobo > 0) {
                $opening = $receivables->topUpOpeningBalance($memberId, $gapKobo);

                if ($opening->wasRecentlyCreated) {
                    $created++;
                } else {
                    $toppedUp++;
                }

                continue;
            }

            if ($gapKobo < 0) {
                $this->warn(sprintf(
                    'Member %s: register outstanding exceeds the control balance by NGN %s; resolve manually.',
                    $memberId,
                    number_format(abs($gapKobo) / 100, 2),
                ));
                $warned++;
            }
        }

        $this->info("Created {$created} opening receivable(s) and topped up {$toppedUp} existing one(s).");
        $this->info("Warned on {$warned} member(s) where the register exceeds the control balance.");

        return $warned > 0 ? self::FAILURE : self::SUCCESS;
    }
}
