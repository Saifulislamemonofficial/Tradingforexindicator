<?php

namespace App\Services\Analytics;

use App\Support\Money;

/**
 * KPI tiles for a PerformanceAnalytics report (dashboard and strategy pages).
 * Null values render the tile's empty state, never a made-up number.
 */
final class KpiTiles
{
    /**
     * @param  array<string, mixed>  $report
     * @return list<array<string, mixed>>
     */
    public static function fromReport(array $report): array
    {
        $m = $report['metrics'];
        $cur = $report['currency'];
        $money = fn (?string $v, bool $signed = false) => $v === null ? null : Money::format($v, $cur, signed: $signed);
        $has = $m['total'] > 0;

        return [
            ['label' => 'Net profit', 'value' => $has ? $money($m['net_profit'], true) : null, 'icon' => 'scale', 'hint' => $has ? "{$m['total']} closed trades" : null, 'empty' => 'No closed trades in this selection'],
            ['label' => 'Win rate', 'value' => $m['win_rate'] !== null ? $m['win_rate'].'%' : null, 'icon' => 'arrow-trending-up', 'hint' => $has ? "{$m['wins']} W · {$m['losses']} L · {$m['breakeven']} BE" : null, 'empty' => 'Wins ÷ closed trades'],
            ['label' => 'Profit factor', 'value' => $m['profit_factor'], 'icon' => 'chart-bar', 'hint' => 'Gross profit ÷ gross loss', 'empty' => $has ? 'No losing trades yet' : 'Gross profit ÷ gross loss'],
            ['label' => 'Max drawdown', 'value' => $has ? $money($m['max_drawdown']) : null, 'icon' => 'arrow-trending-down', 'hint' => $has ? $m['max_drawdown_percent'].'% from peak' : null, 'empty' => 'Peak-to-trough fall of trading equity'],
            ['label' => 'Average R', 'value' => $m['average_r'] !== null ? $m['average_r'].'R' : null, 'icon' => 'scale', 'hint' => $m['r_count'] ? "{$m['r_count']} trades with a stop loss" : null, 'empty' => 'Needs trades with an initial risk'],
            ['label' => 'Average win', 'value' => $money($m['average_win'], true), 'icon' => 'arrow-trending-up', 'hint' => $has ? 'Gross profit '.$money($m['gross_profit']) : null, 'empty' => 'No winning trades'],
            ['label' => 'Average loss', 'value' => $money($m['average_loss'], true), 'icon' => 'arrow-trending-down', 'hint' => $has ? 'Gross loss '.$money($m['gross_loss']) : null, 'empty' => 'No losing trades'],
            ['label' => 'Current equity', 'value' => $money($report['current_equity']), 'icon' => 'wallet', 'hint' => 'Latest account equity ('.$report['accounts']->count().' '.str('account')->plural($report['accounts']->count()).')', 'empty' => 'No accounts in this selection'],
        ];
    }
}
