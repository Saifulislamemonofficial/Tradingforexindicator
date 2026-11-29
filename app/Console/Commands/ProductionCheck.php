<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\PlatformSettings;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Pre-launch checklist for a live server. Exits non-zero when a check fails,
 * so it can run in a deploy script before traffic is switched over.
 */
class ProductionCheck extends Command
{
    protected $signature = 'tradepilot:production-check';

    protected $description = 'Check that the configuration is safe for a live server';

    /** @var list<array{string, string, string}> */
    private array $rows = [];

    public function handle(PlatformSettings $settings): int
    {
        $url = (string) config('app.url');

        $this->check('APP_ENV is production', app()->isProduction(), 'Set APP_ENV=production.');
        $this->check('APP_DEBUG is off', ! config('app.debug'), 'Set APP_DEBUG=false: debug pages leak secrets.');
        $this->check('APP_KEY is set', filled(config('app.key')), 'Run php artisan key:generate once and keep the key safe.');
        $this->check('APP_URL uses https', str_starts_with($url, 'https://'), 'Serve the site over HTTPS and set APP_URL=https://...');
        $this->check('Session cookie is secure', (bool) config('session.secure'), 'Set SESSION_SECURE_COOKIE=true.');
        $this->check('Database is MySQL/MariaDB', in_array(config('database.default'), ['mysql', 'mariadb'], true), 'Use MySQL 8 or MariaDB 10.6+ in production.');
        $this->check('Database reachable', $this->databaseReachable(), 'Check the DB_* settings.');
        $this->check('Queue is not "sync"', config('queue.default') !== 'sync', 'Use QUEUE_CONNECTION=database (or redis) and run a queue worker.');
        $this->check('Mail is really sent', ! in_array(config('mail.default'), ['log', 'array'], true), 'Configure MAIL_MAILER (smtp, ses, ...) so customers get emails.');
        $this->check('Mail sender is set', ! str_ends_with((string) config('mail.from.address'), '@example.com'), 'Set MAIL_FROM_ADDRESS to your own domain.');
        $this->check('Log level is not debug', $this->logLevel() !== 'debug', 'Set LOG_LEVEL=warning (or info).');
        $this->check('No demo accounts', ! $this->demoAccountsExist(), 'Delete the @tradepilot.test demo users; never seed demo data in production.');
        $this->check('At least one admin', $this->safe(fn () => User::query()->where('is_admin', true)->exists()), 'Run php artisan tradepilot:make-admin you@example.com.');
        $this->check('Support email set', $this->safe(fn () => filled($settings->get('support_email'))), 'Set the support email in /admin/settings.');
        $this->check('Payment method configured', $this->safe(fn () => collect($settings->get('payment_methods', []))->contains(fn ($m) => ($m['enabled'] ?? false) && ! str_contains((string) ($m['account'] ?? ''), 'demo'))), 'Enable a payment method with your real account in /admin/settings.');
        $this->check('Storage is writable', is_writable(storage_path('app')) && is_writable(storage_path('logs')), 'Give the web user write access to storage/.');

        $this->table(['', 'Check', 'Fix'], $this->rows);
        $failed = collect($this->rows)->where(0, 'FAIL')->count();
        $failed === 0 ? $this->info('All checks passed.') : $this->error("{$failed} check(s) failed.");

        return $failed === 0 ? self::SUCCESS : self::FAILURE;
    }

    private function check(string $label, bool $ok, string $fix): void
    {
        $this->rows[] = [$ok ? 'OK' : 'FAIL', $label, $ok ? '' : $fix];
    }

    private function databaseReachable(): bool
    {
        return $this->safe(fn () => DB::connection()->getPdo() !== null);
    }

    private function demoAccountsExist(): bool
    {
        return $this->safe(fn () => User::query()->where('email', 'like', '%@tradepilot.test')->exists());
    }

    private function logLevel(): string
    {
        $channel = (string) config('logging.default');
        if (config("logging.channels.$channel.driver") === 'stack') {
            $channel = (string) (config("logging.channels.$channel.channels")[0] ?? 'single');
        }

        return (string) config("logging.channels.$channel.level", 'debug');
    }

    private function safe(callable $fn, bool $default = false): bool
    {
        try {
            return (bool) $fn();
        } catch (Throwable) {
            return $default;
        }
    }
}
