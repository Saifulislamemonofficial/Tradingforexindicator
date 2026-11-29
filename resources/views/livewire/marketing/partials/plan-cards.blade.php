{{-- Plan cards from the plans table. Needs $plans and $cycleEnum. --}}
<div class="grid grid-cols-1 gap-6 md:grid-cols-3" data-plan-cards>
    @foreach ($plans as $plan)
        @php
            $price = $plan->price($cycleEnum);
            $featured = $plan->slug === 'pro';
            $monthlyEquivalent = $cycleEnum === \App\Enums\BillingCycle::Yearly && ! $plan->isFree()
                ? \Brick\Math\BigDecimal::of((string) $price)->dividedBy(12, 2, \Brick\Math\RoundingMode::HALF_UP) : null;
        @endphp
        <section @class(['relative flex flex-col rounded-2xl border bg-white p-6 dark:bg-surface-900',
            'border-brand-500 shadow-lg shadow-brand-600/10 ring-1 ring-brand-500' => $featured,
            'border-slate-200 dark:border-white/[0.08]' => ! $featured]) data-plan="{{ $plan->slug }}">
            @if ($featured)<span class="absolute -top-3 left-6 rounded-full bg-brand-600 px-3 py-0.5 text-xs font-medium text-white">Most popular</span>@endif
            <h3 class="text-lg font-semibold">{{ $plan->name }}</h3>
            <p class="mt-1 min-h-10 text-sm text-slate-500 dark:text-slate-400">{{ $plan->description }}</p>
            <p class="mt-5">
                <span class="text-4xl font-semibold tracking-tight">{{ $plan->isFree() ? 'Free' : \App\Support\Money::format($price, $plan->currency) }}</span>
                @unless ($plan->isFree())<span class="text-sm text-slate-500 dark:text-slate-400">/ {{ $cycleEnum === \App\Enums\BillingCycle::Yearly ? 'year' : 'month' }}</span>@endunless
            </p>
            @if ($monthlyEquivalent)<p class="mt-1 text-xs text-slate-500 dark:text-slate-400">{{ \App\Support\Money::format((string) $monthlyEquivalent, $plan->currency) }} per month, billed yearly</p>@endif
            <ul class="mt-6 flex-1 space-y-2.5 text-sm">
                @foreach ($plan->features ?? [] as $feature)
                    <li class="flex gap-2"><x-ui.icon name="check-circle" class="mt-0.5 size-4 shrink-0 text-profit-600 dark:text-profit-500" /><span>{{ $feature }}</span></li>
                @endforeach
            </ul>
            <div class="mt-8">
                @auth
                    @if ($plan->isFree())
                        <x-ui.button variant="secondary" :href="route('dashboard')" class="w-full">Open dashboard</x-ui.button>
                    @else
                        <x-ui.button :variant="$featured ? 'primary' : 'secondary'" :href="route('billing.index', ['cycle' => $cycleEnum->value])" class="w-full">Choose {{ $plan->name }}</x-ui.button>
                    @endif
                @else
                    <x-ui.button :variant="$featured ? 'primary' : 'secondary'" :href="route('register')" class="w-full">{{ $plan->isFree() ? 'Start free' : 'Start free, upgrade any time' }}</x-ui.button>
                @endauth
            </div>
        </section>
    @endforeach
</div>
