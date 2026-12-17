<?php

namespace App\Modules\SaaS\Application\Services;

use App\Models\User;
use App\Modules\Platform\Domain\Models\PlatformUser;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class TenantAuditLogger
{
    public static function logInternal(
        ?Request $request,
        int $tenantId,
        string $module,
        string $action,
        string $description,
        string $severity = 'normal',
        ?string $subjectType = null,
        ?int $subjectId = null,
        array $oldValues = [],
        array $newValues = [],
        ?int $branchId = null
    ): void {
        try {
            $actor = $request?->user();
            $operationalUserId = ($actor instanceof User) ? (int) $actor->id : null;
            $resolvedBranchId = $branchId
                ?? ($request?->header('X-Branch-ID') ? (int) $request->header('X-Branch-ID') : null);

            $resolvedOld = $oldValues;
            $resolvedNew = $newValues;
            if ($actor instanceof User && strtolower((string) $actor->role) === 'super_admin') {
                $resolvedNew['impersonated_by'] = $actor->name;
            } elseif ($actor instanceof PlatformUser) {
                $resolvedNew['platform_actor_id'] = (int) $actor->id;
            }

            DB::connection('operational')->table('operational_audit_logs')->insert([
                'tenant_id' => $tenantId,
                'branch_id' => $resolvedBranchId,
                'user_id' => $operationalUserId,
                'module' => $module,
                'action' => strtoupper($action),
                'severity' => in_array($severity, ['info', 'important', 'critical'], true) ? $severity : 'info',
                'subject_type' => $subjectType,
                'subject_id' => $subjectId,
                'description' => $description,
                'old_values' => !empty($resolvedOld) ? json_encode($resolvedOld, JSON_UNESCAPED_UNICODE) : null,
                'new_values' => !empty($resolvedNew) ? json_encode($resolvedNew, JSON_UNESCAPED_UNICODE) : null,
                'ip_address' => $request?->ip(),
                'created_at' => now(),
            ]);
        } catch (\Throwable) {
            // Jangan gagalkan operasi utama bila logging bermasalah
        }
    }

    public static function logPlatform(
        ?Request $request,
        int $tenantId,
        string $action,
        string $description,
        string $severity = 'info',
        ?string $subjectType = null,
        ?int $subjectId = null,
        array $extraProps = []
    ): void {
        try {
            $actor = $request?->user();
            $platformUserId = ($actor instanceof PlatformUser) ? (int) $actor->id : null;
            $newValues = $extraProps;
            if ($actor instanceof User) {
                $newValues['operational_user_id'] = (int) $actor->id;
            }

            DB::connection('platform')->table('platform_audit_logs')->insert([
                'platform_user_id' => $platformUserId,
                'tenant_id' => $tenantId > 0 ? $tenantId : null,
                'module' => 'platform',
                'action' => strtoupper($action),
                'severity' => in_array($severity, ['info', 'important', 'critical'], true) ? $severity : 'info',
                'subject_type' => $subjectType,
                'subject_id' => $subjectId,
                'description' => $description,
                'new_values' => !empty($newValues) ? json_encode($newValues, JSON_UNESCAPED_UNICODE) : null,
                'ip_address' => $request?->ip(),
                'user_agent' => $request?->userAgent(),
                'created_at' => now(),
            ]);
        } catch (\Throwable) {
            // Jangan gagalkan operasi utama bila logging bermasalah
        }
    }
}
