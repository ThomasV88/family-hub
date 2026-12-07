---
phase: 18-mcp-server-oauth-issue-30
plan: 03
subsystem: edge-ops
tags: [nginx, service-worker, oauth, mcp, cloudflare, runbook]
requirements: [OPS-01]
key-files:
  created: [resources/js/swBypass.js, tests/js/pwa/swBypass.test.js, tests/Feature/Oauth/OauthNginxConfigTest.php, scripts/smoke-mcp.sh]
  modified: [docker/nginx/snippets/laravel-locations.conf, resources/js/sw.js, scripts/check-nginx-template.sh, docs/ops/server.md]
commits: [c86b7d41, 43c462e0]
---

# Phase 18 Plan 03: Edge and ops for MCP/OAuth Summary

nginx hands /mcp, /oauth/* and /.well-known/* to PHP unlogged, the service worker ignores them, and the runbook carries the exact Cloudflare owner steps.

## Done
- nginx: `location = /mcp`, `location ^~ /oauth/`, `location ^~ /.well-known/`, each `access_log off`, security-headers.conf, fastcgi-app.conf, no rewrite. `access_log off` count 7 (HEAD) -> 10.
- `swBypass.js` `isBypassed()` imported by `sw.js` (early return before respondWith); precache unchanged (SW-PRECACHE OK, 14 entries).
- `scripts/check-nginx-template.sh` extended statically (three locations + dotfile deny keeps well-known exemption).
- `scripts/smoke-mcp.sh` (read-only, 6 checks, PASS/FAIL, non-zero on fail).
- `docs/ops/server.md` section "MCP and OAuth (Phase 18)": endpoints, nginx, four Cloudflare owner actions (WAF skip rule expression, Bot Fight Mode / IP Access Allow for 160.79.104.0/21 and chatgpt-connectors.json, no Access, verify via hotspot), staging 2 min vs production 60 min tokens, Passport keys mount, DCR switch, refresh rotation 10 s grace, JWT aud deviation, what is never logged.

## Verification
- Pest OauthNginxConfigTest + ApiNginxConfigTest: pass (ran in Docker, project fh1803).
- `scripts/check-nginx-template.sh`: CHECK-NGINX OK (nginx -t passes).
- Vitest swBypass + PwaUpdateBanner: 20 passed. `npm run build` + SW-PRECACHE OK.
- Smoke script: `bash -n` OK; against 127.0.0.1:9 prints 6 FAIL lines, exits 1. Against a live stack NOT run (routes arrive in 18-06/18-07; 18-15 runs it).
- Pint (whole repo): FAILS on `app/Models/ApiGrant.php` (fully_qualified_strict_types), a file of the parallel plan 18-02 (uncommitted, not mine). Not fixed here.

## Deviations
- Build run in a scratch copy under the scratchpad because public/build is root-owned; vitest/build used the repo's node_modules mounted read-only-in-effect. Scratch dir contains root-owned build output that could not be deleted (permission); harmless, in scratchpad.
- DOCKER_CONFIG set to an empty temp dir for docker builds (credential helper).
- No other deviations. No user-visible change (ops/edge only; no manual or help topics touched).

## Not verified
- Real HTTP behaviour of the new nginx locations (Authorization pass-through, discovery unchanged) needs the routes from later plans; only `nginx -t` and static checks done.
- Cloudflare steps not performed (owner, phase 19).

## Self-Check: PASSED (files exist, commits c86b7d41 and 43c462e0 present)
