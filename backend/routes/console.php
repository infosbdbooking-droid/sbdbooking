<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('daily-rides:generate-trips')
    ->dailyAt('00:05')
    ->timezone(config('daily_rides.timezone', 'Asia/Kolkata'))
    ->withoutOverlapping();

Schedule::command('daily-rides:release-expired-holds')
    ->everyMinute()
    ->withoutOverlapping();
