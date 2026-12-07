<?php

use App\Http\Controllers\Settings\ConnectedAppsController;
use Illuminate\Support\Facades\Route;

// Connected AI assistants (phase 18): a member lists and disconnects their own, the admin sees and disconnects everyone's.
// Revocations need no re-authentication: a protective action must work instantly.
Route::get('/settings/connected-apps', [ConnectedAppsController::class, 'index'])
    ->middleware('access:api')->name('settings.connected_apps');
Route::delete('/settings/connected-apps/{grant}', [ConnectedAppsController::class, 'destroy'])
    ->middleware(['access:api', 'throttle:30,1,settings.connected_apps.destroy'])->whereNumber('grant')->name('settings.connected_apps.destroy');
Route::post('/settings/connected-apps/revoke-all', [ConnectedAppsController::class, 'revokeAll'])
    ->middleware(['access:admin', 'throttle:10,1,settings.connected_apps.revoke_all'])->name('settings.connected_apps.revoke_all');
