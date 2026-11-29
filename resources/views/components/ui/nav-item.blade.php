{{-- Sidebar link. Items without a URL are placeholders for later phases. --}}
@props(['item'])

@if ($item['available'])
    <a href="{{ $item['url'] }}" wire:navigate
       @if ($item['active']) aria-current="page" @endif
       @class([
           'group flex items-center gap-3 rounded-xl px-3 py-2 text-sm font-medium transition',
           'bg-brand-600 text-white shadow-sm shadow-brand-600/30' => $item['active'],
           'text-slate-600 hover:bg-slate-100 hover:text-slate-900 dark:text-slate-400 dark:hover:bg-white/5 dark:hover:text-white' => ! $item['active'],
       ])>
        <x-ui.icon :name="$item['icon']" class="size-5" />
        <span class="truncate">{{ $item['label'] }}</span>
    </a>
@else
    <span class="flex cursor-not-allowed items-center gap-3 rounded-xl px-3 py-2 text-sm font-medium text-slate-400 dark:text-slate-600" aria-disabled="true" title="Available in a later phase">
        <x-ui.icon :name="$item['icon']" class="size-5" />
        <span class="truncate">{{ $item['label'] }}</span>
        <span class="ml-auto rounded-md bg-slate-100 px-1.5 py-0.5 text-[10px] font-semibold uppercase tracking-wide text-slate-400 dark:bg-white/5 dark:text-slate-500">Soon</span>
    </span>
@endif
