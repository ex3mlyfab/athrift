<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Executive;
use App\Models\User;
use DomainException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Maintains the executive registry: one active post per member at a time.
 */
class ExecutiveService
{
    /**
     * @param  array{post: string, term_start_date: string, term_end_date?: string|null, notes?: string|null}  $data
     */
    public function create(User $member, array $data): Executive
    {
        return DB::transaction(function () use ($member, $data): Executive {
            $locked = User::query()->whereKey($member->id)->lockForUpdate()->firstOrFail();

            if ($locked->type !== 'member') {
                throw new DomainException('Executive posts can only be assigned to members.');
            }

            $this->assertNoOtherActivePost($locked->id);

            $termEnd = $data['term_end_date'] ?? null;
            $status = $this->statusForTermEnd($termEnd, Executive::STATUS_ACTIVE);

            return Executive::create([
                'user_id' => $locked->id,
                'post' => $data['post'],
                'term_start_date' => $data['term_start_date'],
                'term_end_date' => $termEnd,
                'status' => $status,
                'notes' => $data['notes'] ?? null,
            ]);
        });
    }

    /**
     * @param  array{post: string, term_start_date: string, term_end_date?: string|null, notes?: string|null}  $data
     */
    public function update(Executive $executive, array $data): Executive
    {
        return DB::transaction(function () use ($executive, $data): Executive {
            User::query()->whereKey($executive->user_id)->lockForUpdate()->first();
            $executive->refresh();

            $termEnd = $data['term_end_date'] ?? null;
            $status = $this->statusForTermEnd($termEnd, $executive->status);

            if ($executive->status === Executive::STATUS_ACTIVE
                && $status === Executive::STATUS_ACTIVE) {
                $this->assertNoOtherActivePost($executive->user_id, $executive->id);
            }

            $executive->update([
                'post' => $data['post'],
                'term_start_date' => $data['term_start_date'],
                'term_end_date' => $termEnd,
                'status' => $status,
                'notes' => $data['notes'] ?? null,
            ]);

            return $executive;
        });
    }

    /**
     * End a term now. Historical dates are never moved backwards.
     */
    public function endTerm(Executive $executive): Executive
    {
        if ($executive->status === Executive::STATUS_FINISHED) {
            return $executive;
        }

        $today = today();
        $termEnd = $executive->term_end_date;

        $executive->update([
            'term_end_date' => $termEnd === null || $termEnd->gt($today)
                ? $today->toDateString()
                : $termEnd->toDateString(),
            'status' => Executive::STATUS_FINISHED,
        ]);

        return $executive;
    }

    /**
     * Finish terms whose end date has passed.
     */
    public function syncExpired(): int
    {
        return Executive::query()
            ->where('status', Executive::STATUS_ACTIVE)
            ->whereNotNull('term_end_date')
            ->whereDate('term_end_date', '<', today())
            ->update(['status' => Executive::STATUS_FINISHED]);
    }

    private function statusForTermEnd(?string $termEnd, string $fallback): string
    {
        if ($termEnd !== null && Carbon::parse($termEnd)->lt(today())) {
            return Executive::STATUS_FINISHED;
        }

        return $fallback;
    }

    private function assertNoOtherActivePost(string $userId, ?string $exceptId = null): void
    {
        $exists = Executive::query()
            ->where('user_id', $userId)
            ->where('status', Executive::STATUS_ACTIVE)
            ->when($exceptId !== null, fn ($query) => $query->whereKeyNot($exceptId))
            ->exists();

        if ($exists) {
            throw new DomainException('This member already holds an active executive post. End the current term first.');
        }
    }
}
