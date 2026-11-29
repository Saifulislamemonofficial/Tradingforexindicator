<?php

namespace App\Policies;

use App\Models\Broker;
use App\Models\User;

/**
 * The broker catalogue is global: everyone can read it, only admins change it.
 */
class BrokerPolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, Broker $broker): bool
    {
        return true;
    }

    public function create(User $user): bool
    {
        return (bool) $user->is_admin;
    }

    public function update(User $user, Broker $broker): bool
    {
        return (bool) $user->is_admin;
    }

    public function delete(User $user, Broker $broker): bool
    {
        return (bool) $user->is_admin;
    }
}
