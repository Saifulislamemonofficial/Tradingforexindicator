<?php

namespace Tests\Unit\MarketAnalysis;

use App\Services\MarketAnalysis\MarketAnalyzer;
use App\Services\MarketAnalysis\SetupSuggester;
use App\Services\MarketAnalysis\TrendDetector;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\CandleFixtures;
use Tests\TestCase;

/**
 * End-to-end analysis on the hand-designed fixtures in tests/Fixtures/candles
 * (see generate.php for how each scenario was built).
 */
class MarketAnalyzerFixtureTest extends TestCase
{
    use CandleFixtures;

    #[Test]
    public function it_finds_the_old_resistance_its_breakout_and_retest(): void
    {
        $result = (new MarketAnalyzer)->analyze($this->fixtureCandles('eurusd_h1_breakout_retest'), ['digits' => 5]);

        $this->assertTrue($result['ready']);
        $this->assertSame(120, $result['candles']);
        $this->assertSame(TrendDetector::UP, $result['trend']['direction']);
        $this->assertSame(4, $result['trend']['score']);

        // Three swing highs at 1.1000–1.1002 plus the retest low at 1.1001.
        $level = collect($result['levels'])->firstWhere('price', 1.10013);
        $this->assertNotNull($level, 'resistance-turned-support level at ~1.1001 is found');
        $this->assertSame('support', $level['role']);
        $this->assertSame(4, $level['touches']);
        $this->assertSame(1, $level['breakouts']);
        $this->assertSame(1, $level['retests']);
        $this->assertSame(0, $level['failed_breakouts']);
        $this->assertSame([['breakout', 'up', 72], ['retest', 'up', 84]], array_map(fn ($e) => [$e['type'], $e['direction'], $e['index']], $level['events']));

        // The range floor (two lows at 1.0898).
        $floor = collect($result['levels'])->firstWhere('price', 1.0898);
        $this->assertSame(2, $floor['touches']);
        $this->assertSame(0, $floor['breakouts']);

        // 37 bars after the retest there is no fresh idea: price is far from every level.
        $this->assertSame([], $result['setups']);
    }

    #[Test]
    public function right_after_the_retest_it_suggests_a_breakout_retest_buy(): void
    {
        $result = (new MarketAnalyzer)->analyze($this->fixtureCandles('eurusd_h1_breakout_retest', 87), ['digits' => 5, 'min_rr' => 1.5]);

        $this->assertCount(1, $result['setups']);
        $setup = $result['setups'][0];
        $this->assertSame(SetupSuggester::RETEST, $setup['type']);
        $this->assertSame('buy', $setup['direction']);
        // Price ran more than one ATR above the zone, so the entry waits for a pullback to the zone top.
        $this->assertSame('limit', $setup['entry_type']);
        $this->assertSame(1.10047, $setup['entry']);
        $this->assertSame(1.09945, $setup['stop_loss']);   // zone low − 0.25 ATR
        $this->assertLessThan($setup['level']['zone_low'], $setup['stop_loss']);
        // No level above: target is the recent high (2R would be behind the current price).
        $this->assertSame('recent_extreme', $setup['targets'][0]['basis']);
        $this->assertSame(1.1062, $setup['targets'][0]['price']);
        $this->assertSame(5.59, $setup['risk_reward']);
        $this->assertSame(4, $setup['checks_passed']);
        $this->assertSame(4, $setup['checks_total']);
    }

    #[Test]
    public function it_marks_a_failed_breakdown_and_suggests_a_bounce_with_honest_checks(): void
    {
        $result = (new MarketAnalyzer)->analyze($this->fixtureCandles('xauusd_h1_failed_breakdown_bounce'), ['digits' => 2, 'min_rr' => 1.5]);

        $support = collect($result['levels'])->firstWhere('price', 1999.8);
        $this->assertSame('support', $support['role']);
        $this->assertSame(3, $support['touches']);
        $this->assertSame(1, $support['breakouts']);
        $this->assertSame(1, $support['failed_breakouts']);
        $this->assertSame(0, $support['retests']);
        $this->assertSame([['breakout', 'down', 59], ['failed_breakout', 'down', 62]], array_map(fn ($e) => [$e['type'], $e['direction'], $e['index']], $support['events']));

        $resistance = collect($result['levels'])->firstWhere('price', 2029.47);
        $this->assertSame('resistance', $resistance['role']);
        $this->assertSame(3, $resistance['touches']);

        $this->assertSame(TrendDetector::DOWN, $result['trend']['direction']);

        $this->assertCount(1, $result['setups']);
        $setup = $result['setups'][0];
        $this->assertSame(SetupSuggester::BOUNCE, $setup['type']);
        $this->assertSame('buy', $setup['direction']);
        $this->assertSame('market', $setup['entry_type']);
        $this->assertSame(2001.6, $setup['entry']);
        $this->assertSame(1998.27, $setup['stop_loss']);
        $this->assertSame('level', $setup['targets'][0]['basis']);
        $this->assertSame(2028.7, $setup['targets'][0]['price']); // just below the resistance zone
        $this->assertSame(8.14, $setup['risk_reward']);
        $this->assertSame(1, $setup['failed_breakouts_here']);
        // Buying in a downtrend is flagged, not hidden.
        $this->assertFalse($setup['checks'][0]['passed']);
        $this->assertStringContainsString('against the trend', $setup['checks'][0]['text']);
        $this->assertSame(3, $setup['checks_passed']);
    }

    #[Test]
    public function a_higher_minimum_reward_risk_fails_that_check(): void
    {
        $result = (new MarketAnalyzer)->analyze($this->fixtureCandles('xauusd_h1_failed_breakdown_bounce'), ['digits' => 2, 'min_rr' => 10]);

        $rrCheck = end($result['setups'][0]['checks']);
        $this->assertFalse($rrCheck['passed']);
        $this->assertStringContainsString('below your minimum of 1:10.00', $rrCheck['text']);
    }

    #[Test]
    public function too_few_candles_is_reported_not_guessed(): void
    {
        $result = (new MarketAnalyzer)->analyze($this->fixtureCandles('eurusd_h1_breakout_retest', 30));

        $this->assertFalse($result['ready']);
        $this->assertStringContainsString('At least 50 candles', $result['message']);
    }

    #[Test]
    public function the_output_never_claims_accuracy_or_probability(): void
    {
        $json = json_encode([
            (new MarketAnalyzer)->analyze($this->fixtureCandles('eurusd_h1_breakout_retest', 87)),
            (new MarketAnalyzer)->analyze($this->fixtureCandles('xauusd_h1_failed_breakdown_bounce')),
        ]);

        foreach (['accura', 'guarantee', 'probability', 'win rate', 'sure'] as $word) {
            $this->assertStringNotContainsStringIgnoringCase($word, $json);
        }
    }
}
