<?php

namespace App\Providers;

use App\Http\Middleware\EnsureUserIsAdmin;
use App\Listeners\RecordAuthenticationActivity;
use App\Services\Brokers\ConnectorRegistry;
use App\Services\PlatformSettings;
use App\Support\Navigation;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;
use Livewire\Livewire;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(Navigation::class, fn () => Navigation::fromConfig());
        $this->app->singleton(ConnectorRegistry::class);
        $this->app->scoped(PlatformSettings::class);
    }

    public function boot(): void
    {
        Livewire::addPersistentMiddleware([EnsureUserIsAdmin::class]);
        // Catch lazy loading, silently discarded attributes and missing
        // attributes during development and tests.
        Model::shouldBeStrict(! $this->app->isProduction());

        Password::defaults(function () {
            $rule = Password::min(10)->letters()->mixedCase()->numbers();

            return $this->app->isProduction() ? $rule->uncompromised() : $rule;
        });

        Event::subscribe(RecordAuthenticationActivity::class);

        // MT5 bridge: coarse per-IP limit before authentication (slows token guessing)...
        // Report generation is heavier than a page view.
        RateLimiter::for('payments', fn (Request $request) => Limit::perHour(10)->by('user:'.($request->user()?->getAuthIdentifier() ?? $request->ip())));
        RateLimiter::for('exports', fn (Request $request) => Limit::perMinute(20)->by('user:'.($request->user()?->getAuthIdentifier() ?? $request->ip())));

        RateLimiter::for('mt5-bridge-ip', fn (Request $request) => Limit::perMinute(120)->by('ip:'.$request->ip()));

        // ...then a limit per account (token), falling back to the IP.
        RateLimiter::for('mt5-bridge', function (Request $request) {
            $account = $request->attributes->get('trading_account');

            return Limit::perMinute((int) config('tradepilot.mt5_bridge.requests_per_minute', 30))
                ->by($account ? 'account:'.$account->id : 'ip:'.$request->ip());
        });
    }
}
