<?php

use App\Access\Preset;
use App\Models\Task;
use App\Models\User;
use App\Tasks\TaskActions;
use App\Tasks\TaskQuery;
use App\Tasks\TaskStatus;
use Symfony\Component\HttpKernel\Exception\HttpException;

function tqStatus(callable $fn): ?int
{
    try {
        $fn();
    } catch (HttpException $e) {
        return $e->getStatusCode();
    }

    return null;
}

beforeEach(function () {
    $this->parent = User::factory()->withPreset(Preset::Parent)->create();
    $this->child = User::factory()->withPreset(Preset::Child)->create();
    $this->guest = User::factory()->withPreset(Preset::Guest)->create();
});

it('finds a visible task and treats hidden and unknown ids alike', function () {
    $family = Task::factory()->create(['creator_id' => $this->parent->id, 'assignee_id' => $this->parent->id]);
    $personal = Task::factory()->create(['creator_id' => $this->parent->id, 'assignee_id' => $this->parent->id, 'visibility' => 'personal']);
    $query = app(TaskQuery::class);

    expect($query->find($this->child, $family->id)?->id)->toBe($family->id)
        ->and($query->find($this->child, $personal->id))->toBeNull()
        ->and($query->find($this->child, 999999))->toBeNull()
        ->and($query->find($this->parent, $personal->id)?->id)->toBe($personal->id);
});

it('builds the board with the 30-day completed window and the members', function () {
    $open = Task::factory()->create(['creator_id' => $this->parent->id, 'assignee_id' => $this->parent->id]);
    $old = Task::factory()->create(['creator_id' => $this->parent->id, 'assignee_id' => $this->parent->id, 'status' => 'done', 'completed_at' => now()->subDays(40)]);
    $recent = Task::factory()->create(['creator_id' => $this->parent->id, 'assignee_id' => $this->parent->id, 'status' => 'done', 'completed_at' => now()->subDays(2)]);

    $board = app(TaskQuery::class)->board($this->parent);
    $ids = $board['tasks']->pluck('id')->all();

    expect($ids)->toContain($open->id, $recent->id)->not->toContain($old->id)
        ->and($board['members']->pluck('id')->all())->toContain($this->parent->id)
        ->and($board['members']->first())->toHaveKeys(['id', 'name'])->not->toHaveKey('email');
});

it('refuses task actions on hidden ids, without grants and on closed tasks', function () {
    $actions = app(TaskActions::class);
    $personal = Task::factory()->create(['creator_id' => $this->parent->id, 'assignee_id' => $this->parent->id, 'visibility' => 'personal']);
    $family = Task::factory()->create(['creator_id' => $this->parent->id, 'assignee_id' => $this->parent->id]);

    expect(tqStatus(fn () => $actions->updateAs($this->child, $personal->id, ['title' => 'x'])))->toBe(404)
        ->and(tqStatus(fn () => $actions->deleteAs($this->child, 999999)))->toBe(404)
        ->and(tqStatus(fn () => $actions->updateAs($this->guest, $family->id, ['title' => 'x'])))->toBe(403)
        ->and(tqStatus(fn () => $actions->deleteAs($this->guest, $family->id)))->toBe(403)
        ->and(tqStatus(fn () => $actions->setStatusAs($this->guest, $family->id, TaskStatus::Done)))->toBe(403);
});

it('forbids changing visibility for a non-creator and refuses skipping a non-recurring task', function () {
    $actions = app(TaskActions::class);
    $family = Task::factory()->create(['creator_id' => $this->parent->id, 'assignee_id' => $this->parent->id]);

    expect(tqStatus(fn () => $actions->updateAs($this->child, $family->id, ['visibility' => 'family'])))->toBe(403)
        ->and(tqStatus(fn () => $actions->skipAs($this->parent, $family->id)))->toBe(422);
});

it('updates, completes and deletes through the actions', function () {
    $actions = app(TaskActions::class);
    $task = $actions->create($this->parent, ['title' => 'a', 'assignee_id' => $this->parent->id]);

    $saved = $actions->updateAs($this->parent, $task->id, ['title' => 'b']);
    expect($saved->title)->toBe('b');

    $done = $actions->setStatusAs($this->child, $task->id, TaskStatus::Done);
    expect($done->status)->toBe(TaskStatus::Done);

    $actions->deleteAs($this->parent, $task->id);
    expect(Task::query()->whereKey($task->id)->exists())->toBeFalse();
});
