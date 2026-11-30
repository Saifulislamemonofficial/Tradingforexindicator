<?php

namespace Tests\Support;

use App\Services\MarketAnalysis\Candle;

/** Loads the hand-designed candle fixtures in tests/Fixtures/candles. */
trait CandleFixtures
{
    /**
     * @return list<Candle>
     */
    protected function fixtureCandles(string $name, ?int $limit = null): array
    {
        $lines = file(base_path("tests/Fixtures/candles/{$name}.csv"), FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        $candles = array_map(fn ($line) => Candle::fromRow(str_getcsv($line)), array_slice($lines, 1));

        return $limit === null ? $candles : array_slice($candles, 0, $limit);
    }

    /**
     * Fixture rows as cleaned bars for MarketDataService::store().
     *
     * @return list<array{0:int,1:string,2:string,3:string,4:string,5:int}>
     */
    protected function fixtureBars(string $name): array
    {
        $lines = file(base_path("tests/Fixtures/candles/{$name}.csv"), FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);

        return array_map(function ($line) {
            $r = str_getcsv($line);

            return [(int) $r[0], $r[1], $r[2], $r[3], $r[4], (int) $r[5]];
        }, array_slice($lines, 1));
    }
}
