<?php

namespace App\Tasks;

use App\Models\Task;
use App\Models\User;

/**
 * Every task write of an acting user with the rules the To-do screens enforce. A hidden or unknown id is a 404.
 */
final class TaskActions
{
    public function __construct(
        private readonly TaskQuery $query,
        private readonly TaskAccess $access,
        private readonly TaskService $service,
        private readonly TaskCompletionService $completion,
    ) {}

    /** @param  array<string, mixed>  $validated */
    public function create(User $user, array $validated): Task
    {
        return $this->service->create($user, $validated);
    }

    /** @param  array<string, mixed>  $validated */
    public function updateAs(User $user, int $id, array $validated): Task
    {
        $task = $this->visible($user, $id);
        abort_unless($this->access->mayEditAtAll($user), 403);
        $this->access->abortIfClosed($task);
        abort_unless($this->access->canEdit($user, $task), 403);

        // Only the creator changes who sees a task; the UI never sends these for other editors.
        $mayChange = $this->access->canChangeVisibility($user, $task);
        abort_if(! $mayChange && (array_key_exists('visibility', $validated) || array_key_exists('member_ids', $validated)), 403);

        return $this->service->update($task, $validated, $user, $mayChange);
    }

    public function setStatusAs(User $user, int $id, TaskStatus $status): Task
    {
        $task = $this->visible($user, $id);
        abort_unless($this->access->mayChangeTodoStatus($user), 403);
        // History rows of a recurring task cannot be un-done (two open occurrences would result).
        $this->access->abortIfClosed($task);

        return $this->service->setStatus($task, $status, $user);
    }

    /** Returns the skipped task with the next occurrence on its nextOccurrence relation. */
    public function skipAs(User $user, int $id): Task
    {
        $task = $this->visible($user, $id);
        abort_unless($this->access->mayChangeTodoStatus($user), 403);
        $this->access->abortIfClosed($task);
        abort_unless($task->isRecurring(), 422);

        $task->setRelation('nextOccurrence', $this->completion->skip($task, $user));

        return $task;
    }

    public function deleteAs(User $user, int $id): void
    {
        $task = $this->visible($user, $id);
        abort_unless($this->access->mayEditAtAll($user), 403);
        $this->access->abortIfClosed($task);
        abort_unless($this->access->canDelete($user, $task), 403);

        $this->service->delete($task);
    }

    private function visible(User $user, int $id): Task
    {
        $task = $this->query->find($user, $id);
        abort_if($task === null, 404);

        return $task;
    }
}
