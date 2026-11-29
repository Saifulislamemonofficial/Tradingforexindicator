{{-- Quick light/dark toggle for the top bar. Full choice (incl. system) lives in Settings → Appearance. --}}
<button type="button"
        x-data
        x-on:click="$store.theme.toggle()"
        {{ $attributes->merge(['class' => 'grid size-9 place-items-center rounded-xl text-slate-500 transition hover:bg-slate-100 hover:text-slate-900 dark:text-slate-400 dark:hover:bg-white/5 dark:hover:text-white']) }}
        x-bind:aria-label="$store.theme.isDark ? 'Switch to light mode' : 'Switch to dark mode'"
        aria-label="Toggle colour theme"
        data-theme-toggle>
    <x-ui.icon name="moon" class="size-5 dark:hidden" />
    <x-ui.icon name="sun" class="hidden size-5 dark:block" />
</button>
