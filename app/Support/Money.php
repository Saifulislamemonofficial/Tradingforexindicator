<?php

namespace App\Support;

use InvalidArgumentException;

/**
 * Display formatting for monetary values stored in DECIMAL columns.
 *
 * Works on decimal strings (as returned by MySQL DECIMAL columns) without
 * converting through float, so large balances never lose precision when
 * shown to the user. Rounding is half away from zero.
 *
 * This class formats values only. Financial calculations belong in dedicated
 * services operating on decimal strings / integers, never on formatted output.
 */
final class Money
{
    private const SYMBOLS = [
        'USD' => '$', 'USC' => '¢', 'EUR' => '€', 'GBP' => '£', 'JPY' => '¥',
        'AUD' => 'A$', 'CAD' => 'C$', 'CHF' => 'CHF ', 'BDT' => '৳', 'INR' => '₹',
    ];

    public static function format(string|int|float|null $amount, string $currency = 'USD', int $decimals = 2, bool $signed = false): string
    {
        if ($amount === null || $amount === '') {
            return '—';
        }

        [$negative, $integer, $fraction] = self::round(self::normalize($amount), $decimals);

        $grouped = ltrim(strrev(implode(',', str_split(strrev($integer), 3))), ',');
        $number = $decimals > 0 ? $grouped.'.'.$fraction : $grouped;

        $isZero = trim($integer.$fraction, '0') === '';
        $prefix = match (true) {
            $isZero => '',
            $negative => '−',
            $signed => '+',
            default => '',
        };

        $currency = strtoupper($currency);
        $symbol = self::SYMBOLS[$currency] ?? null;

        return $symbol !== null
            ? $prefix.$symbol.$number
            : $prefix.$number.' '.$currency;
    }

    /**
     * -1, 0 or 1 for the sign of a decimal value.
     */
    public static function sign(string|int|float $amount): int
    {
        $value = self::normalize($amount);
        if (trim(str_replace(['-', '.'], '', $value), '0') === '') {
            return 0;
        }

        return str_starts_with($value, '-') ? -1 : 1;
    }

    /**
     * Canonical decimal string, e.g. "-1234.5".
     */
    private static function normalize(string|int|float $amount): string
    {
        if (is_float($amount)) {
            // Floats are accepted for convenience only; DECIMAL strings are preferred.
            $amount = rtrim(rtrim(sprintf('%.10F', $amount), '0'), '.');
        }

        $value = trim((string) $amount);

        if (! preg_match('/^[+-]?(\d+)(\.\d+)?$|^[+-]?\.\d+$/', $value)) {
            throw new InvalidArgumentException("Invalid decimal amount [{$value}].");
        }

        return ltrim($value, '+');
    }

    /**
     * @return array{0: bool, 1: string, 2: string} [negative, integer digits, fraction digits]
     */
    private static function round(string $value, int $decimals): array
    {
        $negative = str_starts_with($value, '-');
        $value = ltrim($value, '-');

        [$integer, $fraction] = array_pad(explode('.', $value, 2), 2, '');
        $integer = ltrim($integer, '0') ?: '0';
        $fraction = str_pad($fraction, $decimals + 1, '0');

        $roundUp = (int) $fraction[$decimals] >= 5;
        $digits = $integer.substr($fraction, 0, $decimals);

        if ($roundUp) {
            $digits = self::incrementDigits($digits);
        }

        $integer = substr($digits, 0, strlen($digits) - $decimals) ?: '0';
        $fraction = $decimals > 0 ? substr($digits, -$decimals) : '';

        return [$negative, ltrim($integer, '0') ?: '0', $fraction];
    }

    private static function incrementDigits(string $digits): string
    {
        $i = strlen($digits) - 1;
        while ($i >= 0) {
            if ($digits[$i] === '9') {
                $digits[$i] = '0';
                $i--;

                continue;
            }
            $digits[$i] = (string) ((int) $digits[$i] + 1);

            return $digits;
        }

        return '1'.$digits;
    }
}
