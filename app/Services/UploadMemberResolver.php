<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\User;
use DomainException;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * Maps payroll upload rows to member accounts.
 *
 * Only member accounts may be matched by IPPIS number; a collision with an
 * administrator account fails the row instead of applying money to it. New
 * IPPIS numbers become active members with a random first-login password.
 */
class UploadMemberResolver
{
    public function resolve(string $ippisNo, ?string $name): User
    {
        $ippisNo = trim($ippisNo);

        if ($ippisNo === '') {
            throw new DomainException('The row has no IPPIS number.');
        }

        $member = User::where('ippis_no', $ippisNo)->where('type', 'member')->first();

        if ($member !== null) {
            if (in_array($member->status, ['suspended', 'inactive'], true)) {
                throw new DomainException('The member account is suspended or inactive.');
            }

            return $member;
        }

        if (User::where('ippis_no', $ippisNo)->exists()) {
            throw new DomainException('The IPPIS number belongs to a non-member account.');
        }

        return $this->createMember($ippisNo, (string) $name);
    }

    private function createMember(string $ippisNo, string $name): User
    {
        [$firstName, $middleName, $lastName] = $this->splitName($name);

        return User::create([
            'ippis_no' => $ippisNo,
            'first_name' => $firstName,
            'middle_name' => $middleName,
            'last_name' => $lastName,
            'email' => strtolower($ippisNo).'@athrift.local',
            'password' => Hash::make(Str::password(16)),
            'type' => 'member',
            'status' => 'active',
            'requires_password_change' => true,
        ]);
    }

    /**
     * @return array{0: string, 1: string|null, 2: string}
     */
    private function splitName(string $name): array
    {
        $parts = preg_split('/\s+/', trim($name), -1, PREG_SPLIT_NO_EMPTY) ?: [];

        if (count($parts) < 2) {
            throw new DomainException('The member name must include a first and last name.');
        }

        $firstName = (string) array_shift($parts);
        $lastName = (string) array_pop($parts);
        $middleName = $parts === [] ? null : implode(' ', $parts);

        return [$firstName, $middleName, $lastName];
    }
}
