<?php

namespace App\Modules\Reporting\Providers;

use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

class ReportingServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        Route::prefix('api/v1/reporting')
            ->middleware('api')
            ->group(__DIR__ . '/../Routes/api.php');

        Route::prefix('api/v1/reports')
            ->middleware('api')
            ->group(__DIR__ . '/../Routes/reports_api.php');
    }
}
