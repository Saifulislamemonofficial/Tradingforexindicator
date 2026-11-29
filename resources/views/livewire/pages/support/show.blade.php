<div class="space-y-6">
    <x-ui.page-header :title="$ticket->subject" description="{{ \App\Models\SupportTicket::CATEGORIES[$ticket->category] ?? $ticket->category }} · opened {{ $ticket->created_at->timezone(auth()->user()->timezone)->format('d M Y H:i') }}">
        <x-slot:actions>
            <x-ui.badge :color="$ticket->badge()">{{ $ticket->statusLabel() }}</x-ui.badge>
            <x-ui.button variant="ghost" size="sm" :href="route('support.index')" wire:navigate>All tickets</x-ui.button>
            @unless ($ticket->isClosed())<x-ui.button variant="secondary" size="sm" wire:click="close" wire:confirm="Close this ticket?">Close ticket</x-ui.button>@endunless
        </x-slot:actions>
    </x-ui.page-header>

    <x-ui.card>
        @include('livewire.partials.ticket-thread', ['staffView' => false])
    </x-ui.card>

    <x-ui.card :title="$ticket->isClosed() ? 'Reopen with a reply' : 'Reply'">
        <form wire:submit="reply" class="space-y-3">
            <x-ui.textarea label="Message" name="body" rows="4" />
            <div class="flex justify-end"><x-ui.button type="submit" wire:loading.attr="disabled" wire:target="reply">Send reply</x-ui.button></div>
        </form>
    </x-ui.card>
</div>
