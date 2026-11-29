{{--
    KPI tile. `value` must come from real data; pass null when there is no data
    and the tile shows an em dash with the `empty` hint instead of a number.
    `trend` is 'up' | 'down' | null and is paired with an icon, not colour alone.
--}}
@props([
    'label',
    'value' => null,
    'icon' => null,
    'hint' => null,
    'empty' => 'No data yet',
    'trend' => null,
    'change' => null,
])

<div {{ $attributes->merge(['class' => 'rounded-2xl border border-slate-200/80 bg-white p-5 shadow-sm shadow-slate-900/[0.03] dark:border-white/[0.06] dark:bg-surface-900 dark:shadow-none']) }} data-stat="{{ \Illuminate\Support\Str::slug($label) }}">
    <div class="flex items-start justify-between gap-3">
        <p class="text-xs font-medium uppercase tracking-wide text-slate-500 dark:text-slate-400">{{ $label }}</p>
        @if ($icon)
            <span class="grid size-9 place-items-center rounded-xl bg-brand-50 text-brand-600 dark:bg-brand-500/10 dark:text-brand-300">
                <x-ui.icon :name="$icon" class="size-5" />
            </span>
        @endif
    </div>

    @if ($value === null)
        <p class="tabular mt-3 text-2xl font-semibold text-slate-300 dark:text-slate-600" aria-label="{{ $empty }}">&mdash;</p>
        <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">{{ $empty }}</p>
    @else
        <p class="tabular mt-3 text-2xl font-semibold tracking-tight text-slate-900 dark:text-white">{{ $value }}</p>
        <div class="mt-1 flex items-center gap-2 text-xs">
            @if ($trend && $change !== null)
                <span @class([
                    'inline-flex items-center gap-1 font-medium',
                    'text-profit-600 dark:text-profit-500' => $trend === 'up',
                    'text-loss-600 dark:text-loss-500' => $trend === 'down',
                ])>
                    <x-ui.icon :name="$trend === 'up' ? 'arrow-trending-up' : 'arrow-trending-down'" class="size-4" />
                    {{ $change }}
                </span>
            @endif
            @if ($hint)
                <span class="text-slate-500 dark:text-slate-400">{{ $hint }}</span>
            @endif
        </div>
    @endif
</div>
