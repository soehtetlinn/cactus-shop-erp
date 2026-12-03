<?php

use App\Http\Controllers\Api\CatalogController;
use Illuminate\Support\Facades\Route;

// Public, read-only catalog for the Telegram Mini App and the static website.
Route::middleware('throttle:120,1')->group(function () {
    Route::get('/shop/catalog', [CatalogController::class, 'show'])->name('api.catalog');
    Route::options('/shop/catalog', [CatalogController::class, 'options']);
});

Route::fallback(fn () => response()->json(['error' => 'Not found'], 404));
