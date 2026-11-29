<?php

namespace App\Services\Reports;

use App\Models\Trade;
use OpenSpout\Common\Entity\Cell;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\XLSX\Writer;

/**
 * Excel workbook (.xlsx) of a performance report: Summary, Trades, Monthly,
 * Strategies, Symbols and Psychology sheets. Money and ratios are numeric
 * cells (two decimals) so they can be summed and charted in Excel; the
 * values come from the same exact-decimal analytics as the app.
 */
class XlsxReportWriter
{
    private Style $header;

    private Style $money;

    private Style $title;

    public function __construct()
    {
        $this->header = new Style(fontBold: true, backgroundColor: 'E2E8F0');
        $this->money = new Style(format: '#,##0.00;[Red]-#,##0.00');
        $this->title = new Style(fontBold: true, fontSize: 14);
    }

    /**
     * @param  array<string, mixed>  $data  ReportBuilder::performance()
     */
    public function write(array $data, string $path): void
    {
        $report = $data['report'];
        $cur = $report['currency'];
        $tz = $data['user']->timezone ?: 'UTC';
        $writer = new Writer;
        $writer->openToFile($path);

        // Summary
        $writer->getCurrentSheet()->setName('Summary');
        $writer->getCurrentSheet()->setColumnWidth(28, 1);
        $writer->getCurrentSheet()->setColumnWidth(22, 2);
        $writer->addRow(Row::fromValuesWithStyle([config('tradepilot.name').' performance report'], $this->title));
        $writer->addRow(Row::fromValues(['Generated', $data['generated_at']->format('Y-m-d H:i').' ('.$tz.')']));
        $writer->addRow(Row::fromValues(['Currency', $cur]));
        foreach ($data['filters'] as $label => $value) {
            $writer->addRow(Row::fromValues([$label, $value]));
        }
        $writer->addRow(Row::fromValues([]));
        $m = $report['metrics'];
        $writer->addRow(Row::fromValuesWithStyle(['Metric', 'Value'], $this->header));
        foreach ([
            ['Closed trades', $m['total']],
            ['Winning trades', $m['wins']],
            ['Losing trades', $m['losses']],
            ['Breakeven trades', $m['breakeven']],
            ['Win rate %', $this->n($m['win_rate'])],
            ['Gross profit', $this->n($m['gross_profit']), true],
            ['Gross loss', $this->n($m['gross_loss']), true],
            ['Net profit', $this->n($m['net_profit']), true],
            ['Profit factor', $this->n($m['profit_factor'])],
            ['Average R', $this->n($m['average_r'])],
            ['Average win', $this->n($m['average_win']), true],
            ['Average loss', $this->n($m['average_loss']), true],
            ['Max drawdown', $this->n($m['max_drawdown']), true],
            ['Max drawdown %', $this->n($m['max_drawdown_percent'])],
            ['Starting balance', $this->n($report['starting_balance']), true],
            ['Current equity', $this->n($report['current_equity']), true],
        ] as $line) {
            $writer->addRow($this->row([$line[0], $line[1]], ($line[2] ?? false) ? [1] : []));
        }

        // Trades
        $sheet = $writer->addNewSheetAndMakeItCurrent();
        $sheet->setName('Trades');
        $headers = ['Ticket', 'Account', 'Symbol', 'Type', 'Volume', 'Open time', 'Open price', 'Close time', 'Close price', 'Stop loss', 'Take profit', 'Gross profit', 'Commission', 'Swap', 'Net profit', 'Risk', 'R multiple', 'Pips', 'Strategy', 'Emotion', 'Confidence', 'Followed plan', 'Source'];
        $writer->addRow(Row::fromValuesWithStyle($headers, $this->header));
        /** @var Trade $t */
        foreach ($data['trades'] as $t) {
            $writer->addRow($this->row([
                $t->broker_ticket, $t->tradingAccount?->name, $t->symbol, $t->direction->value, $this->n($t->volume),
                $t->opened_at->timezone($tz)->format('Y-m-d H:i:s'), $this->n($t->open_price),
                $t->closed_at?->timezone($tz)->format('Y-m-d H:i:s'), $this->n($t->close_price),
                $this->n($t->stop_loss), $this->n($t->take_profit),
                $this->n($t->profit), $this->n($t->commission), $this->n($t->swap), $this->n($t->net_profit),
                $this->n($t->risk_amount), $this->n($t->r_multiple), $this->n($t->pips),
                $t->strategy?->name, $t->emotion, $t->confidence, $t->followed_plan === null ? null : ($t->followed_plan ? 'yes' : 'no'), $t->source->value,
            ], [11, 12, 13, 14, 15]));
        }

        // Monthly
        $sheet = $writer->addNewSheetAndMakeItCurrent();
        $sheet->setName('Monthly');
        $writer->addRow(Row::fromValuesWithStyle(['Month', 'Trades', 'Win rate %', 'Net profit ('.$cur.')'], $this->header));
        $c = $report['charts'];
        foreach ($c['monthly']['labels'] as $i => $month) {
            $writer->addRow($this->row([$month, $c['win_rate']['trades'][$i], $this->n($c['win_rate']['values'][$i]), $this->n($c['monthly']['values'][$i])], [3]));
        }

        // Strategies
        $sheet = $writer->addNewSheetAndMakeItCurrent();
        $sheet->setName('Strategies');
        $writer->addRow(Row::fromValuesWithStyle(['Strategy', 'Trades', 'Win rate %', 'Profit factor', 'Net profit ('.$cur.')', 'Average R'], $this->header));
        foreach ($data['strategies'] as $s) {
            if ($s['total'] === 0) {
                continue;
            }
            $writer->addRow($this->row([$s['name'], $s['total'], $this->n($s['win_rate']), $this->n($s['profit_factor']), $this->n($s['net_profit']), $this->n($s['average_r'])], [4]));
        }

        // Symbols, sessions, brokers
        $sheet = $writer->addNewSheetAndMakeItCurrent();
        $sheet->setName('Breakdown');
        foreach (['symbol' => 'Symbol', 'session' => 'Session', 'direction' => 'Direction', 'broker' => 'Broker'] as $key => $label) {
            $writer->addRow(Row::fromValuesWithStyle([$label, 'Trades', 'Win rate %', 'Net profit ('.$cur.')'], $this->header));
            foreach ($c[$key]['labels'] as $i => $name) {
                $writer->addRow($this->row([$name, $c[$key]['trades'][$i], $this->n($c[$key]['win_rate'][$i]), $this->n($c[$key]['values'][$i])], [3]));
            }
            $writer->addRow(Row::fromValues([]));
        }

        // Psychology
        $sheet = $writer->addNewSheetAndMakeItCurrent();
        $sheet->setName('Psychology');
        $p = $data['psychology'];
        $writer->addRow(Row::fromValuesWithStyle(['Metric', 'Value'], $this->header));
        $writer->addRow(Row::fromValues(['Journaled trades', $p['metrics']['journaled']]));
        $writer->addRow(Row::fromValues(['Plan adherence %', $this->n($p['metrics']['plan_adherence'])]));
        $writer->addRow($this->row(['Net profit of trades with mistakes', $this->n($p['metrics']['mistake_net'])], [1]));
        $writer->addRow(Row::fromValues([]));
        foreach (['emotion' => 'Emotion before entry', 'plan' => 'Plan', 'confidence' => 'Confidence', 'mistake' => 'Mistake'] as $key => $label) {
            $writer->addRow(Row::fromValuesWithStyle([$label, 'Trades', 'Win rate %', 'Net profit ('.$cur.')', 'Average R'], $this->header));
            foreach ($p['groups'][$key] as $g) {
                $writer->addRow($this->row([$g['label'], $g['total'], $this->n($g['win_rate']), $this->n($g['net_profit']), $this->n($g['average_r'])], [3]));
            }
            $writer->addRow(Row::fromValues([]));
        }

        $writer->close();
    }

    /**
     * Decimal string → number for a spreadsheet cell (display file only;
     * every calculation was already done with exact decimals).
     */
    private function n(?string $value): int|float|null
    {
        if ($value === null || $value === '') {
            return null;
        }

        return str_contains($value, '.') ? (float) $value : (int) $value;
    }

    /**
     * @param  list<mixed>  $values
     * @param  list<int>  $moneyColumns
     */
    private function row(array $values, array $moneyColumns = []): Row
    {
        $cells = [];
        foreach ($values as $i => $value) {
            $cells[] = in_array($i, $moneyColumns, true) && $value !== null
                ? Cell::fromValue($value, $this->money)
                : Cell::fromValue($value);
        }

        return new Row($cells);
    }
}
