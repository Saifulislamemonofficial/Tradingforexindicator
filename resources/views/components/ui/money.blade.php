{{--
    Formats a monetary amount. Pass a numeric string (from a DECIMAL column) or
    number. `signed` adds +/− and profit/loss colouring. Display only: never use
    the formatted output for calculations.
--}}
@props(['amount' => null, 'currency' => 'USD', 'decimals' => 2, 'signed' => false])

@php
    $formatted = \App\Support\Money::format($amount, $currency, $decimals, $signed);
    $sign = $amount === null ? 0 : \App\Support\Money::sign($amount);
@endphp

<span {{ $attributes->class([
    'tabular whitespace-nowrap',
    'text-profit-600 dark:text-profit-500' => $signed && $sign > 0,
    'text-loss-600 dark:text-loss-500' => $signed && $sign < 0,
]) }}>{{ $formatted }}</span>
