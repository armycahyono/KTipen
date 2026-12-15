<?php

namespace App\Modules\SaaS\Providers;

use App\Modules\SaaS\Http\Controllers\TenantExperienceController;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

class SaaSServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        if ($this->app->runningInConsole()) {
            $this->commands([
                \App\Modules\SaaS\Console\Commands\ProcessSubscriptionExpirationsCommand::class,
            ]);
        }

        Route::prefix('api/v1/saas')
            ->middleware('api')
            ->group(__DIR__ . '/../Routes/api.php');

        Route::prefix('api/v1/experience')
            ->middleware(['api', 'auth:sanctum'])
            ->group(function () {
                Route::get('/configuration', [TenantExperienceController::class, 'show']);
                Route::put('/settings', [TenantExperienceController::class, 'update']);
                Route::put('/preferences', [TenantExperienceController::class, 'updatePreferences']);
                Route::delete('/preferences', [TenantExperienceController::class, 'resetPreferences']);
            });
    }
}
