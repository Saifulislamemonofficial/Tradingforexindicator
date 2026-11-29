<div class="space-y-6">
    <x-ui.page-header title="Settings" description="Manage your profile and account." />
    @include('livewire.pages.settings._nav')

    <x-ui.card title="Appearance" subtitle="Choose a colour theme. Saved on this device.">
        <fieldset x-data>
            <legend class="sr-only">Colour theme</legend>
            <div class="grid grid-cols-1 gap-3 sm:grid-cols-3">
                @foreach ($themes as $theme)
                    <label class="relative flex cursor-pointer flex-col gap-2 rounded-xl border p-4 transition"
                           x-bind:class="$store.theme.preference === '{{ $theme['value'] }}'
                                ? 'border-brand-500 bg-brand-50/60 ring-1 ring-brand-500 dark:bg-brand-500/10'
                                : 'border-slate-200 hover:border-slate-300 dark:border-white/10 dark:hover:border-white/20'">
                        <input type="radio" name="theme" value="{{ $theme['value'] }}" class="sr-only"
                               x-bind:checked="$store.theme.preference === '{{ $theme['value'] }}'"
                               x-on:change="$store.theme.set('{{ $theme['value'] }}')" data-theme-option="{{ $theme['value'] }}">
                        <span class="flex items-center gap-2 text-sm font-semibold text-slate-900 dark:text-white">
                            <x-ui.icon :name="$theme['icon']" class="size-5" />
                            {{ $theme['label'] }}
                        </span>
                        <span class="text-xs text-slate-500 dark:text-slate-400">{{ $theme['description'] }}</span>
                    </label>
                @endforeach
            </div>
        </fieldset>
    </x-ui.card>
</div>
