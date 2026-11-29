<?php

namespace App\Services\Reports;

use App\Models\Trade;
use App\Models\User;
use App\Services\Analytics\PerformanceFilters;
use App\Support\CsvWriter;

/**
 * Trade export as CSV. The first columns use the same header names as the
 * importer, so an export can be imported again (e.g. into another account)
 * with the import wizard. Money is written as plain decimals in the account
 * currency; times are in the user's time zone.
 */
class TradeCsvExporter
{
    public const HEADERS = [
        'Ticket', 'Symbol', 'Type', 'Volume', 'Open time', 'Open price', 'S/L', 'T/P', 'Close time', 'Close price',
        'Commission', 'Swap', 'Profit', 'Net profit', 'Status', 'Account', 'Broker', 'Currency', 'Source', 'Asset class',
        'Risk amount', 'R multiple', 'Pips', 'Strategy', 'Emotion before', 'Emotion after', 'Confidence', 'Followed plan',
        'Mistake tags', 'Rating', 'Tags', 'Entry reason', 'Exit reason', 'Mistake details', 'Lessons learned', 'Notes', 'Time zone',
    ];

    public function __construct(private readonly ReportBuilder $builder) {}

    /**
     * @param  resource  $handle
     */
    public function write(User $user, PerformanceFilters $filters, $handle): int
    {
        $tz = $user->timezone ?: 'UTC';
        $csv = new CsvWriter($handle);
        $csv->row(self::HEADERS);
        $count = 0;

        $this->builder->tradesQuery($user, $filters)->chunk(500, function ($trades) use ($csv, $tz, &$count) {
            foreach ($trades as $trade) {
                $csv->row($this->row($trade, $tz));
                $count++;
            }
        });

        return $count;
    }

    /**
     * @return list<mixed>
     */
    public function row(Trade $t, string $tz): array
    {
        $num = fn (?string $v) => $v === null ? null : (str_contains($v, '.') ? rtrim(rtrim($v, '0'), '.') : $v);
        $closed = $t->status->value === 'closed';

        return [
            $t->broker_ticket,
            $t->symbol,
            $t->direction->value,
            $num($t->volume),
            $t->opened_at->timezone($tz)->format('Y-m-d H:i:s'),
            $num($t->open_price),
            $num($t->stop_loss),
            $num($t->take_profit),
            $t->closed_at?->timezone($tz)->format('Y-m-d H:i:s'),
            $num($t->close_price),
            $t->commission,
            $t->swap,
            $t->profit,
            $closed ? $t->net_profit : null,
            $t->status->value,
            $t->tradingAccount?->name,
            $t->tradingAccount?->broker?->name,
            $t->tradingAccount?->currency,
            $t->source->value,
            $t->asset_class?->value,
            $t->risk_amount,
            $t->r_multiple,
            $t->pips,
            $t->strategy?->name,
            $t->emotion,
            $t->emotion_after,
            $t->confidence,
            $t->followed_plan,
            implode(', ', array_map(fn ($m) => $m->label(), $t->mistakeList())),
            $t->rating,
            implode(', ', $t->tags ?? []),
            $t->entry_reason,
            $t->exit_reason,
            $t->mistakes,
            $t->lessons_learned,
            $t->personal_notes,
            $tz,
        ];
    }
}
