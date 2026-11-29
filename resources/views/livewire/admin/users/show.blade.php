@php $select = 'mt-1.5 block w-full rounded-xl border-slate-300 text-sm shadow-sm dark:border-white/10 dark:bg-surface-850 dark:text-white'; @endphp

<div class="space-y-6">
    <x-ui.page-header :title="$user->name" :description="$user->email">
        <x-slot:actions>
            <x-ui.button variant="secondary" :href="route('admin.users.index')" wire:navigate>All users</x-ui.button>
        </x-slot:actions>
    </x-ui.page-header>

    @if (session('status'))
        <x-ui.alert type="success">{{ session('status') }}</x-ui.alert>
    @endif
    @if ($user->isSuspended())
        <x-ui.alert type="danger" title="Suspended {{ $user->suspended_at->timezone($tz)->format('d M Y H:i') }}">{{ $user->suspension_reason }}</x-ui.alert>
    @endif

    <div class="grid grid-cols-2 gap-4 lg:grid-cols-4">
        <x-ui.stat-card label="Plan" :value="$current?->plan->label() ?? 'Free'" icon="credit-card" :hint="$current?->isComplimentary() ? 'Complimentary' : ($current?->current_period_end ? 'Until '.$current->current_period_end->timezone($tz)->format('d M Y') : null)" />
        <x-ui.stat-card label="Trading accounts" :value="$accounts" icon="wallet" />
        <x-ui.stat-card label="Trades" :value="number_format($trades)" icon="book-open" />
        <x-ui.stat-card label="Last login" :value="$user->last_login_at?->timezone($tz)->format('d M Y')" icon="clock" empty="Never" :hint="'Joined '.$user->created_at->timezone($tz)->format('d M Y')" />
    </div>

    <div class="grid grid-cols-1 gap-6 lg:grid-cols-2">
        <x-ui.card title="Give a complimentary plan" subtitle="For support, partners or testing. No invoice, not counted as revenue.">
            <form wire:submit="grant" class="grid grid-cols-1 gap-3 sm:grid-cols-2" data-grant-form>
                <div>
                    <label for="grantPlan" class="block text-sm font-medium text-slate-700 dark:text-slate-200">Plan</label>
                    <select id="grantPlan" wire:model="grantPlan" class="{{ $select }}">
                        @foreach ($plans as $p)<option value="{{ $p->slug }}">{{ $p->name }}</option>@endforeach
                    </select>
                </div>
                <x-ui.input label="Until" name="grantUntil" type="date" />
                <div class="sm:col-span-2"><x-ui.input label="Reason" name="grantNote" /></div>
                <div class="sm:col-span-2 flex justify-end"><x-ui.button type="submit">Grant plan</x-ui.button></div>
            </form>
        </x-ui.card>

        <x-ui.card title="Account access">
            @if ($isSelf || $user->is_admin)
                <p class="text-sm text-slate-500 dark:text-slate-400">Administrator accounts cannot be suspended from here.</p>
            @elseif ($user->isSuspended())
                <p class="text-sm text-slate-600 dark:text-slate-300">The user cannot sign in or sync while suspended. Their data is kept.</p>
                <div class="mt-4 flex justify-end"><x-ui.button wire:click="restore" wire:confirm="Restore access for this user?">Restore access</x-ui.button></div>
            @else
                <form wire:submit="suspend" class="space-y-3" data-suspend-form>
                    <p class="text-sm text-slate-600 dark:text-slate-300">Suspending signs the user out, blocks sign-in and MT5 sync. No data is deleted.</p>
                    <x-ui.input label="Reason (kept in the audit log)" name="suspensionReason" />
                    <div class="flex justify-end"><x-ui.button type="submit" variant="danger" wire:confirm="Suspend this user?">Suspend user</x-ui.button></div>
                </form>
            @endif
        </x-ui.card>
    </div>

    <x-ui.card title="Subscriptions" :padding="false" data-user-subscriptions>
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="text-left text-xs uppercase tracking-wide text-slate-500 dark:text-slate-400">
                    <tr class="border-b border-slate-100 dark:border-white/[0.06]">
                        <th class="px-5 py-2 font-medium">Plan</th><th class="px-5 py-2 font-medium">Status</th><th class="px-5 py-2 font-medium">Source</th>
                        <th class="px-5 py-2 font-medium">Period</th><th class="px-5 py-2 text-right font-medium">Price</th><th class="px-5 py-2"><span class="sr-only">Actions</span></th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 dark:divide-white/[0.06]">
                    @foreach ($subscriptions as $s)
                        <tr>
                            <td class="px-5 py-3 font-medium">{{ $s->plan->label() }} @if ($s->billing_cycle)<span class="text-xs text-slate-500">· {{ $s->billing_cycle->label() }}</span>@endif</td>
                            <td class="px-5 py-3"><x-ui.badge :color="$s->status->value === 'active' ? 'profit' : 'slate'">{{ $s->status->label() }}</x-ui.badge></td>
                            <td class="px-5 py-3 text-slate-600 dark:text-slate-300">{{ $s->provider ? ucfirst($s->provider) : '—' }}@if ($s->grantedBy)<span class="block text-xs">by {{ $s->grantedBy->name }}: {{ $s->notes }}</span>@endif</td>
                            <td class="whitespace-nowrap px-5 py-3 text-slate-600 dark:text-slate-300">{{ $s->current_period_start?->timezone($tz)->format('d M Y') }} – {{ $s->current_period_end?->timezone($tz)->format('d M Y') ?? 'open' }}</td>
                            <td class="px-5 py-3 text-right"><x-ui.money :amount="$s->price" :currency="$s->currency" /></td>
                            <td class="px-5 py-3 text-right">
                                @if ($s->status->value === 'active' && $s->plan->value !== 'free')
                                    <x-ui.button size="sm" variant="ghost" wire:click="endSubscription({{ $s->id }})" wire:confirm="End this subscription now? The user moves to Free. Paid money is not refunded automatically.">End now</x-ui.button>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </x-ui.card>

    <div class="grid grid-cols-1 gap-6 lg:grid-cols-2">
        <x-ui.card title="Payments" :padding="false">
            @forelse ($payments as $p)
                <div class="flex items-center justify-between gap-3 border-b border-slate-100 px-5 py-3 text-sm last:border-0 dark:border-white/[0.06]">
                    <div class="min-w-0"><p class="font-medium">{{ ucfirst($p->plan->value) }} · {{ $p->methodLabel() }} · <span class="font-mono">{{ $p->reference }}</span></p><p class="text-xs text-slate-500 dark:text-slate-400">{{ $p->created_at->timezone($tz)->format('d M Y') }}</p></div>
                    <div class="flex shrink-0 items-center gap-2"><x-ui.money :amount="$p->amount" :currency="$p->currency" /><x-ui.badge :color="$p->status->badge()">{{ ucfirst($p->status->value) }}</x-ui.badge></div>
                </div>
            @empty
                <div class="p-5 text-sm text-slate-500 dark:text-slate-400">No payments.</div>
            @endforelse
        </x-ui.card>
        <x-ui.card title="Invoices" :padding="false">
            @forelse ($invoices as $inv)
                <div class="flex items-center justify-between gap-3 border-b border-slate-100 px-5 py-3 text-sm last:border-0 dark:border-white/[0.06]">
                    <div class="min-w-0"><a href="{{ route('billing.invoice', $inv) }}" target="_blank" rel="noopener" class="font-medium text-brand-600 dark:text-brand-300">{{ $inv->number }}</a><p class="text-xs text-slate-500 dark:text-slate-400">{{ $inv->paid_at?->timezone($tz)->format('d M Y') }}</p></div>
                    <x-ui.money :amount="$inv->total" :currency="$inv->currency" />
                </div>
            @empty
                <div class="p-5 text-sm text-slate-500 dark:text-slate-400">No invoices.</div>
            @endforelse
        </x-ui.card>
    </div>
</div>
