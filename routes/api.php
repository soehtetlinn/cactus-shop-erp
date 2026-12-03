<?php

use App\Http\Controllers\Api\CatalogController;
use App\Http\Controllers\Api\SourcingController;
use Illuminate\Support\Facades\Route;

// Public, read-only catalog for the Telegram Mini App and the static website.
Route::middleware('throttle:120,1')->group(function () {
    Route::get('/shop/catalog', [CatalogController::class, 'show'])->name('api.catalog');
    Route::options('/shop/catalog', [CatalogController::class, 'options']);
});

// n8n / scraper → 1688 offer with sizes & colours (Bearer SOURCING_API_TOKEN).
Route::middleware('throttle:30,1')->post('/sourcing/offers', [SourcingController::class, 'store'])->name('api.sourcing.offers');

Route::fallback(fn () => response()->json(['error' => 'Not found'], 404));
