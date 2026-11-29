<?php

namespace App\Livewire\Admin\Concerns;

/**
 * Re-checks admin access on every Livewire request (initial render and
 * every update), not only on the page route.
 */
trait RequiresAdmin
{
    public function bootRequiresAdmin(): void
    {
        $user = auth()->user();
        abort_unless($user !== null && $user->is_admin && ! $user->isSuspended(), 404);
    }
}
