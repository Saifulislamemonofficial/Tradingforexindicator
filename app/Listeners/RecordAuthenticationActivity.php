<?php

namespace App\Listeners;

use App\Actions\ProvisionNewUser;
use App\Models\User;
use App\Services\ActivityLogger;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Auth\Events\Registered;
use Illuminate\Auth\Events\Verified;
use Illuminate\Events\Dispatcher;

/**
 * Subscribes to Laravel auth events: provisions new users and writes the
 * security audit trail.
 */
class RecordAuthenticationActivity
{
    public function __construct(
        private readonly ActivityLogger $logger,
        private readonly ProvisionNewUser $provision,
    ) {}

    public function onRegistered(Registered $event): void
    {
        if ($event->user instanceof User) {
            $this->provision->handle($event->user);
            $this->logger->log('auth.registered', $event->user);
        }
    }

    public function onLogin(Login $event): void
    {
        if ($event->user instanceof User) {
            $event->user->forceFill([
                'last_login_at' => now(),
                'last_login_ip' => request()->ip(),
            ])->saveQuietly();

            $this->logger->log('auth.login', $event->user, properties: ['remember' => $event->remember]);
        }
    }

    public function onLogout(Logout $event): void
    {
        if ($event->user instanceof User) {
            $this->logger->log('auth.logout', $event->user);
        }
    }

    public function onFailed(Failed $event): void
    {
        // Only attach to a user if the email matched an account. The attempted
        // email is not stored for unknown accounts, to avoid logging PII.
        $this->logger->log('auth.failed', $event->user instanceof User ? $event->user : null);
    }

    public function onVerified(Verified $event): void
    {
        if ($event->user instanceof User) {
            $this->logger->log('auth.email_verified', $event->user);
        }
    }

    public function onPasswordReset(PasswordReset $event): void
    {
        if ($event->user instanceof User) {
            $this->logger->log('auth.password_reset', $event->user);
        }
    }

    /**
     * @return array<class-string, string>
     */
    public function subscribe(Dispatcher $events): array
    {
        return [
            Registered::class => 'onRegistered',
            Login::class => 'onLogin',
            Logout::class => 'onLogout',
            Failed::class => 'onFailed',
            Verified::class => 'onVerified',
            PasswordReset::class => 'onPasswordReset',
        ];
    }
}
