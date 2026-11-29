<div class="space-y-6">
    <x-ui.page-header :title="'Sync and import: '.$account->name" description="{{ $account->broker->name }} · {{ $account->platform->label() }} · #{{ $account->account_number }}{{ $account->server ? ' · '.$account->server : '' }}">
        <x-slot:actions>
            <x-ui.button variant="secondary" :href="route('accounts.index')" wire:navigate>Back to accounts</x-ui.button>
        </x-slot:actions>
    </x-ui.page-header>

    @if (session('status'))
        <x-ui.alert type="success">{{ session('status') }}</x-ui.alert>
    @endif

    <div class="grid grid-cols-1 gap-6 xl:grid-cols-2">
        @if ($isMt5)
            <x-ui.card title="MT5 bridge" subtitle="Read-only. The bridge runs on your computer next to MetaTrader 5.">
                <dl class="grid grid-cols-2 gap-4 text-sm" data-bridge-status>
                    <div>
                        <dt class="text-xs text-slate-500 dark:text-slate-400">Status</dt>
                        <dd class="mt-1">
                            <x-ui.badge :color="$account->isBridgeStale() ? 'amber' : $account->connection_status->color()" data-connection-status="{{ $account->connection_status->value }}">
                                <span class="size-1.5 rounded-full bg-current"></span>{{ $account->isBridgeStale() ? 'Not reporting' : $account->connection_status->label() }}
                            </x-ui.badge>
                        </dd>
                    </div>
                    <div>
                        <dt class="text-xs text-slate-500 dark:text-slate-400">Last sync</dt>
                        <dd class="mt-1 font-medium">{{ $account->last_synced_at ? $account->last_synced_at->timezone(auth()->user()->timezone)->format('d M Y H:i') : 'Never' }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs text-slate-500 dark:text-slate-400">Last contact</dt>
                        <dd class="mt-1 font-medium">{{ $account->last_heartbeat_at ? $account->last_heartbeat_at->diffForHumans() : 'Never' }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs text-slate-500 dark:text-slate-400">Bridge</dt>
                        <dd class="mt-1 font-medium">{{ $account->bridge_type ? config('tradepilot.mt5_bridge.types.'.$account->bridge_type) : '—' }}{{ $account->bridge_version ? ' v'.$account->bridge_version : '' }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs text-slate-500 dark:text-slate-400">Raw deals stored</dt>
                        <dd class="mt-1 font-medium tabular">{{ number_format($rawDeals) }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs text-slate-500 dark:text-slate-400">Sync request</dt>
                        <dd class="mt-1 font-medium">{{ $account->sync_requested_at ? 'Waiting for bridge' : '—' }}</dd>
                    </div>
                </dl>

                @if ($account->isBridgeStale())
                    <x-ui.alert type="warning" class="mt-4">The bridge has not reported for over {{ config('tradepilot.mt5_bridge.stale_after_minutes') }} minutes. Check that MetaTrader 5 and the bridge are running.</x-ui.alert>
                @endif
                @if ($account->last_sync_error)
                    <x-ui.alert type="danger" class="mt-4" data-sync-error>{{ $account->last_sync_error }}</x-ui.alert>
                @endif

                <div class="mt-5 flex flex-wrap gap-2">
                    @if ($connected)
                        <x-ui.button wire:click="requestSync" icon="arrow-path" data-action="sync-now" :disabled="$account->sync_requested_at !== null">Sync now</x-ui.button>
                    @else
                        <x-ui.button :href="route('accounts.index')" wire:navigate>Connect on the accounts page</x-ui.button>
                    @endif
                </div>

                <div class="mt-6 border-t border-slate-100 pt-5 text-sm dark:border-white/[0.06]">
                    <h3 class="font-semibold text-slate-900 dark:text-white">Install the bridge (Windows)</h3>
                    <ol class="mt-3 list-decimal space-y-2 pl-5 text-slate-600 dark:text-slate-300">
                        <li>Log in to account #{{ $account->account_number }} in MetaTrader 5 yourself. TradePilot never needs your password.</li>
                        <li><strong>Python service (recommended):</strong> download
                            <a class="font-medium text-brand-600 hover:underline dark:text-brand-400" href="{{ route('bridge.download', 'tradepilot_bridge.py') }}">tradepilot_bridge.py</a> and
                            <a class="font-medium text-brand-600 hover:underline dark:text-brand-400" href="{{ route('bridge.download', 'requirements.txt') }}">requirements.txt</a>, then run
                            <code class="rounded bg-slate-100 px-1.5 py-0.5 text-xs dark:bg-white/10">pip install -r requirements.txt</code> and
                            <code class="rounded bg-slate-100 px-1.5 py-0.5 text-xs dark:bg-white/10">python tradepilot_bridge.py setup</code>. The token is kept in Windows Credential Manager.</li>
                        <li><strong>Or the MQL5 Expert Advisor:</strong> download
                            <a class="font-medium text-brand-600 hover:underline dark:text-brand-400" href="{{ route('bridge.download', 'TradePilotExporter.mq5') }}">TradePilotExporter.mq5</a>, compile it in MetaEditor, add
                            <code class="rounded bg-slate-100 px-1.5 py-0.5 text-xs break-all dark:bg-white/10">{{ url('/') }}</code> under Tools → Options → Expert Advisors → Allow WebRequest, and attach it to any chart.</li>
                        <li>Endpoint: <code class="rounded bg-slate-100 px-1.5 py-0.5 text-xs break-all dark:bg-white/10">{{ $endpoint }}</code></li>
                    </ol>
                    <p class="mt-3 text-xs text-slate-500 dark:text-slate-400">Both bridges only read balance, equity, positions and deal history. They contain no code that places, modifies or closes orders.</p>
                </div>
            </x-ui.card>
        @endif

        <x-ui.card title="Import a CSV statement" subtitle="Works for every broker, including MT4 accounts.">
            <form wire:submit="import" class="space-y-4">
                <div>
                    <label for="file" class="block text-sm font-medium text-slate-700 dark:text-slate-200">CSV file</label>
                    <input id="file" type="file" wire:model="file" accept=".csv,text/csv"
                           class="mt-1.5 block w-full text-sm text-slate-600 file:mr-3 file:rounded-lg file:border-0 file:bg-brand-50 file:px-3 file:py-2 file:text-sm file:font-medium file:text-brand-700 dark:text-slate-300 dark:file:bg-brand-500/10 dark:file:text-brand-300">
                    @error('file')
                        <p class="mt-1 text-xs text-rose-600 dark:text-rose-400">{{ $message }}</p>
                    @enderror
                </div>
                <x-ui.select label="Statement time zone (broker server time)" name="utcOffset">
                    @foreach (range(-12, 14) as $h)
                        <option value="{{ $h }}">UTC{{ $h >= 0 ? '+' : '−' }}{{ abs($h) }}</option>
                    @endforeach
                </x-ui.select>
                <p class="text-xs text-slate-500 dark:text-slate-400">
                    Columns: Ticket or Position, Open time, Type, Volume, Symbol, Open price, Close time, Close price, Profit (Commission, Swap, S/L, T/P optional).
                    The Positions table of an MT5 history report (Report → Open XML, then save as CSV) is recognised. Trades already on this account are skipped.
                    <a class="font-medium text-brand-600 hover:underline dark:text-brand-400" href="{{ route('bridge.download', 'tradepilot_import_template.csv') }}">Download the template</a>.
                    Different column names? Use the <a class="font-medium text-brand-600 hover:underline dark:text-brand-400" href="{{ route('imports.create', ['account' => $account->public_id]) }}" wire:navigate>import wizard</a> to map columns and preview every row first.
                </p>
                <x-ui.button type="submit" icon="arrow-up-tray" wire:loading.attr="disabled" wire:target="file,import">Import trades</x-ui.button>
            </form>
        </x-ui.card>
    </div>

    <x-ui.card title="Sync history" subtitle="Every bridge push and CSV import, with warnings and errors." :padding="false">
        @if ($runs->isEmpty())
            <x-ui.empty-state icon="arrow-path" title="No syncs yet" description="Runs appear here after the bridge reports or a CSV is imported." />
        @else
            <ul class="divide-y divide-slate-100 dark:divide-white/[0.06]" data-sync-runs>
                @foreach ($runs as $run)
                    <li wire:key="run-{{ $run->public_id }}" class="px-4 py-3 sm:px-6">
                        <button type="button" wire:click="toggleRun('{{ $run->public_id }}')" class="flex w-full flex-wrap items-center justify-between gap-2 text-left">
                            <span class="flex flex-wrap items-center gap-2 text-sm">
                                <x-ui.badge :color="$run->statusColor()">{{ ucfirst($run->status) }}</x-ui.badge>
                                <span class="font-medium text-slate-900 dark:text-white">{{ $run->source === 'csv' ? 'CSV import' : 'MT5 bridge' }}{{ $run->trigger === 'manual' ? ' (manual)' : '' }}</span>
                                <span class="text-slate-500 dark:text-slate-400">{{ $run->started_at->timezone(auth()->user()->timezone)->format('d M Y H:i:s') }}</span>
                            </span>
                            <span class="text-xs tabular text-slate-500 dark:text-slate-400">
                                {{ $run->received }} received · {{ $run->created }} new · {{ $run->updated }} updated · {{ $run->skipped }} skipped
                                @if ($run->warnings) · <span class="text-amber-600 dark:text-amber-400">{{ count($run->warnings) }} {{ \Illuminate\Support\Str::plural('warning', count($run->warnings)) }}</span>@endif
                            </span>
                        </button>
                        @if ($run->message && $run->status === 'failed')
                            <p class="mt-2 text-xs text-rose-600 dark:text-rose-400">{{ $run->message }}</p>
                        @endif
                        @if ($run->source === 'csv' && $run->status !== 'running')
                            <a href="{{ route('imports.report', $run) }}" class="mt-1 inline-block text-xs font-medium text-brand-600 hover:underline dark:text-brand-400">Download row report (CSV)</a>
                        @endif
                        @if ($expandedRun === $run->public_id && ($run->warnings || $run->message))
                            <div class="mt-3 rounded-xl bg-slate-50 p-3 text-xs text-slate-600 dark:bg-white/5 dark:text-slate-300">
                                @if ($run->message && $run->status !== 'failed')<p class="mb-1">{{ $run->message }}</p>@endif
                                <ul class="list-disc space-y-1 pl-4">
                                    @foreach ($run->warnings ?? [] as $warning)<li>{{ $warning }}</li>@endforeach
                                </ul>
                            </div>
                        @endif
                    </li>
                @endforeach
            </ul>
            <div class="border-t border-slate-100 px-4 py-3 dark:border-white/[0.06]">{{ $runs->links() }}</div>
        @endif
    </x-ui.card>
</div>
