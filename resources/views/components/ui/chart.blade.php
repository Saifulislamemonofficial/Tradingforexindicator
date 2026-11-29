{{--
    Chart.js wrapper. Config shape follows Chart.js ({type, data, options});
    theme-aware colours/defaults are filled in by resources/js/tradepilot/charts.js.
    Use `empty` (bool) to render an empty state instead of a chart when no real
    data exists. Example:

    <x-ui.chart type="line" :labels="$labels" :datasets="[['label' => 'Equity', 'data' => $values]]" />
--}}
@props([
    'type' => 'line',
    'labels' => [],
    'datasets' => [],
    'options' => [],
    'height' => 'h-64',
    'empty' => false,
    'emptyTitle' => 'No data yet',
    'emptyDescription' => null,
])

@php
    $config = ['type' => $type, 'data' => ['labels' => array_values($labels), 'datasets' => $datasets], 'options' => (object) $options];
@endphp

@if ($empty)
    <div {{ $attributes->merge(['class' => $height.' grid place-items-center rounded-xl border border-dashed border-slate-200 dark:border-white/10']) }} data-chart-empty>
        <x-ui.empty-state icon="chart-bar" :title="$emptyTitle" :description="$emptyDescription" class="py-6" />
    </div>
@else
    {{-- The key changes with the data so Livewire re-creates the chart after filtering. --}}
    <div {{ $attributes->merge(['class' => 'relative '.$height]) }} wire:key="chart-{{ md5(json_encode($config)) }}" wire:ignore x-data="chart(@js($config))" data-chart="{{ $type }}">
        <canvas x-ref="canvas" role="img" aria-label="{{ $attributes->get('aria-label', ucfirst($type).' chart') }}"></canvas>
    </div>
@endif
