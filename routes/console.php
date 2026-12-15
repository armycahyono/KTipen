<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote')->hourly();

/*
|--------------------------------------------------------------------------
| KTipen Background Task Scheduler
|--------------------------------------------------------------------------
*/

// Proses kedaluwarsa otomatis untuk invoice dan subscription
Schedule::command('saas:process-expirations')
    ->hourly()
    ->withoutOverlapping();

// Rekonsiliasi berkala pemakaian kapasitas tenant secara bertahap & idempoten
Schedule::command('saas:reconcile-capacities --chunk=50 --max-seconds=300')
    ->dailyAt('03:15')
    ->withoutOverlapping()
    ->runInBackground();
