<?php

namespace App\Tasks;

use App\Access\AccessLevel;
use App\Access\Module;
use App\Models\Task;
use App\Models\User;
use Illuminate\Support\Collection;

/** Every read of tasks starts from Task::visibleTo, so a private task of another member never leaks. */
final class TaskQuery
{
    public function __construct(private readonly TaskAccess $access) {}

    /**
     * Open tasks plus those completed in the last 30 days, with the per-task abilities of the viewer.
     *
     * @return array{tasks: Collection<int, array<string, mixed>>, members: Collection<int, array{id: int, name: string}>}
     */
    public function board(User $user): array
    {
        $tasks = Task::query()
            ->visibleTo($user)
            ->whereNull('tasks.skipped_at')
            ->where(fn ($q) => $q->whereNull('tasks.completed_at')->orWhere('tasks.completed_at', '>=', now()->subDays(30)))
            ->with('members:id')
            ->orderBy('tasks.id')
            ->get();

        return [
            'tasks' => $tasks->map(fn (Task $t) => $this->present($user, $t))->values(),
            'members' => $this->assignableMembers(),
        ];
    }

    /**
     * One task as a board row with the viewer's abilities. The caller has already checked that the viewer may see it.
     *
     * @return array<string, mixed>
     */
    public function present(User $user, Task $t): array
    {
        $t->loadMissing('members:id');

        return [
            'id' => $t->id,
            'title' => $t->title,
            'notes' => $t->notes,
            'status' => $t->status->value,
            'visibility' => $t->visibility->value,
            'creatorId' => $t->creator_id,
            'assigneeId' => $t->assignee_id,
            'dueDate' => $t->due_date?->format('Y-m-d'),
            'dueTime' => $t->due_time ? substr((string) $t->due_time, 0, 5) : null,
            'isRecurring' => $t->isRecurring(),
            'recurrence' => TaskRecurrence::stored($t->recurrence_rule)?->toArray(),
            'recurrenceMode' => $t->recurrence_mode,
            'remindBefore' => $t->remind_before_minutes,
            'completedAt' => $t->completed_at?->toIso8601String(),
            'memberIds' => $t->members->pluck('id')->values()->all(),
            'abilities' => $this->access->abilities($user, $t),
        ];
    }

    /** The task when the user may see it; null for an unknown id and a hidden one alike. */
    public function find(User $user, int $id): ?Task
    {
        return Task::query()->visibleTo($user)->whereKey($id)->first();
    }

    /**
     * Completed and skipped rows of the task's series that the viewer may see, newest first. Null when the task is
     * hidden, unknown or not recurring.
     *
     * @return list<array{kind: string, at: string}>|null
     */
    public function history(User $user, int $id): ?array
    {
        $current = $this->find($user, $id);
        if ($current === null || ! $current->isRecurring() || $current->series_id === null) {
            return null;
        }

        return Task::query()
            ->visibleTo($user)
            ->where('tasks.series_id', $current->series_id)
            ->where(fn ($q) => $q->whereNotNull('tasks.completed_at')->orWhereNotNull('tasks.skipped_at'))
            ->orderByRaw('COALESCE(tasks.completed_at, tasks.skipped_at) DESC')
            ->limit(50)
            ->get()
            ->map(fn (Task $t) => $t->completed_at !== null
                ? ['kind' => 'completed', 'at' => $t->completed_at->toIso8601String()]
                : ['kind' => 'skipped', 'at' => $t->skipped_at->toIso8601String()])
            ->values()
            ->all();
    }

    /**
     * Only people who can themselves open the To-do module get a column. Names only, never emails.
     *
     * @return Collection<int, array{id: int, name: string}>
     */
    public function assignableMembers(): Collection
    {
        return User::query()
            ->whereIn('users.id', fn ($q) => $q->select('user_id')->from('module_permissions')
                ->where('module', Module::Todo->value)
                ->where('level', '>=', AccessLevel::View->value))
            ->orderBy('name')
            ->orderBy('id')
            ->get(['id', 'name'])
            ->map(fn (User $m) => ['id' => $m->id, 'name' => $m->name])
            ->values();
    }
}
