<?php

namespace Tests\Feature\Database;

use App\Models\Trade;
use App\Models\TradeScreenshot;
use App\Models\TradingAccount;
use App\Models\User;
use App\Support\Decimal;
use Database\Seeders\BrokerSeeder;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\DemoDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class DemoSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_demo_data_is_seeded_and_internally_consistent(): void
    {
        Storage::fake('local');

        $this->seed(DatabaseSeeder::class);

        $demo = User::where('email', DemoDataSeeder::DEMO_EMAIL)->firstOrFail();
        $this->assertTrue($demo->hasVerifiedEmail());
        $this->assertGreaterThan(50, Trade::ownedBy($demo)->count());

        foreach (TradingAccount::ownedBy($demo)->get() as $account) {
            $closed = Trade::ownedBy($demo)->where('trading_account_id', $account->id)->closed()->pluck('net_profit')->all();
            $this->assertSame(Decimal::sum([$account->initial_balance, ...$closed]), $account->current_balance, 'Balance must equal initial + closed net P&L.');
        }

        Trade::ownedBy($demo)->get()->each(function (Trade $trade) {
            $this->assertSame(Trade::calculateNetProfit($trade->profit, $trade->commission, $trade->swap), $trade->net_profit);
        });

        TradeScreenshot::ownedBy($demo)->get()->each(fn ($shot) => Storage::disk('local')->assertExists($shot->path));
    }

    public function test_seeding_twice_does_not_duplicate_brokers(): void
    {
        $this->seed(BrokerSeeder::class);
        $this->seed(BrokerSeeder::class);

        $this->assertDatabaseCount('brokers', 3);
    }
}
