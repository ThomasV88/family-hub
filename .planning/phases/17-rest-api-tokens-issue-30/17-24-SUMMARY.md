# Phase 17 Plan 24: Recipe photo capabilities Summary

Five recipe photo capabilities (get, upload, set main, move, delete) replace the provisional exclusion; bytes via ApiFile, uploads through the web's RecipeImageStore.

## Capabilities
- `recipes_get_photo` GET `/api/v1/recipes/{recipe}/photos/{photo}?size=full|thumb` (recipes:read, file)
- `recipes_upload_photo` POST `/api/v1/recipes/{id}/photos` (multipart `image`, recipes:write, 201) - **URI for the 17-32 nginx body limit**
- `recipes_set_main_photo` POST `.../{photo}/main`, `recipes_move_photo` POST `.../{photo}/move` (direction earlier|later, as MoveRecipePhotoRequest), both answer `{data: [photos]}`
- `recipes_delete_photo` DELETE `.../{photo}` (delete grant, 204)
- Writes share a per-member budget of 30/min (`api-recipe-photos:{user}`), 429 `too_many_requests`.

## Deviations
- Move direction is `earlier|later` (the web request's rule), not `up|down` from the plan text.
- Added `photo()` and `photos()` read methods to `RecipeQuery` (plan allowed it); not in the plan's files list.
- Web `store` only checks visibility; the web request class checks authorship, and the API follows the request class (403 for non-author).
- Audit ids: recipe id only (`record`); photo id is not an allowed audit meta key.

## Verification
- RecipePhotosApiTest, RecipesApiTest, RecipePhotoTest, RecipePhotoPrivacyTest, tests/Unit/Api, ApiArchTest: 56 pass, 1 fail (RegistryIntegrityTest: descriptions of other plans' `shopping_mail_list`, `health_create_upload_batch`; not mine).
- ApiParityTest: only failure is other plans' `health.batches.*` routes in flight.
- Matrix rows (EndpointMatrixTest filtered, 5 pass); ApiMatrixTest full: 4 pass.
- Pint whole repo: my files clean; 2 issues in other plans' files (FinanceCapabilities.php, ShoppingMediaApiTest.php).
- Not verified: manual in-app doc (no web UI change; API manual in 17-33); openapi.json not regenerated (17-33).

## Commits
See git log (`feat(17-24)`, `test(17-24)`), both `Refs #30`.

## Self-Check: PASSED
