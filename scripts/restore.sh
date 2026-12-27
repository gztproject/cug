#!/usr/bin/env bash
# SPDX-License-Identifier: AGPL-3.0-or-later
#
# Puts a backup made by scripts/backup.sh into an empty installation.
#
#   scripts/restore.sh backups/cug-20260101-030000
#
# It refuses if there is anything in the database or among the files already.
set -euo pipefail

if [ $# -ne 1 ] || [ ! -f "$1/SHA256SUMS" ]; then
    echo "Usage: scripts/restore.sh <folder made by scripts/backup.sh>" >&2
    exit 2
fi
backup="$(cd "$1" && pwd)"
cd "$(dirname "$0")/.."

echo "Checking the backup..."
(cd "$backup" && sha256sum --check --quiet SHA256SUMS)
cat "$backup/manifest.txt"

docker compose up --detach --wait db
sql() { docker compose exec -T db psql --username=cug --dbname=cug --no-psqlrc --quiet --tuples-only --no-align --set=ON_ERROR_STOP=1 "$@"; }

# Rows in all tables together. The migrations that have run and what they put in by themselves don't count.
rows="$(sql --command="
    SELECT coalesce(sum((xpath('/row/n/text()', query_to_xml(format('SELECT count(*) AS n FROM %I.%I', schemaname, tablename), false, true, '')))[1]::text::bigint), 0)
    FROM pg_tables WHERE schemaname = 'public' AND tablename NOT IN ('doctrine_migration_versions', 'oauth2_client', 'installation')")"
files="$(docker compose run --rm --no-deps -T app find /var/lib/cug/files -type f -printf . -quit)"
if [ "$rows" != 0 ] || [ -n "$files" ]; then
    echo "This installation isn't empty, so nothing was restored." >&2
    exit 1
fi

echo "Files..."
docker compose run --rm --no-deps -T app tar --extract --file=- --directory=/var/lib/cug --no-same-owner < "$backup/files.tar"

echo "Database..."
# All or nothing: without the COMMIT at the end, PostgreSQL drops everything before it.
{
    echo "BEGIN; DROP SCHEMA public CASCADE; CREATE SCHEMA public;" \
        && docker compose exec -T db pg_restore --no-owner --file=- < "$backup/database.dump" \
        && echo "COMMIT;"
} | sql > /dev/null

echo "Checking every file against the database..."
docker compose run --rm --no-deps -T app php bin/console app:files:verify

echo
echo "Restored. If this is a newer version than the backup, update the tables, then start the site:"
echo "  docker compose run --rm app php bin/console doctrine:migrations:migrate --no-interaction"
echo "  docker compose up --detach"
