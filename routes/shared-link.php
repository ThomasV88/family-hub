<?php

use App\Http\Controllers\Shopping\Shared\SharedListController;
use Illuminate\Support\Facades\Route;

// Registered by bootstrap/app.php under the sessionless `shared-link` middleware group. The token in the path is the only
// credential, so nothing here may start a session, set a cookie or log the URL.
$read = ['access:public', 'no-referrer', 'noindex', 'throttle:shopping-share-read'];
$write = ['access:public', 'no-referrer', 'noindex', 'throttle:shopping-share-write'];
$token = '[A-Za-z0-9_-]{43}';

Route::get('/s/{token}', [SharedListController::class, 'show'])
    ->where('token', $token)->middleware($read)->name('shopping.shared.show');
Route::put('/s/{token}/lock', [SharedListController::class, 'lock'])
    ->where('token', $token)->middleware($write)->name('shopping.shared.lock');
Route::put('/s/{token}/items/{item}/state', [SharedListController::class, 'state'])
    ->where('token', $token)->whereNumber('item')->middleware($write)->name('shopping.shared.items.state');
Route::post('/s/{token}/finish', [SharedListController::class, 'finish'])
    ->where('token', $token)->middleware($write)->name('shopping.shared.finish');
