<?php

namespace Tests\Unit\Support;

use App\Support\Money;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class MoneyTest extends TestCase
{
    public static function formatCases(): array
    {
        return [
            'plain' => ['1234.5', 'USD', 2, false, '$1,234.50'],
            'half up' => ['1234.565', 'USD', 2, false, '$1,234.57'],
            'half up carries' => ['999.995', 'USD', 2, false, '$1,000.00'],
            'below half' => ['0.004', 'USD', 2, false, '$0.00'],
            'negative' => ['-84.1', 'USD', 2, false, '−$84.10'],
            'negative rounds to zero has no sign' => ['-0.004', 'USD', 2, true, '$0.00'],
            'signed positive' => ['1520.455', 'USD', 2, true, '+$1,520.46'],
            'signed negative' => ['-50', 'EUR', 2, true, '−€50.00'],
            'zero decimals' => ['0.5', 'USD', 0, false, '$1'],
            'large value keeps precision' => ['12345678901234567.89', 'USD', 2, false, '$12,345,678,901,234,567.89'],
            'unknown currency suffix' => ['10', 'XAU', 2, false, '10.00 XAU'],
            'leading dot' => ['.5', 'USD', 2, false, '$0.50'],
            'integer input' => [1000, 'USD', 2, false, '$1,000.00'],
            'five decimals' => ['1.234567', 'USD', 5, false, '$1.23457'],
            'leading zeros' => ['000123.40', 'GBP', 2, false, '£123.40'],
        ];
    }

    #[DataProvider('formatCases')]
    public function test_formats_decimal_amounts(string|int $amount, string $currency, int $decimals, bool $signed, string $expected): void
    {
        $this->assertSame($expected, Money::format($amount, $currency, $decimals, $signed));
    }

    public function test_null_is_rendered_as_dash(): void
    {
        $this->assertSame('—', Money::format(null));
        $this->assertSame('—', Money::format(''));
    }

    public function test_sign(): void
    {
        $this->assertSame(1, Money::sign('0.01'));
        $this->assertSame(-1, Money::sign('-3'));
        $this->assertSame(0, Money::sign('0.000'));
        $this->assertSame(0, Money::sign('-0'));
    }

    public function test_rejects_non_numeric_input(): void
    {
        $this->expectException(InvalidArgumentException::class);
        Money::format('12abc');
    }
}
