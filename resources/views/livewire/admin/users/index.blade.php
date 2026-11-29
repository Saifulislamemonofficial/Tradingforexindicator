@php $select = 'rounded-xl border-slate-300 text-sm dark:border-white/10 dark:bg-surface-850 dark:text-white'; @endphp

<div class="space-y-6">
    <x-ui.page-header title="Users" description="Accounts, plans and status. Trading data stays private to each user." />

    <x-ui.card :padding="false">
        <div class="grid grid-cols-1 gap-3 p-4 sm:grid-cols-4">
            <input type="search" wire:model.live.debounce.400ms="search" placeholder="Name or email" aria-label="Search users" class="sm:col-span-2 {{ $select }}">
            <select wire:model.live="plan" aria-label="Plan" class="{{ $select }}">
                <option value="">All plans</option>
                @foreach (\App\Enums\SubscriptionPlan::cases() as $p)<option value="{{ $p->value }}">{{ $p->label() }}</option>@endforeach
            </select>
            <select wire:model.live="state" aria-label="Status" class="{{ $select }}">
                <option value="">Any status</option>
                <option value="suspended">Suspended</option>
                <option value="unverified">Email not verified</option>
                <option value="admin">Admins</option>
            </select>
        </div>
    </x-ui.card>

    <x-ui.card :padding="false" data-user-list>
        @if ($users->isEmpty())
            <div class="p-5"><x-ui.empty-state icon="users" title="No users match" /></div>
        @else
            <div class="overflow-x-auto">
                <table class="w-full text-sm">
                    <thead class="text-left text-xs uppercase tracking-wide text-slate-500 dark:text-slate-400">
                        <tr class="border-b border-slate-100 dark:border-white/[0.06]">
                            <th class="px-5 py-2 font-medium">User</th>
                            <th class="px-5 py-2 font-medium">Plan</th>
                            <th class="hidden px-5 py-2 font-medium md:table-cell">Paid until</th>
                            <th class="hidden px-5 py-2 font-medium sm:table-cell">Accounts</th>
                            <th class="hidden px-5 py-2 font-medium lg:table-cell">Joined</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 dark:divide-white/[0.06]">
                        @foreach ($users as $u)
                            @php $sub = $subs->get($u->id); @endphp
                            <tr class="hover:bg-slate-50 dark:hover:bg-white/[0.03]">
                                <td class="px-5 py-3">
                                    <a href="{{ route('admin.users.show', $u) }}" wire:navigate class="font-medium text-slate-900 hover:text-brand-600 dark:text-white">{{ $u->name }}</a>
                                    <p class="text-xs text-slate-500 dark:text-slate-400">{{ $u->email }}</p>
                                    <div class="mt-1 flex flex-wrap gap-1">
                                        @if ($u->is_admin)<x-ui.badge color="brand">Admin</x-ui.badge>@endif
                                        @if ($u->isSuspended())<x-ui.badge color="loss">Suspended</x-ui.badge>@endif
                                        @unless ($u->email_verified_at)<x-ui.badge color="amber">Unverified</x-ui.badge>@endunless
                                    </div>
                                </td>
                                <td class="px-5 py-3">
                                    {{ $sub?->plan->label() ?? 'Free' }}
                                    @if ($sub?->isComplimentary())<span class="block text-xs text-slate-500 dark:text-slate-400">Complimentary</span>@endif
                                </td>
                                <td class="hidden whitespace-nowrap px-5 py-3 text-slate-600 md:table-cell dark:text-slate-300">{{ $sub?->current_period_end?->timezone($tz)->format('d M Y') ?? '—' }}</td>
                                <td class="hidden px-5 py-3 tabular sm:table-cell">{{ $u->trading_accounts_count }}</td>
                                <td class="hidden whitespace-nowrap px-5 py-3 text-slate-600 lg:table-cell dark:text-slate-300">{{ $u->created_at->timezone($tz)->format('d M Y') }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <div class="px-5 py-3">{{ $users->links() }}</div>
        @endif
    </x-ui.card>
</div>
