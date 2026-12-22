#!/usr/bin/env bash
# Updates Veltrox Projects from GitHub. Cron starts it every 5 minutes. Without new code it does nothing.
#
#   veltrox-update        used by cron, writes to /var/log/veltrox-update.log
#   veltrox-update now    by hand: shows the result, and tries a failed update again
#
# root only downloads files and packages. Code of the project itself runs as www-data.
# This file is copied to /usr/local/bin, so a push to GitHub cannot change what root runs.
set -uo pipefail
umask 022

APP=${VELTROX_APP:-/var/www/veltrox-projects}
STATE=${VELTROX_STATE:-/var/lib/veltrox-update}
LOG=${VELTROX_LOG:-/var/log/veltrox-update.log}
MAX_TRIES=3
BY_HAND=${1:-}

export GIT_TERMINAL_PROMPT=0 COMPOSER_ALLOW_SUPERUSER=1 HOME="${HOME:-/root}"

mkdir -p "$STATE" && touch "$LOG" && chmod 600 "$LOG" && cd "$APP" || exit 1

say() {
    echo "$(date '+%F %T') $*" >> "$LOG"
    [ -z "$BY_HAND" ] || echo "$*"
}

# For news that is only useful to the person who started it by hand.
tell() {
    [ -z "$BY_HAND" ] || echo "$*"
}

as_web_user() {
    runuser -u www-data -- "$@"
}

# Counts failed tries, so cron does not repeat a broken update forever.
failed() {
    rm -f "$STATE/unfinished"
    echo "$new $((tries + 1))" > "$STATE/failed"
    say "$*"
    exit 1
}

# Packages, database and caches for the code that is in the folder now.
prepare() {
    composer install --no-dev --no-scripts --no-plugins --no-interaction --no-progress --optimize-autoloader || return 1
    rm -f bootstrap/cache/*.php
    as_web_user php8.3 artisan package:discover || return 1
    if [ "$1" = update ]; then
        as_web_user php8.3 artisan migrate --force || return 1
    fi
    as_web_user php8.3 artisan optimize
}

# Without artisan, because the new code may be broken.
open_panel() {
    rm -f storage/framework/down storage/framework/maintenance.php
}

# The login page must answer on this server.
healthy() {
    local url host
    url=$(sed -n 's/^APP_URL=//p' .env | tr -d "\"'\r" | tail -1)
    host=$(echo "$url" | sed -E 's#^https?://([^/:]+).*#\1#')
    sleep 3
    [ "$(curl -s -o /dev/null --max-time 20 --resolve "$host:443:127.0.0.1" -w '%{http_code}' "$url/login")" = 200 ]
}

exec 9> "$STATE/lock"
flock -n 9 || { tell "An update is already running."; exit 0; }

if ! timeout 60 git fetch --quiet origin main 2> "$STATE/fetch-error"; then
    [ -e "$STATE/offline" ] && [ -z "$BY_HAND" ] || say "Cannot read GitHub: $(tail -1 "$STATE/fetch-error")"
    touch "$STATE/offline"
    exit 1
fi
rm -f "$STATE/offline"

# The server stopped in the middle of the last update: go back, then do all steps again.
if [ -s "$STATE/unfinished" ]; then
    say "The last update was interrupted. Starting it again."
    git reset --hard --quiet "$(cat "$STATE/unfinished")" >> "$LOG" 2>&1
fi

old=$(git rev-parse HEAD)
new=$(git rev-parse origin/main)

if [ "$old" = "$new" ]; then
    tell "Already up to date (${old:0:7})."
    exit 0
fi

tries=0
if [ -f "$STATE/failed" ]; then
    read -r failed_version failed_tries < "$STATE/failed"
    [ "$failed_version" = "$new" ] && tries=${failed_tries:-0}
fi
[ "$tries" -lt "$MAX_TRIES" ] || [ -n "$BY_HAND" ] || exit 0

if [ -n "$(find storage/sites/uploads -mindepth 1 -mmin -10 -print -quit 2> /dev/null)" ]; then
    tell "Someone is uploading a folder. Try again in 10 minutes."
    exit 0
fi

[ -z "$(git status --porcelain --untracked-files=no)" ] || failed "Not updated: files of the project were changed on this server. See: git status"
git merge-base --is-ancestor "$old" "$new" || failed "Not updated: this server and GitHub do not share the same history."

say "Updating ${old:0:7} to ${new:0:7}: $(git log -1 --format=%s "$new")"

# Only the team login pauses. Client links are plain files and stay online.
echo "$old" > "$STATE/unfinished"
trap open_panel EXIT
as_web_user php8.3 artisan down --retry=15 >> "$LOG" 2>&1

if git merge --ff-only --quiet "$new" >> "$LOG" 2>&1 && prepare update >> "$LOG" 2>&1 && open_panel && healthy; then
    rm -f "$STATE/failed" "$STATE/unfinished"
    say "Done. Version ${new:0:7} is live."
    exit 0
fi

git reset --hard --quiet "$old" >> "$LOG" 2>&1
if prepare rollback >> "$LOG" 2>&1 && open_panel && healthy; then
    failed "Update failed. The previous version ${old:0:7} is back. The reason is in $LOG"
fi
failed "Update failed, and the previous version ${old:0:7} does not answer. Please check $LOG"
