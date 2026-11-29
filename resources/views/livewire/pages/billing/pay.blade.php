@php $select = 'mt-1.5 block w-full rounded-xl border-slate-300 text-sm shadow-sm focus:border-brand-500 focus:ring-brand-500 dark:border-white/10 dark:bg-surface-850 dark:text-white'; @endphp

<div class="space-y-6">
    <x-ui.page-header title="Pay for {{ $plan->name }}" description="Pay by one of the methods below, then tell us the transaction ID. Your plan is activated after we verify the payment.">
        <x-slot:actions>
            <x-ui.button variant="secondary" :href="route('billing.index')" wire:navigate>Back to plans</x-ui.button>
        </x-slot:actions>
    </x-ui.page-header>

    <div class="grid grid-cols-1 gap-6 lg:grid-cols-5">
        <div class="space-y-6 lg:col-span-2">
            <x-ui.card title="Order" data-order>
                <div class="inline-flex rounded-xl bg-slate-100 p-1 text-sm dark:bg-white/5" role="tablist" aria-label="Billing cycle">
                    @foreach (\App\Enums\BillingCycle::cases() as $c)
                        <button type="button" role="tab" wire:click="$set('cycle', '{{ $c->value }}')" aria-selected="{{ $cycleEnum === $c ? 'true' : 'false' }}"
                                @class(['rounded-lg px-3 py-1.5 font-medium transition', 'bg-white text-slate-900 shadow-sm dark:bg-surface-850 dark:text-white' => $cycleEnum === $c, 'text-slate-500 dark:text-slate-400' => $cycleEnum !== $c])>{{ $c->label() }}</button>
                    @endforeach
                </div>
                <dl class="mt-4 space-y-2 text-sm">
                    <div class="flex justify-between"><dt class="text-slate-500 dark:text-slate-400">Plan</dt><dd class="font-medium">{{ $plan->name }}</dd></div>
                    <div class="flex justify-between"><dt class="text-slate-500 dark:text-slate-400">Period</dt><dd class="font-medium">1 {{ $cycleEnum === \App\Enums\BillingCycle::Yearly ? 'year' : 'month' }}</dd></div>
                    @if ($quote['coupon'])
                        <div class="flex justify-between"><dt class="text-slate-500 dark:text-slate-400">Price</dt><dd><x-ui.money :amount="$quote['list_price']" :currency="$plan->currency" /></dd></div>
                        <div class="flex justify-between text-profit-600 dark:text-profit-500"><dt>Coupon {{ $quote['coupon']->code }} ({{ $quote['coupon']->label() }})</dt><dd data-discount>−<x-ui.money :amount="$quote['discount']" :currency="$plan->currency" /></dd></div>
                    @endif
                    <div class="flex justify-between border-t border-slate-100 pt-2 text-base dark:border-white/[0.06]"><dt class="font-semibold">Amount to pay</dt><dd class="font-semibold" data-amount><x-ui.money :amount="$quote['amount']" :currency="$plan->currency" /></dd></div>
                </dl>
                <div class="mt-4" data-coupon>
                    @if ($appliedCoupon)
                        <p class="flex items-center justify-between gap-2 text-sm"><span>Coupon <span class="font-mono font-medium">{{ $appliedCoupon }}</span> applied.</span><button type="button" wire:click="removeCoupon" class="text-xs font-medium text-slate-500 hover:underline">Remove</button></p>
                    @else
                        <form wire:submit="applyCoupon" class="flex gap-2">
                            <label for="couponCode" class="sr-only">Coupon code</label>
                            <input id="couponCode" type="text" wire:model="couponCode" placeholder="Coupon code" autocomplete="off" class="min-w-0 flex-1 rounded-xl border-slate-300 text-sm uppercase dark:border-white/10 dark:bg-surface-850 dark:text-white">
                            <x-ui.button type="submit" variant="secondary" size="sm">Apply</x-ui.button>
                        </form>
                    @endif
                    @error('coupon')<p class="mt-1 text-xs text-rose-600 dark:text-rose-400">{{ $message }}</p>@enderror
                </div>
                <p class="mt-3 text-xs text-slate-500 dark:text-slate-400">{{ $instructions }}</p>
            </x-ui.card>

            @if ($selected)
                <x-ui.card title="Pay with {{ $selected['name'] }}" data-method-details>
                    <p class="text-xs uppercase tracking-wide text-slate-500 dark:text-slate-400">Send to</p>
                    <p class="mt-1 select-all break-words font-mono text-lg font-semibold text-slate-900 dark:text-white">{{ $selected['account'] }}</p>
                    @if (filled($selected['instructions'] ?? null))
                        <p class="mt-3 whitespace-pre-line text-sm text-slate-600 dark:text-slate-300">{{ $selected['instructions'] }}</p>
                    @endif
                </x-ui.card>
            @endif
        </div>

        <x-ui.card title="Payment details" class="lg:col-span-3">
            <form wire:submit="submit" class="space-y-4" data-payment-form>
                <fieldset>
                    <legend class="text-sm font-medium text-slate-700 dark:text-slate-200">Payment method</legend>
                    <div class="mt-2 grid grid-cols-1 gap-2 sm:grid-cols-3">
                        @foreach ($methods as $m)
                            <label @class(['flex cursor-pointer items-center gap-2 rounded-xl border px-3 py-2 text-sm', 'border-brand-500 bg-brand-50 dark:bg-brand-500/10' => $method === $m['key'], 'border-slate-200 dark:border-white/10' => $method !== $m['key']])>
                                <input type="radio" wire:model.live="method" value="{{ $m['key'] }}" class="text-brand-600 focus:ring-brand-500">
                                {{ $m['name'] }}
                            </label>
                        @endforeach
                    </div>
                    @error('method')<p class="mt-1 text-xs text-rose-600 dark:text-rose-400">{{ $message }}</p>@enderror
                </fieldset>

                <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                    <x-ui.input label="Transaction ID" name="reference" hint="Exactly as shown in your receipt or SMS." autocomplete="off" required />
                    <x-ui.input label="Paid from (optional)" name="sender" hint="Wallet number or account name, to help us find it." autocomplete="off" />
                    <x-ui.input label="Payment date" name="paid_on" type="date" required />
                    <div>
                        <label for="proof" class="block text-sm font-medium text-slate-700 dark:text-slate-200">Receipt (optional)</label>
                        <input id="proof" type="file" wire:model="proof" accept=".jpg,.jpeg,.png,.webp,.pdf"
                               class="mt-1.5 block w-full text-sm text-slate-600 file:mr-3 file:rounded-lg file:border-0 file:bg-brand-50 file:px-3 file:py-2 file:text-sm file:font-medium file:text-brand-700 dark:text-slate-300 dark:file:bg-brand-500/10 dark:file:text-brand-300">
                        <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">Screenshot or PDF, up to 5 MB. Only you and our admins can see it.</p>
                        @error('proof')<p class="mt-1 text-xs text-rose-600 dark:text-rose-400">{{ $message }}</p>@enderror
                    </div>
                </div>
                <x-ui.textarea label="Note (optional)" name="note" rows="2" />
                @error('plan')<x-ui.alert type="danger">{{ $message }}</x-ui.alert>@enderror

                <div class="flex flex-wrap items-center justify-between gap-3 border-t border-slate-100 pt-4 dark:border-white/[0.06]">
                    <p class="text-xs text-slate-500 dark:text-slate-400">Never share your PIN or OTP. We only need the transaction ID.</p>
                    <x-ui.button type="submit" wire:loading.attr="disabled" wire:target="submit,proof" data-submit-payment>
                        <span wire:loading.remove wire:target="submit">Submit payment</span>
                        <span wire:loading wire:target="submit">Submitting…</span>
                    </x-ui.button>
                </div>
            </form>
        </x-ui.card>
    </div>
</div>
