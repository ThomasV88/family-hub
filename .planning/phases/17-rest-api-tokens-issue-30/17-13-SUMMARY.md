---
phase: 17-rest-api-tokens-issue-30
plan: 13
subsystem: api
tags: [api, recipes, ai-import, throttle]
requires: [17-02, 17-09]
provides:
  - 18 Recipes capabilities (list, get, create, update, delete, visibility, 5 own-mark writes + reset, shopping preview/add, AI import start/get/cancel/delete)
key-files:
  created:
    - app/Api/Capabilities/Recipes/*.php (RecipesCapabilities + one handler per capability)
    - app/Api/Resources/Recipes/{RecipeResource,RecipeSummaryResource,RecipeImportResource}.php
    - tests/Support/EndpointMatrix/api-recipes.php
    - tests/Feature/Api/Modules/RecipesApiTest.php
  modified:
    - app/Api/Parity/recipes.php (pending list empty)
    - tests/Unit/Api/RegistryIntegrityTest.php (write_shape rule, see deviations)
commits: [abec7bf4, 076140d6]
completed: 2026-12-03
---

# Phase 17 Plan 13: Recipes capabilities Summary

Recipes over the API on top of the UI's own services (RecipeQuery, RecipePayload, RecipeService, RecipeStateService, RecipeShoppingBridge, RecipeImportService), including the AI URL import under the per-token `ai` throttle (10/hour, 30/day).

## Behaviour
- List: same filters and visibility as the recipe book (q, ingredient, categories, author, show, favourites), cursor pagination (Pagination) over at most RecipeQuery::MAX_PAGE web pages. Get: private recipe of another member is 404 identical to unknown id.
- Create/update: input rules copied from StoreRecipeRequest/UpdateRecipeRequest as plain data. Update is full replacement (as the web form). Delete and import delete need the token's delete grant.
- Own marks (tick, step done, favourite, note, servings, reset) are 204, touch the caller's rows only; a line of another recipe is 404.
- Shopping: levels equal the web route (Recipes View + Shopping Edit, never Recipes Edit); additionally the token needs `shopping:read` (preview) or `shopping:write` (add). Nothing is added when the live Shopping level is View.
- Import: `recipes_start_import` throttle `ai`, 202; calls RecipeImportService::start unchanged (SafeFetcher/SSRF guard, provider checks, per-member active limit untouched). Outcome mapping: notice_required -> 409 conflict with `ai_notice_required`, unavailable -> 409 `ai_unavailable`, limit -> 429, invalid url -> 422. `recipes_get_import` returns coarse status, host, and for a ready import the member's own draft (pass `import_id` to `recipes_create_recipe` to consume it). Another member's import id is 404 for get/cancel/delete.
- Photos remain excluded (P-12); `recipes.imports.notice` is excluded: the notice is acknowledged only in the app, the API never acknowledges it.

## Deviations from Plan
1. **[Documented divergence, as instructed]** recipe-to-shopping levels match the web route; the token additionally needs a Shopping scope, so a recipes-only token gets 403 insufficient_scope where a browser session would succeed.
2. **[Rule 3 - blocking] Registry integrity rule.** `RegistryIntegrityTest::write_shape` required Edit level for every non-read-only capability, which `recipes_add_to_shopping` (Recipes View + secondary Shopping Edit, write scope `shopping:write`) cannot satisfy without changing the web levels. The rule now also accepts a write scope that belongs to a secondary module required at Edit. Test-support edit in a shared 17-04 file; the negative cases of that test still pass.
3. **[Rule 3] `recipes_get_import` is not `readOnly`.** Plan table gives scope `recipes:write`, Edit; the registry rule says a readOnly capability must use `:read` scopes and View. Kept the plan's scope/level, dropped the readOnly flag (it only affects hints).
4. **Own-mark and state capabilities need Recipes Edit** (as the plan table says), stricter than the web, where View suffices; the guest preset (view only) is therefore refused on marks over the API (matrix row literal 403).
5. **One handler class per capability** (the runner resolves a handler class with no capability name), so the files differ from the plan's `RecipeWrites/RecipeStateWrites/RecipeShopping/RecipeImports` grouping; same coverage.
6. Quantities accept plain decimals only (`^\d{1,4}(\.\d{1,2})?$`, > 0, <= 9999): the web's fraction normalisation ("1/2", unicode glyphs) and the URL closure rule are not copied (registry rules are plain data); source_url uses the built-in `url:http,https` rule.
7. Plan said the import query is `RecipeImportQuery::findOwn`; status comes from `Recipes\Import\RecipeImportQuery::statusFor`, the draft from `Recipes\Queries\RecipeImportQuery::findOwn` (both used).

## Verification
- tests/Feature/Api + tests/Feature/Access + tests/Feature/Recipes + tests/Unit/Api + ApiArchTest: 775 passed (run before the final unused-import fix in the test file).
- RecipesApiTest: 11 passed (123 assertions) after the fix; EndpointMatrix `api.recipes` rows: 18 passed; Pint clean on all my files.
- The shared tree also contained 17-11/17-12 work-in-progress; the 775-test run included it and was green at that moment.
- Docker project fh1713, `down -v` after each run.

## Not verified
- The 11th AI start is tested with refused addresses (422 counts against the limiter as every call does), not with eleven real starts (the web service's own active-import limit would stop those at the third). A real CLI import was not run (Queue faked).
- Full Pint run over the whole repo not executed (targeted files only; another plan's files were in flux).
- Slovak/Polish: no UI text added.

## User documentation
No web UI change; API documented in 17-19.

## Known Stubs
None.

## Threat flags
None new. T-17-45 (404 test), T-17-46 (per-token `ai` throttle test), T-17-47 (same import service and SafeFetcher; URL max 2048), T-17-48 (both scopes plus live Shopping level, tested) mitigated.

## Self-Check: PASSED
