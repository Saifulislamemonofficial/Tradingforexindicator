<?php

use App\Http\Controllers\Admin\RevenueExportController;
use App\Http\Controllers\Auth\LogoutController;
use App\Http\Controllers\Auth\VerifyEmailController;
use App\Http\Controllers\Billing\InvoiceController;
use App\Http\Controllers\Billing\PaymentProofController;
use App\Http\Controllers\BridgeDownloadController;
use App\Http\Controllers\ReferralLinkController;
use App\Http\Controllers\Reports\ExportController;
use App\Http\Controllers\Reports\ImportReportController;
use App\Http\Controllers\ScreenshotController;
use App\Livewire\Admin;
use App\Livewire\Auth\ConfirmPassword;
use App\Livewire\Auth\ForgotPassword;
use App\Livewire\Auth\Login;
use App\Livewire\Auth\Register;
use App\Livewire\Auth\ResetPassword;
use App\Livewire\Auth\VerifyEmail;
use App\Livewire\Marketing\Landing;
use App\Livewire\Marketing\Pricing;
use App\Livewire\Pages\Accounts;
use App\Livewire\Pages\Analysis;
use App\Livewire\Pages\Billing;
use App\Livewire\Pages\Coach;
use App\Livewire\Pages\Dashboard;
use App\Livewire\Pages\Feedback;
use App\Livewire\Pages\Imports;
use App\Livewire\Pages\Instruments;
use App\Livewire\Pages\Journal;
use App\Livewire\Pages\Psychology;
use App\Livewire\Pages\Referrals;
use App\Livewire\Pages\Reports;
use App\Livewire\Pages\Screenshots;
use App\Livewire\Pages\Settings\Appearance;
use App\Livewire\Pages\Settings\Password;
use App\Livewire\Pages\Settings\Profile;
use App\Livewire\Pages\Strategies;
use App\Livewire\Pages\Styleguide;
use App\Livewire\Pages\Support;
use Illuminate\Support\Facades\Route;

/*
| Public marketing pages.
*/
Route::get('/', Landing::class)->name('home');
Route::get('/pricing', Pricing::class)->name('pricing');
Route::get('/r/{code}', ReferralLinkController::class)->middleware('throttle:60,1')->name('referral.link');

/*
| Guest-only authentication screens.
*/
Route::middleware('guest')->group(function () {
    Route::get('/login', Login::class)->name('login');
    Route::get('/register', Register::class)->name('register');
    Route::get('/forgot-password', ForgotPassword::class)->name('password.request');
    Route::get('/reset-password/{token}', ResetPassword::class)->name('password.reset');
});

/*
| Authenticated but possibly unverified.
*/
Route::middleware('auth')->group(function () {
    Route::get('/verify-email', VerifyEmail::class)->name('verification.notice');
    Route::get('/verify-email/{id}/{hash}', VerifyEmailController::class)
        ->middleware(['signed', 'throttle:6,1'])
        ->name('verification.verify');
    Route::post('/logout', LogoutController::class)->name('logout');
    Route::get('/confirm-password', ConfirmPassword::class)->name('password.confirm');
});

/*
| Application: authenticated + verified. All tenant data is isolated by the
| BelongsToUser scope and model policies.
*/
Route::middleware(['auth', 'auth.session', 'verified'])->group(function () {
    Route::get('/dashboard', Dashboard::class)->name('dashboard');

    Route::get('/accounts', Accounts\Index::class)->name('accounts.index');
    Route::get('/accounts/create', Accounts\Create::class)->name('accounts.create');
    Route::get('/accounts/{account}/edit', Accounts\Edit::class)->name('accounts.edit');
    Route::get('/accounts/{account}/sync', Accounts\Sync::class)->name('accounts.sync');
    Route::get('/bridge/download/{file}', BridgeDownloadController::class)->name('bridge.download');

    Route::get('/journal', Journal\Index::class)->name('journal.index');
    Route::get('/journal/create', Journal\Create::class)->name('journal.create');
    Route::get('/journal/{trade}', Journal\Show::class)->name('journal.show');
    Route::get('/journal/{trade}/edit', Journal\Edit::class)->name('journal.edit');
    Route::get('/journal/{trade}/review', Journal\Review::class)->name('journal.review');
    Route::get('/analysis', Analysis\Index::class)->name('analysis.index');
    Route::get('/psychology', Psychology::class)->name('psychology');
    Route::get('/coach', Coach\Index::class)->name('coach.index');
    Route::get('/coach/{report}', Coach\Show::class)->name('coach.show');
    Route::get('/strategies', Strategies\Index::class)->name('strategies.index');
    Route::get('/strategies/create', Strategies\Create::class)->name('strategies.create');
    Route::get('/strategies/{strategy}', Strategies\Show::class)->name('strategies.show');
    Route::get('/strategies/{strategy}/edit', Strategies\Edit::class)->name('strategies.edit');
    Route::get('/screenshots/{screenshot}', ScreenshotController::class)->name('screenshots.show');
    Route::get('/instruments', Instruments\Index::class)->name('instruments.index');
    Route::get('/screenshots', Screenshots\Index::class)->name('screenshots.index');

    Route::get('/import', Imports\Wizard::class)->name('imports.create');
    Route::get('/import/runs/{run}/report.csv', ImportReportController::class)->name('imports.report');
    Route::get('/reports', Reports::class)->name('reports.index');
    Route::get('/reports/trades.csv', [ExportController::class, 'tradesCsv'])->middleware('throttle:exports')->name('reports.trades-csv');
    Route::get('/reports/performance.xlsx', [ExportController::class, 'xlsx'])->middleware('throttle:exports')->name('reports.xlsx');
    Route::get('/reports/performance.pdf', [ExportController::class, 'pdf'])->middleware('throttle:exports')->name('reports.pdf');

    Route::get('/billing', Billing\Index::class)->name('billing.index');
    Route::get('/billing/pay/{plan}', Billing\Pay::class)->middleware('throttle:payments')->name('billing.pay');
    Route::get('/billing/invoices/{invoice}', InvoiceController::class)->name('billing.invoice');
    Route::get('/payments/{paymentRequest}/proof', PaymentProofController::class)->name('payments.proof');

    Route::get('/referrals', Referrals\Index::class)->name('referrals.index');
    Route::get('/support', Support\Index::class)->name('support.index');
    Route::get('/support/{ticket}', Support\Show::class)->name('support.show');
    Route::get('/feedback', Feedback\Index::class)->name('feedback.index');

    Route::redirect('/settings', '/settings/profile')->name('settings');
    Route::get('/settings/profile', Profile::class)->name('settings.profile');
    Route::get('/settings/password', Password::class)->name('settings.password');
    Route::get('/settings/appearance', Appearance::class)->name('settings.appearance');

    if (app()->environment(['local', 'testing'])) {
        Route::get('/styleguide', Styleguide::class)->name('styleguide');
    }
});

/*
| Admin area: administrators only (others get a 404), password re-confirmed
| every few hours (config auth.password_timeout).
*/
Route::middleware(['auth', 'auth.session', 'verified', 'admin', 'password.confirm'])
    ->prefix('admin')->name('admin.')->group(function () {
        Route::get('/', Admin\Dashboard::class)->name('dashboard');
        Route::get('/payments', Admin\Payments\Index::class)->name('payments.index');
        Route::get('/users', Admin\Users\Index::class)->name('users.index');
        Route::get('/users/{user}', Admin\Users\Show::class)->name('users.show');
        Route::get('/subscriptions', Admin\Subscriptions\Index::class)->name('subscriptions.index');
        Route::get('/plans', Admin\Plans::class)->name('plans');
        Route::get('/revenue', Admin\Revenue::class)->name('revenue');
        Route::get('/revenue/invoices.csv', RevenueExportController::class)->middleware('throttle:exports')->name('revenue.export');
        Route::get('/settings', Admin\Settings::class)->name('settings');
        Route::get('/analytics', Admin\Analytics::class)->name('analytics');
        Route::get('/coupons', Admin\Coupons::class)->name('coupons');
        Route::get('/referrals', Admin\Referrals::class)->name('referrals');
        Route::get('/support', Admin\Support\Index::class)->name('support.index');
        Route::get('/support/{ticket}', Admin\Support\Show::class)->name('support.show');
        Route::get('/feedback', Admin\Feedback::class)->name('feedback');
    });
