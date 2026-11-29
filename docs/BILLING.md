# Plans, billing and admin panel (Phase 9)

## Plans

Three plans: **Free**, **Pro** and **Premium** (`plans` table). Defaults come from
`config/tradepilot.php` (`plans`); after installation an administrator edits names, prices
(monthly, yearly, currency), limits and the feature list in **/admin/plans**.

| Limit key | Used by |
|-----------|---------|
| `trading_accounts` | `TradingAccountPolicy::create` |
| `screenshots_per_trade` | trade page upload and `TradeJournalService::storeScreenshot` |
| `ai_reviews_per_month` | AI coach (Phase 11) |

`null` means unlimited. `User::planLimit($key)` reads the limit of the user's current plan
(Free if none). Lowering a limit never deletes data: existing records stay, creating new ones
is blocked until the user is under the limit again.

## Subscription states

| Status | Meaning |
|--------|---------|
| `active` | Plan in force until `current_period_end` (null for Free) |
| `canceled` | Replaced by another plan or ended by an admin |
| `expired` | Paid period ended more than `BILLING_GRACE_DAYS` (default 3) ago; the user is back on Free |

The current subscription is the latest `active`/`trialing` row (`User::subscription`). Plans do
not renew automatically: the customer pays again to extend. `tradepilot:expire-subscriptions`
(scheduled hourly) moves lapsed plans to `expired` and gives the user a Free subscription.

## Offline payments (the active provider)

1. The customer opens **Plan & billing** (`/billing`), picks a plan and cycle, and goes to
   `/billing/pay/{plan}`. The page shows the amount (the plan price, never typed by the
   customer) and the enabled payment methods with the account numbers an admin configured.
2. After paying by bKash, Nagad or bank transfer, the customer enters the transaction ID, the
   payment date, optionally the sender number, a note and a receipt (JPG/PNG/WebP/PDF, 5 MB,
   private disk). This creates a `payment_requests` row with status `pending`. **Nothing else
   changes.**
3. An admin opens **/admin/payments**, checks the transaction in the real statement, ticks
   "I found this transaction…" and approves, or rejects with a reason the customer can see.
4. Approval runs `SubscriptionManager::approve()` in one DB transaction with a row lock:
   - same plan still running → the period is extended from the current end date;
   - otherwise the new plan starts now (no proration) and other active subscriptions close;
   - a paid `invoices` row is written (number `TP-YYYY-NNNNNN`) and linked to the request.

Safeguards: a transaction ID (normalised: spaces removed, upper case) can be pending or
approved only once per method, across all users; at most 3 pending requests per user;
10 submissions per hour; payment date not in the future and not older than 60 days; a request
can be reviewed once; only admins can approve (checked in the service, not only the UI).
Customers can cancel their own pending request (the receipt file is deleted).

**Payment confirmation is never automatic.** Returning from the payment page, or submitting a
transaction ID, never activates a plan.

### Complimentary plans

An admin can give a paid plan for free until a date (user page in the admin area). It is stored
with `provider = complimentary` and `price = 0`, creates no invoice and is excluded from
revenue, MRR and paying-customer counts.

## Adding an online provider later

`App\Services\Billing\Contracts\PaymentProvider` is the driver interface;
`BillingManager` resolves the driver named by `BILLING_PROVIDER` (default `offline`).
For Paddle, Stripe, SSLCommerz etc.:

1. Implement `PaymentProvider` (`checkoutUrl()` creates the provider checkout).
2. Add a webhook route that **verifies the provider signature** and is idempotent (store the
   provider event id with a unique index).
3. On a verified "payment completed" event, call `SubscriptionManager::activatePaidPlan()`
   with the provider name and the provider's transaction id (unique per provider on invoices).
4. Never activate from the browser return URL.

## Admin panel (`/admin`)

Access: `users.is_admin = true` (grant with `php artisan tradepilot:make-admin you@example.com`,
revoke with `--revoke`). Non-admins get 404. The password must be re-entered every
`AUTH_PASSWORD_TIMEOUT` seconds (3 hours by default). Every Livewire request re-checks admin
access (`RequiresAdmin` trait + persistent middleware). Every admin action is written to
`activity_logs` (`admin.*` events).

| Page | What it does |
|------|--------------|
| Overview | Users, new users (30 days), paying customers, MRR, revenue this/last month, revenue by month chart, users per plan, latest payments and sign-ups |
| Payments | Verification queue with filters and search; approve / reject; receipt viewer |
| Users | Search and filter by plan or status; user page with plan history, payments, invoices, counts of accounts and trades (no trade contents), suspend/restore, complimentary plans, end subscription |
| Subscriptions | All subscriptions by status, plan, source; plans ending within 7 days |
| Plans | Edit prices, currency, limits, features, availability (Free must cost 0 and stay active) |
| Revenue | Paid invoices for a date range per currency and plan, 12-month chart, invoice list, CSV export |
| Platform settings | Registration on/off, support email, announcement banner, offline payment methods (number/account and instructions; a method can only be enabled with details filled in) |

### Metric definitions

- **Revenue**: sum of `invoices.total` with status `paid` and `paid_at` in the period, per currency.
- **MRR**: running paid (non-complimentary) subscriptions with `current_period_end` in the future;
  monthly price, or yearly price ÷ 12, per currency, exact decimals.
- **Paying customers**: distinct users with such a subscription.
- **Users per plan**: each user's current subscription; users without one count as Free.

### Suspension

A suspended user is signed out on the next request (`EnsureUserIsNotSuspended`), cannot log in,
and their MT5 bridge tokens stop working. Data is kept. Admin accounts cannot be suspended from
the panel.
