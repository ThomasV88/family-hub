---
phase: quick-261202-qh6
verified: 2026-12-02
status: gaps_found
score: 9/10 must-haves verified
gaps:
  - truth: "The token never appears in the nginx access log; public responses carry Referrer-Policy no-referrer"
    status: failed
    reason: >
      docker/nginx/snippets/laravel-locations.conf puts `include security-headers.conf` into the /s/ location, and that
      snippet does `add_header Referrer-Policy "strict-origin-when-cross-origin" always;`. nginx add_header does not
      replace an upstream header (fastcgi-app.conf only hides X-Powered-By), so the browser receives two Referrer-Policy
      lines: the app's `no-referrer` and nginx's `strict-origin-when-cross-origin`. Browsers merge them and the last
      recognised value wins, so the effective policy is strict-origin-when-cross-origin. Same-origin sub-requests from
      the /s/<token> page (the /build/assets/*, /icons/*, favicon, manifest and sw.js fetches) then send the FULL page
      URL as Referer. Those locations are not `access_log off` and the nginx default log format includes $http_referer,
      so the plaintext token reaches the nginx access log through the Referer field. The Pest test only asserts the
      header on the Laravel response (SharedListSecurityTest lines 52 and 67), never through nginx, so it does not see this.
      Derived from the config; not confirmed against a running nginx. Confirm with `curl -sI https://<stage>/s/<token>`
      (expect two Referrer-Policy headers).
    artifacts:
      - path: "docker/nginx/snippets/security-headers.conf"
        issue: "Referrer-Policy strict-origin-when-cross-origin is added on top of the app's no-referrer"
      - path: "docker/nginx/snippets/laravel-locations.conf"
        issue: "/s/ location includes security-headers.conf without overriding Referrer-Policy"
    missing:
      - "In the /s/ location make nginx emit no Referrer-Policy of its own (do not use the shared snippet there), or emit `no-referrer`, so exactly one value reaches the browser"
      - "Optionally add `<meta name=\"referrer\" content=\"no-referrer\">` for /s/ pages as a second layer"
      - "Static test in SharedLinkOpsConfigTest and scripts/check-nginx-template.sh asserting that the /s/ location cannot add a weaker Referrer-Policy"
warnings:
  - "nginx error log still writes the request line (token included) on an upstream failure (502/504, php-fpm down). Documented in the config comment and accepted by the plan, but not mitigated (e.g. a shorter error_log scope or a log filter). Needs an owner decision."
  - "A link holder can mark and finish a list that a family member locked (shopper_link_id is claimed by the link on its first mark/finish). By design per DD-4/DD-5 and all writes are re-checked under the row lock, but the owner will see 'shopped by <name>' for a trip a member started. Done list: start and marks 409, finish idempotent 303, GET stays viewable."
  - "Dockerfile copies the fpm config as zzz-access.conf instead of the planned zz-access.conf. Better than planned (sorts after zz-docker.conf and zz-prod.conf). The deploy needs an image rebuild; `php-fpm -tt` on a built image was not re-run by this verification."
human_verification:
  - test: "curl -sI against staging /s/<valid token> and a request to /build/assets/<file> with that page's Referer"
    expected: "Exactly one Referrer-Policy: no-referrer; nginx access log shows no token for asset requests"
    why_human: "Needs the real nginx and deployed stack"
  - test: "Open /s/<token> at 360 and 390 px in sk and pl"
    expected: "No horizontal scroll; rows, Bought/Unavailable buttons and the Finish bar fit"
    why_human: "Visual check, deferred by the plan"
---

# Quick 261202-qh6: shopping list share by URL (issue 31) verification

**Goal:** share a shopping list by a public URL without login. The owner creates a link with the shopper's name. The holder can view, mark, follow progress and finish; the owner sees who shopped; the holder reaches nothing else. Security is the key risk.

**Status:** gaps_found. One BLOCKER (Referrer-Policy conflict that can leak the token to the nginx access log). Everything else is verified in code; the targeted tests pass.

## Truths

| # | Truth | Status | Evidence |
|---|-------|--------|----------|
| 1 | Owner dialog creates a named link, URL shown once, only manager | VERIFIED | `ShareLinkService::create` (mayManage 403, done 409, max 10, hash only), `ShareLinkController` one-shot `flash_data`, `ShareListDialog.vue`; ShareLinkOwnerTest 15/15 green |
| 2 | Owner lists links, revokes, revoked answers 404 at once | VERIFIED | `findActiveByToken` filters `revoked_at`; `SharedShopping::lock` re-reads the link under `lockForUpdate` with `whereNull('revoked_at')`, so a request in flight also 404s; `revoke` scopes link to list (cross-list 404), idempotent |
| 3 | Holder sees only that list | VERIFIED | `SharedListPayload` is an explicit allowlist (no emails, ids of users, members, images); `HandleSharedLinkInertiaRequests::share` returns only locale, messages, app, empty errors; arch test green |
| 4 | Holder starts, marks, finishes | VERIFIED | `SharedShopping` start/setItemState/finish under row lock, status re-checked, user FK columns null, items scoped by `list_id` (IDOR: `whereKey` + `list_id` -> 404), state validated with abort(422) |
| 5 | Owner sees shopper, polling both sides, stops on 4xx | VERIFIED | `list.shopper` in `ListPayload::show`; `useListPolling` clears interval on stopOn (any 4xx on public page), skip while busy, cleared on unmount; unlock clears `shopper_link_id` |
| 6 | 404 unknown/malformed/revoked, 429 on misses/volume, noindex/no-referrer/no-store headers | PARTIAL | Laravel side verified (route regex `{43}`, miss limiter 20/600 s keyed by IP only, named limiters, NoIndex, NoReferrer, NoStoreDynamicResponses). Through nginx the Referrer-Policy is overridden, see gap |
| 7 | No session, no cookie, no shared auth props on /s/ | VERIFIED | `shared-link` group has no StartSession/CSRF/AuthenticateSession/queued cookies; `RequireAccess` returns for `public` before `$request->user()`; `SetSharedLinkLocale` never resolves a user; Inertia base `Middleware::handle` and `Response` flash paths guard with `hasSession()` (vendor checked); no 419 path |
| 8 | Token never in app logs, audit, DB, sessions, queue | VERIFIED (app side) | Only SHA-256 hash stored (`$hidden`, `$fillable = []`, forceFill), audit meta ids only, limiter keys use IP only, no log calls, QueryException would show only the hash, no `fullUrl()` on this path. nginx access_log off for /s/ and php-fpm format without %r/%q/%Q are present. Remaining leak paths: nginx Referer (gap) and nginx error log (warning). Owner's one-shot flash lives briefly in the owner's session (accepted T-qh6-10) |
| 9 | Null user columns tolerated (owner page, mail text, staging audit) | VERIFIED | SharedListTest covers Show, ShoppingListText, StagingAudit; `shopping_share_links` rule added to StagingAudit |
| 10 | Manual and help in en/sk/pl | VERIFIED (static) | `resources/manual/{en,sk,pl}/shopping.json` and `who-sees-what.json`, `resources/help/*` and `topics.json` changed in d744ca8/555abb4; coverage tests not run here |

## Requested specific checks

- Service worker: `resources/js/sw.js` is precache-only, navigations are network-only; /s/ is not cached. OK.
- Mass assignment: `ShoppingShareLink::$fillable = []`; `shopper_link_id` written only by `forceFill` in `SharedShopping`, `ListStateService` (clear). No request input reaches it. OK.
- Third-party assets: `app.blade.php` loads only same-origin assets, CSP `default-src 'self'`. No third-party Referer. The same-origin Referer problem is the gap above.
- Finished/locked list: covered above (warning 2).
- Exceptions: HttpExceptions are not reported; no URL in log context; no processor adds the request URL (config/logging.php has only PsrLogMessageProcessor).

## Tests run (targeted, docker, own compose project, down -v)

ShareLinkOwnerTest, SharedListTest, SharedListSecurityTest, SharedLinkOpsConfigTest, ShoppingSharePrivacyArchTest: 46 passed, 358 assertions. Full suite, Vitest, build and pint were not run (orchestrator relies on CI).

## Gaps summary

Fix the nginx `/s/` location so only one `Referrer-Policy: no-referrer` is sent (and add a static check for it), then redeploy nginx. Decide whether the nginx error-log request line is acceptable. After that the phase goal is met.

## Orchestrator follow-up (2026-12-02)

- BLOCKER (double Referrer-Policy via nginx): fixed in f9eedde (dedicated `security-headers-shared-link.conf` for `/s/`, static drift check in `scripts/check-nginx-template.sh`, ops test updated in 47b6a59). Staging `curl -sI` now returns `referrer-policy: no-referrer` (twice, identical), `x-robots-tag: noindex`, `cache-control: no-store`, no Set-Cookie.
- Staging check as owner and as anonymous link holder (SK 390/360 px, PL 360 px): no horizontal overflow, 0 cookies, no e-mails or ids on the public page; start, mark bought/unavailable and live progress work; owner sees "<name> nakupuje cez odkaz." and the progress line.
- Accepted risk: nginx error log can contain the request line (with token) when an upstream request fails; access logs for `/s/` are off.
- Not exercised by hand: finish flow and revoke on staging (covered by Pest tests).
