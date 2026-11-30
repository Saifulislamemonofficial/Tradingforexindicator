@php
    $tz = auth()->user()->timezone ?: 'UTC';
    $fmtTime = fn ($ts) => \Carbon\CarbonImmutable::createFromTimestampUTC($ts)->setTimezone($tz)->format('M j, H:i');
    $digits = $analysis['digits'] ?? 5;
    $p = fn ($v) => number_format((float) $v, $digits, '.', '');
    $ready = $analysis['ready'] ?? false;
    $atr = $analysis['atr'] ?? 0;
    $eventLabels = ['breakout' => 'Breakout', 'retest' => 'Retest held', 'failed_breakout' => 'Failed breakout'];
    $setupLabels = ['breakout_retest' => 'Breakout retest', 'level_bounce' => 'Level bounce'];
@endphp

<div class="space-y-6">
    <x-ui.page-header title="Market Analysis" description="Support and resistance found from your own MT5 price data, how often price broke out and retested each level, and rule-based trade ideas with their reasons. You decide; TradePilot never places trades." />

    <x-ui.alert type="warning" title="Ideas, not signals" data-analysis-disclaimer>
        No analysis is accurate every time. These ideas come from fixed rules applied to past prices: they are not financial advice and not predictions. Check each reason yourself, always use a stop loss, and risk only what you can afford to lose.
    </x-ui.alert>

    @if (session('status'))
        <x-ui.alert type="success">{{ session('status') }}</x-ui.alert>
    @endif

    {{-- Series picker --}}
    @if ($series->isNotEmpty())
        <x-ui.card title="Your price data" subtitle="Pick a symbol and timeframe to analyse.">
            <div class="flex flex-wrap gap-2" data-series-list>
                @foreach ($series as $s)
                    @php $active = $s->symbol === $symbol && $s->timeframe === $timeframe; @endphp
                    <button type="button" wire:click="selectSeries('{{ $s->symbol }}', '{{ $s->timeframe }}')"
                            @class([
                                'rounded-xl border px-3 py-2 text-left text-sm transition',
                                'border-brand-500 bg-brand-50 text-brand-800 dark:border-brand-400 dark:bg-brand-500/10 dark:text-brand-100' => $active,
                                'border-slate-200 text-slate-700 hover:bg-slate-50 dark:border-white/10 dark:text-slate-200 dark:hover:bg-white/5' => ! $active,
                            ])>
                        <span class="font-semibold">{{ $s->symbol }}</span> <span class="text-xs">{{ $s->timeframe }}</span>
                        <span class="block text-[11px] text-slate-500 dark:text-slate-400">{{ number_format($s->bars) }} bars · last {{ \Carbon\CarbonImmutable::parse($s->last_bar, 'UTC')->setTimezone($tz)->format('M j, H:i') }}</span>
                    </button>
                @endforeach
            </div>
            <div class="mt-4 flex flex-wrap items-end gap-3">
                <div class="w-44">
                    <x-ui.select label="Level sensitivity" name="sensitivity" live>
                        <option value="low">Low (major levels)</option>
                        <option value="normal">Normal</option>
                        <option value="high">High (more levels)</option>
                    </x-ui.select>
                </div>
                @if ($symbol !== '')
                    <x-ui.button variant="ghost" size="sm" wire:click="deleteSeries" wire:confirm="Delete all {{ $symbol }} {{ $timeframe }} candles? The bridge or a new upload can add them again.">Delete this data</x-ui.button>
                @endif
            </div>
        </x-ui.card>
    @endif

    @if ($series->isEmpty())
        <x-ui.card>
            <x-ui.empty-state icon="arrow-trending-up" title="No price data yet"
                description="Analysis needs real candles. Let your MT5 bridge send them (choose symbols below), or upload a CSV exported from MetaTrader 5." />
        </x-ui.card>
    @elseif (! $ready)
        <x-ui.alert type="info">{{ $analysis['message'] ?? 'Select a symbol and timeframe.' }}</x-ui.alert>
    @else
        <div class="grid grid-cols-1 gap-6 xl:grid-cols-3">
            <div class="min-w-0 space-y-6 xl:col-span-2">
                {{-- Chart --}}
                <x-ui.card :title="$symbol.' · '.$timeframe" :subtitle="'Last '.$chart['bars'].' of '.$analysis['candles'].' closed candles · last close '.$p($analysis['last_close']).' · ATR(14) '.$p($atr)" :padding="false">
                    <div class="overflow-x-auto px-2 pt-3" x-data x-init="$el.scrollLeft = $el.scrollWidth" data-candle-chart>
                        <svg viewBox="0 0 {{ $chart['width'] }} {{ $chart['height'] }}" class="h-auto w-full min-w-[640px]" role="img" aria-label="{{ $symbol }} candlestick chart with support and resistance zones">
                            @foreach ($chart['ticks'] as $t)
                                <line x1="0" x2="{{ $chart['plot_width'] }}" y1="{{ $t['y'] }}" y2="{{ $t['y'] }}" class="stroke-slate-200 dark:stroke-white/10" stroke-width="1" />
                                <text x="{{ $chart['plot_width'] + 6 }}" y="{{ $t['y'] + 4 }}" class="fill-slate-400" font-size="12">{{ $t['label'] }}</text>
                            @endforeach
                            @foreach ($chart['zones'] as $z)
                                <rect x="0" y="{{ $z['y'] }}" width="{{ $chart['plot_width'] }}" height="{{ $z['height'] }}"
                                      class="{{ $z['role'] === 'support' ? 'fill-emerald-500/15' : 'fill-rose-500/15' }}" />
                                <line x1="0" x2="{{ $chart['plot_width'] }}" y1="{{ $z['line'] }}" y2="{{ $z['line'] }}" stroke-dasharray="6 4" stroke-width="1.2"
                                      class="{{ $z['role'] === 'support' ? 'stroke-emerald-600 dark:stroke-emerald-400' : 'stroke-rose-600 dark:stroke-rose-400' }}" />
                                <text x="6" y="{{ $z['line'] - 4 }}" font-size="12" font-weight="600" class="{{ $z['role'] === 'support' ? 'fill-emerald-700 dark:fill-emerald-300' : 'fill-rose-700 dark:fill-rose-300' }}">{{ $z['role'] === 'support' ? 'S' : 'R' }} {{ $z['label'] }} · {{ $z['touches'] }}×</text>
                            @endforeach
                            @foreach ($chart['candles'] as $c)
                                <line x1="{{ $c['x'] }}" x2="{{ $c['x'] }}" y1="{{ $c['wick_top'] }}" y2="{{ $c['wick_bottom'] }}" stroke-width="1" class="{{ $c['up'] ? 'stroke-teal-600' : 'stroke-rose-600' }}" />
                                <rect x="{{ $c['bx'] }}" y="{{ $c['top'] }}" width="{{ $c['bw'] }}" height="{{ $c['height'] }}" class="{{ $c['up'] ? 'fill-teal-600' : 'fill-rose-600' }}" />
                            @endforeach
                            @foreach ($chart['markers'] as $m)
                                @if ($m['type'] === 'breakout')
                                    <path d="{{ $m['direction'] === 'up' ? 'M'.($m['x'] - 6).','.($m['y'] + 5).' L'.$m['x'].','.($m['y'] - 5).' L'.($m['x'] + 6).','.($m['y'] + 5).' Z' : 'M'.($m['x'] - 6).','.($m['y'] - 5).' L'.$m['x'].','.($m['y'] + 5).' L'.($m['x'] + 6).','.($m['y'] - 5).' Z' }}" class="fill-brand-600 dark:fill-brand-400"><title>Breakout {{ $m['direction'] }}</title></path>
                                @elseif ($m['type'] === 'retest')
                                    <circle cx="{{ $m['x'] }}" cy="{{ $m['y'] }}" r="5" class="fill-amber-500"><title>Retest held</title></circle>
                                @else
                                    <path d="M{{ $m['x'] - 5 }},{{ $m['y'] - 5 }} L{{ $m['x'] + 5 }},{{ $m['y'] + 5 }} M{{ $m['x'] + 5 }},{{ $m['y'] - 5 }} L{{ $m['x'] - 5 }},{{ $m['y'] + 5 }}" stroke-width="2.5" class="stroke-slate-900 dark:stroke-white"><title>Failed breakout</title></path>
                                @endif
                            @endforeach
                            @foreach ($chart['plan'] as $l)
                                @php $cls = ['take_profit' => 'teal', 'entry' => 'brand', 'stop_loss' => 'rose'][$l['key']]; @endphp
                                <line x1="{{ $chart['plot_width'] * 0.55 }}" x2="{{ $chart['plot_width'] }}" y1="{{ $l['y'] }}" y2="{{ $l['y'] }}" stroke-width="2"
                                      class="{{ ['teal' => 'stroke-teal-600', 'brand' => 'stroke-brand-600 dark:stroke-brand-400', 'rose' => 'stroke-rose-600'][$cls] }}" />
                                <text x="{{ $chart['plot_width'] * 0.55 + 4 }}" y="{{ $l['y'] - 4 }}" font-size="12" font-weight="700" class="{{ ['teal' => 'fill-teal-700 dark:fill-teal-300', 'brand' => 'fill-brand-700 dark:fill-brand-300', 'rose' => 'fill-rose-700 dark:fill-rose-300'][$cls] }}">{{ $l['label'] }} {{ $l['price'] }}</text>
                            @endforeach
                            <line x1="0" x2="{{ $chart['plot_width'] }}" y1="{{ $chart['last_y'] }}" y2="{{ $chart['last_y'] }}" stroke-width="0.8" stroke-dasharray="2 3" class="stroke-slate-500" />
                            <rect x="{{ $chart['plot_width'] + 2 }}" y="{{ $chart['last_y'] - 9 }}" width="{{ $chart['width'] - $chart['plot_width'] - 2 }}" height="18" rx="3" class="fill-slate-800 dark:fill-slate-200" />
                            <text x="{{ $chart['plot_width'] + 6 }}" y="{{ $chart['last_y'] + 4 }}" font-size="12" font-weight="600" class="fill-white dark:fill-slate-900">{{ $chart['last_label'] }}</text>
                            @foreach ($chart['times'] as $t)
                                <text x="{{ $t['x'] }}" y="{{ $chart['height'] - 6 }}" text-anchor="middle" font-size="12" class="fill-slate-400">{{ $t['label'] }}</text>
                            @endforeach
                        </svg>
                    </div>
                    <div class="flex flex-wrap gap-x-4 gap-y-1 border-t border-slate-100 px-5 py-3 text-xs text-slate-500 dark:border-white/[0.06] dark:text-slate-400">
                        <span><span class="mr-1 inline-block size-2.5 rounded-sm bg-emerald-500/40"></span>Support zone</span>
                        <span><span class="mr-1 inline-block size-2.5 rounded-sm bg-rose-500/40"></span>Resistance zone</span>
                        <span><span class="text-brand-600 dark:text-brand-400">▲▼</span> Breakout</span>
                        <span><span class="text-amber-500">●</span> Retest held</span>
                        <span><span class="font-bold text-slate-900 dark:text-white">✕</span> Failed breakout</span>
                        <span>Times in {{ $tz }}</span>
                    </div>
                </x-ui.card>

                {{-- Levels --}}
                <x-ui.card title="Support and resistance levels" subtitle="Zones where price turned at least twice. Touches = how many times price turned there." :padding="false">
                    @if ($analysis['levels'] === [])
                        <x-ui.empty-state icon="scale" title="No repeated levels found" description="Try High sensitivity or a longer history." class="py-8" />
                    @else
                        <div class="overflow-x-auto">
                            <table class="min-w-full text-sm" data-levels-table>
                                <thead class="bg-slate-50 text-left text-xs uppercase tracking-wide text-slate-500 dark:bg-white/[0.03] dark:text-slate-400">
                                    <tr>
                                        <th class="px-4 py-2.5 font-medium">Level</th>
                                        <th class="px-4 py-2.5 font-medium">Zone</th>
                                        <th class="px-4 py-2.5 text-right font-medium">Touches</th>
                                        <th class="px-4 py-2.5 text-right font-medium">Breakouts</th>
                                        <th class="px-4 py-2.5 text-right font-medium">Retests held</th>
                                        <th class="px-4 py-2.5 text-right font-medium">Failed</th>
                                        <th class="px-4 py-2.5 font-medium">Last touch</th>
                                        <th class="px-4 py-2.5 font-medium">Use in planner</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-slate-100 dark:divide-white/[0.06]">
                                    @foreach ($analysis['levels'] as $level)
                                        @php
                                            $buy = $direction === 'buy';
                                            $slPrice = $buy ? $level['zone_low'] - 0.25 * $atr : $level['zone_high'] + 0.25 * $atr;
                                            $tpPrice = $buy ? $level['zone_low'] : $level['zone_high'];
                                        @endphp
                                        <tr class="text-slate-700 dark:text-slate-200">
                                            <td class="whitespace-nowrap px-4 py-2.5">
                                                <x-ui.badge :color="$level['role'] === 'support' ? 'profit' : 'loss'">{{ ucfirst($level['role']) }}</x-ui.badge>
                                                <span class="ml-1 font-semibold tabular-nums">{{ $p($level['price']) }}</span>
                                                @if ($level['inside'])<x-ui.badge color="amber">Price here</x-ui.badge>@endif
                                            </td>
                                            <td class="whitespace-nowrap px-4 py-2.5 tabular-nums text-slate-500 dark:text-slate-400">{{ $p($level['zone_low']) }} – {{ $p($level['zone_high']) }}</td>
                                            <td class="px-4 py-2.5 text-right tabular-nums">{{ $level['touches'] }}</td>
                                            <td class="px-4 py-2.5 text-right tabular-nums">{{ $level['breakouts'] }}</td>
                                            <td class="px-4 py-2.5 text-right tabular-nums">{{ $level['retests'] }}</td>
                                            <td class="px-4 py-2.5 text-right tabular-nums">{{ $level['failed_breakouts'] }}</td>
                                            <td class="whitespace-nowrap px-4 py-2.5 text-slate-500 dark:text-slate-400">{{ $fmtTime($level['last_touch']) }}</td>
                                            <td class="whitespace-nowrap px-4 py-2.5">
                                                <div class="flex gap-1">
                                                    <x-ui.button size="sm" variant="secondary" wire:click="setPlanPrice('entry', '{{ $p($level['price']) }}')" title="Entry at the level">Entry</x-ui.button>
                                                    <x-ui.button size="sm" variant="secondary" wire:click="setPlanPrice('stopLoss', '{{ $p($slPrice) }}')" title="Stop loss beyond the zone ({{ $p($slPrice) }})">SL</x-ui.button>
                                                    <x-ui.button size="sm" variant="secondary" wire:click="setPlanPrice('takeProfit', '{{ $p($tpPrice) }}')" title="Take profit before the zone ({{ $p($tpPrice) }})">TP</x-ui.button>
                                                </div>
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                        <p class="border-t border-slate-100 px-5 py-3 text-xs text-slate-500 dark:border-white/[0.06] dark:text-slate-400">SL buttons place the stop a quarter ATR beyond the zone for a {{ $direction }}; TP buttons place the target just before the zone.</p>
                    @endif
                </x-ui.card>

                {{-- Events --}}
                <x-ui.card title="Breakouts and retests" subtitle="Most recent first, judged on candle closes.">
                    @if ($analysis['events'] === [])
                        <p class="text-sm text-slate-500 dark:text-slate-400">No breakouts through the levels above in this data.</p>
                    @else
                        <ol class="space-y-2 text-sm" data-events>
                            @foreach ($analysis['events'] as $e)
                                <li class="flex flex-wrap items-center gap-2">
                                    <x-ui.badge :color="$e['type'] === 'failed_breakout' ? 'slate' : ($e['type'] === 'retest' ? 'amber' : 'brand')">{{ $eventLabels[$e['type']] }}</x-ui.badge>
                                    <span class="text-slate-700 dark:text-slate-200">{{ $e['direction'] === 'up' ? 'Upward' : 'Downward' }} at {{ $p($e['level']) }}, close {{ $p($e['close']) }}</span>
                                    <span class="text-xs text-slate-500 dark:text-slate-400">{{ $fmtTime($e['time']) }}</span>
                                </li>
                            @endforeach
                        </ol>
                    @endif
                    <details class="mt-4 text-xs text-slate-500 dark:text-slate-400">
                        <summary class="cursor-pointer font-medium text-slate-600 dark:text-slate-300">How these are detected</summary>
                        <ul class="mt-2 list-disc space-y-1 pl-5">
                            <li><strong>Breakout:</strong> a candle closes beyond the zone after the last close outside it was on the other side.</li>
                            <li><strong>Retest held:</strong> within 20 candles, price moves away, comes back into the zone and closes on the breakout side again (old resistance acts as support, or the reverse).</li>
                            <li><strong>Failed breakout:</strong> within 20 candles, price closes back on the original side (a fakeout).</li>
                        </ul>
                    </details>
                </x-ui.card>
            </div>

            <div class="min-w-0 space-y-6">
                {{-- Trend --}}
                @php $trend = $analysis['trend']; @endphp
                <x-ui.card title="Trend" data-trend="{{ $trend['direction'] }}">
                    <p class="text-lg font-semibold {{ $trend['direction'] === 'up' ? 'text-emerald-600 dark:text-emerald-400' : ($trend['direction'] === 'down' ? 'text-rose-600 dark:text-rose-400' : 'text-slate-700 dark:text-slate-200') }}">
                        {{ ['up' => 'Uptrend', 'down' => 'Downtrend', 'range' => 'Range / mixed', 'unknown' => 'Unknown'][$trend['direction']] }}
                    </p>
                    <ul class="mt-2 space-y-1 text-sm text-slate-600 dark:text-slate-300">
                        @foreach ($trend['reasons'] as $r)
                            <li class="flex gap-2"><span class="{{ $r['vote'] > 0 ? 'text-emerald-600' : ($r['vote'] < 0 ? 'text-rose-600' : 'text-slate-400') }}">{{ $r['vote'] > 0 ? '▲' : ($r['vote'] < 0 ? '▼' : '•') }}</span>{{ $r['text'] }}</li>
                        @endforeach
                    </ul>
                </x-ui.card>

                {{-- Setup ideas --}}
                <x-ui.card title="Trade ideas to review" subtitle="Rule-based. Count the checks, read the reasons, then decide.">
                    @if ($analysis['setups'] === [])
                        <p class="text-sm text-slate-600 dark:text-slate-300" data-no-setups>No idea matches the rules right now: price is not at a level and no recent breakout was retested. Waiting is also a decision.</p>
                    @else
                        <div class="space-y-4" data-setups>
                            @foreach ($analysis['setups'] as $i => $s)
                                <div class="rounded-xl border border-slate-200 p-4 dark:border-white/10" data-setup="{{ $s['type'] }}">
                                    <div class="flex flex-wrap items-center justify-between gap-2">
                                        <div class="flex items-center gap-2">
                                            <x-ui.badge :color="$s['direction'] === 'buy' ? 'profit' : 'loss'">{{ strtoupper($s['direction']) }}</x-ui.badge>
                                            <span class="text-sm font-semibold text-slate-900 dark:text-white">{{ $setupLabels[$s['type']] }}</span>
                                        </div>
                                        <span class="text-xs font-medium text-slate-500 dark:text-slate-400">{{ $s['checks_passed'] }} of {{ $s['checks_total'] }} checks</span>
                                    </div>
                                    <dl class="mt-3 grid grid-cols-3 gap-2 text-xs">
                                        <div><dt class="text-slate-500 dark:text-slate-400">{{ $s['entry_type'] === 'limit' ? 'Entry (on pullback)' : 'Entry' }}</dt><dd class="font-semibold tabular-nums text-slate-900 dark:text-white">{{ $p($s['entry']) }}</dd></div>
                                        <div><dt class="text-slate-500 dark:text-slate-400">Stop loss</dt><dd class="font-semibold tabular-nums text-rose-600 dark:text-rose-400">{{ $p($s['stop_loss']) }}</dd></div>
                                        <div><dt class="text-slate-500 dark:text-slate-400">Target</dt><dd class="font-semibold tabular-nums text-teal-700 dark:text-teal-300">{{ $p($s['targets'][0]['price']) }}</dd></div>
                                    </dl>
                                    <p class="mt-2 text-xs text-slate-500 dark:text-slate-400">
                                        Reward:risk 1:{{ number_format($s['risk_reward'], 2) }} ·
                                        @if ($s['targets'][0]['basis'] === 'level') target is the next level ({{ $s['targets'][0]['touches'] }} touches)
                                        @elseif ($s['targets'][0]['basis'] === 'recent_extreme') no level beyond: target is the recent {{ $s['direction'] === 'buy' ? 'high' : 'low' }}
                                        @else no level beyond: target set at 2× the risk
                                        @endif
                                        @if (count($s['targets']) > 1) · next target {{ $p($s['targets'][1]['price']) }} @endif
                                    </p>
                                    <ul class="mt-3 space-y-1 text-xs">
                                        @foreach ($s['checks'] as $check)
                                            <li class="flex gap-2 {{ $check['passed'] ? 'text-slate-700 dark:text-slate-200' : 'text-amber-700 dark:text-amber-300' }}">
                                                <span aria-hidden="true">{{ $check['passed'] ? '✓' : '!' }}</span><span><span class="sr-only">{{ $check['passed'] ? 'Passed:' : 'Warning:' }}</span> {{ $check['text'] }}</span>
                                            </li>
                                        @endforeach
                                        @if ($s['failed_breakouts_here'] > 0)
                                            <li class="flex gap-2 text-amber-700 dark:text-amber-300"><span aria-hidden="true">!</span>This level had {{ $s['failed_breakouts_here'] }} failed breakout(s): expect false moves.</li>
                                        @endif
                                    </ul>
                                    <x-ui.button size="sm" variant="secondary" class="mt-3 w-full" wire:click="useSetup({{ $i }})">Plan this idea</x-ui.button>
                                </div>
                            @endforeach
                        </div>
                    @endif
                </x-ui.card>

                {{-- Planner --}}
                <x-ui.card title="TP / SL and lot size planner" subtitle="Lot size from your risk. Calculation only." data-planner>
                    <div class="space-y-4">
                        <div class="grid grid-cols-2 gap-2" role="group" aria-label="Direction">
                            @foreach (['buy' => 'Buy', 'sell' => 'Sell'] as $value => $label)
                                <button type="button" wire:click="$set('direction', '{{ $value }}')"
                                        @class([
                                            'rounded-xl border px-3 py-2 text-sm font-semibold',
                                            'border-emerald-500 bg-emerald-50 text-emerald-700 dark:bg-emerald-500/10 dark:text-emerald-300' => $direction === $value && $value === 'buy',
                                            'border-rose-500 bg-rose-50 text-rose-700 dark:bg-rose-500/10 dark:text-rose-300' => $direction === $value && $value === 'sell',
                                            'border-slate-200 text-slate-600 dark:border-white/10 dark:text-slate-300' => $direction !== $value,
                                        ]) aria-pressed="{{ $direction === $value ? 'true' : 'false' }}">{{ $label }}</button>
                            @endforeach
                        </div>
                        <div>
                            <x-ui.input label="Entry price" name="entry" inputmode="decimal" live />
                            <button type="button" wire:click="useLastPrice" class="mt-1 text-xs font-medium text-brand-600 hover:underline dark:text-brand-300">Use last close ({{ $p($analysis['last_close']) }})</button>
                        </div>
                        <div class="grid grid-cols-2 gap-3">
                            <x-ui.input label="Stop loss" name="stopLoss" inputmode="decimal" live />
                            <x-ui.input label="Take profit" name="takeProfit" inputmode="decimal" live />
                        </div>
                        <div class="grid grid-cols-2 gap-3">
                            <x-ui.select label="Account" name="accountId" live>
                                <option value="">Manual balance</option>
                                @foreach ($accounts as $a)<option value="{{ $a->id }}">{{ $a->name }} ({{ $a->currency }})</option>@endforeach
                            </x-ui.select>
                            <x-ui.input label="Balance ({{ $currency }})" name="balance" inputmode="decimal" live />
                        </div>
                        <x-ui.input label="Risk per trade (%)" name="riskPercent" inputmode="decimal" live hint="From your risk rules; most traders risk 0.5–2%." />

                        @if (! $instrument)
                            <x-ui.alert type="info">Add a contract spec for {{ $symbol }} under <a href="{{ route('instruments.index') }}" wire:navigate class="font-medium underline">Instruments</a> to calculate pips and lot size.</x-ui.alert>
                        @elseif ($sizing)
                            @if (collect($sizing['warnings'])->contains(fn ($w) => str_contains($w, 'conversion rate')))
                                <x-ui.input label="{{ $instrument->quote_currency }}→{{ $currency }} rate" name="conversionRate" inputmode="decimal" live />
                            @endif
                            @foreach ($sizing['warnings'] as $w)
                                <x-ui.alert type="warning">{{ $w }}</x-ui.alert>
                            @endforeach
                            @if ($sizing['ok'])
                                <dl class="grid grid-cols-2 gap-3 rounded-xl bg-slate-50 p-4 text-sm dark:bg-white/[0.03]" data-sizing>
                                    <div><dt class="text-xs text-slate-500 dark:text-slate-400">Lot size</dt><dd class="text-lg font-semibold tabular-nums text-slate-900 dark:text-white" data-lots>{{ $sizing['lots'] ?? '—' }}</dd></div>
                                    <div><dt class="text-xs text-slate-500 dark:text-slate-400">Risk at this lot</dt><dd class="text-lg font-semibold tabular-nums text-rose-600 dark:text-rose-400">{{ $sizing['actual_risk'] !== null ? $sizing['actual_risk'].' '.$currency : '—' }}</dd></div>
                                    <div><dt class="text-xs text-slate-500 dark:text-slate-400">Planned risk</dt><dd class="tabular-nums text-slate-700 dark:text-slate-200">{{ $sizing['risk_money'] }} {{ $currency }}</dd></div>
                                    <div><dt class="text-xs text-slate-500 dark:text-slate-400">Reward at TP</dt><dd class="tabular-nums text-teal-700 dark:text-teal-300">{{ $sizing['reward'] !== null ? $sizing['reward'].' '.$currency : '—' }}</dd></div>
                                    <div><dt class="text-xs text-slate-500 dark:text-slate-400">SL distance</dt><dd class="tabular-nums text-slate-700 dark:text-slate-200">{{ $sizing['stop_pips'] }} pips</dd></div>
                                    <div><dt class="text-xs text-slate-500 dark:text-slate-400">TP distance</dt><dd class="tabular-nums text-slate-700 dark:text-slate-200">{{ $sizing['target_pips'] !== null ? $sizing['target_pips'].' pips' : '—' }}</dd></div>
                                    <div class="col-span-2"><dt class="text-xs text-slate-500 dark:text-slate-400">Reward:risk</dt>
                                        <dd class="tabular-nums {{ $sizing['risk_reward'] !== null && (float) $sizing['risk_reward'] < $minRr ? 'text-amber-700 dark:text-amber-300' : 'text-slate-700 dark:text-slate-200' }}">
                                            {{ $sizing['risk_reward'] !== null ? '1:'.$sizing['risk_reward'] : 'Set a take profit' }}
                                            @if ($sizing['risk_reward'] !== null) <span class="text-xs">(your minimum 1:{{ number_format($minRr, 2) }})</span>@endif
                                        </dd>
                                    </div>
                                </dl>
                            @endif
                        @else
                            <p class="text-xs text-slate-500 dark:text-slate-400">Enter an entry and stop loss (or click a level / idea) to size the position.</p>
                        @endif

                        <div class="flex flex-wrap items-center gap-2">
                            <x-ui.button size="sm" variant="ghost" wire:click="resetPlan">Clear</x-ui.button>
                            @if ($journalUrl)
                                <x-ui.button size="sm" variant="secondary" :href="$journalUrl" icon="book-open">Record in journal</x-ui.button>
                            @endif
                        </div>
                        <p class="text-xs text-slate-500 dark:text-slate-400">TradePilot never places or changes orders. If you decide to trade, place it yourself in MetaTrader 5, then record it in the journal.</p>
                    </div>
                </x-ui.card>
            </div>
        </div>
    @endif

    {{-- Data sources --}}
    <div class="grid grid-cols-1 gap-6 lg:grid-cols-2">
        <x-ui.card title="Price data from MT5" subtitle="Your bridge or EA sends closed candles for these symbols about every 5 minutes." data-watchlist>
            @if ($mt5Accounts->isEmpty())
                <p class="text-sm text-slate-600 dark:text-slate-300">Connect an MT5 account with the read-only bridge first (<a href="{{ route('accounts.index') }}" wire:navigate class="font-medium text-brand-600 hover:underline dark:text-brand-300">Trading accounts</a>), or upload a CSV.</p>
            @else
                <form wire:submit="saveWatchlist" class="space-y-4">
                    <x-ui.select label="MT5 account" name="watchAccountId" live>
                        @foreach ($mt5Accounts as $a)<option value="{{ $a->id }}">{{ $a->name }} · {{ $a->account_number }}</option>@endforeach
                    </x-ui.select>
                    <x-ui.input label="Symbols (as named in your MT5)" name="watchSymbols" placeholder="XAUUSDm, EURUSDm" hint="Comma separated, up to {{ config('tradepilot.analysis.max_watchlist_symbols') }}. Use the exact Market Watch names, e.g. XAUUSDm on Exness." />
                    <fieldset>
                        <legend class="text-sm font-medium text-slate-700 dark:text-slate-200">Timeframes</legend>
                        <div class="mt-2 flex flex-wrap gap-3">
                            @foreach ($timeframes as $tf)
                                <label class="flex items-center gap-1.5 text-sm text-slate-600 dark:text-slate-300">
                                    <input type="checkbox" value="{{ $tf->value }}" wire:model="watchTimeframes" class="rounded border-slate-300 text-brand-600 focus:ring-brand-500 dark:border-white/20 dark:bg-white/5">{{ $tf->value }}
                                </label>
                            @endforeach
                        </div>
                    </fieldset>
                    <x-ui.button type="submit" size="sm">Save</x-ui.button>
                    <p class="text-xs text-slate-500 dark:text-slate-400">Needs bridge version 1.1 or the updated EA (download from the account's sync page). Data only flows into TradePilot.</p>
                </form>
            @endif
        </x-ui.card>

        <x-ui.card title="Upload candles (CSV)" subtitle="Works with any broker." data-csv-upload>
            <form wire:submit="importCsv" class="space-y-4">
                <div>
                    <label for="csvFile" class="block text-sm font-medium text-slate-700 dark:text-slate-200">CSV file</label>
                    <input id="csvFile" type="file" wire:model="csvFile" accept=".csv,.txt,.tsv" class="mt-1.5 block w-full text-sm text-slate-600 file:mr-3 file:rounded-lg file:border-0 file:bg-slate-100 file:px-3 file:py-2 file:text-sm file:font-medium dark:text-slate-300 dark:file:bg-white/10 dark:file:text-slate-200">
                    @error('csvFile')<p class="mt-1 text-xs text-rose-600 dark:text-rose-400">{{ $message }}</p>@enderror
                </div>
                <div class="grid grid-cols-1 gap-3 sm:grid-cols-3">
                    <x-ui.input label="Symbol" name="csvSymbol" placeholder="XAUUSD" />
                    <x-ui.select label="Timeframe" name="csvTimeframe">
                        @foreach ($timeframes as $tf)<option value="{{ $tf->value }}">{{ $tf->value }}</option>@endforeach
                    </x-ui.select>
                    <x-ui.input label="Server time − UTC (hours)" name="csvOffsetHours" inputmode="decimal" />
                </div>
                <x-ui.button type="submit" size="sm" icon="arrow-up-tray" wire:loading.attr="disabled" wire:target="csvFile,importCsv">Import candles</x-ui.button>
                <p class="text-xs text-slate-500 dark:text-slate-400">In MT5: View → Symbols → Bars, pick the symbol and timeframe, Request, then Export. Or any CSV with time, open, high, low, close columns. Up to {{ number_format(config('tradepilot.analysis.csv_max_rows')) }} rows; re-uploading the same bars updates them.</p>
            </form>
        </x-ui.card>
    </div>
</div>
