---
phase: 17-rest-api-tokens-issue-30
plan: 11
subsystem: api
tags: [api, todo, capabilities, matrix]
requires: [17-02, 17-09]
provides: [todo_get_task, todo_list_members, todo_create_task, todo_update_task, todo_set_task_status, todo_skip_task, todo_delete_task]
commits: [ad492a30, f3eed802]
completed: 2026-12-03
---

# Phase 17 Plan 11: To-do capabilities Summary

Seven To-do capabilities (eight with todo_list_tasks) as thin handlers over TaskActions/TaskQuery, MemberResource, empty todo parity pending list, eight bearer matrix rows and a module test.

## What was built
- Handlers: GetTask, CreateTask (201), UpdateTask, SetTaskStatus, SkipTask, DeleteTask (204, destructive, needs delete grant), ListMembers. Single-record responses are `{data: TaskResource}`.
- `TaskInput`: the web StoreTaskRequest rules (rules() for the runner) plus the cross-field rules of its after() (time/reminder/repeat need a date, interval 1-99, weekly needs weekdays, pattern check) applied in the handler via a validator; 422 validation_failed.
- `TaskQuery::present(User, Task)` extracted from board() so one task maps to the same row as the board (abilities included); board() behaviour unchanged.
- Parity: todo pending list is `[]`; todo_get_task and todo_list_members have covers reason.

## Verification
- tests/Feature/Api, EndpointMatrixTest, tests/Feature/Todo, tests/Unit/Api, ApiArchTest: 561 passed, 2 failed. Both failures come from the parallel plans (17-12/17-13) in flight: EndpointMatrixTest "Routes without matrix row" (shopping/recipes rows not yet complete) and RegistryIntegrityTest (`recipes_add_to_shopping` write_shape, `recipes_get_import` read_only_shape). None relate to To-do; all To-do tests, ApiParityTest and ApiMatrixTest pass.
- Pint --test: all To-do files clean; the full run flagged only `tests/Feature/Api/Modules/RecipesApiTest.php` (17-13 file, not touched).
- Docker project fh1711, `down -v` after each run.

## Deviations
- Plan behaviour says grandparent with todo:write gets 403 on create; the Preset gives grandparent todo edit (web matrix: 303), so the literal rows say 201 (child and grandparent update/delete are 403 because they are not the task owner, as on the web).
- Web status route is PATCH; capability is POST per the plan table.
- Extra cross-field validation uses a handler-level validator, so failure keys in the 422 body are generic (`due_time.prohibited`, `recurrence.closure`).
- TaskQuery (app/Tasks) edited, a refactor beyond the listed files, needed to build one row.

## Not verified
Skip/status responses return the affected task, not the next occurrence. Slovak/Polish n/a.

## Known Stubs
None. User documentation: no web UI change; API documented in 17-19.

## Self-Check: PASSED
