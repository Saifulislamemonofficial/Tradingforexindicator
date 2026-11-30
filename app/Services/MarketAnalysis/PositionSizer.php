<?php

namespace App\Services\MarketAnalysis;

use App\Models\Instrument;
use App\Services\Trading\TradeCalculator;
use Brick\Math\BigDecimal;
use Brick\Math\Exception\MathException;
use Brick\Math\RoundingMode;

/**
 * Lot size from risk, exact maths (no floats):
 *
 *   risk money      = balance × risk % ÷ 100                     → 2 dp
 *   stop distance   = |entry − stop loss|
 *   loss per 1 lot  = stop distance × contract size × rate        (rate: quote → account currency at entry)
 *   raw lots        = risk money ÷ loss per 1 lot                 (8 dp)
 *   lots            = raw lots rounded DOWN to the lot step (never risk more than planned)
 *   actual risk     = lots × loss per 1 lot                        → 2 dp
 *   reward at TP    = |TP − entry| × contract × lots × rate        → 2 dp
 *   reward:risk     = |TP − entry| ÷ stop distance                 → 2 dp
 *
 * Only a calculator: it never places an order.
 */
final class PositionSizer
{
    public function __construct(private readonly TradeCalculator $calculator = new TradeCalculator) {}

    /**
     * @return array<string, mixed>
     */
    public function size(
        Instrument $instrument,
        string $accountCurrency,
        string $balance,
        string $riskPercent,
        string $direction,
        string $entry,
        string $stopLoss,
        ?string $takeProfit = null,
        ?string $manualRate = null,
    ): array {
        $warnings = [];
        try {
            $entryD = BigDecimal::of($entry);
            $stopD = BigDecimal::of($stopLoss);
            $balanceD = BigDecimal::of($balance);
            $riskPct = BigDecimal::of($riskPercent);
            $tpD = ($takeProfit !== null && $takeProfit !== '') ? BigDecimal::of($takeProfit) : null;
        } catch (MathException) {
            return ['ok' => false, 'warnings' => ['Enter valid numbers.']];
        }

        $sign = $direction === 'sell' ? -1 : 1;
        if (! $entryD->isPositive() || ! $stopD->isPositive()) {
            return ['ok' => false, 'warnings' => ['Entry and stop loss must be above zero.']];
        }
        if ($entryD->minus($stopD)->multipliedBy($sign)->isNegativeOrZero()) {
            return ['ok' => false, 'warnings' => ['The stop loss must be '.($sign === 1 ? 'below' : 'above').' the entry for a '.($sign === 1 ? 'buy' : 'sell').'.']];
        }
        if (! $balanceD->isPositive()) {
            return ['ok' => false, 'warnings' => ['The account balance must be above zero.']];
        }
        if (! $riskPct->isPositive() || $riskPct->isGreaterThan(100)) {
            return ['ok' => false, 'warnings' => ['Risk per trade must be between 0 and 100%.']];
        }
        if ($tpD !== null && $tpD->minus($entryD)->multipliedBy($sign)->isNegativeOrZero()) {
            $warnings[] = 'The take profit is on the wrong side of the entry; it was ignored.';
            $tpD = null;
        }

        $rate = $this->calculator->conversionRate($instrument, $accountCurrency, $entry, $manualRate);
        $stopDistance = $entryD->minus($stopD)->abs();
        $pip = BigDecimal::of((string) $instrument->pip_size);
        $riskMoney = $balanceD->multipliedBy($riskPct)->dividedBy(100, 2, RoundingMode::HALF_UP);

        $result = [
            'ok' => true,
            'risk_money' => (string) $riskMoney,
            'stop_pips' => (string) $stopDistance->dividedBy($pip, 1, RoundingMode::HALF_UP),
            'target_pips' => $tpD ? (string) $tpD->minus($entryD)->abs()->dividedBy($pip, 1, RoundingMode::HALF_UP) : null,
            'risk_reward' => $tpD ? (string) $tpD->minus($entryD)->abs()->dividedBy($stopDistance, 2, RoundingMode::HALF_UP) : null,
            'lots' => null,
            'raw_lots' => null,
            'actual_risk' => null,
            'reward' => null,
            'loss_per_lot' => null,
            'warnings' => $warnings,
        ];

        if ($rate === null) {
            $result['warnings'][] = "Enter the {$instrument->quote_currency}→{$accountCurrency} conversion rate to size the position.";

            return $result;
        }

        $contract = BigDecimal::of((string) $instrument->contract_size);
        $lossPerLot = $stopDistance->multipliedBy($contract)->multipliedBy($rate);
        // 8 dp half-up first so 1 ÷ price conversions (e.g. 0.29999999997) do not lose a whole step.
        $rawLots = $riskMoney->dividedBy($lossPerLot, 8, RoundingMode::HALF_UP);
        $step = BigDecimal::of((string) $instrument->lot_step)->strippedOfTrailingZeros();
        $minLot = BigDecimal::of((string) $instrument->min_lot)->strippedOfTrailingZeros();
        $lots = $step->isPositive()
            ? $rawLots->dividedBy($step, 0, RoundingMode::DOWN)->multipliedBy($step)
            : $rawLots;
        $lots = $lots->toScale(max($step->getScale(), 2), RoundingMode::DOWN);

        $result['loss_per_lot'] = (string) $lossPerLot->toScale(2, RoundingMode::HALF_UP);
        $result['raw_lots'] = (string) $rawLots->toScale(4, RoundingMode::DOWN);

        if ($lots->isLessThan($minLot)) {
            $minRisk = $minLot->multipliedBy($lossPerLot)->toScale(2, RoundingMode::HALF_UP);
            $result['lots'] = '0';
            $result['actual_risk'] = '0.00';
            $result['warnings'][] = "Your risk is too small for this stop: the minimum lot ({$minLot}) would risk {$minRisk} {$accountCurrency}. Use a closer stop or skip the trade.";

            return $result;
        }

        $result['lots'] = (string) $lots;
        $result['actual_risk'] = (string) $lots->multipliedBy($lossPerLot)->toScale(2, RoundingMode::HALF_UP);
        if ($tpD) {
            $result['reward'] = (string) $tpD->minus($entryD)->abs()->multipliedBy($contract)->multipliedBy($lots)->multipliedBy($rate)->toScale(2, RoundingMode::HALF_UP);
        }

        return $result;
    }
}
