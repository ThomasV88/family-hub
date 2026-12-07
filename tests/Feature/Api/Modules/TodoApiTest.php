<?php

use App\Access\Preset;
use App\Api\Resources\MemberResource;
use App\Api\Resources\Todo\TaskResource;
use App\Models\AuditEntry;
use App\Models\Task;
use App\Models\User;
use Tests\Support\ApiActor;

function tapiParent(): User
{
    return User::factory()->withPreset(Preset::Parent)->create(['locale' => 'en']);
}

test('a parent creates, reads, updates, completes and deletes a task', function () {
    $parent = tapiParent();
    $write = ApiActor::headers($parent, ['todo:write', 'todo:read', 'delete']);

    $created = $this->postJson('/api/v1/todo/tasks', ['title' => 'Buy milk', 'notes' => 'two litres'], $write)->assertCreated();
    expect(array_keys($created->json('data')))->toEqualCanonicalizing(array_keys(TaskResource::schema()));
    $id = $created->json('data.id');

    $this->getJson("/api/v1/todo/tasks/$id", $write)->assertOk()->assertJsonPath('data.title', 'Buy milk');
    $this->patchJson("/api/v1/todo/tasks/$id", ['title' => 'Buy oat milk'], $write)->assertOk()->assertJsonPath('data.title', 'Buy oat milk');
    $this->postJson("/api/v1/todo/tasks/$id/status", ['status' => 'done'], $write)->assertOk()->assertJsonPath('data.status', 'done');
    $this->deleteJson("/api/v1/todo/tasks/$id", [], $write)->assertNoContent();

    expect(Task::find($id))->toBeNull();
});

test('create validates like the web request', function (array $body) {
    $this->postJson('/api/v1/todo/tasks', $body, ApiActor::headers(tapiParent(), ['todo:write']))
        ->assertStatus(422)->assertJsonPath('error.code', 'validation_failed');
})->with([
    'no title' => [[]],
    'title too long' => [['title' => str_repeat('a', 201)]],
    'time without date' => [['title' => 'x', 'due_time' => '10:00']],
    'repeat without date' => [['title' => 'x', 'recurrence' => ['kind' => 'daily'], 'recurrence_mode' => 'schedule']],
    'reminder without date' => [['title' => 'x', 'remind_before_minutes' => 15]],
    'bad assignee' => [['title' => 'x', 'assignee_id' => 999999]],
    'selected without members' => [['title' => 'x', 'visibility' => 'selected']],
]);

test('a task with a due date and a weekly repeat is accepted', function () {
    $response = $this->postJson('/api/v1/todo/tasks', [
        'title' => 'Bins', 'due_date' => '2030-01-07', 'recurrence' => ['kind' => 'daily'], 'recurrence_mode' => 'schedule',
    ], ApiActor::headers(tapiParent(), ['todo:write']))->assertCreated();

    expect($response->json('data.recurrence'))->not->toBeNull();
});

test('skip works on a repeating task and is 422 on a one-off task', function () {
    $parent = tapiParent();
    $headers = ApiActor::headers($parent, ['todo:write']);
    $repeating = Task::factory()->recurring('FREQ=DAILY;INTERVAL=1')->create([
        'creator_id' => $parent->id, 'assignee_id' => $parent->id,
        'due_date' => now(config('family.timezone'))->addDay()->toDateString(),
    ]);
    $once = Task::factory()->create(['creator_id' => $parent->id]);

    $this->postJson("/api/v1/todo/tasks/{$repeating->id}/skip", [], $headers)->assertOk();
    $this->postJson("/api/v1/todo/tasks/{$once->id}/skip", [], $headers)->assertStatus(422);
});

test('delete with todo:write alone is insufficient_scope, with the grant 204', function () {
    $parent = tapiParent();
    $task = Task::factory()->create(['creator_id' => $parent->id, 'assignee_id' => $parent->id]);

    $this->deleteJson("/api/v1/todo/tasks/{$task->id}", [], ApiActor::headers($parent, ['todo:write']))
        ->assertForbidden()->assertJsonPath('error.code', 'insufficient_scope');
    expect(Task::find($task->id))->not->toBeNull();

    // A different token in the same test: drop the cached guard and scoped ApiContext.
    app('auth')->forgetGuards();
    app()->forgetScopedInstances();

    $this->deleteJson("/api/v1/todo/tasks/{$task->id}", [], ApiActor::headers($parent, ['todo:write', 'delete']))->assertNoContent();
});

test('a private task of another member is a 404 identical to an unknown id', function () {
    $parent = tapiParent();
    $other = User::factory()->withPreset(Preset::Child)->create();
    $private = Task::factory()->personal()->create(['creator_id' => $other->id]);
    $headers = ApiActor::headers($parent, ['todo:read', 'todo:write', 'delete']);

    foreach (['GET' => [], 'PATCH' => ['title' => 'x'], 'DELETE' => []] as $method => $body) {
        $hidden = $this->json($method, "/api/v1/todo/tasks/{$private->id}", $body, $headers);
        $unknown = $this->json($method, '/api/v1/todo/tasks/999999', $body, $headers);
        expect($hidden->getStatusCode())->toBe(404)
            ->and($hidden->json())->toBe($unknown->json());
    }
    expect(Task::find($private->id))->not->toBeNull();
});

test('a member without the edit grant cannot create', function () {
    $guest = User::factory()->withPreset(Preset::Guest)->create();

    $this->postJson('/api/v1/todo/tasks', ['title' => 'x'], ApiActor::headers($guest, ['todo:write']))
        ->assertForbidden()->assertJsonPath('error.code', 'forbidden');
});

test('members list holds only id and name', function () {
    $parent = tapiParent();
    $rows = $this->getJson('/api/v1/todo/members', ApiActor::headers($parent, ['todo:read']))->assertOk()->json('data');

    expect($rows)->not->toBeEmpty();
    foreach ($rows as $row) {
        expect(array_keys($row))->toEqualCanonicalizing(array_keys(MemberResource::schema()));
    }
});

test('each call leaves one api_call row with the task id as record', function () {
    $parent = tapiParent();
    $task = Task::factory()->create(['creator_id' => $parent->id, 'assignee_id' => $parent->id]);

    $this->patchJson("/api/v1/todo/tasks/{$task->id}", ['title' => 'Renamed'], ApiActor::headers($parent, ['todo:write']))->assertOk();

    $row = AuditEntry::where('event', 'api_call')->sole();
    expect($row->meta)->toMatchArray(['capability' => 'todo_update_task', 'outcome' => 'allowed', 'record' => $task->id]);
});
