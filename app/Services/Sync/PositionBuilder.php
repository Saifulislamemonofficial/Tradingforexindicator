<?php

namespace App\Services\Sync;

use App\Enums\TradeDirection;
use App\Enums\TradeSource;
use App\Enums\TradeStatus;
use App\Models\BrokerRawDeal;
use App\Models\Instrument;
use App\Models\Trade;
use App\Models\TradingAccount;
use App\Services\Trading\TradeCalculator;
use App\Services\Trading\TradeInput;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Rebuilds one normalised trade from all raw MT5 deals of a position.
 *
 *  - Entry price: volume-weighted average of the "in" deals (scaling in).
 *  - Exit price: volume-weighted average of the "out"/"out_by" deals (partial closes).
 *  - Status: closed once the closed volume reaches the opened volume.
 *  - Profit, commission (+ fees) and swap: sums over every deal of the position.
 *  - Journal fields the user added (strategy, notes, psychology, rating, tags,
 *    screenshots) are never touched.
 *
 * The result is the same no matter how often or in which batches the deals
 * arrive, which makes re-syncs idempotent.
 */
class PositionBuilder
{
    public const RESULT_CREATED = 'created';

    public const RESULT_UPDATED = 'updated';

    public const RESULT_UNCHANGED = 'unchanged';

    public const RESULT_SKIPPED = 'skipped';

    /** @var list<string> */
    public array $warnings = [];

    public function __construct(private readonly TradeCalculator $calculator) {}

    public function build(TradingAccount $account, string $positionId): string
    {
        /** @var Collection<int, BrokerRawDeal> $deals */
        $deals = BrokerRawDeal::query()->ownedBy($account->user_id)
            ->where('trading_account_id', $account->id)
            ->where('position_id', $positionId)
            ->whereIn('type', BrokerRawDeal::TRADE_TYPES)
            ->orderBy('executed_at')->orderBy('id')
            ->get();

        if ($deals->isEmpty()) {
            return self::RESULT_SKIPPED;
        }

        if ($deals->contains('entry', 'inout')) {
            $this->warnings[] = "Position {$positionId}: a reversal (netting account) needs manual review, so it was not converted to a trade.";

            return self::RESULT_SKIPPED;
        }

        $trade = Trade::query()->withTrashed()->ownedBy($account->user_id)
            ->where('trading_account_id', $account->id)
            ->where('broker_ticket', $positionId)
            ->first();

        if ($trade?->trashed()) {
            return self::RESULT_SKIPPED; // the user deleted it on purpose; do not bring it back
        }

        $ins = $deals->where('entry', 'in')->values();
        $outs = $deals->whereIn('entry', ['out', 'out_by'])->values();

        // Entry deal outside the synced history window: fall back to the open
        // position data the bridge reported earlier (stored on the trade).
        if ($ins->isEmpty()) {
            if ($trade === null || $trade->source !== TradeSource::Mt5) {
                $this->warnings[] = "Position {$positionId}: the opening deal is missing. Sync a longer history range to import it.";

                return self::RESULT_SKIPPED;
            }
            $entryVolume = BigDecimal::of($trade->volume);
            $entryPrice = BigDecimal::of($trade->open_price);
            $openedAt = $trade->opened_at;
            $direction = $trade->direction;
        } else {
            $entryVolume = $this->sum($ins, 'volume');
            $entryPrice = $this->weightedPrice($ins);
            $openedAt = $ins->first()->executed_at;
            $direction = $ins->first()->type === 'buy' ? TradeDirection::Buy : TradeDirection::Sell;
        }

        $closedVolume = $this->sum($outs, 'volume');

        if ($closedVolume->isGreaterThan($entryVolume)) {
            $this->warnings[] = "Position {$positionId}: more volume was closed than opened, so opening deals are missing. Sync a longer history range.";

            return self::RESULT_SKIPPED;
        }

        $closed = $outs->isNotEmpty() && $closedVolume->isEqualTo($entryVolume);
        $exitPrice = $outs->isNotEmpty() ? $this->weightedPrice($outs) : null;

        $profit = $this->sum($deals, 'profit');
        $commission = $this->sum($deals, 'commission')->plus($this->sum($deals, 'fee'));
        $swap = $this->sum($deals, 'swap');

        $latestWithStops = $deals->reverse()->first(fn ($d) => $d->stop_loss !== null || $d->take_profit !== null);
        $stopLoss = $latestWithStops?->stop_loss ?? $trade?->stop_loss;
        $takeProfit = $latestWithStops?->take_profit ?? $trade?->take_profit;

        $brokerSymbol = $deals->first()->symbol;
        $instrument = Instrument::resolveFor($account->user, $brokerSymbol);
        if ($instrument === null) {
            $this->warnings[] = "Symbol {$brokerSymbol}: no instrument specification, so pips and risk were not calculated. Add it on the Instruments page.";
        }

        [$riskAmount, $pips, $rate] = $this->riskAndPips(
            $account, $instrument, $direction, $entryVolume, $entryPrice, $closed ? $exitPrice : null, $stopLoss, $profit,
        );

        $attributes = [
            'trading_account_id' => $account->id,
            'broker_ticket' => $positionId,
            'position_id' => $positionId,
            'source' => TradeSource::Mt5,
            'symbol' => $instrument?->symbol ?? $brokerSymbol,
            'instrument_id' => $instrument?->id,
            'asset_class' => $instrument?->asset_class,
            'direction' => $direction,
            'status' => $closed ? TradeStatus::Closed : TradeStatus::Open,
            'volume' => (string) $entryVolume->toScale(4, RoundingMode::HALF_UP),
            'closed_volume' => $closedVolume->isZero() ? null : (string) $closedVolume->toScale(4, RoundingMode::HALF_UP),
            'open_price' => (string) $entryPrice,
            'close_price' => $closed ? (string) $exitPrice : null,
            'stop_loss' => $stopLoss,
            'take_profit' => $takeProfit,
            'opened_at' => $openedAt,
            'closed_at' => $closed ? $outs->last()->executed_at : null,
            'profit' => (string) $profit->toScale(2, RoundingMode::HALF_UP),
            'commission' => (string) $commission->toScale(2, RoundingMode::HALF_UP),
            'swap' => (string) $swap->toScale(2, RoundingMode::HALF_UP),
            'risk_amount' => $riskAmount,
            'pips' => $pips,
            'conversion_rate' => $rate,
        ];

        $isNew = $trade === null;
        $trade ??= new Trade;
        $trade->user_id ??= $account->user_id;
        $trade->fill($attributes);

        if (! $isNew && ! $trade->isDirty()) {
            return self::RESULT_UNCHANGED;
        }

        $trade->save();

        return $isNew ? self::RESULT_CREATED : self::RESULT_UPDATED;
    }

    /**
     * Stores the open-position snapshot (from positions_get) so the trade is
     * visible before its deals arrive and so SL/TP stay current.
     *
     * @param  array<string, mixed>  $position
     */
    public function applyOpenPosition(TradingAccount $account, array $position, int $utcOffsetSeconds): string
    {
        $positionId = (string) $position['ticket'];
        $trade = Trade::query()->withTrashed()->ownedBy($account->user_id)
            ->where('trading_account_id', $account->id)
            ->where('broker_ticket', $positionId)
            ->first();

        if ($trade?->trashed()) {
            return self::RESULT_SKIPPED;
        }

        $stops = [
            'stop_loss' => Num::decOrNull($position['sl'] ?? null, 8),
            'take_profit' => Num::decOrNull($position['tp'] ?? null, 8),
        ];

        if ($trade !== null) {
            if ($trade->status === TradeStatus::Closed) {
                return self::RESULT_UNCHANGED;
            }
            $trade->fill($stops);
            if (! $trade->isDirty()) {
                return self::RESULT_UNCHANGED;
            }
            $trade->save();

            // Recompute risk with the new stop loss.
            if ($this->build($account, $positionId) === self::RESULT_SKIPPED) {
                $instrument = $trade->instrument_id ? Instrument::query()->find($trade->instrument_id) : null;
                [$risk] = $this->riskAndPips($account, $instrument, $trade->direction, BigDecimal::of($trade->volume), BigDecimal::of($trade->open_price), null, $trade->stop_loss, BigDecimal::zero());
                $trade->forceFill(['risk_amount' => $risk])->save();
            }

            return self::RESULT_UPDATED;
        }

        $brokerSymbol = strtoupper((string) $position['symbol']);
        $instrument = Instrument::resolveFor($account->user, $brokerSymbol);
        $direction = $position['type'] === 'buy' ? TradeDirection::Buy : TradeDirection::Sell;
        $volume = BigDecimal::of(Num::dec($position['volume'], 4));
        $price = BigDecimal::of(Num::dec($position['price_open'], 8));
        [$risk] = $this->riskAndPips($account, $instrument, $direction, $volume, $price, null, $stops['stop_loss'], BigDecimal::zero());

        $trade = new Trade([
            'trading_account_id' => $account->id,
            'broker_ticket' => $positionId,
            'position_id' => $positionId,
            'source' => TradeSource::Mt5,
            'symbol' => $instrument?->symbol ?? $brokerSymbol,
            'instrument_id' => $instrument?->id,
            'asset_class' => $instrument?->asset_class,
            'direction' => $direction,
            'status' => TradeStatus::Open,
            'volume' => (string) $volume,
            'open_price' => (string) $price,
            'opened_at' => CarbonImmutable::createFromTimestampUTC((int) $position['time'] - $utcOffsetSeconds),
            'profit' => '0',
            'commission' => '0',
            'swap' => '0',
            'risk_amount' => $risk,
        ] + $stops);
        $trade->user_id = $account->user_id;
        $trade->save();

        return self::RESULT_CREATED;
    }

    /**
     * @return array{0: ?string, 1: ?string, 2: ?string} risk amount, pips, conversion rate
     */
    private function riskAndPips(
        TradingAccount $account,
        ?Instrument $instrument,
        TradeDirection $direction,
        BigDecimal $volume,
        BigDecimal $entry,
        ?BigDecimal $exit,
        ?string $stopLoss,
        BigDecimal $profit,
    ): array {
        if ($instrument === null) {
            return [null, null, null];
        }

        $rate = null;
        $needsRate = $instrument->quote_currency !== $account->currency && $instrument->base_currency !== $account->currency;

        // For crosses, the broker's own profit tells us the conversion rate it used.
        if ($needsRate && $exit !== null) {
            $move = $exit->minus($entry)->multipliedBy($direction === TradeDirection::Buy ? 1 : -1);
            $base = $move->multipliedBy($instrument->contract_size)->multipliedBy($volume);
            if (! $base->isZero() && ! $profit->isZero()) {
                $implied = $profit->dividedBy($base, 10, RoundingMode::HALF_UP);
                if ($implied->isPositive()) {
                    $rate = (string) $implied;
                }
            }
        }

        $calc = $this->calculator->calculate(new TradeInput(
            direction: $direction,
            volume: (string) $volume,
            entryPrice: (string) $entry,
            exitPrice: $exit !== null ? (string) $exit : null,
            stopLoss: $stopLoss,
            conversionRate: $rate,
            grossProfitOverride: $exit !== null ? (string) $profit->toScale(2, RoundingMode::HALF_UP) : null,
        ), $instrument, $account->currency);

        return [$calc->riskAmount, $exit !== null ? $calc->pips : null, $rate];
    }

    private function sum(Collection $deals, string $field): BigDecimal
    {
        return $deals->reduce(fn (BigDecimal $carry, $d) => $carry->plus((string) $d->{$field}), BigDecimal::zero());
    }

    private function weightedPrice(Collection $deals): BigDecimal
    {
        $volume = $this->sum($deals, 'volume');
        if ($volume->isZero()) {
            return BigDecimal::of((string) $deals->last()->price)->toScale(8, RoundingMode::HALF_UP);
        }

        $notional = $deals->reduce(
            fn (BigDecimal $carry, $d) => $carry->plus(BigDecimal::of((string) $d->price)->multipliedBy((string) $d->volume)),
            BigDecimal::zero(),
        );

        return $notional->dividedBy($volume, 8, RoundingMode::HALF_UP);
    }
}
