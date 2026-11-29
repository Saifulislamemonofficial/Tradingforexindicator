# UI Components

All components live in `resources/views/components/ui/` and are used as `<x-ui.name>`. A live preview is available at `/styleguide` in local/testing environments.

## Layout

`resources/views/components/layouts/app.blade.php` is the default Livewire layout. Full-page components use:

```php
#[Layout('components.layouts.app')]
#[Title('Page title')]
```

- **Desktop (≥ 1024px):** fixed 256px sidebar, sticky blurred top bar, content max-width 7xl.
- **Tablet/mobile (< 1024px):** sidebar becomes an off-canvas drawer (hamburger in top bar, closes on backdrop click, Escape or navigation).
- Navigation uses `wire:navigate` for SPA-style transitions.
- Sidebar items come from `config/navigation.php`. Items with `route => null` render disabled with a "Soon" badge.

## Components

| Component | Purpose | Key props |
|---|---|---|
| `ui.card` | Surface container | `title`, `subtitle`, `padding`; slots `actions`, `footer` |
| `ui.stat-card` | KPI tile | `label`, `value` (null → empty state), `icon`, `empty`, `trend` (`up`/`down`), `change`, `hint` |
| `ui.chart` | Chart.js wrapper | `type` (`line`/`bar`/`doughnut`), `labels`, `datasets`, `options`, `height`, `empty`, `empty-title`, `empty-description` |
| `ui.money` | Money display | `amount` (decimal string), `currency`, `decimals`, `signed` |
| `ui.button` | Button or link | `variant` (`primary`/`secondary`/`ghost`/`danger`), `size` (`sm`/`md`), `href`, `icon`, `type` |
| `ui.badge` | Status label | `color` (`slate`/`brand`/`profit`/`loss`/`amber`) |
| `ui.alert` | Inline notice | `type` (`info`/`success`/`warning`/`danger`), `title` |
| `ui.empty-state` | No-data placeholder | `icon`, `title`, `description`; slot for actions |
| `ui.page-header` | Page title row | `title`, `description`; slot `actions` |
| `ui.dropdown` | Menu | `align`, `width`; slots `trigger`, default |
| `ui.icon` | Inline Heroicons | `name` |
| `ui.nav-item` | Sidebar link | `item` (from `Navigation`) |
| `ui.theme-toggle` | Light/dark switch | — |

### No-fake-data rule

`ui.stat-card` with `value = null` and `ui.chart` with `:empty="true"` exist so screens can be built before data exists. Never pass placeholder numbers to a production screen.

## Theming (dark / light / system)

- Tailwind 4 class strategy: `@custom-variant dark (&:where(.dark, .dark *));`
- An inline script in `layouts/partials/head.blade.php` applies the saved theme before first paint (no flash).
- `Alpine.store('theme')` (`resources/js/tradepilot/theme.js`): `preference` (`light`/`dark`/`system`), `resolved`, `isDark`, `set()`, `toggle()`. Stored in `localStorage` under `tradepilot.theme`; follows OS changes in `system` mode.
- Changing theme dispatches a `theme-changed` window event.

Design tokens are in `resources/css/app.css` (`@theme`): `brand-*` (indigo-blue), `profit-*` (emerald), `loss-*` (rose), `surface-*` (dark shell). Profit/loss is always paired with a sign or icon, never colour alone.

## Charts

`resources/js/tradepilot/charts.js` registers only the Chart.js pieces in use (line, bar, doughnut, category/linear scales, filler, tooltip, legend) and exposes the `chart` Alpine component.

```blade
<x-ui.chart type="line"
            :labels="$dates"
            :datasets="[
                ['label' => 'Equity', 'data' => $equity],
                ['label' => 'Balance', 'data' => $balance, 'color' => 'profit'],
            ]" />
```

- Colours: dataset `color` accepts a palette key (`brand`, `profit`, `loss`, `amber`, `violet`, `cyan`, `slate`) or any hex; omitted colours cycle through the palette.
- Theme-aware grid/tick/tooltip colours are rebuilt automatically on `theme-changed`.
- `wire:ignore` keeps Livewire from re-rendering the canvas.
- `options` is deep-merged over the defaults.
