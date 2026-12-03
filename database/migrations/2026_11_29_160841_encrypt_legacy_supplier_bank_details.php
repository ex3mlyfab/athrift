<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('suppliers')->whereNotNull('account_details')->orderBy('id')->chunkById(100, function ($suppliers): void {
            foreach ($suppliers as $supplier) {
                $details = $this->decode($supplier->account_details);

                if ($details === []) {
                    continue;
                }

                DB::table('suppliers')->where('id', $supplier->id)->update([
                    'bank_details' => Crypt::encryptString(json_encode($details, JSON_THROW_ON_ERROR)),
                    'bank_details_status' => 'pending',
                    'account_details' => null,
                ]);
            }
        });
    }

    public function down(): void
    {
        DB::table('suppliers')->whereNotNull('bank_details')->orderBy('id')->chunkById(100, function ($suppliers): void {
            foreach ($suppliers as $supplier) {
                $details = $this->decode(Crypt::decryptString($supplier->bank_details));

                DB::table('suppliers')->where('id', $supplier->id)->update([
                    'account_details' => json_encode($details, JSON_THROW_ON_ERROR),
                    'bank_details' => null,
                    'bank_details_status' => 'missing',
                ]);
            }
        });
    }

    /**
     * @return array<string, mixed>
     */
    private function decode(string $value): array
    {
        $decoded = json_decode($value, true, 512, JSON_THROW_ON_ERROR);

        return is_array($decoded) ? $decoded : [];
    }
};
