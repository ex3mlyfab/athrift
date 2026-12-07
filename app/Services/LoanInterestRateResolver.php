<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\CooperativeSetting;
use App\Models\LoanProduct;
use App\Models\User;

/**
 * Resolves the one-time flat interest rate for a new loan.
 *
 * Order: current executive rate, then member rate, then the product's own rate.
 */
class LoanInterestRateResolver
{
    public const CATEGORY_EXECUTIVE = 'executive';

    public const CATEGORY_MEMBER = 'member';

    public const CATEGORY_PRODUCT = 'product';

    private const MEMBER_RATE_KEY = 'loans.member_interest_rate';

    private const EXECUTIVE_RATE_KEY = 'loans.executive_interest_rate';

    /**
     * @return array{rate: string, category: string}
     */
    public function resolve(User $member, LoanProduct $product): array
    {
        $executiveRate = $this->setting(self::EXECUTIVE_RATE_KEY);

        if ($executiveRate !== null && $member->isCurrentExecutive()) {
            return ['rate' => $executiveRate, 'category' => self::CATEGORY_EXECUTIVE];
        }

        $memberRate = $this->setting(self::MEMBER_RATE_KEY);

        if ($memberRate !== null) {
            return ['rate' => $memberRate, 'category' => self::CATEGORY_MEMBER];
        }

        return ['rate' => (string) $product->interest_rate, 'category' => self::CATEGORY_PRODUCT];
    }

    private function setting(string $key): ?string
    {
        $value = CooperativeSetting::query()->find($key)?->value;

        if ($value === null || $value === '') {
            return null;
        }

        return is_string($value) ? $value : (string) $value;
    }
}
