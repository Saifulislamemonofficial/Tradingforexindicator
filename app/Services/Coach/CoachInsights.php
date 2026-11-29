<?php

namespace App\Services\Coach;

use Brick\Math\BigDecimal;

/**
 * Rule-based coaching from the analyzer facts. Works without any AI provider
 * (Free plan, no API key, provider outage) and is also given to the AI as the
 * baseline it should explain. Every number quoted comes from the facts.
 *
 * Output shape (shared with the AI narrative):
 *   headline: string, summary: string,
 *   observations: list<{tone: positive|negative|warning|neutral, area, title, detail}>,
 *   suggestions: list<{area, title, detail}>
 */
class CoachInsights
{
    /**
     * @param  array<string, mixed>  $facts
     * @return array<string, mixed>
     */
    public function build(array $facts): array
    {
        $cur = $facts['currency'];
        $s = $facts['summary'];
        $obs = [];
        $tips = [];

        if ($s['total'] === 0) {
            return [
                'headline' => 'No closed trades in this period',
                'summary' => 'There are no closed '.$cur.' trades between '.$facts['period']['start'].' and '.$facts['period']['end'].', so there is nothing to analyse yet.',
                'observations' => [],
                'suggestions' => [[
                    'area' => 'journal',
                    'title' => 'Record or sync your trades',
                    'detail' => 'Connect an MT5 account, import a statement, or add trades in the journal. The coach only works from your real trades.',
                ]],
            ];
        }

        $m = fn (?string $v) => $v === null ? 'n/a' : $v.' '.$cur;
        $isNeg = fn (?string $v) => $v !== null && BigDecimal::of($v)->isNegative();
        $isPos = fn (?string $v) => $v !== null && BigDecimal::of($v)->isPositive();
        $minGroup = (int) config('tradepilot.coach.min_group_trades', 3);

        // Overall
        $summary = sprintf('%d closed %s, net %s, win rate %s%%%s.',
            $s['total'], $s['total'] === 1 ? 'trade' : 'trades', $m($s['net_profit']), $s['win_rate'] ?? '0',
            $s['profit_factor'] !== null ? ', profit factor '.$s['profit_factor'] : '');
        if ($prev = $facts['previous']) {
            $summary .= sprintf(' Previous period: %d trades, net %s.', $prev['total'], $m($prev['net_profit']));
        }

        if ($facts['sample']['small_sample']) {
            $obs[] = $this->o('warning', 'sample', 'Small sample',
                sprintf('Only %d closed trades in this period (fewer than %d). Treat these patterns as early signals, not conclusions.', $s['total'], $facts['sample']['min_sample']));
        }

        if ($prev && $prev['net_profit_change'] !== null) {
            $better = $isPos($prev['net_profit_change']);
            $obs[] = $this->o($better ? 'positive' : ($isNeg($prev['net_profit_change']) ? 'negative' : 'neutral'), 'performance',
                $better ? 'Better than the previous period' : 'Compared with the previous period',
                sprintf('Net %s versus %s in the previous period (change %s).', $m($s['net_profit']), $m($prev['net_profit']), $m($prev['net_profit_change'])));
        }

        if ($s['average_win'] !== null && $s['average_loss'] !== null) {
            $avgWin = BigDecimal::of($s['average_win']);
            $avgLoss = BigDecimal::of($s['average_loss'])->abs();
            if ($avgLoss->isGreaterThan($avgWin)) {
                $obs[] = $this->o('negative', 'risk', 'Losses are bigger than wins',
                    sprintf('Average win %s, average loss %s.', $m($s['average_win']), $m($s['average_loss'])));
                $tips[] = $this->t('risk', 'Cut losing trades at the planned stop',
                    sprintf('Your average loss (%s) is larger than your average win (%s). Set the stop loss before entry and do not widen it, or aim for targets that pay more than the risk.', $m($s['average_loss']), $m($s['average_win'])));
            }
        }

        // Mistakes
        $mistakes = $facts['psychology']['mistakes'];
        if ($mistakes !== []) {
            $top = $mistakes[0];
            if ($top['total'] >= 2) {
                $obs[] = $this->o('negative', 'mistakes', 'Recurring mistake: '.$top['label'],
                    sprintf('Tagged on %d trades, net %s.', $top['total'], $m($top['net_profit'])));
                $tips[] = $this->t('mistakes', 'Work on "'.$top['label'].'"', $this->mistakeAdvice($top['key']));
            } else {
                $obs[] = $this->o('neutral', 'mistakes', 'No recurring mistake',
                    sprintf('%d trades had a mistake tagged, net %s, and no mistake was repeated.', $facts['psychology']['trades_with_mistakes'], $m($facts['psychology']['net_with_mistakes'])));
            }
            $costly = collect($mistakes)->sortBy(fn ($r) => (float) $r['net_profit'])->first();
            if ($costly['key'] !== $top['key'] && $isNeg($costly['net_profit'])) {
                $obs[] = $this->o('negative', 'mistakes', 'Most costly mistake: '.$costly['label'],
                    sprintf('Tagged on %d %s, net %s.', $costly['total'], $costly['total'] === 1 ? 'trade' : 'trades', $m($costly['net_profit'])));
            }
        }

        // Plan adherence
        $psy = $facts['psychology'];
        if ($psy['plan_followed'] && $psy['plan_broken']) {
            $obs[] = $this->o('neutral', 'discipline', 'Following your plan',
                sprintf('Plan followed on %d trades (net %s, win rate %s%%), broken on %d trades (net %s, win rate %s%%).',
                    $psy['plan_followed']['total'], $m($psy['plan_followed']['net_profit']), $psy['plan_followed']['win_rate'] ?? '0',
                    $psy['plan_broken']['total'], $m($psy['plan_broken']['net_profit']), $psy['plan_broken']['win_rate'] ?? '0'));
            if ($isNeg($psy['plan_broken']['net_profit'])) {
                $tips[] = $this->t('discipline', 'Only take trades that fit your plan',
                    sprintf('Trades that broke your plan made %s; trades that followed it made %s. Write your entry checklist down and skip any setup that does not tick every box.', $m($psy['plan_broken']['net_profit']), $m($psy['plan_followed']['net_profit'])));
            }
        }

        // Overtrading
        $ot = $facts['overtrading'];
        if ($ot['days'] !== []) {
            $count = count($ot['days']);
            $obs[] = $this->o('warning', 'overtrading', 'Overtrading on '.$count.' '.($count === 1 ? 'day' : 'days'),
                sprintf('%d trades on days with more than %d trades (%s), net %s, win rate %s%%. Other days: net %s, win rate %s%%.',
                    $ot['trades_on_those_days'], $ot['threshold'],
                    $ot['threshold_source'] === 'risk_rule' ? 'your daily limit' : 'about twice your typical day',
                    $m($ot['net_on_those_days']), $ot['win_rate_on_those_days'] ?? '0', $m($ot['net_other_days']), $ot['win_rate_other_days'] ?? '0'));
            $tips[] = $this->t('overtrading', $ot['threshold_source'] === 'risk_rule' ? 'Respect your daily trade limit' : 'Set a daily trade limit',
                $ot['threshold_source'] === 'risk_rule'
                    ? sprintf('Your risk rule allows %d trades a day. Stop for the day once you reach it.', $ot['threshold'])
                    : sprintf('On a typical active day you take %s trades. Add a max-trades-per-day rule in your risk settings and stop when you reach it.', $ot['median_trades_per_day']));
        }

        // Revenge trading
        $rv = $facts['revenge'];
        if ($rv['trades'] > 0) {
            $tone = $isNeg($rv['net_profit']) || $rv['with_larger_volume'] > 0 ? 'warning' : 'neutral';
            $obs[] = $this->o($tone, 'revenge', 'Trades right after a loss',
                sprintf('%d %s opened within %d minutes of a losing trade closing, net %s, win rate %s%%; %d with a larger volume than the losing trade.',
                    $rv['trades'], $rv['trades'] === 1 ? 'trade was' : 'trades were', $rv['window_minutes'], $m($rv['net_profit']), $rv['win_rate'] ?? '0', $rv['with_larger_volume']));
            if ($tone === 'warning') {
                $tips[] = $this->t('revenge', 'Take a break after a loss',
                    sprintf('Wait at least %d minutes after a losing trade before the next entry, and never increase the volume to win the loss back.', $rv['window_minutes']));
            }
        }

        if ($facts['streaks']['longest_losing'] >= 4) {
            $obs[] = $this->o('warning', 'risk', 'Losing streak',
                sprintf('Your longest losing streak was %d trades in a row.', $facts['streaks']['longest_losing']));
        }

        // Sessions and strategies
        foreach (['sessions' => ['session', 'Best session', 'Weakest session'], 'strategies' => ['strategy', 'Best strategy', 'Weakest strategy'], 'symbols' => ['symbol', 'Best symbol', 'Weakest symbol']] as $key => [$area, $bestTitle, $worstTitle]) {
            $rows = array_values(array_filter($facts[$key], fn ($r) => $r['total'] >= $minGroup));
            if (count($rows) < 2) {
                continue;
            }
            usort($rows, fn ($a, $b) => BigDecimal::of($b['net_profit'])->compareTo($a['net_profit']));
            $best = $rows[0];
            $worst = $rows[count($rows) - 1];
            if ($isPos($best['net_profit'])) {
                $obs[] = $this->o('positive', $area, $bestTitle.': '.$best['label'],
                    sprintf('%d trades, net %s, win rate %s%%.', $best['total'], $m($best['net_profit']), $best['win_rate'] ?? '0'));
            }
            if ($isNeg($worst['net_profit'])) {
                $obs[] = $this->o('negative', $area, $worstTitle.': '.$worst['label'],
                    sprintf('%d trades, net %s, win rate %s%%.', $worst['total'], $m($worst['net_profit']), $worst['win_rate'] ?? '0'));
                if ($area !== 'symbol') {
                    $tips[] = $this->t($area, 'Review "'.$worst['label'].'"',
                        sprintf('%d trades in %s lost %s. Review these trades in the journal and decide whether to trade it smaller, change the rules, or pause it.', $worst['total'], $worst['label'], $m($worst['net_profit'])));
                }
            }
        }

        // Risk control
        $risk = $facts['risk'];
        if ($risk['without_stop_loss'] > 0) {
            $obs[] = $this->o('warning', 'risk', 'Trades without a stop loss',
                sprintf('%d of %d trades had no stop loss recorded, net %s.', $risk['without_stop_loss'], $s['total'], $m($risk['net_without_stop_loss'])));
            $tips[] = $this->t('risk', 'Use a stop loss on every trade',
                sprintf('%d trades had no stop loss. Decide the exit before entering so a single trade cannot do outsized damage.', $risk['without_stop_loss']));
        }

        // Journal coverage
        if ($psy['coverage'] !== null && BigDecimal::of($psy['coverage'])->isLessThan(50)) {
            $tips[] = $this->t('journal', 'Journal more of your trades',
                sprintf('Only %s%% of these trades have emotions, plan adherence or mistakes recorded. The more you journal, the more specific this coaching becomes.', $psy['coverage']));
        }

        if ($tips === []) {
            $tips[] = $this->t('process', 'Keep doing what works',
                'No recurring problem stood out in this period. Keep journaling every trade and review this report again next period.');
        }

        $headline = $isPos($s['net_profit'])
            ? sprintf('Profitable period: net %s from %d trades', $m($s['net_profit']), $s['total'])
            : ($isNeg($s['net_profit'])
                ? sprintf('Losing period: net %s from %d trades', $m($s['net_profit']), $s['total'])
                : sprintf('Breakeven period from %d trades', $s['total']));

        return [
            'headline' => $headline,
            'summary' => $summary,
            'observations' => $obs,
            'suggestions' => array_slice($tips, 0, 6),
        ];
    }

    private function mistakeAdvice(string $key): string
    {
        return match ($key) {
            'fomo' => 'Only enter on your planned trigger. If the move already happened, let it go and wait for the next setup.',
            'no_stop_loss' => 'Place the stop loss together with the entry order, every time.',
            'moved_stop_loss' => 'Once the stop is set, only move it in your favour (to breakeven or trailing), never further away.',
            'oversized' => 'Size every position from your risk per trade, not from how confident you feel.',
            'early_exit' => 'Decide the target before entry and let the trade reach the target or the stop unless your exit rule triggers.',
            'late_exit' => 'Respect the stop. Holding a losing trade hoping it comes back turns small losses into big ones.',
            'chased_entry' => 'Use limit orders at your planned level instead of chasing the price.',
            'revenge_trade' => 'After a loss, step away from the screen before the next trade.',
            'overtrading' => 'Set a maximum number of trades per day and stop when you reach it.',
            'ignored_plan' => 'Read your plan before each session and skip any trade that does not match it.',
            'news_gamble' => 'Check the economic calendar and stay flat around high-impact releases unless news trading is part of your plan.',
            'counter_trend' => 'Check the higher timeframe trend before entering and favour trades in its direction.',
            default => 'Review the trades with this tag in the journal and write one rule that would have prevented it.',
        };
    }

    /**
     * @return array{tone: string, area: string, title: string, detail: string}
     */
    private function o(string $tone, string $area, string $title, string $detail): array
    {
        return compact('tone', 'area', 'title', 'detail');
    }

    /**
     * @return array{area: string, title: string, detail: string}
     */
    private function t(string $area, string $title, string $detail): array
    {
        return compact('area', 'title', 'detail');
    }
}
