@php $th = 'px-4 py-2 text-left text-xs font-medium text-slate-500 dark:text-slate-400'; $td = 'px-4 py-2 text-sm'; @endphp
<div class="space-y-6">
    <x-ui.page-header title="Referrals" description="Commissions are created automatically when you approve a payment from a referred customer. Approve them after the hold period and record each payout you send." />

    @if (session('status'))<x-ui.alert type="success">{{ session('status') }}</x-ui.alert>@endif
    @error('commission')<x-ui.alert type="danger">{{ $message }}</x-ui.alert>@enderror

    <div class="grid grid-cols-2 gap-4 lg:grid-cols-4">
        <x-ui.stat-card label="Referred sign-ups" :value="$referredUsers" icon="users" />
        <x-ui.stat-card label="On hold" :value="$counts['pending'] ?? 0" icon="clock" />
        <x-ui.stat-card label="Approved, unpaid" :value="$counts['approved'] ?? 0" icon="check-circle" />
        <x-ui.stat-card label="Paid" :value="$counts['paid'] ?? 0" icon="banknotes" />
    </div>

    @if ($payReferrer)
        <x-ui.card title="Record payout" data-payout-panel>
            <form wire:submit="confirmPayout" class="space-y-3">
                <p class="text-sm">Send the approved total to {{ $users[$payReferrer]->name ?? 'the referrer' }} first, then enter the transfer reference here.</p>
                <x-ui.input label="Payout reference (bKash/bank transaction ID)" name="payoutReference" />
                <div class="flex justify-end gap-2"><x-ui.button variant="ghost" wire:click="cancelDialogs">Cancel</x-ui.button><x-ui.button type="submit">Mark as paid</x-ui.button></div>
            </form>
        </x-ui.card>
    @endif
    @if ($voiding)
        <x-ui.card title="Void commission">
            <form wire:submit="confirmVoid" class="space-y-3">
                <x-ui.input label="Reason" name="voidNote" />
                <div class="flex justify-end gap-2"><x-ui.button variant="ghost" wire:click="cancelDialogs">Cancel</x-ui.button><x-ui.button type="submit" variant="danger">Void</x-ui.button></div>
            </form>
        </x-ui.card>
    @endif

    <x-ui.card title="Ready to pay out" :padding="false">
        @if ($payable->isEmpty())
            <p class="p-5 text-sm text-slate-500 dark:text-slate-400">No approved commissions waiting for payout.</p>
        @else
            <table class="min-w-full divide-y divide-slate-100 dark:divide-white/[0.06]" data-payable>
                <thead><tr><th class="{{ $th }}">Referrer</th><th class="{{ $th }} text-right">Commissions</th><th class="{{ $th }} text-right">Total</th><th class="{{ $th }}"></th></tr></thead>
                <tbody class="divide-y divide-slate-100 dark:divide-white/[0.06]">
                    @foreach ($payable as $p)
                        <tr><td class="{{ $td }}">{{ $users[$p->user_id]->name ?? '—' }}<p class="text-xs text-slate-500">{{ $users[$p->user_id]->email ?? '' }}</p></td><td class="{{ $td }} text-right">{{ $p->items }}</td><td class="{{ $td }} text-right font-medium"><x-ui.money :amount="(string) $p->total" :currency="$p->currency" /></td>
                            <td class="{{ $td }} text-right"><x-ui.button size="sm" variant="secondary" wire:click="startPayout({{ $p->user_id }}, '{{ $p->currency }}')">Record payout</x-ui.button></td></tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    </x-ui.card>

    <x-ui.card :padding="false">
        <div class="flex flex-wrap gap-1 p-4">
            @foreach (['pending' => 'On hold', 'approved' => 'Approved', 'paid' => 'Paid', 'void' => 'Void', 'all' => 'All'] as $k => $label)
                <button type="button" wire:click="$set('status', '{{ $k }}')" @class(['rounded-lg px-3 py-1.5 text-sm font-medium', 'bg-slate-900 text-white dark:bg-white dark:text-slate-900' => $status === $k, 'text-slate-500 hover:bg-slate-100 dark:hover:bg-white/5' => $status !== $k])>{{ $label }}</button>
            @endforeach
        </div>
        @if ($rows->isEmpty())
            <p class="px-5 pb-5 text-sm text-slate-500 dark:text-slate-400">No commissions.</p>
        @else
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-slate-100 dark:divide-white/[0.06]" data-commission-list>
                    <thead><tr><th class="{{ $th }}">Created</th><th class="{{ $th }}">Referrer</th><th class="{{ $th }}">Customer</th><th class="{{ $th }} text-right">Invoice</th><th class="{{ $th }} text-right">Commission</th><th class="{{ $th }}">Status</th><th class="{{ $th }}"></th></tr></thead>
                    <tbody class="divide-y divide-slate-100 dark:divide-white/[0.06]">
                        @foreach ($rows as $r)
                            <tr wire:key="rc-{{ $r->id }}">
                                <td class="{{ $td }} whitespace-nowrap">{{ $r->created_at->format('d M Y') }}</td>
                                <td class="{{ $td }}">{{ $r->user?->name }}</td>
                                <td class="{{ $td }}">{{ $r->referredUser?->name }}</td>
                                <td class="{{ $td }} text-right"><x-ui.money :amount="$r->invoice_total" :currency="$r->currency" /></td>
                                <td class="{{ $td }} text-right font-medium"><x-ui.money :amount="$r->amount" :currency="$r->currency" /> <span class="text-xs text-slate-500">({{ rtrim(rtrim((string) $r->rate, '0'), '.') }}%)</span></td>
                                <td class="{{ $td }}"><x-ui.badge :color="$r->badge()">{{ $r->statusLabel() }}</x-ui.badge>@if ($r->status === 'pending')<p class="text-xs text-slate-500">until {{ $r->available_at->format('d M Y') }}</p>@endif @if ($r->payout_reference)<p class="text-xs text-slate-500">{{ $r->payout_reference }}</p>@endif</td>
                                <td class="{{ $td }} whitespace-nowrap text-right">
                                    @if ($r->status === 'pending' && ! $r->available_at->isFuture())<button type="button" wire:click="approve({{ $r->id }})" class="text-xs font-medium text-brand-600 hover:underline dark:text-brand-300">Approve</button>@endif
                                    @if (in_array($r->status, ['pending', 'approved']))<button type="button" wire:click="startVoid({{ $r->id }})" class="ml-2 text-xs font-medium text-loss-600 hover:underline">Void</button>@endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <div class="px-4 py-3">{{ $rows->links() }}</div>
        @endif
    </x-ui.card>
</div>
