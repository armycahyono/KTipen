<?php

namespace App\Core\Tenancy;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class TenantResolver
{
    public function __construct(
        protected TenantContext $context
    ) {}

    /**
     * Resolve tenant from HTTP request (Route parameter {tenant}, Header X-Tenant-ID, Subdomain, or Authenticated User).
     * Selalu membaca dari koneksi `platform` (`ktipen_platform.tenants`).
     */
    public function resolve(Request $request, bool $onlyActive = false): ?object
    {
        $tenantIdentifier = $request->route('tenant');

        if (!$tenantIdentifier) {
            $tenantIdentifier = $request->header('X-Tenant-ID');
        }

        if (!$tenantIdentifier) {
            $host = strtolower($request->getHost());
            $appHost = strtolower((string) parse_url((string) config('app.url'), PHP_URL_HOST));
            $isRootOrLocal = $host === $appHost
                || in_array($host, ['localhost', '127.0.0.1'], true)
                || filter_var($host, FILTER_VALIDATE_IP) !== false;

            if (!$isRootOrLocal) {
                $parts = explode('.', $host);
                $reserved = config('app.reserved_subdomains', ['www', 'api', 'app', 'console']);
                if (count($parts) > 2 && !in_array($parts[0], $reserved, true)) {
                    $tenantIdentifier = $parts[0];
                }
            }
        }

        if (!$tenantIdentifier) {
            $user = $request->user('sanctum') ?? $request->user();
            if ($user && method_exists($user, 'resolveActiveTenantId')) {
                $tenantIdentifier = $user->resolveActiveTenantId();
            }
        }

        if (!$tenantIdentifier) {
            return null;
        }

        $query = DB::connection('platform')->table('tenants')
            ->whereNull('deleted_at')
            ->where(function ($q) use ($tenantIdentifier) {
                if (is_numeric($tenantIdentifier)) {
                    $q->where('id', (int) $tenantIdentifier);
                } else {
                    $q->where('slug', (string) $tenantIdentifier);
                }
            });

        if ($onlyActive) {
            $query->where('status', 'active');
        }

        $tenant = $query->first();

        if ($tenant && strtolower((string) $tenant->status) === 'active') {
            $this->context->setTenant($tenant);
        }

        return $tenant;
    }
}
