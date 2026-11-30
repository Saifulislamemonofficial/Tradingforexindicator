<?php

namespace App\Services\MarketAnalysis;

/** A swing (pivot) high or low: a bar where price turned. */
final class Swing
{
    public const HIGH = 'high';

    public const LOW = 'low';

    public function __construct(
        public readonly int $index,
        public readonly int $time,
        public readonly float $price,
        public readonly string $type,
    ) {}
}
