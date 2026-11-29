<?php

namespace App\Services\Trading;

use App\Models\TradingStrategy;
use App\Models\User;
use App\Services\ActivityLogger;
use Illuminate\Support\Facades\DB;

/**
 * Custom strategy management. Deleting is a soft delete: trades keep their
 * strategy so past statistics stay correct, and the strategy can be restored.
 */
class TradingStrategyService
{
    public function __construct(private readonly ActivityLogger $logger) {}

    /**
     * @param  array<string, mixed>  $data  validated StrategyForm payload
     */
    public function save(User $user, array $data, ?TradingStrategy $strategy = null): TradingStrategy
    {
        return DB::transaction(function () use ($user, $data, $strategy) {
            $strategy ??= new TradingStrategy;
            $strategy->user_id ??= $user->getKey();
            $isNew = ! $strategy->exists;
            $strategy->fill($data)->save();

            $this->logger->log($isNew ? 'strategy.created' : 'strategy.updated', $user, $strategy, ['name' => $strategy->name]);

            return $strategy;
        });
    }

    public function setActive(User $user, TradingStrategy $strategy, bool $active): void
    {
        $strategy->forceFill(['is_active' => $active])->save();
        $this->logger->log($active ? 'strategy.activated' : 'strategy.archived', $user, $strategy, ['name' => $strategy->name]);
    }

    public function delete(User $user, TradingStrategy $strategy): void
    {
        DB::transaction(function () use ($user, $strategy) {
            $strategy->delete();
            $this->logger->log('strategy.deleted', $user, $strategy, ['name' => $strategy->name, 'trades' => $strategy->trades()->count()]);
        });
    }

    public function restore(User $user, TradingStrategy $strategy): void
    {
        $strategy->restore();
        $this->logger->log('strategy.restored', $user, $strategy, ['name' => $strategy->name]);
    }
}
