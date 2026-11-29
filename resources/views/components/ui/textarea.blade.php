{{-- Labelled textarea bound with wire:model. --}}
@props(['label', 'name', 'rows' => 3, 'hint' => null])

<div>
    <label for="{{ $name }}" class="block text-sm font-medium text-slate-700 dark:text-slate-200">{{ $label }}</label>
    <textarea id="{{ $name }}" name="{{ $name }}" rows="{{ $rows }}" wire:model="{{ $name }}"
              {{ $attributes->class('mt-1.5 block w-full rounded-xl border-slate-300 bg-white text-sm shadow-sm placeholder:text-slate-400 focus:border-brand-500 focus:ring-brand-500 dark:border-white/10 dark:bg-white/5 dark:text-white') }}></textarea>
    @if ($hint)<p class="mt-1 text-xs text-slate-500 dark:text-slate-400">{{ $hint }}</p>@endif
    @error($name)<p class="mt-1 text-xs text-rose-600 dark:text-rose-400">{{ $message }}</p>@enderror
</div>
