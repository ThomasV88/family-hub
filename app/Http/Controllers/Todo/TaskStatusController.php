<?php

namespace App\Http\Controllers\Todo;

use App\Http\Controllers\Controller;
use App\Http\Requests\Todo\UpdateTaskStatusRequest;
use App\Tasks\TaskActions;
use App\Tasks\TaskStatus;
use Illuminate\Http\RedirectResponse;

class TaskStatusController extends Controller
{
    public function __invoke(UpdateTaskStatusRequest $request, int $task, TaskActions $actions): RedirectResponse
    {
        $model = $actions->setStatusAs($request->user(), $task, TaskStatus::from($request->validated('status')));

        return NextOccurrence::redirect($model);
    }
}
