<?php

namespace App\Services;

use App\Accounting\JournalLine;
use InvalidArgumentException;

final class SupplierInvoiceCalculator
{
    private const MAX_KOBO = 9_000_000_000_000_000;

    public function __construct(
        private readonly PurchaseOrderCalculator $purchaseOrders,
    ) {}

    /**
     * @return array{unit_cost: string, tax_rate: string, line_subtotal: string, tax_amount: string, nonrecoverable_tax_amount: string, freight_amount: string, landed_cost: string, total_amount: string, subtotal_kobo: int, tax_kobo: int, nonrecoverable_tax_kobo: int, freight_kobo: int, landed_cost_kobo: int, total_kobo: int}
     */
    public function line(
        string $unitCost,
        int $quantity,
        string $taxRate = '0.0000',
        bool $taxRecoverable = true,
        string $additionalNonrecoverableTax = '0.0000',
        string $freight = '0.0000',
    ): array {
        $base = $this->purchaseOrders->line($unitCost, $quantity, $taxRate);
        $additionalNonrecoverableTaxKobo = $this->purchaseOrders->toKobo($additionalNonrecoverableTax);
        $freightKobo = $this->purchaseOrders->toKobo($freight);

        if ($additionalNonrecoverableTaxKobo < 0 || $freightKobo < 0) {
            throw new InvalidArgumentException('Supplier invoice tax and freight cannot be negative.');
        }

        $taxKobo = $taxRecoverable ? $base['tax_kobo'] : 0;
        $nonrecoverableTaxKobo = ($taxRecoverable ? 0 : $base['tax_kobo']) + $additionalNonrecoverableTaxKobo;
        $landedCostKobo = $base['subtotal_kobo'] + $nonrecoverableTaxKobo + $freightKobo;
        $totalKobo = $landedCostKobo + $taxKobo;

        if ($totalKobo > self::MAX_KOBO) {
            throw new InvalidArgumentException('The supplier invoice line exceeds the supported amount.');
        }

        return [
            'unit_cost' => $base['unit_cost'],
            'tax_rate' => $base['tax_rate'],
            'line_subtotal' => $this->fromKobo($base['subtotal_kobo']),
            'tax_amount' => $this->fromKobo($taxKobo),
            'nonrecoverable_tax_amount' => $this->fromKobo($nonrecoverableTaxKobo),
            'freight_amount' => $this->fromKobo($freightKobo),
            'landed_cost' => $this->fromKobo($landedCostKobo),
            'total_amount' => $this->fromKobo($totalKobo),
            'subtotal_kobo' => $base['subtotal_kobo'],
            'tax_kobo' => $taxKobo,
            'nonrecoverable_tax_kobo' => $nonrecoverableTaxKobo,
            'freight_kobo' => $freightKobo,
            'landed_cost_kobo' => $landedCostKobo,
            'total_kobo' => $totalKobo,
        ];
    }

    /**
     * @param  iterable<array<string, mixed>>  $lines
     * @return array{subtotal: string, tax_total: string, nonrecoverable_tax_amount: string, freight_amount: string, landed_cost_total: string, total: string, subtotal_kobo: int, tax_kobo: int, nonrecoverable_tax_kobo: int, freight_kobo: int, landed_cost_kobo: int, total_kobo: int}
     */
    public function totals(iterable $lines): array
    {
        $subtotalKobo = 0;
        $taxKobo = 0;
        $nonrecoverableTaxKobo = 0;
        $freightKobo = 0;

        foreach ($lines as $line) {
            $subtotalKobo += JournalLine::toKobo((string) $line['line_subtotal']);
            $taxKobo += JournalLine::toKobo((string) $line['tax_amount']);
            $nonrecoverableTaxKobo += JournalLine::toKobo((string) $line['nonrecoverable_tax_amount']);
            $freightKobo += JournalLine::toKobo((string) $line['freight_amount']);
        }

        $landedCostKobo = $subtotalKobo + $nonrecoverableTaxKobo + $freightKobo;
        $totalKobo = $landedCostKobo + $taxKobo;

        if ($totalKobo > self::MAX_KOBO) {
            throw new InvalidArgumentException('The supplier invoice exceeds the supported total.');
        }

        return [
            'subtotal' => $this->fromKobo($subtotalKobo),
            'tax_total' => $this->fromKobo($taxKobo),
            'nonrecoverable_tax_amount' => $this->fromKobo($nonrecoverableTaxKobo),
            'freight_amount' => $this->fromKobo($freightKobo),
            'landed_cost_total' => $this->fromKobo($landedCostKobo),
            'total' => $this->fromKobo($totalKobo),
            'subtotal_kobo' => $subtotalKobo,
            'tax_kobo' => $taxKobo,
            'nonrecoverable_tax_kobo' => $nonrecoverableTaxKobo,
            'freight_kobo' => $freightKobo,
            'landed_cost_kobo' => $landedCostKobo,
            'total_kobo' => $totalKobo,
        ];
    }

    /**
     * @param  list<int>  $weights
     * @return array<int, int>
     */
    public function allocate(int $amount, array $weights): array
    {
        $allocations = array_fill(0, count($weights), 0);

        if ($amount === 0) {
            return $allocations;
        }

        $totalWeight = array_sum($weights);

        if ($totalWeight <= 0) {
            throw new InvalidArgumentException('Invoice allocations require matched lines with a positive value.');
        }

        $remainders = [];
        $allocated = 0;

        foreach ($weights as $index => $weight) {
            [$share, $remainder] = $this->divideProduct($amount, $weight, $totalWeight);
            $allocations[$index] = $share;
            $remainders[$index] = $remainder;
            $allocated += $share;
        }

        $indices = array_keys($weights);
        usort($indices, fn (int $left, int $right): int => ($remainders[$right] <=> $remainders[$left]) ?: ($left <=> $right));
        $remaining = $amount - $allocated;

        foreach (array_slice($indices, 0, $remaining) as $index) {
            $allocations[$index]++;
        }

        return $allocations;
    }

    public function prorate(int $amount, int $part, int $whole): int
    {
        if ($whole <= 0 || $part < 0 || $part > $whole) {
            throw new InvalidArgumentException('Invoice apportionment quantities are invalid.');
        }

        [$share, $remainder] = $this->divideProduct($amount, $part, $whole);

        return $share + ($remainder * 2 >= $whole ? 1 : 0);
    }

    public function withinUnitCostTolerance(string $actual, string $expected, string $tolerancePercent): bool
    {
        $actualScaled = $this->scaled($actual);
        $expectedScaled = $this->scaled($expected);
        $toleranceScaled = $this->scaled($tolerancePercent);
        [$allowedDifference] = $this->divideProduct($expectedScaled, $toleranceScaled, 1_000_000);

        return abs($actualScaled - $expectedScaled) <= $allowedDifference;
    }

    public function toKobo(string $amount): int
    {
        return JournalLine::toKobo($amount);
    }

    public function fromKobo(int $kobo): string
    {
        if ($kobo < 0) {
            return '-'.intdiv(abs($kobo), 100).'.'.str_pad((string) (abs($kobo) % 100), 2, '0', STR_PAD_LEFT).'00';
        }

        return intdiv($kobo, 100).'.'.str_pad((string) ($kobo % 100), 2, '0', STR_PAD_LEFT).'00';
    }

    private function scaled(string $value): int
    {
        $value = trim($value);

        if (! preg_match('/^(\d+)(?:\.(\d{1,4}))?$/D', $value, $matches)) {
            throw new InvalidArgumentException("Amount [$value] is not a valid decimal.");
        }

        $whole = ltrim($matches[1], '0') ?: '0';

        if (strlen($whole) > 14 || (int) $whole > 90_000_000_000_000) {
            throw new InvalidArgumentException('The supplier invoice amount exceeds the supported value.');
        }

        return ((int) $whole * 10_000) + (int) str_pad($matches[2] ?? '', 4, '0', STR_PAD_LEFT);
    }

    /**
     * @return array{0: int, 1: int}
     */
    private function divideProduct(int $amount, int $multiplier, int $divisor): array
    {
        $quotient = 0;
        $remainder = 0;
        $bits = $multiplier > 0 ? strlen(decbin($multiplier)) : 0;

        for ($bit = $bits - 1; $bit >= 0; $bit--) {
            $remainder = ($remainder * 2) + ((($multiplier >> $bit) & 1) === 1 ? $amount : 0);
            $quotient = ($quotient * 2) + intdiv($remainder, $divisor);
            $remainder %= $divisor;
        }

        return [$quotient, $remainder];
    }
}
