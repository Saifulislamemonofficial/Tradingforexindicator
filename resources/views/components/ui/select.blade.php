{{-- Labelled select bound with wire:model. Slot holds <option> elements. --}}
@props(['label', 'name', 'live' => false])

<div>
    <label for="{{ $name }}" class="block text-sm font-medium text-slate-700 dark:text-slate-200">{{ $label }}</label>
    <select id="{{ $name }}" name="{{ $name }}" wire:model{{ $live ? '.live' : '' }}="{{ $name }}"
            {{ $attributes->class('mt-1.5 block w-full rounded-xl border-slate-300 bg-white text-sm shadow-sm focus:border-brand-500 focus:ring-brand-500 dark:border-white/10 dark:bg-surface-850 dark:text-white') }}>
        {{ $slot }}
    </select>
    @error($name)
        <p class="mt-1 text-xs text-rose-600 dark:text-rose-400">{{ $message }}</p>
    @enderror
</div>
