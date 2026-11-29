<?php

namespace App\Services\Analytics;

use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

/**
 * Performance metrics for a set of closed trades. All money maths is exact
 * decimal arithmetic; results are decimal strings (2 dp, half up).
 *
 * Definitions:
 *  - win: net profit > 0, loss: net profit < 0, breakeven: net profit = 0
 *  - win rate = wins ÷ all closed trades × 100
 *  - gross profit = Σ net of wins, gross loss = |Σ net of losses|
 *  - profit factor = gross profit ÷ gross loss (null without losses)
 *  - average R = mean R-multiple of trades that have an initial risk
 *  - average win = gross profit ÷ wins, average loss = −gross loss ÷ losses
 *  - max drawdown = largest peak-to-trough fall of the trading equity
 *    (starting balance + cumulative net, trade by trade, in close order)
 */
final class TradeStats
{
    public int $total = 0;

    public int $wins = 0;

    public int $losses = 0;

    public int $breakeven = 0;

    private BigDecimal $grossProfit;

    private BigDecimal $grossLoss;

    private BigDecimal $rSum;

    private int $rCount = 0;

    private BigDecimal $equity;

    private BigDecimal $peak;

    private BigDecimal $maxDrawdown;

    private BigDecimal $maxDrawdownPercent;

    public function __construct(string $startingBalance = '0')
    {
        $this->grossProfit = BigDecimal::zero();
        $this->grossLoss = BigDecimal::zero();
        $this->rSum = BigDecimal::zero();
        $this->equity = BigDecimal::of($startingBalance);
        $this->peak = $this->equity;
        $this->maxDrawdown = BigDecimal::zero();
        $this->maxDrawdownPercent = BigDecimal::zero();
    }

    /**
     * Add one closed trade. Trades must be added in close-time order for the
     * drawdown to be correct.
     */
    public function add(string $netProfit, ?string $rMultiple = null): void
    {
        $net = BigDecimal::of($netProfit);
        $this->total++;

        if ($net->isPositive()) {
            $this->wins++;
            $this->grossProfit = $this->grossProfit->plus($net);
        } elseif ($net->isNegative()) {
            $this->losses++;
            $this->grossLoss = $this->grossLoss->plus($net->abs());
        } else {
            $this->breakeven++;
        }

        if ($rMultiple !== null) {
            $this->rSum = $this->rSum->plus($rMultiple);
            $this->rCount++;
        }

        $this->equity = $this->equity->plus($net);
        if ($this->equity->isGreaterThan($this->peak)) {
            $this->peak = $this->equity;
        }

        $drawdown = $this->peak->minus($this->equity);
        if ($drawdown->isGreaterThan($this->maxDrawdown)) {
            $this->maxDrawdown = $drawdown;
        }
        if ($this->peak->isPositive()) {
            $percent = $drawdown->multipliedBy(100)->dividedBy($this->peak, 6, RoundingMode::HALF_UP);
            if ($percent->isGreaterThan($this->maxDrawdownPercent)) {
                $this->maxDrawdownPercent = $percent;
            }
        }
    }

    public function netProfit(): string
    {
        return self::money($this->grossProfit->minus($this->grossLoss));
    }

    public function grossProfit(): string
    {
        return self::money($this->grossProfit);
    }

    public function grossLoss(): string
    {
        return self::money($this->grossLoss);
    }

    public function winRate(): ?string
    {
        return $this->total === 0 ? null : self::ratio(BigDecimal::of($this->wins)->multipliedBy(100), BigDecimal::of($this->total));
    }

    public function profitFactor(): ?string
    {
        return $this->grossLoss->isZero() ? null : self::ratio($this->grossProfit, $this->grossLoss);
    }

    public function averageR(): ?string
    {
        return $this->rCount === 0 ? null : self::ratio($this->rSum, BigDecimal::of($this->rCount));
    }

    public function rCount(): int
    {
        return $this->rCount;
    }

    public function averageWin(): ?string
    {
        return $this->wins === 0 ? null : self::ratio($this->grossProfit, BigDecimal::of($this->wins));
    }

    public function averageLoss(): ?string
    {
        return $this->losses === 0 ? null : self::ratio($this->grossLoss->negated(), BigDecimal::of($this->losses));
    }

    public function maxDrawdown(): string
    {
        return self::money($this->maxDrawdown);
    }

    public function maxDrawdownPercent(): string
    {
        return (string) $this->maxDrawdownPercent->toScale(2, RoundingMode::HALF_UP);
    }

    public function equity(): string
    {
        return self::money($this->equity);
    }

    /**
     * Current fall below the running peak, in percent (for the drawdown chart).
     */
    public function currentDrawdownPercent(): string
    {
        if (! $this->peak->isPositive()) {
            return '0.00';
        }

        return (string) $this->peak->minus($this->equity)->multipliedBy(100)->dividedBy($this->peak, 2, RoundingMode::HALF_UP)->negated()->plus('0');
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'total' => $this->total,
            'wins' => $this->wins,
            'losses' => $this->losses,
            'breakeven' => $this->breakeven,
            'win_rate' => $this->winRate(),
            'gross_profit' => $this->grossProfit(),
            'gross_loss' => $this->grossLoss(),
            'net_profit' => $this->netProfit(),
            'profit_factor' => $this->profitFactor(),
            'average_r' => $this->averageR(),
            'average_win' => $this->averageWin(),
            'average_loss' => $this->averageLoss(),
            'max_drawdown' => $this->maxDrawdown(),
            'max_drawdown_percent' => $this->maxDrawdownPercent(),
        ];
    }

    private static function money(BigDecimal $value): string
    {
        return (string) $value->toScale(2, RoundingMode::HALF_UP);
    }

    private static function ratio(BigDecimal $a, BigDecimal $b): string
    {
        return (string) $a->dividedBy($b, 2, RoundingMode::HALF_UP);
    }
}
