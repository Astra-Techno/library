#!/bin/sh
# Starts the app in a container. Keeps the database, sign-in sessions,
# book cover pictures and member photos next to each other, so all survive a restart when that folder is a volume.
set -e
DB_PATH="${LIBRARY_DB_PATH:-/app/storage/library.sqlite}"
DATA_DIR="$(dirname "$DB_PATH")"
mkdir -p "$DATA_DIR/sessions" "$DATA_DIR/covers" "$DATA_DIR/photos" /app/storage/logs
# SEED_SAMPLE_DATA=1 adds sample books and members once (bin/seed.php). It never removes anything.
if [ "${SEED_SAMPLE_DATA:-}" = "1" ]; then
  php bin/seed.php || echo "Sample data: could not be added."
fi
# Daily reminders (phone alerts for due and late books) without a cron service:
# every 10 minutes, bin/daily.php --if-due runs the day's job once, after 9 AM.
# Set LIBRARY_DAILY_JOBS=0 to switch this off (for example if a cron service runs bin/daily.php).
if [ "${LIBRARY_DAILY_JOBS:-1}" != "0" ]; then
  (
    sleep 30
    while true; do
      php bin/daily.php --if-due >> /app/storage/logs/daily.log 2>&1 || true
      sleep 600
    done
  ) &
fi
exec php \
  -d session.save_path="$DATA_DIR/sessions" \
  -d expose_php=0 \
  -d upload_max_filesize=10M \
  -d post_max_size=12M \
  -S "0.0.0.0:${PORT:-8080}" -t public public/index.php
