<?php

namespace Tests\Feature\Tenancy;

use App\Exceptions\TenantViolationException;
use App\Models\ActivityLog;
use App\Models\RiskSetting;
use App\Models\Subscription;
use App\Models\Trade;
use App\Models\TradeScreenshot;
use App\Models\TradingAccount;
use App\Models\TradingNote;
use App\Models\TradingSession;
use App\Models\TradingStrategy;
use App\Models\User;
use App\Services\ActivityLogger;
use Illuminate\Database\Eloquent\MassAssignmentException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * A user must never access another user's records.
 */
class TenantIsolationTest extends TestCase
{
    use RefreshDatabase;

    private User $alice;

    private User $bob;

    protected function setUp(): void
    {
        parent::setUp();

        $this->alice = User::factory()->create();
        $this->bob = User::factory()->create();
    }

    /**
     * @return array<string, array{class-string<Model>}>
     */
    public static function tenantModels(): array
    {
        return [
            'trading accounts' => [TradingAccount::class],
            'trades' => [Trade::class],
            'strategies' => [TradingStrategy::class],
            'sessions' => [TradingSession::class],
            'notes' => [TradingNote::class],
            'screenshots' => [TradeScreenshot::class],
            'risk settings' => [RiskSetting::class],
            'subscriptions' => [Subscription::class],
        ];
    }

    #[DataProvider('tenantModels')]
    public function test_queries_only_return_the_authenticated_users_rows(string $class): void
    {
        $aliceRecord = $class::factory()->create(['user_id' => $this->alice->id]);
        $bobRecord = $class::factory()->create(['user_id' => $this->bob->id]);

        $this->actingAs($this->alice);

        $ids = $class::query()->pluck('id');
        $this->assertTrue($ids->contains($aliceRecord->id));
        $this->assertFalse($ids->contains($bobRecord->id));
        $this->assertNull($class::query()->find($bobRecord->id), 'find() must not return another tenant\'s record.');
        $this->assertSame(0, $class::query()->whereKey($bobRecord->id)->count());
    }

    #[DataProvider('tenantModels')]
    public function test_policies_deny_access_to_other_users_records(string $class): void
    {
        $bobRecord = $class::factory()->create(['user_id' => $this->bob->id]);

        foreach (['view', 'update', 'delete', 'restore', 'forceDelete'] as $ability) {
            $this->assertFalse(Gate::forUser($this->alice)->allows($ability, $bobRecord), "Alice must not {$ability} Bob's ".class_basename($class));
        }

        $this->assertTrue(Gate::forUser($this->bob)->allows('view', $bobRecord));
    }

    public function test_owners_can_manage_their_own_records(): void
    {
        $trade = Trade::factory()->create(['user_id' => $this->alice->id]);

        $this->assertTrue(Gate::forUser($this->alice)->allows('update', $trade));
        $this->assertTrue(Gate::forUser($this->alice)->allows('delete', $trade));
    }

    public function test_records_created_while_authenticated_are_owned_by_that_user(): void
    {
        $this->actingAs($this->alice);

        $strategy = TradingStrategy::create(['name' => 'Breakout']);

        $this->assertSame($this->alice->id, $strategy->user_id);
    }

    public function test_records_cannot_be_created_without_an_owner(): void
    {
        $this->expectException(TenantViolationException::class);

        TradingStrategy::create(['name' => 'Orphan']);
    }

    public function test_owner_cannot_be_changed(): void
    {
        $trade = Trade::factory()->create(['user_id' => $this->alice->id]);

        $this->expectException(TenantViolationException::class);

        $trade->user_id = $this->bob->id;
        $trade->save();
    }

    public function test_user_id_is_not_mass_assignable(): void
    {
        $this->actingAs($this->alice);

        $this->expectException(MassAssignmentException::class);
        TradingStrategy::create(['name' => 'Sneaky', 'user_id' => $this->bob->id]);
    }

    public function test_trade_cannot_reference_another_users_account(): void
    {
        $bobAccount = TradingAccount::factory()->create(['user_id' => $this->bob->id]);

        $this->expectException(TenantViolationException::class);

        Trade::factory()->create(['user_id' => $this->alice->id, 'trading_account_id' => $bobAccount->id]);
    }

    public function test_trade_cannot_reference_another_users_strategy_or_session(): void
    {
        $aliceAccount = TradingAccount::factory()->create(['user_id' => $this->alice->id]);
        $bobStrategy = TradingStrategy::factory()->create(['user_id' => $this->bob->id]);
        $bobSession = TradingSession::factory()->create(['user_id' => $this->bob->id]);

        foreach (['trading_strategy_id' => $bobStrategy->id, 'trading_session_id' => $bobSession->id] as $key => $id) {
            try {
                Trade::factory()->create(['user_id' => $this->alice->id, 'trading_account_id' => $aliceAccount->id, $key => $id]);
                $this->fail("Linking {$key} across tenants must fail.");
            } catch (TenantViolationException) {
                $this->assertTrue(true);
            }
        }
    }

    public function test_note_and_screenshot_cannot_attach_to_another_users_trade(): void
    {
        $bobTrade = Trade::factory()->create(['user_id' => $this->bob->id]);

        try {
            TradingNote::factory()->create(['user_id' => $this->alice->id, 'trade_id' => $bobTrade->id]);
            $this->fail('Note linked to another tenant\'s trade.');
        } catch (TenantViolationException) {
        }

        $this->expectException(TenantViolationException::class);
        TradeScreenshot::factory()->create(['user_id' => $this->alice->id, 'trade_id' => $bobTrade->id]);
    }

    public function test_risk_setting_cannot_target_another_users_account(): void
    {
        $bobAccount = TradingAccount::factory()->create(['user_id' => $this->bob->id]);

        $this->expectException(TenantViolationException::class);
        RiskSetting::factory()->create(['user_id' => $this->alice->id, 'trading_account_id' => $bobAccount->id]);
    }

    public function test_relationships_are_scoped_through_the_owner(): void
    {
        $account = TradingAccount::factory()->create(['user_id' => $this->alice->id]);
        Trade::factory()->count(2)->create(['user_id' => $this->alice->id, 'trading_account_id' => $account->id]);
        Trade::factory()->count(3)->create(['user_id' => $this->bob->id]);

        $this->assertCount(2, $this->alice->trades);
        $this->assertCount(2, $account->trades);
        $this->assertCount(3, $this->bob->trades);

        $this->actingAs($this->alice);
        $this->assertCount(1, $account->broker->tradingAccounts, 'Broker relation must still respect tenancy.');
    }

    public function test_activity_logs_are_isolated_and_immutable(): void
    {
        $logger = app(ActivityLogger::class);
        $bobLog = $logger->log('auth.login', $this->bob);
        $logger->log('auth.login', $this->alice);

        $this->actingAs($this->alice);
        $this->assertSame(1, ActivityLog::query()->count());
        $this->assertFalse(Gate::forUser($this->alice)->allows('view', $bobLog));
        $this->assertFalse(Gate::forUser($this->bob)->allows('update', $bobLog));

        $this->expectException(\LogicException::class);
        $bobLog->update(['event' => 'tampered']);
    }

    public function test_activity_logger_redacts_secrets(): void
    {
        $log = app(ActivityLogger::class)->log('test', $this->alice, properties: ['password' => 'secret', 'sync_token' => 'tp_x', 'field' => 'name']);

        $this->assertSame(['field' => 'name'], $log->properties);
    }

    public function test_route_keys_are_ulids_not_sequential_ids(): void
    {
        $trade = Trade::factory()->create(['user_id' => $this->alice->id]);

        $this->assertSame('public_id', $trade->getRouteKeyName());
        $this->assertMatchesRegularExpression('/^[0-9a-z]{26}$/', $trade->getRouteKey());
    }
}
