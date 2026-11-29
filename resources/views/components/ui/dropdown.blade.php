{{-- Accessible dropdown. Slots: trigger, default (menu content). align: left | right. --}}
@props(['align' => 'right', 'width' => 'w-56'])

<div class="relative" x-data="{ open: false }" x-on:keydown.escape.window="open = false" x-on:click.outside="open = false">
    <div x-on:click="open = ! open">{{ $trigger }}</div>
    <div x-cloak x-show="open" x-transition.origin.top
         @class([
             'absolute z-40 mt-2 overflow-hidden rounded-xl border border-slate-200 bg-white p-1 shadow-lg dark:border-white/10 dark:bg-surface-850',
             $width,
             'right-0' => $align === 'right',
             'left-0' => $align === 'left',
         ])
         role="menu">
        {{ $slot }}
    </div>
</div>
