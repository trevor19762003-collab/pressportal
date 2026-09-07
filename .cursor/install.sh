#!/usr/bin/env bash
#
# Idempotent bootstrap for the Forever Love Weddings Client Portal dev environment.
#
# Installs PHP + MariaDB + WP-CLI, provisions a local WordPress site, symlinks this
# plugin into it, activates it, and seeds demo content (a client user, tasks, and a
# message thread) so the portal can be demonstrated end to end.
#
# Safe to re-run: every step checks for existing state before acting.

set -euo pipefail

REPO_ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
PLUGIN_SLUG="forever-love-weddings-client-portal"
PLUGIN_DIR="${REPO_ROOT}/${PLUGIN_SLUG}"

WP_DIR="${WP_DIR:-${HOME}/wordpress}"
WP_URL="${WP_URL:-http://localhost:8080}"
DB_NAME="${DB_NAME:-wordpress}"
DB_USER="${DB_USER:-wp}"
DB_PASS="${DB_PASS:-wp_password}"
DB_HOST="${DB_HOST:-127.0.0.1}"

WP_ADMIN_USER="${WP_ADMIN_USER:-admin}"
WP_ADMIN_PASS="${WP_ADMIN_PASS:-admin_password}"
WP_ADMIN_EMAIL="${WP_ADMIN_EMAIL:-admin@foreverlove-wedding.test}"

CLIENT_USER="${CLIENT_USER:-sophia}"
CLIENT_PASS="${CLIENT_PASS:-client_password}"

log() { printf '\n\033[1;35m[flw-install]\033[0m %s\n' "$*"; }

wp() { command wp --path="${WP_DIR}" "$@"; }

# ---------------------------------------------------------------------------
# 1. System packages: PHP, MariaDB, and required PHP extensions.
# ---------------------------------------------------------------------------
if ! command -v php >/dev/null 2>&1 || ! command -v mariadbd >/dev/null 2>&1; then
  log "Installing PHP, MariaDB, and PHP extensions..."
  sudo apt-get update -qq
  sudo DEBIAN_FRONTEND=noninteractive apt-get install -y --no-install-recommends \
    php-cli php-mysql php-curl php-gd php-mbstring php-xml php-zip php-intl \
    mariadb-server mariadb-client less
else
  log "PHP and MariaDB already installed; skipping apt."
fi

# ---------------------------------------------------------------------------
# 2. WP-CLI.
# ---------------------------------------------------------------------------
# Use `type -P` (not `command -v`) so the wp() wrapper function defined above is
# ignored and we detect only a real `wp` executable on PATH.
if ! type -P wp >/dev/null 2>&1; then
  log "Installing WP-CLI..."
  curl -fsSL https://raw.githubusercontent.com/wp-cli/builds/gh-pages/phar/wp-cli.phar -o /tmp/wp-cli.phar
  chmod +x /tmp/wp-cli.phar
  sudo mv /tmp/wp-cli.phar /usr/local/bin/wp
else
  log "WP-CLI already installed; skipping."
fi

# ---------------------------------------------------------------------------
# 3. MariaDB: initialize data dir and make sure the server is running.
# ---------------------------------------------------------------------------
sudo mkdir -p /var/lib/mysql /var/run/mysqld
sudo chown -R mysql:mysql /var/lib/mysql /var/run/mysqld

if [ ! -d /var/lib/mysql/mysql ]; then
  log "Initializing MariaDB data directory..."
  sudo mariadb-install-db --user=mysql --datadir=/var/lib/mysql --auth-root-authentication-method=normal >/dev/null
fi

if ! sudo mariadb -e "SELECT 1" >/dev/null 2>&1; then
  log "Starting MariaDB..."
  sudo mariadbd-safe --datadir=/var/lib/mysql >/tmp/mariadb.log 2>&1 &
  for _ in $(seq 1 30); do
    sudo mariadb -e "SELECT 1" >/dev/null 2>&1 && break
    sleep 1
  done
fi

log "Ensuring database and user exist..."
sudo mariadb <<SQL
CREATE DATABASE IF NOT EXISTS \`${DB_NAME}\` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER IF NOT EXISTS '${DB_USER}'@'localhost' IDENTIFIED BY '${DB_PASS}';
CREATE USER IF NOT EXISTS '${DB_USER}'@'127.0.0.1' IDENTIFIED BY '${DB_PASS}';
GRANT ALL PRIVILEGES ON \`${DB_NAME}\`.* TO '${DB_USER}'@'localhost';
GRANT ALL PRIVILEGES ON \`${DB_NAME}\`.* TO '${DB_USER}'@'127.0.0.1';
FLUSH PRIVILEGES;
SQL

# ---------------------------------------------------------------------------
# 4. WordPress core: download + configure + install.
# ---------------------------------------------------------------------------
mkdir -p "${WP_DIR}"

if [ ! -f "${WP_DIR}/wp-load.php" ]; then
  log "Downloading WordPress core..."
  wp core download
fi

if [ ! -f "${WP_DIR}/wp-config.php" ]; then
  log "Creating wp-config.php..."
  wp config create \
    --dbname="${DB_NAME}" --dbuser="${DB_USER}" --dbpass="${DB_PASS}" \
    --dbhost="${DB_HOST}" --dbprefix=wp_ --skip-check --force
  wp config set WP_DEBUG true --raw --type=constant
  wp config set FS_METHOD direct --type=constant
fi

if ! wp core is-installed >/dev/null 2>&1; then
  log "Installing WordPress..."
  wp core install \
    --url="${WP_URL}" \
    --title="Forever Love Weddings" \
    --admin_user="${WP_ADMIN_USER}" \
    --admin_password="${WP_ADMIN_PASS}" \
    --admin_email="${WP_ADMIN_EMAIL}" \
    --skip-email
fi

# ---------------------------------------------------------------------------
# 5. Plugin: symlink from the repo, then activate.
# ---------------------------------------------------------------------------
log "Linking and activating the plugin..."
ln -sfn "${PLUGIN_DIR}" "${WP_DIR}/wp-content/plugins/${PLUGIN_SLUG}"
wp plugin activate "${PLUGIN_SLUG}"

# ---------------------------------------------------------------------------
# 6. Portal page (front page) with the shortcode.
# ---------------------------------------------------------------------------
if ! wp post list --post_type=page --field=post_name 2>/dev/null | grep -qx "client-portal"; then
  log "Creating the Client Portal page..."
  PAGE_ID="$(wp post create --post_type=page --post_title="Client Portal" \
    --post_name="client-portal" --post_status=publish \
    --post_content='[flw_client_portal]' --porcelain)"
  wp option update show_on_front page
  wp option update page_on_front "${PAGE_ID}"
fi

# ---------------------------------------------------------------------------
# 7. Demo client + seed content (tasks and a message thread).
# ---------------------------------------------------------------------------
if ! wp user get "${CLIENT_USER}" >/dev/null 2>&1; then
  log "Creating demo client user '${CLIENT_USER}'..."
  wp user create "${CLIENT_USER}" "${CLIENT_USER}@example.test" \
    --role=flw_client --user_pass="${CLIENT_PASS}" --display_name='Sophia & James'
  CLIENT_ID="$(wp user get "${CLIENT_USER}" --field=ID)"
  wp user meta update "${CLIENT_ID}" _flw_invoice_url 'https://foreverlove-wedding.com/invoice/sophia-james'
  wp user meta update "${CLIENT_ID}" _flw_scripts_url 'https://foreverlove-wedding.com/scripts/sophia-james'
fi

log "Seeding demo tasks and messages..."
CLIENT_USER="${CLIENT_USER}" WP_ADMIN_USER="${WP_ADMIN_USER}" \
  wp eval-file "${REPO_ROOT}/.cursor/seed-demo.php"

log "Done. Start the site with .cursor/start.sh (or the environment 'start' command)."
log "  Admin:  ${WP_URL}/wp-admin/  (user: ${WP_ADMIN_USER} / pass: ${WP_ADMIN_PASS})"
log "  Client: ${WP_URL}/            (user: ${CLIENT_USER} / pass: ${CLIENT_PASS})"
