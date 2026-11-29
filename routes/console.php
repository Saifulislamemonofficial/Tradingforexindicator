<?php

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
