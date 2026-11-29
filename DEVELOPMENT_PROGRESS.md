# TradePilot – Development Progress

Product: Multi-Broker Trading Journal, Risk Management System & AI Trading Coach.
Workflow: phase by phase; each phase starts only on an explicit command.

## Phase 1: Foundation, architecture and app shell ✅ Completed (2026-11-29)

### Environment inspection

| Item | Finding |
|---|---|
| Repository | Empty (no commits, no files). A fresh Laravel 12 project was scaffolded. No existing code to preserve. |
| PHP | 8.3.6 with `pdo_mysql`, `mbstring`, `intl`, `gd`, `zip`, `redis`, `sodium` (`bcmath` not installed, so money formatting avoids it) |
| Laravel | 12.74.0 |
| Composer | 2.8.12 |
| Node / npm | 22.23.5 / 10.9.9 |
| MySQL | Not preinstalled in the build container; MariaDB 10.11 installed to verify migrations on a MySQL-compatible server. `.env.example` defaults to MySQL (`tradepilot` DB). |

### Installed / configured

| Package | Version | Purpose |
|---|---|---|
| livewire/livewire | 3.8.12 | Full-page components, `wire:navigate`, bundled Alpine.js |
| tailwindcss + @tailwindcss/vite | 4.3.5 | Styling (CSS-first config in `resources/css/app.css`) |
| @tailwindcss/forms | 0.5.11 | Form resets |
| chart.js | 4.6.2 | Charts (tree-shaken registration) |
| @fontsource-variable/inter | 5.3.0 | Self-hosted Inter font (no third-party requests) |

### Delivered

- [x] Project architecture: `config/tradepilot.php` (brokers, connectors, read-only safety switches, AI provider), `config/navigation.php`, `App\Support\Navigation`, `App\Support\Money`, `SecurityHeaders` middleware, documented target structure in `docs/ARCHITECTURE.md`.
- [x] Livewire 3 configured via ESM import (`resources/js/app.js` + `@livewireScriptConfig`) so Alpine stores/components register before boot.
- [x] Tailwind CSS 4 with design tokens (brand, profit, loss, surface) and class-based dark mode.
- [x] Premium SaaS app shell: `components/layouts/app.blade.php` with sidebar, sticky top bar, footer, skip link.
- [x] Sidebar navigation (config-driven, active state, "Soon" placeholders for later phases) and top navigation (mobile menu, page title, read-only badge, theme toggle, account menu when authenticated).
- [x] Responsive layout: fixed sidebar ≥1024px, off-canvas drawer below; verified at 390px, 820px, 1280px and 1440px with no horizontal overflow.
- [x] Dark / light / system mode: no-flash inline script, Alpine theme store, persisted preference, Settings → Appearance page.
- [x] Reusable UI components: card, stat-card, chart, money, button, badge, alert, empty-state, page-header, dropdown, icon, nav-item, theme-toggle (`docs/UI_COMPONENTS.md`).
- [x] Chart.js configured: theme-aware defaults, palette, `chart` Alpine component, `<x-ui.chart>` with built-in empty state, re-render on theme change.
- [x] Dashboard page with honest empty states (no fake statistics) and a broker-integration overview read from config.
- [x] Internal `/styleguide` page (local/testing only) previewing all components; sample chart data is clearly labelled and never used on customer screens.
- [x] CI workflow (`.github/workflows/tests.yml`): Pint, asset build, test suite.
- [x] Documentation: README, `docs/ARCHITECTURE.md`, `docs/UI_COMPONENTS.md`, this file.

### Verification

- `php artisan test`: 38 tests, 104 assertions, all passing (money formatting incl. rounding/precision edge cases, navigation, layout, security headers, components, dashboard rules).
- `vendor/bin/pint`: clean.
- `npm run build`: succeeds.
- `php artisan migrate:fresh` against MariaDB 10.11 (MySQL driver): succeeds.
- Browser check (Playwright/Chromium): dashboard, settings and styleguide in light and dark, desktop/tablet/mobile; mobile drawer opens/closes; theme toggle and radio persist; `wire:navigate` works; 3 Chart.js charts render; no console errors.
- Database relationships: Phase 1 adds no domain tables (only Laravel's default `users`, `cache`, `jobs`). Relationships are verified from the phase that introduces them.

### Known limitations (by design for Phase 1)

- No authentication yet: app routes are public. Auth + tenancy must ship before any trading data is stored.
- Theme preference is per-device (localStorage) until user profiles exist.
- Disabled sidebar items and dashboard buttons are placeholders for later phases.

## Remaining work (awaiting phase commands)

Suggested order, to be confirmed by the product owner:

- [ ] Authentication, user profile, tenancy layer (`BelongsToUser` scope, policies, isolation tests)
- [ ] Trading accounts (broker, connector type, currency, server) with policies
- [ ] Trades / deals schema (`DECIMAL` columns, unique broker ticket per account)
- [ ] CSV import (Exness, XM, generic MT5 statements) via shared sync pipeline with duplicate prevention
- [ ] Sync REST API + per-account tokens; Python `MetaTrader5` bridge and MQL5 EA bridge (read-only)
- [ ] Optional Exness proprietary API connector
- [ ] Trade journal (notes, tags, emotions, screenshots on private storage)
- [ ] Analytics service + real dashboard metrics and charts, with financial calculation tests
- [ ] Risk manager (position sizing, daily/weekly loss limits, rule alerts)
- [ ] AI trading coach (configurable provider)
- [ ] Reports and exports
- [ ] SaaS billing / plans, admin panel, production hardening
