#!/usr/bin/env bash
#
# WordPress dev server for the Forever Love Weddings Client Portal.
#
# Runs as a named terminal so its logs stay visible and it can be restarted
# independently. Waits for MariaDB to be reachable before serving.

set -euo pipefail

WP_DIR="${WP_DIR:-${HOME}/wordpress}"
WP_HOST="${WP_HOST:-0.0.0.0}"
WP_PORT="${WP_PORT:-8080}"

log() { printf '\n\033[1;35m[flw-serve]\033[0m %s\n' "$*"; }

log "Waiting for MariaDB..."
for _ in $(seq 1 30); do
  sudo mariadb -e "SELECT 1" >/dev/null 2>&1 && break
  sleep 1
done

log "Starting WordPress dev server on http://${WP_HOST}:${WP_PORT} ..."
exec wp server --path="${WP_DIR}" --host="${WP_HOST}" --port="${WP_PORT}"
