<?php

namespace App\Http\Controllers\Api;

use App\Enums\Timeframe;
use App\Http\Controllers\Controller;
use App\Http\Requests\MarketCandlesRequest;
use App\Models\TradingAccount;
use App\Services\MarketAnalysis\MarketDataService;
use Illuminate\Http\JsonResponse;

/**
 * Receives closed OHLC candles from the read-only MT5 bridge for market
 * analysis. Data flows in only; nothing here can trade.
 */
class MarketDataController extends Controller
{
    public function __construct(private readonly MarketDataService $data) {}

    public function push(MarketCandlesRequest $request): JsonResponse
    {
        /** @var TradingAccount $account */
        $account = $request->attributes->get('trading_account');
        $offset = (int) $request->validated('utc_offset_seconds');
        $results = [];

        foreach ($request->validated('series') as $series) {
            $bars = array_map(fn ($c) => is_array($c) ? [
                ((int) ($c['time'] ?? 0)) - $offset,
                $c['open'] ?? null, $c['high'] ?? null, $c['low'] ?? null, $c['close'] ?? null,
                $c['tick_volume'] ?? 0,
            ] : [], $series['candles']);

            $clean = MarketDataService::cleanBars($bars);
            $stored = $clean['valid'] === [] ? 0 : $this->data->store(
                $account->user_id, $account, $series['symbol'], Timeframe::from($series['timeframe']), $clean['valid'], 'mt5_bridge',
            );

            $results[] = [
                'symbol' => MarketDataService::normaliseSymbol($series['symbol']),
                'timeframe' => $series['timeframe'],
                'received' => count($bars),
                'stored' => $stored,
                'skipped' => $clean['skipped'],
            ];
        }

        return response()->json(['series' => $results]);
    }
}
