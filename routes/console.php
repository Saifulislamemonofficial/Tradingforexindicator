<?php

use App\Models\User;
use App\Services\ActivityLogger;
use App\Services\Billing\SubscriptionManager;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;
use Illuminate\Support\Facades\Storage;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Import wizard files are deleted after import; this removes abandoned ones.
Artisan::command('tradepilot:prune-imports {--hours=24}', function () {
    $disk = Storage::disk('local');
    $cutoff = now()->subHours((int) $this->option('hours'))->getTimestamp();
    $deleted = 0;
    foreach ($disk->directories('users') as $userDir) {
        foreach ($disk->files($userDir.'/imports') as $file) {
            if ($disk->lastModified($file) < $cutoff) {
                $disk->delete($file);
                $deleted++;
            }
        }
    }
    $this->info("Deleted {$deleted} abandoned import file(s).");
})->purpose('Delete import wizard uploads that were never imported');

Schedule::command('tradepilot:prune-imports')->daily();

Artisan::command('tradepilot:expire-subscriptions', function (SubscriptionManager $manager) {
    $count = $manager->expireLapsed();
    $this->info("Expired {$count} subscription(s); those users are on Free now.");
})->purpose('Move paid plans that ended (after the grace period) back to Free');

Schedule::command('tradepilot:expire-subscriptions')->hourly();

Artisan::command('tradepilot:make-admin {email} {--revoke}', function (string $email) {
    $user = User::query()->where('email', strtolower($email))->first();
    if (! $user) {
        $this->error('No user with that email.');

        return 1;
    }
    $user->forceFill(['is_admin' => ! $this->option('revoke')])->save();
    app(ActivityLogger::class)->log($this->option('revoke') ? 'admin.revoked' : 'admin.granted', $user, $user, ['via' => 'console']);
    $this->info($user->email.($this->option('revoke') ? ' is no longer an admin.' : ' is now an admin.'));

    return 0;
})->purpose('Grant (or --revoke) administrator access');
