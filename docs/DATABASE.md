# Database Schema

MySQL 8 (MariaDB 10.11 verified). All money/price/volume values are `DECIMAL`. Every tenant table has an indexed `user_id` foreign key with `ON DELETE CASCADE`, so deleting a user removes all of their data.

## Entity relationships

```
users ─┬─< trading_accounts >── brokers (global catalogue)
       │        │
       │        ├─< trades >──┬─< trade_screenshots
       │        │             └─< trading_notes
       │        ├─< trading_sessions (nullable FK)
       │        └── risk_settings (per-account override)
       ├─< trading_strategies ─< trades (nullable FK, SET NULL)
       ├─< trading_sessions ─< trades (nullable FK, SET NULL)
       ├─< trading_notes (standalone or linked to trade/session)
       ├─< risk_settings (one default row with trading_account_id = NULL)
       ├─< subscriptions (current = latest active/trialing)
       └─< activity_logs (append-only audit trail)
```

## Tables

| Table | Purpose | Key constraints |
|---|---|---|
| `users` | Accounts + profile (timezone, base currency, theme, `is_admin`, last login) | `email` unique |
| `brokers` | Exness, XM, Other MT5. Capability flags `supports_mt5`, `supports_proprietary_api`, `supports_csv` | `slug` unique; `RESTRICT` delete while accounts use it |
| `trading_accounts` | Broker account: number, server, platform, connector, type, currency, leverage, balances, hashed sync token | unique (`user_id`, `broker_id`, `account_number`, `server`); `sync_token_hash` unique; soft deletes; **no password column** |
| `trades` | Positions: ticket, symbol, direction, volume, prices, SL/TP, times, commission, swap, profit, `net_profit`, risk, rating, emotion, tags; journal fields `instrument_id`, `asset_class`, `conversion_rate`, `r_multiple`, `pips`, `entry_reason`, `exit_reason`, `mistakes`, `lessons_learned`, `personal_notes`; psychology fields `emotion_after`, `confidence` (1–10), `followed_plan`, `mistake_tags` (JSON) | **unique (`trading_account_id`, `broker_ticket`)** for sync duplicate prevention; indexes on (`user_id`, `closed_at`/`symbol`/`status`) |
| `instruments` | Contract specs (contract size, pip size, currencies, digits). `user_id` NULL = global default, otherwise a private override | unique (`user_id`, `symbol`); trades may only reference global or own rows (model rule) |
| `broker_sync_runs` | One bridge push or CSV import: counts, warnings, status | index (`trading_account_id`, `started_at`) |
| `broker_raw_deals` | MT5 deals exactly as received (JSON payload + typed columns) | **unique (`trading_account_id`, `deal_ticket`)** |
| `broker_import_rows` | CSV rows as uploaded, with outcome | cascade with run |
| `trade_screenshots` | Private-disk chart images | cascade with trade |
| `trading_strategies` | Named playbooks: description, timeframe, symbols, entry/exit/risk rules, `is_active` (archive), soft deletes | unique (`user_id`, `name`), deleted names included |
| `trading_sessions` | A sitting at the charts: plan, review, mood, discipline | index (`user_id`, `session_date`) |
| `trading_notes` | Lessons, mistakes, ideas, reviews | trade FK cascade, session FK set null |
| `risk_settings` | Risk % per trade, daily/weekly loss, drawdown, max trades, min R:R | one default per user (model rule) + unique (`user_id`, `trading_account_id`) |
| `subscriptions` | Plan (free/pro/elite), status, cycle, price, period, provider ids | `provider_subscription_id` unique |
| `activity_logs` | Security/audit events with IP and user agent | immutable; secrets redacted |

## Calculation rules

- `trades.net_profit = profit + commission + swap`, recalculated on every save with exact decimal arithmetic (`App\Support\Decimal`, integer minor units, no floats). `r_multiple = net_profit / risk_amount` for closed trades. Gross profit, risk and pips come from `TradeCalculator` (see `docs/TRADE_JOURNAL.md`).
- Demo balances: `current_balance = initial_balance + Σ net_profit(closed)`, `current_equity = current_balance + Σ net_profit(open)` (verified by `DemoSeederTest`).

## Seeding

```bash
php artisan migrate:fresh --seed
```

- `BrokerSeeder` (all environments, idempotent).
- `DemoDataSeeder` (never in production): `demo@tradepilot.test` / `DemoTrader2026` (Pro plan, Exness live + XM demo, ~90 trades over 45 sessions, notes, screenshots, risk rules) and `sarah@tradepilot.test` / `DemoTrader2026` (Free plan) for isolation checks. Trade P&L is derived from price move × contract size × lots.
