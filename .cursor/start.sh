#!/usr/bin/env bash
#
# Per-boot startup for the Forever Love Weddings Client Portal dev environment.
#
# Starts MariaDB (if it is not already running) and returns. The WordPress dev
# server runs as a named terminal (see the "terminals" entry in environment.json
# and .cursor/serve.sh) so its logs are visible and it can be restarted.

set -euo pipefail

log() { printf '\n\033[1;35m[flw-start]\033[0m %s\n' "$*"; }

sudo mkdir -p /var/run/mysqld
sudo chown -R mysql:mysql /var/run/mysqld /var/lib/mysql

if ! sudo mariadb -e "SELECT 1" >/dev/null 2>&1; then
  log "Starting MariaDB..."
  sudo mariadbd-safe --datadir=/var/lib/mysql >/tmp/mariadb.log 2>&1 &
  for _ in $(seq 1 30); do
    sudo mariadb -e "SELECT 1" >/dev/null 2>&1 && break
    sleep 1
  done
fi

if sudo mariadb -e "SELECT 1" >/dev/null 2>&1; then
  log "MariaDB is ready."
else
  log "MariaDB failed to start; see /tmp/mariadb.log" >&2
  exit 1
fi
