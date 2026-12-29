#!/usr/bin/env bash
# SPDX-License-Identifier: AGPL-3.0-or-later
#
# Tries the backup for real. Starts a throwaway installation beside whatever runs here, puts a venue with a
# file in it, backs it up, throws the installation away, restores the backup into a new one and looks whether
# everything is back. Also tries that --keep removes the oldest backups and nothing else.
#
#   scripts/check-backup.sh
#
# Run it after a change to the backup, the restore, the version of PostgreSQL or where files are stored.
# It has containers, volumes, a port and an image of its own, and reads no .env, so an installation in use
# stays as it is. CUG_IMAGE=... tries an image that is already built, as CI does. CHECK_PORT=... if 18080 is taken.
set -euo pipefail
cd "$(dirname "$0")/.."

work="$(mktemp -d)"
: > "$work/none.env"
export COMPOSE_PROJECT_NAME="cug-backup-check-$$" COMPOSE_FILE=compose.yaml COMPOSE_ENV_FILES="$work/none.env"
port="${CHECK_PORT:-18080}"
export HTTP_BIND="127.0.0.1:$port" DEFAULT_URI="http://127.0.0.1:$port"
export APP_SECRET POSTGRES_PASSWORD
APP_SECRET="$(openssl rand -hex 32)"
POSTGRES_PASSWORD="$(openssl rand -hex 32)"
export MAILER_DSN=null://null OIDC_ENABLED=false LOCAL_LOGIN_ENABLED=true TEST_SITE=false
build=
if [ -z "${CUG_IMAGE:-}" ]; then
    export CUG_IMAGE=cug:backup-check
    build=1
fi

# Only what this run made: the project has its number in its name.
away() { docker compose down --volumes --remove-orphans > "$work/down" 2>&1 || cat "$work/down" >&2; }
trap 'away; rm -rf "$work"' EXIT

email=check@example.org
password="$(openssl rand -hex 16)"
state() {
    docker compose exec -T db psql --username=cug --dbname=cug --no-psqlrc --tuples-only --no-align --command="
        SELECT 'users ' || count(*) FROM app_user UNION ALL SELECT 'venues ' || count(*) FROM venue
        UNION ALL SELECT 'file ' || storage_key FROM attachment_revision ORDER BY 1"
    docker compose exec -T app sh -c 'cd /var/lib/cug/files && find . -type f -exec sha256sum {} + | sort -k 2'
}

echo "A throwaway installation..."
[ -z "$build" ] || docker compose build --quiet app
docker compose up --detach --wait --quiet-pull

echo "A venue and a file..."
printf '%s\n' "$email" 'Preizkus Kopije' "$password" "$password" Ekipa | docker compose exec -T app php bin/console app:user:create-admin > "$work/admin" 2>&1 || { cat "$work/admin" >&2; exit 1; }
head -c 300000 /dev/urandom > "$work/file"
python3 scripts/check-backup-site.py put "$DEFAULT_URI" "$email" "$password" "$work/file"
state > "$work/before"
grep -q "$(sha256sum < "$work/file" | cut -d' ' -f1)" "$work/before" || { echo "The file didn't arrive in the store:" >&2; cat "$work/before" >&2; exit 1; }

echo "Backups, keeping the newest two..."
for _ in 1 2 3; do
    scripts/backup.sh --keep 2 "$work/backups" > "$work/backup" 2>&1 || { cat "$work/backup" >&2; exit 1; }
    ls "$work/backups" >> "$work/made"
    sleep 1
done
mapfile -t kept < <(ls "$work/backups")
mapfile -t newest < <(sort -u "$work/made" | tail -n 2)
if [ "${kept[*]}" != "${newest[*]}" ]; then
    echo "--keep 2 left these, and not the newest two: ${kept[*]}" >&2
    exit 1
fi
backup="$work/backups/${kept[1]}"
docker compose exec -T app test -f /var/lib/cug/backup-made || { echo "The site wasn't told that a backup was made." >&2; exit 1; }

echo "A restore over what is there has to be refused..."
if scripts/restore.sh "$backup" > "$work/refused" 2>&1; then
    echo "restore.sh wrote into an installation that isn't empty." >&2
    exit 1
fi

echo "Away with it, and back from the backup..."
away
scripts/restore.sh "$backup" > "$work/restore" 2>&1 || { cat "$work/restore" >&2; exit 1; }
docker compose up --detach --wait --force-recreate app
state > "$work/after"
if ! diff "$work/before" "$work/after"; then
    echo "What came back isn't what was there." >&2
    exit 1
fi
python3 scripts/check-backup-site.py look "$DEFAULT_URI" "$email" "$password"

echo "The backup and the restore work: $(grep -c '^file ' "$work/after") file, $(grep -c . "$work/after") lines the same before and after."
