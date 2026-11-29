<?php

namespace App\Policies;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/**
 * Base policy for tenant-owned models: a user may only act on their own
 * records. Every check compares the record's user_id with the acting user,
 * independent of the global query scope (defence in depth).
 */
abstract class OwnedResourcePolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, Model $model): bool
    {
        return $this->owns($user, $model);
    }

    public function create(User $user): bool
    {
        return $user->hasVerifiedEmail();
    }

    public function update(User $user, Model $model): bool
    {
        return $this->owns($user, $model);
    }

    public function delete(User $user, Model $model): bool
    {
        return $this->owns($user, $model);
    }

    public function restore(User $user, Model $model): bool
    {
        return $this->owns($user, $model);
    }

    public function forceDelete(User $user, Model $model): bool
    {
        return $this->owns($user, $model);
    }

    protected function owns(User $user, Model $model): bool
    {
        return $model->getAttribute('user_id') !== null
            && (int) $model->getAttribute('user_id') === (int) $user->getKey();
    }
}
