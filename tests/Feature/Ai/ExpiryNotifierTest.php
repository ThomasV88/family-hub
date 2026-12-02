<?php

use App\Mail\AiLoginExpiredMail;
use App\Medical\Ai\AgentHealth;
use App\Medical\Ai\CheckLoginJob;
use App\Medical\Ai\ExpiryNotifier;
use App\Medical\Ai\LoginState;
use App\Models\AiAgentStatus;
use App\Models\User;
use Illuminate\Support\Facades\Mail;
use Tests\Support\FakeCodex;

beforeEach(function () {
    Mail::fake();
    $this->scripts = [];
    config(['ai.codex.home' => sys_get_temp_dir()]);
    $this->health = new AgentHealth;
    $this->notify = fn () => app(ExpiryNotifier::class)->check('codex');
    $this->expire = fn () => $this->health->recordCheck('codex', LoginState::LoggedOut);
    $this->job = function (int $exit, string $text) {
        $script = FakeCodex::loginStatus($exit, $text);
        $this->scripts[] = $script;
        config(['ai.codex.binary' => $script]);
        app()->call([new CheckLoginJob, 'handle']);
    };
});

afterEach(function () {
    foreach ($this->scripts as $s) {
        @unlink($s);
    }
});

it('mails every admin who can sign in once per episode and sets the marker', function () {
    User::factory()->admin()->create(['email' => 'a@example.test']);
    User::factory()->admin()->create(['email' => 'b@example.test']);
    ($this->expire)();
    ($this->notify)();

    Mail::assertQueuedCount(2);
    expect(AiAgentStatus::find('codex')->expiry_notified_at)->not->toBeNull();

    ($this->notify)();
    Mail::assertQueuedCount(2);
});

it('resets after a logged in check so the next expiry mails again', function () {
    User::factory()->admin()->create(['email' => 'a@example.test']);
    ($this->expire)();
    ($this->notify)();
    $this->health->recordCheck('codex', LoginState::LoggedIn);
    ($this->notify)();
    expect(AiAgentStatus::find('codex')->expiry_notified_at)->toBeNull();

    ($this->expire)();
    ($this->notify)();
    Mail::assertQueuedCount(2);
});

it('mails neither non-admins, disabled admins nor admins without an address', function () {
    User::factory()->create(['email' => 'plain@example.test']);
    User::factory()->admin()->create(['email' => 'off@example.test', 'sign_in_disabled' => true]);
    User::factory()->admin()->create(['email' => null, 'sign_in_disabled' => true, 'password_set' => false]);
    ($this->expire)();
    ($this->notify)();

    Mail::assertNothingQueued();
});

it('writes the mail in the recipient language', function () {
    config(['app.locale' => 'en']);
    User::factory()->admin()->create(['email' => 'sk@example.test', 'locale' => 'sk']);
    User::factory()->admin()->create(['email' => 'pl@example.test', 'locale' => 'pl']);
    User::factory()->admin()->create(['email' => 'none@example.test', 'locale' => null]);
    ($this->expire)();
    ($this->notify)();

    $subject = fn (string $to) => Mail::queued(AiLoginExpiredMail::class, fn ($m) => $m->hasTo($to))->first()->mailSubject;
    expect($subject('sk@example.test'))->toBe('FamilyHUB: prihlásenie AI vypršalo (Codex)')
        ->and($subject('pl@example.test'))->toBe('FamilyHUB: logowanie AI wygasło (Codex)')
        ->and($subject('none@example.test'))->toBe('FamilyHUB: AI sign-in expired (Codex)');

    $body = Mail::queued(AiLoginExpiredMail::class, fn ($m) => $m->hasTo('none@example.test'))->first()->mailBody;
    expect($body)->toContain('Codex')->toContain('recipe import')->toContain('medical')
        ->toContain('docker compose exec ai-worker codex login --device-auth')->toContain('5 minutes');
});

it('neither mails nor resets in the not responding and unknown states', function () {
    User::factory()->admin()->create(['email' => 'a@example.test']);
    ($this->notify)();
    Mail::assertNothingQueued();

    ($this->expire)();
    ($this->notify)();
    $this->health->recordCheck('codex', LoginState::Unknown);
    ($this->notify)();
    expect(AiAgentStatus::find('codex')->expiry_notified_at)->not->toBeNull();
    Mail::assertQueuedCount(1);
});

it('sends exactly one mail from the login check job and puts it on the default queue', function () {
    User::factory()->admin()->create(['email' => 'a@example.test']);
    ($this->job)(1, 'Not logged in');
    Mail::assertQueuedCount(1);
    ($this->job)(1, 'Not logged in');
    Mail::assertQueuedCount(1);

    Mail::assertQueued(AiLoginExpiredMail::class, fn (AiLoginExpiredMail $m) => $m->queue === null && $m->connection === null);
});
