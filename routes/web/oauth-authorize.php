<?php

use App\Http\Controllers\Oauth\ApproveController;
use App\Http\Controllers\Oauth\AuthorizeController;
use App\Http\Controllers\Oauth\DenyController;
use Illuminate\Support\Facades\Route;

// OAuth authorization for connecting an assistant (phase 18). Web routes (session, CSRF): the member decides in the browser.
// GET is public on purpose: the controller handles guests itself, so an unknown client gets our error page before any login.
Route::get('/oauth/authorize', AuthorizeController::class)
    ->middleware(['access:public', 'throttle:60,1,oauth.authorize'])->name('oauth.authorize');
Route::post('/oauth/authorize', ApproveController::class)
    ->middleware(['access:api', 'throttle:20,1,oauth.authorize.approve'])->name('oauth.authorize.approve');
Route::delete('/oauth/authorize', DenyController::class)
    ->middleware(['access:api', 'throttle:20,1,oauth.authorize.deny'])->name('oauth.authorize.deny');
