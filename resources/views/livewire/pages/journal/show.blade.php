@php($tz = auth()->user()->timezone)
@php($cur = $trade->tradingAccount?->currency ?? 'USD')
@php($num = fn ($v) => $v === null ? '—' : (str_contains($v, '.') ? rtrim(rtrim($v, '0'), '.') : $v))
<div class="space-y-6">
    <x-ui.page-header :title="$trade->symbol.' '.ucfirst($trade->direction->value).' '.$num($trade->volume).' lots'"
                      :description="($trade->tradingAccount?->name ?? '').' · '.($trade->tradingAccount?->broker?->name ?? '').' · Ticket '.$trade->broker_ticket">
        <x-slot:actions>
            <x-ui.button variant="secondary" :href="route('journal.index')" wire:navigate>Back</x-ui.button>
            <x-ui.button variant="secondary" :href="route('journal.review', $trade)" wire:navigate>Review &amp; psychology</x-ui.button>
            @if ($trade->source->value === 'manual')
                <x-ui.button variant="secondary" :href="route('journal.edit', $trade)" wire:navigate>Edit</x-ui.button>
            @endif
            <x-ui.button variant="danger" wire:click="delete" wire:confirm="Delete this trade and its screenshots?">Delete</x-ui.button>
        </x-slot:actions>
    </x-ui.page-header>

    @if (session('status'))
        <x-ui.alert type="success">{{ session('status') }}</x-ui.alert>
    @endif

    <div class="grid grid-cols-2 gap-4 lg:grid-cols-4">
        <x-ui.stat-card label="Net P&L" :value="$trade->status->value === 'closed' ? \App\Support\Money::format($trade->net_profit, $cur, 2, true) : null" empty="Trade is still open" icon="scale" />
        <x-ui.stat-card label="R-multiple" :value="$trade->r_multiple !== null ? $trade->r_multiple.'R' : null" empty="Needs a stop loss or risk amount" icon="arrow-trending-up" />
        <x-ui.stat-card label="Initial risk" :value="$trade->risk_amount !== null ? \App\Support\Money::format($trade->risk_amount, $cur) : null" empty="No stop loss" icon="shield-check" />
        <x-ui.stat-card label="Pips / points" :value="$trade->pips" empty="—" icon="chart-bar" />
    </div>

    <div class="grid grid-cols-1 gap-6 lg:grid-cols-3">
        <x-ui.card title="Execution" class="lg:col-span-2">
            <dl class="grid grid-cols-2 gap-x-6 gap-y-4 text-sm sm:grid-cols-3">
                @foreach ([
                    'Status' => ucfirst($trade->status->value),
                    'Asset class' => $trade->asset_class?->label() ?? '—',
                    'Source' => $trade->source->label(),
                    'Entry time' => $trade->opened_at->timezone($tz)->format('d M Y H:i'),
                    'Exit time' => $trade->closed_at?->timezone($tz)->format('d M Y H:i') ?? '—',
                    'Duration' => $trade->closed_at ? $trade->opened_at->diffForHumans($trade->closed_at, true) : '—',
                    'Entry price' => $num($trade->open_price),
                    'Exit price' => $num($trade->close_price),
                    'Volume' => $num($trade->volume).' lots',
                    'Stop loss' => $num($trade->stop_loss),
                    'Take profit' => $num($trade->take_profit),
                    'Strategy' => $trade->strategy?->name ?? '—',
                ] as $label => $value)
                    <div><dt class="text-xs text-slate-500 dark:text-slate-400">{{ $label }}</dt><dd class="tabular mt-0.5 font-medium">{{ $value }}</dd></div>
                @endforeach
            </dl>
        </x-ui.card>

        <x-ui.card title="Result breakdown">
            <dl class="space-y-2 text-sm">
                <div class="flex justify-between"><dt class="text-slate-500 dark:text-slate-400">Gross profit</dt><dd><x-ui.money :amount="$trade->profit" :currency="$cur" signed /></dd></div>
                <div class="flex justify-between"><dt class="text-slate-500 dark:text-slate-400">Commission</dt><dd><x-ui.money :amount="$trade->commission" :currency="$cur" signed /></dd></div>
                <div class="flex justify-between"><dt class="text-slate-500 dark:text-slate-400">Swap</dt><dd><x-ui.money :amount="$trade->swap" :currency="$cur" signed /></dd></div>
                <div class="flex justify-between border-t border-slate-100 pt-2 font-semibold dark:border-white/[0.06]"><dt>Net</dt><dd><x-ui.money :amount="$trade->net_profit" :currency="$cur" signed /></dd></div>
            </dl>
            @if ($trade->rating || $trade->tags)
                <div class="mt-4 flex flex-wrap gap-1.5">
                    @if ($trade->rating)<x-ui.badge color="amber">{{ str_repeat('★', $trade->rating) }}</x-ui.badge>@endif
                    @foreach ($trade->tags ?? [] as $tag)<x-ui.badge>#{{ $tag }}</x-ui.badge>@endforeach
                </div>
            @endif
        </x-ui.card>
    </div>

    <x-ui.card title="Psychology" data-psychology>
        @if ($trade->hasPsychology())
            <dl class="grid grid-cols-2 gap-x-6 gap-y-4 text-sm sm:grid-cols-4">
                <div><dt class="text-xs text-slate-500 dark:text-slate-400">Emotion before entry</dt><dd class="mt-0.5 font-medium">{{ $trade->emotion ? ucfirst($trade->emotion) : '—' }}</dd></div>
                <div><dt class="text-xs text-slate-500 dark:text-slate-400">Emotion after exit</dt><dd class="mt-0.5 font-medium">{{ $trade->emotion_after ? ucfirst($trade->emotion_after) : '—' }}</dd></div>
                <div><dt class="text-xs text-slate-500 dark:text-slate-400">Confidence</dt><dd class="tabular mt-0.5 font-medium">{{ $trade->confidence ? $trade->confidence.' / 10' : '—' }}</dd></div>
                <div><dt class="text-xs text-slate-500 dark:text-slate-400">Followed the plan</dt><dd class="mt-0.5 font-medium">{{ $trade->followed_plan === null ? '—' : ($trade->followed_plan ? 'Yes' : 'No') }}</dd></div>
            </dl>
            @if ($trade->mistakeList())
                <div class="mt-4 flex flex-wrap gap-1.5">
                    @foreach ($trade->mistakeList() as $mistake)<x-ui.badge color="amber">{{ $mistake->label() }}</x-ui.badge>@endforeach
                </div>
            @endif
        @else
            <p class="text-sm text-slate-500 dark:text-slate-400">Not journaled yet. <a href="{{ route('journal.review', $trade) }}" wire:navigate class="font-medium text-brand-600 underline dark:text-brand-300">Add how you felt and what you learned</a>.</p>
        @endif
    </x-ui.card>

    <div class="grid grid-cols-1 gap-6 md:grid-cols-2">
        @foreach (['entry_reason' => 'Entry reason', 'exit_reason' => 'Exit reason', 'mistakes' => 'Mistakes', 'lessons_learned' => 'Lessons learned', 'personal_notes' => 'Personal notes'] as $field => $label)
            @if ($trade->{$field})
                <x-ui.card :title="$label"><p class="whitespace-pre-line text-sm text-slate-700 dark:text-slate-300">{{ $trade->{$field} }}</p></x-ui.card>
            @endif
        @endforeach
    </div>

    <x-ui.card title="Screenshots" :subtitle="$screenshots->count().' of '.($screenshotLimit ?? '∞').' on your plan · PNG, JPG or WebP up to 5 MB · stored privately'" data-trade-screenshots>
        @if ($screenshots->isNotEmpty())
            <div class="mb-5 grid grid-cols-1 gap-4 sm:grid-cols-2">
                @foreach ($screenshots as $shot)
                    <figure wire:key="trade-shot-{{ $shot->public_id }}" class="overflow-hidden rounded-xl border border-slate-200 dark:border-white/10">
                        <a href="{{ route('screenshots.show', $shot) }}" target="_blank" rel="noopener" class="block bg-slate-100 dark:bg-white/5">
                            <img src="{{ route('screenshots.show', $shot) }}" alt="{{ $shot->caption ?? 'Trade screenshot' }}" class="w-full" loading="lazy">
                        </a>
                        <figcaption class="flex items-center gap-2 p-2">
                            <x-ui.badge>{{ $shot->type->label() }}</x-ui.badge>
                            <input type="text" value="{{ $shot->caption }}" maxlength="255" placeholder="Add a caption" aria-label="Caption"
                                   wire:change="updateCaption('{{ $shot->public_id }}', $event.target.value)"
                                   class="min-w-0 flex-1 rounded-lg border-slate-300 py-1 text-xs dark:border-white/10 dark:bg-white/5 dark:text-white">
                            <button type="button" wire:click="deleteScreenshot('{{ $shot->public_id }}')" wire:confirm="Delete this screenshot?" class="text-xs font-medium text-loss-600 hover:underline dark:text-loss-500">Delete</button>
                        </figcaption>
                    </figure>
                @endforeach
            </div>
        @endif
        <form wire:submit="uploadScreenshots" class="grid grid-cols-1 gap-3 sm:grid-cols-4">
            <div class="sm:col-span-2">
                <label for="uploads" class="block text-sm font-medium text-slate-700 dark:text-slate-200">Add screenshots</label>
                <input id="uploads" type="file" wire:model="uploads" multiple accept="image/png,image/jpeg,image/webp"
                       class="mt-1.5 block w-full text-sm text-slate-600 file:mr-3 file:rounded-lg file:border-0 file:bg-brand-50 file:px-3 file:py-1.5 file:text-sm file:font-medium file:text-brand-700 dark:text-slate-300 dark:file:bg-brand-500/10 dark:file:text-brand-300">
                <div wire:loading wire:target="uploads" class="mt-1 text-xs text-slate-500">Uploading…</div>
                @error('uploads')<p class="mt-1 text-xs text-rose-600 dark:text-rose-400">{{ $message }}</p>@enderror
                @error('uploads.*')<p class="mt-1 text-xs text-rose-600 dark:text-rose-400">{{ $message }}</p>@enderror
                @error('screenshots')<p class="mt-1 text-xs text-rose-600 dark:text-rose-400">{{ $message }}</p>@enderror
            </div>
            <x-ui.select label="Taken" name="uploadType">
                @foreach ($screenshotTypes as $t)<option value="{{ $t->value }}">{{ $t->label() }}</option>@endforeach
            </x-ui.select>
            <x-ui.input label="Caption (optional)" name="uploadCaption" maxlength="255" />
            <div class="sm:col-span-4"><x-ui.button type="submit" variant="secondary" icon="photo" wire:loading.attr="disabled" wire:target="uploads,uploadScreenshots">Upload</x-ui.button></div>
        </form>
    </x-ui.card>
</div>
