<?php

namespace App\Services\Sync;

use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

/**
 * Converts numbers received from broker bridges (JSON numbers or numeric
 * strings) into fixed-scale decimal strings without float arithmetic.
 */
final class Num
{
    public static function dec(mixed $value, int $scale): string
    {
        return BigDecimal::of(self::clean($value))->toScale($scale, RoundingMode::HALF_UP)->__toString();
    }

    public static function decOrNull(mixed $value, int $scale): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        $dec = BigDecimal::of(self::clean($value));

        // MT5 reports "no stop loss" as 0.
        return $dec->isZero() ? null : $dec->toScale($scale, RoundingMode::HALF_UP)->__toString();
    }

    public static function isNumeric(mixed $value): bool
    {
        if (is_int($value) || is_float($value)) {
            return is_finite((float) $value);
        }

        return is_string($value) && preg_match('/^-?\d{1,18}(\.\d{1,10})?$/', self::clean($value)) === 1;
    }

    private static function clean(mixed $value): string
    {
        if (is_float($value)) {
            // Shortest round-trip representation, e.g. 1.09199 rather than 1.0919899999.
            $value = rtrim(rtrim(sprintf('%.10F', $value), '0'), '.');
            $value = $value === '' || $value === '-' ? '0' : $value;
        }

        $value = str_replace([' ', "\u{00A0}"], '', trim((string) $value));

        // "1,234.56" → "1234.56". A lone comma is ambiguous and left to fail validation.
        return str_contains($value, '.') ? str_replace(',', '', $value) : $value;
    }
}
