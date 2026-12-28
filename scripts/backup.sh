#!/usr/bin/env bash
# SPDX-License-Identifier: AGPL-3.0-or-later
#
# Backs up the database and the uploaded files together, while the site stays up.
#
#   scripts/backup.sh [folder]     makes <folder>/cug-<date>-<time>, default folder: backups
#
# The database goes first. Stored files never change, so a file that arrives later is
# only extra. A file that is deleted in between would be missing, so that is checked.
# .env is not included: keep it somewhere safe yourself.
set -euo pipefail
umask 077
cd "$(dirname "$0")/.."

target="${1:-backups}/cug-$(date +%Y%m%d-%H%M%S)"
partial="$target.partial"
mkdir -p "$(dirname "$target")"
mkdir "$partial"
trap 'rm -rf "$partial"' EXIT

echo "Database..."
docker compose exec -T db pg_dump --username=cug --dbname=cug --format=custom --no-owner > "$partial/database.dump"

echo "Files..."
docker compose exec -T app tar --create --file=- --directory=/var/lib/cug files > "$partial/files.tar"

echo "Checking..."
# Reads the file names back from the dump itself, which also shows that the dump can be read.
docker compose exec -T db pg_restore --data-only --table=attachment_revision --table=patch_revision --table=app_release --file=- < "$partial/database.dump" \
    | awk -F'\t' '
        /^COPY public\.(attachment_revision|patch_revision|app_release) / {
            columns = $0; sub(/^[^(]*\(/, "", columns); sub(/\).*/, "", columns)
            count = split(columns, names, ", "); key = 0
            for (i = 1; i <= count; i++) if (names[i] == "storage_key") key = i
            if (!key) broken = 1
            seen = 1; rows = 1; next
        }
        /^\\\.$/ { rows = 0 }
        rows { print "files/" $key }
        END { if (broken || !seen) exit 1 }
    ' | sort > "$partial/expected"
tar --list --file="$partial/files.tar" | grep -v '/$' | sort > "$partial/present" || true
missing="$(comm -23 "$partial/expected" "$partial/present")"
if [ -n "$missing" ]; then
    echo "These files are in the database but not in the backup:" >&2
    echo "$missing" >&2
    echo "If something was being deleted just now, run the backup again. Otherwise run: docker compose exec app php bin/console app:files:verify" >&2
    exit 1
fi
files="$(wc -l < "$partial/expected")"
rm "$partial/expected" "$partial/present"

{
    echo "CUG backup"
    echo "made: $(date --iso-8601=seconds)"
    echo "app version: $(docker compose exec -T app printenv APP_VERSION || echo unknown)"
    echo "files: $files"
} > "$partial/manifest.txt"
(cd "$partial" && sha256sum database.dump files.tar manifest.txt > SHA256SUMS)

mv "$partial" "$target"
trap - EXIT
echo "Done: $target ($files files, $(du -sh --apparent-size "$target" | cut -f1))"
echo "It contains contact details. Keep it as safe as the site itself."
