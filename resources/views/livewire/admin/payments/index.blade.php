@php $select = 'rounded-xl border-slate-300 text-sm dark:border-white/10 dark:bg-surface-850 dark:text-white'; @endphp

<div class="space-y-6">
    <x-ui.page-header title="Payments" description="Verify each offline payment against your bKash, Nagad or bank statement before approving. Approving activates the plan and creates the invoice." />

    @if (session('status'))
        <x-ui.alert type="success">{{ session('status') }}</x-ui.alert>
    @endif
    @error('request')<x-ui.alert type="danger">{{ $message }}</x-ui.alert>@enderror

    <x-ui.card :padding="false">
        <div class="flex flex-wrap items-center gap-3 p-4">
            <div class="inline-flex flex-wrap rounded-xl bg-slate-100 p-1 text-sm dark:bg-white/5" role="tablist" aria-label="Status">
                @foreach (['pending' => 'Pending', 'approved' => 'Approved', 'rejected' => 'Rejected', 'canceled' => 'Canceled', 'all' => 'All'] as $key => $label)
                    <button type="button" role="tab" wire:click="$set('status', '{{ $key }}')" aria-selected="{{ $status === $key ? 'true' : 'false' }}"
                            @class(['rounded-lg px-3 py-1.5 font-medium', 'bg-white text-slate-900 shadow-sm dark:bg-surface-850 dark:text-white' => $status === $key, 'text-slate-500 dark:text-slate-400' => $status !== $key])>
                        {{ $label }}@if ($key !== 'all' && ($counts[$key] ?? 0)) <span class="tabular text-xs">({{ $counts[$key] }})</span>@endif
                    </button>
                @endforeach
            </div>
            <input type="search" wire:model.live.debounce.400ms="search" placeholder="Transaction ID, name or email" aria-label="Search payments" class="min-w-0 flex-1 {{ $select }}">
        </div>
    </x-ui.card>

    @if ($current)
        <x-ui.card :title="($decision === 'approve' ? 'Approve' : 'Reject').' payment from '.$current->user?->name" data-review-panel>
            <dl class="grid grid-cols-2 gap-3 text-sm sm:grid-cols-4">
                <div><dt class="text-xs text-slate-500 dark:text-slate-400">Amount</dt><dd class="font-semibold"><x-ui.money :amount="$current->amount" :currency="$current->currency" /></dd></div>
                <div><dt class="text-xs text-slate-500 dark:text-slate-400">Method</dt><dd class="font-medium">{{ $current->methodLabel() }}</dd></div>
                <div><dt class="text-xs text-slate-500 dark:text-slate-400">Transaction ID</dt><dd class="break-all font-mono font-medium">{{ $current->reference }}</dd></div>
                <div><dt class="text-xs text-slate-500 dark:text-slate-400">Paid on</dt><dd class="font-medium">{{ $current->paid_on->format('d M Y') }}</dd></div>
            </dl>
            <form wire:submit="submitReview" class="mt-4 space-y-3">
                @if ($decision === 'approve')
                    <label class="flex items-start gap-2 text-sm">
                        <input type="checkbox" wire:model="confirmed" class="mt-0.5 rounded border-slate-300 text-brand-600 focus:ring-brand-500 dark:border-white/20 dark:bg-white/5">
                        <span>I found this transaction in our statement and the full amount was received.</span>
                    </label>
                    @error('confirmed')<p class="text-xs text-rose-600 dark:text-rose-400">{{ $message }}</p>@enderror
                @endif
                <x-ui.textarea :label="$decision === 'approve' ? 'Internal note (optional)' : 'Reason shown to the customer'" name="adminNote" rows="2" />
                <div class="flex flex-wrap justify-end gap-2">
                    <x-ui.button variant="ghost" wire:click="closeReview">Cancel</x-ui.button>
                    <x-ui.button type="submit" :variant="$decision === 'approve' ? 'primary' : 'danger'" wire:loading.attr="disabled" data-confirm-review>
                        {{ $decision === 'approve' ? 'Approve and activate plan' : 'Reject payment' }}
                    </x-ui.button>
                </div>
            </form>
        </x-ui.card>
    @endif

    @if ($requests->isEmpty())
        <x-ui.card><x-ui.empty-state icon="banknotes" title="No payments here" description="Payments customers submit appear in this list." /></x-ui.card>
    @else
        <div class="space-y-3" data-payment-list>
            @foreach ($requests as $r)
                <x-ui.card :padding="false">
                    <div class="grid grid-cols-1 gap-4 p-4 md:grid-cols-12 md:items-center">
                        <div class="min-w-0 md:col-span-4">
                            <p class="truncate font-medium text-slate-900 dark:text-white">{{ $r->user?->name }}</p>
                            <p class="truncate text-xs text-slate-500 dark:text-slate-400">{{ $r->user?->email }}</p>
                            <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">{{ ucfirst($r->plan->value) }} · {{ $r->billing_cycle->label() }} · submitted {{ $r->created_at->timezone($tz)->format('d M Y H:i') }}</p>
                        </div>
                        <div class="text-sm md:col-span-4">
                            <p><span class="text-slate-500 dark:text-slate-400">{{ $r->methodLabel() }}</span> · <span class="break-all font-mono font-medium">{{ $r->reference }}</span></p>
                            <p class="text-xs text-slate-500 dark:text-slate-400">Paid {{ $r->paid_on->format('d M Y') }}@if ($r->sender) · from {{ $r->sender }}@endif</p>
                            @if ($r->note)<p class="mt-1 text-xs italic text-slate-500 dark:text-slate-400">“{{ $r->note }}”</p>@endif
                            @if ($r->proof_path)<a href="{{ route('payments.proof', $r->public_id) }}" target="_blank" rel="noopener" class="mt-1 inline-block text-xs font-medium text-brand-600 dark:text-brand-300">View receipt</a>@endif
                        </div>
                        <div class="md:col-span-2 md:text-right">
                            <p class="text-base font-semibold"><x-ui.money :amount="$r->amount" :currency="$r->currency" /></p>
                            <x-ui.badge :color="$r->status->badge()">{{ ucfirst($r->status->value) }}</x-ui.badge>
                        </div>
                        <div class="flex flex-wrap gap-2 md:col-span-2 md:justify-end">
                            @if ($r->isPending())
                                <x-ui.button size="sm" wire:click="review('{{ $r->public_id }}', 'approve')" data-approve="{{ $r->public_id }}">Approve</x-ui.button>
                                <x-ui.button size="sm" variant="secondary" wire:click="review('{{ $r->public_id }}', 'reject')">Reject</x-ui.button>
                            @else
                                <div class="text-xs text-slate-500 dark:text-slate-400 md:text-right">
                                    @if ($r->reviewer){{ $r->reviewer->name }} · {{ $r->reviewed_at?->timezone($tz)->format('d M Y') }}@endif
                                    @if ($r->invoice)<br><a class="font-medium text-brand-600 dark:text-brand-300" href="{{ route('billing.invoice', $r->invoice->public_id) }}" target="_blank" rel="noopener">{{ $r->invoice->number }}</a>@endif
                                    @if ($r->admin_note)<br><span class="italic">{{ $r->admin_note }}</span>@endif
                                </div>
                            @endif
                        </div>
                    </div>
                </x-ui.card>
            @endforeach
        </div>
        {{ $requests->links() }}
    @endif
</div>
