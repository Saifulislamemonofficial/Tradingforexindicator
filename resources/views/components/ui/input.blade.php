{{-- Labelled form input bound with wire:model. Shows the validation error for `name`. --}}
@props(['label', 'name', 'type' => 'text', 'hint' => null, 'live' => false])

<div>
    <label for="{{ $name }}" class="block text-sm font-medium text-slate-700 dark:text-slate-200">{{ $label }}</label>
    <input id="{{ $name }}" name="{{ $name }}" type="{{ $type }}" wire:model{{ $live ? '.live.debounce.400ms' : '' }}="{{ $name }}"
           @error($name) aria-invalid="true" aria-describedby="{{ $name }}-error" @enderror
           {{ $attributes->class([
               'mt-1.5 block w-full rounded-xl border-slate-300 bg-white text-sm shadow-sm placeholder:text-slate-400 focus:border-brand-500 focus:ring-brand-500 dark:border-white/10 dark:bg-white/5 dark:text-white',
               'border-rose-400 dark:border-rose-500/60' => $errors->has($name),
           ]) }}>
    @if ($hint)
        <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">{{ $hint }}</p>
    @endif
    @error($name)
        <p id="{{ $name }}-error" class="mt-1 text-xs text-rose-600 dark:text-rose-400">{{ $message }}</p>
    @enderror
</div>
