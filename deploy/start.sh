#!/bin/sh
# Starts the app in a container. Keeps the database and sign-in sessions
# next to each other, so both survive a restart when that folder is a volume.
set -e
DB_PATH="${LIBRARY_DB_PATH:-/app/storage/library.sqlite}"
DATA_DIR="$(dirname "$DB_PATH")"
mkdir -p "$DATA_DIR/sessions" /app/storage/logs
exec php \
  -d session.save_path="$DATA_DIR/sessions" \
  -d expose_php=0 \
  -S "0.0.0.0:${PORT:-8080}" -t public public/index.php
