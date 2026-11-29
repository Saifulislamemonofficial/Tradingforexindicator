# Deployment, backups and operations

This guide puts TradePilot on a single Linux server (Ubuntu 24.04 LTS) with
Nginx, PHP-FPM and MySQL. Ready-made files are in [`deploy/`](../deploy).

## 1. Server requirements

| Component | Version / note |
| --- | --- |
| PHP | 8.2+ (8.3 recommended) with `bcmath`, `ctype`, `curl`, `dom`, `fileinfo`, `gd`, `intl`, `mbstring`, `openssl`, `pdo_mysql`, `tokenizer`, `xml`, `zip` |
| Database | MySQL 8.0+ or MariaDB 10.6+ (InnoDB, `utf8mb4`) |
| Web server | Nginx (sample: `deploy/nginx.conf`) with HTTPS (Let's Encrypt / certbot) |
| Node.js | 20+ only to build assets during deploy |
| Composer | 2.x |
| Process manager | Supervisor for the queue worker (`deploy/supervisor.conf`) |
| Cron | Laravel scheduler every minute (`deploy/crontab`) |
| Size | 2 vCPU / 2 GB RAM is enough to start; add RAM before CPU |

The MT5 bridge runs on the trader's Windows PC/VPS next to MetaTrader 5, not on this server (see [MT5_SYNC.md](MT5_SYNC.md)). It only needs HTTPS access to `https://your-domain.com/api/v1/sync`.

## 2. First installation

```bash
# as root
apt install nginx mysql-server supervisor php8.3-fpm php8.3-{bcmath,curl,gd,intl,mbstring,mysql,xml,zip} unzip git
mysql -e "CREATE DATABASE tradepilot CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
          CREATE USER 'tradepilot'@'localhost' IDENTIFIED BY 'a-long-random-password';
          GRANT ALL ON tradepilot.* TO 'tradepilot'@'localhost';"

git clone https://github.com/Saifulislamemonofficial/Tradingforexindicator.git /tmp/tradepilot-src
mkdir -p /var/www/tradepilot/{releases,shared}
cp -r /tmp/tradepilot-src/storage /var/www/tradepilot/shared/storage   # empty folder skeleton
cp /tmp/tradepilot-src/.env.production.example /var/www/tradepilot/shared/.env
chown -R www-data:www-data /var/www/tradepilot
chmod 600 /var/www/tradepilot/shared/.env
```

Edit `/var/www/tradepilot/shared/.env` (every setting is explained in `.env.production.example`) and set the application key once (back it up with your backups):

```bash
sed -i "s|^APP_KEY=.*|APP_KEY=base64:$(openssl rand -base64 32)|" /var/www/tradepilot/shared/.env
```

First deploy and reference data:

```bash
sudo -u www-data FIRST_DEPLOY=1 /tmp/tradepilot-src/deploy/deploy.sh main
sudo -u www-data php /var/www/tradepilot/current/artisan db:seed --force   # brokers and instruments (plans come from the migration); demo users are never seeded in production
```

Then:

1. Install `deploy/nginx.conf`, run certbot, reload Nginx.
2. Install `deploy/supervisor.conf` → `supervisorctl reread && supervisorctl update`.
3. Install `deploy/crontab` for `www-data`.
4. Register your own account on the site, verify the email, and make it an admin: `php artisan tradepilot:make-admin you@your-domain.com`.
5. In `/admin/settings`: support email, payment methods (your real bKash/Nagad/bank details), registration on/off, announcement.
6. In `/admin/plans`: check prices and limits.
7. Run `php artisan tradepilot:production-check` until every line is OK.

## 3. Environment settings that matter

| Setting | Production value | Why |
| --- | --- | --- |
| `APP_ENV` / `APP_DEBUG` | `production` / `false` | Debug pages expose secrets. Demo data is never seeded in production. |
| `APP_KEY` | generated once | Encrypts sessions and cookies. Losing it logs everyone out; changing it invalidates encrypted data. Keep it in your backups. |
| `APP_URL` | `https://…` | Links in emails; HTTPS links are forced in production. |
| `SESSION_SECURE_COOKIE`, `SESSION_ENCRYPT` | `true` | Cookies only over HTTPS, encrypted session payloads. |
| `TRUSTED_PROXIES` | proxy IPs or `*` | Needed behind Cloudflare or a load balancer so HTTPS and client IPs (rate limits, audit log) are right. |
| `QUEUE_CONNECTION` | `database` | Emails and AI reports run in the worker. `sync` would block requests. |
| `MAIL_*` | real SMTP | Payment, renewal and support emails. |
| `LOG_LEVEL` | `warning` | Logs never contain passwords or tokens (redacted), but keep them small. |
| `ANTHROPIC_API_KEY` | optional | Without it the coach shows rule-based findings only. |
| `REFERRAL_*`, `BILLING_GRACE_DAYS` | business choice | See [GROWTH.md](GROWTH.md) and [BILLING.md](BILLING.md). |

## 4. Updating (every release)

`deploy/deploy.sh main` does, in order: fresh clone into `releases/<time>`, link shared `storage` and `.env`, `composer install --no-dev`, asset build, `migrate --force`, `tradepilot:production-check` (stops on failure), `artisan optimize`, switch the `current` symlink, `queue:restart`, reload PHP-FPM, keep 5 releases.

**Rollback:** point `current` back to the previous folder in `releases/` and run `php artisan queue:restart`. If the release ran a migration, restore the database from the backup taken just before (step 5) rather than rolling migrations back on live data.

Always take a backup (`deploy/backup.sh`) right before a deploy that has migrations.

## 5. Backups

`deploy/backup.sh` (nightly via cron) writes to `/var/backups/tradepilot`:

- `db-<time>.sql.gz`: `mysqldump --single-transaction` (consistent, no site lock), checked with `gzip -t`.
- `files-<time>.tar.gz`: `storage/app/private` (trade screenshots, payment receipts, import files).
- `env-<time>`: the `.env` file, including `APP_KEY`.

Old files are deleted after `KEEP_DAYS` (14). **Copy the folder off the server every night** (rclone to S3/Backblaze/Google Drive, or `rsync` to another machine); encrypt it there, because it holds customer data and the app key.

### Restore

```bash
php artisan down
gunzip < db-20261201-023000.sql.gz | mysql -u tradepilot -p tradepilot
tar -xzf files-20261201-023000.tar.gz -C /var/www/tradepilot/shared/storage/app
cp env-20261201-023000 /var/www/tradepilot/shared/.env     # only when moving to a new server
php artisan optimize && php artisan queue:restart && php artisan up
```

Test a restore on a spare server or local machine once a month.

## 6. Scheduled jobs and workers

| What | When | Command |
| --- | --- | --- |
| Expire lapsed paid plans (after the grace period) | hourly | `tradepilot:expire-subscriptions` |
| Renewal reminder emails (7 and 1 days before) | hourly | `tradepilot:renewal-reminders` |
| Delete abandoned import uploads | daily | `tradepilot:prune-imports` |
| Queue worker: emails, AI coach reports | always | `queue:work` (Supervisor) |
| Backup | nightly | `deploy/backup.sh` |

Check the scheduler with `php artisan schedule:list` and failed jobs with `php artisan queue:failed` (`queue:retry all` after fixing the cause).

## 7. Monitoring

- Health check URL: `https://your-domain.com/up` (200 when the app boots). Point an uptime monitor at it.
- Logs: `storage/logs/laravel-*.log` (daily) and `storage/logs/worker.log`.
- `/admin` shows pending payments, revenue and users; `/admin/analytics` growth and support load.
- Admin actions (payment approvals, plan changes, suspensions, commissions) are in the audit log (`activity_logs`).

## 8. Security checklist

- [ ] `php artisan tradepilot:production-check` passes.
- [ ] HTTPS only; HTTP redirects; certificate auto-renews (`certbot renew --dry-run`).
- [ ] `.env` is `600`, owned by `www-data`; the web root is `public/` only.
- [ ] SSH with keys only, firewall allows 22/80/443, MySQL not reachable from outside.
- [ ] Unattended security upgrades on.
- [ ] Admin accounts use long unique passwords; the admin area asks for the password again every 3 hours.
- [ ] Off-site backups run and a restore was tested.

What the application already enforces: tenant isolation on every record (global scope + policies + 404 for other users' records, covered by a route sweep test), private files served only through authorised controllers, CSRF on all forms, rate limits (login, registration, payments, exports, coupons, tickets, feedback, AI, MT5 API), security headers (HSTS on HTTPS, `nosniff`, frame and referrer policy), hashed MT5 bridge tokens, no broker passwords stored, payments only activated by an admin, password re-confirmation for admin pages, uncompromised-password check in production.
