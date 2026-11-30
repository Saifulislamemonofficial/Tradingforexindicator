<?php

namespace App\Http\Requests;

use App\Enums\Timeframe;
use App\Services\MarketAnalysis\MarketDataService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Closed candles pushed by the MT5 bridge / EA. Only the envelope is
 * validated here; the bars themselves are checked in bulk by
 * MarketDataService::cleanBars (fast for thousands of bars) and invalid
 * bars are skipped and counted.
 */
class MarketCandlesRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->attributes->get('trading_account') !== null;
    }

    public function rules(): array
    {
        $maxSeries = (int) config('tradepilot.analysis.max_series_per_push', 20);
        $maxBars = (int) config('tradepilot.analysis.max_candles_per_series', 1000);

        return [
            'bridge.type' => ['nullable', Rule::in(['python', 'mql5_ea'])],
            'bridge.version' => ['nullable', 'string', 'max:30'],
            'utc_offset_seconds' => ['required', 'integer', 'between:-50400,50400'],
            'series' => ['required', 'array', 'min:1', "max:{$maxSeries}"],
            'series.*.symbol' => ['required', 'string', 'max:30', 'regex:'.MarketDataService::SYMBOL_PATTERN.'i'],
            'series.*.timeframe' => ['required', Rule::enum(Timeframe::class)],
            'series.*.candles' => ['required', 'array', 'min:1', "max:{$maxBars}"],
        ];
    }
}
