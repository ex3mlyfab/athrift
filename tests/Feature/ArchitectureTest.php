<?php

use Illuminate\Support\Facades\File;

it('has a single writer for journal entries and ledger lines', function () {
    $offenders = [];

    foreach (File::allFiles(app_path()) as $file) {
        if ($file->getExtension() !== 'php') {
            continue;
        }

        $contents = $file->getContents();

        $writes = str_contains($contents, 'JournalEntry::create(')
            || str_contains($contents, 'LedgerLine::create(')
            || str_contains($contents, 'new JournalEntry(')
            || str_contains($contents, 'new LedgerLine(');

        if ($writes && $file->getFilename() !== 'LedgerService.php') {
            $offenders[] = $file->getRelativePathname();
        }
    }

    expect($offenders)->toBeEmpty();
});

it('does not hardcode ledger account codes in application code', function () {
    $codes = [
        '1000', '1100', '1200', '1300', '1400',
        '2000', '2100', '2200', '2300',
        '3000', '3100', '3200',
        '4000', '4100', '4200', '4300', '4400', '4500',
        '5000', '5100', '5200', '5300', '5400', '5500', '5600',
    ];

    $offenders = [];

    foreach (File::allFiles(app_path()) as $file) {
        if ($file->getExtension() !== 'php') {
            continue;
        }

        foreach ($codes as $code) {
            if (preg_match("/['\"]{$code}['\"]/", $file->getContents()) === 1) {
                $offenders[] = $file->getRelativePathname().':'.$code;
            }
        }
    }

    expect($offenders)->toBeEmpty();
});
