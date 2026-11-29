<?php

namespace Tests\Feature\Brokers;

use App\Enums\ConnectorType;
use App\Enums\Platform;
use App\Enums\TradeDirection;
use App\Models\Broker;
use App\Models\TradingAccount;
use App\Services\Brokers\ConnectorRegistry;
use App\Services\Brokers\Contracts\BrokerConnector;
use App\Services\Brokers\Data\TradeData;
use App\Services\Brokers\Exceptions\ConnectorUnavailableException;
use Database\Seeders\BrokerSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use InvalidArgumentException;
use ReflectionClass;
use Tests\TestCase;

class ConnectorRegistryTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(BrokerSeeder::class);
    }

    private function types(string $slug, Platform $platform): array
    {
        $broker = Broker::where('slug', $slug)->firstOrFail();

        return array_map(fn ($c) => $c->type(), app(ConnectorRegistry::class)->availableFor($broker, $platform));
    }

    public function test_mt5_is_primary_for_exness_xm_and_other_brokers(): void
    {
        foreach (['exness', 'xm', 'other-mt5'] as $slug) {
            $this->assertSame([ConnectorType::Mt5, ConnectorType::Csv], $this->types($slug, Platform::Mt5), $slug);
        }
    }

    public function test_mt4_accounts_only_get_csv(): void
    {
        $this->assertSame([ConnectorType::Csv], $this->types('exness', Platform::Mt4));
        $this->assertSame([ConnectorType::Csv], $this->types('xm', Platform::Mt4));
    }

    public function test_exness_api_appears_only_for_exness_when_enabled(): void
    {
        config(['tradepilot.connectors.exness_api.enabled' => true]);

        $this->assertContains(ConnectorType::ExnessApi, $this->types('exness', Platform::Mt5));
        $this->assertNotContains(ConnectorType::ExnessApi, $this->types('xm', Platform::Mt5));
        $this->assertNotContains(ConnectorType::ExnessApi, $this->types('other-mt5', Platform::Mt5));
    }

    public function test_exness_api_cannot_connect_yet(): void
    {
        config(['tradepilot.connectors.exness_api.enabled' => true]);
        $account = TradingAccount::factory()->create(['broker_id' => Broker::where('slug', 'exness')->value('id'), 'connector' => ConnectorType::ExnessApi]);

        $this->expectException(ConnectorUnavailableException::class);
        app(ConnectorRegistry::class)->for($account)->connect($account);
    }

    public function test_all_connectors_are_read_only_and_expose_no_trading_methods(): void
    {
        $forbidden = '/(order|buy|sell|close|open|modify|execute|place|trade)/i';

        foreach (app(ConnectorRegistry::class)->all() as $connector) {
            $this->assertInstanceOf(BrokerConnector::class, $connector);
            $this->assertTrue($connector->capabilities()->readOnly);

            foreach ((new ReflectionClass($connector))->getMethods() as $method) {
                if ($method->isPublic()) {
                    $this->assertDoesNotMatchRegularExpression($forbidden, $method->getName(), get_class($connector).'::'.$method->getName());
                }
            }
        }
    }

    public function test_sync_dtos_reject_float_like_garbage(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new TradeData('1', 'EURUSD', TradeDirection::Buy, '0.1', '1.1e5', null, new \DateTimeImmutable, null);
    }
}
