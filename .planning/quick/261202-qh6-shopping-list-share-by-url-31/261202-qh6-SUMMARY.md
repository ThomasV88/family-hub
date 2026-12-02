---
phase: quick-261202-qh6
plan: 01
subsystem: shopping
tags: [laravel, inertia, vue, share-link, privacy, sessionless, nginx, php-fpm]
requires: []
provides:
  - Public, named, revocable share link for one shopping list (GitHub issue 31)
affects: [shopping, manual, help, ops]
key-decisions:
  - "Token: 32 random bytes base64url (43 chars), only the SHA-256 hash is stored (DD-1)"
  - "The full URL is shown once to the owner (one-shot session flash); no encrypted copy is kept (DD-2)"
  - "/s/ routes live in a sessionless shared-link middleware group registered through withRouting(then:)"
  - "php-fpm access log drop of the request URI is a file named zzz-access.conf (the image ships zz-docker.conf, not docker.conf)"
requirements-completed: [ISSUE-31]
---

# Quick 261202-qh6: Shopping list share by URL (#31) Summary

An owner creates a named, revocable link to a shopping list. Whoever holds it can, without signing in, view that one list,
start the shopping, mark items Bought or Unavailable, and finish. The owner sees who shopped and live progress.

## Commits (main, not pushed)

| Task | Commit | Message |
|------|--------|---------|
| 1 | 33c9e81 | feat(quick-261202-qh6): shopping share links for list owners |
| 2 | deb955f | feat(quick-261202-qh6): sessionless public shopping link routes |
| 3 | 555abb4 | feat(quick-261202-qh6): share dialog and public shopping page |
| 4 | d744ca8 | docs(quick-261202-qh6): access-log hardening, manual and help for shared shopping links (`Fixes #31`) |

## What was built

- Data: `shopping_share_links` (hash only, revoked_at, last_used_at) and `shopping_lists.shopper_link_id`; `ShareLinkService`
  (create/revoke/lookup, max 10 active links), `ShoppingAccess::canShare`, abilities.share, owner payload (`shareLinks`,
  `list.shopper`), audit events `shopping_share_created|revoked|finished` (ids only, group account).
- Public side: `/s/{token}` GET plus PUT lock, PUT items/{id}/state, POST finish under a `shared-link` middleware group (no
  StartSession, CSRF, AuthenticateSession, cookies queueing, HandleInertiaRequests). `HandleSharedLinkInertiaRequests` shares
  only locale, messages, app and empty errors. `SharedShopping` mirrors `ListStateService` with user columns null and a row
  lock; `SharedListPayload` is an explicit allowlist. Per-IP read/write limiters plus a miss limiter (20 per 10 min -> 429).
  Headers: X-Robots-Tag noindex, Referrer-Policy no-referrer, Cache-Control no-store.
- UI: `ShareListDialog` (one-time URL, Copy, link list, revoke), share button and shopper banner and 10 s polling on
  `Shopping/Show`, `PublicLayout` (with `UiToastRegion`), `Shopping/Shared` (marks, progress, finish, polling that stops on any
  4xx), `useListPolling`.
- Ops: nginx `^/s/` location with `access_log off`; `docker/app/php-fpm-access.conf` (no %r, %q, %Q) copied in the base stage;
  `check-nginx-template.sh` assertion; `SharedLinkOpsConfigTest`.
- Docs: manual topic `shopping` (new section `share`) and `who-sees-what` row in en/sk/pl; help tip `shopping.share` (new) and
  `shopping.lock` reworded in en/sk/pl; audit texts and all UI strings in `lang/en|sk|pl.json`.

## Plan-checker warnings folded in

1. `UiToastRegion` is mounted in `PublicLayout.vue`; `SharedPage.test.js` proves a failed mark shows a toast message.
2. `RequireAccess` now returns for `access:public` before calling `$request->user()`; new `SetSharedLinkLocale` (subclass of
   `SetLocale` with `storedLocale()` returning null) never resolves the user. `SharedListSecurityTest` has a signed-in user
   plus remember-me (recaller) cookie case: no Set-Cookie, no query on `sessions`, no `remember_token` or user-by-id lookup.
3. `DB::listen` asserts no query touches `sessions` during /s/ requests (phpunit forces the array session driver).
4. Header assertions (noindex, no-referrer, no-store) are scoped to matched 404s (unknown or revoked 43-char tokens); a
   comment in the test says malformed tokens are router 404s that nginx covers.

## Deviations from Plan

- **[Rule 3] php-fpm file name.** The base image ships `zz-docker.conf` (not `docker.conf`) and the plan's `zz-access.conf` would
  sort before it. The file is installed as `zzz-access.conf` so it loads after `zz-docker.conf` and `zz-prod.conf`.
  `php-fpm -tt` on the built dev image shows `access.format = %R - %t "%m" %s %{mili}d ms %{kilo}M kB`.
- **[Rule 2] Staging audit.** Added a `shopping_share_links` rule to `staging:audit` (link names and creators are real data
  typed by a member), same rule as stores.
- **Finish bar.** `Shared.vue` has its own sticky bar instead of `StickyActionBar`: that component reads the signed-in shell
  (`useShell`, bottom-nav height) which does not exist on the public layout, and it hides its button while items are pending.
  The bar shows the Finish button always, disabled while items are pending.
- **Share dialog on a finished list.** The share button also shows on a finished list when an active link exists, so the owner
  can still revoke it (the create form is hidden there). The button is hidden otherwise, as the plan says.
- **Audit table.** `AuditTable.vue` needed no code change: its default branch renders `audit.detail.<event>`. A Vitest case
  covers the three events in en/sk/pl instead.
- **Help text `shopping.lock`** reworded (marks now refresh within seconds instead of after a reload), en/sk/pl.

## Verification

- Pint clean. Pest: ShareLinkOwnerTest, SharedListTest, SharedListSecurityTest, SharedLinkOpsConfigTest, EndpointMatrixTest,
  ShoppingSharePrivacyArchTest and the Shopping, Access, Security, Audit, Unit/Arch, Manual suites green (full-suite result below).
- Full Pest suite (docker, 798 s): 4339 passed, 1 skipped, 1 failed. The one failure was my own `SharedLinkOpsConfigTest` (a regex
  delimiter bug, fixed and re-run green: 4/4). No other failure.
- Full Vitest suite: 7263 passed, 1 failed (`i18n-phase11` pinned the manual section ids; updated for the new `share` section, then 21/21
  green). Earlier runs only showed load-related axe timeouts in `HelpSettingsPage`, which passes alone.
- Vitest: tests/js/shopping (ShareListDialog, SharedPage incl. axe in en/sk/pl and fake-timer polling stops after 404 and 429,
  ShowShare), settings (audit), help, manual, a11y sweep, i18n green. One run showed HelpSettingsPage axe timeouts under CPU load
  (parallel run); that file passes alone (16/16), so it is load flakiness, not a regression.
- `npm run build` (incl. check-sw-precache): the repo's `public/build` is root-owned (written by docker), so the build failed
  to empty it. The build was run in a scratch copy of the tree and printed `SW-PRECACHE OK`. `resources/js/sw.js` is unchanged
  (network-only navigations, no /s/ caching).
- `scripts/check-nginx-template.sh`: `CHECK-NGINX OK` (includes the new `/s/` access_log assertion).

## Not verified

- **Mobile layout at 360/390 px was NOT checked in a browser** (no locally running app/seed). The public page reuses
  `ShoppingItemRow`/`MarkButtons`/`ShoppingProgress` unchanged and adds a flex-wrap sticky bar; check `/s/{token}` in sk and pl
  at 360 and 390 px (item rows, Bought/Unavailable buttons, Finish bar, owner dialog) before release.
- nginx still writes the request line into its ERROR log on failed upstream requests; only the access log is switched off.
  Cloudflare sees the URL (accepted, DD-11).

## Touched manual files (user documentation rule)

- resources/manual/en/shopping.json, resources/manual/sk/shopping.json, resources/manual/pl/shopping.json (new section `share`,
  reworded progress line in `lock-and-shop`)
- resources/manual/en/who-sees-what.json, resources/manual/sk/who-sees-what.json, resources/manual/pl/who-sees-what.json (new row)
- Help: resources/help/topics.json, en.json, sk.json, pl.json (new `shopping.share`, reworded `shopping.lock`)

**SK and PL texts (manual, help, lang) are drafts for native review.**

## Deploy notes (no deploy done, nothing pushed)

- Rebuild the **app** image (php-fpm access format file `zzz-access.conf`) and the **nginx** image (`/s/` location); nginx and
  php-fpm config both changed. Run the migration `2026_12_06_100000_create_shopping_share_links`. `php artisan help:sync` runs on
  deploy and carries the new help tip.
- No new env vars. The stack needs the edge proxy unchanged (the `/s/` path is served by the same nginx host).

## Known Stubs

None.

## Threat Flags

None beyond the plan's threat model (the new public surface is `/s/*`, covered by T-qh6-01..10).
