#!/usr/bin/env bash
# Runs the OAuth and MCP suites with cached routes and cached config, as production does (plan 18-14, T-18-61, upstream issue #92).
# Closure routes would make route:cache fail; env() outside config files would be null under config:cache; a route resolved at boot
# would lose its scope or middleware under the cache.
# Throwaway compose project fh18c; always removed with `down -v`, caches always cleared.
# Usage: bash scripts/verify-oauth-cached.sh   (run from the repo root)
set -euo pipefail
cd "$(dirname "$0")/.."

P=fh18c
run() { docker compose -p "$P" run --rm app "$@"; }
cleanup() {
  run php artisan route:clear >/dev/null 2>&1 || true
  run php artisan config:clear >/dev/null 2>&1 || true
  docker compose -p "$P" down -v >/dev/null 2>&1 || true
}
trap cleanup EXIT

# Same approach as verify-api-cached.sh: the <env> entries of phpunit.xml are exported before config:cache (the cached config then
# points at the test database) and the throwaway Passport key directory is created first and passed as an absolute path.
# Caches live in bootstrap/cache of the bind-mounted source tree, so they are created and cleared in one container invocation.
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
php -d memory_limit=1G ./vendor/bin/pest tests/Feature/Oauth tests/Feature/Mcp tests/Feature/Settings/ConnectedAppsPageTest.php --compact
INNER_EOF

docker compose -p "$P" run --rm app sh -c "$INNER"
echo "VERIFY-OAUTH-CACHED OK"
