<?php

namespace App\Services\MarketAnalysis;

use App\Enums\Timeframe;
use App\Models\Instrument;
use App\Models\RiskSetting;
use App\Models\User;

/**
 * Runs the analyzer on a user's stored series, with the symbol's digits
 * and the user's own minimum reward:risk rule.
 */
class MarketAnalysisService
{
    public function __construct(
        private readonly MarketDataService $data,
        private readonly MarketAnalyzer $analyzer = new MarketAnalyzer,
    ) {}

    /**
     * @return array{analysis: array<string, mixed>, candles: list<Candle>, instrument: ?Instrument, min_rr: float}
     */
    public function analyze(User $user, string $symbol, Timeframe $timeframe, string $sensitivity = 'normal'): array
    {
        $candles = $this->data->candles($user, $symbol, $timeframe);
        $instrument = Instrument::resolveFor($user, $symbol);
        $minRr = (float) (RiskSetting::query()->ownedBy($user)->whereNull('trading_account_id')->value('min_risk_reward_ratio') ?: 1.5);

        $analysis = $this->analyzer->analyze($candles, [
            'digits' => $this->data->digitsFor($instrument, $candles),
            'sensitivity' => $sensitivity,
            'min_rr' => $minRr,
        ]);

        return ['analysis' => $analysis, 'candles' => $candles, 'instrument' => $instrument, 'min_rr' => $minRr];
    }
}
