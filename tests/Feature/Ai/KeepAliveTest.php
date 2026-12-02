<?php

use App\Mail\AiLoginExpiredMail;
use App\Medical\Ai\AgentHealth;
use App\Medical\Ai\KeepAliveJob;
use App\Medical\Ai\LoginState;
use App\Medical\Ai\Work\WorkDir;
use App\Models\AiAgentSetting;
use App\Models\AiAgentStatus;
use App\Models\User;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Tests\Support\FakeCodex;

beforeEach(function () {
    Mail::fake();
    $this->scripts = [];
    $this->root = sys_get_temp_dir().'/ka-work-'.strtolower((string) Str::ulid());
    config(['ai.work_dir' => $this->root, 'ai.codex.home' => $this->root.'-home', 'ai.codex.model' => null]);
    $this->health = new AgentHealth;
    $this->health->recordCheck('codex', LoginState::LoggedIn);
    // The last check was a while ago, so an auth failure now is strictly later than it.
    AiAgentStatus::query()->toBase()->where('agent', 'codex')->update(['checked_at' => now()->subMinutes(2)]);
    $this->run = function (string $script) {
        $this->scripts[] = $script;
        config(['ai.codex.binary' => $script]);
        app()->call([new KeepAliveJob, 'handle']);
    };
    $this->record = sys_get_temp_dir().'/ka-rec-'.strtolower((string) Str::ulid());
});

afterEach(function () {
    foreach ($this->scripts as $s) {
        @unlink($s);
    }
    @unlink($this->record);
    if (is_dir($this->root)) {
        WorkDir::removeTree($this->root);
    }
});

it('records a success and one spawn on a good answer', function () {
    ($this->run)(FakeCodex::succeeding('{"ok":true}'));

    expect(AiAgentStatus::find('codex')->last_success_at)->not->toBeNull()
        ->and($this->health->spawnsToday('codex'))->toBe(1);
    Mail::assertNothingQueued();
});

it('records an auth failure, reads as expired and mails the admin once', function () {
    User::factory()->admin()->create(['email' => 'a@example.test']);
    ($this->run)(FakeCodex::failing(1, '401 Unauthorized: refresh token revoked'));

    expect(AiAgentStatus::find('codex')->last_auth_failure_at)->not->toBeNull()
        ->and($this->health->display('codex'))->toBe('expired');
    Mail::assertQueued(AiLoginExpiredMail::class, 1);
});

it('runs the same sandboxed call as a real run', function () {
    ($this->run)(FakeCodex::recording($this->record, '{"ok":true}'));
    $rec = (string) file_get_contents($this->record);

    expect($rec)->toContain("exec\n")->toContain("--sandbox\nread-only\n")->toContain("--ephemeral\n")
        ->toContain("--output-schema\n")->toContain("-o\n")
        ->and(substr($rec, strpos($rec, '---STDIN---')))->toContain('Reply with')
        ->and($rec)->not->toMatch('/(OPENAI|CODEX)_API_KEY/');
});

it('is skipped when codex is off, cooling down or already expired', function () {
    $assertSkipped = function () {
        @unlink($this->record);
        ($this->run)(FakeCodex::recording($this->record, '{"ok":true}'));
        expect(file_exists($this->record))->toBeFalse()->and($this->health->spawnsToday('codex'))->toBe(0);
    };

    AiAgentSetting::query()->toBase()->updateOrInsert(['agent' => 'copilot'], ['enabled' => true, 'position' => 1]);
    AiAgentSetting::query()->toBase()->updateOrInsert(['agent' => 'codex'], ['enabled' => false, 'position' => 2]);
    $assertSkipped();
    AiAgentSetting::query()->toBase()->where('agent', 'codex')->update(['enabled' => true]);

    AiAgentStatus::query()->toBase()->where('agent', 'codex')->update(['cooldown_until' => now()->addHour()]);
    $assertSkipped();
    AiAgentStatus::query()->toBase()->where('agent', 'codex')->update(['cooldown_until' => null]);

    $this->health->recordCheck('codex', LoginState::LoggedOut);
    $assertSkipped();
});

it('records neither success nor auth failure on a quota or other failure', function () {
    ($this->run)(FakeCodex::quota("You've hit your usage limit. Try again later."));
    ($this->run)(FakeCodex::failing(1, 'unexpected failure'));

    $row = AiAgentStatus::find('codex');
    expect($row->last_success_at)->toBeNull()->and($row->last_auth_failure_at)->toBeNull()
        ->and($this->health->display('codex'))->toBe('logged_in');
});

it('removes the work dir after every run', function () {
    ($this->run)(FakeCodex::succeeding('{"ok":true}'));
    ($this->run)(FakeCodex::failing(1, 'unexpected failure'));

    expect(is_dir($this->root) ? array_values(array_diff(scandir($this->root), ['.', '..'])) : [])->toBe([]);
});

it('is a unique one-try job on the ai-control queue of the database connection', function () {
    $job = new KeepAliveJob;

    expect($job)->toBeInstanceOf(ShouldBeUnique::class)
        ->and($job->tries)->toBe(1)->and($job->connection)->toBe('database')->and($job->queue)->toBe('ai-control');
});
