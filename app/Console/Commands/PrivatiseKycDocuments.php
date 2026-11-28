<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\MemberProfile;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

/**
 * One-time migration: move KYC documents from the public disk to the private
 * `kyc` disk and remove the publicly reachable copies.
 */
#[Signature('athrift:kyc:privatise {--dry-run : Report the files without moving them}')]
#[Description('Move KYC identity documents off the public disk onto the private kyc disk')]
class PrivatiseKycDocuments extends Command
{
    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $dryRun = (bool) $this->option('dry-run');
        $moved = 0;
        $alreadyPrivate = 0;
        $missing = 0;
        $failed = 0;

        MemberProfile::withTrashed()
            ->where(function ($query): void {
                $query->whereNotNull('identification_document_path')
                    ->orWhereNotNull('guarantors_document_path');
            })
            ->chunkById(100, function ($profiles) use (
                $dryRun,
                &$moved,
                &$alreadyPrivate,
                &$missing,
                &$failed,
            ): void {
                foreach ($profiles as $profile) {
                    foreach (['identification_document_path', 'guarantors_document_path'] as $column) {
                        $path = $profile->{$column};

                        if (! $path) {
                            continue;
                        }

                        if (! Storage::disk('public')->exists($path)) {
                            Storage::disk('kyc')->exists($path) ? $alreadyPrivate++ : $missing++;

                            continue;
                        }

                        if ($dryRun) {
                            $this->line("would move: {$path}");

                            continue;
                        }

                        $stream = Storage::disk('public')->readStream($path);

                        if (! is_resource($stream)) {
                            $failed++;
                            $this->error("failed to move: {$path}");

                            continue;
                        }

                        $written = Storage::disk('kyc')->writeStream($path, $stream);
                        fclose($stream);

                        if (! $written) {
                            $failed++;
                            $this->error("failed to move: {$path}");

                            continue;
                        }

                        Storage::disk('public')->delete($path);
                        $moved++;
                    }
                }
            });

        $this->info(sprintf(
            '%s%d moved, %d already private, %d missing, %d failed.',
            $dryRun ? '[dry run] ' : '',
            $moved,
            $alreadyPrivate,
            $missing,
            $failed,
        ));

        return $failed === 0 ? self::SUCCESS : self::FAILURE;
    }
}
