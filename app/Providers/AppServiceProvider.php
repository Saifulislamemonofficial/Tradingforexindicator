<?php

namespace App\Providers;

use App\Listeners\RecordAuthenticationActivity;
use App\Services\Brokers\ConnectorRegistry;
use App\Support\Navigation;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(Navigation::class, fn () => Navigation::fromConfig());
        $this->app->singleton(ConnectorRegistry::class);
    }

    public function boot(): void
    {
        // Catch lazy loading, silently discarded attributes and missing
        // attributes during development and tests.
        Model::shouldBeStrict(! $this->app->isProduction());

        Password::defaults(function () {
            $rule = Password::min(10)->letters()->mixedCase()->numbers();

            return $this->app->isProduction() ? $rule->uncompromised() : $rule;
        });

        Event::subscribe(RecordAuthenticationActivity::class);
    }
}
