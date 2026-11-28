<?php

declare(strict_types=1);

namespace App\Services;

use Illuminate\Validation\ValidationException;

/**
 * Guards spreadsheet uploads against rows that would move money twice.
 */
final class UploadRowGuard
{
    /**
     * Reject a file that lists the same IPPIS number more than once.
     *
     * @param  array<int, array<string, mixed>>  $rows
     *
     * @throws ValidationException
     */
    public static function assertUniqueIppis(array $rows): void
    {
        $positions = [];

        foreach ($rows as $index => $row) {
            $ippis = trim((string) ($row['ippis_no'] ?? ''));

            if ($ippis === '') {
                continue;
            }

            // Row 1 is the header; data row N sits on spreadsheet row N + 1.
            $positions[$ippis][] = $index + 2;
        }

        $duplicates = array_filter(
            $positions,
            fn (array $rowNumbers): bool => count($rowNumbers) > 1,
        );

        if ($duplicates === []) {
            return;
        }

        $details = [];

        foreach ($duplicates as $ippis => $rowNumbers) {
            $details[] = $ippis.' (rows '.implode(', ', $rowNumbers).')';
        }

        throw ValidationException::withMessages([
            'file' => 'Duplicate IPPIS numbers in this file: '.implode('; ', $details).'. Remove the duplicates and upload again.',
        ]);
    }
}
