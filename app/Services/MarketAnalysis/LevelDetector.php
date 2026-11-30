<?php

namespace App\Services\MarketAnalysis;

/**
 * Builds support/resistance zones from swing points.
 *
 * Swing prices are sorted and grouped: a swing joins the current group when
 * it is within `tolerance` of the group's average. Every group with at least
 * `minTouches` swings becomes a zone spanning its swings, widened to at
 * least one tolerance. Overlapping zones are merged.
 */
final class LevelDetector
{
    /**
     * @param  list<Swing>  $swings
     * @return list<Level>
     */
    public function detect(array $swings, float $tolerance, int $minTouches = 2): array
    {
        if ($swings === [] || $tolerance <= 0) {
            return [];
        }

        usort($swings, fn (Swing $a, Swing $b) => $a->price <=> $b->price ?: $a->index <=> $b->index);

        $groups = [];
        $current = [];
        foreach ($swings as $swing) {
            if ($current !== [] && abs($swing->price - $this->mean($current)) > $tolerance) {
                $groups[] = $current;
                $current = [];
            }
            $current[] = $swing;
        }
        $groups[] = $current;

        // Zones from groups, then merge overlaps (groups are sorted by price).
        $zones = [];
        foreach ($groups as $group) {
            $zone = $this->zone($group, $tolerance);
            $last = array_key_last($zones);
            if ($last !== null && $zone['low'] <= $zones[$last]['high']) {
                $zones[$last] = $this->zone(array_merge($zones[$last]['swings'], $group), $tolerance);

                continue;
            }
            $zones[] = $zone;
        }

        $levels = [];
        foreach ($zones as $zone) {
            if (count($zone['swings']) >= $minTouches) {
                $levels[] = new Level($zone['price'], $zone['low'], $zone['high'], $zone['swings']);
            }
        }

        return $levels;
    }

    /**
     * @param  list<Swing>  $swings
     * @return array{price: float, low: float, high: float, swings: list<Swing>}
     */
    private function zone(array $swings, float $tolerance): array
    {
        $prices = array_map(fn (Swing $s) => $s->price, $swings);
        $price = $this->mean($swings);
        $low = min(min($prices), $price - $tolerance / 2);
        $high = max(max($prices), $price + $tolerance / 2);

        return ['price' => $price, 'low' => $low, 'high' => $high, 'swings' => $swings];
    }

    /**
     * @param  list<Swing>  $swings
     */
    private function mean(array $swings): float
    {
        return array_sum(array_map(fn (Swing $s) => $s->price, $swings)) / count($swings);
    }
}
