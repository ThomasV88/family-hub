#!/usr/bin/env bash
# Read-only smoke test of the OAuth discovery documents and the MCP endpoint (phase 18).
# Usage: BASE_URL=https://family-hub-stage.vostack.dev bash scripts/smoke-mcp.sh
# Sends only GET and one unauthenticated POST /mcp. Prints PASS/FAIL per check, never response bodies.
set -euo pipefail

BASE_URL="${BASE_URL:-http://localhost:8080}"
BASE_URL="${BASE_URL%/}"
BODY=$(mktemp)
HEAD=$(mktemp)
trap 'rm -f "$BODY" "$HEAD"' EXIT

fails=0
pass() { echo "PASS: $1"; }
fail() { echo "FAIL: $1"; fails=$((fails + 1)); }
warn() { echo "WARN: $1"; }

# request METHOD PATH -> sets CODE; body in $BODY, headers in $HEAD
request() {
  CODE=$(curl -s --max-time 10 -X "$1" -D "$HEAD" -o "$BODY" -w '%{http_code}' "$BASE_URL$2" 2>/dev/null) || CODE=000
}

# 1. protected resource metadata
request GET /.well-known/oauth-protected-resource/mcp
if [ "$CODE" = 200 ] && grep -q '"resource"' "$BODY"; then
  # json_encode may escape slashes, so compare with the backslashes removed
  if tr -d '\\ ' <"$BODY" | grep -qF "\"resource\":\"$BASE_URL/mcp\""; then
    pass "protected-resource metadata names $BASE_URL/mcp"
  else
    warn "protected-resource 'resource' differs from $BASE_URL/mcp (BASE_URL may differ from APP_URL)"
    pass "protected-resource metadata answers 200 JSON"
  fi
else
  fail "GET /.well-known/oauth-protected-resource/mcp returned HTTP $CODE or no resource field"
fi

# 2. authorization server metadata
request GET /.well-known/oauth-authorization-server
if [ "$CODE" = 200 ] && tr -d ' \n' <"$BODY" | grep -q '"code_challenge_methods_supported":\["S256"\]'; then
  pass "authorization-server metadata offers S256 only"
else
  fail "GET /.well-known/oauth-authorization-server returned HTTP $CODE or no S256-only code_challenge_methods_supported"
fi

# 3. unauthenticated MCP call -> 401 with resource_metadata challenge
request POST /mcp
if [ "$CODE" = 401 ] && grep -qi '^www-authenticate:.*resource_metadata=' "$HEAD"; then
  pass "POST /mcp without token answers 401 with resource_metadata"
else
  fail "POST /mcp without token returned HTTP $CODE or no resource_metadata in WWW-Authenticate"
fi

# 4. GET /mcp is not allowed (no SSE stream)
request GET /mcp
if [ "$CODE" = 405 ]; then pass "GET /mcp answers 405"; else fail "GET /mcp returned HTTP $CODE (expected 405)"; fi

# 5. dotfiles stay denied
request GET /.env
if [ "$CODE" = 403 ]; then pass "GET /.env answers 403"; else fail "GET /.env returned HTTP $CODE (expected 403)"; fi

# 6. authorize with an unknown client is answered by the application, not a 5xx
request GET '/oauth/authorize?client_id=00000000-0000-0000-0000-000000000000&response_type=code'
if [ "$CODE" != 000 ] && [ "$CODE" -lt 500 ] && grep -qi '<html' "$BODY"; then
  pass "GET /oauth/authorize with an unknown client answers an HTML page (HTTP $CODE)"
else
  fail "GET /oauth/authorize with an unknown client returned HTTP $CODE or no HTML page"
fi

if [ "$fails" -gt 0 ]; then
  echo "SMOKE-MCP FAILED ($fails failing checks) against $BASE_URL"
  exit 1
fi
echo "SMOKE-MCP OK against $BASE_URL"
