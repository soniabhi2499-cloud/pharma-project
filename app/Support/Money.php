<?php

namespace App\Support;

/**
 * Exact decimal arithmetic for amounts (bcmath on strings, never floats).
 * Rounding policy: every stored amount is rounded half-up to 2 decimals, per line;
 * order totals are plain sums of the rounded line amounts.
 */
final class Money
{
    private const WORK_SCALE = 8;

    /** Rounds half away from zero to $scale decimals. */
    public static function round(string $value, int $scale = 2): string
    {
        $offset = '0.'.str_repeat('0', $scale).'5';
        $value = bcadd($value, '0', self::WORK_SCALE);

        return str_starts_with($value, '-')
            ? bcsub($value, $offset, $scale)
            : bcadd($value, $offset, $scale);
    }

    public static function mul(string $a, string $b): string
    {
        return bcmul($a, $b, self::WORK_SCALE);
    }

    public static function add(string ...$values): string
    {
        $sum = '0';
        foreach ($values as $value) {
            $sum = bcadd($sum, $value, 2);
        }

        return $sum;
    }

    public static function sub(string $a, string $b): string
    {
        return bcsub($a, $b, 2);
    }

    /** value × numerator ÷ denominator, rounded. */
    public static function proportion(string $value, int $numerator, int $denominator): string
    {
        if ($denominator === 0) {
            return '0.00';
        }

        return self::round(bcdiv(bcmul($value, (string) $numerator, self::WORK_SCALE), (string) $denominator, self::WORK_SCALE));
    }

    /**
     * Amounts for one order line.
     *
     * @return array{gross_amount: string, discount_amount: string, taxable_amount: string, tax_amount: string, line_total: string}
     */
    public static function line(int $qty, string $rate, string $discountPercent, string $gstRate): array
    {
        $gross = self::round(self::mul((string) $qty, $rate));
        $discount = self::round(bcdiv(self::mul($gross, $discountPercent), '100', self::WORK_SCALE));
        $taxable = self::sub($gross, $discount);
        $tax = self::round(bcdiv(self::mul($taxable, $gstRate), '100', self::WORK_SCALE));

        return [
            'gross_amount' => $gross,
            'discount_amount' => $discount,
            'taxable_amount' => $taxable,
            'tax_amount' => $tax,
            'line_total' => self::add($taxable, $tax),
        ];
    }

    /** "₹1,23,456.78" with Indian digit grouping. */
    public static function inr(string|float|int|null $value): string
    {
        $value = self::round((string) ($value ?? 0));
        $negative = str_starts_with($value, '-');
        [$whole, $fraction] = explode('.', ltrim($value, '-'));

        $lastThree = substr($whole, -3);
        $rest = substr($whole, 0, -3);
        if ($rest !== '' && $rest !== false) {
            $rest = preg_replace('/\B(?=(\d{2})+(?!\d))/', ',', $rest);
            $whole = $rest.','.$lastThree;
        }

        return ($negative ? '-' : '').'₹'.$whole.'.'.$fraction;
    }
}
