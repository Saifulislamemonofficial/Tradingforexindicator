<div class="space-y-6">
    <x-ui.page-header :title="$ticket->subject" description="{{ $customer?->name }} · {{ $customer?->email }} · {{ \App\Models\SupportTicket::CATEGORIES[$ticket->category] ?? $ticket->category }}">
        <x-slot:actions>
            <x-ui.badge :color="$ticket->badge()">{{ $ticket->statusLabel() }}</x-ui.badge>
            @if ($customer)<x-ui.button variant="ghost" size="sm" :href="route('admin.users.show', $customer)" wire:navigate>Customer</x-ui.button>@endif
            <x-ui.button variant="ghost" size="sm" :href="route('admin.support.index')" wire:navigate>All tickets</x-ui.button>
        </x-slot:actions>
    </x-ui.page-header>

    @if (session('status'))<x-ui.alert type="success">{{ session('status') }}</x-ui.alert>@endif

    <x-ui.card>@include('livewire.partials.ticket-thread', ['staffView' => true])</x-ui.card>

    <x-ui.card title="Reply to the customer">
        <form wire:submit="reply" class="space-y-3" data-staff-reply>
            <x-ui.textarea label="Reply" name="body" rows="5" />
            <div class="flex flex-wrap items-center justify-between gap-3">
                <label class="flex items-center gap-2 text-sm">Priority
                    <select wire:model.live="priority" class="rounded-lg border-slate-300 py-1 text-sm dark:border-white/10 dark:bg-surface-850">
                        @foreach (\App\Models\SupportTicket::PRIORITIES as $k => $label)<option value="{{ $k }}">{{ $label }}</option>@endforeach
                    </select>
                </label>
                <div class="flex gap-2">
                    @unless ($ticket->isClosed())<x-ui.button variant="ghost" wire:click="close">Close without reply</x-ui.button>@endunless
                    <x-ui.button variant="secondary" wire:click="reply(true)">Reply and close</x-ui.button>
                    <x-ui.button type="submit">Send reply</x-ui.button>
                </div>
            </div>
        </form>
    </x-ui.card>
</div>
