<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Schedule::command('currency:refresh')->hourly()->runInBackground()->withoutOverlapping(10);

Schedule::command('logistics:sync-locations --pending')->everyMinute()->runInBackground()->withoutOverlapping(60);
Schedule::command('logistics:sync-locations')->twiceDaily(6, 18)->timezone('Asia/Kolkata')->runInBackground()->withoutOverlapping(60);

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');
