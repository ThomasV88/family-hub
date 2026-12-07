#!/usr/bin/env bash
# Runs the REST API and token suites with cached routes and cached config, as production does (plan 17-19, T-17-69).
# Closure routes would make route:cache fail; env() outside config files would be null under config:cache.
# Throwaway compose project fh1719c; always removed with `down -v`, caches always cleared.
# Usage: bash scripts/verify-api-cached.sh   (run from the repo root)
set -euo pipefail
cd "$(dirname "$0")/.."

P=fh1719c
run() { docker compose -p "$P" run --rm app "$@"; }
cleanup() {
  run php artisan route:clear >/dev/null 2>&1 || true
  run php artisan config:clear >/dev/null 2>&1 || true
  docker compose -p "$P" down -v >/dev/null 2>&1 || true
}
trap cleanup EXIT

# config:cache freezes the environment it is built in, and phpunit.xml sets the test environment only at test time. So the
# <env> entries of phpunit.xml are exported before config:cache (the cached config then points at the test database), and
# the throwaway Passport key directory is made first and passed as an absolute path (the phpunit.xml value is relative).
# Caches live in bootstrap/cache of the bind-mounted source tree, so they must be created and cleared in the same
# container invocation chain; one shell per run keeps that explicit.
read -r -d '' INNER <<'INNER_EOF' || true
set -e
cat > /tmp/test-env.php <<'PHP_EOF'
<?php
foreach (simplexml_load_file('phpunit.xml')->php->env as $e) {
    echo 'export ', $e['name'], '=', escapeshellarg((string) $e['value']), "\n";
}
require 'tests/Support/PassportKeys.php';
echo 'export PASSPORT_KEYS_PATH=', escapeshellarg(Tests\Support\PassportKeys::ensure()), "\n";
PHP_EOF
eval "$(php /tmp/test-env.php)"
php artisan route:cache
php artisan config:cache
trap "php artisan route:clear; php artisan config:clear" EXIT
php -d memory_limit=1G ./vendor/bin/pest tests/Feature/Api tests/Feature/Settings/ApiAccessPageTest.php tests/Feature/Oauth/TokenTest.php tests/Feature/Oauth/RefreshRotationTest.php tests/Feature/Oauth/FullFlowTest.php --compact
INNER_EOF

docker compose -p "$P" run --rm app sh -c "$INNER"
echo "VERIFY-API-CACHED OK"
