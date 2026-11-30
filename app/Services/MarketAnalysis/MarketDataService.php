<?php

namespace App\Services\MarketAnalysis;

use App\Enums\Timeframe;
use App\Models\Instrument;
use App\Models\MarketCandle;
use App\Models\TradingAccount;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Stores and reads a user's candle series. Writes are upserts keyed by
 * (user, symbol, timeframe, bar time), so re-sending the same bars never
 * creates duplicates and a corrected bar replaces the old one.
 */
class MarketDataService
{
    public const SYMBOL_PATTERN = '/^[A-Z0-9][A-Z0-9._#\-]{0,29}$/';

    public static function normaliseSymbol(string $symbol): string
    {
        return strtoupper(trim($symbol));
    }

    /**
     * Validate raw bars. Each bar: [time (UTC seconds), open, high, low, close, volume].
     * Prices must be plain decimal strings/numbers; high/low must contain open/close.
     *
     * @param  iterable<array<int|string, mixed>>  $bars
     * @return array{valid: list<array{0:int,1:string,2:string,3:string,4:string,5:int}>, skipped: int}
     */
    public static function cleanBars(iterable $bars): array
    {
        $valid = [];
        $skipped = 0;
        $minTime = 946684800; // 2000-01-01
        $maxTime = time() + 7 * 86400;

        foreach ($bars as $bar) {
            [$time, $open, $high, $low, $close, $volume] = array_pad(array_values((array) $bar), 6, 0);
            $prices = [$open, $high, $low, $close];
            $ok = is_numeric($time) && (int) $time >= $minTime && (int) $time <= $maxTime;
            foreach ($prices as $p) {
                $ok = $ok && (is_int($p) || is_float($p) || is_string($p)) && preg_match('/^\d{1,12}(\.\d{1,10})?$/', is_float($p) ? self::floatString($p) : (string) $p) === 1;
            }
            if ($ok) {
                [$o, $h, $l, $c] = array_map(fn ($p) => is_float($p) ? self::floatString($p) : (string) $p, $prices);
                $ok = (float) $h >= (float) $l && (float) $h >= max((float) $o, (float) $c) && (float) $l <= min((float) $o, (float) $c) && (float) $l > 0;
            }
            if (! $ok) {
                $skipped++;

                continue;
            }
            $valid[(int) $time] = [(int) $time, $o, $h, $l, $c, max(0, (int) $volume)];
        }

        ksort($valid);

        return ['valid' => array_values($valid), 'skipped' => $skipped];
    }

    /**
     * @param  list<array{0:int,1:string,2:string,3:string,4:string,5:int}>  $bars  cleaned bars
     * @return int rows written
     */
    public function store(int $userId, ?TradingAccount $account, string $symbol, Timeframe $timeframe, array $bars, string $source): int
    {
        $symbol = self::normaliseSymbol($symbol);
        $now = now();
        $written = 0;

        DB::transaction(function () use ($userId, $account, $symbol, $timeframe, $bars, $source, $now, &$written) {
            foreach (array_chunk($bars, 500) as $chunk) {
                $rows = array_map(fn (array $b) => [
                    'user_id' => $userId,
                    'trading_account_id' => $account?->id,
                    'symbol' => $symbol,
                    'timeframe' => $timeframe->value,
                    'opened_at' => CarbonImmutable::createFromTimestampUTC($b[0])->format('Y-m-d H:i:s'),
                    'open' => $b[1],
                    'high' => $b[2],
                    'low' => $b[3],
                    'close' => $b[4],
                    'tick_volume' => $b[5],
                    'source' => $source,
                    'created_at' => $now,
                    'updated_at' => $now,
                ], $chunk);

                DB::table('market_candles')->upsert(
                    $rows,
                    ['user_id', 'symbol', 'timeframe', 'opened_at'],
                    ['trading_account_id', 'open', 'high', 'low', 'close', 'tick_volume', 'source', 'updated_at'],
                );
                $written += count($rows);
            }

            $this->prune($userId, $symbol, $timeframe);
        });

        return $written;
    }

    /** Keep only the newest `keep_candles` bars of a series. */
    private function prune(int $userId, string $symbol, Timeframe $timeframe): void
    {
        $keep = (int) config('tradepilot.analysis.keep_candles', 3000);
        $cutoff = DB::table('market_candles')
            ->where(['user_id' => $userId, 'symbol' => $symbol, 'timeframe' => $timeframe->value])
            ->orderByDesc('opened_at')->offset($keep)->limit(1)->value('opened_at');

        if ($cutoff !== null) {
            DB::table('market_candles')
                ->where(['user_id' => $userId, 'symbol' => $symbol, 'timeframe' => $timeframe->value])
                ->where('opened_at', '<=', $cutoff)->delete();
        }
    }

    /**
     * The user's series with bar count and latest bar.
     *
     * @return Collection<int, object{symbol: string, timeframe: string, bars: int, last_bar: string, updated: string}>
     */
    public function series(User $user): Collection
    {
        return MarketCandle::query()->ownedBy($user)->toBase()
            ->selectRaw('symbol, timeframe, count(*) as bars, max(opened_at) as last_bar, max(updated_at) as updated')
            ->groupBy('symbol', 'timeframe')
            ->orderBy('symbol')
            ->get()
            ->sortBy(fn ($s) => [$s->symbol, Timeframe::tryFrom($s->timeframe)?->seconds() ?? 0])
            ->values();
    }

    /**
     * Newest `limit` bars of a series, oldest first.
     *
     * @return list<Candle>
     */
    public function candles(User $user, string $symbol, Timeframe $timeframe, ?int $limit = null): array
    {
        $limit ??= (int) config('tradepilot.analysis.analyze_candles', 400);

        return MarketCandle::query()->ownedBy($user)
            ->where('symbol', self::normaliseSymbol($symbol))
            ->where('timeframe', $timeframe->value)
            ->orderByDesc('opened_at')
            ->limit($limit)
            ->get()
            ->reverse()
            ->map(fn (MarketCandle $c) => $c->toCandle())
            ->values()
            ->all();
    }

    public function deleteSeries(User $user, string $symbol, Timeframe $timeframe): int
    {
        return MarketCandle::query()->ownedBy($user)
            ->where('symbol', self::normaliseSymbol($symbol))
            ->where('timeframe', $timeframe->value)
            ->delete();
    }

    /**
     * Price digits for rounding: the instrument spec when known, otherwise
     * the most decimals seen in the recent closes (max 5).
     *
     * @param  list<Candle>  $candles
     */
    public function digitsFor(?Instrument $instrument, array $candles): int
    {
        if ($instrument !== null) {
            return (int) $instrument->price_digits;
        }

        $digits = 2;
        foreach (array_slice($candles, -50) as $c) {
            $s = rtrim(self::floatString($c->close), '0');
            $pos = strpos($s, '.');
            $digits = max($digits, $pos === false ? 0 : strlen($s) - $pos - 1);
        }

        return min($digits, 5);
    }

    private static function floatString(float $value): string
    {
        return rtrim(rtrim(number_format($value, 10, '.', ''), '0'), '.') ?: '0';
    }
}
