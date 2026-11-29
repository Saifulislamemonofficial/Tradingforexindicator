<?php

namespace App\Support;

use InvalidArgumentException;

/**
 * Fixed-scale decimal arithmetic on strings, without floats or bcmath.
 *
 * Values are converted to integer minor units (e.g. cents at scale 2) so sums
 * are exact. A 64-bit int holds 18 significant digits, far more than
 * any realistic account value at scale 2 (overflow throws).
 * Rounding (when input has more decimals than the scale) is half away from zero.
 */
final class Decimal
{
    public static function add(string|int|null ...$values): string
    {
        return self::sum($values, 2);
    }

    /**
     * @param  iterable<string|int|null>  $values
     */
    public static function sum(iterable $values, int $scale = 2): string
    {
        $total = 0;
        foreach ($values as $value) {
            $total = self::checkedAdd($total, self::toMinor($value ?? '0', $scale));
        }

        return self::fromMinor($total, $scale);
    }

    public static function sub(string|int $a, string|int $b, int $scale = 2): string
    {
        return self::fromMinor(self::checkedAdd(self::toMinor($a, $scale), -self::toMinor($b, $scale)), $scale);
    }

    /**
     * -1, 0 or 1.
     */
    public static function compare(string|int $a, string|int $b, int $scale = 2): int
    {
        return self::toMinor($a, $scale) <=> self::toMinor($b, $scale);
    }

    public static function toMinor(string|int $value, int $scale = 2): int
    {
        $value = trim((string) $value);
        if (! preg_match('/^([+-])?(\d*)(?:\.(\d*))?$/', $value, $m) || ($m[2] === '' && ($m[3] ?? '') === '')) {
            throw new InvalidArgumentException("Invalid decimal value [{$value}].");
        }

        $negative = ($m[1] ?? '') === '-';
        $integer = ltrim($m[2], '0') ?: '0';
        $fraction = str_pad($m[3] ?? '', $scale + 1, '0');

        $digits = $integer.substr($fraction, 0, $scale);
        if (strlen(ltrim($digits, '0')) > 18) {
            throw new InvalidArgumentException("Decimal value [{$value}] is out of range.");
        }

        $minor = (int) $digits;
        if ((int) $fraction[$scale] >= 5) {
            $minor++;
        }

        return $negative ? -$minor : $minor;
    }

    public static function fromMinor(int $minor, int $scale = 2): string
    {
        $negative = $minor < 0;
        $digits = str_pad((string) abs($minor), $scale + 1, '0', STR_PAD_LEFT);
        $integer = substr($digits, 0, strlen($digits) - $scale);
        $fraction = $scale > 0 ? '.'.substr($digits, -$scale) : '';

        return ($negative ? '-' : '').$integer.$fraction;
    }

    private static function checkedAdd(int $a, int $b): int
    {
        $result = $a + $b;
        if (! is_int($result)) {
            throw new InvalidArgumentException('Decimal overflow.');
        }

        return $result;
    }
}
