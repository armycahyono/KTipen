<?php

namespace App\Providers;

use Illuminate\Support\ServiceProvider;

class ModularMonolithServiceProvider extends ServiceProvider
{
    /**
     * Daftar Module Service Providers KTipen
     */
    protected array $moduleProviders = [
        \App\Modules\SaaS\Providers\SaaSServiceProvider::class,
        \App\Modules\Platform\Providers\PlatformServiceProvider::class,
        \App\Modules\Branch\Providers\BranchServiceProvider::class,
        \App\Modules\Employee\Providers\EmployeeServiceProvider::class,
        \App\Modules\Catalog\Providers\CatalogServiceProvider::class,
        \App\Modules\Sales\Providers\SalesServiceProvider::class,
        \App\Modules\Inventory\Providers\InventoryServiceProvider::class,
        \App\Modules\Procurement\Providers\ProcurementServiceProvider::class,
        \App\Modules\Customer\Providers\CustomerServiceProvider::class,
        \App\Modules\Expense\Providers\ExpenseServiceProvider::class,
        \App\Modules\Reporting\Providers\ReportingServiceProvider::class,
    ];

    /**
     * Register any application services.
     */
    public function register(): void
    {
        foreach ($this->moduleProviders as $provider) {
            $this->app->register($provider);
        }
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        //
    }
}
