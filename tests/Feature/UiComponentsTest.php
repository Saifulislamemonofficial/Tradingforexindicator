<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Blade;
use Tests\TestCase;

class UiComponentsTest extends TestCase
{
    public function test_stat_card_shows_dash_when_value_is_null(): void
    {
        $html = Blade::render('<x-ui.stat-card label="Net P&L" empty="No data" />');

        $this->assertStringContainsString('&mdash;', $html);
        $this->assertStringContainsString('No data', $html);
        $this->assertStringContainsString('data-stat="net-pl"', $html);
    }

    public function test_stat_card_renders_value_with_trend_icon(): void
    {
        $html = Blade::render('<x-ui.stat-card label="Balance" value="$10.00" trend="down" change="-2%" />');

        $this->assertStringContainsString('$10.00', $html);
        $this->assertStringContainsString('data-icon="arrow-trending-down"', $html);
    }

    public function test_money_component_colours_signed_values(): void
    {
        $profit = Blade::render('<x-ui.money amount="12.5" signed />');
        $loss = Blade::render('<x-ui.money amount="-12.5" signed />');
        $plain = Blade::render('<x-ui.money amount="-12.5" />');

        $this->assertStringContainsString('+$12.50', $profit);
        $this->assertStringContainsString('text-profit-600', $profit);
        $this->assertStringContainsString('text-loss-600', $loss);
        $this->assertStringNotContainsString('text-loss-600', $plain);
    }

    public function test_chart_component_serialises_config_or_shows_empty_state(): void
    {
        $chart = Blade::render('<x-ui.chart type="bar" :labels="[\'a\']" :datasets="[[\'label\' => \'x\', \'data\' => [1]]]" />');
        $empty = Blade::render('<x-ui.chart :empty="true" empty-title="Nothing" />');

        $this->assertStringContainsString('data-chart="bar"', $chart);
        $this->assertStringContainsString('<canvas', $chart);
        $this->assertStringContainsString('wire:ignore', $chart);
        $this->assertStringContainsString('data-chart-empty', $empty);
        $this->assertStringContainsString('Nothing', $empty);
        $this->assertStringNotContainsString('<canvas', $empty);
    }

    public function test_button_renders_link_or_button(): void
    {
        $this->assertStringContainsString('<a href="/x"', Blade::render('<x-ui.button href="/x">Go</x-ui.button>'));
        $this->assertStringContainsString('<button type="submit"', Blade::render('<x-ui.button type="submit">Save</x-ui.button>'));
    }

    public function test_unknown_icon_falls_back(): void
    {
        $this->assertStringContainsString('data-icon="nope"', Blade::render('<x-ui.icon name="nope" />'));
    }
}
