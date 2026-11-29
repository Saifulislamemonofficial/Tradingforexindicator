{{-- Button / link button. variant: primary | secondary | ghost | danger. size: sm | md. --}}
@props(['variant' => 'primary', 'size' => 'md', 'href' => null, 'icon' => null, 'type' => 'button'])

@php
    $classes = \Illuminate\Support\Arr::toCssClasses([
        'inline-flex items-center justify-center gap-2 rounded-xl font-medium transition focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand-500 disabled:cursor-not-allowed disabled:opacity-50',
        'px-3 py-1.5 text-xs' => $size === 'sm',
        'px-4 py-2 text-sm' => $size === 'md',
        'bg-brand-600 text-white shadow-sm hover:bg-brand-700' => $variant === 'primary',
        'border border-slate-200 bg-white text-slate-700 hover:bg-slate-50 dark:border-white/10 dark:bg-white/5 dark:text-slate-200 dark:hover:bg-white/10' => $variant === 'secondary',
        'text-slate-600 hover:bg-slate-100 dark:text-slate-300 dark:hover:bg-white/5' => $variant === 'ghost',
        'bg-loss-600 text-white hover:bg-loss-500' => $variant === 'danger',
    ]);
@endphp

@if ($href)
    <a href="{{ $href }}" {{ $attributes->merge(['class' => $classes]) }}>
        @if ($icon)<x-ui.icon :name="$icon" class="size-4" />@endif
        {{ $slot }}
    </a>
@else
    <button type="{{ $type }}" {{ $attributes->merge(['class' => $classes]) }}>
        @if ($icon)<x-ui.icon :name="$icon" class="size-4" />@endif
        {{ $slot }}
    </button>
@endif
