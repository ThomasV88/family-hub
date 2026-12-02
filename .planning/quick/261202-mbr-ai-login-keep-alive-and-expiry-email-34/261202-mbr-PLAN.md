---
phase: quick-261202-mbr
plan: 01
type: execute
wave: 1
depends_on: []
files_modified:
  - database/migrations/2026_12_04_100000_add_expiry_notified_at_to_ai_agent_status.php
  - app/Models/AiAgentStatus.php
  - app/Medical/Ai/ExpiryNotifier.php
  - app/Mail/AiLoginExpiredMail.php
  - app/Medical/Ai/CheckLoginJob.php
  - lang/en/mail.php
  - lang/sk/mail.php
  - lang/pl/mail.php
  - tests/Feature/Ai/ExpiryNotifierTest.php
  - app/Medical/Ai/PingResult.php
  - app/Medical/Ai/CodexRunner.php
  - app/Medical/Ai/KeepAliveJob.php
  - config/ai.php
  - routes/console.php
  - tests/Feature/Ai/KeepAliveTest.php
  - tests/Feature/Ai/AiScheduleTest.php
  - resources/manual/en/admin.json
  - resources/manual/sk/admin.json
  - resources/manual/pl/admin.json
  - docs/ops/server.md
autonomous: true
requirements: [ISSUE-34]

must_haves:
  truths:
    - "Once a day the ai-worker makes one minimal real Codex call, so the ChatGPT token is refreshed regularly"
    - "A successful keep-alive records a success; an auth failure records an auth failure and the agent reads as expired"
    - "The keep-alive is skipped when Codex is disabled, cooling down or already expired, and each real spawn is counted"
    - "When an agent becomes expired, every admin who can receive mail gets exactly ONE e-mail per expiry episode, in their own language"
    - "After the agent is logged in again the episode resets, so the next expiry mails again"
    - "No CLI text, credential or page content is stored, logged or mailed"
  artifacts:
    - path: "app/Medical/Ai/ExpiryNotifier.php"
      provides: "Expiry transition check, one mail per episode, reset on recovery"
    - path: "app/Mail/AiLoginExpiredMail.php"
      provides: "Plain-text queued admin mail, prebuilt subject and body"
    - path: "app/Medical/Ai/KeepAliveJob.php"
      provides: "Daily minimal Codex call on ai-control"
    - path: "database/migrations/2026_12_04_100000_add_expiry_notified_at_to_ai_agent_status.php"
      provides: "nullable expiry_notified_at on ai_agent_status"
      contains: "expiry_notified_at"
  key_links:
    - from: "app/Medical/Ai/CheckLoginJob.php"
      to: "ExpiryNotifier::check"
      via: "called per agent after recordCheck"
      pattern: "ExpiryNotifier"
    - from: "app/Medical/Ai/KeepAliveJob.php"
      to: "CodexRunner::ping"
      via: "one spawn through the existing exec() plumbing"
      pattern: "->ping\\("
    - from: "routes/console.php"
      to: "KeepAliveJob"
      via: "Schedule::job(...)->name('ai-keep-alive')"
      pattern: "ai-keep-alive"
---

<objective>
GitHub issue #34: keep the Codex ChatGPT login fresh with a daily minimal real call, and e-mail the admins once per
expiry episode when an AI agent's login expires (production ran for weeks on a revoked refresh token that `codex login
status` did not notice; commit e826388 already makes CheckLoginJob detect it after a real run).

Purpose: the token refreshes by use, and the admins learn about an expiry without opening Settings.
Output: ExpiryNotifier + AiLoginExpiredMail + migration (Task 1), CodexRunner::ping + KeepAliveJob + schedule (Task 2),
manual/ops docs and the full test gate (Task 3).
</objective>

<execution_context>
@/home/voslar/projects/family-hub/.claude/get-shit-done/workflows/execute-plan.md
@/home/voslar/projects/family-hub/.claude/get-shit-done/templates/summary.md
</execution_context>

<context>
@.planning/STATE.md
@./CLAUDE.md
@app/Medical/Ai/AgentHealth.php
@app/Medical/Ai/CheckLoginJob.php
@app/Medical/Ai/CodexRunner.php
@app/Medical/Ai/Agents/CodexAgent.php
@app/Mail/ShoppingListMail.php
@tests/Support/FakeCodex.php
@tests/Feature/Ai/LoginHealthTest.php
@tests/Feature/Ai/AiScheduleTest.php

Facts gathered while planning (do not re-derive):
- Admins: `users.is_admin` (boolean). A user may receive mail only when `User::canSignIn()` is true (not
  `sign_in_disabled`, email not null). Recipient language: `User::preferredLocale()` (sk/pl/en or null) else
  `config('app.locale')`.
- The `ai-worker` env (`ops/env/ai-worker.env.example`) has NO `MAIL_*` and NO `APP_KEY`, `QUEUE_CONNECTION=database`.
  So the mail MUST be queued (never sent synchronously) from the ai-worker: `Mail::to($address)->queue(...)` puts it on
  the default `database` queue, which the core `worker` service (has MAIL config) delivers. It must NOT go to the
  `ai-control`/`ai`/`ai-bulk` queues. ShoppingListMail is `ShouldQueue` with a prebuilt subject/body and text-only
  part; follow that exactly.
- Lang strings for mails live in `lang/{en,sk,pl}/mail.php` and are read with `trans('mail.key', [], $locale)` (see
  `app/Notifications/ResetPasswordNotification.php`). Existing mails already hard-code "FamilyHUB" in lang text.
- `AgentHealth::display($agent)` returns logged_in|expired|not_responding|unknown. `AiAgentStatus` primary key is
  `agent`; writes go through an upsert in `AgentHealth::write`.
- Enabled agents: `App\Medical\Queries\AiAgentSettingsQuery::enabledKeys()` (list of keys). Cooldown:
  `AgentHealth::coolingDown()`. Spawn counter: `AgentHealth::recordSpawn()`.
- `CodexRunner::exec(CodexRequest, ?Closure, ?float $timeout)` already applies `--sandbox read-only --ephemeral
  --skip-git-repo-check`, the `env -i` allowlist, `setsid`, caps, auth/quota signature detection; it returns
  `ProcessResult` (flags only). Work dirs: `App\Medical\Ai\Work\WorkDir::create()`, `->path()`, `->put()`, `->file()`,
  `->cleanup()`. Tests set `config(['ai.work_dir' => ..., 'ai.codex.home' => ..., 'ai.codex.binary' => $fakeScript])`
  (see tests/Feature/Ai/AiJobLeakTest.php line ~93 and LoginHealthTest beforeEach).
- Last migration is `2026_12_03_120000_...`; pattern for altering ai_agent_status:
  `database/migrations/2026_11_22_100000_add_copilot_spawn_counter_to_ai_agent_status.php`.
- Test runs: always a unique compose project and teardown, e.g.
  `P=fhq$$; docker compose -p $P run --rm app php artisan test <paths>; rc=$?; docker compose -p $P down -v; exit $rc`
  (all inside ONE bash invocation so `$$` is the same).
</context>

<tasks>

<task type="auto" tdd="true">
  <name>Task 1: ExpiryNotifier, AiLoginExpiredMail and the expiry_notified_at column, wired into CheckLoginJob</name>
  <files>database/migrations/2026_12_04_100000_add_expiry_notified_at_to_ai_agent_status.php, app/Models/AiAgentStatus.php, app/Medical/Ai/ExpiryNotifier.php, app/Mail/AiLoginExpiredMail.php, app/Medical/Ai/CheckLoginJob.php, lang/en/mail.php, lang/sk/mail.php, lang/pl/mail.php, tests/Feature/Ai/ExpiryNotifierTest.php</files>
  <behavior>
    - check('codex') with display 'expired' and expiry_notified_at null: queues one AiLoginExpiredMail per admin who canSignIn, sets expiry_notified_at
    - a second check while still expired queues nothing more (Mail::fake assertQueuedCount unchanged)
    - after a logged_in check expiry_notified_at is null again; a new expiry mails again (second episode)
    - non-admins, admins with sign_in_disabled and admins without email receive nothing
    - an sk admin gets the Slovak subject, a pl admin Polish, an admin with null locale the app locale; body names the agent (Codex), says recipe import and medical reading are paused, contains `docker compose exec ai-worker codex login --device-auth` and the ~5 minute recovery note
    - states 'not_responding' and 'unknown' neither mail nor reset the marker
    - CheckLoginJob (via app()->call([new CheckLoginJob, 'handle']) with FakeCodex::loginStatus(1, 'Not logged in')) results in exactly one queued mail; a second run queues none
    - the queued mail is on the default database queue, not ai-control/ai/ai-bulk
  </behavior>
  <action>
Write tests/Feature/Ai/ExpiryNotifierTest.php first (RED), using Mail::fake(), User factories with is_admin, locale,
sign_in_disabled, email null, and the LoginHealthTest pattern (FakeCodex::loginStatus + config ai.codex.binary /
ai.codex.home, unlink scripts in afterEach) for the CheckLoginJob cases.

Migration `2026_12_04_100000_add_expiry_notified_at_to_ai_agent_status.php`: add nullable `timestampTz`/`timestamp`
(match the type the existing ai_agent_status timestamps use in `2026_11_19_110000_create_ai_call_tables.php` or
wherever the table is created) `expiry_notified_at`; down() drops it. Docblock: enums and timestamps only. Add the
`expiry_notified_at` datetime cast to AiAgentStatus.

app/Medical/Ai/ExpiryNotifier.php (final class, constructor-injects AgentHealth): public `check(string $agent): void`.
Logic: `$state = $health->display($agent)`. If 'expired': claim the episode atomically with a conditional update
`AiAgentStatus::query()->toBase()->where('agent', $agent)->whereNull('expiry_notified_at')->update(['expiry_notified_at' => now(), 'updated_at' => now()])`;
only when it returns 1, send. If 'logged_in': set expiry_notified_at to null where not null. Any other state: do
nothing (discretion: only a confirmed login ends an episode, so a stale/not-responding flap cannot cause a second
mail; document this in the class docblock). Sending: `User::query()->where('is_admin', true)->orderBy('id')->get()`,
skip `! $user->canSignIn()`, locale = `$user->preferredLocale() ?? config('app.locale')`, build subject and body with
`trans('mail.ai_expired_*', [...], $locale)` and `Mail::to($user->email)->queue(new AiLoginExpiredMail($subject, $body))`.
Agent label and fix command come from a private map: codex => label 'Codex', command
`docker compose exec ai-worker codex login --device-auth`; copilot => 'GitHub Copilot',
`docker compose exec ai-worker copilot login --device-code`; unknown key => return without mailing. Never put hostnames,
server paths, tokens or CLI output in the mail (repo is public). Wrap the send loop so a failure of one queue push does
not throw out of the job (catch Throwable per recipient, no message logged). Never called from a web request: only
CheckLoginJob and KeepAliveJob call it.

app/Mail/AiLoginExpiredMail.php: copy the ShoppingListMail shape (ShouldQueue, Queueable, SerializesModels,
constructor `public readonly string $mailSubject, public readonly string $mailBody`, `$this->text(new HtmlString($mailBody))`,
envelope subject). Docblock: content-free admin alert, queued so the ai-worker (no MAIL config) never sends itself.
Do not set the ai-control queue on it.

lang/{en,sk,pl}/mail.php: add keys `ai_expired_subject` (e.g. EN "FamilyHUB: AI sign-in expired (:agent)") and
`ai_expired_body` (multi-line plain text: the :agent sign-in on the server has expired; AI features (recipe import from
a web page, reading medical documents) are paused until it is renewed; fix: whoever runs the server signs in again
inside the ai-worker container with `:command` run in the stack's directory; the app notices within about 5 minutes and
AI works again; you get this e-mail once per expiry). SK and PL are drafts for native review (note in SUMMARY). Same
keys in all three files.

CheckLoginJob::handle: add `ExpiryNotifier $notifier` parameter; after `recordCheck` for each agent call
`$notifier->check($agent->key())`. Keep everything else unchanged. Per CLAUDE.md the controllers' arch pins
(AiCallsController/AiAgentsController may reference CheckLoginJob) are unaffected because the job class name is the same.

Run the new test plus tests/Feature/Ai/LoginHealthTest.php (GREEN). Commit `feat(quick-261202-mbr): e-mail admins once per AI login expiry` with trailer `Refs #34`.
  </action>
  <verify>
    <automated>cd /home/voslar/projects/family-hub && P=fhq$$; docker compose -p $P run --rm app php artisan test tests/Feature/Ai/ExpiryNotifierTest.php tests/Feature/Ai/LoginHealthTest.php; rc=$?; docker compose -p $P down -v; exit $rc</automated>
  </verify>
  <done>All behaviors above pass; LoginHealthTest still green; migration adds and drops expiry_notified_at; mails are queued (not sent) and localized; commit made with Refs #34.</done>
</task>

<task type="auto" tdd="true">
  <name>Task 2: CodexRunner::ping and the daily KeepAliveJob on ai-control</name>
  <files>app/Medical/Ai/PingResult.php, app/Medical/Ai/CodexRunner.php, app/Medical/Ai/KeepAliveJob.php, config/ai.php, routes/console.php, tests/Feature/Ai/KeepAliveTest.php, tests/Feature/Ai/AiScheduleTest.php</files>
  <behavior>
    - FakeCodex::succeeding('{"ok":true}'): job records last_success_at, spawn count +1, no mail
    - FakeCodex::failing(1, '401 Unauthorized: refresh token revoked'): last_auth_failure_at set, display('codex') becomes 'expired', exactly one admin mail queued (ExpiryNotifier ran)
    - FakeCodex::recording($file, '{"ok":true}'): argv contains exec, --sandbox read-only, --ephemeral, --output-schema, -o; stdin is the short prompt; env has no forbidden vars (same wrap as exec)
    - skipped (script never runs: use FakeCodex::recording and assert the record file is absent, spawn count unchanged) when codex is disabled in ai_agent_settings, when cooldown_until is in the future, and when display is already 'expired'
    - quota or other failure (FakeCodex::quota(...), FakeCodex::failing(1, 'unexpected failure')) records neither success nor auth failure
    - the work dir is removed after every run (no entries left under ai.work_dir)
    - job: tries 1, ShouldBeUnique, connection database, queue ai-control
    - schedule 'ai-keep-alive' exists, daily at 05:15, and pushes KeepAliveJob on database/ai-control
  </behavior>
  <action>
Write tests/Feature/Ai/KeepAliveTest.php and the new AiScheduleTest cases first (RED). Reuse FakeCodex helpers only;
use config overrides for ai.work_dir (temp dir), ai.codex.home, ai.codex.binary; Mail::fake(); create an admin user so the
auth-failure case can assert one queued AiLoginExpiredMail. Seed a logged_in check row before the run where needed
(AgentHealth::recordCheck('codex', LoginState::LoggedIn)) so display is not 'expired' at start. Toggle enablement through
AiAgentSettingsQuery or the ai_agent_settings table the way tests/Feature/Ai/AiAgentSettingsQueryTest.php does.

app/Medical/Ai/PingResult.php: backed string enum Ok='ok', Auth='auth', Quota='quota', Failed='failed' (content-free).

config/ai.php `timeouts`: add `'keep_alive' => 90` with comment "[ASSUMED] one minimal real call that keeps the ChatGPT
token refreshed (issue #34)".

CodexRunner: add public `ping(string $workDir): PingResult`. It writes a tiny schema file into $workDir
(`keepalive.schema.json`: object with required boolean `ok`, additionalProperties false), result path
`$workDir/result.json`, builds `new CodexRequest($workDir, $schema, $result, [], 'Reply with {"ok": true}.', $model)` where
$model is `config('ai.codex.model')` only if non-empty and `ModelId::isValid` (else null), and calls the existing
`$this->exec($request, null, (float) config('ai.timeouts.keep_alive'))` (no duplicated process plumbing). Classify like
CodexAgent::extract: Ok when the result file exists and json_decode gives an array with key `ok`; else Quota when
quotaSignature and exitCode non-zero; else Auth when authSignature; else Failed. Never read or return any CLI text.

app/Medical/Ai/KeepAliveJob.php: mirror CheckLoginJob (ShouldBeUnique, ShouldQueue, Queueable, `$tries = 1`,
`$uniqueFor = 3600`, `$timeout = (int) config('ai.timeouts.keep_alive') + 30` set in the constructor, onConnection('database'),
onQueue(config('ai.control_queue'))). handle(AgentHealth $health, AiAgentSettingsQuery $settings, ExpiryNotifier $notifier,
?CodexRunner via app(CodexRunner::class)): return early unless 'codex' is in `$settings->enabledKeys()`, not
`$health->coolingDown('codex')`, and `$health->display('codex') !== 'expired'`. Then `$dir = WorkDir::create()`; try:
`$health->recordSpawn('codex')`, `$outcome = $runner->ping($dir->path())`; match Ok => recordSuccess('codex'),
Auth => recordAuthFailure('codex'), others => nothing; finally `$dir->cleanup()`. Then `$notifier->check('codex')`.
Catch Throwable around the run without logging its message (privacy arch test: no CLI text in logs or rows); rethrow is
not needed (tries=1). Docblock: issue #34, one spawn per day, enums and timestamps only.

routes/console.php: below the CheckLoginJob line add
`Schedule::job(new KeepAliveJob)->dailyAt('05:15')->name('ai-keep-alive');` with a comment (daily minimal Codex call so
the subscription token refreshes; issue #34). AiScheduleTest: assert expression `15 5 * * *` and that running the event
with Queue::fake pushes KeepAliveJob on connection database, queue ai-control.

Run the new tests, AiScheduleTest, LoginHealthTest, AiJobLeakTest and tests/Unit/Arch (GREEN). Commit
`feat(quick-261202-mbr): daily Codex keep-alive call` with trailer `Refs #34`.
  </action>
  <verify>
    <automated>cd /home/voslar/projects/family-hub && P=fhq$$; docker compose -p $P run --rm app php artisan test tests/Feature/Ai/KeepAliveTest.php tests/Feature/Ai/AiScheduleTest.php tests/Feature/Ai/LoginHealthTest.php tests/Feature/Ai/AiJobLeakTest.php tests/Unit/Arch; rc=$?; docker compose -p $P down -v; exit $rc</automated>
  </verify>
  <done>Keep-alive success, auth failure, skip, quota/failure and cleanup cases pass; schedule test pins 'ai-keep-alive' on ai-control; arch tests green; commit made with Refs #34.</done>
</task>

<task type="auto">
  <name>Task 3: Manual, ops note, Pint and the full gate</name>
  <files>resources/manual/en/admin.json, resources/manual/sk/admin.json, resources/manual/pl/admin.json, docs/ops/server.md</files>
  <action>
User-visible change: admins now receive an e-mail, and the app makes one AI call per day. Per CLAUDE.md update the
manual section `ai-agents` in resources/manual/{en,sk,pl}/admin.json: extend the existing list item that starts "A tool
must be signed in on the server" (EN line ~152; same item in sk/pl) with: "If a sign-in expires, every administrator gets
one e-mail with the fix (once per expiry). To keep the Codex sign-in fresh, the app makes one very small AI call a day;
it contains no family data and is not listed under AI calls." Edit the item text in place (no new section, same block
count, same links in all three). SK and PL are drafts, mark for native review in SUMMARY. Help tips: no help text
mentions login expiry (checked resources/help/en.json), so no tip changes; state that in SUMMARY.

Verify the "not listed under AI calls" claim is true: KeepAliveJob writes no ai_calls row (it does not go through the
call logger); if it does, drop that clause from all three texts instead.

docs/ops/server.md, in the "One-time login" subsection (around line 167-175): add a short note: schedule `ai-keep-alive`
runs KeepAliveJob daily at 05:15 (scheduler timezone) on ai-control, one `codex exec` with a tiny prompt, read-only
sandbox, ephemeral, empty temp dir, counted as a spawn, skipped when Codex is off, cooling down or expired; on an auth
failure the agent shows "login expired" and every admin with an e-mail gets ONE queued mail per expiry episode
(`ai_agent_status.expiry_notified_at`, reset when the login check sees logged_in again), delivered by the core `worker`
since the ai-worker has no MAIL config. Fix stays `docker compose exec ai-worker codex login --device-auth`; recovery
within about 5 minutes (next login check). No hostnames or server paths.

Then run Pint and the full relevant gate: `docker compose run --rm app ./vendor/bin/pint` (inside a unique project as
below), Pest tests/Feature/Ai tests/Unit/Arch tests/Feature/Manual and the EndpointMatrix test (find it with
`grep -rl EndpointMatrix tests --include=*Test.php`; no new routes are expected), and the JS coverage tests
tests/js/manual/ManualCoverage.test.js and tests/js/help/HelpCoverage.test.js with the project's vitest setup (see
package.json; run in a container if the host Node is too old). Fix anything red. Commit
`docs(quick-261202-mbr): manual and ops note for AI keep-alive and expiry mail` with trailer `Fixes #34`
(include any Pint reformatting in this commit). Do NOT push and do NOT deploy.
  </action>
  <verify>
    <automated>cd /home/voslar/projects/family-hub && P=fhq$$; docker compose -p $P run --rm app ./vendor/bin/pint --test && docker compose -p $P run --rm app php artisan test tests/Feature/Ai tests/Unit/Arch tests/Feature/Manual $(grep -rl EndpointMatrix tests --include=*Test.php | tr '\n' ' '); rc=$?; docker compose -p $P down -v; exit $rc</automated>
  </verify>
  <done>Manual item updated in en/sk/pl with identical structure; ops note added; Pint clean; Ai, Arch, Manual, EndpointMatrix Pest suites and both JS coverage tests green; final commit carries Fixes #34; nothing pushed.</done>
</task>

</tasks>

<threat_model>
## Trust Boundaries

| Boundary | Description |
|----------|-------------|
| ai-worker -> Codex CLI | the CLI is a subprocess with a subscription credential; its output is untrusted |
| ai-worker -> database queue -> core worker -> SMTP | the admin mail crosses from the secret-free ai-worker to the mail-capable worker |

## STRIDE Threat Register

| Threat ID | Category | Component | Disposition | Mitigation Plan |
|-----------|----------|-----------|-------------|-----------------|
| T-mbr-01 | Information disclosure | CodexRunner::ping / KeepAliveJob | mitigate | reuse exec() (env -i allowlist, read-only sandbox, ephemeral, empty WorkDir, cleanup in finally); return PingResult enum only; no CLI text logged or stored (MedicalPrivacyArchTest stays green) |
| T-mbr-02 | Information disclosure | AiLoginExpiredMail | mitigate | prebuilt lang text with agent label and a generic command only; no hostnames, paths, tokens, CLI output or family data |
| T-mbr-03 | Denial of service (mail flood) | ExpiryNotifier | mitigate | atomic whereNull('expiry_notified_at') claim; only a logged_in state resets it; recipients limited to is_admin users that canSignIn |
| T-mbr-04 | Elevation of privilege | ai-worker env | mitigate | mail is queued to the default database queue, so the ai-worker never needs MAIL_* (ai:preflight forbidden-env rules unchanged) |
| T-mbr-05 | Tampering / cost | keep-alive spawns | mitigate | one spawn per day, ShouldBeUnique, tries=1, counted via recordSpawn, skipped when disabled, cooling down or expired; no API-key env (exec wrap unchanged) |
</threat_model>

<verification>
- `php artisan test tests/Feature/Ai tests/Unit/Arch tests/Feature/Manual` plus EndpointMatrix green in a throwaway compose project (`-p fhq$$`, `down -v`)
- Pint clean; JS manual and help coverage tests green
- `grep -n "ai-keep-alive" routes/console.php` matches; `grep -n "ExpiryNotifier" app/Medical/Ai/CheckLoginJob.php app/Medical/Ai/KeepAliveJob.php` matches both
- No `Mail::` call in app/Http (the notifier is never on the web path)
</verification>

<success_criteria>
- Daily keep-alive runs one minimal Codex call on ai-control and records success / auth failure correctly, with skips
- Admins receive one localized e-mail per expiry episode, reset after recovery
- Manual (en/sk/pl) and docs/ops/server.md describe the behavior; coverage tests green
- Three atomic commits, last with `Fixes #34`; not pushed, not deployed
</success_criteria>

<output>
Create `.planning/quick/261202-mbr-ai-login-keep-alive-and-expiry-email-34/261202-mbr-SUMMARY.md` when done (list the touched resources/manual files, mark SK/PL texts and mail strings for native review, note that no help tip changed and why).
</output>
