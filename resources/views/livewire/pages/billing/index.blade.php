@php $tz = $user->timezone; @endphp

<div class="space-y-6">
    <x-ui.page-header title="Plan & billing" description="Your plan, its limits and your payment history." />

    @if (session('status'))
        <x-ui.alert type="success">{{ session('status') }}</x-ui.alert>
    @endif

    <div class="grid grid-cols-1 gap-6 lg:grid-cols-3">
        <x-ui.card title="Current plan" class="lg:col-span-2" data-current-plan>
            <div class="flex flex-wrap items-start justify-between gap-4">
                <div>
                    <p class="text-2xl font-semibold text-slate-900 dark:text-white">{{ $currentPlan->name }}</p>
                    <p class="mt-1 text-sm text-slate-500 dark:text-slate-400">{{ $currentPlan->description }}</p>
                </div>
                @if ($subscription)
                    <div class="flex flex-wrap gap-2">
                        <x-ui.badge :color="$subscription->isActive() ? 'profit' : 'amber'">{{ $subscription->status->label() }}</x-ui.badge>
                        @if ($subscription->isComplimentary())<x-ui.badge color="brand">Complimentary</x-ui.badge>@endif
                        @if ($subscription->billing_cycle)<x-ui.badge>{{ $subscription->billing_cycle->label() }}</x-ui.badge>@endif
                    </div>
                @endif
            </div>

            @if ($subscription?->current_period_end)
                @php $daysLeft = (int) now()->startOfDay()->diffInDays($subscription->current_period_end->copy()->timezone($tz)->startOfDay(), false); @endphp
                <div class="mt-4">
                    @if ($daysLeft < 0)
                        <x-ui.alert type="warning">Your {{ $currentPlan->name }} plan ended on {{ $subscription->current_period_end->timezone($tz)->format('d M Y') }}. Renew within {{ config('tradepilot.billing.grace_days') }} days of that date to keep it; after that your account moves to Free. Your data is never deleted.</x-ui.alert>
                    @elseif ($daysLeft <= 7)
                        <x-ui.alert type="warning">Your plan renews manually. It is paid until {{ $subscription->current_period_end->timezone($tz)->format('d M Y') }} ({{ $daysLeft }} {{ str('day')->plural($daysLeft) }} left). Pay again below to extend it.</x-ui.alert>
                    @else
                        <p class="text-sm text-slate-600 dark:text-slate-300">Paid until <span class="font-medium">{{ $subscription->current_period_end->timezone($tz)->format('d M Y') }}</span>. Plans do not renew automatically; you can extend at any time.</p>
                    @endif
                </div>
            @endif

            <dl class="mt-5 grid grid-cols-1 gap-3 sm:grid-cols-3" data-usage>
                @foreach (config('tradepilot.plan_limits') as $key => $label)
                    @php $limit = $currentPlan->limit($key); $used = $usage[$key] ?? null; @endphp
                    <div class="rounded-xl bg-slate-50 p-3 dark:bg-white/[0.03]">
                        <dt class="text-xs text-slate-500 dark:text-slate-400">{{ $label }}</dt>
                        <dd class="mt-1 text-sm font-semibold text-slate-900 dark:text-white">
                            @if ($used !== null){{ $used }} of @endif{{ $limit === null ? 'Unlimited' : $limit }}
                        </dd>
                        @if ($used !== null && $limit !== null && $limit > 0)
                            <div class="mt-2 h-1.5 overflow-hidden rounded-full bg-slate-200 dark:bg-white/10" role="presentation">
                                <div class="h-full rounded-full {{ $used >= $limit ? 'bg-amber-500' : 'bg-brand-500' }}" style="width: {{ min(100, round($used / $limit * 100)) }}%"></div>
                            </div>
                        @endif
                    </div>
                @endforeach
            </dl>
        </x-ui.card>

        <x-ui.card title="How payment works">
            <ol class="list-decimal space-y-2 pl-4 text-sm text-slate-600 dark:text-slate-300">
                <li>Choose a plan and pay by one of the listed methods.</li>
                <li>Enter the transaction ID so we can find your payment.</li>
                <li>We verify it and activate your plan. You get an invoice here.</li>
            </ol>
            <p class="mt-3 text-xs text-slate-500 dark:text-slate-400">Your plan changes only after the payment is verified.@if ($supportEmail) Questions: <a class="text-brand-600 dark:text-brand-300" href="mailto:{{ $supportEmail }}">{{ $supportEmail }}</a>@endif</p>
        </x-ui.card>
    </div>

    @if ($pending->isNotEmpty())
        <x-ui.card title="Payments" subtitle="Payments you submitted that are waiting for verification or were not accepted." :padding="false" data-payment-requests>
            <ul class="divide-y divide-slate-100 dark:divide-white/[0.06]">
                @foreach ($pending as $p)
                    <li class="flex flex-wrap items-center justify-between gap-3 px-5 py-3 text-sm">
                        <div class="min-w-0">
                            <p class="font-medium text-slate-900 dark:text-white">{{ ucfirst($p->plan->value) }} · {{ $p->billing_cycle->label() }} · <x-ui.money :amount="$p->amount" :currency="$p->currency" /></p>
                            <p class="text-xs text-slate-500 dark:text-slate-400">{{ $p->methodLabel() }} · {{ $p->reference }} · submitted {{ $p->created_at->timezone($tz)->format('d M Y H:i') }}</p>
                            @if ($p->admin_note && $p->status->value === 'rejected')
                                <p class="mt-1 text-xs text-rose-600 dark:text-rose-400">Reason: {{ $p->admin_note }}</p>
                            @endif
                        </div>
                        <div class="flex items-center gap-2">
                            <x-ui.badge :color="$p->status->badge()">{{ $p->status->label() }}</x-ui.badge>
                            @if ($p->isPending())
                                <x-ui.button size="sm" variant="ghost" wire:click="cancelPayment('{{ $p->public_id }}')" wire:confirm="Cancel this payment request?">Cancel</x-ui.button>
                            @endif
                        </div>
                    </li>
                @endforeach
            </ul>
        </x-ui.card>
    @endif

    <section aria-labelledby="plans-heading" class="space-y-4">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <h2 id="plans-heading" class="text-base font-semibold text-slate-900 dark:text-white">Plans</h2>
            <div class="inline-flex rounded-xl bg-slate-100 p-1 text-sm dark:bg-white/5" role="tablist" aria-label="Billing cycle">
                @foreach (\App\Enums\BillingCycle::cases() as $c)
                    <button type="button" role="tab" wire:click="$set('cycle', '{{ $c->value }}')" aria-selected="{{ $cycleEnum === $c ? 'true' : 'false' }}"
                            @class(['rounded-lg px-3 py-1.5 font-medium transition', 'bg-white text-slate-900 shadow-sm dark:bg-surface-850 dark:text-white' => $cycleEnum === $c, 'text-slate-500 dark:text-slate-400' => $cycleEnum !== $c])>{{ $c->label() }}</button>
                @endforeach
            </div>
        </div>

        @unless ($provider->isAvailable())
            <x-ui.alert type="info">Online upgrades are not open yet. Please contact support to change your plan.</x-ui.alert>
        @endunless

        <div class="grid grid-cols-1 gap-4 md:grid-cols-3" data-plans>
            @foreach ($plans as $plan)
                @php $isCurrent = $plan->slug === $currentPlan->slug; $price = $plan->price($cycleEnum); @endphp
                <div @class(['flex flex-col rounded-2xl border bg-white p-5 shadow-sm dark:bg-surface-900', 'border-brand-500 ring-1 ring-brand-500' => $isCurrent, 'border-slate-200/80 dark:border-white/[0.06]' => ! $isCurrent]) data-plan="{{ $plan->slug }}">
                    <div class="flex items-center justify-between">
                        <h3 class="text-base font-semibold text-slate-900 dark:text-white">{{ $plan->name }}</h3>
                        @if ($isCurrent)<x-ui.badge color="brand">Current</x-ui.badge>@endif
                    </div>
                    <p class="mt-1 text-sm text-slate-500 dark:text-slate-400">{{ $plan->description }}</p>
                    <p class="mt-4 text-3xl font-semibold text-slate-900 dark:text-white">
                        <x-ui.money :amount="$price" :currency="$plan->currency" /><span class="text-sm font-normal text-slate-500 dark:text-slate-400"> / {{ $cycleEnum === \App\Enums\BillingCycle::Yearly ? 'year' : 'month' }}</span>
                    </p>
                    <ul class="mt-4 flex-1 space-y-2 text-sm text-slate-600 dark:text-slate-300">
                        @foreach ($plan->features ?? [] as $feature)
                            <li class="flex gap-2"><x-ui.icon name="check-circle" class="mt-0.5 size-4 shrink-0 text-brand-500" />{{ $feature }}</li>
                        @endforeach
                    </ul>
                    <div class="mt-5">
                        @if ($plan->isFree())
                            <p class="text-center text-xs text-slate-500 dark:text-slate-400">Included for everyone</p>
                        @elseif ($provider->isAvailable())
                            <x-ui.button :href="$provider->checkoutUrl($plan, $cycleEnum)" class="w-full" :variant="$isCurrent ? 'secondary' : 'primary'" data-choose="{{ $plan->slug }}">
                                {{ $isCurrent ? 'Extend '.$plan->name : 'Choose '.$plan->name }}
                            </x-ui.button>
                        @else
                            <x-ui.button class="w-full" variant="secondary" disabled>Not available yet</x-ui.button>
                        @endif
                    </div>
                </div>
            @endforeach
        </div>
    </section>

    <x-ui.card title="Billing history" subtitle="Invoices for verified payments." :padding="false" data-invoices>
        @if ($invoices->isEmpty())
            <div class="p-5"><x-ui.empty-state icon="document-chart-bar" title="No invoices yet" description="Invoices appear here once a payment has been verified." /></div>
        @else
            <div class="overflow-x-auto">
                <table class="w-full text-sm">
                    <thead class="text-left text-xs uppercase tracking-wide text-slate-500 dark:text-slate-400">
                        <tr class="border-b border-slate-100 dark:border-white/[0.06]">
                            <th class="px-5 py-2 font-medium">Invoice</th>
                            <th class="px-5 py-2 font-medium">Date</th>
                            <th class="hidden px-5 py-2 font-medium sm:table-cell">Description</th>
                            <th class="px-5 py-2 text-right font-medium">Amount</th>
                            <th class="px-5 py-2"><span class="sr-only">Actions</span></th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 dark:divide-white/[0.06]">
                        @foreach ($invoices as $inv)
                            <tr>
                                <td class="px-5 py-3 font-medium text-slate-900 dark:text-white">{{ $inv->number }}</td>
                                <td class="whitespace-nowrap px-5 py-3 text-slate-600 dark:text-slate-300">{{ $inv->paid_at?->timezone($tz)->format('d M Y') }}</td>
                                <td class="hidden px-5 py-3 text-slate-600 sm:table-cell dark:text-slate-300">{{ $inv->description }}</td>
                                <td class="px-5 py-3 text-right"><x-ui.money :amount="$inv->total" :currency="$inv->currency" /></td>
                                <td class="px-5 py-3 text-right"><a href="{{ route('billing.invoice', $inv) }}" class="text-sm font-medium text-brand-600 hover:text-brand-700 dark:text-brand-300" target="_blank" rel="noopener">View</a></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </x-ui.card>
</div>
