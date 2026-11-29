@php $select = 'mt-1.5 block w-full rounded-xl border-slate-300 text-sm shadow-sm dark:border-white/10 dark:bg-surface-850 dark:text-white'; @endphp
<div class="space-y-6">
    <x-ui.page-header title="Support" description="Questions about billing, MT5 sync, imports or your account? Open a ticket and we will reply here and by email.">
        <x-slot:actions>
            @unless ($showForm)<x-ui.button wire:click="$set('showForm', true)" data-new-ticket>New ticket</x-ui.button>@endunless
        </x-slot:actions>
    </x-ui.page-header>

    @if ($showForm)
        <x-ui.card title="New ticket">
            <form wire:submit="create" class="space-y-4" data-ticket-form>
                <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
                    <div class="sm:col-span-2"><x-ui.input label="Subject" name="subject" maxlength="150" required /></div>
                    <x-ui.select label="Topic" name="category">
                        @foreach (\App\Models\SupportTicket::CATEGORIES as $k => $label)<option value="{{ $k }}">{{ $label }}</option>@endforeach
                    </x-ui.select>
                </div>
                <x-ui.textarea label="Message" name="body" rows="6" hint="Include the trading account, dates or transaction ID if it is about a sync or payment. Never send passwords." />
                <div class="flex justify-end gap-2">
                    <x-ui.button variant="ghost" wire:click="$set('showForm', false)">Cancel</x-ui.button>
                    <x-ui.button type="submit" wire:loading.attr="disabled" wire:target="create">Send</x-ui.button>
                </div>
            </form>
        </x-ui.card>
    @endif

    <x-ui.card title="Your tickets" :padding="false">
        @if ($tickets->isEmpty())
            <div class="p-5"><x-ui.empty-state icon="lifebuoy" title="No tickets yet" description="When you open a ticket, the conversation appears here." /></div>
        @else
            <ul class="divide-y divide-slate-100 dark:divide-white/[0.06]" data-tickets>
                @foreach ($tickets as $t)
                    <li wire:key="t-{{ $t->public_id }}">
                        <a href="{{ route('support.show', $t) }}" wire:navigate class="flex flex-wrap items-center justify-between gap-2 px-5 py-3 hover:bg-slate-50 dark:hover:bg-white/[0.03]">
                            <div class="min-w-0">
                                <p class="truncate text-sm font-medium">{{ $t->subject }}</p>
                                <p class="text-xs text-slate-500 dark:text-slate-400">{{ \App\Models\SupportTicket::CATEGORIES[$t->category] ?? $t->category }} · {{ $t->last_reply_at?->diffForHumans() }}</p>
                            </div>
                            <x-ui.badge :color="$t->badge()">{{ $t->statusLabel() }}</x-ui.badge>
                        </a>
                    </li>
                @endforeach
            </ul>
            <div class="px-5 py-3">{{ $tickets->links() }}</div>
        @endif
    </x-ui.card>
</div>
