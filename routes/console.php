<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('backup:run')->dailyAt('02:00');

Schedule::command('reports:send-digest --period=weekly --role=Management Director')->weeklyOn(1, '07:00');

Schedule::command('activity-emails:fetch-replies')->everyMinute()->withoutOverlapping();
