---
phase: 17-rest-api-tokens-issue-30
plan: 01
subsystem: api
tags: [passport, jwt, scopes, tokens, keys]
requires: []
provides:
  - "laravel/passport 13.12 installed by hand, no OAuth routes, api guard"
  - "App\\Api\\ApiScopes (vocabulary generated from Module)"
  - "config/api.php (keys_path, TTLs, lifetimes, throttles)"
  - "api:ensure-client command + ApiClientProvisioner, run by deploy.sh"
  - "PassportSpikeTest (regression guard for Passport upgrades)"
affects: [17-05, 17-07, 17-08]
tech-stack:
  added: ["laravel/passport ^13.12 (v13.12.0)"]
  patterns: ["keys via PASSPORT_KEYS_PATH, never env() outside config", "throwaway test keys generated in tests/bootstrap.php"]
key-files:
  created:
    - config/api.php
    - app/Api/ApiScopes.php
    - app/Api/Tokens/ApiClientProvisioner.php
    - app/Console/Commands/EnsureApiClient.php
    - database/migrations/2026_12_04_00000{1..5}_create_oauth_*_table.php
    - tests/Support/PassportKeys.php
    - tests/Unit/Api/ApiScopesTest.php
    - tests/Feature/Api/PassportSpikeTest.php
  modified:
    - composer.json
    - composer.lock
    - config/auth.php
    - app/Models/User.php
    - app/Providers/AppServiceProvider.php
    - scripts/deploy.sh
    - compose.server.yaml
    - .gitignore
    - phpunit.xml
    - tests/bootstrap.php
decisions:
  - "P-01 keys: config('api.keys_path') = env PASSPORT_KEYS_PATH or storage; servers mount ./secrets/passport read-only into the app service only at /var/www/html/secrets/passport"
  - "P-02: unlimited = 20-year JWT (proven representable); api_grants.expires_at is the authority"
  - "P-10: access 60 min, refresh 30 d, personal default 30 d, all from config/api.php"
  - "P-13: deletion is the scope `delete` in tokensCan"
metrics:
  tasks_completed: "2 of 3 (Task 3 is the owner checkpoint, not performed)"
  commits: [c619812, c9d8e93]
---

# Phase 17 Plan 01: Passport spike Summary

Passport 13.12 is installed by hand (no `install:api`, no `passport:install`) with the api guard, a scope vocabulary generated from `Module`, config-driven TTLs and key path, an idempotent personal access client command hooked into deploy, and a Pest spike that proves the behaviours the rest of the phase relies on.

## Commits

- c619812 feat(17-01): install Passport by hand, scope vocabulary and api config
- c9d8e93 feat(17-01): API keys, client provisioner, deploy hook and Passport spike test

## Spike notes

| Behaviour | Result | Evidence |
|---|---|---|
| Per-token TTL via static `Passport::personalAccessTokensExpireIn` in try/finally | Confirmed: JWT `exp` and `oauth_access_tokens.expires_at` both 90 days +-2 min; the next mint gets `personal_default_days` again | PassportSpikeTest |
| Unlimited representation | Confirmed: a 20-year JWT can be minted (exp > 19 years); `api_grants.expires_at` (null) stays the authority | PassportSpikeTest |
| Scope filtering | DIFFERS from research A4: an unregistered scope is NOT silently dropped; the league server throws `OAuthServerException` (invalid_scope), no token row is written. Safer than assumed. 17-05 should still assert stored == requested and map the exception to a validation error | PassportSpikeTest |
| Revocation | Confirmed: after `Token::revoke()` the same Bearer token gets 401 on the next request (DB is checked every request) | PassportSpikeTest |
| Cookie path | Confirmed: web session only, and a forged `laravel_token` cookie (with or without session), give 401 on `auth:api`. No `CreateFreshApiToken` is registered. 17-07 still adds the Bearer-only gate as defence in depth | PassportSpikeTest |
| canSignIn gap | Confirmed: a user with `sign_in_disabled = true` authenticates through the bare guard with a valid token; 17-07 EnsureApiTokenActive must check `canSignIn()` | PassportSpikeTest |
| Key permission check | FINDING: League refuses a key file that is not 0600 or 0660, and this applies to the PUBLIC key too (a 0644 public key fails with "Key file permissions are not correct"). Tests create both files 0600. Servers: both files in the secret mount must be mode 0600 (or 0660) and owned by the prod container user (www-data, uid 82 in the alpine image; dev runs uid 1000) | PassportSpikeTest (first run failed on 0644) |
| Empty key directory | Confirmed: app boots and `/up` answers 200; only minting and validation need keys | PassportSpikeTest |
| No OAuth routes | Confirmed: no route uri starts with `oauth` (test and `route:list`); EndpointMatrixTest unchanged and green | PassportSpikeTest, EndpointMatrixTest |
| `install:api` avoided | Yes; migrations published with `vendor:publish --tag=passport-migrations` and renamed only (column definitions untouched) | git diff |
| Trait clash on User | None: `HasApiTokens` coexists with PasskeyAuthenticatable, TwoFactorAuthenticatable, Notifiable; no `insteadof` needed | pest suite |
| `config/passport.php` | Not published; `Passport::loadKeysFrom` is enough | n/a |
| Personal client lookup | Passport 13 resolves the client per user provider (`provider = users` or null); `ApiClientProvisioner::ensure()` finds or creates it, idempotent (test) | PassportSpikeTest |

## Tests run

- `tests/Unit/Api/ApiScopesTest.php` (5), `tests/Feature/Api/PassportSpikeTest.php` (12), `tests/Feature/HomePageTest.php`, `tests/Feature/Access/EndpointMatrixTest.php`: 296 passed.
- Pint `--test`: PASS (1349 files).
- `bash scripts/check-compose.sh`: OK. `bash -n scripts/deploy.sh`: OK.
- `git ls-files | grep -E '\.(key|pem)$'`: 0 tracked key files.
- Docker project `fh1701` removed with `down -v` after every run.

## Deviations from Plan

- [Rule 1 - Bug in assumption] Research A4 (silent scope filtering) is wrong for Passport 13.12: unknown scopes throw. Spike test and notes rewritten accordingly; no code workaround needed.
- [Rule 3 - Blocking] The test public key had to be 0600 instead of the planned 0644, because League validates both key files.
- `phpunit.xml` sets a relative `PASSPORT_KEYS_PATH`; `tests/bootstrap.php` overrides it with the absolute path after generating the keys (so it is cwd independent).
- `compose.server.yaml`: the `app` service now declares its own `environment` (TZ repeated, because a service-level key replaces the anchor's map) and an explicit volumes list (the `*medical` alias cannot be extended). Functionally the same plus the secret mount.
- `.gitignore`: `/storage/*.key` and `/secrets/` already existed; only `/storage/framework/testing/passport/` was added.

User documentation: no user-visible change (package, config, deploy hook and a test-only spike). Docs ship in 17-08 (help), 17-10 (manual), 17-19 (API section). No `resources/manual/` file touched.

## Known Stubs

None.

## Threat Flags

None beyond the plan's register. T-17-01 (keys): none tracked, test keys gitignored, servers via read-only mount. T-17-03 (cookie path): proven closed. T-17-04 (1-year TTL): all three TTLs overridden. T-17-05: no oauth routes.

## Checkpoint for owner (Task 3, NOT performed)

The owner must confirm:

1. **Key storage approach.** Keys are read from `PASSPORT_KEYS_PATH`; on servers this is the read-only mount `./secrets/passport` -> `/var/www/html/secrets/passport` in the `app` service only (not `worker`, `scheduler`, `ai-worker`), per stack: `/opt/family-hub-staging/secrets/passport/` and `/opt/family-hub/secrets/passport/`, different key pairs, owned by the container user, both `oauth-private.key` and `oauth-public.key` mode 0600 (League rejects 0644, including the public key). Keys generated once per stack by the owner (e.g. `docker compose run --rm app php artisan passport:keys --force` writes to storage, so copy them into the mount, or `openssl genrsa`/`rsa -pubout`) before the first token is created. Until then the app runs and only token creation fails. Alternative the owner may prefer: Passport also reads `PASSPORT_PRIVATE_KEY`/`PASSPORT_PUBLIC_KEY` env values (via `config('passport.*_key')`, would need publishing config/passport.php); not chosen because env values land in app.env shared by worker and scheduler.
2. **Spike results.** All rows above are confirmed except the one difference (unknown scope throws instead of being dropped) and the key-permission finding. Neither needs a fallback; confirm they are acceptable.
3. **Migrations.** The five oauth_* tables (no data) may run on the next staging deploy; production gets them with the phase 19 rollout.
4. **Deploy hook.** `deploy.sh` now runs `php artisan api:ensure-client` after `help:sync`; it prints the client id only and a failure is a warning, not a stop.

Not verified: behaviour on a real server mount (uid/permissions of `secrets/passport`), the compose change beyond `check-compose.sh`, and a real deploy run.

## Self-Check: PASSED

All listed files exist and both commits (c619812, c9d8e93) are in git log.
