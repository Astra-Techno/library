#!/bin/sh
# Starts the app in a container. Keeps the database, sign-in sessions,
# book cover pictures and member photos next to each other, so all survive a restart when that folder is a volume.
set -e
DB_PATH="${LIBRARY_DB_PATH:-/app/storage/library.sqlite}"
DATA_DIR="$(dirname "$DB_PATH")"
mkdir -p "$DATA_DIR/sessions" "$DATA_DIR/covers" "$DATA_DIR/photos" /app/storage/logs
exec php \
  -d session.save_path="$DATA_DIR/sessions" \
  -d expose_php=0 \
  -d upload_max_filesize=10M \
  -d post_max_size=12M \
  -S "0.0.0.0:${PORT:-8080}" -t public public/index.php
