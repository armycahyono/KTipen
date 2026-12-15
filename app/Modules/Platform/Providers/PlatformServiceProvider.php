<?php

namespace App\Modules\Platform\Providers;

use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

class PlatformServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        if ($this->app->runningInConsole()) {
            $this->commands([
                \App\Modules\Platform\Application\Console\RunPlatformBackupCommand::class,
            ]);
        }

        Route::prefix('api/v1/platform')
            ->middleware('api')
            ->group(__DIR__ . '/../Routes/api.php');
    }
}
