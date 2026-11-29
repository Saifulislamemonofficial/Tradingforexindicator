# TradePilot

**Multi-Broker Trading Journal, Risk Management System & AI Trading Coach** for forex, gold, crypto and other financial-market traders.

TradePilot is a multi-tenant SaaS built with Laravel 12, Livewire 3, Tailwind CSS 4, Alpine.js and Chart.js. Broker data arrives through a read-only MT5 integration (Exness, XM and other MT5 brokers), an optional Exness proprietary API connector, or CSV import.

> **Status:** Phase 9 (Free/Pro/Premium plans, offline billing verified by an admin, admin panel) is complete. See [DEVELOPMENT_PROGRESS.md](DEVELOPMENT_PROGRESS.md).

## Requirements

| Tool | Version |
|---|---|
| PHP | 8.2+ (tested on 8.3) with `pdo_mysql`, `mbstring`, `intl` |
| Composer | 2.x |
| Node.js | 20+ (tested on 22) |
| MySQL | 8.0+ (MariaDB 10.11 also verified) |

## Local setup

```bash
git clone https://github.com/Saifulislamemonofficial/Tradingforexindicator.git tradepilot
cd tradepilot

composer install
npm install

cp .env.example .env
php artisan key:generate

# Create the MySQL database and user referenced in .env, then:
php artisan migrate --seed   # brokers + demo data (demo data is skipped in production)

npm run build          # or: npm run dev (Vite hot reload)
php artisan serve      # http://127.0.0.1:8000
```

Demo login (local only): `demo@tradepilot.test` / `DemoTrader2026`. Emails go to the log (`MAIL_MAILER=log`), so verification and reset links appear in `storage/logs/laravel.log`.

`composer run dev` starts the PHP server, queue worker, log viewer and Vite together.

## Useful commands

```bash
php artisan test       # full test suite (SQLite in-memory)
vendor/bin/pint        # code style
npm run build          # production assets
```

In `local`/`testing` environments, `/styleguide` shows every reusable UI component and a Chart.js preview.

## Documentation

- [DEVELOPMENT_PROGRESS.md](DEVELOPMENT_PROGRESS.md): phase-by-phase progress log
- [docs/ARCHITECTURE.md](docs/ARCHITECTURE.md): architecture, tenancy and broker-integration rules
- [docs/DATABASE.md](docs/DATABASE.md): schema, relationships, seeding
- [docs/BROKER_CONNECTORS.md](docs/BROKER_CONNECTORS.md): connector interface, MT5/CSV/Exness API rules
- [docs/ANALYTICS.md](docs/ANALYTICS.md): dashboard metrics, charts and definitions
- [docs/PSYCHOLOGY_AND_STRATEGIES.md](docs/PSYCHOLOGY_AND_STRATEGIES.md): psychology journal, strategy management and their statistics
- [docs/AI_COACH.md](docs/AI_COACH.md): AI trading coach, grounding checks, usage limits and provider setup
- [docs/BILLING.md](docs/BILLING.md): plans, limits, offline payments, invoices and the admin panel
- [docs/DEPLOYMENT.md](docs/DEPLOYMENT.md): production server setup, deploys, backups and restore, security checklist
- [docs/GROWTH.md](docs/GROWTH.md): landing and pricing, coupons, referrals, support, feedback, emails and business analytics
- [docs/IMPORT_EXPORT.md](docs/IMPORT_EXPORT.md): CSV import wizard, duplicate rules, exports and screenshots
- [docs/MT5_SYNC.md](docs/MT5_SYNC.md): MT5 bridge API, deal normalisation, CSV import
- [docs/TRADE_JOURNAL.md](docs/TRADE_JOURNAL.md): journal, instrument specs and calculation formulas
- [docs/UI_COMPONENTS.md](docs/UI_COMPONENTS.md): Blade component reference, theming and charts

## Non-negotiable product rules

- Broker integrations are **read-only**. TradePilot never places or closes trades.
- Broker trading passwords are **never** stored in Laravel.
- Exness and XM MT5 accounts use the **same** reusable MT5 integration. The Exness proprietary API is a separate optional connector. No XM public API is assumed.
- CSV import is available for every broker.
- No fake statistics: every figure is calculated from the user's own database records, using `DECIMAL` columns for money.
