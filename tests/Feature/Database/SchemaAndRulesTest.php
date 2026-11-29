<?php

namespace Tests\Feature\Database;

use App\Enums\ConnectorType;
use App\Enums\SubscriptionPlan;
use App\Exceptions\TenantViolationException;
use App\Models\Broker;
use App\Models\RiskSetting;
use App\Models\Subscription;
use App\Models\Trade;
use App\Models\TradeScreenshot;
use App\Models\TradingAccount;
use App\Models\TradingNote;
use App\Models\TradingSession;
use App\Models\TradingStrategy;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;
use InvalidArgumentException;
use Tests\TestCase;

class SchemaAndRulesTest extends TestCase
{
    use RefreshDatabase;

    public function test_all_phase_two_tables_exist_with_tenant_foreign_keys(): void
    {
        $tenantTables = ['trading_accounts', 'trades', 'trade_screenshots', 'trading_strategies', 'trading_notes', 'trading_sessions', 'risk_settings', 'subscriptions', 'activity_logs'];

        foreach (['users', 'brokers', ...$tenantTables] as $table) {
            $this->assertTrue(Schema::hasTable($table), "Missing table {$table}");
        }

        foreach ($tenantTables as $table) {
            $fks = collect(Schema::getForeignKeys($table));
            $userFk = $fks->first(fn ($fk) => $fk['columns'] === ['user_id']);
            $this->assertNotNull($userFk, "{$table}.user_id must be a foreign key");
            $this->assertSame('users', $userFk['foreign_table']);
            $this->assertSame('cascade', strtolower($userFk['on_delete']));
        }
    }

    public function test_money_columns_are_decimal(): void
    {
        $columns = collect(Schema::getColumns('trades'))->keyBy('name');

        foreach (['profit', 'net_profit', 'commission', 'swap', 'open_price', 'close_price', 'volume'] as $column) {
            $this->assertMatchesRegularExpression('/^(decimal|numeric)/i', $columns[$column]['type'], "trades.{$column} must be DECIMAL");
        }

        $accounts = collect(Schema::getColumns('trading_accounts'))->keyBy('name');
        foreach (['initial_balance', 'current_balance', 'current_equity'] as $column) {
            $this->assertMatchesRegularExpression('/^(decimal|numeric)/i', $accounts[$column]['type']);
        }
    }

    public function test_no_password_column_exists_for_broker_accounts(): void
    {
        $columns = Schema::getColumnListing('trading_accounts');

        $this->assertEmpty(array_filter($columns, fn ($c) => str_contains($c, 'password')));
    }

    public function test_duplicate_broker_tickets_are_rejected_per_account(): void
    {
        $trade = Trade::factory()->create();

        $this->expectException(QueryException::class);

        Trade::factory()->create([
            'user_id' => $trade->user_id,
            'trading_account_id' => $trade->trading_account_id,
            'broker_ticket' => $trade->broker_ticket,
        ]);
    }

    public function test_same_ticket_is_allowed_on_different_accounts(): void
    {
        $trade = Trade::factory()->create();
        $other = Trade::factory()->create(['broker_ticket' => $trade->broker_ticket]);

        $this->assertNotSame($trade->trading_account_id, $other->trading_account_id);
    }

    public function test_net_profit_is_calculated_exactly_on_save(): void
    {
        $trade = Trade::factory()->create(['profit' => '150.10', 'commission' => '-7.00', 'swap' => '-1.35']);
        $this->assertSame('141.75', $trade->fresh()->net_profit);

        $trade->update(['profit' => '0.10', 'commission' => '0.20', 'swap' => '-0.30']);
        $this->assertSame('0.00', $trade->fresh()->net_profit);

        $this->assertSame('-12.34', Trade::calculateNetProfit('-10', '-2.00', '-0.34'));
    }

    public function test_deleting_a_trade_cascades_to_screenshots_and_notes(): void
    {
        $trade = Trade::factory()->create();
        TradeScreenshot::factory()->create(['user_id' => $trade->user_id, 'trade_id' => $trade->id]);
        TradingNote::factory()->create(['user_id' => $trade->user_id, 'trade_id' => $trade->id]);

        $trade->forceDelete();

        $this->assertSame(0, TradeScreenshot::ownedBy($trade->user_id)->count());
        $this->assertSame(0, TradingNote::withTrashed()->ownedBy($trade->user_id)->count());
    }

    public function test_deleting_strategy_or_session_keeps_trades(): void
    {
        $user = User::factory()->create();
        $strategy = TradingStrategy::factory()->create(['user_id' => $user->id]);
        $session = TradingSession::factory()->create(['user_id' => $user->id]);
        $trade = Trade::factory()->create(['user_id' => $user->id, 'trading_strategy_id' => $strategy->id, 'trading_session_id' => $session->id]);

        $strategy->forceDelete();
        $session->delete();

        $trade->refresh();
        $this->assertNull($trade->trading_strategy_id);
        $this->assertNull($trade->trading_session_id);
    }

    public function test_brokers_in_use_cannot_be_deleted(): void
    {
        $account = TradingAccount::factory()->create();

        $this->expectException(QueryException::class);
        Broker::whereKey($account->broker_id)->delete();
    }

    public function test_relationships_resolve(): void
    {
        $trade = Trade::factory()->create();
        $trade->load('user', 'tradingAccount.broker', 'screenshots', 'notes');

        $this->assertTrue($trade->user->is($trade->tradingAccount->user));
        $this->assertInstanceOf(Broker::class, $trade->tradingAccount->broker);
    }

    public function test_xm_accounts_cannot_use_the_exness_api_connector(): void
    {
        $xm = Broker::factory()->xm()->create();

        $this->expectException(InvalidArgumentException::class);
        TradingAccount::factory()->create(['broker_id' => $xm->id, 'connector' => ConnectorType::ExnessApi]);
    }

    public function test_exness_accounts_may_opt_into_the_proprietary_api(): void
    {
        $exness = Broker::factory()->exness()->create();
        $account = TradingAccount::factory()->create(['broker_id' => $exness->id, 'connector' => ConnectorType::ExnessApi]);

        $this->assertSame(ConnectorType::ExnessApi, $account->connector);
    }

    public function test_sync_tokens_are_stored_hashed(): void
    {
        $account = TradingAccount::factory()->create();
        $plain = $account->issueSyncToken();

        $this->assertStringStartsWith('tp_', $plain);
        $this->assertSame(hash('sha256', $plain), $account->fresh()->sync_token_hash);
        $this->assertTrue(TradingAccount::findBySyncToken($plain)->is($account));
        $this->assertArrayNotHasKey('sync_token_hash', $account->toArray());

        $account->revokeSyncToken();
        $this->assertNull(TradingAccount::findBySyncToken($plain));
    }

    public function test_only_one_default_risk_setting_per_user(): void
    {
        $user = User::factory()->create();
        RiskSetting::factory()->create(['user_id' => $user->id]);

        $this->expectException(TenantViolationException::class);
        RiskSetting::factory()->create(['user_id' => $user->id]);
    }

    public function test_risk_percentages_must_be_within_range(): void
    {
        $this->expectException(InvalidArgumentException::class);
        RiskSetting::factory()->create(['max_risk_per_trade_percent' => '150.00']);
    }

    public function test_free_plan_limits_trading_accounts(): void
    {
        $user = User::factory()->create();
        Subscription::factory()->create(['user_id' => $user->id]);

        $this->assertTrue(Gate::forUser($user)->allows('create', TradingAccount::class));

        TradingAccount::factory()->create(['user_id' => $user->id]);
        $this->assertFalse(Gate::forUser($user->fresh())->allows('create', TradingAccount::class));

        Subscription::factory()->pro()->create(['user_id' => $user->id]);
        $this->assertSame(SubscriptionPlan::Pro, $user->fresh()->subscription->plan);
        $this->assertTrue(Gate::forUser($user->fresh())->allows('create', TradingAccount::class));
    }

    public function test_unverified_users_cannot_create_records(): void
    {
        $user = User::factory()->unverified()->create();

        $this->assertFalse(Gate::forUser($user)->allows('create', Trade::class));
    }

    public function test_only_admins_manage_brokers(): void
    {
        $broker = Broker::factory()->create();
        $user = User::factory()->create();
        $admin = User::factory()->create();
        $admin->forceFill(['is_admin' => true])->save();

        $this->assertTrue(Gate::forUser($user)->allows('view', $broker));
        $this->assertFalse(Gate::forUser($user)->allows('update', $broker));
        $this->assertTrue(Gate::forUser($admin)->allows('update', $broker));
    }

    public function test_subscriptions_cannot_be_changed_by_users(): void
    {
        $subscription = Subscription::factory()->create();

        $this->assertFalse(Gate::forUser($subscription->user)->allows('update', $subscription));
        $this->assertTrue(Gate::forUser($subscription->user)->allows('view', $subscription));
    }
}
