{{-- Layout for authentication screens (login, register, password reset, verification). --}}
@props(['title' => null])

<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="h-full">
<head>
    @include('components.layouts.partials.head', ['title' => $title])
</head>
<body class="min-h-full bg-slate-50 font-sans text-slate-900 dark:bg-surface-950 dark:text-slate-100">
    <div class="relative flex min-h-screen flex-col items-center justify-center px-4 py-10 sm:px-6">
        <div aria-hidden="true" class="pointer-events-none absolute inset-x-0 top-0 h-72 bg-gradient-to-b from-brand-500/10 to-transparent dark:from-brand-500/15"></div>

        <div class="absolute right-4 top-4"><x-ui.theme-toggle /></div>

        <a href="{{ url('/') }}" class="relative mb-8 flex items-center gap-2.5">
            <span class="grid size-10 place-items-center rounded-xl bg-gradient-to-br from-brand-500 to-brand-700 text-white shadow-sm shadow-brand-600/40">
                <svg class="size-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M3 17l5-5 4 4 8-9"/><path stroke-linecap="round" stroke-linejoin="round" d="M15 7h5v5"/></svg>
            </span>
            <span class="text-xl font-semibold tracking-tight">{{ config('tradepilot.name') }}</span>
        </a>

        <main class="relative w-full max-w-md rounded-2xl border border-slate-200/80 bg-white p-6 shadow-xl shadow-slate-900/5 sm:p-8 dark:border-white/[0.06] dark:bg-surface-900 dark:shadow-none">
            {{ $slot }}
        </main>

        <p class="relative mt-8 max-w-md text-center text-xs text-slate-400 dark:text-slate-500">
            Read-only broker integrations. {{ config('tradepilot.name') }} never places trades or stores broker passwords.
        </p>
    </div>

    @livewireScriptConfig
</body>
</html>
