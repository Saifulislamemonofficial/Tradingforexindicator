<?php

namespace Tests\Feature\Accounts;

use App\Enums\AccountType;
use App\Enums\ConnectionStatus;
use App\Enums\ConnectorType;
use App\Enums\Platform;
use App\Livewire\Forms\TradingAccountForm;
use App\Livewire\Pages\Accounts\Create;
use App\Livewire\Pages\Accounts\Edit;
use App\Livewire\Pages\Accounts\Index;
use App\Models\ActivityLog;
use App\Models\Broker;
use App\Models\Subscription;
use App\Models\Trade;
use App\Models\TradingAccount;
use App\Models\User;
use Database\Seeders\BrokerSeeder;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class AccountManagementTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(BrokerSeeder::class);
        $this->user = User::factory()->create();
        Subscription::factory()->pro()->create(['user_id' => $this->user->id]);
    }

    private function broker(string $slug): Broker
    {
        return Broker::where('slug', $slug)->firstOrFail();
    }

    private function fillForm($component, array $overrides = [])
    {
        $values = array_merge([
            'broker_id' => $this->broker('exness')->id,
            'platform' => 'mt5',
            'connector' => 'mt5',
            'name' => 'Exness Gold',
            'account_number' => '81234567',
            'server' => 'Exness-MT5Real8',
            'currency' => 'USD',
            'account_type' => 'live',
            'leverage' => '500',
            'initial_balance' => '2500.50',
            'current_balance' => '',
            'current_equity' => '',
        ], $overrides);

        foreach ($values as $key => $value) {
            $component->set("form.{$key}", $value);
        }

        return $component;
    }

    public function test_pages_render_and_require_login(): void
    {
        $this->get('/accounts')->assertRedirect('/login');

        $this->actingAs($this->user);
        $this->get('/accounts')->assertOk()->assertSee('No trading accounts yet');
        $this->get('/accounts/create')->assertOk()->assertSee('never asks for your broker trading password');
    }

    public function test_form_never_contains_a_password_field(): void
    {
        $html = $this->actingAs($this->user)->get('/accounts/create')->getContent();

        $this->assertDoesNotMatchRegularExpression('/type="password"/i', $html);
        $this->assertDoesNotMatchRegularExpression('/name="form\.[a-z_]*password/i', $html);
        $this->assertNotContains('password', array_keys(get_class_vars(TradingAccountForm::class)));
    }

    public function test_user_can_add_an_exness_mt5_account(): void
    {
        $component = $this->fillForm(Livewire::actingAs($this->user)->test(Create::class))
            ->call('save')
            ->assertHasNoErrors()
            ->assertRedirect(route('accounts.index'));

        $account = TradingAccount::ownedBy($this->user)->sole();
        $this->assertSame('Exness Gold', $account->name);
        $this->assertSame(Platform::Mt5, $account->platform);
        $this->assertSame(ConnectorType::Mt5, $account->connector);
        $this->assertSame(AccountType::Live, $account->account_type);
        $this->assertSame('2500.50', $account->initial_balance);
        $this->assertSame('2500.50', $account->current_balance, 'Current balance defaults to starting balance.');
        $this->assertSame('2500.50', $account->current_equity);
        $this->assertSame(500, $account->leverage);
        $this->assertSame(ConnectionStatus::NotConnected, $account->connection_status);
        $this->assertTrue(ActivityLog::ownedBy($this->user)->where('event', 'account.created')->exists());
    }

    public function test_user_can_add_multiple_accounts_across_brokers(): void
    {
        $this->fillForm(Livewire::actingAs($this->user)->test(Create::class))->call('save')->assertHasNoErrors();
        $this->fillForm(Livewire::actingAs($this->user)->test(Create::class), [
            'broker_id' => $this->broker('xm')->id, 'name' => 'XM Demo', 'account_number' => '3001234', 'server' => 'XMGlobal-MT5 2', 'account_type' => 'demo',
        ])->call('save')->assertHasNoErrors();
        $this->fillForm(Livewire::actingAs($this->user)->test(Create::class), [
            'broker_id' => $this->broker('other-mt5')->id, 'platform' => 'mt4', 'connector' => 'csv', 'name' => 'IC MT4', 'account_number' => '555111', 'server' => '', 'currency' => 'EUR',
        ])->call('save')->assertHasNoErrors();

        $this->assertSame(3, TradingAccount::ownedBy($this->user)->count());
        $mt4 = TradingAccount::ownedBy($this->user)->where('account_number', '555111')->sole();
        $this->assertSame(Platform::Mt4, $mt4->platform);
        $this->assertSame(ConnectionStatus::Manual, $mt4->connection_status);
        $this->assertSame('EUR', $mt4->currency);
    }

    public function test_validation_rules(): void
    {
        $this->fillForm(Livewire::actingAs($this->user)->test(Create::class), [
            'name' => '',
            'account_number' => 'a',
            'server' => '',
            'currency' => 'XYZ',
            'initial_balance' => '-5',
            'current_equity' => '12.345',
            'leverage' => '0',
        ])->call('save')->assertHasErrors([
            'form.name', 'form.account_number', 'form.server', 'form.currency',
            'form.initial_balance', 'form.current_equity', 'form.leverage',
        ]);
    }

    public function test_mt4_accounts_cannot_use_the_mt5_bridge(): void
    {
        $this->fillForm(Livewire::actingAs($this->user)->test(Create::class), ['platform' => 'mt4', 'connector' => 'mt5'])
            ->call('save')
            ->assertHasErrors('form.connector');
    }

    public function test_changing_platform_switches_to_an_allowed_connector(): void
    {
        Livewire::actingAs($this->user)->test(Create::class)
            ->set('form.connector', 'mt5')
            ->set('form.platform', 'mt4')
            ->assertSet('form.connector', 'csv');
    }

    public function test_xm_cannot_select_exness_api_and_exness_api_is_disabled(): void
    {
        $this->fillForm(Livewire::actingAs($this->user)->test(Create::class), ['broker_id' => $this->broker('xm')->id, 'connector' => 'exness_api'])
            ->call('save')->assertHasErrors('form.connector');

        // Exness API is a separate optional connector, disabled until implemented.
        $this->fillForm(Livewire::actingAs($this->user)->test(Create::class), ['connector' => 'exness_api'])
            ->call('save')->assertHasErrors('form.connector');
    }

    public function test_duplicate_account_is_rejected(): void
    {
        $this->fillForm(Livewire::actingAs($this->user)->test(Create::class))->call('save')->assertHasNoErrors();
        $this->fillForm(Livewire::actingAs($this->user)->test(Create::class))->call('save')->assertHasErrors('form.account_number');
    }

    public function test_another_user_can_add_the_same_account_number(): void
    {
        $other = User::factory()->create();
        TradingAccount::factory()->create(['user_id' => $other->id, 'broker_id' => $this->broker('exness')->id, 'account_number' => '81234567', 'server' => 'Exness-MT5Real8']);

        $this->fillForm(Livewire::actingAs($this->user)->test(Create::class))->call('save')->assertHasNoErrors();
    }

    public function test_free_plan_limit_blocks_second_account(): void
    {
        $free = User::factory()->create();
        Subscription::factory()->create(['user_id' => $free->id]);
        TradingAccount::factory()->create(['user_id' => $free->id]);

        $this->actingAs($free)->get('/accounts/create')->assertForbidden();
        $this->actingAs($free)->get('/accounts')->assertSee('Account limit reached');
    }

    public function test_user_can_edit_account_and_balances(): void
    {
        $account = TradingAccount::factory()->create(['user_id' => $this->user->id, 'broker_id' => $this->broker('exness')->id]);

        Livewire::actingAs($this->user)->test(Edit::class, ['account' => $account])
            ->set('form.name', 'Renamed')
            ->set('form.current_balance', '1234.56')
            ->set('form.current_equity', '1200.00')
            ->set('form.is_active', false)
            ->call('save')
            ->assertHasNoErrors();

        $account->refresh();
        $this->assertSame('Renamed', $account->name);
        $this->assertSame('1234.56', $account->current_balance);
        $this->assertSame('1200.00', $account->current_equity);
        $this->assertFalse($account->is_active);
    }

    public function test_connected_mt5_balances_cannot_be_overwritten_manually(): void
    {
        $account = TradingAccount::factory()->create(['user_id' => $this->user->id, 'broker_id' => $this->broker('exness')->id, 'current_balance' => '100.00']);
        $account->forceFill(['connection_status' => ConnectionStatus::Connected])->save();

        Livewire::actingAs($this->user)->test(Edit::class, ['account' => $account])
            ->set('form.current_balance', '999999.00')
            ->call('save')
            ->assertHasNoErrors();

        $this->assertSame('100.00', $account->fresh()->current_balance);
    }

    public function test_users_cannot_edit_or_act_on_other_users_accounts(): void
    {
        $other = User::factory()->create();
        $foreign = TradingAccount::factory()->create(['user_id' => $other->id]);

        $this->actingAs($this->user)->get(route('accounts.edit', $foreign))->assertNotFound();

        foreach (['connect', 'disconnect', 'delete'] as $action) {
            try {
                Livewire::actingAs($this->user)->test(Index::class)->call($action, $foreign->public_id);
                $this->fail("{$action} on a foreign account must fail.");
            } catch (ModelNotFoundException) {
                $this->assertTrue(true);
            }
        }

        $this->assertNull($foreign->fresh()->deleted_at);
        $this->assertNull($foreign->fresh()->sync_token_hash);
    }

    public function test_connect_issues_a_one_time_hashed_bridge_token(): void
    {
        $account = TradingAccount::factory()->create(['user_id' => $this->user->id, 'broker_id' => $this->broker('xm')->id]);

        $component = Livewire::actingAs($this->user)->test(Index::class)
            ->call('connect', $account->public_id)
            ->assertSee('MT5 bridge token');

        $token = $component->get('issuedToken');
        $this->assertStringStartsWith('tp_', $token);

        $account->refresh();
        $this->assertSame(ConnectionStatus::Pending, $account->connection_status);
        $this->assertSame(hash('sha256', $token), $account->sync_token_hash);
        $this->assertNotNull($account->sync_token_issued_at);

        $component->call('closeTokenDialog')->assertSet('issuedToken', null)->assertDontSee($token);
    }

    public function test_disconnect_revokes_token_and_keeps_history(): void
    {
        $account = TradingAccount::factory()->create(['user_id' => $this->user->id, 'broker_id' => $this->broker('exness')->id]);
        Trade::factory()->count(2)->create(['user_id' => $this->user->id, 'trading_account_id' => $account->id]);
        $token = $account->issueSyncToken();
        $account->forceFill(['connection_status' => ConnectionStatus::Connected])->save();

        Livewire::actingAs($this->user)->test(Index::class)->call('disconnect', $account->public_id);

        $account->refresh();
        $this->assertSame(ConnectionStatus::Disconnected, $account->connection_status);
        $this->assertNull(TradingAccount::findBySyncToken($token));
        $this->assertNotNull($account->disconnected_at);
        $this->assertSame(2, Trade::ownedBy($this->user)->count());
    }

    public function test_delete_soft_deletes_and_readding_restores_history(): void
    {
        $account = TradingAccount::factory()->create([
            'user_id' => $this->user->id, 'broker_id' => $this->broker('exness')->id,
            'account_number' => '81234567', 'server' => 'Exness-MT5Real8',
        ]);
        Trade::factory()->create(['user_id' => $this->user->id, 'trading_account_id' => $account->id]);
        $token = $account->issueSyncToken();

        Livewire::actingAs($this->user)->test(Index::class)->call('delete', $account->public_id);

        $this->assertSoftDeleted($account);
        $this->assertNull(TradingAccount::findBySyncToken($token));
        $this->assertSame(0, TradingAccount::ownedBy($this->user)->count());

        $this->fillForm(Livewire::actingAs($this->user)->test(Create::class))->call('save')->assertHasNoErrors();

        $restored = TradingAccount::ownedBy($this->user)->sole();
        $this->assertSame($account->id, $restored->id);
        $this->assertSame(1, $restored->trades()->count());
    }

    public function test_index_lists_status_balances_and_last_sync(): void
    {
        $account = TradingAccount::factory()->create(['user_id' => $this->user->id, 'broker_id' => $this->broker('xm')->id, 'name' => 'XM Swing', 'current_balance' => '10250.75']);
        $account->forceFill(['connection_status' => ConnectionStatus::Connected, 'last_synced_at' => now()->subMinutes(5)])->save();

        $this->actingAs($this->user)->get('/accounts')
            ->assertSee('XM Swing')
            ->assertSee('$10,250.75')
            ->assertSee('data-connection-status="connected"', false)
            ->assertSee('5 minutes ago');
    }
}
