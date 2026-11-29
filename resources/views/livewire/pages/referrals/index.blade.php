<div class="space-y-6">
    <x-ui.page-header title="Refer & earn" description="Invite other traders. When someone you referred pays for a plan, you earn a commission on what they pay." />

    @if (! $enabled)
        <x-ui.card><x-ui.empty-state icon="gift" title="The referral programme is paused" description="Please check back later." /></x-ui.card>
    @else
        <div class="grid grid-cols-1 gap-6 lg:grid-cols-3">
            <x-ui.card title="Your referral link" class="lg:col-span-2" data-referral-link>
                <div class="flex flex-col gap-2 sm:flex-row" x-data="{ copied: false }">
                    <input type="text" readonly value="{{ $link }}" aria-label="Referral link" class="min-w-0 flex-1 rounded-xl border-slate-300 bg-slate-50 font-mono text-sm dark:border-white/10 dark:bg-white/5 dark:text-white" @focus="$event.target.select()">
                    <x-ui.button variant="secondary" @click="navigator.clipboard.writeText('{{ $link }}'); copied = true; setTimeout(() => copied = false, 2000)">
                        <span x-show="!copied">Copy link</span><span x-show="copied" x-cloak>Copied</span>
                    </x-ui.button>
                </div>
                <ul class="mt-4 space-y-1.5 text-sm text-slate-600 dark:text-slate-300">
                    <li>You earn <strong>{{ $rate }}%</strong> of every verified payment made by people who sign up through your link, for {{ $months }} months after they sign up.</li>
                    <li>Commissions are held for {{ $holdDays }} days, then reviewed and paid out by bKash, Nagad or bank (minimum {{ $minPayout }}).</li>
                    <li>Only real, verified payments count. Free sign-ups, complimentary plans and your own account earn nothing.</li>
                </ul>
            </x-ui.card>
            <x-ui.card title="Your results" data-referral-stats>
                <dl class="space-y-3 text-sm">
                    <div class="flex justify-between"><dt class="text-slate-500 dark:text-slate-400">Sign-ups</dt><dd class="font-semibold tabular-nums">{{ $signups }}</dd></div>
                    <div class="flex justify-between"><dt class="text-slate-500 dark:text-slate-400">Paying referrals</dt><dd class="font-semibold tabular-nums">{{ $paying }}</dd></div>
                    @forelse ($totals as $currency => $byStatus)
                        <div class="border-t border-slate-100 pt-3 dark:border-white/[0.06]">
                            @foreach (\App\Models\ReferralCommission::STATUSES as $status => $label)
                                @if (isset($byStatus[$status]))
                                    <div class="flex justify-between"><dt class="text-slate-500 dark:text-slate-400">{{ $label }}</dt><dd class="font-medium"><x-ui.money :amount="$byStatus[$status]" :currency="$currency" /></dd></div>
                                @endif
                            @endforeach
                        </div>
                    @empty
                        <p class="border-t border-slate-100 pt-3 text-slate-500 dark:border-white/[0.06] dark:text-slate-400">No commissions yet.</p>
                    @endforelse
                </dl>
            </x-ui.card>
        </div>

        <x-ui.card title="Commissions" :padding="false">
            @if ($commissions->isEmpty())
                <p class="p-5 text-sm text-slate-500 dark:text-slate-400">Commissions appear here when someone you referred pays for a plan and the payment is verified.</p>
            @else
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-slate-100 text-sm dark:divide-white/[0.06]" data-commissions>
                        <thead><tr class="text-left text-xs text-slate-500 dark:text-slate-400"><th class="px-4 py-2">Date</th><th class="px-4 py-2">Referral</th><th class="px-4 py-2 text-right">Payment</th><th class="px-4 py-2 text-right">Commission</th><th class="px-4 py-2">Status</th></tr></thead>
                        <tbody class="divide-y divide-slate-100 dark:divide-white/[0.06]">
                            @foreach ($commissions as $c)
                                <tr>
                                    <td class="px-4 py-2 whitespace-nowrap">{{ $c->created_at->timezone(auth()->user()->timezone)->format('d M Y') }}</td>
                                    <td class="px-4 py-2">{{ str($c->referredUser?->name ?? 'Deleted user')->before(' ') }}</td>
                                    <td class="px-4 py-2 text-right"><x-ui.money :amount="$c->invoice_total" :currency="$c->currency" /></td>
                                    <td class="px-4 py-2 text-right font-medium"><x-ui.money :amount="$c->amount" :currency="$c->currency" /></td>
                                    <td class="px-4 py-2"><x-ui.badge :color="$c->badge()">{{ $c->statusLabel() }}</x-ui.badge>@if ($c->status === 'pending') <span class="text-xs text-slate-500">until {{ $c->available_at->format('d M') }}</span>@endif</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                <div class="px-4 py-3">{{ $commissions->links() }}</div>
            @endif
        </x-ui.card>
    @endif
</div>
