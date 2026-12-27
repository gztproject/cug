#!/usr/bin/env bash
# SPDX-License-Identifier: AGPL-3.0-or-later
#
# Which image tags a version tag publishes, one per line. Used by .github/workflows/publish.yaml.
#
#   scripts/image-tags.sh v1.2.3 ghcr.io/owner/venuebook
#
#   v1.2.3         1.2.3, 1.2, 1, latest, rc, beta
#   v1.2.3-rc.1    1.2.3-rc.1, rc, beta
#   v1.2.3-beta.1  1.2.3-beta.1, beta
#   v1.2.3-dev.1   1.2.3-dev.1, dev
#
# So "beta" means beta or more stable, "rc" means rc or more stable, and "dev" stays by itself.
set -euo pipefail

tag="${1:?Usage: scripts/image-tags.sh <version tag> <image>}"
image="${2:?Usage: scripts/image-tags.sh <version tag> <image>}"
image="${image,,}" # The registry only takes lower case.

if [[ ! "$tag" =~ ^v((0|[1-9][0-9]*)\.(0|[1-9][0-9]*)\.(0|[1-9][0-9]*)(-([0-9A-Za-z.-]+))?)$ ]]; then
    echo "The tag must look like v1.2.3 or v1.2.3-rc.1, got: $tag" >&2
    exit 1
fi
version="${BASH_REMATCH[1]}"
major="${BASH_REMATCH[2]}"
minor="${BASH_REMATCH[3]}"
prerelease="${BASH_REMATCH[6]}"

channels=()
case "$prerelease" in
    '') channels=("$major.$minor" "$major" latest rc beta) ;;
    rc | rc.*) channels=(rc beta) ;;
    beta | beta.*) channels=(beta) ;;
    dev | dev.*) channels=(dev) ;;
esac

for name in "$version" "${channels[@]}"; do
    echo "$image:$name"
done
