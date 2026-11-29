<div class="mx-auto max-w-6xl px-4 py-16 sm:px-6">
    <div class="text-center">
        <h1 class="text-4xl font-semibold tracking-tight">Pricing</h1>
        <p class="mx-auto mt-3 max-w-xl text-slate-600 dark:text-slate-300">Pick a plan for the way you trade. Prices are per account holder; plans do not renew automatically.</p>
        <div class="mt-8 inline-flex rounded-xl bg-slate-100 p-1 text-sm dark:bg-white/5" role="tablist" aria-label="Billing period">
            @foreach (\App\Enums\BillingCycle::cases() as $c)
                <button type="button" role="tab" wire:click="$set('cycle', '{{ $c->value }}')" aria-selected="{{ $cycleEnum === $c ? 'true' : 'false' }}"
                        @class(['rounded-lg px-4 py-1.5 font-medium', 'bg-white text-slate-900 shadow-sm dark:bg-surface-850 dark:text-white' => $cycleEnum === $c, 'text-slate-500 dark:text-slate-400' => $cycleEnum !== $c])>{{ $c->label() }}</button>
            @endforeach
        </div>
    </div>

    <div class="mt-12">@include('livewire.marketing.partials.plan-cards')</div>

    <div class="mt-16 overflow-x-auto rounded-2xl border border-slate-200 dark:border-white/[0.08]">
        <table class="min-w-full text-sm" data-limits-table>
            <thead class="bg-slate-50 dark:bg-white/[0.03]"><tr>
                <th class="px-4 py-3 text-left font-medium">Limits</th>
                @foreach ($plans as $plan)<th class="px-4 py-3 text-right font-medium">{{ $plan->name }}</th>@endforeach
            </tr></thead>
            <tbody class="divide-y divide-slate-100 dark:divide-white/[0.06]">
                @foreach (config('tradepilot.plan_limits') as $key => $label)
                    <tr>
                        <td class="px-4 py-3">{{ $label }}</td>
                        @foreach ($plans as $plan)
                            @php $limit = $plan->limit($key); @endphp
                            <td class="px-4 py-3 text-right tabular-nums">{{ $limit === null ? 'Unlimited' : ($limit === 0 ? '—' : $limit) }}</td>
                        @endforeach
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>

    <div class="mx-auto mt-12 max-w-3xl space-y-3 text-sm text-slate-600 dark:text-slate-300">
        <p><strong>How payment works:</strong> pay by bKash, Nagad or bank transfer, then submit the transaction ID from your billing page. We verify it and activate the plan, and the invoice appears in your account. Have a coupon? Enter it on the payment page.</p>
        <p><strong>Free plan:</strong> keeps working forever. If a paid plan ends, your data stays and your account moves to Free.</p>
    </div>
</div>
