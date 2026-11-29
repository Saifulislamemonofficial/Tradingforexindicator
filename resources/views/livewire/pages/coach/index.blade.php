<div class="space-y-6">
    <x-ui.page-header title="AI Coach" description="Weekly and monthly reviews of your own closed trades: recurring mistakes, strategy and session results, overtrading and revenge trading, with concrete steps to improve." />

    @if (session('status'))
        <x-ui.alert type="success">{{ session('status') }}</x-ui.alert>
    @endif

    <div class="grid grid-cols-1 gap-6 lg:grid-cols-3">
        <x-ui.card title="Generate a report" class="lg:col-span-2">
            @if ($currencies === [])
                <x-ui.empty-state icon="wallet" title="No trading account yet" description="Add a trading account and record, sync or import trades. The coach only analyses your real trades." />
            @else
                <form wire:submit="generate" class="grid grid-cols-1 gap-4 sm:grid-cols-3" data-coach-form>
                    <x-ui.select label="Period" name="periodType" live>
                        <option value="weekly">Weekly</option>
                        <option value="monthly">Monthly</option>
                    </x-ui.select>
                    <x-ui.select label="{{ $periodType === 'monthly' ? 'Month' : 'Week' }}" name="periodStart">
                        @foreach ($periodOptions as $value => $label)
                            <option value="{{ $value }}">{{ $label }}</option>
                        @endforeach
                    </x-ui.select>
                    <x-ui.select label="Account currency" name="currency">
                        @foreach ($currencies as $c)<option value="{{ $c }}">{{ $c }}</option>@endforeach
                    </x-ui.select>
                    <div class="flex flex-wrap items-center gap-3 sm:col-span-3">
                        <x-ui.button type="submit" icon="sparkles" wire:loading.attr="disabled" wire:target="generate">
                            <span wire:loading.remove wire:target="generate">Generate report</span>
                            <span wire:loading wire:target="generate">Starting…</span>
                        </x-ui.button>
                        <p class="text-xs text-slate-500 dark:text-slate-400">Generating again for the same period replaces that report.</p>
                    </div>
                </form>
            @endif
        </x-ui.card>

        <x-ui.card title="AI reviews this month" data-ai-allowance>
            <p class="text-2xl font-semibold text-slate-900 dark:text-white">
                @if ($allowance['limit'] === null)
                    {{ $allowance['used'] }} <span class="text-sm font-normal text-slate-500 dark:text-slate-400">used · unlimited</span>
                @else
                    {{ $allowance['used'] }} <span class="text-sm font-normal text-slate-500 dark:text-slate-400">of {{ $allowance['limit'] }} used</span>
                @endif
            </p>
            <div class="mt-3 space-y-2 text-sm text-slate-600 dark:text-slate-300">
                @if (! $aiAvailable)
                    <p>The AI narrative is not enabled on this server. Reports still include every finding computed from your trades.</p>
                @elseif ($allowance['limit'] === 0)
                    <p>Your plan includes reports with findings from your trades. <a href="{{ route('billing.index') }}" wire:navigate class="font-medium text-brand-600 hover:underline dark:text-brand-300">Upgrade</a> to add the AI coach summary.</p>
                @elseif ($allowance['remaining'] === 0)
                    <p>All AI reviews for this month are used. New reports show the findings from your trades only until next month.</p>
                @else
                    <p>Each report with an AI summary uses one review. Failed or discarded AI attempts are not counted.</p>
                @endif
                <p class="text-xs text-slate-500 dark:text-slate-400">The coach reviews past trades to improve your process. It never gives trade signals or promises profits.</p>
            </div>
        </x-ui.card>
    </div>

    <x-ui.card title="Your reports" :padding="false">
        @if ($reports->isEmpty())
            <div class="p-5"><x-ui.empty-state icon="sparkles" title="No reports yet" description="Generate your first weekly or monthly review above." /></div>
        @else
            <ul class="divide-y divide-slate-100 dark:divide-white/[0.06]" data-coach-reports>
                @foreach ($reports as $r)
                    <li wire:key="report-{{ $r->public_id }}">
                        <a href="{{ route('coach.show', $r) }}" wire:navigate class="flex flex-wrap items-center justify-between gap-3 px-5 py-3 hover:bg-slate-50 dark:hover:bg-white/[0.03]">
                            <div class="min-w-0">
                                <p class="text-sm font-medium text-slate-900 dark:text-white">{{ $r->title() }} <span class="text-slate-400">· {{ $r->currency }}</span></p>
                                <p class="truncate text-xs text-slate-500 dark:text-slate-400">{{ $r->insights['headline'] ?? $r->period_type->label().' review' }}</p>
                            </div>
                            <div class="flex items-center gap-2">
                                @if ($r->ai_status === \App\Enums\CoachAiStatus::Used)<x-ui.badge color="brand">AI summary</x-ui.badge>@endif
                                <x-ui.badge :color="match ($r->status) { \App\Enums\CoachReportStatus::Ready => 'profit', \App\Enums\CoachReportStatus::Failed => 'loss', default => 'amber' }">{{ $r->status->label() }}</x-ui.badge>
                            </div>
                        </a>
                    </li>
                @endforeach
            </ul>
            <div class="px-5 py-3">{{ $reports->links() }}</div>
        @endif
    </x-ui.card>
</div>
