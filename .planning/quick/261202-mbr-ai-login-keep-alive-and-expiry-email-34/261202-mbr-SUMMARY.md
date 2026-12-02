# Quick 261202-mbr: AI login keep-alive and expiry e-mail (#34) Summary

Daily minimal Codex call (`KeepAliveJob`, 05:15, ai-control) refreshes the ChatGPT token, and `ExpiryNotifier` queues one localized plain-text mail per admin per expiry episode (marker `ai_agent_status.expiry_notified_at`, reset on a logged_in check).

## Commits
- e69a7f4 feat: e-mail admins once per AI login expiry (Refs #34)
- ecc04a5 feat: daily Codex keep-alive call (Refs #34)
- 04bc07b docs: manual and ops note (Fixes #34)

## Files
Created: migration `2026_12_04_100000_add_expiry_notified_at_to_ai_agent_status.php`, `app/Medical/Ai/ExpiryNotifier.php`, `app/Mail/AiLoginExpiredMail.php`, `app/Medical/Ai/KeepAliveJob.php`, `app/Medical/Ai/PingResult.php`, `tests/Feature/Ai/ExpiryNotifierTest.php`, `tests/Feature/Ai/KeepAliveTest.php`.
Modified: `AiAgentStatus`, `CheckLoginJob`, `CodexRunner` (`ping`), `config/ai.php` (`timeouts.keep_alive` 90), `routes/console.php`, `lang/{en,sk,pl}/mail.php`, `AiScheduleTest`, `docs/ops/server.md`.
Manual touched: `resources/manual/en/admin.json`, `resources/manual/sk/admin.json`, `resources/manual/pl/admin.json` (ai-agents list item edited in place; same structure).

## Native review needed
SK and PL drafts: the manual sentences in `resources/manual/{sk,pl}/admin.json` and the mail strings `ai_expired_subject` / `ai_expired_body` in `lang/sk/mail.php`, `lang/pl/mail.php`.

## Help tips
No change: no help text mentions login expiry, and no field, button or rule changed.

## Deviations
- [Rule 2] `ExpiryNotifier` does not mail for an agent that is switched off in the settings (otherwise a disabled Copilot with no login would mail on every CheckLoginJob run; it also made the "exactly one mail" requirement fail). It uses `AiAgentSettingsQuery::enabledKeys()`.
- [Rule 1, test] KeepAliveTest backdates `checked_at` by 2 minutes: `display()` needs the auth failure strictly later than the last check, so a same-second run was flaky (seen once in the full run, fixed).
- Environment: a 1.1 GB gitignored `storage/logs/laravel.log` made AiJobLeakTest run out of memory (it reads whole logs); I truncated it. Not a repo change.
- Pint: container `pint` passed on all 1306 files before the last test-only edit; the edit was not re-linted by pint but is a 2-line change in the same style.
- `KeepAliveJob` writes no `ai_calls` row, so the manual claim "not listed under AI calls" holds.

## Verification
Pest (tests/Feature/Ai, tests/Unit/Arch, tests/Feature/Manual, EndpointMatrixTest): 713 passed plus 1 flaky test, fixed and re-run green (7/7). Vitest ManualCoverage and HelpCoverage: 44 passed. Not pushed, not deployed.

## Self-Check: PASSED
Commits e69a7f4, ecc04a5, 04bc07b exist; all listed files exist.
