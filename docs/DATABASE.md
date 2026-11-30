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
       ├─< payment_requests (offline payments) ──> invoices
       ├─< invoices (billing history)
       └─< activity_logs (append-only audit trail)
```

## Tables

| Table | Purpose | Key constraints |
|---|---|---|
| `users` | Accounts + profile (timezone, base currency, theme, `is_admin`, `suspended_at`/`suspension_reason`, last login), `referral_code`, `referred_by`/`referred_at`, `product_emails` opt-out | `email` unique; `referral_code` unique |
| `brokers` | Exness, XM, Other MT5. Capability flags `supports_mt5`, `supports_proprietary_api`, `supports_csv` | `slug` unique; `RESTRICT` delete while accounts use it |
| `trading_accounts` | Broker account: number, server, platform, connector, type, currency, leverage, balances, hashed sync token | unique (`user_id`, `broker_id`, `account_number`, `server`); `sync_token_hash` unique; soft deletes; **no password column**. `market_watchlist` json: symbols/timeframes the bridge sends candles for |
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
| `plans` | Free / Pro / Premium: prices (monthly, yearly, currency), `limits` JSON (null = unlimited), features, `is_active`. Defaults from `config/tradepilot.php`, edited in /admin/plans | `slug` unique |
| `subscriptions` | Plan (free/pro/premium), status, cycle, price paid, period, `provider` (null = Free, `offline`, `complimentary`), `granted_by`, `notes` | index (`status`, `plan`); `provider_subscription_id` unique |
| `payment_requests` | Offline payment the customer reports: plan, cycle, amount (plan price at submission), method, normalised `reference`, sender, `paid_on`, private `proof_path`, status (pending/approved/rejected/canceled), reviewer, `invoice_id`, `list_price`/`discount`/`coupon_id` | index (`method`, `reference`); one pending/approved request per method+reference (service rule, row lock) |
| `invoices` | Billing history, written only for confirmed payments: `number` (TP-YYYY-NNNNNN), totals (DECIMAL) with `discount` and `coupon_code`, period, `paid_at`, provider + `provider_invoice_id` | `number` unique; unique (`provider`, `provider_invoice_id`) |
| `coupons` | Discount codes: percent/fixed, value, currency, plan and cycle restrictions (JSON), total and per-user limits, start/expiry, `is_active` | `code` unique |
| `coupon_redemptions` | Coupon use per payment request: discount, status reserved/redeemed/released, `invoice_id` | `payment_request_id` unique |
| `referral_commissions` | Commission per paid invoice of a referred user: invoice total, rate, amount, status pending/approved/paid/void, `available_at`, payout reference | `invoice_id` unique |
| `support_tickets` / `support_messages` | Customer tickets (ULID, category, priority, status, assignee, first response, closed) and their messages (`is_staff`) | tenant scoped; messages cascade with ticket |
| `feedback_items` / `feedback_votes` | Shared feature-request board (type, status, admin response, `votes_count`) and one vote per user | unique (`feedback_item_id`, `user_id`) |
| `email_log` | Notifications that must go out once (renewal reminders) | unique (`type`, `dedupe_key`) |
| `platform_settings` | Key/value JSON: registration, support email, announcement, payment methods | `key` primary |
| `coach_reports` | AI coach report per period: type (weekly/monthly), start/end, currency, status, `facts`/`insights`/`ai_output` JSON, `ai_status`, provider, model, tokens | unique (`user_id`, `period_type`, `period_start`, `currency`) |
| `ai_usage` | One AI provider call: status (pending/success/failed/rejected), tokens. Only `success` counts towards `ai_reviews_per_month` | index (`user_id`, `created_at`) |
| `activity_logs` | Security/audit events with IP and user agent | immutable; secrets redacted |
| `market_candles` | OHLC bars for market analysis (MT5 bridge or CSV), UTC bar open time, `decimal(20,8)` prices, newest 3,000 kept per series | unique (`user_id`, `symbol`, `timeframe`, `opened_at`) |

## Calculation rules

- `trades.net_profit = profit + commission + swap`, recalculated on every save with exact decimal arithmetic (`App\Support\Decimal`, integer minor units, no floats). `r_multiple = net_profit / risk_amount` for closed trades. Gross profit, risk and pips come from `TradeCalculator` (see `docs/TRADE_JOURNAL.md`).
- Demo balances: `current_balance = initial_balance + Σ net_profit(closed)`, `current_equity = current_balance + Σ net_profit(open)` (verified by `DemoSeederTest`).

## Seeding

```bash
php artisan migrate:fresh --seed
```

- `BrokerSeeder` (all environments, idempotent).
- `DemoDataSeeder` (never in production): `admin@tradepilot.test` / `DemoTrader2026` (administrator), `demo@tradepilot.test` / `DemoTrader2026` (Pro plan bought through an approved offline payment, Exness live + XM demo, ~90 trades over 45 sessions, notes, screenshots, risk rules) and `sarah@tradepilot.test` / `DemoTrader2026` (Free plan, one payment waiting in the admin queue) for isolation checks, referred by demo. Growth demo data: coupon `LAUNCH20`, a support ticket with a staff reply and three feedback items; no referral commission is seeded. Trade P&L is derived from price move × contract size × lots.
