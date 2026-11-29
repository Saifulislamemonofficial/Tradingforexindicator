<div class="space-y-8">
    <x-ui.page-header title="UI Styleguide" description="Internal reference for TradePilot components. Local and testing environments only." />

    <x-ui.alert type="warning" title="Sample data">
        Charts on this page use hard-coded sample series to preview styling. Production screens must only chart database records.
    </x-ui.alert>

    <section class="space-y-3">
        <h2 class="text-sm font-semibold text-slate-900 dark:text-white">Buttons &amp; badges</h2>
        <div class="flex flex-wrap items-center gap-2">
            <x-ui.button>Primary</x-ui.button>
            <x-ui.button variant="secondary">Secondary</x-ui.button>
            <x-ui.button variant="ghost">Ghost</x-ui.button>
            <x-ui.button variant="danger">Danger</x-ui.button>
            <x-ui.button size="sm" icon="sparkles">Small with icon</x-ui.button>
            <x-ui.badge>Neutral</x-ui.badge>
            <x-ui.badge color="brand">MT5</x-ui.badge>
            <x-ui.badge color="profit">Win</x-ui.badge>
            <x-ui.badge color="loss">Loss</x-ui.badge>
            <x-ui.badge color="amber">Pending</x-ui.badge>
        </div>
    </section>

    <section class="space-y-3">
        <h2 class="text-sm font-semibold text-slate-900 dark:text-white">Stat cards &amp; money</h2>
        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-4">
            <x-ui.stat-card label="Sample value" value="$12,480.00" icon="scale" trend="up" change="+4.2%" hint="sample" />
            <x-ui.stat-card label="Sample negative" value="−$310.50" icon="arrow-trending-down" trend="down" change="−1.1%" hint="sample" />
            <x-ui.stat-card label="Empty state" icon="chart-bar" empty="Shown when no data exists" />
            <x-ui.card>
                <div class="space-y-1 text-sm">
                    <div>Signed profit: <x-ui.money amount="1520.455" signed /></div>
                    <div>Signed loss: <x-ui.money amount="-84.1" signed /></div>
                    <div>Other currency: <x-ui.money amount="2500" currency="EUR" /></div>
                </div>
            </x-ui.card>
        </div>
    </section>

    <section class="grid grid-cols-1 gap-6 lg:grid-cols-3">
        <x-ui.card title="Line (sample)" class="lg:col-span-2">
            <x-ui.chart type="line" :labels="$sampleLabels" aria-label="Sample line chart"
                        :datasets="[['label' => 'Sample A', 'data' => [10, 12, 11, 15, 14, 18, 17]], ['label' => 'Sample B', 'data' => [8, 9, 10, 9, 12, 13, 15], 'color' => 'profit']]" />
        </x-ui.card>
        <x-ui.card title="Doughnut (sample)">
            <x-ui.chart type="doughnut" :labels="['A', 'B', 'C']" aria-label="Sample doughnut chart"
                        :datasets="[['label' => 'Share', 'data' => [50, 30, 20]]]" />
        </x-ui.card>
        <x-ui.card title="Bar (sample)" class="lg:col-span-3">
            <x-ui.chart type="bar" :labels="$sampleLabels" height="h-56" aria-label="Sample bar chart"
                        :datasets="[['label' => 'Sample', 'data' => [3, -2, 5, 1, -4, 6, 2]]]" />
        </x-ui.card>
    </section>

    <section class="grid grid-cols-1 gap-4 md:grid-cols-2">
        <x-ui.alert type="success" title="Success">Operation completed.</x-ui.alert>
        <x-ui.alert type="danger" title="Danger">Something needs attention.</x-ui.alert>
        <x-ui.card title="Empty state">
            <x-ui.empty-state icon="wallet" title="Nothing here yet" description="Explain what will appear and how to get there.">
                <x-ui.button size="sm" variant="secondary">Secondary action</x-ui.button>
            </x-ui.empty-state>
        </x-ui.card>
        <x-ui.card title="Dropdown">
            <x-ui.dropdown align="left">
                <x-slot:trigger><x-ui.button variant="secondary" icon="chevron-down">Open menu</x-ui.button></x-slot:trigger>
                <a href="#" class="block rounded-lg px-3 py-2 text-sm hover:bg-slate-100 dark:hover:bg-white/5" role="menuitem">Item one</a>
                <a href="#" class="block rounded-lg px-3 py-2 text-sm hover:bg-slate-100 dark:hover:bg-white/5" role="menuitem">Item two</a>
            </x-ui.dropdown>
        </x-ui.card>
    </section>
</div>
