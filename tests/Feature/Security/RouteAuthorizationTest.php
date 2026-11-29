<?php

namespace Tests\Feature\Security;

use App\Enums\CoachAiStatus;
use App\Enums\CoachPeriod;
use App\Enums\CoachReportStatus;
use App\Livewire\Pages\Billing\Pay;
use App\Models\BrokerSyncRun;
use App\Models\CoachReport;
use App\Models\Trade;
use App\Models\TradeScreenshot;
use App\Models\TradingAccount;
use App\Models\TradingStrategy;
use App\Models\User;
use App\Services\Billing\SubscriptionManager;
use App\Services\Growth\SupportService;
use Illuminate\Http\UploadedFile;
use Illuminate\Routing\Route as RouteDefinition;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\Feature\Growth\GrowthTestCase;

/**
 * Sweeps the route table so a new route cannot skip authentication, admin
 * checks or tenant isolation without a test failing.
 */
class RouteAuthorizationTest extends GrowthTestCase
{
    /** Routes with parameters that are not tenant records. */
    private const NOT_TENANT_RECORDS = [
        'verification.verify', 'bridge.download', 'billing.pay', 'password.reset', 'referral.link',
        'livewire.preview-file', 'storage.local', 'storage.local.upload',
    ];

    /** @return array<string, string> route name => url, all owned by $owner */
    private function ownedRecordUrls(User $owner): array
    {
        $account = TradingAccount::factory()->for($owner)->create();
        $trade = Trade::factory()->create(['user_id' => $owner->id, 'trading_account_id' => $account->id]);
        $strategy = TradingStrategy::factory()->create(['user_id' => $owner->id]);
        Storage::disk('local')->put('users/'.$owner->id.'/shot.png', 'png');
        $shot = TradeScreenshot::factory()->create(['user_id' => $owner->id, 'trade_id' => $trade->id, 'path' => 'users/'.$owner->id.'/shot.png']);

        $report = new CoachReport;
        $report->forceFill([
            'user_id' => $owner->id, 'period_type' => CoachPeriod::Weekly, 'period_start' => '2026-11-16', 'period_end' => '2026-11-22',
            'currency' => 'USD', 'status' => CoachReportStatus::Processing, 'ai_status' => CoachAiStatus::None,
        ])->save();

        $run = new BrokerSyncRun(['trading_account_id' => $account->id, 'source' => 'csv', 'trigger' => 'import', 'status' => BrokerSyncRun::STATUS_SUCCESS, 'started_at' => now()]);
        $run->user_id = $owner->id;
        $run->save();

        $this->actingAs($owner);
        Livewire::test(Pay::class, ['plan' => 'pro'])
            ->set('method', 'bkash')->set('reference', 'TRXSWEEP'.$owner->id)->set('paid_on', now('Asia/Dhaka')->toDateString())
            ->set('proof', UploadedFile::fake()->image('receipt.png'))->call('submit')->assertHasNoErrors();
        $payment = $this->latestRequest($owner);
        $invoice = app(SubscriptionManager::class)->approve($payment, $this->admin);
        $ticket = app(SupportService::class)->open($owner, 'Private', 'other', 'Body');

        return [
            'accounts.edit' => route('accounts.edit', $account),
            'accounts.sync' => route('accounts.sync', $account),
            'journal.show' => route('journal.show', $trade),
            'journal.edit' => route('journal.edit', $trade),
            'journal.review' => route('journal.review', $trade),
            'strategies.show' => route('strategies.show', $strategy),
            'strategies.edit' => route('strategies.edit', $strategy),
            'screenshots.show' => route('screenshots.show', $shot),
            'coach.show' => route('coach.show', $report),
            'imports.report' => route('imports.report', $run),
            'billing.invoice' => route('billing.invoice', $invoice),
            'payments.proof' => route('payments.proof', $payment),
            'support.show' => route('support.show', $ticket),
            'admin.support.show' => route('admin.support.show', $ticket->public_id),
            'admin.users.show' => route('admin.users.show', $owner),
        ];
    }

    /** @return list<RouteDefinition> */
    private function getRoutes(): array
    {
        return array_values(array_filter(Route::getRoutes()->getRoutes(), fn (RouteDefinition $r) => in_array('GET', $r->methods(), true)));
    }

    private function urlFor(RouteDefinition $route): string
    {
        $params = [];
        foreach ($route->parameterNames() as $name) {
            $params[$name] = '01JAAAAAAAAAAAAAAAAAAAAAAA';
        }

        return route($route->getName(), $params);
    }

    private function hasMiddleware(RouteDefinition $route, string $needle): bool
    {
        return collect($route->gatherMiddleware())->contains(fn ($m) => is_string($m) && ($m === $needle || str_starts_with($m, $needle)));
    }

    public function test_every_parameterised_user_route_is_covered_and_hidden_from_other_users(): void
    {
        $urls = $this->ownedRecordUrls($this->user);
        $intruder = $this->customer();

        foreach ($this->getRoutes() as $route) {
            $name = $route->getName();
            if (! $route->parameterNames() || in_array($name, self::NOT_TENANT_RECORDS, true)) {
                continue;
            }
            $this->assertArrayHasKey($name, $urls, "Route [$name] takes a record but is not covered by the isolation sweep.");
        }

        foreach ($urls as $name => $url) {
            $status = $this->actingAs($intruder)->withSession(['auth.password_confirmed_at' => time()])->get($url)->status();
            $this->assertContains($status, [403, 404], "[$name] returned $status to another user.");

            if (! str_starts_with($name, 'admin.')) {
                $this->actingAs($this->user)->get($url)->assertSuccessful();
            }
        }
    }

    public function test_every_app_route_requires_a_login(): void
    {
        $checked = 0;
        foreach ($this->getRoutes() as $route) {
            if (! $this->hasMiddleware($route, 'auth') || $route->getName() === 'verification.verify') {
                continue;
            }
            $this->get($this->urlFor($route))->assertRedirect(route('login'));
            $checked++;
        }
        $this->assertGreaterThan(40, $checked);
    }

    public function test_every_admin_route_is_hidden_from_customers(): void
    {
        $checked = 0;
        foreach ($this->getRoutes() as $route) {
            if (! str_starts_with((string) $route->getName(), 'admin.')) {
                continue;
            }
            $this->assertTrue($this->hasMiddleware($route, 'admin'), $route->getName().' lacks the admin middleware');
            $this->actingAs($this->user)->withSession(['auth.password_confirmed_at' => time()])
                ->get($this->urlFor($route))->assertNotFound();
            $checked++;
        }
        $this->assertGreaterThan(10, $checked);
    }

    public function test_unverified_users_cannot_open_the_app(): void
    {
        $user = User::factory()->unverified()->create();
        foreach (['dashboard', 'journal.index', 'billing.index', 'support.index', 'reports.index'] as $name) {
            $this->actingAs($user)->get(route($name))->assertRedirect(route('verification.notice'));
        }
    }

    public function test_private_files_are_not_served_from_the_storage_route(): void
    {
        $this->assertFalse(Route::has('storage.local'));
        $this->get('/storage/users/1/shot.png')->assertNotFound();
    }

    public function test_security_headers_are_sent(): void
    {
        $this->get('/')->assertHeader('X-Content-Type-Options', 'nosniff')->assertHeader('X-Frame-Options', 'SAMEORIGIN')
            ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin');
    }

    public function test_sync_api_rejects_missing_or_wrong_tokens(): void
    {
        $this->getJson('/api/v1/sync/status')->assertUnauthorized();
        $this->withToken('tp_wrong')->getJson('/api/v1/sync/status')->assertUnauthorized();
    }
}
