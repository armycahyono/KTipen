<?php

namespace App\Core\Tenancy;

use Illuminate\Support\Facades\DB;

class SetTenantContextInQueue
{
    /**
     * Process the queued job with isolated tenant context.
     */
    public function handle(mixed $job, callable $next): mixed
    {
        $context = app(TenantContext::class);

        if (isset($job->tenantId)) {
            $tenant = DB::connection('platform')->table('tenants')
                ->where('id', $job->tenantId)
                ->where('status', 'active')
                ->first();

            if ($tenant) {
                $context->setTenant($tenant);
            }
        }

        if (isset($job->branchId) && $context->hasTenant()) {
            $branch = DB::table('branches')
                ->where('id', $job->branchId)
                ->where('tenant_id', $context->id())
                ->first();

            if ($branch) {
                $context->setBranch($branch);
            }
        }

        try {
            return $next($job);
        } finally {
            // Bersihkan konteks agar tidak bocor ke job berikutnya pada worker yang sama
            $context->reset();
        }
    }
}
