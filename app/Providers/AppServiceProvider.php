<?php

namespace App\Providers;

use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // Bind TenantContext sebagai Singleton lifecycle request
        $this->app->singleton(\App\Core\Tenancy\TenantContext::class, function () {
            return new \App\Core\Tenancy\TenantContext();
        });
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        \Illuminate\Support\Facades\Auth::viaRequest('platform_sanctum', function (\Illuminate\Http\Request $request) {
            $bearer = $request->bearerToken();
            if (!$bearer) {
                return null;
            }

            $accessToken = \App\Core\Authentication\PlatformPersonalAccessToken::findToken($bearer);
            if (!$accessToken) {
                return null;
            }

            $expiration = config('sanctum.expiration');
            if ($expiration && $accessToken->created_at->lte(now()->subMinutes((int) $expiration))) {
                return null;
            }

            if ($accessToken->expires_at && $accessToken->expires_at->isPast()) {
                return null;
            }

            $tokenable = $accessToken->tokenable;
            if (!$tokenable instanceof \App\Modules\Platform\Domain\Models\PlatformUser) {
                return null;
            }

            if (isset($tokenable->is_active) && !$tokenable->is_active) {
                return null;
            }

            $accessToken->forceFill(['last_used_at' => now()])->save();

            return $tokenable->withAccessToken($accessToken);
        });
    }
}
