@php
    $features = [
        ['icon' => 'book-open', 'title' => 'Trading journal', 'text' => 'Every trade with entry and exit reasons, screenshots, emotions, mistakes and lessons. P/L, pips, risk and R-multiple are calculated from contract specs, not typed by hand.'],
        ['icon' => 'arrow-path', 'title' => 'Read-only MT5 sync', 'text' => 'Connect Exness, XM and other MT5 accounts through one read-only bridge. Deals are imported without duplicates. Your trading password is never asked for or stored.'],
        ['icon' => 'chart-bar', 'title' => 'Performance analytics', 'text' => 'Equity curve, drawdown, win rate, profit factor and average R, by symbol, session, strategy and broker. Accounts in different currencies are never mixed.'],
        ['icon' => 'face-smile', 'title' => 'Psychology tracking', 'text' => 'See how emotions, confidence, plan adherence and tagged mistakes relate to your results.'],
        ['icon' => 'sparkles', 'title' => 'AI trading coach', 'text' => 'Weekly and monthly reviews that find recurring mistakes, overtrading and revenge trading in your own data. Every number is checked against your trades.'],
        ['icon' => 'document-chart-bar', 'title' => 'Imports and reports', 'text' => 'Import broker statements as CSV, export trades to CSV and performance reports to Excel or PDF.'],
    ];
    $faq = [
        ['q' => 'Can TradePilot place or close trades?', 'a' => 'No. Every broker integration is read-only. TradePilot never places, modifies or closes trades.'],
        ['q' => 'Do I have to give you my broker password?', 'a' => 'No. MT5 accounts sync through a small bridge that runs next to your terminal and sends deals with a per-account token. Broker trading passwords are never stored.'],
        ['q' => 'Which brokers are supported?', 'a' => 'Any MT5 broker through the MT5 bridge, including Exness and XM. Every broker can also be added by CSV statement import or manual journaling.'],
        ['q' => 'Will the AI coach make me profitable?', 'a' => 'No tool can promise that. The coach reviews your past trades, points out patterns such as overtrading or rule breaking, and suggests process improvements. It does not give trade signals.'],
        ['q' => 'How do I pay?', 'a' => 'Pay by bKash, Nagad or bank transfer and submit the transaction ID. We verify the payment and activate your plan; you get an invoice in your account.'],
        ['q' => 'What happens to my data if I stop paying?', 'a' => 'Your account moves to the Free plan. Your trades, notes and screenshots are kept.'],
    ];
@endphp

<div>
    <section class="relative overflow-hidden">
        <div aria-hidden="true" class="pointer-events-none absolute inset-x-0 top-0 h-[28rem] bg-gradient-to-b from-brand-500/10 to-transparent dark:from-brand-500/15"></div>
        <div class="relative mx-auto max-w-6xl px-4 pb-16 pt-16 text-center sm:px-6 sm:pt-24">
            <p class="inline-flex items-center gap-2 rounded-full border border-slate-200 bg-white/70 px-3 py-1 text-xs font-medium text-slate-600 dark:border-white/10 dark:bg-white/5 dark:text-slate-300">
                <x-ui.icon name="lock-closed" class="size-3.5" /> Read-only broker connections
            </p>
            <h1 class="mx-auto mt-6 max-w-3xl text-4xl font-semibold tracking-tight sm:text-5xl">Understand your trading. Fix what is costing you money.</h1>
            <p class="mx-auto mt-5 max-w-2xl text-lg text-slate-600 dark:text-slate-300">{{ config('tradepilot.name') }} is a trading journal, risk analytics tool and AI coach for forex, gold and crypto traders. Sync your MT5 accounts, journal every trade, and see exactly where your edge is.</p>
            <div class="mt-8 flex flex-wrap justify-center gap-3">
                @auth
                    <x-ui.button :href="route('dashboard')">Open dashboard</x-ui.button>
                @else
                    <x-ui.button :href="route('register')" data-cta-register>Start free</x-ui.button>
                @endauth
                <x-ui.button variant="secondary" :href="route('pricing')">See pricing</x-ui.button>
            </div>
            <p class="mt-4 text-xs text-slate-500 dark:text-slate-400">Free plan available. No card needed.</p>
        </div>
    </section>

    <section id="features" class="mx-auto max-w-6xl scroll-mt-20 px-4 py-16 sm:px-6">
        <h2 class="text-center text-3xl font-semibold tracking-tight">Everything a serious trader tracks</h2>
        <p class="mx-auto mt-3 max-w-2xl text-center text-slate-600 dark:text-slate-300">Built on your real trade records. No estimates, no sample data in your account.</p>
        <div class="mt-12 grid grid-cols-1 gap-6 sm:grid-cols-2 lg:grid-cols-3">
            @foreach ($features as $f)
                <div class="rounded-2xl border border-slate-200 p-6 dark:border-white/[0.08]">
                    <span class="grid size-10 place-items-center rounded-xl bg-brand-50 text-brand-700 dark:bg-brand-500/10 dark:text-brand-300"><x-ui.icon :name="$f['icon']" class="size-5" /></span>
                    <h3 class="mt-4 font-semibold">{{ $f['title'] }}</h3>
                    <p class="mt-2 text-sm leading-6 text-slate-600 dark:text-slate-300">{{ $f['text'] }}</p>
                </div>
            @endforeach
        </div>
    </section>

    <section id="brokers" class="scroll-mt-20 bg-slate-50 dark:bg-white/[0.02]">
        <div class="mx-auto grid max-w-6xl gap-10 px-4 py-16 sm:px-6 lg:grid-cols-2 lg:items-center">
            <div>
                <h2 class="text-3xl font-semibold tracking-tight">Your brokers, one journal</h2>
                <p class="mt-4 text-slate-600 dark:text-slate-300">Exness and XM MT5 accounts use the same read-only MT5 bridge. Other MT5 brokers work the same way, and any broker can be imported from a CSV statement.</p>
                <ul class="mt-6 space-y-3 text-sm">
                    @foreach (['Read-only: no order can be sent from TradePilot', 'No broker passwords: each account syncs with its own revocable token', 'Duplicate-safe: every deal is stored once, even if it is sent twice', 'Compare Exness and XM performance side by side'] as $point)
                        <li class="flex gap-2"><x-ui.icon name="check-circle" class="mt-0.5 size-5 shrink-0 text-profit-600 dark:text-profit-500" />{{ $point }}</li>
                    @endforeach
                </ul>
            </div>
            <ol class="space-y-4">
                @foreach ([['Create your account', 'Start on the Free plan.'], ['Add your trading accounts', 'Connect MT5, import a statement or journal by hand.'], ['Review and improve', 'Use the dashboard, psychology stats and coach reports every week.']] as $i => [$title, $text])
                    <li class="flex gap-4 rounded-2xl border border-slate-200 bg-white p-5 dark:border-white/[0.08] dark:bg-surface-900">
                        <span class="grid size-8 shrink-0 place-items-center rounded-full bg-brand-600 text-sm font-semibold text-white">{{ $i + 1 }}</span>
                        <div><p class="font-medium">{{ $title }}</p><p class="text-sm text-slate-600 dark:text-slate-300">{{ $text }}</p></div>
                    </li>
                @endforeach
            </ol>
        </div>
    </section>

    <section class="mx-auto max-w-6xl px-4 py-16 sm:px-6">
        <h2 class="text-center text-3xl font-semibold tracking-tight">Simple plans</h2>
        <p class="mx-auto mt-3 max-w-xl text-center text-slate-600 dark:text-slate-300">Start free. Upgrade when you need more accounts, screenshots and AI reviews.</p>
        <div class="mt-10">@include('livewire.marketing.partials.plan-cards', ['plans' => $plans, 'cycleEnum' => \App\Enums\BillingCycle::Monthly])</div>
        <p class="mt-6 text-center text-sm"><a href="{{ route('pricing') }}" class="font-medium text-brand-600 hover:underline dark:text-brand-300">Compare plans and yearly prices</a></p>
    </section>

    <section id="faq" class="scroll-mt-20 bg-slate-50 dark:bg-white/[0.02]">
        <div class="mx-auto max-w-3xl px-4 py-16 sm:px-6">
            <h2 class="text-center text-3xl font-semibold tracking-tight">Questions</h2>
            <div class="mt-10 divide-y divide-slate-200 dark:divide-white/[0.08]" data-faq>
                @foreach ($faq as $item)
                    <details class="group py-4">
                        <summary class="flex cursor-pointer list-none items-center justify-between gap-4 font-medium">{{ $item['q'] }}<x-ui.icon name="chevron-down" class="size-4 transition group-open:rotate-180" /></summary>
                        <p class="mt-3 text-sm leading-6 text-slate-600 dark:text-slate-300">{{ $item['a'] }}</p>
                    </details>
                @endforeach
            </div>
        </div>
    </section>

    <section class="mx-auto max-w-6xl px-4 py-16 text-center sm:px-6">
        <h2 class="text-3xl font-semibold tracking-tight">Start journaling today</h2>
        <p class="mt-3 text-slate-600 dark:text-slate-300">It takes a few minutes to add your first account.</p>
        <div class="mt-6">
            @auth<x-ui.button :href="route('dashboard')">Open dashboard</x-ui.button>@else<x-ui.button :href="route('register')">Create a free account</x-ui.button>@endauth
        </div>
    </section>
</div>
