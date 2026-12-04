#!/usr/bin/env bash
# Builds the nginx image and validates the rendered server config with `nginx -t`.
# The official entrypoint renders /etc/nginx/templates with envsubst before nginx starts.
set -euo pipefail
cd "$(dirname "$0")/.."

TMP=$(mktemp -d)
trap 'rm -rf "$TMP"' EXIT
DOMAIN=example.test

# The nginx image copies public/ from the app image (single asset build). The config check does not need the
# real assets, so a stub app image with an empty public/ keeps this check fast.
printf 'FROM busybox\nRUN mkdir -p /var/www/html/public\n' | docker build -q -t fh-app-stub - >/dev/null
docker build -q -f docker/nginx/Dockerfile --build-arg APP_IMAGE=fh-app-stub -t fh-nginx-check . >/dev/null

mkdir -p "$TMP/live/$DOMAIN"
openssl req -x509 -newkey rsa:2048 -nodes -days 1 -subj "/CN=$DOMAIN" \
  -keyout "$TMP/live/$DOMAIN/privkey.pem" -out "$TMP/live/$DOMAIN/fullchain.pem" 2>/dev/null

# --add-host app: nginx resolves the php-fpm upstream name at config load
docker run --rm --add-host app:127.0.0.1 \
  -e APP_DOMAIN="$DOMAIN" -e NGINX_PROXY_PROTOCOL=proxy_protocol -e STACK_ENV=staging \
  -v "$TMP/live:/etc/letsencrypt/live:ro" \
  fh-nginx-check nginx -t

# Body limits: the medical upload URLs (web and API) are the only ones at 12m, and no location raises the limit beyond that.
SNIP=docker/nginx/snippets/laravel-locations.conf
[ "$(grep -c 'client_max_body_size 12m' "$SNIP")" = 2 ] || { echo "FAIL: expected exactly two 12m limits (web and API upload)" >&2; exit 1; }
grep -B1 'client_max_body_size 12m' "$SNIP" | grep -q '/health/people/\[0-9a-f-\]{36}/documents\$' \
  || { echo "FAIL: the 12m limit is not on the medical upload location" >&2; exit 1; }
grep -B2 'client_max_body_size 12m' "$SNIP" | grep -q '\^/api/v1/health/people/\[0-9a-f-\]{36}/documents\$' \
  || { echo "FAIL: the API document upload has no 12m limit" >&2; exit 1; }
while read -r v; do
  n="${v%m}"
  [ "$n" -le 12 ] || { echo "FAIL: body limit $v exceeds 12m" >&2; exit 1; }
done < <(grep -rhoE 'client_max_body_size [0-9]+m' docker/nginx | awk '{print $2}')

# Every web upload regex has an API twin with the same limit, and each API upload location writes no access log.
for pair in \
  '^/wishlist/wishes/[0-9]+/image$ ^/api/v1/wishlist/wishes/[0-9]+/image$ 8m' \
  '^/shopping/(catalog|stores)/[0-9]+/image$ ^/api/v1/shopping/(catalog|stores)/[0-9]+/image$ 8m' \
  '^/recipes/[0-9]+/photos$ ^/api/v1/recipes/[0-9]+/photos$ 8m' \
  '^/finance/import(/preview)?$ ^/api/v1/finance/import(/preview)?$ 3m'; do
  read -r web api limit <<<"$pair"
  for re in "$web" "$api"; do
    awk -v re="$re" -v lim="$limit" 'index($0, "location ~ " re " {") {f=1} f&&/client_max_body_size/{ if ($0 ~ "client_max_body_size " lim ";") ok=1 } f&&/^ *\}/{exit} END{exit ok?0:1}' "$SNIP" \
      || { echo "FAIL: upload location $re lacks the $limit limit" >&2; exit 1; }
  done
  awk -v re="$api" 'index($0, "location ~ " re " {") {f=1} f&&/access_log off;/{ok=1} f&&/^ *\}/{exit} END{exit ok?0:1}' "$SNIP" \
    || { echo "FAIL: API upload location $api logs access" >&2; exit 1; }
done

# Public shopping links carry a secret in the path: the /s/ location must exist and must not write an access log.
awk '/location ~ \^\/s\/\[A-Za-z0-9_-\]\+\(\/\.\*\)\?\$ \{/{f=1} f&&/access_log off;/{ok=1} f&&/^\}/{exit} END{exit ok?0:1}' "$SNIP" \
  || { echo "FAIL: the /s/ location is missing or logs access" >&2; exit 1; }

# The same location must send no-referrer only: it must use the dedicated snippet (not the shared one with
# strict-origin-when-cross-origin) and that snippet must carry exactly the shared headers otherwise.
awk '/location ~ \^\/s\/\[A-Za-z0-9_-\]\+\(\/\.\*\)\?\$ \{/{f=1} f&&/security-headers-shared-link\.conf/{ok=1} f&&/security-headers\.conf/{bad=1} f&&/^\}/{exit} END{exit (ok&&!bad)?0:1}' "$SNIP" \
  || { echo "FAIL: the /s/ location must include security-headers-shared-link.conf only" >&2; exit 1; }
SH_DIR="$(dirname "$SNIP")"
diff <(grep '^add_header' "$SH_DIR/security-headers.conf" | grep -v 'Referrer-Policy') \
     <(grep '^add_header' "$SH_DIR/security-headers-shared-link.conf" | grep -v 'Referrer-Policy') >/dev/null \
  || { echo "FAIL: security-headers-shared-link.conf drifted from security-headers.conf" >&2; exit 1; }
grep -q 'Referrer-Policy "no-referrer"' "$SH_DIR/security-headers-shared-link.conf" \
  || { echo "FAIL: the shared-link headers must set Referrer-Policy no-referrer" >&2; exit 1; }

# The REST API location must exist, must not write an access log (query strings carry search terms) and must repeat the
# security headers (add_header in a location discards inherited ones).
awk '/location \^~ \/api\/ \{/{f=1} f&&/access_log off;/{a=1} f&&/security-headers\.conf/{h=1} f&&/^\}/{exit} END{exit (a&&h)?0:1}' "$SNIP" \
  || { echo "FAIL: the /api/ location is missing, logs access or lacks the security headers" >&2; exit 1; }

# MCP and OAuth: codes, tokens and state travel in URLs, headers and bodies, so none of these locations may write an access
# log, and each must repeat the security headers and hand over to PHP.
for loc in 'location = /mcp {' 'location ^~ /oauth/ {' 'location ^~ /.well-known/ {'; do
  awk -v loc="$loc" '$0 == loc {f=1} f&&/access_log off;/{a=1} f&&/security-headers\.conf/{h=1} f&&/fastcgi-app\.conf/{p=1} f&&/^\}/{exit} END{exit (a&&h&&p)?0:1}' "$SNIP" \
    || { echo "FAIL: '$loc' is missing, logs access or lacks the security headers or PHP handover" >&2; exit 1; }
done
grep -q 'location ~ /\\.(?!well-known) {' "$SNIP" || { echo "FAIL: the dotfile deny must keep excluding /.well-known" >&2; exit 1; }

# API tokens travel in the Authorization header and bodies carry data: nginx must log neither.
if grep -rqiE 'http_authorization' docker/nginx; then
  echo "FAIL: an nginx template or snippet references \$http_authorization (the bearer token would reach logs)" >&2; exit 1
fi
if grep -rn 'log_format' docker/nginx | grep -q 'request_body'; then
  echo "FAIL: a log_format contains \$request_body" >&2; exit 1
fi

echo "CHECK-NGINX OK"
