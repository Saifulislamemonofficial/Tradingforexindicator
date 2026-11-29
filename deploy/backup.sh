#!/usr/bin/env bash
# Nightly backup: database dump + private files (screenshots, payment proofs) + .env.
# Keeps KEEP_DAYS days locally. Copy BACKUP_DIR off the server (rclone, S3, another VPS):
# a backup on the same disk does not survive a lost server.
set -euo pipefail

APP_DIR="${APP_DIR:-/var/www/tradepilot/current}"
SHARED_DIR="${SHARED_DIR:-/var/www/tradepilot/shared}"
BACKUP_DIR="${BACKUP_DIR:-/var/backups/tradepilot}"
KEEP_DAYS="${KEEP_DAYS:-14}"
STAMP="$(date +%Y%m%d-%H%M%S)"

env_value() { grep -E "^$1=" "$SHARED_DIR/.env" | tail -1 | cut -d= -f2- | sed -e 's/^"//' -e 's/"$//'; }
DB_HOST="$(env_value DB_HOST)"; DB_PORT="$(env_value DB_PORT)"; DB_DATABASE="$(env_value DB_DATABASE)"
DB_USERNAME="$(env_value DB_USERNAME)"; DB_PASSWORD="$(env_value DB_PASSWORD)"

mkdir -p "$BACKUP_DIR"
chmod 700 "$BACKUP_DIR"
umask 077

# Consistent InnoDB snapshot without locking the site.
MYSQL_PWD="$DB_PASSWORD" mysqldump --single-transaction --quick --routines --triggers \
  -h "${DB_HOST:-127.0.0.1}" -P "${DB_PORT:-3306}" -u "$DB_USERNAME" "$DB_DATABASE" \
  | gzip -9 > "$BACKUP_DIR/db-$STAMP.sql.gz"

tar -czf "$BACKUP_DIR/files-$STAMP.tar.gz" -C "$SHARED_DIR/storage/app" private
cp "$SHARED_DIR/.env" "$BACKUP_DIR/env-$STAMP"

# Verify the dump is readable before deleting old ones.
gzip -t "$BACKUP_DIR/db-$STAMP.sql.gz"
find "$BACKUP_DIR" -type f -mtime +"$KEEP_DAYS" -delete

echo "$(date -Is) backup ok: db-$STAMP.sql.gz files-$STAMP.tar.gz"
