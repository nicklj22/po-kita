<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// No rule waits for these: checkout and the tracking page check everything themselves.
Schedule::command('batches:close')->hourly();
Schedule::command('payments:sync-midtrans')->hourly();
Schedule::command('orders:send-reminders')->dailyAt('09:00');
