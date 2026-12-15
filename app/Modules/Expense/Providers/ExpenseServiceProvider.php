<?php

namespace App\Modules\Expense\Providers;

use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

class ExpenseServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        Route::prefix('api/v1/expenses')
            ->middleware('api')
            ->group(__DIR__ . '/../Routes/api.php');
    }
}
