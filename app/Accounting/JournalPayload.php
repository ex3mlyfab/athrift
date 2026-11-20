<?php

namespace App\Accounting;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;

final class JournalPayload
{
    /**
     * @param  list<JournalLine>  $lines
     */
    public function __construct(
        public readonly CarbonInterface $date,
        public readonly string $memo,
        public readonly array $lines,
        public readonly string $idempotencyKey,
        public readonly ?string $reference = null,
        public readonly ?Model $source = null,
        public readonly ?string $actorId = null,
        public readonly ?string $fiscalPeriodId = null,
    ) {
        if (trim($this->memo) === '') {
            throw new InvalidArgumentException('A journal memo is required.');
        }

        if (trim($this->idempotencyKey) === '') {
            throw new InvalidArgumentException('An idempotency key is required.');
        }

        if (count($this->lines) < 2) {
            throw new InvalidArgumentException('A journal needs at least two lines.');
        }

        foreach ($this->lines as $line) {
            if (! $line instanceof JournalLine) {
                throw new InvalidArgumentException('Journal lines must be JournalLine instances.');
            }
        }
    }
}
