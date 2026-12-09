<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Periodic cleaning alerts (idempotent, so hourly catches up after missed runs)
Schedule::command('cleaning:check-notifications')->hourly();

// Send today's arrivals/departures PDF reports over WhatsApp every morning
Schedule::command('reports:send-today')->dailyAt('08:00');

// Empty, ready rooms to the cleaning supervisor over WhatsApp every morning
Schedule::command('cleaning:send-available-rooms')->dailyAt('08:00');
