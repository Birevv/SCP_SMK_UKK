<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('pkl:send-reminders --slot=afternoon')
    ->dailyAt('15:00')
    ->weekdays()
    ->timezone('Asia/Jakarta');

Schedule::command('pkl:send-reminders --slot=evening')
    ->dailyAt('20:00')
    ->weekdays()
    ->timezone('Asia/Jakarta');

Schedule::command('pkl:send-teacher-monitoring-reminders')
    ->dailyAt('08:00')
    ->weekdays()
    ->when(fn () => now('Asia/Jakarta')->day <= 3)
    ->timezone('Asia/Jakarta');
