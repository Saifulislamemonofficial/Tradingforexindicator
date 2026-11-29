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
use Carbon\Exceptions\InvalidFormatException;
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
 * exists on the account, or that match an existing trade's symbol, side,
 * open time and volume, are skipped (duplicate prevention), so importing
 * the same statement twice is safe.
 *
 * Two entry points: import() detects the columns automatically (sync page);
 * analyse() + importRows() take an explicit column mapping (import wizard).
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

    /** Fields the wizard needs mapped. Without a ticket column a stable id is generated. */
    public const WIZARD_REQUIRED = ['open_time', 'type', 'volume', 'symbol', 'open_price', 'close_time', 'close_price', 'profit'];

    public const LABELS = [
        'ticket' => 'Ticket / position',
        'symbol' => 'Symbol',
        'type' => 'Type (buy/sell)',
        'volume' => 'Volume (lots)',
        'open_time' => 'Open time',
        'open_price' => 'Open price',
        'close_time' => 'Close time',
        'close_price' => 'Close price',
        'stop_loss' => 'Stop loss',
        'take_profit' => 'Take profit',
        'commission' => 'Commission',
        'swap' => 'Swap',
        'profit' => 'Profit (gross)',
    ];

    private const REQUIRED = ['ticket', 'open_time', 'type', 'volume', 'symbol', 'open_price', 'close_time', 'close_price', 'profit'];

    /** Section titles that end the Positions table in an MT5 report. */
    private const SECTION_ENDS = ['orders', 'deals', 'open positions', 'working orders', 'results', 'summary'];

    public function __construct(
        private readonly TradeCalculator $calculator,
        private readonly ActivityLogger $logger,
    ) {}

    /**
     * Quick import with automatic column detection (Phase 5 behaviour).
     *
     * @param  int  $utcOffsetSeconds  statement time zone (broker server time minus UTC)
     */
    public function import(TradingAccount $account, string $path, int $utcOffsetSeconds, string $originalName = 'import.csv'): BrokerSyncRun
    {
        $rows = $this->read($path);
        [$headerIndex, $map] = $this->findHeader($rows);

        return $this->importRows($account, $rows, new CsvImportOptions($headerIndex, $map, $utcOffsetSeconds), $originalName);
    }

    /**
     * Imports with explicit options (column mapping wizard). Rows are checked
     * again at import time, so the result never depends on a stale preview.
     *
     * @param  array<int, list<string|null>>  $rows
     */
    public function importRows(TradingAccount $account, array $rows, CsvImportOptions $options, string $originalName = 'import.csv'): BrokerSyncRun
    {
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
            DB::transaction(function () use ($account, $rows, $options, $run) {
                $analysis = $this->analyse($account, $rows, $options);
                foreach ($analysis['warnings'] as $warning) {
                    $run->addWarning($warning);
                }

                foreach ($analysis['rows'] as $result) {
                    $run->received++;
                    $this->persistRow($account, $run, $result, $options);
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
     * Checks every row without saving anything: parsed values, validation
     * errors and duplicates (same ticket on the account or earlier in the
     * file, or an existing trade with the same symbol, side, open time and
     * volume).
     *
     * @param  array<int, list<string|null>>  $rows
     * @return array{rows: list<CsvRowResult>, warnings: list<string>, counts: array<string, int>, totals: array<string, string>}
     */
    public function analyse(TradingAccount $account, array $rows, CsvImportOptions $options): array
    {
        $results = [];
        $warnings = [];
        $counts = [CsvRowResult::VALID => 0, CsvRowResult::DUPLICATE => 0, CsvRowResult::INVALID => 0];
        $totals = ['profit' => BigDecimal::zero(), 'commission' => BigDecimal::zero(), 'swap' => BigDecimal::zero()];
        $existing = $this->existingTrades($account);
        $seenTickets = [];
        $seenContent = [];
        $instruments = [];

        foreach (array_slice($rows, $options->headerRow + 1, null, true) as $index => $cells) {
            if ($this->isBlank($cells)) {
                if ($results !== []) {
                    break; // end of the table
                }

                continue;
            }
            if (in_array(mb_strtolower(trim((string) ($cells[0] ?? ''))), self::SECTION_ENDS, true)) {
                break;
            }
            if (count($results) >= self::MAX_ROWS) {
                $warnings[] = 'Only the first '.self::MAX_ROWS.' rows were imported. Split the file and import the rest.';
                break;
            }

            $rowNumber = $index + 1;
            $value = fn (string $field) => ($col = $options->column($field)) === null ? '' : trim((string) ($cells[$col] ?? ''));

            try {
                $data = $this->parse($value, $options);
            } catch (\InvalidArgumentException $e) {
                $results[] = new CsvRowResult($rowNumber, CsvRowResult::INVALID, $cells, error: $e->getMessage());
                $counts[CsvRowResult::INVALID]++;

                continue;
            }

            $instruments[$data['symbol']] ??= Instrument::resolveFor($account->user, $data['symbol']);
            $data['instrument'] = $instruments[$data['symbol']];
            $data['stored_symbol'] = $data['instrument']?->symbol ?? $data['symbol'];
            $contentKey = self::contentKey($data['stored_symbol'], $data['direction']->value, $data['opened_at'], $data['volume']);

            $duplicate = match (true) {
                isset($existing['tickets'][$data['ticket']]) => "Ticket {$data['ticket']} is already on this account.",
                isset($seenTickets[$data['ticket']]) => "Same ticket as row {$seenTickets[$data['ticket']]}.",
                isset($existing['content'][$contentKey]) => "Matches existing trade #{$existing['content'][$contentKey]} (same symbol, side, open time and volume).",
                isset($seenContent[$contentKey]) => "Same trade as row {$seenContent[$contentKey]}.",
                default => null,
            };

            if ($duplicate !== null) {
                $results[] = new CsvRowResult($rowNumber, CsvRowResult::DUPLICATE, $cells, $data, $duplicate);
                $counts[CsvRowResult::DUPLICATE]++;

                continue;
            }

            $seenTickets[$data['ticket']] = $rowNumber;
            $seenContent[$contentKey] = $rowNumber;
            $data['net_profit'] = Trade::calculateNetProfit($data['profit'], $data['commission'], $data['swap']);
            foreach (['profit', 'commission', 'swap'] as $field) {
                $totals[$field] = $totals[$field]->plus($data[$field]);
            }
            $results[] = new CsvRowResult($rowNumber, CsvRowResult::VALID, $cells, $data);
            $counts[CsvRowResult::VALID]++;
        }

        $net = $totals['profit']->plus($totals['commission'])->plus($totals['swap']);

        return [
            'rows' => $results,
            'warnings' => $warnings,
            'counts' => $counts,
            'totals' => array_map(fn (BigDecimal $v) => (string) $v->toScale(2), $totals + ['net' => $net]),
        ];
    }

    private function persistRow(TradingAccount $account, BrokerSyncRun $run, CsvRowResult $result, CsvImportOptions $options): void
    {
        $payload = [];
        foreach ($options->mapping as $field => $col) {
            if ($col !== null) {
                $payload[$field] = $result->cells[$col] ?? null;
            }
        }

        $row = new BrokerImportRow([
            'trading_account_id' => $account->id,
            'broker_sync_run_id' => $run->id,
            'row_number' => $result->rowNumber,
            'external_id' => isset($result->data['ticket']) ? mb_substr($result->data['ticket'], 0, 64) : null,
            'payload' => $payload,
        ]);
        $row->user_id = $account->user_id;

        if ($result->status === CsvRowResult::INVALID) {
            $row->fill(['status' => 'invalid', 'error' => mb_substr((string) $result->error, 0, 255)])->save();
            $run->skipped++;
            $run->addWarning("Row {$result->rowNumber}: {$result->error}");

            return;
        }

        if ($result->status === CsvRowResult::DUPLICATE) {
            $row->fill(['status' => 'duplicate', 'error' => mb_substr((string) $result->error, 0, 255)])->save();
            $run->skipped++;

            return;
        }

        $data = $result->data;
        $instrument = $data['instrument'];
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
            'symbol' => $data['stored_symbol'],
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
     * @return array{tickets: array<string, true>, content: array<string, string>}
     */
    private function existingTrades(TradingAccount $account): array
    {
        $tickets = [];
        $content = [];
        Trade::query()->withTrashed()->ownedBy($account->user_id)
            ->where('trading_account_id', $account->id)
            ->select(['id', 'broker_ticket', 'symbol', 'direction', 'opened_at', 'volume'])
            ->orderBy('id')
            ->each(function (Trade $t) use (&$tickets, &$content) {
                $tickets[$t->broker_ticket] = true;
                $content[self::contentKey($t->symbol, $t->direction->value, CarbonImmutable::instance($t->opened_at), (string) $t->volume)] ??= $t->broker_ticket;
            });

        return ['tickets' => $tickets, 'content' => $content];
    }

    private static function contentKey(string $symbol, string $direction, CarbonImmutable $openedAt, string $volume): string
    {
        return implode('|', [strtoupper($symbol), $direction, $openedAt->utc()->format('Y-m-d H:i:s'), (string) BigDecimal::of($volume)->toScale(4)]);
    }

    /**
     * @return array<string, mixed>
     */
    private function parse(callable $value, CsvImportOptions $options): array
    {
        $type = mb_strtolower($value('type'));
        $direction = match (true) {
            str_starts_with($type, 'buy'), $type === 'long' => TradeDirection::Buy,
            str_starts_with($type, 'sell'), $type === 'short' => TradeDirection::Sell,
            default => throw new \InvalidArgumentException("type \"{$value('type')}\" is not buy or sell (balance rows are skipped)."),
        };

        $symbol = strtoupper($value('symbol'));
        if (! preg_match('/^[A-Z0-9._#\-]{1,30}$/', $symbol)) {
            throw new \InvalidArgumentException('missing or invalid symbol.');
        }

        $label = fn (string $field) => self::LABELS[$field] ?? $field;
        $number = fn (string $raw) => $options->decimalComma
            ? str_replace(',', '.', str_replace(['.', ' ', "\u{00A0}"], '', $raw))
            : $raw;

        $num = function (string $field, int $scale, bool $required = true, bool $positive = false) use ($value, $label, $number) {
            $raw = $value($field);
            if ($raw === '' || $raw === '-') {
                if ($required) {
                    throw new \InvalidArgumentException("{$label($field)} is required.");
                }

                return $scale === 2 ? '0.00' : null;
            }
            $clean = $number($raw);
            if (! Num::isNumeric($clean)) {
                throw new \InvalidArgumentException("{$label($field)} \"{$raw}\" is not a number.");
            }
            $dec = Num::dec($clean, $scale);
            if ($positive && ! BigDecimal::of($dec)->isPositive()) {
                throw new \InvalidArgumentException("{$label($field)} must be greater than zero.");
            }

            return $dec;
        };
        $optionalPrice = function (string $field) use ($value, $label, $number) {
            $raw = $value($field);
            if ($raw === '' || $raw === '-') {
                return null;
            }
            if (! Num::isNumeric($number($raw))) {
                throw new \InvalidArgumentException("{$label($field)} \"{$raw}\" is not a number.");
            }

            return Num::decOrNull($number($raw), 8);
        };

        $openedAt = $this->parseTime($value('open_time'), $options, 'open time');
        $closedAt = $this->parseTime($value('close_time'), $options, 'close time');
        if ($closedAt->lt($openedAt)) {
            throw new \InvalidArgumentException('close time is before open time.');
        }

        $data = [
            'direction' => $direction,
            'symbol' => $symbol,
            'volume' => $num('volume', 4, positive: true),
            'open_price' => $num('open_price', 8, positive: true),
            'close_price' => $num('close_price', 8, positive: true),
            'stop_loss' => $optionalPrice('stop_loss'),
            'take_profit' => $optionalPrice('take_profit'),
            'commission' => $num('commission', 2, required: false),
            'swap' => $num('swap', 2, required: false),
            'profit' => $num('profit', 2),
            'opened_at' => $openedAt,
            'closed_at' => $closedAt,
        ];

        $ticket = $value('ticket');
        if ($options->column('ticket') === null) {
            // No ticket column: a stable id from the trade itself, so re-imports are still detected.
            $ticket = 'CSV-'.strtoupper(substr(sha1(implode('|', [$symbol, $direction->value, $openedAt->format('Y-m-d H:i:s'), $data['volume'], $data['open_price']])), 0, 16));
        } elseif (! preg_match('/^[A-Za-z0-9._\-]{1,64}$/', $ticket)) {
            throw new \InvalidArgumentException('missing or invalid ticket/position number.');
        }

        return ['ticket' => $ticket] + $data;
    }

    private function parseTime(string $raw, CsvImportOptions $options, string $label): CarbonImmutable
    {
        $raw = trim($raw);
        if ($options->dateFormat !== 'auto' && isset(CsvImportOptions::DATE_FORMATS[$options->dateFormat])) {
            $candidates = [$options->dateFormat.' H:i:s', $options->dateFormat.' H:i', $options->dateFormat];
            $normalised = $raw;
        } else {
            // MT5 uses "2026.11.20 09:15:32"; also accept ISO and slashes.
            $normalised = (string) preg_replace('/^(\d{4})[.\/](\d{2})[.\/](\d{2})/', '$1-$2-$3', $raw);
            $candidates = ['Y-m-d H:i:s', 'Y-m-d H:i', 'Y-m-d\TH:i:s', 'Y-m-d\TH:i'];
        }

        foreach ($candidates as $format) {
            try {
                $time = CarbonImmutable::createFromFormat('!'.$format, $normalised, 'UTC');
            } catch (InvalidFormatException) {
                continue; // Carbon 3 throws instead of returning false
            }
            if ($time !== false && $time->format($format) === $normalised) {
                return $time->subSeconds($options->utcOffsetSeconds);
            }
        }

        $example = $options->dateFormat === 'auto' ? '2026.11.20 09:15:32' : CarbonImmutable::create(2026, 11, 20, 9, 15, 32)->format($options->dateFormat.' H:i:s');

        throw new \InvalidArgumentException("{$label} \"{$raw}\" is not a valid date and time (expected e.g. {$example}).");
    }

    /**
     * Reads a CSV file (comma, semicolon or tab separated; UTF-8 or Windows-1252).
     *
     * @return array<int, list<string|null>>
     */
    public function read(string $path): array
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
     * Best guess of the header row and column mapping for the wizard: the
     * row (within the first 40) whose cells match the most known headers.
     *
     * @param  array<int, list<string|null>>  $rows
     * @return array{header_row: int, mapping: array<string, int|null>}
     */
    public function detect(array $rows): array
    {
        $best = [array_key_first($rows) ?? 0, []];
        foreach (array_slice($rows, 0, 40, true) as $index => $cells) {
            $map = $this->mapHeader($cells);
            if (count($map) > count($best[1])) {
                $best = [$index, $map];
            }
        }

        return ['header_row' => $best[0], 'mapping' => array_merge(array_fill_keys(array_keys(self::ALIASES), null), $best[1])];
    }

    /**
     * @param  list<string|null>  $cells
     * @return array<string, int>
     */
    public function mappingFor(array $cells): array
    {
        return $this->mapHeader($cells);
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
