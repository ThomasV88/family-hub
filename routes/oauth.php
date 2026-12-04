<?php

/*
| Sessionless OAuth endpoints (group `oauth`, no prefix): discovery documents and registration (plan 18-06), token
| (plan 18-11). The authorize/consent routes are NOT here: they are web routes (routes/web/oauth-authorize.php).
| Rule: every route is named, carries an `access:` rule and is never a closure (route:cache).
*/

use App\Http\Controllers\Oauth\MetadataController;
use App\Http\Controllers\Oauth\RegisterController;
use Illuminate\Support\Facades\Route;
use Laravel\Passport\Http\Controllers\AccessTokenController;

Route::get('/.well-known/oauth-protected-resource', [MetadataController::class, 'protectedResource'])->middleware('access:public')->name('oauth.metadata.protected_resource');
Route::get('/.well-known/oauth-protected-resource/mcp', [MetadataController::class, 'protectedResource'])->middleware('access:public')->name('oauth.metadata.protected_resource_mcp');
Route::get('/.well-known/oauth-authorization-server', [MetadataController::class, 'authorizationServer'])->middleware('access:public')->name('oauth.metadata.authorization_server');
Route::get('/.well-known/oauth-authorization-server/mcp', [MetadataController::class, 'authorizationServer'])->middleware('access:public')->name('oauth.metadata.authorization_server_mcp');
Route::post('/oauth/register', RegisterController::class)->middleware(['access:public', 'throttle:oauth-register'])->name('oauth.register');
Route::post('/oauth/token', [AccessTokenController::class, 'issueToken'])->middleware(['access:public', 'throttle:oauth-token'])->name('oauth.token');
