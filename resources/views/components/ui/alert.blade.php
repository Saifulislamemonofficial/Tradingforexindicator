{{-- Inline notice. type: info | success | warning | danger. --}}
@props(['type' => 'info', 'title' => null])

@php
    $icon = ['info' => 'information-circle', 'success' => 'check-circle', 'warning' => 'exclamation-triangle', 'danger' => 'exclamation-triangle'][$type] ?? 'information-circle';
@endphp

<div role="{{ $type === 'danger' ? 'alert' : 'status' }}" {{ $attributes->class([
    'flex gap-3 rounded-xl border p-4 text-sm',
    'border-brand-200 bg-brand-50 text-brand-900 dark:border-brand-400/20 dark:bg-brand-500/10 dark:text-brand-100' => $type === 'info',
    'border-emerald-200 bg-emerald-50 text-emerald-900 dark:border-emerald-400/20 dark:bg-emerald-500/10 dark:text-emerald-100' => $type === 'success',
    'border-amber-200 bg-amber-50 text-amber-900 dark:border-amber-400/20 dark:bg-amber-500/10 dark:text-amber-100' => $type === 'warning',
    'border-rose-200 bg-rose-50 text-rose-900 dark:border-rose-400/20 dark:bg-rose-500/10 dark:text-rose-100' => $type === 'danger',
]) }}>
    <x-ui.icon :name="$icon" class="mt-0.5 size-5" />
    <div class="min-w-0">
        @if ($title)<p class="font-semibold">{{ $title }}</p>@endif
        <div @class(['mt-0.5' => $title, 'opacity-90'])>{{ $slot }}</div>
    </div>
</div>
