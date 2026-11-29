<?php

use App\Livewire\Pages\Dashboard;
use App\Livewire\Pages\Settings\Appearance;
use App\Livewire\Pages\Styleguide;
use Illuminate\Support\Facades\Route;

/*
| Phase 1: application shell only. Authentication and per-user tenancy
| (auth middleware + policies) are introduced in the next phase, before any
| trading data is stored.
*/

Route::redirect('/', '/dashboard');

Route::get('/dashboard', Dashboard::class)->name('dashboard');

Route::redirect('/settings', '/settings/appearance')->name('settings');
Route::get('/settings/appearance', Appearance::class)->name('settings.appearance');

if (app()->environment(['local', 'testing'])) {
    Route::get('/styleguide', Styleguide::class)->name('styleguide');
}
