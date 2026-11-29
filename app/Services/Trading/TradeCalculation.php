<?php

namespace App\Services\Trading;

/**
 * Result of TradeCalculator. Money values have 2 decimals; null means
 * "cannot be calculated" (e.g. open trade, no stop loss).
 */
final readonly class TradeCalculation
{
    public function __construct(
        public ?string $grossProfit,
        public ?string $netProfit,
        public ?string $riskAmount,
        public ?string $rMultiple,
        public ?string $pips,
        public ?string $plannedRiskReward,
        public ?string $conversionRate,
        /** @var list<string> */
        public array $warnings = [],
    ) {}
}
