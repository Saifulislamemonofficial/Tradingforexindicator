<header class="sticky top-0 z-30 flex h-16 shrink-0 items-center gap-3 border-b border-slate-200/80 bg-white/80 px-4 backdrop-blur-md sm:px-6 lg:px-8 dark:border-white/[0.06] dark:bg-surface-950/80">
    <button type="button" class="-ml-1 grid size-9 place-items-center rounded-xl text-slate-500 hover:bg-slate-100 lg:hidden dark:text-slate-400 dark:hover:bg-white/5"
            x-on:click="sidebarOpen = true" aria-label="Open navigation" aria-controls="mobile-sidebar" x-bind:aria-expanded="sidebarOpen">
        <x-ui.icon name="bars-3" class="size-6" />
    </button>

    <div class="min-w-0 flex-1">
        @if ($title)
            <p class="truncate text-sm font-semibold text-slate-900 dark:text-white">{{ $title }}</p>
        @endif
    </div>

    <div class="flex items-center gap-1.5">
        <x-ui.badge color="profit" class="hidden sm:inline-flex">
            <span class="size-1.5 rounded-full bg-emerald-500"></span>
            Read-only
        </x-ui.badge>

        <x-ui.theme-toggle />

        @auth
            <x-ui.dropdown>
                <x-slot:trigger>
                    <button type="button" class="flex items-center gap-2 rounded-xl p-1 pr-2 hover:bg-slate-100 dark:hover:bg-white/5" aria-label="Account menu">
                        <span class="grid size-8 place-items-center rounded-full bg-brand-600 text-xs font-semibold text-white">{{ auth()->user()->initials() }}</span>
                        <span class="hidden text-sm font-medium text-slate-700 md:block dark:text-slate-200">{{ auth()->user()->name }}</span>
                        <x-ui.icon name="chevron-down" class="hidden size-4 text-slate-400 md:block" />
                    </button>
                </x-slot:trigger>
                <div class="px-3 py-2 text-xs text-slate-500 dark:text-slate-400">{{ auth()->user()->email }}</div>
                <a href="{{ route('settings.profile') }}" wire:navigate class="block rounded-lg px-3 py-2 text-sm text-slate-700 hover:bg-slate-100 dark:text-slate-200 dark:hover:bg-white/5" role="menuitem">Settings</a>
                <form method="POST" action="{{ route('logout') }}">
                    @csrf
                    <button type="submit" class="block w-full rounded-lg px-3 py-2 text-left text-sm text-slate-700 hover:bg-slate-100 dark:text-slate-200 dark:hover:bg-white/5" role="menuitem" data-logout>Log out</button>
                </form>
            </x-ui.dropdown>
        @endauth
    </div>
</header>
