<?php

namespace App\Services\Sync;

use App\Enums\TradeDirection;
use App\Enums\TradeSource;
use App\Enums\TradeStatus;
use App\Models\BrokerImportRow;
use App\Models\BrokerSyncRun;
use App\Models\Instrument;
use App\Models\Trade;
use App\Models\TradingAccount;
use App\Services\ActivityLogger;
use App\Services\Trading\TradeCalculator;
use App\Services\Trading\TradeInput;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use SplFileObject;
use Throwable;

/**
 * CSV fallback import for any broker (Exness, XM, other MT5/MT4).
 *
 * Accepts the TradePilot template and the "Positions" table of the MT5
 * terminal history report saved as CSV (Time, Position, Symbol, Type,
 * Volume, Price, S / L, T / P, Time, Price, Commission, Swap, Profit).
 * Header names are matched case-insensitively through aliases; a repeated
 * Time/Price header is the close time/price.
 *
 * Each row is stored raw in broker_import_rows. Rows whose ticket already
 * exists on the account are skipped (duplicate prevention), so importing
 * the same statement twice is safe.
 */
class CsvTradeImporter
{
    public const MAX_ROWS = 5000;

    /** @var array<string, list<string>> canonical field => accepted header names */
    private const ALIASES = [
        'ticket' => ['ticket', 'position', 'position id', 'position_id', 'order', 'deal', 'id'],
        'open_time' => ['open time', 'open_time', 'time', 'opened', 'open date', 'entry time'],
        'type' => ['type', 'direction', 'side', 'action'],
        'volume' => ['volume', 'lots', 'size', 'lot', 'quantity'],
        'symbol' => ['symbol', 'item', 'instrument', 'pair'],
        'open_price' => ['open price', 'open_price', 'price', 'entry price', 'entry'],
        'stop_loss' => ['s / l', 's/l', 'sl', 'stop loss', 'stop_loss'],
        'take_profit' => ['t / p', 't/p', 'tp', 'take profit', 'take_profit'],
        'close_time' => ['close time', 'close_time', 'closed', 'close date', 'exit time'],
        'close_price' => ['close price', 'close_price', 'exit price', 'exit'],
        'commission' => ['commission', 'commissions', 'fee', 'fees'],
        'swap' => ['swap', 'swaps', 'rollover'],
        'profit' => ['profit', 'p/l', 'pnl', 'gross profit', 'profit/loss'],
    ];

    private const REQUIRED = ['ticket', 'open_time', 'type', 'volume', 'symbol', 'open_price', 'close_time', 'close_price', 'profit'];

    /** Section titles that end the Positions table in an MT5 report. */
    private const SECTION_ENDS = ['orders', 'deals', 'open positions', 'working orders', 'results', 'summary'];

    public function __construct(
        private readonly TradeCalculator $calculator,
        private readonly ActivityLogger $logger,
    ) {}

    /**
     * @param  int  $utcOffsetSeconds  statement time zone (broker server time minus UTC)
     */
    public function import(TradingAccount $account, string $path, int $utcOffsetSeconds, string $originalName = 'import.csv'): BrokerSyncRun
    {
        $rows = $this->readRows($path);
        [$headerIndex, $map] = $this->findHeader($rows);

        $run = new BrokerSyncRun([
            'trading_account_id' => $account->id,
            'source' => 'csv',
            'trigger' => 'import',
            'status' => BrokerSyncRun::STATUS_RUNNING,
            'started_at' => now(),
            'message' => mb_substr('File: '.$originalName, 0, 500),
        ]);
        $run->user_id = $account->user_id;
        $run->save();

        try {
            DB::transaction(function () use ($account, $rows, $headerIndex, $map, $utcOffsetSeconds, $run) {
                $seen = [];
                foreach (array_slice($rows, $headerIndex + 1, null, true) as $index => $cells) {
                    if ($this->isBlank($cells)) {
                        if ($run->received > 0) {
                            break; // end of the table
                        }

                        continue;
                    }
                    if (in_array(mb_strtolower(trim((string) $cells[0])), self::SECTION_ENDS, true)) {
                        break;
                    }
                    if ($run->received >= self::MAX_ROWS) {
                        $run->addWarning('Only the first '.self::MAX_ROWS.' rows were imported. Split the file and import the rest.');
                        break;
                    }

                    $run->received++;
                    $this->importRow($account, $run, $index + 1, $cells, $map, $utcOffsetSeconds, $seen);
                }

                $run->forceFill([
                    'status' => $run->warnings ? BrokerSyncRun::STATUS_PARTIAL : BrokerSyncRun::STATUS_SUCCESS,
                    'finished_at' => now(),
                ])->save();

                $account->forceFill(['last_synced_at' => now()])->save();
            });
        } catch (Throwable $e) {
            $run->refresh()->forceFill(['status' => BrokerSyncRun::STATUS_FAILED, 'finished_at' => now(), 'message' => 'Import failed. Nothing from this file was saved.'])->save();
            report($e);

            throw $e;
        }

        $this->logger->log('sync.csv_imported', $account->user, $account, ['created' => $run->created, 'skipped' => $run->skipped]);

        return $run;
    }

    /**
     * @param  list<string|null>  $cells
     * @param  array<string, int>  $map
     * @param  array<string, true>  $seen
     */
    private function importRow(TradingAccount $account, BrokerSyncRun $run, int $rowNumber, array $cells, array $map, int $offset, array &$seen): void
    {
        $value = fn (string $field) => isset($map[$field]) ? trim((string) ($cells[$map[$field]] ?? '')) : '';
        $payload = [];
        foreach ($map as $field => $col) {
            $payload[$field] = $cells[$col] ?? null;
        }

        $ticket = $value('ticket');
        $row = new BrokerImportRow([
            'trading_account_id' => $account->id,
            'broker_sync_run_id' => $run->id,
            'row_number' => $rowNumber,
            'external_id' => $ticket !== '' ? mb_substr($ticket, 0, 64) : null,
            'payload' => $payload,
        ]);
        $row->user_id = $account->user_id;

        try {
            $data = $this->parse($value, $offset);
        } catch (\InvalidArgumentException $e) {
            $row->fill(['status' => 'invalid', 'error' => mb_substr($e->getMessage(), 0, 255)])->save();
            $run->skipped++;
            $run->addWarning("Row {$rowNumber}: {$e->getMessage()}");

            return;
        }

        $exists = isset($seen[$data['ticket']]) || Trade::query()->withTrashed()->ownedBy($account->user_id)
            ->where('trading_account_id', $account->id)
            ->where('broker_ticket', $data['ticket'])
            ->exists();

        if ($exists) {
            $row->fill(['status' => 'duplicate'])->save();
            $run->skipped++;

            return;
        }
        $seen[$data['ticket']] = true;

        $instrument = Instrument::resolveFor($account->user, $data['symbol']);
        $risk = null;
        $pips = null;
        if ($instrument === null) {
            $run->addWarning("Symbol {$data['symbol']}: no instrument specification, so pips and risk were not calculated.");
        } else {
            $calc = $this->calculator->calculate(new TradeInput(
                direction: $data['direction'],
                volume: $data['volume'],
                entryPrice: $data['open_price'],
                exitPrice: $data['close_price'],
                stopLoss: $data['stop_loss'],
                grossProfitOverride: $data['profit'],
            ), $instrument, $account->currency);
            $risk = $calc->riskAmount;
            $pips = $calc->pips;
        }

        $trade = new Trade([
            'trading_account_id' => $account->id,
            'broker_ticket' => $data['ticket'],
            'position_id' => $data['ticket'],
            'source' => TradeSource::Csv,
            'symbol' => $instrument?->symbol ?? $data['symbol'],
            'instrument_id' => $instrument?->id,
            'asset_class' => $instrument?->asset_class,
            'direction' => $data['direction'],
            'status' => TradeStatus::Closed,
            'volume' => $data['volume'],
            'open_price' => $data['open_price'],
            'close_price' => $data['close_price'],
            'stop_loss' => $data['stop_loss'],
            'take_profit' => $data['take_profit'],
            'opened_at' => $data['opened_at'],
            'closed_at' => $data['closed_at'],
            'profit' => $data['profit'],
            'commission' => $data['commission'],
            'swap' => $data['swap'],
            'risk_amount' => $risk,
            'pips' => $pips,
        ]);
        $trade->user_id = $account->user_id;
        $trade->save();

        $row->fill(['status' => 'imported'])->save();
        $run->created++;
    }

    /**
     * @return array<string, mixed>
     */
    private function parse(callable $value, int $offset): array
    {
        $ticket = $value('ticket');
        if (! preg_match('/^[A-Za-z0-9._\-]{1,64}$/', $ticket)) {
            throw new \InvalidArgumentException('missing or invalid ticket/position number.');
        }

        $type = mb_strtolower($value('type'));
        $direction = match (true) {
            str_starts_with($type, 'buy') => TradeDirection::Buy,
            str_starts_with($type, 'sell') => TradeDirection::Sell,
            default => throw new \InvalidArgumentException("type \"{$value('type')}\" is not buy or sell (balance rows are skipped)."),
        };

        $symbol = strtoupper($value('symbol'));
        if (! preg_match('/^[A-Z0-9._#\-]{1,30}$/', $symbol)) {
            throw new \InvalidArgumentException('missing or invalid symbol.');
        }

        $num = function (string $field, int $scale, bool $required = true, bool $positive = false) use ($value) {
            $raw = $value($field);
            if ($raw === '' || $raw === '-') {
                if ($required) {
                    throw new \InvalidArgumentException("{$field} is required.");
                }

                return $scale === 2 ? '0.00' : null;
            }
            if (! Num::isNumeric($raw)) {
                throw new \InvalidArgumentException("{$field} \"{$raw}\" is not a number.");
            }
            $dec = Num::dec($raw, $scale);
            if ($positive && ! BigDecimal::of($dec)->isPositive()) {
                throw new \InvalidArgumentException("{$field} must be greater than zero.");
            }

            return $dec;
        };

        $openedAt = $this->parseTime($value('open_time'), $offset, 'open time');
        $closedAt = $this->parseTime($value('close_time'), $offset, 'close time');
        if ($closedAt->lt($openedAt)) {
            throw new \InvalidArgumentException('close time is before open time.');
        }

        return [
            'ticket' => $ticket,
            'direction' => $direction,
            'symbol' => $symbol,
            'volume' => $num('volume', 4, positive: true),
            'open_price' => $num('open_price', 8, positive: true),
            'close_price' => $num('close_price', 8, positive: true),
            'stop_loss' => Num::decOrNull($value('stop_loss') ?: null, 8),
            'take_profit' => Num::decOrNull($value('take_profit') ?: null, 8),
            'commission' => $num('commission', 2, required: false),
            'swap' => $num('swap', 2, required: false),
            'profit' => $num('profit', 2),
            'opened_at' => $openedAt,
            'closed_at' => $closedAt,
        ];
    }

    private function parseTime(string $raw, int $offset, string $label): CarbonImmutable
    {
        // MT5 uses "2026.11.20 09:15:32"; also accept ISO and slashes.
        $normalised = preg_replace('/^(\d{4})[.\/](\d{2})[.\/](\d{2})/', '$1-$2-$3', trim($raw));
        foreach (['Y-m-d H:i:s', 'Y-m-d H:i', 'Y-m-d\TH:i:s', 'Y-m-d\TH:i'] as $format) {
            $time = CarbonImmutable::createFromFormat('!'.$format, (string) $normalised, 'UTC');
            if ($time !== false && $time->format($format) === $normalised) {
                return $time->subSeconds($offset);
            }
        }

        throw new \InvalidArgumentException("{$label} \"{$raw}\" is not a valid date and time (use 2026.11.20 09:15:32).");
    }

    /**
     * @return array<int, list<string|null>>
     */
    private function readRows(string $path): array
    {
        $file = new SplFileObject($path);
        $sample = (string) $file->fread(4096);
        $file->rewind();

        $delimiter = collect([',', ';', "\t"])->sortByDesc(fn ($d) => substr_count($sample, $d))->first();

        $rows = [];
        $file->setFlags(SplFileObject::READ_CSV | SplFileObject::READ_AHEAD | SplFileObject::DROP_NEW_LINE);
        $file->setCsvControl($delimiter, '"', '\\');
        foreach ($file as $i => $cells) {
            if ($i > self::MAX_ROWS + 100) {
                break;
            }
            if (! is_array($cells)) {
                continue;
            }
            if ($i === 0 && isset($cells[0])) {
                $cells[0] = preg_replace('/^\xEF\xBB\xBF/', '', (string) $cells[0]); // UTF-8 BOM
            }
            $rows[$i] = array_map(fn ($c) => $c === null ? null : mb_convert_encoding((string) $c, 'UTF-8', 'UTF-8, Windows-1252'), $cells);
        }

        return $rows;
    }

    /**
     * @param  array<int, list<string|null>>  $rows
     * @return array{0: int, 1: array<string, int>}
     */
    private function findHeader(array $rows): array
    {
        foreach (array_slice($rows, 0, 40, true) as $index => $cells) {
            $map = $this->mapHeader($cells);
            if (count(array_intersect(self::REQUIRED, array_keys($map))) === count(self::REQUIRED)) {
                return [$index, $map];
            }
        }

        throw ValidationException::withMessages([
            'file' => 'No trade table found. The file needs these columns: Ticket/Position, Open time, Type, Volume, Symbol, Open price, Close time, Close price, Profit (Commission, Swap, S/L, T/P optional).',
        ]);
    }

    /**
     * @param  list<string|null>  $cells
     * @return array<string, int>
     */
    private function mapHeader(array $cells): array
    {
        $map = [];
        foreach ($cells as $col => $cell) {
            $name = mb_strtolower(trim((string) $cell));
            if ($name === '') {
                continue;
            }

            // MT5 report: the second "Time" / "Price" columns are the close values.
            if ($name === 'time' && isset($map['open_time'])) {
                $map['close_time'] ??= $col;

                continue;
            }
            if ($name === 'price' && isset($map['open_price'])) {
                $map['close_price'] ??= $col;

                continue;
            }

            foreach (self::ALIASES as $field => $aliases) {
                if (! isset($map[$field]) && in_array($name, $aliases, true)) {
                    $map[$field] = $col;
                    break;
                }
            }
        }

        return $map;
    }

    /**
     * @param  list<string|null>  $cells
     */
    private function isBlank(array $cells): bool
    {
        return collect($cells)->every(fn ($c) => trim((string) $c) === '');
    }
}
