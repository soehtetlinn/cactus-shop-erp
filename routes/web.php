<?php

use App\Http\Controllers\Auth\GoogleController;
use Illuminate\Support\Facades\Route;

Route::get('/', fn () => redirect('/admin'));

Route::middleware('throttle:20,1')->group(function () {
    Route::get('/auth/google/redirect', [GoogleController::class, 'redirect'])->name('auth.google.redirect');
    Route::get('/auth/google/callback', [GoogleController::class, 'callback'])->name('auth.google.callback');
});
Route::get('/auth/pending', [GoogleController::class, 'pending'])->name('auth.pending');

// Marketplace OAuth return URL (register exactly this URL in each seller/partner console).
Route::get('/marketplace/callback', \App\Http\Controllers\Marketplace\CallbackController::class)
    ->middleware(['auth', 'throttle:20,1'])->name('marketplace.callback');

// Owner Telegram bot (off while TELEGRAM_BOT_TOKEN is empty). Telegram sends the secret header; no CSRF token.
Route::post('/telegram/webhook', \App\Http\Controllers\Telegram\WebhookController::class)
    ->withoutMiddleware([\Illuminate\Foundation\Http\Middleware\PreventRequestForgery::class])
    ->middleware('throttle:120,1')->name('telegram.webhook');
