---
phase: 17-rest-api-tokens-issue-30
plan: 09
subsystem: api
tags: [api, todo, pagination, matrix, nginx]
requires: [17-02, 17-07]
provides:
  - App\Api\Pagination (rules(), slice(items, cursor, limit), opaque base64url offset cursor)
  - todo_list_tasks capability (GET /api/v1/todo/tasks)
  - ApiMatrixTest over CapabilityRegistry::all() with literal levels (tests/Support/ApiMatrix.php)
key-files:
  created:
    - app/Api/Pagination.php
    - app/Api/Capabilities/Todo/TodoCapabilities.php
    - app/Api/Capabilities/Todo/ListTasks.php
    - app/Api/Resources/Todo/TaskResource.php
    - tests/Support/EndpointMatrix/api-todo.php
    - tests/Support/ApiMatrix.php
    - tests/Feature/Api/ApiMatrixTest.php
    - tests/Feature/Api/Modules/TodoListApiTest.php
  modified:
    - app/Api/Parity/todo.php
    - scripts/check-nginx-template.sh
commits: [e079efd2, e85c0fdf]
completed: 2026-12-03
---

# Phase 17 Plan 09: todo_list_tasks, pagination, API matrix Summary

First module read end to end (todo_list_tasks over TaskQuery::board), the shared cursor pagination helper, a generic role x scope x level matrix that covers every registered capability, and an nginx log-hygiene assertion.

## Decisions implemented
- `todo_list_tasks`: GET `todo/tasks`, scopes [todo:read], View, readOnly, covers `todo.index`. Handler calls only TaskQuery. `limit` (1-100, default 25) and `cursor` rules come from `Pagination::rules()`; malformed cursor throws ValidationException, rendered 422 validation_failed by the runner.
- TaskResource keys: id, title, notes, status, due {date,time}|null, recurrence, visibility, assignee_ids (list from the single assignee_id), member_ids (selected-visibility members), completed_at, abilities {edit,status,delete,visibility}.
- ApiMatrix: literal role => module => level table copied from Preset; helpers `allows`, `roleMayRun` (primary plus secondary modules), `scopesFor`, `foreignScopes`, `path` (int 999999, uuid 00000000-0000-4000-8000-000000000000). "Gate passed" = neither 401 nor 403.
- Parity: `todo.index` moved from pending to covered. No exclusions added.

## Verification
- Task 1 suites (TodoListApiTest, ApiParityTest, EndpointMatrixTest, tests/Unit/Api, ApiArchTest): 332 passed.
- tests/Feature/Api + EndpointMatrixTest: 412 passed.
- Pint --test: pass (1420 files). check-nginx-template.sh: CHECK-NGINX OK (see deviation about docker credentials).
- Docker project fh1709, `down -v` after each run.

## Deviations
- Not a code deviation: `scripts/check-nginx-template.sh` could not build images in this WSL shell (docker-credential-desktop.exe exec format error); it passed when run with `DOCKER_CONFIG` pointing at an empty config dir. The new grep assertions (no `http_authorization`, no `request_body` in a log_format under docker/nginx) pass; no existing template contained either.
- ApiMatrixTest loops over capabilities and roles inside three `it` blocks (scope refusal, level, demotion plus an empty-iteration guard), so Pest reports 4 tests, not 12 named cases; each role x capability pair carries its own assertion message.
- Pint reported one style issue in tests/Feature/Settings/ApiAccessPageTest.php (17-08 file) on the first run; a later run was clean (fixed elsewhere), not touched here.

## Known Stubs
None. User documentation: no web UI change; API documented in 17-19.

## Threat flags
None new. T-17-71 to T-17-74 mitigated as planned (board visibility reuse, matrix plus demotion test, nginx check, limit max 100).

## Self-Check: PASSED
