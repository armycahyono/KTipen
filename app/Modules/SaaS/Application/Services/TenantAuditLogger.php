<?php

namespace App\Modules\SaaS\Application\Services;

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
            $user = $request?->user();
            $resolvedBranchId = $branchId
                ?? ($request?->header('X-Branch-ID') ? (int) $request->header('X-Branch-ID') : null);

            $resolvedOld = $oldValues;
            $resolvedNew = $newValues;
            if ($user && strtolower((string) $user->role) === 'super_admin') {
                $resolvedNew['impersonated_by'] = $user->name;
            }

            DB::connection('operational')->table('operational_audit_logs')->insert([
                'tenant_id' => $tenantId,
                'branch_id' => $resolvedBranchId,
                'user_id' => $user?->id,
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
            DB::connection('platform')->table('platform_audit_logs')->insert([
                'platform_user_id' => null,
                'tenant_id' => $tenantId > 0 ? $tenantId : null,
                'module' => 'platform',
                'action' => strtoupper($action),
                'severity' => in_array($severity, ['info', 'important', 'critical'], true) ? $severity : 'info',
                'subject_type' => $subjectType,
                'subject_id' => $subjectId,
                'description' => $description,
                'new_values' => !empty($extraProps) ? json_encode($extraProps, JSON_UNESCAPED_UNICODE) : null,
                'ip_address' => $request?->ip(),
                'user_agent' => $request?->userAgent(),
                'created_at' => now(),
            ]);
        } catch (\Throwable) {
            // Jangan gagalkan operasi utama bila logging bermasalah
        }
    }
}
