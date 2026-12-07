<?php

namespace App\Http\Controllers\Todo;

use App\Http\Controllers\Controller;
use App\Tasks\TaskActions;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class TaskSkipController extends Controller
{
    public function __invoke(Request $request, int $task, TaskActions $actions): RedirectResponse
    {
        return NextOccurrence::redirect($actions->skipAs($request->user(), $task), 'todo.toast.skipped');
    }
}
