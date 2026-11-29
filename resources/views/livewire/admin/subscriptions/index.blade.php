@php $select = 'rounded-xl border-slate-300 text-sm dark:border-white/10 dark:bg-surface-850 dark:text-white'; @endphp

<div class="space-y-6">
    <x-ui.page-header title="Subscriptions" description="Plans renew manually: a customer pays again before the end date to extend. Paid plans fall back to Free {{ config('tradepilot.billing.grace_days') }} days after they end." />

    <x-ui.card :padding="false">
        <div class="grid grid-cols-2 gap-3 p-4 sm:grid-cols-4">
            <select wire:model.live="status" aria-label="Status" class="{{ $select }}">
                <option value="all">Any status</option>
                @foreach (\App\Enums\SubscriptionStatus::cases() as $s)<option value="{{ $s->value }}">{{ $s->label() }}</option>@endforeach
            </select>
            <select wire:model.live="plan" aria-label="Plan" class="{{ $select }}">
                <option value="paid">Paid plans</option>
                <option value="all">All plans</option>
                @foreach (\App\Enums\SubscriptionPlan::cases() as $p)<option value="{{ $p->value }}">{{ $p->label() }}</option>@endforeach
            </select>
            <select wire:model.live="source" aria-label="Source" class="{{ $select }}">
                <option value="">Any source</option>
                <option value="offline">Paid (offline)</option>
                <option value="complimentary">Complimentary</option>
            </select>
            <label class="flex items-center gap-2 text-sm"><input type="checkbox" wire:model.live="expiring" class="rounded border-slate-300 text-brand-600 dark:border-white/20 dark:bg-white/5"> Ending in 7 days</label>
        </div>
    </x-ui.card>

    <x-ui.card :padding="false" data-subscription-list>
        @if ($subscriptions->isEmpty())
            <div class="p-5"><x-ui.empty-state icon="credit-card" title="No subscriptions match" /></div>
        @else
            <div class="overflow-x-auto">
                <table class="w-full text-sm">
                    <thead class="text-left text-xs uppercase tracking-wide text-slate-500 dark:text-slate-400">
                        <tr class="border-b border-slate-100 dark:border-white/[0.06]">
                            <th class="px-5 py-2 font-medium">Customer</th><th class="px-5 py-2 font-medium">Plan</th><th class="px-5 py-2 font-medium">Status</th>
                            <th class="hidden px-5 py-2 font-medium md:table-cell">Source</th><th class="px-5 py-2 font-medium">Ends</th><th class="hidden px-5 py-2 text-right font-medium sm:table-cell">Price</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 dark:divide-white/[0.06]">
                        @foreach ($subscriptions as $s)
                            @php $ending = $s->current_period_end && $s->current_period_end->between(now(), now()->addDays(7)); @endphp
                            <tr>
                                <td class="px-5 py-3"><a href="{{ route('admin.users.show', $s->user_id) }}" wire:navigate class="font-medium hover:text-brand-600">{{ $s->user?->name }}</a><p class="text-xs text-slate-500 dark:text-slate-400">{{ $s->user?->email }}</p></td>
                                <td class="px-5 py-3">{{ $s->plan->label() }}@if ($s->billing_cycle)<span class="block text-xs text-slate-500">{{ $s->billing_cycle->label() }}</span>@endif</td>
                                <td class="px-5 py-3"><x-ui.badge :color="$s->status->value === 'active' ? 'profit' : 'slate'">{{ $s->status->label() }}</x-ui.badge></td>
                                <td class="hidden px-5 py-3 text-slate-600 md:table-cell dark:text-slate-300">{{ $s->provider ? ucfirst($s->provider) : '—' }}</td>
                                <td @class(['whitespace-nowrap px-5 py-3', 'font-medium text-amber-600 dark:text-amber-400' => $ending, 'text-slate-600 dark:text-slate-300' => ! $ending])>{{ $s->current_period_end?->timezone($tz)->format('d M Y') ?? '—' }}</td>
                                <td class="hidden px-5 py-3 text-right sm:table-cell"><x-ui.money :amount="$s->price" :currency="$s->currency" /></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <div class="px-5 py-3">{{ $subscriptions->links() }}</div>
        @endif
    </x-ui.card>
</div>
