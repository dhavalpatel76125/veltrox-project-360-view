#!/usr/bin/env bash
# Moves the database from Neon to this VPS, and copies it back to Neon every 12 hours. Safe to run again.
#
#   sudo bash /var/www/veltrox-projects/deploy/use-vps-database.sh
#
# Only Veltrox Projects is changed. If something fails, the site goes on with Neon as before.
set -euo pipefail

APP=${VELTROX_APP:-/var/www/veltrox-projects}
CRON=${VELTROX_CRON:-/etc/cron.d/veltrox-backup}
cd "$APP"

[ "$(id -u)" = 0 ] || { echo "Please start this with sudo."; exit 1; }

artisan() {
    runuser -u www-data -- php8.3 artisan "$@"
}

if ! php8.3 -m | grep -qx pdo_sqlite; then
    echo "1. Adding SQLite to PHP 8.3 (PHP 8.2 of the other site is not touched)"
    plan=$(apt-get install -s --no-upgrade -t noble-updates php8.3-sqlite3 2>&1 | grep ' upgraded, ' || true)
    case "$plan" in
        "0 upgraded, "*" 0 to remove"*) ;;
        *) echo "Stopped, nothing was changed. The server wants to change other programs too: ${plan:-no answer}"; exit 1 ;;
    esac
    DEBIAN_FRONTEND=noninteractive NEEDRESTART_MODE=l apt-get install -y --no-upgrade -t noble-updates php8.3-sqlite3 > /dev/null
    systemctl reload php8.3-fpm
    php8.3 -m | grep -qx pdo_sqlite || { echo "Stopped: SQLite is still missing."; exit 1; }
else
    echo "1. SQLite is ready"
fi

if grep -q '^DB_CONNECTION=sqlite$' .env; then
    echo "2. The site already uses the database on this VPS"
else
    echo "2. Copying the data from Neon (the team login pauses for a moment, client links stay online)"
    cp -p .env .env.before-vps-database
    back() {
        cp -p .env.before-vps-database .env
        artisan optimize > /dev/null || true
        rm -f storage/framework/down storage/framework/maintenance.php
        echo "Stopped. The site goes on with Neon as before."
    }
    trap back EXIT
    artisan optimize > /dev/null
    artisan down --retry=15 > /dev/null
    # --replace: a file from an earlier, unfinished try is not the real data.
    artisan neon:restore --replace
    sed -i '/^DB_CONNECTION=/d' .env
    printf '\nDB_CONNECTION=sqlite\n' >> .env
    artisan optimize > /dev/null
    artisan up > /dev/null
    trap - EXIT
    rm -f .env.before-vps-database
    echo "3. The site now uses the database on this VPS"
fi

install -m 644 deploy/veltrox-backup.cron "$CRON"
echo "4. First copy to Neon"
artisan neon:backup
echo "Done. Neon gets a new copy every 12 hours."
