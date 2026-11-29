<?php

namespace App\Services;

use App\Enums\ConnectionStatus;
use App\Enums\ConnectorType;
use App\Models\TradingAccount;
use App\Models\User;
use App\Services\Brokers\ConnectorRegistry;
use App\Services\Brokers\Data\ConnectionResult;
use Illuminate\Support\Facades\DB;

/**
 * Account management use cases. Authorisation happens in the calling
 * component (policies); this service enforces data rules, wraps writes in
 * transactions and records the audit trail.
 */
class TradingAccountService
{
    public function __construct(
        private readonly ConnectorRegistry $connectors,
        private readonly ActivityLogger $logger,
    ) {}

    /**
     * Create an account. If the same account (broker + number + server) was
     * deleted earlier, it is restored with its history instead of duplicated.
     *
     * @param  array<string, mixed>  $data
     */
    public function create(User $user, array $data): TradingAccount
    {
        return DB::transaction(function () use ($user, $data) {
            $data['current_balance'] = $this->blankTo($data['current_balance'] ?? null, $data['initial_balance']);
            $data['current_equity'] = $this->blankTo($data['current_equity'] ?? null, $data['current_balance']);
            $data['server'] = (string) ($data['server'] ?? '');

            $trashed = TradingAccount::onlyTrashed()->ownedBy($user)
                ->where('broker_id', $data['broker_id'])
                ->where('account_number', $data['account_number'])
                ->where('server', $data['server'])
                ->first();

            if ($trashed) {
                $trashed->restore();
                $trashed->fill($data);
                $trashed->connection_status = $trashed->connector === ConnectorType::Csv ? ConnectionStatus::Manual : ConnectionStatus::NotConnected;
                $trashed->save();
                $this->logger->log('account.restored', $user, $trashed);

                return $trashed;
            }

            $account = new TradingAccount($data);
            $account->user_id = $user->getKey();
            $account->save();

            $this->logger->log('account.created', $user, $account, ['broker_id' => $account->broker_id, 'connector' => $account->connector->value]);

            return $account;
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(TradingAccount $account, array $data): TradingAccount
    {
        return DB::transaction(function () use ($account, $data) {
            // Balances of an automatically synced account come from the broker.
            if ($account->connection_status === ConnectionStatus::Connected && $account->isAutomatic()) {
                unset($data['current_balance'], $data['current_equity']);
            }

            $data['server'] = (string) ($data['server'] ?? '');
            $account->fill($data);
            $connectorChanged = $account->isDirty('connector');
            $changed = array_keys($account->getDirty());

            if ($connectorChanged) {
                // Switching data source invalidates any issued bridge token.
                $account->forceFill([
                    'sync_token_hash' => null,
                    'sync_token_issued_at' => null,
                    'connection_status' => $account->connector === ConnectorType::Csv ? ConnectionStatus::Manual : ConnectionStatus::NotConnected,
                ]);
            }

            $account->save();

            if ($changed !== []) {
                $this->logger->log('account.updated', $account->user, $account, ['fields' => $changed]);
            }

            return $account;
        });
    }

    public function connect(TradingAccount $account): ConnectionResult
    {
        return DB::transaction(function () use ($account) {
            $result = $this->connectors->for($account)->connect($account);
            $this->logger->log('account.connect', $account->user, $account, ['connector' => $account->connector->value]);

            return $result;
        });
    }

    /**
     * Revoke access but keep the account and all of its history.
     */
    public function disconnect(TradingAccount $account): void
    {
        DB::transaction(function () use ($account) {
            $this->connectors->get($account->connector)->disconnect($account);
            $this->logger->log('account.disconnected', $account->user, $account);
        });
    }

    /**
     * Soft delete: revokes access and hides the account and its trades.
     * Re-adding the same account restores it.
     */
    public function delete(TradingAccount $account): void
    {
        DB::transaction(function () use ($account) {
            $account->forceFill(['sync_token_hash' => null, 'sync_token_issued_at' => null, 'connection_status' => ConnectionStatus::Disconnected, 'disconnected_at' => now()])->save();
            $account->delete();
            $this->logger->log('account.deleted', $account->user, $account);
        });
    }

    private function blankTo(mixed $value, mixed $fallback): string
    {
        return ($value === null || $value === '') ? (string) $fallback : (string) $value;
    }
}
