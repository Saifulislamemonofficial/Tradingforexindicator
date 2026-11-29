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

Model: **single database, row-level tenancy by `user_id`**. Implemented in Phase 2, layered so a single mistake cannot leak data:

1. Every tenant table has an indexed `user_id` FK (`ON DELETE CASCADE`). See [DATABASE.md](DATABASE.md).
2. `App\Models\Concerns\BelongsToUser`:
   - global scope `OwnedByAuthenticatedUserScope` (`where user_id = auth()->id()`) whenever a user is logged in;
   - fills `user_id` from the logged-in user on create and **refuses** to create a row without an owner;
   - forbids changing `user_id` after creation;
   - checks every tenant foreign key (`tenantRelations()`) points to a row owned by the same user, so a trade cannot reference another user's account, strategy or session.
   - `user_id` is never mass assignable.
   - Jobs/console code (no logged-in user) must use `->ownedBy($user)` explicitly.
3. Policies (`App\Policies\OwnedResourcePolicy` + one per model) check ownership on view/update/delete independently of the scope. Brokers: admin-only writes. Subscriptions/activity logs: read-only.
4. URL keys are ULIDs (`public_id`, `HasPublicId`), never sequential IDs.
5. Screenshots live on the private `local` disk under `users/{id}/screenshots`.
6. `tests/Feature/Tenancy/TenantIsolationTest.php` covers every tenant model.

## 3a. Authentication

Custom Livewire screens (consistent with the app design): register, login (5 attempts/min per email+IP), logout (POST), email verification (signed link, throttled, `MustVerifyEmail`), forgot/reset password (no account enumeration), profile (name, email with re-verification, timezone, base currency), password change (signs out other devices), account deletion (password confirmation, cascades all data). App routes require `auth`, `auth.session` and `verified`. Password rule: min 10, mixed case, letters, numbers, plus breach check in production. Auth events are written to `activity_logs`; new users get a Free subscription and default risk settings (`App\Actions\ProvisionNewUser`).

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
