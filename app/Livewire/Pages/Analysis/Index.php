<?php

namespace App\Livewire\Pages\Analysis;

use App\Enums\ConnectorType;
use App\Enums\Timeframe;
use App\Models\Instrument;
use App\Models\RiskSetting;
use App\Models\TradingAccount;
use App\Services\ActivityLogger;
use App\Services\MarketAnalysis\Candle;
use App\Services\MarketAnalysis\CandleChart;
use App\Services\MarketAnalysis\CandleCsvParser;
use App\Services\MarketAnalysis\MarketAnalysisService;
use App\Services\MarketAnalysis\MarketAnalyzer;
use App\Services\MarketAnalysis\MarketDataService;
use App\Services\MarketAnalysis\PositionSizer;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use InvalidArgumentException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;

/**
 * Market analysis: support/resistance zones, breakout and retest history,
 * trend, rule-based setup ideas and a TP/SL + lot size planner.
 *
 * Decision support only. Nothing on this page can place, modify or close a
 * trade; every idea is shown with its reasons for the trader to judge.
 */
#[Layout('components.layouts.app')]
#[Title('Market Analysis')]
class Index extends Component
{
    use WithFileUploads;

    #[Url]
    public string $symbol = '';

    #[Url(as: 'tf')]
    public string $timeframe = '';

    #[Url(as: 'sens')]
    public string $sensitivity = 'normal';

    // Trade planner
    public string $direction = 'buy';

    public string $entry = '';

    public string $stopLoss = '';

    public string $takeProfit = '';

    public ?int $accountId = null;

    public string $balance = '';

    public string $riskPercent = '1';

    public string $conversionRate = '';

    // CSV upload
    /** @var TemporaryUploadedFile|null */
    public $csvFile = null;

    public string $csvSymbol = '';

    public string $csvTimeframe = 'H1';

    public string $csvOffsetHours = '0';

    // MT5 bridge watchlist
    public ?int $watchAccountId = null;

    public string $watchSymbols = '';

    /** @var list<string> */
    public array $watchTimeframes = ['H1', 'H4', 'D1'];

    public function mount(MarketDataService $data): void
    {
        $series = $data->series(Auth::user());
        if (($this->symbol === '' || Timeframe::tryFrom($this->timeframe) === null) && $series->isNotEmpty()) {
            $this->symbol = $series->first()->symbol;
            $this->timeframe = $series->first()->timeframe;
        }

        $account = TradingAccount::query()->where('is_active', true)->orderBy('name')->first();
        $this->accountId = $account?->id;
        $this->balance = $account ? (string) ($account->current_balance ?? $account->initial_balance) : '';
        $risk = RiskSetting::query()->whereNull('trading_account_id')->value('max_risk_per_trade_percent');
        $this->riskPercent = $risk !== null ? rtrim(rtrim((string) $risk, '0'), '.') : '1';

        $mt5 = $this->mt5Accounts()->first();
        if ($mt5) {
            $this->loadWatchlist($mt5);
        }
    }

    public function selectSeries(string $symbol, string $timeframe): void
    {
        $this->symbol = MarketDataService::normaliseSymbol($symbol);
        $this->timeframe = Timeframe::tryFrom($timeframe)?->value ?? 'H1';
        $this->resetPlan();
    }

    public function updatedSensitivity(): void
    {
        if (! array_key_exists($this->sensitivity, MarketAnalyzer::SENSITIVITY)) {
            $this->sensitivity = 'normal';
        }
    }

    public function updatedAccountId(): void
    {
        $account = $this->accountId ? TradingAccount::query()->find($this->accountId) : null;
        if ($account) {
            $this->balance = (string) ($account->current_balance ?? $account->initial_balance);
        }
    }

    /** Copy a suggested idea into the planner. */
    public function useSetup(int $index, MarketAnalysisService $service): void
    {
        $setup = $this->analysis($service)['analysis']['setups'][$index] ?? null;
        if ($setup === null) {
            return;
        }
        $this->direction = $setup['direction'];
        $this->entry = $this->price($setup['entry']);
        $this->stopLoss = $this->price($setup['stop_loss']);
        $this->takeProfit = $this->price($setup['targets'][0]['price']);
    }

    /** Put a level / price into one planner field. */
    public function setPlanPrice(string $field, string $price): void
    {
        if (! in_array($field, ['entry', 'stopLoss', 'takeProfit'], true) || ! preg_match('/^\d{1,12}(\.\d{1,10})?$/', $price)) {
            return;
        }
        $this->{$field} = $price;
    }

    public function useLastPrice(MarketAnalysisService $service): void
    {
        $analysis = $this->analysis($service)['analysis'];
        if ($analysis['ready'] ?? false) {
            $this->entry = $this->price($analysis['last_close']);
        }
    }

    public function resetPlan(): void
    {
        $this->reset('entry', 'stopLoss', 'takeProfit', 'conversionRate');
        $this->direction = 'buy';
    }

    public function importCsv(CandleCsvParser $parser, MarketDataService $data, ActivityLogger $logger): void
    {
        $maxKb = (int) config('tradepilot.analysis.csv_max_kb', 4096);
        $this->csvSymbol = MarketDataService::normaliseSymbol($this->csvSymbol);
        $this->validate([
            'csvFile' => ['required', 'file', "max:{$maxKb}", 'mimes:csv,txt,tsv'],
            'csvSymbol' => ['required', 'string', 'max:30', 'regex:'.MarketDataService::SYMBOL_PATTERN],
            'csvTimeframe' => ['required', Rule::enum(Timeframe::class)],
            'csvOffsetHours' => ['required', 'numeric', 'between:-14,14'],
        ], [], ['csvFile' => 'CSV file', 'csvSymbol' => 'symbol', 'csvTimeframe' => 'timeframe', 'csvOffsetHours' => 'time offset']);

        try {
            $result = $parser->parse($this->csvFile->getRealPath(), (int) round((float) $this->csvOffsetHours * 3600), (int) config('tradepilot.analysis.csv_max_rows', 5000));
        } catch (InvalidArgumentException $e) {
            $this->addError('csvFile', $e->getMessage());

            return;
        }

        if ($result['bars'] === []) {
            $this->addError('csvFile', 'No valid candles were found in the file.');

            return;
        }

        $timeframe = Timeframe::from($this->csvTimeframe);
        $data->store(Auth::id(), null, $this->csvSymbol, $timeframe, $result['bars'], 'csv');
        $logger->log('market_data.csv_imported', Auth::user(), null, ['symbol' => $this->csvSymbol, 'timeframe' => $timeframe->value, 'bars' => count($result['bars'])]);

        $skipped = $result['skipped'] > 0 ? " {$result['skipped']} invalid row(s) were skipped." : '';
        session()->flash('status', count($result['bars'])." {$this->csvSymbol} {$timeframe->value} candles imported.{$skipped}");
        $this->selectSeries($this->csvSymbol, $timeframe->value);
        $this->reset('csvFile');
    }

    public function updatedWatchAccountId(): void
    {
        $account = $this->mt5Accounts()->firstWhere('id', $this->watchAccountId);
        if ($account) {
            $this->loadWatchlist($account);
        }
    }

    public function saveWatchlist(ActivityLogger $logger): void
    {
        $account = $this->mt5Accounts()->firstWhere('id', $this->watchAccountId);
        if ($account === null) {
            $this->addError('watchAccountId', 'Choose an MT5 account connected with the bridge.');

            return;
        }

        $symbols = array_values(array_unique(array_filter(array_map(
            fn ($s) => MarketDataService::normaliseSymbol($s),
            preg_split('/[\s,;]+/', $this->watchSymbols) ?: [],
        ))));
        $max = (int) config('tradepilot.analysis.max_watchlist_symbols', 10);
        foreach ($symbols as $s) {
            if (! preg_match(MarketDataService::SYMBOL_PATTERN, $s)) {
                $this->addError('watchSymbols', "\"{$s}\" is not a valid symbol name.");

                return;
            }
        }
        if (count($symbols) > $max) {
            $this->addError('watchSymbols', "Up to {$max} symbols.");

            return;
        }
        $timeframes = array_values(array_intersect(Timeframe::values(), $this->watchTimeframes));

        $account->forceFill(['market_watchlist' => ['symbols' => $symbols, 'timeframes' => $timeframes]])->save();
        $logger->log('market_data.watchlist_updated', Auth::user(), $account, ['symbols' => $symbols, 'timeframes' => $timeframes]);
        $this->watchSymbols = implode(', ', $symbols);
        session()->flash('status', $symbols === []
            ? 'The bridge will not send price data for this account.'
            : 'Saved. The bridge sends these candles on its next run (about every 5 minutes).');
    }

    public function deleteSeries(MarketDataService $data): void
    {
        $timeframe = Timeframe::tryFrom($this->timeframe);
        if ($this->symbol === '' || $timeframe === null) {
            return;
        }
        $deleted = $data->deleteSeries(Auth::user(), $this->symbol, $timeframe);
        session()->flash('status', "{$deleted} {$this->symbol} {$timeframe->value} candles deleted.");
        $this->symbol = '';
        $this->timeframe = '';
        $this->resetPlan();
        $this->mount($data);
    }

    public function render(MarketDataService $data, MarketAnalysisService $service)
    {
        $user = Auth::user();
        $series = $data->series($user);
        $result = $this->analysis($service);
        $analysis = $result['analysis'];
        $plan = ['entry' => $this->numberOrNull($this->entry), 'stop_loss' => $this->numberOrNull($this->stopLoss), 'take_profit' => $this->numberOrNull($this->takeProfit)];

        $chart = ($analysis['ready'] ?? false)
            ? (new CandleChart)->build($result['candles'], $analysis, $plan, 90, $user->timezone ?: 'UTC')
            : null;

        $account = $this->accountId ? TradingAccount::query()->find($this->accountId) : null;
        $currency = $account?->currency ?: 'USD';
        $sizing = null;
        if ($result['instrument'] && $plan['entry'] !== null && $plan['stop_loss'] !== null && $this->balance !== '') {
            $sizing = (new PositionSizer)->size(
                $result['instrument'], $currency, $this->balance, $this->riskPercent ?: '0', $this->direction,
                $this->entry, $this->stopLoss, $this->takeProfit ?: null, $this->conversionRate ?: null,
            );
        }

        return view('livewire.pages.analysis.index', [
            'series' => $series,
            'analysis' => $analysis,
            'chart' => $chart,
            'instrument' => $result['instrument'],
            'minRr' => $result['min_rr'],
            'accounts' => TradingAccount::query()->where('is_active', true)->orderBy('name')->get(),
            'mt5Accounts' => $this->mt5Accounts(),
            'currency' => $currency,
            'sizing' => $sizing,
            'timeframes' => Timeframe::cases(),
            'journalUrl' => $this->journalUrl($sizing),
        ]);
    }

    /**
     * @return array{analysis: array<string, mixed>, candles: list<Candle>, instrument: ?Instrument, min_rr: float}
     */
    private function analysis(MarketAnalysisService $service): array
    {
        $timeframe = Timeframe::tryFrom($this->timeframe);
        if ($this->symbol === '' || $timeframe === null) {
            return ['analysis' => ['ready' => false, 'candles' => 0], 'candles' => [], 'instrument' => null, 'min_rr' => 1.5];
        }

        return $service->analyze(Auth::user(), $this->symbol, $timeframe, $this->sensitivity);
    }

    /**
     * @return Collection<int, TradingAccount>
     */
    private function mt5Accounts()
    {
        return TradingAccount::query()->where('connector', ConnectorType::Mt5)->where('is_active', true)->orderBy('name')->get();
    }

    private function loadWatchlist(TradingAccount $account): void
    {
        $this->watchAccountId = $account->id;
        $this->watchSymbols = implode(', ', $account->market_watchlist['symbols'] ?? []);
        $this->watchTimeframes = $account->market_watchlist['timeframes'] ?? ['H1', 'H4', 'D1'];
    }

    /**
     * Prefilled "record this trade" link, used after the trader placed the
     * trade themselves in MT5.
     *
     * @param  array<string, mixed>|null  $sizing
     */
    private function journalUrl(?array $sizing): ?string
    {
        if ($this->symbol === '' || $this->numberOrNull($this->entry) === null) {
            return null;
        }

        return route('journal.create', array_filter([
            'symbol' => $this->symbol,
            'direction' => $this->direction,
            'open_price' => $this->entry,
            'stop_loss' => $this->stopLoss,
            'take_profit' => $this->takeProfit,
            'volume' => ($sizing['lots'] ?? '0') !== '0' ? ($sizing['lots'] ?? null) : null,
        ]));
    }

    private function numberOrNull(string $value): ?float
    {
        return preg_match('/^\d{1,12}(\.\d{1,10})?$/', trim($value)) ? (float) $value : null;
    }

    private function price(float|int|string $value): string
    {
        $s = number_format((float) $value, 10, '.', '');

        return rtrim(rtrim($s, '0'), '.');
    }
}
