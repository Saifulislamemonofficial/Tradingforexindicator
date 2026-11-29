<?php

namespace App\Models\Concerns;

use App\Exceptions\TenantViolationException;
use App\Models\Scopes\OwnedByAuthenticatedUserScope;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Auth;

/**
 * Multi-tenant ownership for user-owned models.
 *
 * Layers of protection:
 *  1. Global scope limits queries to the authenticated user's rows.
 *  2. `user_id` is filled from the authenticated user on create and is
 *     required; it can never be changed afterwards.
 *  3. Foreign keys listed in tenantRelations() must point to rows owned by
 *     the same user (e.g. a trade cannot reference another user's account).
 *  4. Policies (App\Policies) authorise every action by ownership.
 *
 * @mixin Model
 */
trait BelongsToUser
{
    public static function bootBelongsToUser(): void
    {
        static::addGlobalScope(new OwnedByAuthenticatedUserScope);

        static::creating(function (Model $model) {
            if (empty($model->user_id) && Auth::check()) {
                $model->user_id = Auth::id();
            }

            if (empty($model->user_id) && $model->requiresOwner()) {
                throw new TenantViolationException('A '.class_basename($model).' must belong to a user.');
            }
        });

        static::updating(function (Model $model) {
            if ($model->isDirty('user_id')) {
                throw new TenantViolationException('The owner of a '.class_basename($model).' cannot be changed.');
            }
        });

        static::saving(fn (Model $model) => $model->assertRelatedRecordsShareOwner());
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Explicit owner filter for jobs/console code (bypasses the auth-based scope).
     */
    public function scopeOwnedBy(Builder $query, User|int $user): Builder
    {
        return $query->withoutGlobalScope(OwnedByAuthenticatedUserScope::class)
            ->where($this->qualifyColumn('user_id'), $user instanceof User ? $user->getKey() : $user);
    }

    public function isOwnedBy(?User $user): bool
    {
        return $user !== null && (int) $this->user_id === (int) $user->getKey();
    }

    /**
     * Foreign key => model class that must belong to the same user.
     *
     * @return array<string, class-string<Model>>
     */
    public function tenantRelations(): array
    {
        return [];
    }

    public function requiresOwner(): bool
    {
        return true;
    }

    protected function assertRelatedRecordsShareOwner(): void
    {
        foreach ($this->tenantRelations() as $foreignKey => $class) {
            $id = $this->getAttribute($foreignKey);
            if ($id === null || (! $this->isDirty($foreignKey) && $this->exists)) {
                continue;
            }

            $ownerId = $class::query()
                ->withoutGlobalScopes()
                ->whereKey($id)
                ->value('user_id');

            if ($ownerId === null || (int) $ownerId !== (int) $this->user_id) {
                throw new TenantViolationException(
                    class_basename($this)." cannot reference a {$foreignKey} owned by another user."
                );
            }
        }
    }
}
