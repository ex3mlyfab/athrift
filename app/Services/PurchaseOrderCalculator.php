<?php

namespace App\Services;

use InvalidArgumentException;

final class PurchaseOrderCalculator
{
    private const MAX_KOBO = 9_000_000_000_000_000;

    /**
     * @return array{unit_cost: string, tax_rate: string, line_subtotal: string, line_tax: string, line_total: string, subtotal_kobo: int, tax_kobo: int, total_kobo: int}
     */
    public function line(string $unitCost, int $quantity, string $taxRate): array
    {
        if ($quantity < 1) {
            throw new InvalidArgumentException('Purchase order quantities must be greater than zero.');
        }

        $costScaled = $this->toScaled($unitCost);
        $rateScaled = $this->toScaled($taxRate);

        if ($rateScaled > 1_000_000) {
            throw new InvalidArgumentException('Purchase order tax rates cannot exceed 100%.');
        }

        if ($costScaled > intdiv(self::MAX_KOBO * 100, $quantity)) {
            throw new InvalidArgumentException('The purchase order line exceeds the supported amount.');
        }

        $subtotalScaled = $costScaled * $quantity;
        $subtotalKobo = intdiv($subtotalScaled + 50, 100);
        $taxKobo = (intdiv($subtotalKobo, 1_000_000) * $rateScaled)
            + intdiv((($subtotalKobo % 1_000_000) * $rateScaled) + 500_000, 1_000_000);

        return [
            'unit_cost' => $this->formatScaled($costScaled),
            'tax_rate' => $this->formatScaled($rateScaled),
            'line_subtotal' => $this->fromKobo($subtotalKobo),
            'line_tax' => $this->fromKobo($taxKobo),
            'line_total' => $this->fromKobo($subtotalKobo + $taxKobo),
            'subtotal_kobo' => $subtotalKobo,
            'tax_kobo' => $taxKobo,
            'total_kobo' => $subtotalKobo + $taxKobo,
        ];
    }

    /**
     * @param  iterable<array<string, mixed>>  $lines
     * @return array{subtotal: string, tax_total: string, total: string, subtotal_kobo: int, tax_kobo: int, total_kobo: int}
     */
    public function totals(iterable $lines): array
    {
        $subtotalKobo = 0;
        $taxKobo = 0;

        foreach ($lines as $line) {
            $subtotalKobo += $this->kobo($line['line_subtotal'] ?? null);
            $taxKobo += $this->kobo($line['line_tax'] ?? null);
        }

        if ($subtotalKobo + $taxKobo > self::MAX_KOBO) {
            throw new InvalidArgumentException('The purchase order exceeds the supported total.');
        }

        return [
            'subtotal' => $this->fromKobo($subtotalKobo),
            'tax_total' => $this->fromKobo($taxKobo),
            'total' => $this->fromKobo($subtotalKobo + $taxKobo),
            'subtotal_kobo' => $subtotalKobo,
            'tax_kobo' => $taxKobo,
            'total_kobo' => $subtotalKobo + $taxKobo,
        ];
    }

    public function toKobo(string $amount): int
    {
        return intdiv($this->toScaled($amount) + 50, 100);
    }

    public function withMarkup(string $unitCost, string $markupPercentage): string
    {
        $costScaled = $this->toScaled($unitCost);
        $markupScaled = $this->toScaled($markupPercentage);

        if ($markupScaled > 10_000_000) {
            throw new InvalidArgumentException('The markup percentage cannot exceed 1000%.');
        }

        $multiplier = 1_000_000 + $markupScaled;
        $whole = intdiv($costScaled, 1_000_000);
        $fraction = $costScaled % 1_000_000;

        return $this->formatScaled(($whole * $multiplier) + intdiv(($fraction * $multiplier) + 500_000, 1_000_000));
    }

    private function kobo(mixed $amount): int
    {
        if (! is_string($amount) && ! is_int($amount)) {
            throw new InvalidArgumentException('A calculated purchase order amount is missing.');
        }

        return $this->toKobo((string) $amount);
    }

    private function toScaled(string $value): int
    {
        $value = trim($value);

        if (! preg_match('/^(\d+)(?:\.(\d{1,4}))?$/D', $value, $matches)) {
            throw new InvalidArgumentException("Amount [$value] is not a valid decimal.");
        }

        $whole = ltrim($matches[1], '0') ?: '0';
        if (strlen($whole) > 14 || (int) $whole > 90_000_000_000_000) {
            throw new InvalidArgumentException('The purchase order amount exceeds the supported value.');
        }

        return ((int) $whole * 10_000) + (int) str_pad($matches[2] ?? '', 4, '0');
    }

    private function formatScaled(int $value): string
    {
        return intdiv($value, 10_000).'.'.str_pad((string) ($value % 10_000), 4, '0', STR_PAD_LEFT);
    }

    private function fromKobo(int $kobo): string
    {
        return intdiv($kobo, 100).'.'.str_pad((string) ($kobo % 100), 2, '0', STR_PAD_LEFT).'00';
    }
}
