<?php

namespace App\Services\MarketAnalysis;

/**
 * A support/resistance zone built from swing points that cluster around the
 * same price, plus what price did there afterwards (breakouts, retests).
 */
final class Level
{
    public const SUPPORT = 'support';

    public const RESISTANCE = 'resistance';

    /** @var list<LevelEvent> */
    public array $events = [];

    /** Side of the zone of the last close outside it: 1 above, -1 below, 0 never outside. */
    public int $lastSide = 0;

    public float $score = 0.0;

    /**
     * @param  list<Swing>  $swings
     */
    public function __construct(
        public readonly float $price,
        public readonly float $zoneLow,
        public readonly float $zoneHigh,
        public readonly array $swings,
    ) {}

    /** Number of times price turned at this level (swing highs + lows inside the zone). */
    public function touches(): int
    {
        return count($this->swings);
    }

    public function firstTouchIndex(): int
    {
        return min(array_map(fn (Swing $s) => $s->index, $this->swings));
    }

    public function lastTouchIndex(): int
    {
        return max(array_map(fn (Swing $s) => $s->index, $this->swings));
    }

    public function lastTouchTime(): int
    {
        return max(array_map(fn (Swing $s) => $s->time, $this->swings));
    }

    public function count(string $type): int
    {
        return count(array_filter($this->events, fn (LevelEvent $e) => $e->type === $type));
    }

    public function lastEvent(): ?LevelEvent
    {
        return $this->events === [] ? null : $this->events[array_key_last($this->events)];
    }

    public function contains(float $price): bool
    {
        return $price >= $this->zoneLow && $price <= $this->zoneHigh;
    }

    /**
     * Role relative to the current price. Inside the zone, the level keeps
     * the role of the side price came from.
     */
    public function role(float $close): string
    {
        if ($close > $this->zoneHigh) {
            return self::SUPPORT;
        }
        if ($close < $this->zoneLow) {
            return self::RESISTANCE;
        }

        return $this->lastSide >= 0 ? self::SUPPORT : self::RESISTANCE;
    }
}
