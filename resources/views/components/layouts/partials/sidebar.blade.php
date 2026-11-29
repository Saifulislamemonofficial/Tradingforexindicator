{{-- Sidebar content, shared by the desktop rail and the mobile drawer. --}}
@php($sections = app(\App\Support\Navigation::class)->sections())

<div class="flex h-full flex-col">
    <div class="flex h-16 shrink-0 items-center gap-2.5 px-5">
        <a href="{{ route('dashboard') }}" wire:navigate class="flex items-center gap-2.5">
            <span class="grid size-8 place-items-center rounded-xl bg-gradient-to-br from-brand-500 to-brand-700 text-white shadow-sm shadow-brand-600/40">
                <svg class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M3 17l5-5 4 4 8-9"/><path stroke-linecap="round" stroke-linejoin="round" d="M15 7h5v5"/></svg>
            </span>
            <span class="text-base font-semibold tracking-tight text-slate-900 dark:text-white">{{ config('tradepilot.name') }}</span>
        </a>
    </div>

    <nav class="scrollbar-thin flex-1 space-y-6 overflow-y-auto px-3 py-4" aria-label="Main navigation">
        @foreach ($sections as $section)
            <div>
                <p class="px-3 pb-2 text-[11px] font-semibold uppercase tracking-wider text-slate-400 dark:text-slate-500">{{ $section['heading'] }}</p>
                <ul class="space-y-1">
                    @foreach ($section['items'] as $item)
                        <li><x-ui.nav-item :item="$item" /></li>
                    @endforeach
                </ul>
            </div>
        @endforeach
    </nav>

    <div class="border-t border-slate-200/80 p-4 dark:border-white/[0.06]">
        <div class="flex items-start gap-3 rounded-xl bg-slate-50 p-3 dark:bg-white/[0.03]">
            <x-ui.icon name="lock-closed" class="mt-0.5 size-4 text-emerald-600 dark:text-emerald-400" />
            <div class="text-xs">
                <p class="font-medium text-slate-700 dark:text-slate-200">Read-only integrations</p>
                <p class="mt-0.5 text-slate-500 dark:text-slate-400">TradePilot never places or closes trades.</p>
            </div>
        </div>
    </div>
</div>
