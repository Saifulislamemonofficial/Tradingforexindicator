@php
    use App\Support\Money;
    $m = $report['metrics'];
    $g = $report['groups'];
    $money = ['tp' => ['format' => 'money', 'currency' => $cur]];
    $bars = fn (array $rows) => [[
        'label' => 'Net P&L', 'data' => array_column($rows, 'net_profit'), 'polarity' => true,
        'tpMeta' => ['trades' => array_column($rows, 'total'), 'winRate' => array_column($rows, 'win_rate')],
    ]];
    $height = fn (array $rows) => count($rows) > 6 ? 'h-80' : 'h-56';
    $hasJournal = $m['journaled'] > 0;
@endphp

<div class="space-y-6">
    <x-ui.page-header title="Psychology" description="How your emotions, confidence, discipline and mistakes show up in your results.">
        <x-slot:actions>
            <x-ui.button variant="secondary" :href="route('strategies.index')" wire:navigate icon="light-bulb">Strategies</x-ui.button>
            <x-ui.button :href="route('journal.index')" wire:navigate icon="book-open">Journal</x-ui.button>
        </x-slot:actions>
    </x-ui.page-header>

    @include('livewire.partials.period-filters')

    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-4" data-kpis>
        <x-ui.stat-card label="Journaled trades" icon="book-open"
                        :value="$m['total'] ? $m['journaled'].' / '.$m['total'] : null"
                        :hint="$m['coverage'] !== null ? $m['coverage'].'% of closed trades have psychology notes' : null"
                        empty="No closed trades in this selection" />
        <x-ui.stat-card label="Plan adherence" icon="check-circle"
                        :value="$m['plan_adherence'] !== null ? $m['plan_adherence'].'%' : null"
                        :hint="$m['plan_answered'] ? 'Answered on '.$m['plan_answered'].' '.str('trade')->plural($m['plan_answered']) : null"
                        empty="Answer “Followed the plan?” on your trades" />
        <x-ui.stat-card label="Trades with mistakes" icon="exclamation-triangle"
                        :value="$m['mistake_net'] !== null ? Money::format($m['mistake_net'], $cur, signed: true) : null"
                        :hint="$m['mistake_trades'] ? 'Net P&L of '.$m['mistake_trades'].' '.str('trade')->plural($m['mistake_trades']).($m['top_mistake'] ? ' · most often: '.$m['top_mistake']['label'] : '') : null"
                        empty="No mistakes tagged" />
        <x-ui.stat-card label="Confidence: wins vs losses" icon="scale"
                        :value="$m['avg_confidence_win'] !== null || $m['avg_confidence_loss'] !== null ? ($m['avg_confidence_win'] ?? '—').' vs '.($m['avg_confidence_loss'] ?? '—') : null"
                        hint="Average confidence (1–10) on winning vs losing trades"
                        empty="Record a confidence score on your trades" />
    </div>

    @if (! $hasJournal)
        <x-ui.card>
            <x-ui.empty-state icon="book-open" title="No psychology data in this selection"
                              description="Open a trade and choose “Review & psychology” to record your emotions, confidence, plan adherence and mistakes. Statistics appear here as soon as trades are journaled." />
        </x-ui.card>
    @else
        <div class="grid grid-cols-1 gap-6 xl:grid-cols-3">
            <x-ui.card title="Emotion before entry" subtitle="Net result by how you felt when you entered" class="xl:col-span-2">
                @if ($g['emotion'])
                    <x-ui.chart type="bar" :height="$height($g['emotion'])" aria-label="Net profit by emotion before entry" :labels="array_column($g['emotion'], 'label')" :datasets="$bars($g['emotion'])" :options="$money + ['indexAxis' => 'y']" />
                @else
                    <x-ui.chart :empty="true" height="h-56" empty-title="No emotions recorded" />
                @endif
            </x-ui.card>
            <x-ui.card title="Followed the plan?" subtitle="Rule-following trades vs rule-breaking trades">
                @if ($g['plan'])
                    <x-ui.chart type="bar" height="h-56" aria-label="Net profit by plan adherence" :labels="array_column($g['plan'], 'label')" :datasets="$bars($g['plan'])" :options="$money" />
                @else
                    <x-ui.chart :empty="true" height="h-56" empty-title="Not answered yet" />
                @endif
            </x-ui.card>
        </div>

        <div class="grid grid-cols-1 gap-6 lg:grid-cols-2">
            <x-ui.card title="Confidence" subtitle="Net result by confidence score">
                @if ($g['confidence'])
                    <x-ui.chart type="bar" height="h-56" aria-label="Net profit by confidence" :labels="array_column($g['confidence'], 'label')" :datasets="$bars($g['confidence'])" :options="$money" />
                @else
                    <x-ui.chart :empty="true" height="h-56" empty-title="No confidence scores" />
                @endif
            </x-ui.card>
            <x-ui.card title="Mistakes vs clean trades" subtitle="Journaled trades with and without a mistake tag">
                <x-ui.chart type="bar" height="h-56" aria-label="Net profit with and without mistakes" :labels="array_column($g['mistake_free'], 'label')" :datasets="$bars($g['mistake_free'])" :options="$money" />
            </x-ui.card>
        </div>

        <div class="grid grid-cols-1 gap-6 lg:grid-cols-2">
            @foreach ([
                ['title' => 'Mistakes', 'subtitle' => 'Costliest first. A trade with two mistakes counts in both.', 'rows' => $g['mistake'], 'empty' => 'No mistakes tagged. Nice, or not journaled yet.', 'key' => 'mistakes'],
                ['title' => 'Emotion after exit', 'subtitle' => 'How you felt once the trade was closed', 'rows' => $g['emotion_after'], 'empty' => 'No post-trade emotions recorded.', 'key' => 'emotion-after'],
                ['title' => 'Emotion before entry', 'subtitle' => 'Full breakdown', 'rows' => $g['emotion'], 'empty' => 'No emotions recorded.', 'key' => 'emotion'],
                ['title' => 'Execution rating', 'subtitle' => 'Your own 1–5 star rating', 'rows' => $g['rating'], 'empty' => 'No trades rated.', 'key' => 'rating'],
            ] as $table)
                <x-ui.card :title="$table['title']" :subtitle="$table['subtitle']" :padding="false">
                    @if ($table['rows'])
                        <table class="w-full text-sm" data-psychology-table="{{ $table['key'] }}">
                            <thead class="text-left text-xs uppercase tracking-wide text-slate-500 dark:text-slate-400">
                                <tr class="border-b border-slate-100 dark:border-white/[0.06]">
                                    <th class="px-4 py-2.5 font-medium">{{ $table['key'] === 'rating' ? 'Rating' : ($table['key'] === 'mistakes' ? 'Mistake' : 'Emotion') }}</th>
                                    <th class="px-2 py-2.5 text-right font-medium">Trades</th>
                                    <th class="px-2 py-2.5 text-right font-medium">Win rate</th>
                                    <th class="hidden px-2 py-2.5 text-right font-medium sm:table-cell">Avg R</th>
                                    <th class="px-4 py-2.5 text-right font-medium">Net P&amp;L</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100 tabular dark:divide-white/[0.06]">
                                @foreach ($table['rows'] as $row)
                                    <tr>
                                        <th scope="row" class="px-4 py-2.5 text-left font-medium text-slate-800 dark:text-slate-100">{{ $row['label'] }}</th>
                                        <td class="px-2 py-2.5 text-right">{{ $row['total'] }}</td>
                                        <td class="px-2 py-2.5 text-right">{{ $row['win_rate'] !== null ? $row['win_rate'].'%' : '—' }}</td>
                                        <td class="hidden px-2 py-2.5 text-right sm:table-cell">{{ $row['average_r'] !== null ? $row['average_r'].'R' : '—' }}</td>
                                        <td class="px-4 py-2.5 text-right"><x-ui.money :amount="$row['net_profit']" :currency="$cur" signed /></td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    @else
                        <p class="px-5 py-6 text-sm text-slate-500 dark:text-slate-400">{{ $table['empty'] }}</p>
                    @endif
                </x-ui.card>
            @endforeach
        </div>
    @endif

    <div class="grid grid-cols-1 gap-6 lg:grid-cols-2">
        <x-ui.card title="Recent lessons" subtitle="From your latest journaled trades">
            @if ($lessons->isEmpty())
                <p class="text-sm text-slate-500 dark:text-slate-400">No lessons or mistakes written down yet.</p>
            @else
                <ul class="space-y-4" data-lessons>
                    @foreach ($lessons as $trade)
                        <li>
                            <a href="{{ route('journal.show', $trade) }}" wire:navigate class="text-xs font-medium text-slate-500 hover:underline dark:text-slate-400">
                                {{ $trade->symbol }} · {{ $trade->closed_at->timezone(auth()->user()->timezone)->format('d M Y') }} ·
                                <x-ui.money :amount="$trade->net_profit" :currency="$trade->tradingAccount?->currency ?? $cur" signed />
                            </a>
                            @if ($trade->lessons_learned)<p class="mt-1 line-clamp-3 whitespace-pre-line text-sm text-slate-700 dark:text-slate-300"><span class="font-medium">Lesson:</span> {{ $trade->lessons_learned }}</p>@endif
                            @if ($trade->mistakes)<p class="mt-1 line-clamp-2 whitespace-pre-line text-sm text-slate-600 dark:text-slate-400"><span class="font-medium">Mistake:</span> {{ $trade->mistakes }}</p>@endif
                        </li>
                    @endforeach
                </ul>
            @endif
        </x-ui.card>

        <x-ui.card title="Waiting for review" subtitle="Latest closed trades without psychology notes">
            @if ($toReview->isEmpty())
                <p class="text-sm text-slate-500 dark:text-slate-400">Every recent trade is journaled.</p>
            @else
                <ul class="divide-y divide-slate-100 dark:divide-white/[0.06]" data-to-review>
                    @foreach ($toReview as $trade)
                        <li class="flex items-center justify-between gap-3 py-2.5 first:pt-0 last:pb-0">
                            <span class="min-w-0">
                                <span class="block text-sm font-medium text-slate-900 dark:text-white">{{ $trade->symbol }} · {{ ucfirst($trade->direction->value) }} · <x-ui.money :amount="$trade->net_profit" :currency="$trade->tradingAccount?->currency ?? $cur" signed /></span>
                                <span class="block truncate text-xs text-slate-500 dark:text-slate-400">{{ $trade->tradingAccount?->name }} · {{ $trade->closed_at->timezone(auth()->user()->timezone)->format('d M H:i') }}</span>
                            </span>
                            <x-ui.button size="sm" variant="secondary" :href="route('journal.review', $trade)" wire:navigate>Review</x-ui.button>
                        </li>
                    @endforeach
                </ul>
            @endif
        </x-ui.card>
    </div>
</div>
