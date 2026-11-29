{{-- Public marketing layout: landing and pricing pages. --}}
@props(['title' => null, 'description' => null])

@php $registrationOpen = app(\App\Services\PlatformSettings::class)->registrationOpen(); @endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="h-full scroll-smooth">
<head>
    @include('components.layouts.partials.head', ['title' => $title])
    <meta name="description" content="{{ $description ?? config('tradepilot.tagline') }}">
    <meta property="og:title" content="{{ $title ?? config('tradepilot.name') }}">
    <meta property="og:description" content="{{ $description ?? config('tradepilot.tagline') }}">
</head>
<body class="min-h-full bg-white font-sans text-slate-900 antialiased dark:bg-surface-950 dark:text-slate-100">
    <header class="sticky top-0 z-30 border-b border-slate-200/70 bg-white/85 backdrop-blur dark:border-white/[0.06] dark:bg-surface-950/85" x-data="{ open: false }">
        <div class="mx-auto flex h-16 max-w-6xl items-center justify-between gap-4 px-4 sm:px-6">
            <a href="{{ route('home') }}" class="flex items-center gap-2.5">
                <span class="grid size-9 place-items-center rounded-xl bg-gradient-to-br from-brand-500 to-brand-700 text-white shadow-sm shadow-brand-600/40">
                    <svg class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M3 17l5-5 4 4 8-9"/><path stroke-linecap="round" stroke-linejoin="round" d="M15 7h5v5"/></svg>
                </span>
                <span class="text-lg font-semibold tracking-tight">{{ config('tradepilot.name') }}</span>
            </a>
            <nav class="hidden items-center gap-6 text-sm font-medium text-slate-600 md:flex dark:text-slate-300" aria-label="Main">
                <a href="{{ route('home') }}#features" class="hover:text-slate-900 dark:hover:text-white">Features</a>
                <a href="{{ route('home') }}#brokers" class="hover:text-slate-900 dark:hover:text-white">Brokers</a>
                <a href="{{ route('pricing') }}" class="hover:text-slate-900 dark:hover:text-white">Pricing</a>
                <a href="{{ route('home') }}#faq" class="hover:text-slate-900 dark:hover:text-white">FAQ</a>
            </nav>
            <div class="flex items-center gap-2">
                <x-ui.theme-toggle />
                @auth
                    <x-ui.button :href="route('dashboard')" size="sm">Open dashboard</x-ui.button>
                @else
                    <a href="{{ route('login') }}" class="hidden px-3 text-sm font-medium text-slate-600 hover:text-slate-900 sm:inline dark:text-slate-300 dark:hover:text-white">Log in</a>
                    @if ($registrationOpen)<x-ui.button :href="route('register')" size="sm">Start free</x-ui.button>@endif
                @endauth
                <button type="button" class="rounded-lg p-2 md:hidden" @click="open = !open" :aria-expanded="open" aria-label="Menu"><x-ui.icon name="bars-3" class="size-5" /></button>
            </div>
        </div>
        <nav x-show="open" x-cloak class="border-t border-slate-200/70 px-4 py-3 md:hidden dark:border-white/[0.06]" aria-label="Mobile">
            <div class="flex flex-col gap-3 text-sm font-medium">
                <a href="{{ route('home') }}#features" @click="open=false">Features</a>
                <a href="{{ route('home') }}#brokers" @click="open=false">Brokers</a>
                <a href="{{ route('pricing') }}">Pricing</a>
                <a href="{{ route('home') }}#faq" @click="open=false">FAQ</a>
                @guest<a href="{{ route('login') }}">Log in</a>@endguest
            </div>
        </nav>
    </header>

    <main>{{ $slot }}</main>

    <footer class="border-t border-slate-200/70 dark:border-white/[0.06]">
        <div class="mx-auto grid max-w-6xl gap-8 px-4 py-10 sm:px-6 md:grid-cols-3">
            <div>
                <p class="font-semibold">{{ config('tradepilot.name') }}</p>
                <p class="mt-2 text-sm text-slate-500 dark:text-slate-400">{{ config('tradepilot.tagline') }}</p>
            </div>
            <div class="text-sm">
                <p class="font-medium">Product</p>
                <ul class="mt-2 space-y-1.5 text-slate-500 dark:text-slate-400">
                    <li><a href="{{ route('home') }}#features" class="hover:underline">Features</a></li>
                    <li><a href="{{ route('pricing') }}" class="hover:underline">Pricing</a></li>
                    <li><a href="{{ route('login') }}" class="hover:underline">Log in</a></li>
                </ul>
            </div>
            <p class="text-xs leading-5 text-slate-500 dark:text-slate-400">
                Risk warning: trading forex, gold, crypto and CFDs carries a high risk of losing money. {{ config('tradepilot.name') }} is a journal and analytics tool. It does not give financial advice, does not place trades, and does not promise profits. Past results do not guarantee future results.
            </p>
        </div>
        <p class="pb-8 text-center text-xs text-slate-400">© {{ date('Y') }} {{ config('tradepilot.name') }}</p>
    </footer>

    @livewireScriptConfig
</body>
</html>
