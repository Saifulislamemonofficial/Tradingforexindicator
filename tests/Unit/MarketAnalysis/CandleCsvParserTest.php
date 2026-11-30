<?php

namespace Tests\Unit\MarketAnalysis;

use App\Services\MarketAnalysis\CandleCsvParser;
use InvalidArgumentException;
use Tests\TestCase;

class CandleCsvParserTest extends TestCase
{
    private function file(string $content): string
    {
        $path = tempnam(sys_get_temp_dir(), 'candles');
        file_put_contents($path, $content);

        return $path;
    }

    public function test_metatrader_export_with_server_time_offset(): void
    {
        $csv = "<DATE>\t<TIME>\t<OPEN>\t<HIGH>\t<LOW>\t<CLOSE>\t<TICKVOL>\t<VOL>\t<SPREAD>\n"
            ."2026.11.20\t10:00:00\t2650.10\t2655.00\t2648.30\t2652.70\t1500\t0\t12\n"
            ."2026.11.20\t11:00:00\t2652.70\t2653.90\t2649.95\t2651.05\t1320\t0\t12\n";

        $r = (new CandleCsvParser)->parse($this->file($csv), 2 * 3600);

        $this->assertSame(2, $r['rows']);
        $this->assertSame(0, $r['skipped']);
        // 10:00 server time (UTC+2) = 08:00 UTC
        $this->assertSame(strtotime('2026-11-20 08:00:00 UTC'), $r['bars'][0][0]);
        $this->assertSame(['2650.10', '2655.00', '2648.30', '2652.70', 1500], array_slice($r['bars'][0], 1));
    }

    public function test_generic_csv_with_unix_times_semicolons_and_bad_rows(): void
    {
        $csv = "\xEF\xBB\xBFtime;open;high;low;close;volume\n"
            ."1795168800;1.1000;1.1010;1.0990;1.1005;10\n"
            ."1795172400;1.1005;1.1000;1.0995;1.1004;11\n"  // high below open: skipped
            ."not-a-time;1;1;1;1;1\n"                        // skipped
            ."1795168800;1.1001;1.1011;1.0991;1.1006;12\n";  // same bar again: last one wins

        $r = (new CandleCsvParser)->parse($this->file($csv), 3600); // unix times are already UTC

        $this->assertSame(4, $r['rows']);
        $this->assertSame(2, $r['skipped']);
        $this->assertCount(1, $r['bars']);
        $this->assertSame([1795168800, '1.1001', '1.1011', '1.0991', '1.1006', 12], $r['bars'][0]);
    }

    public function test_iso_times_with_a_zone_ignore_the_offset(): void
    {
        $r = (new CandleCsvParser)->parse($this->file("datetime,open,high,low,close\n2026-11-20T10:00:00+00:00,1,2,0.5,1.5\n"), 7200);

        $this->assertSame(strtotime('2026-11-20 10:00:00 UTC'), $r['bars'][0][0]);
    }

    public function test_missing_columns_and_too_many_rows_are_rejected(): void
    {
        try {
            (new CandleCsvParser)->parse($this->file("time,open,high,close\n1795168800,1,2,1\n"));
            $this->fail('Expected missing column error');
        } catch (InvalidArgumentException $e) {
            $this->assertStringContainsString('Missing column: low', $e->getMessage());
        }

        $this->expectExceptionMessage('more than 2 rows');
        (new CandleCsvParser)->parse($this->file("time,open,high,low,close\n1795168800,1,2,0.5,1\n1795172400,1,2,0.5,1\n1795176000,1,2,0.5,1\n"), 0, 2);
    }
}
