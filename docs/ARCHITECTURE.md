# TradePilot Architecture

This document describes the target architecture and what exists today. It is updated at the end of every phase.

## 1. Stack

| Layer | Choice | Notes |
|---|---|---|
| Backend | Laravel 12, PHP 8.2+ | Monolith, domain-organised services |
| Database | MySQL 8 | `DECIMAL` for all money/price/volume values |
| UI | Livewire 3 full-page components + Blade components | `app/Livewire/Pages/*` |
| Styling | Tailwind CSS 4 (`@tailwindcss/vite`) | Class-based dark mode |
| Client JS | Alpine.js (bundled with Livewire), Chart.js 4 | Registered in `resources/js/app.js` |
| MT5 bridge | Python (`MetaTrader5` package) or MQL5 EA | Pushes read-only data to the sync REST API |
| AI coach | Configurable provider (`config/tradepilot.php`) | Later phase |

## 2. Directory layout (current + planned)

```
app/
  Http/Middleware/SecurityHeaders.php   baseline security headers (Phase 1)
  Livewire/Pages/                        full-page Livewire screens (Phase 1)
  Support/Money.php                      precision-safe money formatting (Phase 1)
  Support/Navigation.php                 sidebar navigation resolver (Phase 1)
  Models/                                Eloquent models (tenant-scoped)        [later]
  Policies/                              per-model authorisation               [later]
  Services/
    Brokers/                             connector contracts + implementations [later]
      Contracts/BrokerConnector.php
      Mt5/                               shared MT5 integration (Exness, XM, …)
      ExnessApi/                         optional proprietary connector
      Csv/                               CSV statement importers per broker
    Sync/                                idempotent trade/deal upsert pipeline [later]
    Analytics/                           P&L, win rate, drawdown, expectancy   [later]
    Risk/                                position sizing, risk rules           [later]
    Ai/                                  provider-agnostic AI coach            [later]
config/
  tradepilot.php                         product config, brokers, connectors, AI
  navigation.php                         sidebar information architecture
resources/
  views/components/layouts/              app shell (sidebar, top bar, head)
  views/components/ui/                   reusable UI components
  js/tradepilot/                         theme store, Chart.js integration
docs/                                    architecture + component docs
```

## 3. Multi-tenancy

Model: **single database, row-level tenancy by `user_id`** (each user owns their trading accounts, trades, reports, screenshots and profile). Planned enforcement, layered so a single mistake cannot leak data:

1. Every tenant-owned table has an indexed, foreign-keyed `user_id`.
2. A `BelongsToUser` trait adds a global scope (`where user_id = auth()->id()`) and fills `user_id` on create.
3. Policies authorise every read/write by ownership; Livewire components call `$this->authorize()`.
4. Route model binding is scoped; IDs exposed in URLs are ULIDs, not sequential integers.
5. Screenshots go to a private disk under `users/{id}/…` and are served through signed, authorised routes.
6. Feature tests assert that user A can never read or modify user B's records.

Phase 1 ships no tenant data, so routes are not yet behind `auth`. Authentication and the tenancy layer must land **before** any trading table is created.

## 4. Broker integration rules

Declared in `config/tradepilot.php` and enforced by tests (`tests/Feature/DashboardTest.php`):

| Broker | Connectors |
|---|---|
| Exness | MT5 bridge, Exness proprietary API (optional, separate), CSV |
| XM | MT5 bridge, CSV (no public XM API is assumed) |
| Other MT5 brokers | MT5 bridge, CSV |

- **One MT5 integration** serves every MT5 broker. Broker-specific behaviour (symbol suffixes, server names, statement formats) lives in small adapters, not separate integrations.
- An MT5 account is **never** assumed to be usable with the Exness proprietary API; that connector is opt-in per account.
- **Read-only**: `integrations.read_only = true`, `allow_trade_execution = false`. No code path may send orders.
- **No broker trading passwords** in Laravel. The MT5 bridge runs on the trader's machine/VPS with the terminal already logged in (or an investor/read-only password held only by the bridge) and authenticates to TradePilot with a per-account, revocable, hashed API token.

### Planned sync flow

```
MT5 terminal ─▶ Python/MQL5 bridge ─▶ POST /api/v1/sync/{account}  (token auth, HTTPS)
                                       │
                                       ▼
                     SyncService (DB transaction)
                     upsert by (trading_account_id, broker_ticket / deal_id)
                     → unique index guarantees no duplicates on re-sync
```

CSV import feeds the same `SyncService`, so duplicate prevention and calculations are identical for every source.

## 5. Financial data rules

- Money, prices, lots, commissions and swaps use `DECIMAL` columns (e.g. `DECIMAL(20,2)` for account currency, `DECIMAL(20,8)` for prices/volumes).
- Calculations operate on decimal strings or integer minor units, never floats; formatting (`App\Support\Money`) is display-only.
- Every metric shown in the UI is derived from stored records; when no records exist the UI shows an empty state.
- Multi-step writes (sync batches, imports) run inside DB transactions.
- Financial calculations are covered by unit tests with edge cases (zero trades, all losses, partial closes, currency differences).

## 6. Security baseline

- `SecurityHeaders` middleware: `X-Content-Type-Options`, `X-Frame-Options`, `Referrer-Policy`, `Permissions-Policy`, HSTS on HTTPS.
- CSRF on all web forms (Laravel default), Livewire request checksums.
- Fonts are self-hosted (`@fontsource-variable/inter`): no third-party font requests.
- Secrets live only in `.env`; `.env` is git-ignored.
