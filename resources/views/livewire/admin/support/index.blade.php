@php $select = 'rounded-xl border-slate-300 text-sm dark:border-white/10 dark:bg-surface-850 dark:text-white'; @endphp
<div class="space-y-6">
    <x-ui.page-header title="Support tickets" description="Customer questions. High priority (billing) first, then the longest waiting." />
    <x-ui.card :padding="false">
        <div class="flex flex-wrap items-center gap-3 p-4">
            <div class="inline-flex flex-wrap rounded-xl bg-slate-100 p-1 text-sm dark:bg-white/5" role="tablist" aria-label="Status">
                @foreach (['open' => 'Waiting for us', 'answered' => 'Answered', 'closed' => 'Closed', 'all' => 'All'] as $k => $label)
                    <button type="button" role="tab" wire:click="$set('status', '{{ $k }}')" aria-selected="{{ $status === $k ? 'true' : 'false' }}" @class(['rounded-lg px-3 py-1.5 font-medium', 'bg-white shadow-sm dark:bg-surface-850 dark:text-white' => $status === $k, 'text-slate-500 dark:text-slate-400' => $status !== $k])>{{ $label }}@if ($k !== 'all' && ($counts[$k] ?? 0)) ({{ $counts[$k] }})@endif</button>
                @endforeach
            </div>
            <input type="search" wire:model.live.debounce.400ms="search" placeholder="Subject, name or email" aria-label="Search tickets" class="min-w-0 flex-1 {{ $select }}">
        </div>
        @if ($tickets->isEmpty())
            <p class="px-5 pb-5 text-sm text-slate-500 dark:text-slate-400">No tickets.</p>
        @else
            <ul class="divide-y divide-slate-100 border-t border-slate-100 dark:divide-white/[0.06] dark:border-white/[0.06]" data-admin-tickets>
                @foreach ($tickets as $t)
                    <li wire:key="at-{{ $t->id }}">
                        <a href="{{ route('admin.support.show', $t) }}" wire:navigate class="flex flex-wrap items-center justify-between gap-2 px-5 py-3 hover:bg-slate-50 dark:hover:bg-white/[0.03]">
                            <div class="min-w-0">
                                <p class="truncate text-sm font-medium">{{ $t->subject }}</p>
                                <p class="text-xs text-slate-500 dark:text-slate-400">{{ $t->user?->name }} · {{ $t->user?->email }} · {{ \App\Models\SupportTicket::CATEGORIES[$t->category] ?? $t->category }} · {{ $t->last_reply_at?->diffForHumans() }}</p>
                            </div>
                            <div class="flex gap-2">@if ($t->priority === 'high')<x-ui.badge color="loss">High</x-ui.badge>@endif<x-ui.badge :color="$t->badge()">{{ $t->statusLabel() }}</x-ui.badge></div>
                        </a>
                    </li>
                @endforeach
            </ul>
            <div class="px-5 py-3">{{ $tickets->links() }}</div>
        @endif
    </x-ui.card>
</div>
