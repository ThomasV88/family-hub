<?php

use App\Access\Preset;
use App\Api\Resources\Todo\TaskResource;
use App\Models\AuditEntry;
use App\Models\Task;
use App\Models\User;
use App\Tasks\TaskQuery;
use Tests\Support\ApiActor;

function tlapiParent(): User
{
    return User::factory()->withPreset(Preset::Parent)->create(['locale' => 'en']);
}

test('the list holds the same tasks as the To-do board and hides private tasks of others', function () {
    $parent = tlapiParent();
    $other = User::factory()->withPreset(Preset::Child)->create();
    Task::factory()->count(3)->create(['creator_id' => $parent->id]);
    $hidden = Task::factory()->personal()->create(['creator_id' => $other->id]);

    $response = $this->getJson('/api/v1/todo/tasks', ApiActor::headers($parent, ['todo:read']))->assertOk();

    $expected = app(TaskQuery::class)->board($parent)['tasks']->pluck('id')->all();
    expect(collect($response->json('data'))->pluck('id')->all())->toBe($expected)
        ->and($expected)->not->toContain($hidden->id)
        ->and($response->json('next_cursor'))->toBeNull();
});

test('every task has exactly the allowlisted keys', function () {
    $parent = tlapiParent();
    Task::factory()->create(['creator_id' => $parent->id]);

    $row = $this->getJson('/api/v1/todo/tasks', ApiActor::headers($parent, ['todo:read']))->json('data.0');

    expect(array_keys($row))->toEqualCanonicalizing(array_keys(TaskResource::schema()))
        ->and(array_keys($row['abilities']))->toEqualCanonicalizing(['edit', 'status', 'delete', 'visibility']);
});

test('cursor pagination walks the list in pages', function () {
    $parent = tlapiParent();
    Task::factory()->count(5)->create(['creator_id' => $parent->id]);
    $headers = ApiActor::headers($parent, ['todo:read']);

    $first = $this->getJson('/api/v1/todo/tasks?limit=2', $headers)->assertOk();
    expect($first->json('data'))->toHaveCount(2)->and($first->json('next_cursor'))->toBeString();

    $second = $this->getJson('/api/v1/todo/tasks?limit=2&cursor='.$first->json('next_cursor'), $headers)->assertOk();
    $third = $this->getJson('/api/v1/todo/tasks?limit=2&cursor='.$second->json('next_cursor'), $headers)->assertOk();

    $ids = array_merge(array_column($first->json('data'), 'id'), array_column($second->json('data'), 'id'), array_column($third->json('data'), 'id'));
    expect($second->json('data'))->toHaveCount(2)->and($third->json('data'))->toHaveCount(1)
        ->and($third->json('next_cursor'))->toBeNull()
        ->and($ids)->toHaveCount(5)->and(array_unique($ids))->toHaveCount(5);
});

test('bad limit and malformed cursor are 422', function (string $query) {
    $this->getJson('/api/v1/todo/tasks?'.$query, ApiActor::headers(tlapiParent(), ['todo:read']))
        ->assertStatus(422)->assertJsonPath('error.code', 'validation_failed');
})->with(['limit=0', 'limit=101', 'limit=abc', 'cursor=!!!', 'cursor=bm90LWEtbnVtYmVy']);

test('one api_call audit row per call', function () {
    $parent = tlapiParent();
    $this->getJson('/api/v1/todo/tasks', ApiActor::headers($parent, ['todo:read']))->assertOk();

    $row = AuditEntry::where('event', 'api_call')->sole();
    expect($row->meta)->toMatchArray(['capability' => 'todo_list_tasks', 'outcome' => 'allowed'])
        ->and($row->module->value ?? $row->module)->toBe('todo');
});
