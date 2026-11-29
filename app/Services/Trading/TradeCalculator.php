<?php

namespace App\Services\Trading;

use App\Enums\TradeDirection;
use App\Models\Instrument;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

/**
 * Exact trade maths (arbitrary precision, no floats).
 *
 *   price move      = (exit − entry) × (+1 buy | −1 sell)
 *   gross (quote)   = price move × contract size × volume
 *   gross (account) = gross (quote) × conversion rate        → rounded to 2 dp, half up
 *   net             = gross + commission + swap
 *   initial risk    = |entry − stop loss| × contract size × volume × rate (at entry)
 *   R-multiple      = net ÷ initial risk                       → 2 dp
 *   pips            = price move ÷ pip size                    → 2 dp
 *
 * Conversion rate (quote currency → account currency):
 *   quote = account currency → 1
 *   base  = account currency → 1 ÷ price (exit price for P&L, entry price for risk)
 *   otherwise                → user-supplied rate (required to compute money values)
 */
class TradeCalculator
{
    private const MONEY_SCALE = 2;

    public function calculate(TradeInput $input, Instrument $instrument, string $accountCurrency): TradeCalculation
    {
        $warnings = [];
        $sign = $input->direction === TradeDirection::Buy ? 1 : -1;
        $entry = BigDecimal::of($input->entryPrice);
        $volume = BigDecimal::of($input->volume);
        $contract = BigDecimal::of((string) $instrument->contract_size);
        $commission = BigDecimal::of($input->commission ?: '0');
        $swap = BigDecimal::of($input->swap ?: '0');

        $exitRate = $this->conversionRate($instrument, $accountCurrency, $input->exitPrice ?? $input->entryPrice, $input->conversionRate);
        $entryRate = $this->conversionRate($instrument, $accountCurrency, $input->entryPrice, $input->conversionRate);

        if ($exitRate === null) {
            $warnings[] = "Enter the {$instrument->quote_currency}→{$accountCurrency} conversion rate to calculate profit in account currency.";
        }

        // Gross profit
        $gross = null;
        $pips = null;
        if ($input->grossProfitOverride !== null && $input->grossProfitOverride !== '') {
            $gross = BigDecimal::of($input->grossProfitOverride)->toScale(self::MONEY_SCALE, RoundingMode::HALF_UP);
        }
        if ($input->exitPrice !== null && $input->exitPrice !== '') {
            $move = BigDecimal::of($input->exitPrice)->minus($entry)->multipliedBy($sign);
            $pips = $move->dividedBy(BigDecimal::of((string) $instrument->pip_size), 2, RoundingMode::HALF_UP);

            if ($gross === null && $exitRate !== null) {
                $gross = $move->multipliedBy($contract)->multipliedBy($volume)->multipliedBy($exitRate)
                    ->toScale(self::MONEY_SCALE, RoundingMode::HALF_UP);
            }
        }

        $net = $gross?->plus($commission)->plus($swap)->toScale(self::MONEY_SCALE, RoundingMode::HALF_UP);

        // Initial risk
        $risk = null;
        if ($input->riskAmountOverride !== null && $input->riskAmountOverride !== '') {
            $risk = BigDecimal::of($input->riskAmountOverride)->abs()->toScale(self::MONEY_SCALE, RoundingMode::HALF_UP);
        } elseif ($input->stopLoss !== null && $input->stopLoss !== '' && $entryRate !== null) {
            $stop = BigDecimal::of($input->stopLoss);
            $stopMove = $entry->minus($stop)->multipliedBy($sign);
            if ($stopMove->isNegativeOrZero()) {
                $warnings[] = 'Stop loss is on the wrong side of the entry price.';
            } else {
                $risk = $stopMove->multipliedBy($contract)->multipliedBy($volume)->multipliedBy($entryRate)
                    ->toScale(self::MONEY_SCALE, RoundingMode::HALF_UP);
            }
        }

        $r = ($net !== null && $risk !== null && $risk->isPositive())
            ? $net->dividedBy($risk, 2, RoundingMode::HALF_UP)
            : null;

        // Planned reward:risk from SL/TP distances
        $plannedRr = null;
        if ($input->stopLoss && $input->takeProfit) {
            $riskDistance = $entry->minus(BigDecimal::of($input->stopLoss))->abs();
            $rewardDistance = BigDecimal::of($input->takeProfit)->minus($entry)->abs();
            if ($riskDistance->isPositive()) {
                $plannedRr = $rewardDistance->dividedBy($riskDistance, 2, RoundingMode::HALF_UP);
            }
            if (BigDecimal::of($input->takeProfit)->minus($entry)->multipliedBy($sign)->isNegativeOrZero()) {
                $warnings[] = 'Take profit is on the wrong side of the entry price.';
            }
        }

        return new TradeCalculation(
            grossProfit: $gross ? (string) $gross : null,
            netProfit: $net ? (string) $net : null,
            riskAmount: $risk ? (string) $risk : null,
            rMultiple: $r ? (string) $r : null,
            pips: $pips ? (string) $pips : null,
            plannedRiskReward: $plannedRr ? (string) $plannedRr : null,
            conversionRate: $exitRate ? (string) $exitRate->toScale(10, RoundingMode::HALF_UP)->strippedOfTrailingZeros() : null,
            warnings: $warnings,
        );
    }

    /**
     * Quote → account currency rate, or null when it must be supplied.
     */
    public function conversionRate(Instrument $instrument, string $accountCurrency, string $price, ?string $manualRate = null): ?BigDecimal
    {
        $account = strtoupper($accountCurrency);

        if ($instrument->quote_currency === $account) {
            return BigDecimal::one();
        }

        if ($instrument->base_currency === $account) {
            $p = BigDecimal::of($price);

            return $p->isPositive() ? BigDecimal::one()->dividedBy($p, 20, RoundingMode::HALF_UP) : null;
        }

        if ($manualRate !== null && $manualRate !== '' && BigDecimal::of($manualRate)->isPositive()) {
            return BigDecimal::of($manualRate);
        }

        return null;
    }
}
