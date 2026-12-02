<?php

use App\Http\Controllers\Shopping\ShareLinkController;
use Illuminate\Support\Facades\Route;

Route::post('/shopping/lists/{list}/share-links', [ShareLinkController::class, 'store'])
    ->whereNumber('list')->middleware(['access:module,shopping,edit', 'throttle:30,1'])->name('shopping.share-links.store');
Route::delete('/shopping/lists/{list}/share-links/{link}', [ShareLinkController::class, 'destroy'])
    ->whereNumber(['list', 'link'])->middleware(['access:module,shopping,edit', 'throttle:60,1'])->name('shopping.share-links.destroy');
