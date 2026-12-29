#!/usr/bin/env bash
# SPDX-License-Identifier: AGPL-3.0-or-later
#
# Backs up the database and the uploaded files together, while the site stays up.
#
#   scripts/backup.sh [--keep N] [folder]     makes <folder>/cug-<date>-<time>, default folder: backups
#
# With --keep, the newest N backups in that folder stay and older ones are removed, once the new one is
# finished and checked. Without it nothing is ever removed.
#
# The database goes first. Stored files never change, so a file that arrives later is
# only extra. A file that is deleted in between would be missing, so that is checked.
# .env is not included: keep it somewhere safe yourself.
set -euo pipefail
umask 077
cd "$(dirname "$0")/.."

keep=
asked=
case "${1:-}" in
    --keep) asked=1; keep="${2:-}"; shift; [ $# -eq 0 ] || shift ;;
    --keep=*) asked=1; keep="${1#--keep=}"; shift ;;
esac
if { [ -n "$asked" ] && ! [[ "$keep" =~ ^[1-9][0-9]*$ ]]; } || [[ "${1:-}" == -* ]] || [ $# -gt 1 ]; then
    echo "Usage: scripts/backup.sh [--keep N] [folder], with N at least 1" >&2
    exit 2
fi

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
# So that Administration can say when the last one was made. Nothing else reads it.
docker compose exec -T app touch /var/lib/cug/backup-made || true

if [ -n "$keep" ]; then
    # Only folders with the name that this script gives, and finished ones: a list of checksums is the last thing made.
    find "$(dirname "$target")" -mindepth 1 -maxdepth 1 -type d -name 'cug-[0-9][0-9][0-9][0-9][0-9][0-9][0-9][0-9]-[0-9][0-9][0-9][0-9][0-9][0-9]' | sort | head -n "-$keep" \
        | while IFS= read -r old; do
            [ -f "$old/SHA256SUMS" ] || continue
            rm -rf -- "$old"
            echo "Removed the older backup $old"
        done
fi
echo "Done: $target ($files files, $(du -sh --apparent-size "$target" | cut -f1))"
echo "It contains contact details. Keep it as safe as the site itself."
