---
phase: 17-rest-api-tokens-issue-30
plan: 14
subsystem: api
tags: [api, wishlist, privacy, reservations]
requires: [17-03, 17-11, 17-12, 17-13]
provides:
  - 26 Wishlist capabilities (17 owner/group/occasion, 9 giver)
  - OwnWishResource, GroupResource, OccasionResource (reservation-blind allowlists), GiverWishResource
  - App\Wishlist\Giving\GroupChanges, GiverWishCard
  - WishlistPrivacy::apiSurfaces / apiUrls / captureApi (leak-suite adapter)
key-files:
  created:
    - app/Api/Capabilities/Wishlist/WishlistCapabilities.php
    - app/Api/Capabilities/Wishlist/Owner/*.php (GetOwnList, CreateWish, UpdateWish, DeleteWish, MarkReceived, UnmarkReceived, ListOccasions, CreateOccasion, UpdateOccasion, DeleteOccasion, SetMemberDates, SearchNamedays, OwnerWishes, OccasionInput)
    - app/Api/Capabilities/Wishlist/Groups/*.php (CreateGroup, UpdateGroup, DeleteGroup, SetGroupMembers, LeaveGroup)
    - app/Api/Capabilities/Wishlist/Giving/*.php (GetMemberList, GetGroupList, ReserveWish, CancelReservation, OpenCobuy, CloseCobuy, SetContribution, WithdrawContribution, ListGiftShopping, GiverWishes)
    - app/Api/Resources/Wishlist/Owner/{OwnWishResource,GroupResource,OccasionResource}.php
    - app/Api/Resources/Wishlist/Giving/GiverWishResource.php
    - app/Wishlist/Giving/{GiverWishCard,GroupChanges}.php
    - tests/Support/EndpointMatrix/api-wishlist.php
    - tests/Feature/Api/Modules/{WishlistApiTest,WishlistApiLeakTest}.php
  modified:
    - app/Api/Parity/wishlist.php (pending list empty)
    - app/Wishlist/Occasions/MemberDatesService.php (current() read helper)
    - tests/Support/WishlistPrivacy.php (API adapter methods added, existing methods untouched)
    - tests/Unit/Arch/WishlistPrivacyArchTest.php (two Owner namespaces added to the blind list, nothing else)
commits: [2c24f21f, 8b0e8895]
completed: 2026-12-04
---

# Phase 17 Plan 14: Wishlist capabilities Summary

Wishlist over the API, split along the web module's privacy boundary: owner-side code (and its resources) is reservation-blind and arch-tested, giver-side code is the only part that sees reservations and answers one identical 404 for hidden wishes. The reservation leak scenarios run again as an API actor.

## Behaviour
- **Owner side (`Owner`):** `wishlist_get_own_list` (own list; optional `member` = a managed list, or `group` = a gifts-mode group the caller belongs to; any list the caller is not recipient-side of is 404), wish create/update/delete/received/unreceived, occasions list/create/update/delete, member dates, name-day search. Owner wish lookups (`OwnerWishes::editable`) answer 404 for anything the caller may not edit, identical to an unknown id.
- **Giver side (`Giving`):** member list, group list, reserve (201, 409 when somebody reserved first or it was received), cancel, open/close co-buy, set/withdraw contribution, gift shopping. `GiverWishQuery::giverVisible` gives 404 for own, managed, gifts-group-member and unknown wishes (tested byte-identical, with and without a reservation present). The member/group list views are 404 for the recipient side.
- **Outputs:** `OwnWishResource` has no reservation, contribution, giver or co-buy key (allowlist); `GiverWishResource` carries the `reservation` block the web giver page shows. Image addresses are not in any output (images are excluded, P-12).
- **Deletes** (wish, group, occasion) need the token's delete grant; cancelling your own reservation, withdrawing your own share and leaving a group do not.
- **Parity:** all 24 pending wishlist routes moved to `covers`; the exclusions (images, link preview, share target) are unchanged; `pending` is `[]`.

## Deviations from Plan
1. **[Rule 1/2 - privacy] Group writes live in `App\Api\Capabilities\Wishlist\Groups`, not `Owner`.** A mode change, a member change and leaving a shared group must cancel reservations through `Giving\GroupReservationPurger`; an `Owner` class may not use `App\Wishlist\Giving` (arch rule). The web does the same split (group controllers are outside the owner arch list). Group resource stays in `Resources\Wishlist\Owner`.
2. **New support class `App\Wishlist\Giving\GroupChanges`** (not in the plan's file list): runs the service call and purger in one transaction, because `ApiArchTest` forbids `DB::` in capability handlers. Same sequence as the web controllers.
3. **New support class `App\Wishlist\Giving\GiverWishCard`** (one wish with its reservation block, used for the answers of reserve/co-buy/contribution). `WishReservation` models may only be used in the Giving namespaces (second arch test, which I was told not to change), so the handlers go through this class.
4. **`MemberDatesService::current()`** added (Occasions, blind side) so `SetMemberDates` does not need `::query(` (ApiArchTest).
5. **One handler class per capability** (the runner resolves a handler class with no capability name) instead of the plan's `WishWrites/GroupWrites/OccasionReads/...` grouping.
6. **`wishlist_leave_group` requires Edit** (the web route needs only View). The registry's `write_shape` rule requires Edit for every non-readOnly capability; a view-only member (a custom grant only, the presets have none) cannot leave a group over the API. Same kind of divergence as 17-13 deviation 4.
7. **`wishlist_set_member_dates` answers 404, not 403,** for members the caller may not edit (web: 403). A 403 from a handler is indistinguishable from the level gate and made the API matrix ambiguous; 404 also never reveals which members exist. Update/delete of an occasion someone else created stay 403 (as the web).
8. **Validation:** plain-data rules only (no closures): link URLs are re-checked in the handler with `WishRequest::isWebUrl`; dates use `date_format:Y-m-d` (year 1900..2200 and birth-date-not-in-future checked in the handler); the name-day pair check is in the handler. A blank link row (`{"url": ""}`) is a 422 over the API (the web form drops it silently). `amount` must be a JSON string. Messages are rule keys, not the web's translation keys.
9. `wishlist_get_own_list` gained the optional `member` input (a manager's recipient view of a managed list), needed for parity with the web `?member=` for managers.
10. Edit-type owner writes use `WishAccess::canEditWish` (so members of a shared group can edit its wishes, as in the web) rather than `WishQuery::ownerSideVisible`, which would have excluded shared-group members.

## Verification
- Targeted: `WishlistApiTest` 12 passed (230 assertions), `WishlistApiLeakTest` 10 passed (319 assertions), `EndpointMatrixTest` wishlist rows (web plus 26 api rows) 59 passed, `ApiMatrixTest` live-level 72 passed together with the above after the last fix.
- Broad run `tests/Feature/Api tests/Feature/Access tests/Feature/Wishlist tests/Unit/Arch tests/Unit/Api`: 955 passed (9550 assertions), including the parallel Finance work present in the tree at that moment. Pint over the whole repo (Docker): PASS, 1543 files.
- Docker project `fh1714`, `down -v` after each run.
- Leak suite as API actor: personal list (owner, manager), gifts group (both members) and shared group (outsider, member) captures are identical before and after a reservation with an open co-buy and a second giver's 7777.00 share; no reservation, co-buy, contribution, giver-name or amount string in any recipient-side body; zero SQL against the reservation tables on the recipient list reads; every giver-capability on the recipient's own wishes is byte-identical to an unknown id.

## Not verified
- The broad suite ran once after the final fix; it was not re-run after plan 17-15 (Finance, same tree) finishes. No full-suite run (by instruction).
- No real queue/worker run for the automatic wish image fetch (Queue faked in the test that sends links).
- Slovak/Polish: no UI text added.

## User documentation
No web UI change; API documented in 17-19.

## Known Stubs
None.

## Threat flags
None new. T-17-49 (arch blind rule, allowlisted OwnWishResource, leak suite with before/after identity), T-17-50 (404 identical for own/hidden/unknown, tested), T-17-51 (delete grant, matrix rows), T-17-52 (GroupService lock check plus `visibleTo` 404, matrix rows) mitigated.

## Self-Check: PASSED (files and commits 2c24f21f, 8b0e8895 exist)
