/**
 * Chart.js integration.
 *
 * Only the controllers/elements TradePilot uses are registered (tree-shaken).
 * Charts are created through the `chart` Alpine component, which receives a
 * JSON config from the <x-ui.chart> Blade component and re-renders when the
 * theme changes so grid lines, ticks and tooltips stay legible.
 *
 * Chart data must always come from real database records. Never pass
 * placeholder numbers to a production chart.
 */
import {
    Chart,
    LineController,
    BarController,
    DoughnutController,
    LineElement,
    BarElement,
    PointElement,
    ArcElement,
    CategoryScale,
    LinearScale,
    Filler,
    Tooltip,
    Legend,
} from 'chart.js';

Chart.register(
    LineController,
    BarController,
    DoughnutController,
    LineElement,
    BarElement,
    PointElement,
    ArcElement,
    CategoryScale,
    LinearScale,
    Filler,
    Tooltip,
    Legend,
);

export const palette = {
    brand: '#3b66f5',
    profit: '#10b981',
    loss: '#f43f5e',
    amber: '#f59e0b',
    violet: '#8b5cf6',
    cyan: '#06b6d4',
    slate: '#64748b',
};

const seriesColors = [palette.brand, palette.profit, palette.amber, palette.violet, palette.cyan, palette.loss];

function themeTokens() {
    const dark = document.documentElement.classList.contains('dark');
    return {
        text: dark ? '#cbd5e1' : '#334155',
        muted: dark ? '#94a3b8' : '#64748b',
        grid: dark ? 'rgba(148, 163, 184, 0.12)' : 'rgba(100, 116, 139, 0.14)',
        tooltipBg: dark ? '#1e293b' : '#0f172a',
        surface: dark ? '#0f172a' : '#ffffff',
    };
}

function withAlpha(hex, alpha) {
    const n = parseInt(hex.replace('#', ''), 16);
    return `rgba(${(n >> 16) & 255}, ${(n >> 8) & 255}, ${n & 255}, ${alpha})`;
}

/**
 * Fill in colours and theme-aware defaults without overriding anything the
 * caller set explicitly.
 */
export function buildConfig(input) {
    const t = themeTokens();
    const type = input.type ?? 'line';
    const config = structuredClone(input);
    config.type = type;
    config.data ??= { labels: [], datasets: [] };

    config.data.datasets = (config.data.datasets ?? []).map((ds, i) => {
        const color = palette[ds.color] ?? ds.color ?? seriesColors[i % seriesColors.length];
        const { color: _ignored, ...rest } = ds;

        if (type === 'doughnut') {
            return {
                borderColor: t.surface,
                borderWidth: 2,
                backgroundColor: (ds.colors ?? seriesColors).map((c) => palette[c] ?? c),
                ...rest,
            };
        }

        if (type === 'bar') {
            return { backgroundColor: withAlpha(color, 0.85), borderRadius: 6, maxBarThickness: 32, ...rest };
        }

        return {
            borderColor: color,
            backgroundColor: withAlpha(color, 0.12),
            borderWidth: 2,
            pointRadius: 0,
            pointHoverRadius: 4,
            tension: 0.35,
            fill: true,
            ...rest,
        };
    });

    const base = {
        responsive: true,
        maintainAspectRatio: false,
        interaction: { mode: 'index', intersect: false },
        plugins: {
            legend: {
                display: config.data.datasets.length > 1 || type === 'doughnut',
                position: 'bottom',
                labels: { color: t.text, usePointStyle: true, boxWidth: 8, padding: 16 },
            },
            tooltip: {
                backgroundColor: t.tooltipBg,
                titleColor: '#f8fafc',
                bodyColor: '#e2e8f0',
                padding: 10,
                cornerRadius: 8,
                displayColors: true,
            },
        },
    };

    if (type !== 'doughnut') {
        base.scales = {
            x: { grid: { display: false }, border: { display: false }, ticks: { color: t.muted, maxRotation: 0 } },
            y: { grid: { color: t.grid }, border: { display: false }, ticks: { color: t.muted } },
        };
    } else {
        base.cutout = '70%';
    }

    config.options = deepMerge(base, config.options ?? {});
    return config;
}

function deepMerge(target, source) {
    for (const [key, value] of Object.entries(source)) {
        if (value && typeof value === 'object' && !Array.isArray(value)) {
            target[key] = deepMerge(target[key] ?? {}, value);
        } else {
            target[key] = value;
        }
    }
    return target;
}

export default function registerCharts(Alpine) {
    Alpine.data('chart', (config) => ({
        chart: null,

        init() {
            this.render();
            this._onTheme = () => this.render();
            window.addEventListener('theme-changed', this._onTheme);
        },

        render() {
            this.chart?.destroy();
            this.chart = new Chart(this.$refs.canvas, buildConfig(config));
        },

        /** Replace data from Livewire: $dispatch('chart-update', { id, data }) */
        update(data) {
            config.data = data;
            this.render();
        },

        destroy() {
            window.removeEventListener('theme-changed', this._onTheme);
            this.chart?.destroy();
            this.chart = null;
        },
    }));
}

export { Chart };
