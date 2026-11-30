<?php

namespace App\Services\MarketAnalysis;

use Carbon\CarbonImmutable;
use InvalidArgumentException;

/**
 * Reads candle CSV files:
 *
 *  - MetaTrader 5 export (Symbols → Bars → Export): tab separated with
 *    <DATE> <TIME> <OPEN> <HIGH> <LOW> <CLOSE> <TICKVOL> ... headers, dates
 *    like 2026.11.20 and times like 10:00:00 (broker server time);
 *  - generic files with a header row: time (or date + time), open, high,
 *    low, close, optional volume / tick_volume. Time may be unix seconds or
 *    a date-time string.
 *
 * Comma, semicolon and tab separators are detected. Times without a zone are
 * converted to UTC with the given offset (broker server time − UTC).
 */
class CandleCsvParser
{
    /**
     * @return array{bars: list<array{0:int,1:string,2:string,3:string,4:string,5:int}>, rows: int, skipped: int}
     */
    public function parse(string $path, int $utcOffsetSeconds = 0, int $maxRows = 5000): array
    {
        $fh = fopen($path, 'r');
        if ($fh === false) {
            throw new InvalidArgumentException('The file could not be read.');
        }

        $first = fgets($fh);
        if ($first === false) {
            throw new InvalidArgumentException('The file is empty.');
        }
        $first = preg_replace('/^\xEF\xBB\xBF/', '', $first);
        $delimiter = $this->delimiter($first);
        $header = array_map(fn ($h) => strtolower(trim($h, " \t\r\n<>\"")), str_getcsv(trim($first), $delimiter));

        $col = fn (array $names) => array_values(array_intersect($names, $header))[0] ?? null;
        $map = [
            'date' => $col(['date']),
            'time' => $col(['time', 'datetime', 'timestamp', 'opened_at']),
            'open' => $col(['open']),
            'high' => $col(['high']),
            'low' => $col(['low']),
            'close' => $col(['close']),
            'volume' => $col(['tickvol', 'tick_volume', 'volume', 'vol']),
        ];
        foreach (['open', 'high', 'low', 'close'] as $required) {
            if ($map[$required] === null) {
                throw new InvalidArgumentException('Missing column: '.$required.'. Expected a header row with time, open, high, low, close.');
            }
        }
        if ($map['time'] === null && $map['date'] === null) {
            throw new InvalidArgumentException('Missing column: time (or date).');
        }
        $index = array_flip($header);

        $raw = [];
        $rows = 0;
        $skipped = 0;
        while (($line = fgets($fh)) !== false) {
            if (trim($line) === '') {
                continue;
            }
            if (++$rows > $maxRows) {
                fclose($fh);
                throw new InvalidArgumentException("The file has more than {$maxRows} rows. Export fewer bars.");
            }
            $cells = str_getcsv(trim($line), $delimiter);
            $get = fn (?string $name) => $name === null ? null : trim((string) ($cells[$index[$name]] ?? ''));

            $time = $this->time($get($map['date']), $get($map['time']), $utcOffsetSeconds);
            if ($time === null) {
                $skipped++;

                continue;
            }
            $raw[] = [$time, $get($map['open']), $get($map['high']), $get($map['low']), $get($map['close']), (int) ($get($map['volume']) ?: 0)];
        }
        fclose($fh);

        $clean = MarketDataService::cleanBars($raw);

        return ['bars' => $clean['valid'], 'rows' => $rows, 'skipped' => $skipped + $clean['skipped']];
    }

    private function delimiter(string $line): string
    {
        $counts = ["\t" => substr_count($line, "\t"), ';' => substr_count($line, ';'), ',' => substr_count($line, ',')];
        arsort($counts);

        return (string) array_key_first($counts);
    }

    private function time(?string $date, ?string $time, int $offset): ?int
    {
        $value = trim(($date ?? '').' '.($time ?? ''));
        if ($value === '') {
            return null;
        }
        if ($date === null && preg_match('/^\d{9,10}$/', $value)) {
            return (int) $value; // unix seconds are already UTC
        }

        $value = preg_replace('/^(\d{4})\.(\d{2})\.(\d{2})/', '$1-$2-$3', $value);
        try {
            $parsed = CarbonImmutable::parse($value, 'UTC');
        } catch (\Throwable) {
            return null;
        }
        $hasZone = preg_match('/(Z|[+-]\d{2}:?\d{2})$/', $value) === 1;

        return $parsed->getTimestamp() - ($hasZone ? 0 : $offset);
    }
}
