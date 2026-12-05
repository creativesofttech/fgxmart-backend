<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Schedule::command('logistics:sync-locations --pending')->everyMinute()->runInBackground()->withoutOverlapping(60);
Schedule::command('logistics:sync-locations')->everyFiveMinutes()->runInBackground()->withoutOverlapping(60);

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');
