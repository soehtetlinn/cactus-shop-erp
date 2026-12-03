<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Rebuild the static website every night so prices and stock stay fresh.
Schedule::command('storefront:build')->dailyAt('04:00')->withoutOverlapping();

// Marketplace connections: refresh tokens, pull orders + platform stock, expiry alerts.
Schedule::command('marketplace:sync')->hourly()->withoutOverlapping();
