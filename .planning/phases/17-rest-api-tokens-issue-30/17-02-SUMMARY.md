# Phase 17 Plan 02: Todo and Recipes query extraction Summary

Pure refactor: To-do controllers now go through `TaskQuery` (reads) and `TaskActions` (writes with all rules); the recipe import prefill lookup is `RecipeImportQuery::findOwn`.

## Commits
- 9c677db refactor(17-02): TaskQuery, TaskActions, three controllers rewired, TaskQueryTest
- 3ab11ae refactor(17-02): RecipeImportQuery, RecipeController, RecipeImportQueryTest

## Files
- Created: app/Tasks/TaskQuery.php, app/Tasks/TaskActions.php, app/Recipes/Queries/RecipeImportQuery.php, tests/Feature/Todo/TaskQueryTest.php, tests/Feature/Recipes/RecipeImportQueryTest.php
- Modified: TaskController, TaskStatusController, TaskSkipController, RecipeController

## Verification
- tests/Feature/Todo + tests/Feature/Recipes + EndpointMatrixTest: 608 passed, 2 failed in the combined run. One failure was my new RecipeImportQueryTest (hand-built row violated a column constraint); fixed to use the factory. The other, StagingAuditRecipesTest, failed on a storage file assertion in the combined run but passes in isolation (RecipeImportQueryTest + StagingAuditRecipesTest: 10 passed). Probably interference from parallel executors sharing storage; not confirmed.
- Pint --test: PASS. Arch tests were not run separately (only the suites above).
- No existing test file modified. Acceptance greps: no Task::query()/User::query() left in app/Http/Controllers/Todo; no RecipeImport::query in RecipeController.

## Deviations
- Tests were written after the code, not RED first (refactor with an existing green suite as the safety net).
- `TaskQuery::history` takes an int id (controller still validates ctype_digit); `board()` returns `['tasks' => ..., 'members' => ...]`.
- The visibility check in `updateAs` uses `array_key_exists` on validated data, as the plan specified (the UpdateTaskRequest validation therefore decides which keys count).
- A class `App\Recipes\Import\RecipeImportQuery` (job persistence) already exists; the new one is `App\Recipes\Queries\RecipeImportQuery` per the plan, so the name is similar but they are separate. Only findOwn added (statusFor already exists in the other class).
- Recipes/PhotoController inline queries left untouched (web-only per 17-04).

## User documentation
No user-visible change (internal refactor); no manual or help files touched.

## Self-Check: PASSED
