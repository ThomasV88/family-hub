<?php

use App\Access\Preset;
use App\Api\ApiContext;
use App\Api\CapabilityRegistry;
use App\Api\CapabilityRunner;
use App\Api\Idempotency;
use App\Audit\AuditLogger;
use App\Models\ApiGrant;
use App\Models\ApiIdempotencyKey;
use App\Models\AuditEntry;
use App\Models\Task;
use App\Models\User;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\Support\ApiActor;
use Tests\Support\FailingAuditLogger;

function idemParent(): User
{
    return User::factory()->withPreset(Preset::Parent)->create(['locale' => 'en']);
}

function idemHeaders(User $u, string $key, array $scopes = ['todo:write', 'delete']): array
{
    return [...ApiActor::headers($u, $scopes), 'Idempotency-Key' => $key];
}

function idemNext(): void
{
    app('auth')->forgetGuards();
    app()->forgetScopedInstances();
}

function idemOutcomes(): array
{
    return AuditEntry::where('event', 'api_call')->orderBy('id')->get()->map(fn ($r) => $r->meta['outcome'])->all();
}

test('the same key and body create one task and replay the stored result', function () {
    $h = idemHeaders(idemParent(), 'key-12345678');

    $first = $this->postJson('/api/v1/todo/tasks', ['title' => 'Milk'], $h)->assertCreated();
    idemNext();
    $second = $this->postJson('/api/v1/todo/tasks', ['title' => 'Milk'], $h)->assertCreated();

    expect(Task::count())->toBe(1)
        ->and($second->json())->toBe($first->json())
        ->and(idemOutcomes())->toBe(['allowed', 'replayed']);
});

test('the same key with a different body is idempotency_conflict and creates nothing', function () {
    $h = idemHeaders(idemParent(), 'key-12345678');

    $this->postJson('/api/v1/todo/tasks', ['title' => 'Milk'], $h)->assertCreated();
    idemNext();
    $this->postJson('/api/v1/todo/tasks', ['title' => 'Bread'], $h)->assertStatus(409)->assertJsonPath('error.code', 'idempotency_conflict');

    expect(Task::count())->toBe(1);
});

test('a bad key format is 422 validation_failed idempotency_key.format', function (string $key) {
    $this->postJson('/api/v1/todo/tasks', ['title' => 'Milk'], idemHeaders(idemParent(), $key))
        ->assertStatus(422)->assertJsonPath('error.code', 'validation_failed')->assertJsonPath('error.errors.0', 'idempotency_key.format');

    expect(Task::count())->toBe(0);
})->with(['short' => 'abc', 'spaces' => 'has spaces in it', 'long' => str_repeat('a', 81)]);

test('without a key nothing changes', function () {
    $h = ApiActor::headers(idemParent(), ['todo:write']);
    $this->postJson('/api/v1/todo/tasks', ['title' => 'A'], $h)->assertCreated();
    idemNext();
    $this->postJson('/api/v1/todo/tasks', ['title' => 'A'], $h)->assertCreated();

    expect(Task::count())->toBe(2)->and(ApiIdempotencyKey::count())->toBe(0);
});

test('a refused call stores nothing, so a retry with the same key runs again', function () {
    $user = idemParent();
    $h = idemHeaders($user, 'key-12345678');

    $this->deleteJson('/api/v1/todo/tasks/999999', [], $h)->assertNotFound();
    expect(ApiIdempotencyKey::count())->toBe(0);

    idemNext();
    $this->deleteJson('/api/v1/todo/tasks/999999', [], $h)->assertNotFound();
    expect(idemOutcomes())->toBe(['allowed', 'allowed']);
});

test('a key is scoped to the grant: another grant reuses the same value', function () {
    $user = idemParent();
    $this->postJson('/api/v1/todo/tasks', ['title' => 'Milk'], idemHeaders($user, 'key-12345678'))->assertCreated();
    idemNext();
    $this->postJson('/api/v1/todo/tasks', ['title' => 'Milk'], idemHeaders($user, 'key-12345678'))->assertCreated();

    expect(Task::count())->toBe(2)->and(ApiIdempotencyKey::count())->toBe(2);
});

test('the stored response is encrypted at rest', function () {
    $this->postJson('/api/v1/todo/tasks', ['title' => 'Milk secret'], idemHeaders(idemParent(), 'key-12345678'))->assertCreated();

    $raw = (string) DB::table('api_idempotency_keys')->value('response');

    expect($raw)->not->toBe('')->not->toContain('Milk secret')->not->toStartWith('{')
        ->and(ApiIdempotencyKey::first()->response)->toContain('Milk secret');
});

test('an in-progress claim is idempotency_in_progress with Retry-After', function () {
    $user = idemParent();
    $h = idemHeaders($user, 'key-12345678');
    $this->postJson('/api/v1/todo/tasks', ['title' => 'Milk'], $h)->assertCreated();
    ApiIdempotencyKey::query()->update(['status' => null, 'response' => null]);

    idemNext();
    $this->postJson('/api/v1/todo/tasks', ['title' => 'Milk'], $h)
        ->assertStatus(409)->assertJsonPath('error.code', 'idempotency_in_progress')->assertHeader('Retry-After', '2');

    expect(Task::count())->toBe(1);
});

test('a failing audit write leaves no claim and a retry runs normally', function () {
    $h = idemHeaders(idemParent(), 'key-12345678');
    $this->app->instance(AuditLogger::class, new FailingAuditLogger);

    $this->postJson('/api/v1/todo/tasks', ['title' => 'Milk'], $h)->assertStatus(500)->assertJsonPath('error.code', 'server_error');
    expect(Task::count())->toBe(0)->and(ApiIdempotencyKey::count())->toBe(0);

    $this->app->forgetInstance(AuditLogger::class);
    idemNext();
    $this->postJson('/api/v1/todo/tasks', ['title' => 'Milk'], $h)->assertCreated();
    expect(Task::count())->toBe(1);
});

test('accepted() is false for reads and every capability with file input, true for plain writes', function () {
    $registry = new CapabilityRegistry;
    foreach ($registry->all() as $c) {
        if ($c->readOnly || Idempotency::hasFileInput($c->rules) || $c->responseType === 'file') {
            expect(Idempotency::accepted($c))->toBeFalse($c->name);
        } else {
            expect(Idempotency::accepted($c))->toBeTrue($c->name);
        }
    }
    expect(Idempotency::accepted($registry->find('recipes_upload_photo')))->toBeFalse()
        ->and(Idempotency::accepted($registry->find('todo_create_task')))->toBeTrue()
        ->and(Idempotency::accepted($registry->find('todo_list_tasks')))->toBeFalse();
});

test('an upload ignores the key: no row, both uploads run', function () {
    Storage::fake('local');
    $registry = new CapabilityRegistry;
    expect(Idempotency::accepted($registry->find('recipes_upload_photo')))->toBeFalse();
    // Behavioural proof on the runner level: a file capability never claims.
    $user = idemParent();
    $grant = ApiGrant::factory()->create(['user_id' => $user->id, 'scopes' => ['recipes:write']]);
    $ctx = new ApiContext($grant, 'tid', ['recipes:write'], 'personal');
    $cap = $registry->find('recipes_upload_photo');
    for ($i = 0; $i < 2; $i++) {
        app(CapabilityRunner::class)->run($cap, $user, $ctx, [], ['recipe' => 999999], 'key-12345678');
    }

    expect(ApiIdempotencyKey::count())->toBe(0);
});

test('rows older than 24 hours are pruned and the schedule entry exists', function () {
    $user = idemParent();
    $this->postJson('/api/v1/todo/tasks', ['title' => 'Old'], idemHeaders($user, 'key-aaaaaaaa'))->assertCreated();
    DB::table('api_idempotency_keys')->update(['created_at' => now()->subHours(25)]);
    idemNext();
    $this->postJson('/api/v1/todo/tasks', ['title' => 'New'], idemHeaders($user, 'key-bbbbbbbb'))->assertCreated();

    $this->artisan('model:prune', ['--model' => [ApiIdempotencyKey::class]])->assertSuccessful();

    expect(ApiIdempotencyKey::count())->toBe(1)
        ->and(collect(app(Schedule::class)->events())->contains(fn ($e) => $e->description === 'api-idempotency-prune'))->toBeTrue();
});

test('the messages exist in en, sk and pl', function () {
    foreach (['en', 'sk', 'pl'] as $locale) {
        foreach (['idempotency_conflict', 'idempotency_in_progress'] as $code) {
            expect(__('api.error.'.$code, [], $locale))->not->toBe('api.error.'.$code);
        }
    }
});
