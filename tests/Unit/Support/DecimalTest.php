<?php

namespace Tests\Unit\Support;

use App\Support\Decimal;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

class DecimalTest extends TestCase
{
    public function test_addition_is_exact(): void
    {
        $this->assertSame('0.30', Decimal::add('0.1', '0.2'));
        $this->assertSame('141.75', Decimal::add('150.10', '-7.00', '-1.35'));
        $this->assertSame('0.00', Decimal::add('-0.01', '0.01'));
        $this->assertSame('-0.05', Decimal::add('-0.05'));
        $this->assertSame('0.00', Decimal::add(null, null));
        $this->assertSame('1000000000000.01', Decimal::add('999999999999.99', '0.02'));
    }

    public function test_sum_over_many_values_has_no_float_drift(): void
    {
        $this->assertSame('100.00', Decimal::sum(array_fill(0, 1000, '0.10')));
    }

    public function test_rounding_half_away_from_zero(): void
    {
        $this->assertSame('1.01', Decimal::add('1.005'));
        $this->assertSame('-1.01', Decimal::add('-1.005'));
        $this->assertSame('1.00', Decimal::add('1.004'));
    }

    public function test_subtraction_and_compare(): void
    {
        $this->assertSame('-1.50', Decimal::sub('1', '2.5'));
        $this->assertSame(1, Decimal::compare('0.01', '0'));
        $this->assertSame(0, Decimal::compare('1.10', '1.1'));
        $this->assertSame(-1, Decimal::compare('-3', '2'));
    }

    public function test_scale(): void
    {
        $this->assertSame('1.23457', Decimal::sum(['1.234565'], 5));
        $this->assertSame(12345, Decimal::toMinor('123.45'));
        $this->assertSame('-0.07', Decimal::fromMinor(-7));
    }

    public function test_invalid_input_throws(): void
    {
        $this->expectException(InvalidArgumentException::class);
        Decimal::add('abc');
    }

    public function test_out_of_range_throws(): void
    {
        $this->expectException(InvalidArgumentException::class);
        Decimal::add('99999999999999999999');
    }
}
