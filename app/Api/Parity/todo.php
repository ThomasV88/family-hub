<?php

/*
 * To-do module (plans 17-09 and 17-11).
 * Module plans edit only their own file: move a route from 'pending' to a capability's covers, or to
 * 'excluded' with a reason of at least 15 characters (and list it in their SUMMARY). 'pending' disappears in 17-19.
 */
return [
    'excluded' => [
    ],
    'pending' => [
        'todo.index',
        'todo.tasks.store',
        'todo.tasks.update',
        'todo.tasks.status',
        'todo.tasks.skip',
        'todo.tasks.destroy',
    ],
];
