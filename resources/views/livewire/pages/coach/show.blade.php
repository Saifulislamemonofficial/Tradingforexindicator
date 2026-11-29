@php
    use App\Enums\CoachAiStatus;
    use App\Enums\CoachReportStatus;
    $facts = $report->facts;
    $narrative = $report->ai_output ?? $report->insights;
    $cur = $report->currency;
    $toneStyle = [
        'positive' => ['icon' => 'arrow-trending-up', 'class' => 'text-profit-600 dark:text-profit-500', 'label' => 'Strength'],
        'negative' => ['icon' => 'arrow-trending-down', 'class' => 'text-loss-600 dark:text-loss-500', 'label' => 'Weakness'],
        'warning' => ['icon' => 'exclamation-triangle', 'class' => 'text-amber-600 dark:text-amber-400', 'label' => 'Warning'],
        'neutral' => ['icon' => 'information-circle', 'class' => 'text-slate-500 dark:text-slate-400', 'label' => 'Note'],
    ];
    $th = 'px-4 py-2 text-left text-xs font-medium text-slate-500 dark:text-slate-400';
    $td = 'px-4 py-2 text-sm text-slate-700 dark:text-slate-200';
@endphp

<div class="space-y-6">
    <x-ui.page-header :title="$report->title()" description="{{ $report->period_start->format('d M Y') }} – {{ $report->period_end->format('d M Y') }} · {{ $cur }} accounts · trades by close time in your timezone">
        <x-slot:actions>
            <x-ui.button variant="ghost" size="sm" :href="route('coach.index')" wire:navigate>All reports</x-ui.button>
            @unless ($report->isWorking())
                <x-ui.button variant="secondary" size="sm" icon="arrow-path" wire:click="regenerate" wire:loading.attr="disabled" wire:target="regenerate"
                             wire:confirm="Generate this report again? It replaces the current version{{ $allowance['limit'] !== 0 ? ' and may use one AI review' : '' }}.">Regenerate</x-ui.button>
                <x-ui.button variant="ghost" size="sm" wire:click="delete" wire:confirm="Delete this report?" class="text-loss-600 dark:text-loss-500">Delete</x-ui.button>
            @endunless
        </x-slot:actions>
    </x-ui.page-header>

    @if (session('error'))
        <x-ui.alert type="danger">{{ session('error') }}</x-ui.alert>
    @endif

    @if ($report->isWorking())
        <x-ui.card wire:poll.2s="refreshStatus" data-coach-working>
            <div class="flex items-center gap-4 py-6" role="status" aria-live="polite">
                <svg class="size-8 animate-spin text-brand-600" viewBox="0 0 24 24" fill="none" aria-hidden="true"><circle cx="12" cy="12" r="10" stroke="currentColor" stroke-opacity=".25" stroke-width="4"/><path d="M22 12a10 10 0 0 0-10-10" stroke="currentColor" stroke-width="4" stroke-linecap="round"/></svg>
                <div>
                    <p class="font-medium text-slate-900 dark:text-white">{{ $report->status === CoachReportStatus::Pending ? 'Waiting to start…' : 'Analysing your trades…' }}</p>
                    <p class="text-sm text-slate-500 dark:text-slate-400">This usually takes less than a minute. You can leave this page; the report is saved when it is ready.</p>
                </div>
            </div>
        </x-ui.card>
    @elseif ($report->status === CoachReportStatus::Failed)
        <x-ui.alert type="danger" title="The report could not be generated">
            {{ $report->error ?? 'Something went wrong. Please try again.' }}
        </x-ui.alert>
    @else
        @if ($msg = $report->ai_status->message())
            <x-ui.alert type="info" data-ai-notice>{{ $msg }}</x-ui.alert>
        @endif

        @php $s = $facts['summary']; $prev = $facts['previous']; @endphp
        <div class="grid grid-cols-2 gap-4 lg:grid-cols-4" data-coach-kpis>
            <x-ui.stat-card label="Closed trades" :value="$s['total']" icon="book-open" :hint="$prev ? 'Previous: '.$prev['total'] : null" />
            <x-ui.stat-card label="Net P/L" :value="\App\Support\Money::format($s['net_profit'], $cur, 2, true)" icon="banknotes" :hint="$prev ? 'Previous: '.\App\Support\Money::format($prev['net_profit'], $cur, 2, true) : null" />
            <x-ui.stat-card label="Win rate" :value="$s['win_rate'] !== null ? $s['win_rate'].'%' : null" icon="chart-bar" :hint="$prev && $prev['win_rate'] !== null ? 'Previous: '.$prev['win_rate'].'%' : null" />
            <x-ui.stat-card label="Profit factor" :value="$s['profit_factor']" icon="scale" empty="No losing trades" />
        </div>

        <x-ui.card data-coach-narrative>
            <div class="flex flex-wrap items-start justify-between gap-3">
                <div class="min-w-0">
                    <h2 class="text-lg font-semibold text-slate-900 dark:text-white">{{ $narrative['headline'] }}</h2>
                    <p class="mt-2 text-sm leading-6 text-slate-600 dark:text-slate-300">{{ $narrative['summary'] }}</p>
                </div>
                @if ($report->ai_status === CoachAiStatus::Used)
                    <x-ui.badge color="brand"><x-ui.icon name="sparkles" class="size-3" /> AI summary of your numbers</x-ui.badge>
                @else
                    <x-ui.badge>Computed from your trades</x-ui.badge>
                @endif
            </div>
        </x-ui.card>

        <div class="grid grid-cols-1 gap-6 lg:grid-cols-2">
            <x-ui.card title="What the coach found">
                @if ($narrative['observations'] === [])
                    <p class="text-sm text-slate-500 dark:text-slate-400">Nothing to report for this period.</p>
                @else
                    <ul class="space-y-4" data-coach-observations>
                        @foreach ($narrative['observations'] as $o)
                            @php $style = $toneStyle[$o['tone']] ?? $toneStyle['neutral']; @endphp
                            <li class="flex gap-3">
                                <x-ui.icon :name="$style['icon']" class="mt-0.5 size-5 shrink-0 {{ $style['class'] }}" />
                                <div>
                                    <p class="text-sm font-medium text-slate-900 dark:text-white"><span class="sr-only">{{ $style['label'] }}: </span>{{ $o['title'] }}</p>
                                    <p class="text-sm text-slate-600 dark:text-slate-300">{{ $o['detail'] }}</p>
                                </div>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </x-ui.card>

            <x-ui.card title="What to work on next">
                <ol class="space-y-4" data-coach-suggestions>
                    @foreach ($narrative['suggestions'] as $i => $t)
                        <li class="flex gap-3">
                            <span class="flex size-6 shrink-0 items-center justify-center rounded-full bg-brand-50 text-xs font-semibold text-brand-700 dark:bg-brand-500/10 dark:text-brand-300">{{ $i + 1 }}</span>
                            <div>
                                <p class="text-sm font-medium text-slate-900 dark:text-white">{{ $t['title'] }}</p>
                                <p class="text-sm text-slate-600 dark:text-slate-300">{{ $t['detail'] }}</p>
                            </div>
                        </li>
                    @endforeach
                </ol>
            </x-ui.card>
        </div>

        @if ($s['total'] > 0)
            <div class="grid grid-cols-1 gap-6 xl:grid-cols-2">
                @foreach (['sessions' => 'By market session', 'strategies' => 'By strategy', 'symbols' => 'By symbol', 'weekdays' => 'By weekday'] as $key => $title)
                    <x-ui.card :title="$title" :padding="false">
                        <div class="overflow-x-auto">
                            <table class="min-w-full divide-y divide-slate-100 dark:divide-white/[0.06]">
                                <thead><tr><th class="{{ $th }}">{{ str($key)->singular()->ucfirst() }}</th><th class="{{ $th }} text-right">Trades</th><th class="{{ $th }} text-right">Win rate</th><th class="{{ $th }} text-right">Net</th></tr></thead>
                                <tbody class="divide-y divide-slate-100 dark:divide-white/[0.06]">
                                    @foreach ($facts[$key] as $row)
                                        <tr><td class="{{ $td }}">{{ $row['label'] }}</td><td class="{{ $td }} text-right tabular-nums">{{ $row['total'] }}</td><td class="{{ $td }} text-right tabular-nums">{{ $row['win_rate'] ?? '—' }}%</td><td class="{{ $td }} text-right"><x-ui.money :amount="$row['net_profit']" :currency="$cur" signed /></td></tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    </x-ui.card>
                @endforeach
            </div>

            <div class="grid grid-cols-1 gap-6 xl:grid-cols-3">
                @php $psy = $facts['psychology']; @endphp
                <x-ui.card title="Recurring mistakes" :subtitle="$psy['journaled'].' of '.$s['total'].' trades journaled'" :padding="false">
                    @if ($psy['mistakes'] === [])
                        <p class="p-5 text-sm text-slate-500 dark:text-slate-400">No mistakes tagged in this period. Tag mistakes on a trade's review page to track them.</p>
                    @else
                        <table class="min-w-full divide-y divide-slate-100 dark:divide-white/[0.06]">
                            <thead><tr><th class="{{ $th }}">Mistake</th><th class="{{ $th }} text-right">Trades</th><th class="{{ $th }} text-right">Net</th></tr></thead>
                            <tbody class="divide-y divide-slate-100 dark:divide-white/[0.06]">
                                @foreach ($psy['mistakes'] as $row)
                                    <tr><td class="{{ $td }}">{{ $row['label'] }}</td><td class="{{ $td }} text-right tabular-nums">{{ $row['total'] }}</td><td class="{{ $td }} text-right"><x-ui.money :amount="$row['net_profit']" :currency="$cur" signed /></td></tr>
                                @endforeach
                            </tbody>
                        </table>
                    @endif
                </x-ui.card>

                @php $ot = $facts['overtrading']; @endphp
                <x-ui.card title="Overtrading" :subtitle="'Limit: '.$ot['threshold'].' trades a day ('.($ot['threshold_source'] === 'risk_rule' ? 'your risk rule' : 'about twice your typical day').')'" data-coach-overtrading>
                    <p class="text-sm text-slate-600 dark:text-slate-300">{{ $ot['active_days'] }} active {{ str('day')->plural($ot['active_days']) }}, typically {{ $ot['median_trades_per_day'] ?? '—' }} trades a day, at most {{ $ot['max_trades_in_a_day'] }}.</p>
                    @if ($ot['days'] === [])
                        <p class="mt-3 text-sm font-medium text-profit-600 dark:text-profit-500">No overtrading days.</p>
                    @else
                        <ul class="mt-3 space-y-1.5 text-sm">
                            @foreach ($ot['days'] as $d)
                                <li class="flex justify-between gap-2"><span class="text-slate-700 dark:text-slate-200">{{ \Carbon\Carbon::parse($d['date'])->format('D d M') }} · {{ $d['trades'] }} trades</span><x-ui.money :amount="$d['net_profit']" :currency="$cur" signed /></li>
                            @endforeach
                        </ul>
                    @endif
                </x-ui.card>

                @php $rv = $facts['revenge']; @endphp
                <x-ui.card title="Revenge trading" :subtitle="'Trades opened within '.$rv['window_minutes'].' minutes of a loss'" data-coach-revenge>
                    @if ($rv['trades'] === 0)
                        <p class="text-sm font-medium text-profit-600 dark:text-profit-500">No trades right after a loss.</p>
                    @else
                        <p class="text-sm text-slate-600 dark:text-slate-300">{{ $rv['trades'] }} {{ str('trade')->plural($rv['trades']) }}, net <x-ui.money :amount="$rv['net_profit']" :currency="$cur" signed />, {{ $rv['with_larger_volume'] }} with a larger volume than the losing trade.</p>
                        <ul class="mt-3 space-y-1.5 text-xs">
                            @foreach ($rv['examples'] as $e)
                                <li class="flex justify-between gap-2"><span class="text-slate-600 dark:text-slate-300">{{ $e['opened_at'] }} · {{ $e['symbol'] }} · {{ $e['minutes_after_loss'] }} min after a loss</span><x-ui.money :amount="$e['net_profit']" :currency="$cur" signed /></li>
                            @endforeach
                        </ul>
                    @endif
                    @if ($rv['tagged_by_user'] > 0)
                        <p class="mt-3 text-xs text-slate-500 dark:text-slate-400">You tagged {{ $rv['tagged_by_user'] }} {{ str('trade')->plural($rv['tagged_by_user']) }} as revenge trading yourself.</p>
                    @endif
                </x-ui.card>
            </div>
        @endif

        <p class="text-xs text-slate-500 dark:text-slate-400">
            Generated {{ $report->generated_at?->timezone(auth()->user()->timezone)->format('d M Y H:i') }}.
            Every number comes from your recorded trades. This is a review of past performance to improve your process, not financial advice or a prediction; no strategy guarantees profits.
        </p>
    @endif
</div>
