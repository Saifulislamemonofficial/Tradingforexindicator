@php
    $tabs = [
        ['route' => 'settings.profile', 'label' => 'Profile'],
        ['route' => 'settings.password', 'label' => 'Password'],
        ['route' => 'settings.appearance', 'label' => 'Appearance'],
    ];
@endphp

<nav class="flex gap-1 overflow-x-auto rounded-xl border border-slate-200/80 bg-white p-1 dark:border-white/[0.06] dark:bg-surface-900" aria-label="Settings">
    @foreach ($tabs as $tab)
        <a href="{{ route($tab['route']) }}" wire:navigate
           @if (request()->routeIs($tab['route'])) aria-current="page" @endif
           @class([
               'whitespace-nowrap rounded-lg px-3.5 py-1.5 text-sm font-medium transition',
               'bg-brand-600 text-white' => request()->routeIs($tab['route']),
               'text-slate-600 hover:bg-slate-100 dark:text-slate-300 dark:hover:bg-white/5' => ! request()->routeIs($tab['route']),
           ])>{{ $tab['label'] }}</a>
    @endforeach
</nav>
