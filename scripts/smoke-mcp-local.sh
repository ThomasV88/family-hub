#!/usr/bin/env bash
# Self-contained local smoke of the OAuth/MCP edge through the real nginx (phase 18).
# Starts its own throwaway compose project (fh1815n) with nginx on 127.0.0.1:18015, so it never touches the owner's
# running dev stack (port 8080), then runs scripts/smoke-mcp.sh against it and tears everything down (down -v).
# Usage: bash scripts/smoke-mcp-local.sh
set -u

root="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
project="fh1815n"
tmp="$(mktemp -d)"
rc=1
cleaned=0

cleanup() {
    if [ "$cleaned" -eq 0 ]; then
        cleaned=1
        (cd "$root" && docker compose -p "$project" -f compose.yaml -f "$tmp/override.yaml" down -v >/dev/null 2>&1)
        rm -rf "$tmp"
    fi
}
trap cleanup EXIT
trap 'rc=130; exit 130' INT
trap 'rc=143; exit 143' TERM

cd "$root" || exit 1

# Throwaway Passport keys (gitignored storage/framework/testing/passport), generated with the same helper as the tests.
keys_rel="$(docker compose -p "$project" run --rm --no-deps app php -r 'require "vendor/autoload.php"; echo Tests\Support\PassportKeys::ensure();' 2>/dev/null | tail -n1)"
if [ -z "$keys_rel" ]; then
    echo "FAIL: could not provision throwaway Passport keys" >&2
    exit 1
fi
# The app container sees the working tree at /var/www/html, so the container path is what the app must read.
keys_path="$keys_rel"

cat >"$tmp/override.yaml" <<EOF
services:
  nginx:
    ports: !override
      - "127.0.0.1:18015:80"
  app:
    environment:
      PASSPORT_KEYS_PATH: "$keys_path"
EOF

compose() { docker compose -p "$project" -f compose.yaml -f "$tmp/override.yaml" "$@"; }

compose up -d --build --wait app nginx postgres || { echo "FAIL: stack did not start" >&2; exit 1; }
compose run --rm -e DB_USERNAME=fh_owner -e DB_PASSWORD=fh_owner_dev app php artisan migrate --force || { echo "FAIL: migrate" >&2; exit 1; }

BASE_URL="http://127.0.0.1:18015" bash scripts/smoke-mcp.sh
rc=$?
exit "$rc"
