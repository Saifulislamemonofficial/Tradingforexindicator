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
    // P&L polarity pair for charts, validated for colour-vision deficiency
    // (deutan ΔE 10.2, ≥ 3:1 on light and dark surfaces). Bars also sit
    // above/below the zero line and tooltips carry the sign.
    gain: '#0d9488',
    drop: '#e11d48',
};

/** Value formatting for ticks and tooltips: options.tp = { format, currency } */
function formatter(tp) {
    const format = tp?.format ?? 'number';
    if (format === 'money') {
        const nf = new Intl.NumberFormat(undefined, { style: 'currency', currency: tp.currency ?? 'USD', maximumFractionDigits: 2 });
        const compact = new Intl.NumberFormat(undefined, { style: 'currency', currency: tp.currency ?? 'USD', notation: 'compact', maximumFractionDigits: 1 });
        return (v, signed = false, tick = false) => (signed && v > 0 ? '+' : '') + (tick ? compact : nf).format(v);
    }
    if (format === 'percent') {
        return (v, signed = false, tick = false) => `${Number(v).toFixed(tick ? 0 : 2)}%`;
    }
    if (format === 'r') {
        return (v) => `${Number(v).toFixed(2)}R`;
    }
    return (v) => new Intl.NumberFormat().format(v);
}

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

    const tp = input.options?.tp ?? null;
    const fmt = formatter(tp);
    const horizontal = input.options?.indexAxis === 'y';

    config.data.datasets = (config.data.datasets ?? []).map((ds, i) => {
        const color = palette[ds.color] ?? ds.color ?? seriesColors[i % seriesColors.length];
        const { color: _ignored, polarity, ...rest } = ds;
        rest.data = (rest.data ?? []).map((v) => (v === null || v === '' ? null : Number(v)));

        if (type === 'doughnut') {
            return {
                borderColor: t.surface,
                borderWidth: 2,
                backgroundColor: (ds.colors ?? seriesColors).map((c) => palette[c] ?? c),
                ...rest,
            };
        }

        if (type === 'bar') {
            const background = polarity
                ? rest.data.map((v) => (v < 0 ? palette.drop : palette.gain))
                : withAlpha(color, 0.9);
            return { backgroundColor: background, borderRadius: 4, borderSkipped: false, maxBarThickness: 28, ...rest };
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
                callbacks: {
                    label: (ctx) => `${ctx.dataset.label ? ctx.dataset.label + ': ' : ''}${fmt(horizontal ? ctx.parsed.x : ctx.parsed.y, true)}`,
                    afterLabel: (ctx) => {
                        const meta = ctx.dataset.tpMeta ?? {};
                        const lines = [];
                        if (meta.trades) lines.push(`Trades: ${meta.trades[ctx.dataIndex]}`);
                        if (meta.winRate && meta.winRate[ctx.dataIndex] !== null) lines.push(`Win rate: ${meta.winRate[ctx.dataIndex]}%`);
                        return lines;
                    },
                },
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
        const valueAxis = { grid: { color: t.grid }, border: { display: false }, ticks: { color: t.muted, maxTicksLimit: 6, callback: (v) => fmt(v, false, true) } };
        const categoryAxis = { grid: { display: false }, border: { display: false }, ticks: { color: t.muted, maxRotation: 0, autoSkip: true, autoSkipPadding: 16, maxTicksLimit: horizontal ? undefined : 8 } };
        base.scales = horizontal ? { x: valueAxis, y: categoryAxis } : { x: categoryAxis, y: valueAxis };
    } else {
        base.cutout = '70%';
    }

    const { tp: _tp, ...userOptions } = config.options ?? {};
    config.options = deepMerge(base, userOptions);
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
    Alpine.data('chart', (config) => {
        // Kept outside Alpine's reactive proxy: Chart.js must not be proxied,
        // or its animation loop keeps drawing on a destroyed canvas.
        let chart = null;

        return {
            init() {
                this.render();
                this._onTheme = () => this.render();
                window.addEventListener('theme-changed', this._onTheme);
            },

            render() {
                chart?.destroy();
                chart = new Chart(this.$refs.canvas, buildConfig(config));
            },

            /** Replace data from Livewire: $dispatch('chart-update', { id, data }) */
            update(data) {
                config.data = data;
                this.render();
            },

            destroy() {
                window.removeEventListener('theme-changed', this._onTheme);
                chart?.destroy();
                chart = null;
            },
        };
    });
}

export { Chart };
