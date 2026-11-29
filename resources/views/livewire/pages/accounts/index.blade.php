<div class="space-y-6">
    <x-ui.page-header title="Trading accounts" description="Exness, XM and other MT5/MT4 accounts. Read-only: TradePilot never places trades or stores broker passwords.">
        <x-slot:actions>
            @if ($canCreate)
                <x-ui.button :href="route('accounts.create')" wire:navigate icon="link">Add account</x-ui.button>
            @else
                <x-ui.button disabled icon="link" title="Your plan's account limit is reached">Add account</x-ui.button>
            @endif
        </x-slot:actions>
    </x-ui.page-header>

    @if (session('status'))
        <x-ui.alert type="success">{{ session('status') }}</x-ui.alert>
    @endif
    @error('accounts')
        <x-ui.alert type="danger">{{ $message }}</x-ui.alert>
    @enderror
    @if (! $canCreate)
        <x-ui.alert type="warning" title="Account limit reached">
            Your plan allows {{ $limit }} {{ \Illuminate\Support\Str::plural('account', (int) $limit) }}. Upgrade your plan or delete an account to add another.
        </x-ui.alert>
    @endif

    {{-- One-time bridge token dialog --}}
    @if ($issuedToken)
        <div class="fixed inset-0 z-50 grid place-items-center bg-slate-950/60 p-4 backdrop-blur-sm" role="dialog" aria-modal="true" aria-labelledby="token-title" data-token-dialog>
            <div class="w-full max-w-lg rounded-2xl border border-slate-200 bg-white p-6 shadow-xl dark:border-white/10 dark:bg-surface-900">
                <h2 id="token-title" class="text-lg font-semibold">MT5 bridge token for {{ $issuedFor }}</h2>
                <p class="mt-1 text-sm text-slate-500 dark:text-slate-400">Copy it now. For your security it is stored only as a hash and will not be shown again.</p>
                <div class="mt-4 flex items-center gap-2" x-data="{ copied: false }">
                    <code class="min-w-0 flex-1 truncate rounded-lg bg-slate-100 px-3 py-2 font-mono text-xs dark:bg-white/5" x-ref="token" data-token>{{ $issuedToken }}</code>
                    <x-ui.button size="sm" variant="secondary" x-on:click="navigator.clipboard.writeText($refs.token.textContent.trim()); copied = true">
                        <span x-text="copied ? 'Copied' : 'Copy'">Copy</span>
                    </x-ui.button>
                </div>
                <ol class="mt-5 list-decimal space-y-1.5 pl-5 text-sm text-slate-600 dark:text-slate-300">
                    @foreach ($issuedInstructions as $step)
                        <li>{{ $step }}</li>
                    @endforeach
                </ol>
                <div class="mt-6 text-right">
                    <x-ui.button wire:click="closeTokenDialog">I have saved the token</x-ui.button>
                </div>
            </div>
        </div>
    @endif

    @if ($accounts->isEmpty())
        <x-ui.card>
            <x-ui.empty-state icon="wallet" title="No trading accounts yet" description="Add your Exness, XM or other MT5 account to start syncing, or use CSV import for any broker.">
                @if ($canCreate)
                    <x-ui.button :href="route('accounts.create')" wire:navigate size="sm">Add your first account</x-ui.button>
                @endif
            </x-ui.empty-state>
        </x-ui.card>
    @else
        <div class="grid grid-cols-1 gap-4 lg:grid-cols-2" data-accounts>
            @foreach ($accounts as $account)
                <x-ui.card wire:key="account-{{ $account->public_id }}" @class(['opacity-70' => ! $account->is_active]) data-account="{{ $account->public_id }}">
                    <div class="flex flex-wrap items-start justify-between gap-3">
                        <div class="min-w-0">
                            <div class="flex flex-wrap items-center gap-2">
                                <h2 class="truncate text-base font-semibold text-slate-900 dark:text-white">{{ $account->name }}</h2>
                                <x-ui.badge :color="$account->account_type->value === 'demo' ? 'amber' : 'brand'">{{ $account->account_type->label() }}</x-ui.badge>
                                @unless ($account->is_active)
                                    <x-ui.badge>Inactive</x-ui.badge>
                                @endunless
                            </div>
                            <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">
                                {{ $account->broker->name }} · {{ $account->platform->label() }} · #{{ $account->account_number }}@if ($account->server) · {{ $account->server }}@endif
                            </p>
                        </div>
                        <x-ui.badge :color="$account->connection_status->color()" data-connection-status="{{ $account->connection_status->value }}">
                            <span class="size-1.5 rounded-full bg-current"></span>{{ $account->connection_status->label() }}
                        </x-ui.badge>
                    </div>

                    <dl class="mt-5 grid grid-cols-3 gap-3 text-sm">
                        <div>
                            <dt class="text-xs text-slate-500 dark:text-slate-400">Balance</dt>
                            <dd class="mt-0.5 font-semibold"><x-ui.money :amount="$account->current_balance" :currency="$account->currency" /></dd>
                        </div>
                        <div>
                            <dt class="text-xs text-slate-500 dark:text-slate-400">Equity</dt>
                            <dd class="mt-0.5 font-semibold"><x-ui.money :amount="$account->current_equity" :currency="$account->currency" /></dd>
                        </div>
                        <div>
                            <dt class="text-xs text-slate-500 dark:text-slate-400">Starting</dt>
                            <dd class="mt-0.5 font-semibold text-slate-600 dark:text-slate-300"><x-ui.money :amount="$account->initial_balance" :currency="$account->currency" /></dd>
                        </div>
                    </dl>

                    <p class="mt-4 text-xs text-slate-500 dark:text-slate-400">
                        {{ $account->connector->label() }}
                        · {{ number_format($account->trades_count) }} {{ \Illuminate\Support\Str::plural('trade', $account->trades_count) }}
                        · Last sync: {{ $account->last_synced_at ? $account->last_synced_at->timezone(auth()->user()->timezone)->diffForHumans() : 'never' }}
                    </p>
                    @if ($account->isBridgeStale())
                        <p class="mt-2 text-xs text-amber-600 dark:text-amber-400">The MT5 bridge has not reported for over {{ config('tradepilot.mt5_bridge.stale_after_minutes') }} minutes.</p>
                    @endif
                    @if ($account->last_sync_error)
                        <p class="mt-2 text-xs text-rose-600 dark:text-rose-400">{{ $account->last_sync_error }}</p>
                    @endif

                    <x-slot:footer>
                        <div class="flex flex-wrap items-center gap-2" x-data="{ confirmDelete: false }">
                            <x-ui.button size="sm" variant="secondary" :href="route('accounts.edit', $account)" wire:navigate>Edit</x-ui.button>
                            <x-ui.button size="sm" variant="secondary" :href="route('accounts.sync', $account)" wire:navigate icon="arrow-path" data-action="sync-page">{{ $account->connector->value === 'mt5' ? 'Sync & import' : 'Import CSV' }}</x-ui.button>

                            @if ($account->isAutomatic() && in_array($account->connection_status->value, ['not_connected', 'disconnected', 'error']))
                                <x-ui.button size="sm" wire:click="connect('{{ $account->public_id }}')" data-action="connect">
                                    {{ $account->connection_status->value === 'not_connected' ? 'Connect MT5 bridge' : 'Reconnect' }}
                                </x-ui.button>
                            @endif

                            @if (in_array($account->connection_status->value, ['pending', 'connected', 'error']))
                                <x-ui.button size="sm" variant="ghost" wire:click="disconnect('{{ $account->public_id }}')" wire:confirm="Disconnect {{ $account->name }}? The bridge token is revoked; history is kept." data-action="disconnect">Disconnect</x-ui.button>
                            @endif

                            <span class="ml-auto"></span>
                            <x-ui.button size="sm" variant="ghost" class="text-rose-600 dark:text-rose-400" x-show="! confirmDelete" x-on:click="confirmDelete = true">Delete</x-ui.button>
                            <span x-show="confirmDelete" x-cloak class="flex items-center gap-2 text-xs">
                                Delete this account and hide its trades?
                                <x-ui.button size="sm" variant="danger" wire:click="delete('{{ $account->public_id }}')" data-action="delete">Delete</x-ui.button>
                                <x-ui.button size="sm" variant="ghost" x-on:click="confirmDelete = false">Cancel</x-ui.button>
                            </span>
                        </div>
                    </x-slot:footer>
                </x-ui.card>
            @endforeach
        </div>
    @endif
</div>
