<?php

use App\Http\Controllers\Settings\ApiAccessController;
use Illuminate\Support\Facades\Route;

// Family-admin token administration (phase 17). Never exposed through the API itself.
Route::get('/settings/api-access', [ApiAccessController::class, 'index'])
    ->middleware('access:admin')->name('settings.api_access');
Route::get('/settings/api-access/openapi.json', [ApiAccessController::class, 'openapi'])
    ->middleware(['access:admin', 'throttle:30,1,settings.api_access.openapi'])->name('settings.api_access.openapi');
Route::post('/settings/api-access/tokens', [ApiAccessController::class, 'store'])
    ->middleware(['access:admin', 'access:recent', 'throttle:10,1,settings.api_access.tokens.store'])->name('settings.api_access.tokens.store');
Route::post('/settings/api-access/tokens/revoke-all', [ApiAccessController::class, 'revokeAll'])
    ->middleware(['access:admin', 'throttle:10,1,settings.api_access.tokens.revoke_all'])->name('settings.api_access.tokens.revoke_all');
Route::delete('/settings/api-access/tokens/{grant}', [ApiAccessController::class, 'destroy'])
    ->middleware(['access:admin', 'throttle:30,1,settings.api_access.tokens.destroy'])->whereNumber('grant')->name('settings.api_access.tokens.destroy');
Route::put('/settings/api-access/mode', [ApiAccessController::class, 'mode'])
    ->middleware(['access:admin', 'access:recent', 'throttle:20,1,settings.api_access.mode'])->name('settings.api_access.mode');
