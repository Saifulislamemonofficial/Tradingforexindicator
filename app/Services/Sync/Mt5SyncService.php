<?php

namespace App\Services\Sync;

use App\Enums\ConnectionStatus;
use App\Models\BrokerRawDeal;
use App\Models\BrokerSyncRun;
use App\Models\TradingAccount;
use App\Services\ActivityLogger;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Applies one push from the read-only MT5 bridge (Python service or MQL5 EA):
 * account snapshot, raw deals and open positions. Everything for one push
 * runs in a single transaction and is recorded as a BrokerSyncRun.
 *
 * The bridge can only write data for the single account its token belongs
 * to, and only after the reported login/server match that account.
 */
class Mt5SyncService
{
    public function __construct(
        private readonly PositionBuilder $builder,
        private readonly ActivityLogger $logger,
    ) {}

    /**
     * @param  array<string, mixed>  $payload  validated request body
     */
    public function push(TradingAccount $account, array $payload): BrokerSyncRun
    {
        $this->assertSameAccount($account, $payload['account']);

        $run = $this->startRun($account, ($payload['trigger'] ?? 'auto') === 'manual' ? 'manual' : 'auto');
        $offset = (int) ($payload['account']['utc_offset_seconds'] ?? 0);

        try {
            DB::transaction(function () use ($account, $payload, $run, $offset) {
                $this->applySnapshot($account, $payload['account'], $payload['bridge'] ?? []);

                $positionIds = [];
                foreach ($payload['deals'] ?? [] as $item) {
                    $deal = DealData::fromPayload($item, $offset);
                    $run->received++;

                    $inserted = BrokerRawDeal::query()->insertOrIgnore([[
                        'user_id' => $account->user_id,
                        'trading_account_id' => $account->id,
                        'broker_sync_run_id' => $run->id,
                        'deal_ticket' => $deal->ticket,
                        'order_ticket' => $deal->order,
                        'position_id' => $deal->positionId,
                        'symbol' => $deal->symbol,
                        'type' => $deal->type,
                        'entry' => $deal->entry,
                        'volume' => $deal->volume,
                        'price' => $deal->price,
                        'profit' => $deal->profit,
                        'commission' => $deal->commission,
                        'swap' => $deal->swap,
                        'fee' => $deal->fee,
                        'stop_loss' => $deal->stopLoss,
                        'take_profit' => $deal->takeProfit,
                        'magic' => $deal->magic,
                        'comment' => $deal->comment,
                        'executed_at' => $deal->executedAt,
                        'payload' => json_encode($deal->raw, JSON_THROW_ON_ERROR),
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]]);

                    if ($inserted === 0) {
                        $run->skipped++; // already stored: duplicate deal ticket

                        continue;
                    }

                    if ($deal->positionId !== null && in_array($deal->type, BrokerRawDeal::TRADE_TYPES, true)) {
                        $positionIds[$deal->positionId] = true;
                    }
                }

                foreach (array_keys($positionIds) as $positionId) {
                    $this->count($run, $this->builder->build($account, (string) $positionId));
                }

                foreach ($payload['positions'] ?? [] as $position) {
                    $this->count($run, $this->builder->applyOpenPosition($account, $position, $offset));
                }

                foreach ($this->builder->warnings as $warning) {
                    $run->addWarning($warning);
                }
                $this->builder->warnings = [];

                $account->forceFill([
                    'last_synced_at' => now(),
                    'last_sync_error' => null,
                    'sync_requested_at' => $account->sync_requested_at && $account->sync_requested_at->lte($run->started_at) ? null : $account->sync_requested_at,
                ])->save();

                $this->finish($run, $run->warnings ? BrokerSyncRun::STATUS_PARTIAL : BrokerSyncRun::STATUS_SUCCESS);
            });
        } catch (Throwable $e) {
            $this->fail($account, $run, 'Sync failed while saving data. Nothing from this batch was saved.');
            report($e);

            throw $e;
        }

        return $run;
    }

    /**
     * Errors reported by the bridge itself (terminal not logged in, network...).
     */
    public function reportBridgeError(TradingAccount $account, string $message): BrokerSyncRun
    {
        $run = $this->startRun($account, 'auto');
        $this->fail($account, $run, 'Bridge error: '.mb_substr(strip_tags($message), 0, 400));
        $this->logger->log('sync.bridge_error', $account->user, $account);

        return $run;
    }

    /**
     * @return array<string, mixed>
     */
    public function status(TradingAccount $account): array
    {
        $lastDeal = BrokerRawDeal::query()->ownedBy($account->user_id)
            ->where('trading_account_id', $account->id)->max('executed_at');

        $account->forceFill(['last_heartbeat_at' => now()])->saveQuietly();

        return [
            'account' => $account->account_number,
            'server' => $account->server,
            'connection_status' => $account->connection_status->value,
            'last_synced_at' => $account->last_synced_at?->toIso8601String(),
            'last_deal_at' => $lastDeal ? CarbonImmutable::parse($lastDeal, 'UTC')->toIso8601String() : null,
            'sync_requested' => $account->sync_requested_at !== null,
            'history_days_default' => (int) config('tradepilot.mt5_bridge.initial_history_days', 365),
            'server_time' => now()->toIso8601String(),
            // Price data for market analysis (closed candles only), chosen by the user in TradePilot.
            'market_data' => [
                'endpoint' => '/api/v1/market/candles',
                'symbols' => array_values($account->market_watchlist['symbols'] ?? []),
                'timeframes' => array_values($account->market_watchlist['timeframes'] ?? []),
                'candles' => (int) config('tradepilot.analysis.bridge_candles', 300),
                'interval_seconds' => (int) config('tradepilot.analysis.bridge_interval_seconds', 300),
            ],
        ];
    }

    /**
     * The token alone is not enough: the terminal must report the same login
     * and server as the account the token was issued for (prevents a bridge
     * pointed at a different account from mixing data).
     *
     * @param  array<string, mixed>  $snapshot
     */
    private function assertSameAccount(TradingAccount $account, array $snapshot): void
    {
        $login = trim((string) $snapshot['login']);
        $server = trim((string) ($snapshot['server'] ?? ''));

        $message = null;
        if ($login !== trim($account->account_number)) {
            $message = "The terminal is logged in to account {$login}, but this token belongs to account {$account->account_number}.";
        } elseif ($account->server !== '' && $server !== '' && strcasecmp($server, $account->server) !== 0) {
            $message = "The terminal is on server {$server}, but this account is set to {$account->server}.";
        }

        if ($message !== null) {
            $this->fail($account, $this->startRun($account, 'auto'), $message);

            throw ValidationException::withMessages(['account.login' => $message]);
        }
    }

    /**
     * @param  array<string, mixed>  $snapshot
     * @param  array<string, mixed>  $bridge
     */
    private function applySnapshot(TradingAccount $account, array $snapshot, array $bridge): void
    {
        $firstConnect = $account->connection_status !== ConnectionStatus::Connected;

        $account->forceFill([
            'server' => $account->server !== '' ? $account->server : trim((string) ($snapshot['server'] ?? '')),
            'current_balance' => Num::dec($snapshot['balance'], 2),
            'current_equity' => Num::dec($snapshot['equity'], 2),
            'leverage' => $snapshot['leverage'] ?? $account->leverage,
            'connection_status' => ConnectionStatus::Connected,
            'connected_at' => $firstConnect ? now() : $account->connected_at,
            'last_heartbeat_at' => now(),
            'bridge_type' => in_array($bridge['type'] ?? null, ['python', 'mql5_ea'], true) ? $bridge['type'] : $account->bridge_type,
            'bridge_version' => isset($bridge['version']) ? mb_substr((string) $bridge['version'], 0, 30) : $account->bridge_version,
        ])->save();

        if ($firstConnect) {
            $this->logger->log('sync.connected', $account->user, $account, ['bridge' => $account->bridge_type]);
        }
    }

    private function startRun(TradingAccount $account, string $trigger): BrokerSyncRun
    {
        $run = new BrokerSyncRun([
            'trading_account_id' => $account->id,
            'source' => 'mt5_bridge',
            'trigger' => $trigger,
            'status' => BrokerSyncRun::STATUS_RUNNING,
            'started_at' => now(),
        ]);
        $run->user_id = $account->user_id;
        $run->save();

        return $run;
    }

    private function count(BrokerSyncRun $run, string $result): void
    {
        match ($result) {
            PositionBuilder::RESULT_CREATED => $run->created++,
            PositionBuilder::RESULT_UPDATED => $run->updated++,
            default => null,
        };
    }

    private function finish(BrokerSyncRun $run, string $status, ?string $message = null): void
    {
        $run->forceFill(['status' => $status, 'message' => $message, 'finished_at' => now()])->save();
    }

    private function fail(TradingAccount $account, BrokerSyncRun $run, string $message): void
    {
        // Runs outside the failed transaction so the error is always recorded.
        $run->refresh();
        $run->forceFill(['received' => 0, 'created' => 0, 'updated' => 0, 'skipped' => 0]);
        $this->finish($run, BrokerSyncRun::STATUS_FAILED, $message);
        $account->forceFill(['connection_status' => ConnectionStatus::Error, 'last_sync_error' => mb_substr($message, 0, 500)])->save();
    }
}
