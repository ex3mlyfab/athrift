<?php

namespace App\Accounting;

use App\Accounting\Exceptions\NonPostableAccountException;
use App\Accounting\Exceptions\UnmappedPurposeException;
use App\Models\Account;
use App\Models\AccountMapping;

class AccountMappingResolver
{
    /** @var array<string, Account> */
    private array $byPurpose = [];

    /** @var array<string, string> */
    private array $purposeByAccount = [];

    public function resolve(string $purpose): Account
    {
        if (isset($this->byPurpose[$purpose])) {
            return $this->byPurpose[$purpose];
        }

        $mapping = AccountMapping::with('account')->where('purpose', $purpose)->first();

        if ($mapping === null || $mapping->account === null) {
            throw new UnmappedPurposeException("No account is mapped to the purpose [$purpose].");
        }

        $account = $mapping->account;

        if (! $account->is_active) {
            throw new NonPostableAccountException("The account mapped to [$purpose] is inactive.");
        }

        if (! $account->is_postable) {
            throw new NonPostableAccountException("The account mapped to [$purpose] is a control account and cannot be posted to.");
        }

        $this->byPurpose[$purpose] = $account;

        return $account;
    }

    public function purposeForAccount(string $accountId): string
    {
        if (isset($this->purposeByAccount[$accountId])) {
            return $this->purposeByAccount[$accountId];
        }

        $purpose = AccountMapping::where('account_id', $accountId)->value('purpose');

        if ($purpose === null) {
            throw new UnmappedPurposeException("The account [$accountId] has no mapping purpose.");
        }

        return $this->purposeByAccount[$accountId] = $purpose;
    }
}
