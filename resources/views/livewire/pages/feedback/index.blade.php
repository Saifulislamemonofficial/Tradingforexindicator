@php $select = 'rounded-xl border-slate-300 text-sm dark:border-white/10 dark:bg-surface-850 dark:text-white'; @endphp
<div class="space-y-6">
    <x-ui.page-header title="Feedback" description="Suggest features, report problems and vote for what should be built next. Everyone signed in sees this board.">
        <x-slot:actions>
            @unless ($showForm)<x-ui.button wire:click="$set('showForm', true)" data-new-feedback>Share feedback</x-ui.button>@endunless
        </x-slot:actions>
    </x-ui.page-header>

    @if (session('status'))<x-ui.alert type="success">{{ session('status') }}</x-ui.alert>@endif

    @if ($showForm)
        <x-ui.card title="Share feedback">
            <form wire:submit="submit" class="space-y-4" data-feedback-form>
                <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
                    <x-ui.select label="Type" name="type">
                        @foreach (\App\Models\FeedbackItem::TYPES as $k => $label)<option value="{{ $k }}">{{ $label }}</option>@endforeach
                    </x-ui.select>
                    <div class="sm:col-span-2"><x-ui.input label="Title" name="title" maxlength="150" required /></div>
                </div>
                <x-ui.textarea label="Description" name="body" rows="4" hint="What do you want to do, and why? For bugs: what happened and what you expected." />
                <div class="flex justify-end gap-2">
                    <x-ui.button variant="ghost" wire:click="$set('showForm', false)">Cancel</x-ui.button>
                    <x-ui.button type="submit" wire:loading.attr="disabled" wire:target="submit">Post</x-ui.button>
                </div>
            </form>
        </x-ui.card>
    @endif

    <div class="flex flex-wrap items-center gap-3">
        <div class="inline-flex rounded-xl bg-slate-100 p-1 text-sm dark:bg-white/5" role="tablist" aria-label="Sort">
            @foreach (['top' => 'Most votes', 'new' => 'Newest'] as $k => $label)
                <button type="button" role="tab" wire:click="$set('sort', '{{ $k }}')" aria-selected="{{ $sort === $k ? 'true' : 'false' }}" @class(['rounded-lg px-3 py-1.5 font-medium', 'bg-white shadow-sm dark:bg-surface-850 dark:text-white' => $sort === $k, 'text-slate-500 dark:text-slate-400' => $sort !== $k])>{{ $label }}</button>
            @endforeach
        </div>
        <select wire:model.live="status" aria-label="Status" class="{{ $select }}">
            <option value="">Every status</option>
            @foreach (\App\Models\FeedbackItem::STATUSES as $k => $label)<option value="{{ $k }}">{{ $label }}</option>@endforeach
        </select>
    </div>

    @if ($items->isEmpty())
        <x-ui.card><x-ui.empty-state icon="chat-bubble" title="Nothing here yet" description="Be the first to share an idea." /></x-ui.card>
    @else
        <div class="space-y-3" data-feedback-list>
            @foreach ($items as $item)
                @php $mine = isset($voted[$item->id]); @endphp
                <x-ui.card wire:key="fb-{{ $item->public_id }}">
                    <div class="flex gap-4">
                        <button type="button" wire:click="vote('{{ $item->public_id }}')" aria-pressed="{{ $mine ? 'true' : 'false' }}" aria-label="{{ $mine ? 'Remove vote' : 'Vote' }} for {{ $item->title }}"
                                @class(['flex h-14 w-12 shrink-0 flex-col items-center justify-center rounded-xl border text-sm font-semibold',
                                    'border-brand-500 bg-brand-50 text-brand-700 dark:bg-brand-500/10 dark:text-brand-300' => $mine,
                                    'border-slate-200 text-slate-600 hover:bg-slate-50 dark:border-white/10 dark:text-slate-300 dark:hover:bg-white/5' => ! $mine])>
                            <x-ui.icon name="hand-thumb-up" class="size-4" /><span class="tabular-nums" data-votes>{{ $item->votes_count }}</span>
                        </button>
                        <div class="min-w-0 flex-1">
                            <div class="flex flex-wrap items-center gap-2">
                                <h3 class="font-medium">{{ $item->title }}</h3>
                                <x-ui.badge :color="$item->badge()">{{ $item->statusLabel() }}</x-ui.badge>
                                <x-ui.badge>{{ \App\Models\FeedbackItem::TYPES[$item->type] ?? $item->type }}</x-ui.badge>
                            </div>
                            <p class="mt-1 whitespace-pre-line break-words text-sm text-slate-600 dark:text-slate-300">{{ $item->body }}</p>
                            @if ($item->admin_response)
                                <p class="mt-2 rounded-lg bg-brand-50 px-3 py-2 text-sm text-slate-700 dark:bg-brand-500/10 dark:text-slate-200"><span class="font-medium">Team:</span> {{ $item->admin_response }}</p>
                            @endif
                            <p class="mt-2 text-xs text-slate-500 dark:text-slate-400">{{ str($item->user?->name ?? 'A trader')->before(' ') }} · {{ $item->created_at->diffForHumans() }}</p>
                        </div>
                    </div>
                </x-ui.card>
            @endforeach
        </div>
        <div>{{ $items->links() }}</div>
    @endif
</div>
