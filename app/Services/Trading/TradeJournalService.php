<?php

namespace App\Services\Trading;

use App\Enums\TradeDirection;
use App\Enums\TradeSource;
use App\Enums\TradeStatus;
use App\Models\Instrument;
use App\Models\Trade;
use App\Models\TradeScreenshot;
use App\Models\TradingAccount;
use App\Models\TradingStrategy;
use App\Models\User;
use App\Services\ActivityLogger;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Creates and updates manual journal trades. All money values are derived
 * by TradeCalculator from the instrument specification, unless the user
 * enters the broker-reported gross profit or a manual risk amount.
 */
class TradeJournalService
{
    public function __construct(
        private readonly TradeCalculator $calculator,
        private readonly ActivityLogger $logger,
    ) {}

    /**
     * @param  array<string, mixed>  $data  validated TradeForm payload
     * @param  list<UploadedFile>  $screenshots
     */
    public function save(User $user, array $data, ?Trade $trade = null, array $screenshots = []): Trade
    {
        return DB::transaction(function () use ($user, $data, $trade, $screenshots) {
            /** @var TradingAccount $account */
            $account = TradingAccount::query()->ownedBy($user)->findOrFail($data['trading_account_id']);
            $instrument = Instrument::resolveFor($user, $data['symbol']);

            if ($instrument === null) {
                throw ValidationException::withMessages(['form.symbol' => 'Unknown symbol. Add its contract specification on the Instruments page first.']);
            }

            $status = TradeStatus::from($data['status']);
            $closed = $status === TradeStatus::Closed;

            $calc = $this->calculator->calculate(new TradeInput(
                direction: TradeDirection::from($data['direction']),
                volume: $data['volume'],
                entryPrice: $data['open_price'],
                exitPrice: $closed ? $data['close_price'] : null,
                stopLoss: $data['stop_loss'] ?: null,
                takeProfit: $data['take_profit'] ?: null,
                commission: $closed ? ($data['commission'] ?: '0') : '0',
                swap: $closed ? ($data['swap'] ?: '0') : '0',
                conversionRate: $data['conversion_rate'] ?: null,
                grossProfitOverride: $closed ? ($data['gross_profit'] ?: null) : null,
                riskAmountOverride: $data['risk_amount'] ?: null,
            ), $instrument, $account->currency);

            if ($closed && $calc->grossProfit === null) {
                throw ValidationException::withMessages(['form.conversion_rate' => $calc->warnings[0] ?? 'Profit could not be calculated.']);
            }

            $trade ??= new Trade(['source' => TradeSource::Manual]);
            $trade->user_id ??= $user->getKey();

            $trade->fill([
                'trading_account_id' => $account->id,
                'instrument_id' => $instrument->id,
                'broker_ticket' => $data['broker_ticket'] ?: ($trade->broker_ticket ?: 'M-'.Str::upper((string) Str::ulid())),
                'symbol' => strtoupper($data['symbol']),
                'asset_class' => $instrument->asset_class,
                'direction' => $data['direction'],
                'status' => $status,
                'volume' => $data['volume'],
                'open_price' => $data['open_price'],
                'close_price' => $closed ? $data['close_price'] : null,
                'stop_loss' => $data['stop_loss'] ?: null,
                'take_profit' => $data['take_profit'] ?: null,
                'opened_at' => $data['opened_at'],
                'closed_at' => $closed ? $data['closed_at'] : null,
                'conversion_rate' => $data['conversion_rate'] ?: null,
                'profit' => $closed ? $calc->grossProfit : '0',
                'commission' => $closed ? ($data['commission'] ?: '0') : '0',
                'swap' => $closed ? ($data['swap'] ?: '0') : '0',
                'risk_amount' => $calc->riskAmount,
                'pips' => $closed ? $calc->pips : null,
            ] + $this->journalAttributes($user, $data));

            $isNew = ! $trade->exists;
            $trade->save();

            foreach ($screenshots as $file) {
                $this->storeScreenshot($user, $trade, $file);
            }

            $this->logger->log($isNew ? 'trade.created' : 'trade.updated', $user, $trade, ['symbol' => $trade->symbol]);

            return $trade;
        });
    }

    /**
     * Updates only the journal and psychology fields of any trade (manual,
     * MT5 or CSV). Execution data and P&L are left exactly as they are.
     *
     * @param  array<string, mixed>  $data  validated TradeJournalForm payload
     */
    public function saveJournal(User $user, Trade $trade, array $data): Trade
    {
        return DB::transaction(function () use ($user, $trade, $data) {
            $trade->fill($this->journalAttributes($user, $data))->save();
            $this->logger->log('trade.journaled', $user, $trade, ['symbol' => $trade->symbol]);

            return $trade;
        });
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function journalAttributes(User $user, array $data): array
    {
        $text = fn (string $key) => ($v = trim((string) ($data[$key] ?? ''))) === '' ? null : $v;

        return [
            'trading_strategy_id' => $this->strategyId($user, $data),
            'rating' => $data['rating'] ?: null,
            'emotion' => $data['emotion'] ?: null,
            'emotion_after' => $data['emotion_after'] ?: null,
            'confidence' => $data['confidence'] ?: null,
            'followed_plan' => $data['followed_plan'],
            'mistake_tags' => $data['mistake_tags'],
            'tags' => $data['tags'],
            'entry_reason' => $text('entry_reason'),
            'exit_reason' => $text('exit_reason'),
            'mistakes' => $text('mistakes'),
            'lessons_learned' => $text('lessons_learned'),
            'personal_notes' => $text('personal_notes'),
        ];
    }

    public function storeScreenshot(User $user, Trade $trade, UploadedFile $file, string $type = 'before', ?string $caption = null): TradeScreenshot
    {
        $limit = $user->subscription?->limit('screenshots_per_trade') ?? config('tradepilot.plans.free.limits.screenshots_per_trade');
        if ($limit !== null && $trade->screenshots()->count() >= $limit) {
            throw ValidationException::withMessages(['screenshots' => "Your plan allows {$limit} screenshots per trade."]);
        }

        $path = $file->store(TradeScreenshot::directoryFor($user), 'local');

        $shot = new TradeScreenshot([
            'trade_id' => $trade->id,
            'type' => $type,
            'disk' => 'local',
            'path' => $path,
            'original_name' => Str::limit($file->getClientOriginalName(), 250, ''),
            'mime_type' => $file->getMimeType(),
            'size_bytes' => $file->getSize(),
            'caption' => $caption !== null && trim($caption) !== '' ? mb_substr(trim($caption), 0, 255) : null,
        ]);
        $shot->user_id = $user->getKey();
        $shot->save();

        return $shot;
    }

    public function delete(Trade $trade): void
    {
        DB::transaction(function () use ($trade) {
            $trade->screenshots()->get()->each->delete();
            $trade->delete();
            $this->logger->log('trade.deleted', $trade->user, $trade, ['symbol' => $trade->symbol]);
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function strategyId(User $user, array $data): ?int
    {
        $name = trim((string) ($data['new_strategy'] ?? ''));
        if ($name !== '') {
            // A deleted strategy with the same name is restored (names are unique per user).
            $strategy = TradingStrategy::query()->ownedBy($user)->withTrashed()->firstOrNew(['name' => mb_substr($name, 0, 100)]);
            if (! $strategy->exists) {
                $strategy->user_id = $user->getKey();
                $strategy->save();
            } elseif ($strategy->trashed()) {
                $strategy->restore();
            }

            return $strategy->id;
        }

        return $data['trading_strategy_id'] ? (int) $data['trading_strategy_id'] : null;
    }
}
