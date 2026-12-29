#!/bin/sh
# SPDX-License-Identifier: AGPL-3.0-or-later
set -e

export MAX_UPLOAD_MB="${MAX_UPLOAD_MB:-500}"
case "$MAX_UPLOAD_MB" in
    ''|*[!0-9]*) echo "MAX_UPLOAD_MB must be a whole number of megabytes, got '$MAX_UPLOAD_MB'." >&2; exit 1 ;;
esac
# Room for the other form fields around the file.
export POST_MAX_MB="$((MAX_UPLOAD_MB + 16))"

# Two PHP threads for each processor from the start, unless PHP_THREADS names a number. The server would
# begin with a single one, now that more may be added while requests wait. Never more than the most
# there may be, PHP_MAX_THREADS, or it would not start at all.
export PHP_THREADS="${PHP_THREADS:-0}"
case "$PHP_THREADS" in
    ''|*[!0-9]*) echo "PHP_THREADS must be a whole number, got '$PHP_THREADS'." >&2; exit 1 ;;
esac
if [ "$PHP_THREADS" -eq 0 ]; then
    PHP_THREADS="$(($(nproc) * 2))"
    case "${PHP_MAX_THREADS:-auto}" in
        *[!0-9]*) ;;
        *) [ "$PHP_THREADS" -le "$PHP_MAX_THREADS" ] || PHP_THREADS="$PHP_MAX_THREADS" ;;
    esac
fi

# The key that signs the short-lived tokens of the phone app. It is not in the backup: with a new
# one, a phone only has to ask for its next token early.
oauth=/var/lib/cug/oauth
if [ ! -d "$oauth" ]; then
    new="$(mktemp -d "$oauth.XXXXXX")"
    openssl genpkey -quiet -algorithm RSA -pkeyopt rsa_keygen_bits:2048 -out "$new/private.pem"
    openssl pkey -in "$new/private.pem" -pubout -out "$new/public.pem"
    chmod 600 "$new/private.pem" "$new/public.pem"
    # Another container may have been faster. Its pair stays then.
    mv -T "$new" "$oauth" 2> /dev/null || rm -rf "$new"
fi

# Whenever the site starts, but not for single commands such as a backup's. If this fails, the site still
# starts and shows a notice instead of its pages. In development, vendor may not be installed yet.
if [ "${1:-}" = frankenphp ] && [ -f vendor/autoload.php ]; then
    php bin/console app:database:update || true
    # Notifications and shared calendars, every minute for as long as the site runs. In development they
    # wait until somebody runs the command, so that nobody gets a notification from a half-finished change.
    # One that hangs, on a calendar that never finishes answering, is stopped, or none would come after it.
    # App\Service\TaskWatch tells when they have stopped all the same.
    if [ "${APP_ENV:-}" = prod ]; then
        export TASKS_LOOP=true
        while :; do timeout --kill-after=30 600 php bin/console app:tasks || true; sleep 60; done &
    fi
fi

exec "$@"
