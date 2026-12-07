<?php

use App\Api\CapabilityRegistry;
use App\Http\Controllers\Api\CapabilityController;
use Illuminate\Support\Facades\Route;

/*
 * REST API routes, generated from the capability registry (the single definition shared with the future MCP tools).
 * Loaded from bootstrap/app.php inside the sessionless `api` group under /api. No closures: route:cache must work.
 */
foreach (app(CapabilityRegistry::class)->all() as $capability) {
    $route = Route::match([$capability->method], 'v1/'.$capability->uri, CapabilityController::class)
        ->defaults('_capability', $capability->name)
        ->middleware(['capability', 'throttle:api-'.$capability->throttle])
        ->name($capability->routeName());

    foreach ($capability->params as $param => $type) {
        $type === 'uuid' ? $route->whereUuid($param) : $route->whereNumber($param);
    }
}
