<?php

namespace App\Http\Controllers\Todo;

use App\Access\AccessGate;
use App\Access\AccessLevel;
use App\Access\Module;
use App\Http\Controllers\Controller;
use App\Http\Requests\Todo\StoreTaskRequest;
use App\Http\Requests\Todo\UpdateTaskRequest;
use App\Tasks\TaskActions;
use App\Tasks\TaskQuery;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class TaskController extends Controller
{
    public function index(Request $request, AccessGate $gate, TaskQuery $tasks): Response
    {
        $user = $request->user();
        $timezone = config('family.timezone');
        $board = $tasks->board($user);

        // Same answer for an unknown id and one the user cannot see; 'new' opens the create panel.
        $requested = $request->query('task');
        $isId = is_string($requested) && ctype_digit($requested);
        $selectedTaskMissing = $isId && $tasks->find($user, (int) $requested) === null;

        return Inertia::render('Todo/Index', [
            'selectedTaskMissing' => $selectedTaskMissing,
            'history' => $isId ? $tasks->history($user, (int) $requested) : null,
            'timezone' => $timezone,
            'today' => now($timezone)->toDateString(),
            'canEdit' => $gate->allows($user, Module::Todo, AccessLevel::Edit),
            'members' => $board['members'],
            'tasks' => $board['tasks'],
        ]);
    }

    public function store(StoreTaskRequest $request, TaskActions $actions): RedirectResponse
    {
        $task = $actions->create($request->user(), $request->validated());

        return back(303)
            ->with('flash_data', ['taskId' => $task->id])
            ->with('toast', ['key' => count($request->validated()) > 1 ? 'todo.toast.saved' : 'todo.quick.added']);
    }

    public function update(UpdateTaskRequest $request, int $task, TaskActions $actions): RedirectResponse
    {
        $saved = $actions->updateAs($request->user(), $task, $request->validated());

        $response = NextOccurrence::redirect($saved);

        return $saved->relationLoaded('nextOccurrence') && $saved->getRelation('nextOccurrence') !== null
            ? $response
            : $response->with('toast', ['key' => 'todo.toast.saved']);
    }

    public function destroy(Request $request, int $task, TaskActions $actions): RedirectResponse
    {
        $actions->deleteAs($request->user(), $task);

        return back(303)->with('toast', ['key' => 'todo.toast.deleted']);
    }
}
