<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Safety net for abandoned tables: close dining sessions idle past the
// configured timeout so their QR links stop working (see config/dining.php).
Schedule::command('sessions:close-idle')->everyFifteenMinutes();

// Refill "made fresh daily" products (desserts) when each restaurant's business
// day rolls over. Hourly because restaurants sit in different timezones; the
// command only touches a product once per day (see config/stock.php).
Schedule::command('stock:reset-daily')->hourly();

// Drop sign-in tokens that expired more than a day ago (see config/sanctum.php).
Schedule::command('sanctum:prune-expired --hours=24')->daily();

// Nightly copy of the whole database to the backups disk (a Railway bucket in
// production), 30 days kept. 03:00 Yerevan: the quietest hour for restaurants.
Schedule::command('app:backup-database')->dailyAt('03:00')->timezone('Asia/Yerevan')->withoutOverlapping()
    // Sentry alerts if the backup fails or doesn't run.
    ->sentryMonitor('nightly-database-backup');
