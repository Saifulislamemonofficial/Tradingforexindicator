<?php

namespace App\Models\Scopes;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;
use Illuminate\Support\Facades\Auth;

/**
 * Row-level tenancy: while a user is authenticated, tenant models only ever
 * return that user's rows. Background jobs and console commands have no
 * authenticated user, so they must scope explicitly with ->ownedBy($user).
 */
class OwnedByAuthenticatedUserScope implements Scope
{
    public function apply(Builder $builder, Model $model): void
    {
        if (Auth::check()) {
            $builder->where($model->qualifyColumn('user_id'), Auth::id());
        }
    }
}
