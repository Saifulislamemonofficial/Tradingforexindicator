#!/usr/bin/env bash
# Zero-downtime style deploy into releases/<timestamp>, then switch the
# `current` symlink. Run as the deploy user on the server:
#   deploy/deploy.sh main
set -euo pipefail

BRANCH="${1:-main}"
BASE="${BASE:-/var/www/tradepilot}"
REPO="${REPO:-git@github.com:Saifulislamemonofficial/Tradingforexindicator.git}"
RELEASE="$BASE/releases/$(date +%Y%m%d%H%M%S)"

git clone --depth 1 --branch "$BRANCH" "$REPO" "$RELEASE"
cd "$RELEASE"

# Shared, persistent pieces
rm -rf storage
ln -s "$BASE/shared/storage" storage
ln -s "$BASE/shared/.env" .env

composer install --no-dev --prefer-dist --no-interaction --optimize-autoloader
npm ci && npm run build && rm -rf node_modules

php artisan migrate --force
# Stops the deploy before the switch when the configuration is unsafe. On the
# very first deploy (no admin or settings yet) run with FIRST_DEPLOY=1.
php artisan tradepilot:production-check || [ "${FIRST_DEPLOY:-0}" = 1 ]
php artisan optimize          # config, routes, views, events cache

ln -sfn "$RELEASE" "$BASE/current"
php artisan queue:restart
sudo systemctl reload php8.3-fpm

# Keep the last 5 releases for rollback
ls -1dt "$BASE"/releases/* | tail -n +6 | xargs -r rm -rf
echo "Deployed $BRANCH to $RELEASE"
