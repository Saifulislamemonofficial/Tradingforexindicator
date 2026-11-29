<?php

namespace Tests\Feature;

use App\Livewire\Pages\Dashboard;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class DashboardTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAs(User::factory()->create(['name' => 'Ada Lovelace']));
    }

    public function test_dashboard_shows_empty_states_instead_of_fake_statistics(): void
    {
        $component = Livewire::test(Dashboard::class);

        foreach ($component->instance()->stats() as $stat) {
            $this->assertNull($stat['value'], "KPI [{$stat['label']}] must not have a value without trading data.");
        }

        $component
            ->assertSee('No equity history yet')
            ->assertSee('Your journal is empty')
            ->assertSeeHtml('data-chart-empty')
            ->assertDontSeeHtml('<canvas');
    }

    public function test_broker_overview_follows_integration_rules(): void
    {
        $brokers = collect(Livewire::test(Dashboard::class)->instance()->brokers())->keyBy('name');

        $keys = fn (string $name) => array_column($brokers[$name]['connectors'], 'key');

        // Exness: MT5 plus a separate, optional proprietary API connector.
        $this->assertSame(['mt5', 'exness_api', 'csv'], $keys('Exness'));
        $exnessApi = collect($brokers['Exness']['connectors'])->firstWhere('key', 'exness_api');
        $this->assertTrue($exnessApi['optional']);

        // XM: MT5 + CSV only. No invented XM API.
        $this->assertSame(['mt5', 'csv'], $keys('XM'));

        // CSV fallback is available for every broker.
        foreach ($brokers as $broker) {
            $this->assertContains('csv', array_column($broker['connectors'], 'key'));
        }
    }

    public function test_integration_safety_switches_are_locked(): void
    {
        $this->assertTrue(config('tradepilot.integrations.read_only'));
        $this->assertFalse(config('tradepilot.integrations.allow_trade_execution'));
        $this->assertFalse(config('tradepilot.integrations.store_broker_trading_passwords'));
    }
}
