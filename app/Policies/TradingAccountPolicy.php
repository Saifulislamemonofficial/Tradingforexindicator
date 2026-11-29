<?php

namespace App\Policies;

use App\Models\TradingAccount;
use App\Models\User;

/**
 * Ownership rules for trading accounts, plus the plan's account limit.
 */
class TradingAccountPolicy extends OwnedResourcePolicy
{
    public function create(User $user): bool
    {
        if (! parent::create($user)) {
            return false;
        }

        $limit = $user->planLimit('trading_accounts');

        return $limit === null
            || TradingAccount::query()->ownedBy($user)->count() < (int) $limit;
    }
}
