#!/bin/sh
# SPDX-License-Identifier: AGPL-3.0-or-later
set -e

export MAX_UPLOAD_MB="${MAX_UPLOAD_MB:-500}"
case "$MAX_UPLOAD_MB" in
    ''|*[!0-9]*) echo "MAX_UPLOAD_MB must be a whole number of megabytes, got '$MAX_UPLOAD_MB'." >&2; exit 1 ;;
esac
# Room for the other form fields around the file.
export POST_MAX_MB="$((MAX_UPLOAD_MB + 16))"

exec "$@"
