# Commercial launch & growth (Phase 12)

Everything here is built on real database records. No payment, referral or
statistic is ever created by the app on its own: money only moves when an
admin approves a verified offline payment (see [BILLING.md](BILLING.md)).

## Public pages

| URL | What it is |
| --- | --- |
| `/` | Landing page: features, brokers, how it works, plans (prices from the `plans` table), FAQ, risk warning. Signed-in users see "Open dashboard". |
| `/pricing` | Monthly/yearly toggle, plan cards, full limits table, payment FAQ. |
| `/r/{code}` | Referral link: stores the code in the `tp_ref` cookie (30 days) when the code exists, then redirects to `/`. Throttled 60/min. |

The marketing copy makes no profit promises and carries a risk warning in the footer (a test checks this).

## Coupons

- Admins manage coupons in `/admin/coupons`: code, percent (1-99) or fixed amount (with currency), optional plan and billing-cycle restrictions, total and per-user limits, start and expiry dates, active switch.
- The customer enters a code on `/billing/pay/{plan}`. `CouponService::quote()` checks it and returns list price, discount and amount to pay. Discounts are exact (brick/math, 2 dp, half up) and never exceed the price. A fully free order cannot be submitted.
- Lifecycle: **reserved** when the payment request is submitted (counts against limits, row-locked) → **redeemed** when an admin approves the payment → **released** when it is rejected or canceled.
- The invoice stores `subtotal` (list price), `discount`, `total` and `coupon_code`, and shows the discount line.

## Referral / affiliate programme

- Every user gets an 8-character code (`users.referral_code`) and a link on `/referrals`.
- On registration the `tp_ref` cookie links the new user to the referrer (`referred_by`, `referred_at`). Self-referral and suspended referrers are ignored.
- A commission (`referral_commissions`) is created **only** inside the admin payment approval, from the paid invoice total (after discounts), for invoices within `REFERRAL_COMMISSION_MONTHS` of sign-up. One per invoice (unique key). The referrer gets an email.
- Status flow: `pending` (held for `REFERRAL_HOLD_DAYS`) → `approved` by an admin → `paid` when the admin records a manual payout with a reference (all approved commissions of one referrer and currency, at least `REFERRAL_MIN_PAYOUT`). `void` is possible until paid (refunds, fraud). Nothing is paid automatically.

| Setting | Default |
| --- | --- |
| `REFERRALS_ENABLED` | true |
| `REFERRAL_COMMISSION_RATE` | 20.00 (percent) |
| `REFERRAL_COMMISSION_MONTHS` | 12 |
| `REFERRAL_HOLD_DAYS` | 14 |
| `REFERRAL_MIN_PAYOUT` | 10.00 |

## Support tickets

- Customers: `/support` (list, new ticket) and `/support/{ticket}` (thread, reply, close). Tickets use ULID route keys and the tenant scope, so other users get 404. At most 5 open tickets per customer; billing tickets start as high priority.
- Staff: `/admin/support` (filter by status, search) and `/admin/support/{ticket}` (reply, reply and close, close, priority). The first staff reply records `first_response_at`.
- Emails: new tickets and customer replies go to the support address in `/admin/settings`; staff replies go to the customer.

## Feedback and feature requests

- `/feedback` is a shared board for signed-in users: post an idea, bug or improvement, vote once per item (toggle), sort by votes or newest, filter by status. The author's vote is added automatically. Vote counts are recomputed in a transaction (unique `(item, user)` key).
- Admins set the status (open, planned, in progress, done, declined) and a public response in `/admin/feedback`; the author is emailed when the status changes.

## Email notifications

All are queued mail notifications sent after the database commit (`app/Notifications`):

| Notification | When |
| --- | --- |
| PaymentSubmitted | Customer submitted a payment for review |
| PaymentApproved | Admin approved it (links to the invoice) |
| PaymentRejected | Admin rejected it (with reason, links to support) |
| RenewalReminder | 7 and 1 days before a paid plan ends |
| PlanExpired | Plan expired after the grace period |
| SupportTicketUpdated | New ticket / reply (to staff or customer) |
| FeedbackStatusChanged | Admin changed the status of the user's idea |
| CommissionEarned | A referred user's payment was approved |

Run a queue worker in production (`php artisan queue:work`).

### Renewal reminders

`php artisan tradepilot:renewal-reminders` runs hourly from the scheduler. It finds active paid plans ending within 7 days and sends the reminder when the days left (rounded up) is 7 or 1. Each reminder is sent once per subscription period (`email_log` unique key). Users who turned off "Renewal reminders" in Settings → Profile, suspended users and users with a payment already waiting for review are skipped.

## Business analytics (`/admin/analytics`)

For the last 3, 6 or 12 months, in the admin's timezone:

- **Per month**: sign-ups, activated (sign-ups who added a trading account), converted (sign-ups who paid at least once), paying customers at the start and end of the month (a paid invoice period covers that instant), new paying, churned (paying at the start but not at the end), churn rate, revenue and discounts per currency.
- **Funnel**: signed up → verified → added an account → has trades → paid.
- MRR, paying customers and ARPPU (per currency), coupon use, referral sign-ups, paying referrals, referral revenue and commissions by status, support load (open, oldest waiting, median first response over 30 days), top open feedback.

Money is never summed across currencies. Zero-value invoices (complimentary plans) are excluded from revenue and conversion.
