<?php

namespace Tests\Feature\Deployment;

use App\Models\User;
use App\Services\PlatformSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Tests\TestCase;

class ProductionCheckTest extends TestCase
{
    use RefreshDatabase;

    private function runCheck(): array
    {
        $code = Artisan::call('tradepilot:production-check');
        $lines = collect(explode("\n", Artisan::output()))
            ->mapWithKeys(fn ($l) => preg_match('/\|\s*(OK|FAIL)\s*\|\s*([^|]+?)\s*\|/', $l, $m) ? [$m[2] => $m[1]] : []);

        return [$code, $lines->all()];
    }

    public function test_a_development_setup_fails_the_check(): void
    {
        User::factory()->create(['email' => 'demo@tradepilot.test']);
        [$code, $checks] = $this->runCheck();

        $this->assertSame(1, $code);
        $this->assertSame('FAIL', $checks['APP_ENV is production']);
        $this->assertSame('FAIL', $checks['No demo accounts']);
        $this->assertSame('FAIL', $checks['At least one admin']);
    }

    public function test_a_live_configuration_passes_the_application_checks(): void
    {
        $this->app['env'] = 'production';
        config([
            'app.debug' => false, 'app.url' => 'https://tradepilot.example', 'session.secure' => true,
            'queue.default' => 'database', 'mail.default' => 'smtp', 'mail.from.address' => 'billing@tradepilot.example',
            'logging.default' => 'single', 'logging.channels.single.level' => 'warning',
        ]);
        $admin = User::factory()->create(['email' => 'owner@tradepilot.example']);
        $admin->forceFill(['is_admin' => true])->save();
        $settings = app(PlatformSettings::class);
        $settings->set('support_email', 'help@tradepilot.example');
        $methods = PlatformSettings::defaults()['payment_methods'];
        $methods[0] = ['enabled' => true, 'account' => '01711-000111'] + $methods[0];
        $settings->set('payment_methods', $methods);

        [, $checks] = $this->runCheck();
        $this->app['env'] = 'testing';

        unset($checks['Database is MySQL/MariaDB']); // the test suite runs on SQLite
        $this->assertSame([], array_keys(array_filter($checks, fn ($s) => $s !== 'OK')));
    }
}
