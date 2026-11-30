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

- No authentication yet (resolved in Phase 2).
- Theme preference is per-device (localStorage) until user profiles exist.
- Disabled sidebar items and dashboard buttons are placeholders for later phases.

## Phase 2: Database architecture and authentication ✅ Completed (2026-11-29)

### Delivered

- [x] Migrations, models, factories and relationships for: users (profile fields), brokers, trading accounts, trades, trade screenshots, trading strategies, trading notes, trading sessions, risk settings, subscriptions, activity logs. Schema in `docs/DATABASE.md`.
- [x] Proper foreign keys (cascade / set null / restrict chosen per relation) and indexes; unique broker ticket per account for duplicate prevention.
- [x] `DECIMAL` for all money, prices and volumes; `App\Support\Decimal` for exact arithmetic (bcmath not required); `trades.net_profit` auto-calculated.
- [x] Multi-tenant isolation: `BelongsToUser` trait (global scope, owner auto-fill, immutable owner, cross-tenant FK guard), ULID route keys, policies for every model (`OwnedResourcePolicy`), plan-based trading-account limit.
- [x] Secure registration and login (rate limiting, session regeneration, strong password rule), logout (POST), email verification (signed + throttled), password reset (no enumeration).
- [x] Profile & settings: profile (email change re-verifies), password change (logs out other devices), appearance, account deletion with password confirmation.
- [x] Activity log of auth/profile events with secret redaction; append-only.
- [x] New-user provisioning: Free subscription + default risk settings.
- [x] Broker rules in the data layer: connector must be supported by the broker (XM can never use the Exness API); sync tokens stored only as SHA-256 hashes; no broker password column anywhere.
- [x] Realistic deterministic demo data (`DemoDataSeeder`): 2 users, Exness/XM accounts, ~115 trades with P&L derived from real contract specs, sessions, strategies, notes, generated chart screenshots, risk overrides, subscriptions, logs. Balances reconcile exactly.
- [x] Dashboard shows tenant-scoped account/trade counts; KPIs remain empty until the analytics phase.
- [x] CI now also runs migrations, seeding and the full suite on MySQL 8.

### Verification

- `php artisan test`: 127 tests, 549 assertions, all passing on SQLite **and** on MariaDB 10.11 (MySQL driver).
- `php artisan migrate:fresh --seed` on MariaDB: OK. Column types confirmed (`decimal(20,2)`, `decimal(20,8)`, `decimal(16,4)`), unique/foreign keys confirmed with `db:table`.
- Tenant isolation tests cover all 8 tenant models plus activity logs (scope, policies, owner immutability, cross-tenant references, mass assignment).
- Browser check: guest redirect to login, demo login, dashboard, settings, logout, mobile register page (no overflow, no console errors).

### Notes

- Mail uses the `log` driver locally; configure SMTP/SES in production `.env`.
- Theme preference is still per device (the `users.theme` column is ready for syncing later).

## Phase 3: Multi-broker account management ✅ Completed (2026-11-29)

### Delivered

- [x] Trading accounts module (`/accounts`): list, add, edit, disconnect, delete, for Exness, XM and generic MT5 brokers; multiple accounts per user (plan limit enforced: Free 1, Pro 5, Elite unlimited).
- [x] Fields: broker, platform (MT4/MT5), nickname, account number, server, currency, account type (Demo/Real), leverage, starting balance, current balance and equity, active flag, connection status, last sync time, trade count.
- [x] `BrokerConnector` interface + `ConnectorRegistry`; `Mt5BridgeConnector` (primary for all MT5 brokers), `CsvImportConnector` (all brokers, only option for MT4), `ExnessApiConnector` (separate, optional, disabled placeholder). Docs: `docs/BROKER_CONNECTORS.md`.
- [x] Connection lifecycle columns (`connection_status`, `bridge_type`, `sync_token_issued_at`, `connected_at`, `disconnected_at`, `last_sync_error`).
- [x] MT5 sync preparation: one-time bridge token (SHA-256 hash only), setup instructions, normalised `AccountSnapshotData`/`TradeData` DTOs, `PullsAccountData` contract, sync endpoint config.
- [x] Disconnect keeps history; delete is a soft delete that revokes the token; re-adding restores the account and its trades.
- [x] No password field anywhere in the account flow (tested); connected MT5 balances cannot be overwritten manually.
- [x] Every account action is authorised by policy and resolved through the tenant scope (foreign accounts are 404).
- [x] Fixed: theme was lost after `wire:navigate` page changes (Phase 1 bug).

### Verification

- 151 tests, 685 assertions passing on SQLite and MariaDB (24 new account/connector tests: creation, validation, MT4/MT5 rules, Exness API gating, duplicates, plan limits, editing, balance locking, isolation, token issuance, disconnect, delete/restore).
- Browser check: account list (desktop and mobile, no overflow), add-account form with MT4 → CSV switching, MT5 token dialog, no console errors.

## Phase 4: Manual trading journal ✅ Completed (2026-11-29)

### Delivered

- [x] Instrument specifications (`/instruments`): contract size, pip size, currencies and digits for Forex, XAUUSD/XAGUSD, Crypto and Indices; per-user overrides; broker suffix resolution (`XAUUSDm`, `EURUSD.r`).
- [x] `TradeCalculator`: gross/net profit, account-currency conversion (direct, inverse, manual cross rate), initial risk from stop loss, R-multiple, pips, planned reward:risk, wrong-side SL/TP warnings. Exact decimal maths (`brick/math`).
- [x] Journal (`/journal`): create, view, edit, delete; fields for account, broker, symbol, asset class, side, entry/exit time and price, SL, TP, volume, gross profit, commission, swap, net profit, initial risk, R-multiple, status, strategy (or new strategy inline), entry reason, exit reason, emotional state, rating, tags, mistakes, lessons learned, personal notes.
- [x] Live "Calculated" panel while typing; broker-reported gross profit and manual risk overrides.
- [x] Screenshots on private storage, owner-only route, plan limits, rolled back with a failed save.
- [x] Search, 10 filters, sortable columns (whitelisted), pagination, filters in the URL.
- [x] Demo data now links trades to instruments with asset class, pips and reasons.
- [x] Docs: `docs/TRADE_JOURNAL.md` (formulas and rules).
- [x] Fixed during testing: exit-before-entry validation was not applied; instrument overrides failed on save (mass assignment); journal list sort headers broke Blade compilation.

### Verification

- 204 tests, 928 assertions passing on SQLite and MariaDB (31 calculator tests with hand-worked values, 22 journal tests: CRUD, validation, timezone, unknown symbol, cross-rate requirement, overrides, duplicates, screenshots, plan limit, filters/search/pagination, isolation).
- Browser check: journal list, add-trade form with live preview (+$248.60 matches the test), trade details and instruments, on desktop (dark) and mobile (light); no horizontal overflow, no console errors.

## Phase 5: Read-only MT5 integration and CSV import ✅ Completed (2026-11-29)

### Delivered

- [x] Sync REST API (`/api/v1/sync`, `/status`, `/error`): per-account bearer token on every request (SHA-256 stored), HTTPS enforcement, per-IP and per-account rate limits, login/server match check, atomic pushes, no endpoint can trade.
- [x] Raw data kept separate: `broker_raw_deals` (unique per account + deal ticket), `broker_import_rows`; normalised `trades` rebuilt by `PositionBuilder`.
- [x] Accuracy: multiple deals per position (weighted entry/exit), partial closes (`closed_volume`, stays open until fully closed), commission + fees + swap summed, broker symbol mapping, server time → UTC, missing opening deals reported and resolved later, open-position snapshots, cross-pair risk from the broker's implied rate, journal notes preserved, deleted trades not resurrected.
- [x] Sync log: `broker_sync_runs` with counts, warnings and errors; connection status, last sync, last contact, "Not reporting" after 15 minutes, last error.
- [x] Manual **Sync now** (bridge polls status) and automatic sync (bridge interval).
- [x] Python MetaTrader5 service (`bridge/python`): token in Windows Credential Manager, HTTPS only, incremental sync, server time-zone detection, batching, error reporting.
- [x] MQL5 EA exporter (`bridge/mql5/TradePilotExporter.mq5`).
- [x] CSV import for all brokers (template + MT5 report Positions table), duplicate-safe re-imports, per-row outcomes.
- [x] Exness proprietary API checked against official docs: needs full KYC and Key Management keys; no documented read-only scope, so the connector stays disabled and separate (`docs/BROKER_CONNECTORS.md`).
- [x] Docs: `docs/MT5_SYNC.md`, `bridge/README.md`.

### Verification

- 237 PHP tests passing on SQLite and MariaDB (22 sync API tests: duplicates, partial closes, missing deals, snapshots, connection failures, login mismatch, invalid payloads, rate limits, token revocation, cross-account/user isolation; 11 CSV/sync page tests).
- 11 Python bridge tests (mapping, decimals, time zone, HTTPS, batching, no trading calls).
- End-to-end: the Python bridge (with a simulated terminal) pushed to the running app; trades and balances matched, a second push skipped all duplicates, a bad token was refused.
- Not verifiable in this environment: a real Windows MetaTrader 5 terminal and MetaEditor compile of the EA.

## Phase 6: Performance dashboard ✅ Completed (2026-11-29)

### Delivered

- [x] `PerformanceAnalytics` + `TradeStats`: total/winning/losing/breakeven trades, win rate, gross profit and loss, net profit, profit factor, average R, max drawdown (amount and %), current equity, average win and loss. Exact decimal maths, closed trades only.
- [x] 10 charts: equity curve, daily P&L, monthly P&L, win rate, symbol, broker, trading session, buy vs sell, strategy, drawdown.
- [x] Filters: broker, account, date range, symbol, session, strategy (URL-bound), plus a currency selector so different account currencies are never summed.
- [x] Exness vs XM (any broker) comparison table, independent of the broker filter.
- [x] Chart layer: money/percent formatting, compact axis ticks, tooltips with trade count and win rate, CVD-validated P&L colours, charts re-created on filter change.
- [x] Fixed: Chart.js instance kept outside Alpine's reactive proxy (it crashed when a chart was replaced).
- [x] Docs: `docs/ANALYTICS.md`.

### Verification

- 250 tests passing on SQLite and MariaDB (13 new analytics tests with hand-worked values: definitions, empty sets, decimal precision, drawdown, every chart series, filters, time zones, prior-period equity, currency separation, broker comparison, isolation, page rendering).
- Browser check on desktop (dark) and mobile (light): 10 charts render, broker filter updates KPIs and charts, no horizontal overflow, no console errors.

## Phase 7: Psychology journal and strategies ✅ Completed (2026-11-29)

### Delivered

- [x] Psychology journal per trade: emotion before entry, emotion after exit, confidence (1–10), "followed the plan?", 12 structured mistake tags (`TradingMistake`), execution rating, plus the existing entry reason, exit reason, mistake details, lessons learned and notes.
- [x] Review page (`/journal/{trade}/review`) edits only journal fields, so MT5 and CSV trades can be journaled without touching broker data. The full edit form now redirects synced/imported trades there (it used to recalculate their P&L from instrument specs).
- [x] Psychology page (`/psychology`): coverage, plan adherence, net P&L of trades with mistakes, confidence on wins vs losses; charts by emotion, plan adherence, confidence band, mistakes vs clean trades; tables for mistakes (costliest first), emotion after exit, emotion before entry and rating; recent lessons; trades waiting for review.
- [x] Strategy management (`/strategies`): create, edit, archive/activate, soft delete and restore, with description, timeframe, symbols, entry/exit/risk rules. Archived strategies are hidden when journaling; deleted ones keep their trades' history.
- [x] Strategy-wise statistics: trades, win rate, profit factor, net P&L and average R per strategy (and "No strategy"), with account, date and currency filters; strategy detail page with the dashboard KPIs, equity curve, monthly, symbol, session and direction charts.
- [x] Shared trade selection (`PerformanceAnalytics::selection`) so the dashboard, psychology and strategy pages count the same trades; KPI tiles extracted to `KpiTiles`.
- [x] Fixed: creating a strategy inline with the name of a deleted strategy failed on the unique index; it now restores that strategy. Navigation highlights a section on its child pages.
- [x] Docs: `docs/PSYCHOLOGY_AND_STRATEGIES.md`.

### Verification

- 273 tests passing on SQLite and MariaDB (23 new: psychology statistics with hand-worked values, empty states, filters and isolation; strategy metrics by hand, CRUD, validation, archive/delete/restore, inline restore, tenancy; review page keeps broker data, validation, synced-trade redirect, re-sync keeps psychology).
- Browser check on desktop (dark) and mobile (light): psychology, strategies, strategy detail and review pages; saving a review updates the trade page; no horizontal overflow, no console errors.

## Phase 8: Import and export ✅ Completed (2026-11-29)

### Delivered

- [x] CSV import wizard (`/import`): upload → column mapping → preview with validation → confirm → report. Header row and mapping auto-detected, editable; date format and decimal-comma options; time-zone offset; mapping remembered per layout. Extends the Phase 5 importer (the quick import uses the same code).
- [x] Duplicate detection: ticket already on the account (incl. deleted), repeated ticket in the file, content match (symbol, direction, open time, volume) against existing trades and within the file; stable generated tickets when the file has none.
- [x] Error reporting: per-row status and message in the preview and in a downloadable row report CSV for every run; all-or-nothing transaction on import.
- [x] Exports (`/reports`): trades CSV (re-importable, Excel-friendly, formula-injection safe), Excel workbook (.xlsx, 6 sheets, numeric cells) and PDF performance report (KPIs, equity curve, monthly, strategies, symbols, best/worst, psychology). Same numbers as the dashboard; rate limited and activity-logged.
- [x] Screenshot management: multi-upload with plan limit, before/during/after labels, captions, download and delete on the trade page; `/screenshots` gallery with filters and storage total.
- [x] Fixed: times without seconds (e.g. `2026.11.20 09:15`) failed in the Phase 5 CSV import under Carbon 3; trade page showed source as "Mt5".
- [x] Daily `tradepilot:prune-imports` removes abandoned uploads.
- [x] Docs: `docs/IMPORT_EXPORT.md`.

### Verification

- 292 tests passing on SQLite and MariaDB (20 new: wizard mapping/preview/import with hand-checked totals, decimal commas and date formats, all duplicate types, re-import of an export, tenancy; CSV/XLSX/PDF exports and their totals, formula escaping, filters, isolation; screenshot upload limit, captions, delete, download, isolation).
- Browser check on desktop (dark) and mobile (light): full wizard run, CSV/XLSX/PDF downloads, screenshot upload, gallery; no horizontal overflow and no console errors. Found and fixed a bug where the wizard's Continue button did nothing in the browser (action name clashed with Livewire's built-in `upload`).

## Phase 9: SaaS plans, offline billing and admin panel ✅ Completed (2026-11-29)

### Delivered

- [x] Plans Free / Pro / Premium ("Elite" renamed) in a `plans` table: prices, currency, limits and features editable by admins; limits enforced from the database (`User::planLimit`).
- [x] Subscription status (active / canceled / expired), manual renewal that extends from the current end date, grace period and hourly `tradepilot:expire-subscriptions` fallback to Free.
- [x] Offline payments (owner's choice): customer pays by bKash / Nagad / bank, submits transaction ID (+ optional receipt); admin verifies and approves, which writes the paid invoice and activates the plan. Never automatic. Duplicate transaction IDs blocked across users, row locks, rate limits.
- [x] Billing history: invoices (`TP-YYYY-NNNNNN`) on `/billing` with a printable receipt; pending/rejected payments with the reason.
- [x] Payment provider architecture: `PaymentProvider` interface + `BillingManager`; rules for adding verified-webhook online providers later (`docs/BILLING.md`).
- [x] Secure admin area (`/admin`): admin-only (404 for others), password re-confirmation, re-checked on every Livewire request, all actions audit-logged. Overview (users, paying customers, MRR, revenue, chart, plan mix), payments queue, users (suspend/restore, complimentary plans, end subscription), subscriptions, plans, revenue (+ CSV export), platform settings (registration, support email, announcement, payment methods).
- [x] User suspension: signed out on next request, login and MT5 sync blocked, data kept.
- [x] Fixed: `User::subscription` returned null when an admin looked at another user (tenant scope inside the relation).
- [x] Docs: `docs/BILLING.md`; `docs/DATABASE.md` updated.

### Verification

- 306 tests passing on SQLite and MariaDB (14 new: offline payment flow with exact amounts, periods and month-end handling, renewal/upgrade, duplicates and validation, cancel, expiry with grace; admin access and password confirmation, approve/reject queue, exact revenue/MRR/plan-mix figures and CSV export, plan editing and limit enforcement, suspension, complimentary plans, platform settings).
- Browser check on desktop (dark) and mobile (light): billing, payment page and submission, admin password confirmation, overview, payments approval, users, user page, subscriptions, plans editor, revenue, settings; no horizontal overflow, no console errors.

## Phase 11: AI trading coach ✅ Completed (2026-11-29)

### Delivered

- [x] Weekly and monthly coach reports per account currency, from the user's own closed trades (`/coach`, `/coach/{report}`).
- [x] Analysis (`CoachAnalyzer`): summary and change versus the previous period, streaks, recurring mistakes, plan adherence, strategy / session / symbol / weekday performance, overtrading (risk rule or typical day), revenge trading (trades within 30 minutes of a loss, larger volume), trades without a stop loss, journal coverage.
- [x] Rule-based findings and actionable suggestions that work on every plan and without an AI key.
- [x] Configurable AI provider (`CoachModel` interface; Anthropic driver on the official PHP SDK with structured output; `none` driver). Only computed facts are sent.
- [x] Guard against fabrication: every number in the AI text must exist in the facts, profit promises are rejected, one retry, then fallback to the rule-based findings.
- [x] Usage limits: plan `ai_reviews_per_month` counted per calendar month with row-locked reservations (failed or rejected calls not counted), 10 generations per hour, usage shown on `/coach` and `/billing`.
- [x] Queued generation with a polling loading state, failure state, regenerate and delete.
- [x] Docs: `docs/AI_COACH.md`; `.env.example` AI settings.

### Verification

- 329 tests passing on SQLite and MariaDB (23 new: analyzer numbers worked out by hand, insights, AI flow with a fake model including limits, rejected numbers and promises, provider errors, pages, tenancy, and the Anthropic driver against a mocked HTTP transport).
- Browser check on desktop (dark) and mobile (light): coach page, report generation through the real queue worker, report page; no horizontal overflow, no console errors. Without an API key the report shows the findings-only notice as designed.

## Phase 12: Commercial launch and growth ✅ Completed (2026-11-29)

### Delivered

- [x] Public landing page (`/`) and pricing page (`/pricing`) with plan prices from the database, FAQ and risk warning; mobile menu; no fake statistics or profit promises.
- [x] Coupons: admin management, checkout code entry with exact discount maths, reserve / redeem / release lifecycle tied to the offline payment review, discount on the invoice.
- [x] Referral programme: personal link and cookie, attribution at registration, commissions created only from admin-approved paid invoices, hold period, admin approval, void and manual payout with reference.
- [x] Support tickets for customers and staff, with priorities, first-response tracking and email notifications.
- [x] Feedback and feature-request board with one vote per user, statuses and public admin responses.
- [x] Email notifications for payments, renewal reminders (7 and 1 days, deduplicated, opt-out in profile), expiry, tickets, feedback and commissions.
- [x] Business analytics: monthly sign-ups, activation, conversion, paying customers, churn, revenue and discounts per currency; funnel; MRR and ARPPU; coupon, referral, support and feedback stats.
- [x] Docs: `docs/GROWTH.md`; DATABASE.md tables; `.env.example` referral settings.

### Verification

- 366 tests passing on SQLite and MariaDB (37 new in `tests/Feature/Growth`: coupon maths, limits and lifecycle; referral attribution, commission only on approval, window, hold, payout minimum, admin-only actions; ticket privacy and staff notifications; vote counts; renewal reminder timing, dedupe and skips; every email renders; analytics numbers worked out by hand; public pages and admin access).
- Fixed during testing: feedback vote counts could stay stale when the same item was toggled from an older in-memory model.
- Browser check on desktop (dark) and mobile (light): landing, pricing, referrals, support list and ticket, feedback, payment with coupon, profile emails setting, admin analytics, coupons, referrals, support and feedback; no horizontal overflow, no console errors.

## Phase 10: Final testing and deployment ✅ Completed (2026-11-29)

### Delivered

- [x] Route sweep tests: every route that takes a record is checked against another user (404/403) and fails the build if a new one is not covered; every app route needs a login; every admin route is 404 for customers; unverified users are kept out; sync API rejects missing or wrong tokens.
- [x] Financial consistency tests on the demo data: dashboard totals, gross profit/loss, monthly and daily charts, every breakdown (symbol, broker, session, direction, strategy), equity curve and the CSV export all equal the database totals.
- [x] Security fixes: Laravel's built-in `/storage/{path}` route for the private disk is switched off (private files only through authorised controllers); the journal page size can no longer be changed from the browser; HTTPS links forced in production; configurable trusted proxies.
- [x] `php artisan tradepilot:production-check`: 16 pre-launch checks (debug off, HTTPS, secure cookies, MySQL, queue, real mail, log level, no demo users, an admin, support email, payment method, writable storage). Used by the deploy script.
- [x] Database: indexes on `users.created_at` and `subscriptions (status, current_period_end)`; all migrations roll back and re-run cleanly on MariaDB. Lazy loading stays forbidden outside production (`Model::shouldBeStrict`), which blocks N+1 queries in tests.
- [x] Deployment: `docs/DEPLOYMENT.md` (server setup, env settings, updates and rollback, backups and restore, scheduler and worker, monitoring, security checklist), `.env.production.example`, `deploy/` (nginx, supervisor, crontab, `deploy.sh`, `backup.sh`).

### Verification

- 377 tests passing on SQLite and MariaDB (11 new). Pint clean, assets build.
- Responsive sweep: 136 page views (every page as guest, customer and admin, plus detail pages) on desktop dark 1440 px and iPhone SE light 375 px: no error status, no horizontal overflow, no console errors.

## Phase 13: Market analysis and trade ideas ✅ Completed (2026-11-30)

Decision support, not a signal service: TradePilot never places trades and never claims accuracy.

### Delivered

- [x] Price data without any paid API: the MT5 bridge (Python 1.1) and EA (1.1) send closed candles for symbols/timeframes the user picks per MT5 account (`POST /api/v1/market/candles`, same token and limits); CSV upload (MT5 export or generic) for every broker.
- [x] `market_candles` table (upsert per bar, newest 3,000 kept, tenant-scoped) and `trading_accounts.market_watchlist`.
- [x] Analysis engine (`App\Services\MarketAnalysis`): ATR, swings, support/resistance zones with touch counts, breakout / retest held / failed breakout history per zone, trend with four visible votes, sensitivity setting.
- [x] Rule-based ideas (breakout retest, level bounce) with entry, stop beyond the zone, targets at the next zones, reward:risk against the user's own minimum, and pass/fail checks; honest "no idea right now" state.
- [x] TP / SL / lot size planner with exact decimal maths (lots rounded down, min lot and cross-pair rate handling), level buttons, "Plan this idea", prefilled "Record in journal" (open trade).
- [x] `/analysis` page: SVG candlestick chart with zones and event markers, levels table, events timeline, permanent disclaimer, data source cards. Sidebar item.
- [x] Docs: `docs/MARKET_ANALYSIS.md`; MT5_SYNC, DATABASE and bridge README updated.

### Verification

- 424 PHP tests passing on SQLite and MariaDB (47 new: indicators, swings, zones, breakouts/retests/failed breakouts, full analysis of two hand-designed candle fixtures, position sizing worked out by hand, CSV formats, candle API, page, tenancy, journal prefill); 14 Python bridge tests. Pint clean, assets build. Migration rolls back cleanly on MariaDB.
- Browser check on desktop (dark, 1440 px) and iPhone SE (light): analysis page with chart, levels, idea, planner; no horizontal page overflow, no console errors.

### Limits (by design)

- Ideas use fixed rules on past prices; they are not backtested and no success rate is shown.
- The analysis needs at least 50 closed candles of the chosen series.

## Remaining work (awaiting phase commands)

Suggested order, to be confirmed by the product owner:

- [ ] Optional Exness proprietary API connector (only if a read-only key scope is confirmed)
- [ ] Risk manager (position sizing, daily/weekly loss limits, rule alerts)
