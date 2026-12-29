#!/usr/bin/env bash
# SPDX-License-Identifier: AGPL-3.0-or-later
#
# Every check, the same here and in CI. Needs the development containers:
#
#   docker compose -f compose.dev.yaml up --build --detach --wait
#   scripts/check.sh
set -uo pipefail
cd "$(dirname "$0")/.."

app() { docker compose -f compose.dev.yaml exec -T app "$@"; }
logs="$(mktemp -d)"
trap 'rm -rf "$logs"' EXIT

echo "Preparing..."
{
    app composer install --no-interaction --no-progress \
        && app php bin/console assets:install public \
        && app php bin/console cache:clear \
        && app php bin/console doctrine:migrations:migrate --no-interaction --allow-no-migration
} > "$logs/prepare" 2>&1 || { cat "$logs/prepare"; exit 1; }

# Asks GitHub, which soon refuses a shared machine that doesn't sign in. So CI passes its token, to this check only.
audit_js() { docker compose -f compose.dev.yaml exec -T -e GITHUB_TOKEN app php bin/console importmap:audit; }

# These don't depend on each other, so they run together.
names=()
pids=()
check() {
    local name="$1"
    shift
    "$@" > "$logs/$name" 2>&1 &
    names+=("$name")
    pids+=($!)
}

spdx() {
    local without
    without="$(git ls-files --cached --others --exclude-standard '*.php' '*.sh' '*.py' '*.js' '*.css' '*.yaml' '*.neon' bin/console docker Dockerfile \
        | grep -vE '^(assets/vendor/|config/|importmap\.php|translations/)' | xargs grep -L 'SPDX-License-Identifier: AGPL-3.0-or-later')"
    [ -z "$without" ] || { echo "No SPDX line in:"; echo "$without"; return 1; }
}
# The functional tests take the longest, so they run in parts. Each has a database, files and a cache of its own.
parts=4
functional() {
    local files
    # By size, so that the parts take about equally long.
    mapfile -t files < <(ls -S tests/Functional/*Test.php | awk -v part="$1" -v parts="$parts" 'NR % parts == part')
    app env TEST_TOKEN="$1" APP_CACHE_DIR="var/cache/part$1" sh -ec '
        php bin/console cache:clear --env=test --no-debug
        php bin/console doctrine:database:create --env=test --if-not-exists
        php bin/console doctrine:migrations:migrate --env=test --no-interaction --allow-no-migration
        vendor/bin/phpunit --do-not-record-test-run-history --log-junit "var/junit$TEST_TOKEN.xml" "$@"' sh "${files[@]}"
}
licences() { app composer licenses --format=json | app php scripts/check-licences.php; }
image_tags() {
    diff <(scripts/image-tags.sh v1.2.3 Host/App | paste -sd' ') <(echo host/app:{1.2.3,1.2,1,latest,rc,beta}) \
        && diff <(scripts/image-tags.sh v1.2.3-rc.1 host/app | paste -sd' ') <(echo host/app:{1.2.3-rc.1,rc,beta}) \
        && diff <(scripts/image-tags.sh v1.2.3-beta.1 host/app | paste -sd' ') <(echo host/app:{1.2.3-beta.1,beta}) \
        && diff <(scripts/image-tags.sh v1.2.3-dev.1 host/app | paste -sd' ') <(echo host/app:{1.2.3-dev.1,dev}) \
        && ! scripts/image-tags.sh v1.2 host/app 2> /dev/null
}
# What the start script makes of the thread settings: two for each processor unless a number is given, never
# more than the most there may be, and no start with something that isn't a number.
threads() {
    local usual
    usual="$(($(app nproc) * 2))"
    started() { app env "$@" sh docker/entrypoint.sh sh -c 'echo "$PHP_THREADS"'; }
    [ "$(started)" = "$usual" ] \
        && [ "$(started PHP_THREADS=0 PHP_MAX_THREADS=auto)" = "$usual" ] \
        && [ "$(started PHP_THREADS=3)" = 3 ] \
        && [ "$(started PHP_MAX_THREADS=1)" = 1 ] \
        && [ "$(started PHP_MAX_THREADS=1000)" = "$usual" ] \
        && ! started PHP_THREADS=many 2> /dev/null
}

check composer app composer validate --strict
check audit app composer audit
check audit-js audit_js
check licences licences
check spdx spdx
check image-tags image_tags
check threads threads
check container app php bin/console lint:container
check twig app php bin/console lint:twig templates
check yaml app php bin/console lint:yaml config translations compose.yaml compose.dev.yaml .github --parse-tags
check translations app php bin/console lint:translations
check schema app php bin/console doctrine:schema:validate
check style app vendor/bin/php-cs-fixer fix --dry-run --diff
check phpstan app vendor/bin/phpstan analyse --memory-limit=1G --no-progress
check tests-unit app env TEST_TOKEN=unit vendor/bin/phpunit --testsuite unit --do-not-record-test-run-history
check javascript app node --experimental-vm-modules --no-warnings tests/js/check.mjs
for ((part = 0; part < parts; part++)); do
    check "tests-functional-$part" functional "$part"
done

failed=0
for i in "${!pids[@]}"; do
    if wait "${pids[$i]}"; then
        echo "ok      ${names[$i]}"
    else
        echo "FAILED  ${names[$i]}"
        sed 's/^/        /' "$logs/${names[$i]}" | tail -60
        failed=1
    fi
done
grep -h "tests," "$logs"/tests-* || true
exit "$failed"
