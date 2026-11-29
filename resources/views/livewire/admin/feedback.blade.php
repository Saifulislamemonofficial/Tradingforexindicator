<div class="space-y-6">
    <x-ui.page-header title="Feedback" description="Feature requests and bug reports from customers, most voted first. Changing the status emails the author." />
    @if (session('status'))<x-ui.alert type="success">{{ session('status') }}</x-ui.alert>@endif

    <div class="flex flex-wrap gap-1">
        <button type="button" wire:click="$set('status', '')" @class(['rounded-lg px-3 py-1.5 text-sm font-medium', 'bg-slate-900 text-white dark:bg-white dark:text-slate-900' => $status === '', 'text-slate-500 hover:bg-slate-100 dark:hover:bg-white/5' => $status !== ''])>All</button>
        @foreach (\App\Models\FeedbackItem::STATUSES as $k => $label)
            <button type="button" wire:click="$set('status', '{{ $k }}')" @class(['rounded-lg px-3 py-1.5 text-sm font-medium', 'bg-slate-900 text-white dark:bg-white dark:text-slate-900' => $status === $k, 'text-slate-500 hover:bg-slate-100 dark:hover:bg-white/5' => $status !== $k])>{{ $label }} ({{ $counts[$k] ?? 0 }})</button>
        @endforeach
    </div>

    <div class="space-y-3" data-admin-feedback>
        @forelse ($items as $item)
            <x-ui.card wire:key="af-{{ $item->id }}">
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <div class="min-w-0 flex-1">
                        <div class="flex flex-wrap items-center gap-2"><span class="rounded-lg bg-slate-100 px-2 py-0.5 text-sm font-semibold tabular-nums dark:bg-white/5">{{ $item->votes_count }} {{ Str::plural('vote', $item->votes_count) }}</span><h3 class="font-medium">{{ $item->title }}</h3><x-ui.badge :color="$item->badge()">{{ $item->statusLabel() }}</x-ui.badge><x-ui.badge>{{ \App\Models\FeedbackItem::TYPES[$item->type] ?? $item->type }}</x-ui.badge></div>
                        <p class="mt-1 whitespace-pre-line break-words text-sm text-slate-600 dark:text-slate-300">{{ $item->body }}</p>
                        <p class="mt-1 text-xs text-slate-500">{{ $item->user?->name }} · {{ $item->user?->email }} · {{ $item->created_at->format('d M Y') }}</p>
                    </div>
                    @if ($editing !== $item->id)<x-ui.button size="sm" variant="secondary" wire:click="edit({{ $item->id }})">Update status</x-ui.button>@endif
                </div>
                @if ($editing === $item->id)
                    <form wire:submit="save" class="mt-4 grid grid-cols-1 gap-3 sm:grid-cols-4">
                        <x-ui.select label="Status" name="newStatus">@foreach (\App\Models\FeedbackItem::STATUSES as $k => $label)<option value="{{ $k }}">{{ $label }}</option>@endforeach</x-ui.select>
                        <div class="sm:col-span-3"><x-ui.input label="Public response (optional)" name="response" /></div>
                        <div class="flex justify-end gap-2 sm:col-span-4"><x-ui.button variant="ghost" wire:click="cancelEdit">Cancel</x-ui.button><x-ui.button type="submit">Save</x-ui.button></div>
                    </form>
                @endif
            </x-ui.card>
        @empty
            <x-ui.card><p class="text-sm text-slate-500">No feedback yet.</p></x-ui.card>
        @endforelse
    </div>
    <div>{{ $items->links() }}</div>
</div>
