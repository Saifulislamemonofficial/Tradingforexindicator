{{--
    Application shell (default Livewire layout: components.layouts.app).
    Desktop: fixed sidebar rail. Mobile/tablet (< lg): off-canvas drawer.
--}}
@props(['title' => null])

<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="h-full">
<head>
    @include('components.layouts.partials.head', ['title' => $title])
</head>
<body class="h-full bg-slate-50 font-sans text-slate-900 dark:bg-surface-950 dark:text-slate-100"
      x-data="{ sidebarOpen: false }"
      x-on:keydown.escape.window="sidebarOpen = false"
      x-on:livewire:navigated.window="sidebarOpen = false">

    <a href="#main" class="sr-only z-50 rounded-lg bg-brand-600 px-4 py-2 text-white focus:not-sr-only focus:fixed focus:left-4 focus:top-4">Skip to content</a>

    {{-- Mobile drawer --}}
    <div x-cloak x-show="sidebarOpen" class="relative z-50 lg:hidden" role="dialog" aria-modal="true" id="mobile-sidebar">
        <div x-show="sidebarOpen" x-transition.opacity class="fixed inset-0 bg-slate-950/60 backdrop-blur-sm" x-on:click="sidebarOpen = false"></div>
        <div x-show="sidebarOpen"
             x-transition:enter="transition ease-out duration-200" x-transition:enter-start="-translate-x-full" x-transition:enter-end="translate-x-0"
             x-transition:leave="transition ease-in duration-150" x-transition:leave-start="translate-x-0" x-transition:leave-end="-translate-x-full"
             class="fixed inset-y-0 left-0 flex w-72 max-w-[85vw] flex-col bg-white shadow-xl dark:bg-surface-900">
            <button type="button" class="absolute right-3 top-4 grid size-8 place-items-center rounded-lg text-slate-500 hover:bg-slate-100 dark:hover:bg-white/5"
                    x-on:click="sidebarOpen = false" aria-label="Close navigation">
                <x-ui.icon name="x-mark" class="size-5" />
            </button>
            @include('components.layouts.partials.sidebar')
        </div>
    </div>

    {{-- Desktop sidebar --}}
    <aside class="hidden lg:fixed lg:inset-y-0 lg:z-40 lg:flex lg:w-64 lg:flex-col lg:border-r lg:border-slate-200/80 lg:bg-white dark:lg:border-white/[0.06] dark:lg:bg-surface-900" data-sidebar>
        @include('components.layouts.partials.sidebar')
    </aside>

    <div class="flex min-h-full flex-col lg:pl-64">
        @include('components.layouts.partials.topbar', ['title' => $title])

        @php($announcement = app(\App\Services\PlatformSettings::class)->get('announcement'))
        @if (filled($announcement))
            <div class="border-b border-brand-200 bg-brand-50 px-4 py-2 text-center text-sm text-brand-900 sm:px-6 lg:px-8 dark:border-brand-400/20 dark:bg-brand-500/10 dark:text-brand-100" role="status" data-announcement>{{ $announcement }}</div>
        @endif

        <main id="main" class="flex-1 px-4 py-6 sm:px-6 lg:px-8 lg:py-8">
            <div class="mx-auto w-full max-w-7xl">
                {{ $slot }}
            </div>
        </main>

        <footer class="px-4 pb-6 text-xs text-slate-400 sm:px-6 lg:px-8 dark:text-slate-500">
            <div class="mx-auto max-w-7xl">&copy; {{ date('Y') }} {{ config('tradepilot.name') }}. Trading involves risk. Analytics are informational only.</div>
        </footer>
    </div>

    @livewireScriptConfig
</body>
</html>
