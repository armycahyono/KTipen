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
            $props = [
                'severity' => in_array($severity, ['normal', 'important', 'critical'], true) ? $severity : 'normal',
            ];
            if (!empty($oldValues)) {
                $props['old_values'] = $oldValues;
            }
            if (!empty($newValues)) {
                $props['new_values'] = $newValues;
            }
            if ($user && strtolower((string) $user->role) === 'super_admin') {
                $props['impersonated_by'] = $user->name;
            }

            $resolvedBranchId = $branchId
                ?? ($request?->header('X-Branch-ID') ? (int) $request->header('X-Branch-ID') : null);

            DB::table('activity_logs')->insert([
                'tenant_id' => $tenantId,
                'branch_id' => $resolvedBranchId,
                'user_id' => $user?->id,
                'module' => $module,
                'action' => strtoupper($action),
                'description' => $description,
                'subject_type' => $subjectType,
                'subject_id' => $subjectId,
                'properties' => json_encode($props, JSON_UNESCAPED_UNICODE),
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
        string $severity = 'normal',
        ?string $subjectType = null,
        ?int $subjectId = null,
        array $extraProps = []
    ): void {
        try {
            $props = array_merge([
                'severity' => in_array($severity, ['normal', 'important', 'critical'], true) ? $severity : 'normal',
            ], $extraProps);

            DB::table('activity_logs')->insert([
                'tenant_id' => $tenantId,
                'branch_id' => null,
                'user_id' => $request?->user()?->id,
                'module' => 'platform',
                'action' => strtoupper($action),
                'description' => $description,
                'subject_type' => $subjectType,
                'subject_id' => $subjectId,
                'properties' => json_encode($props, JSON_UNESCAPED_UNICODE),
                'ip_address' => $request?->ip(),
                'created_at' => now(),
            ]);
        } catch (\Throwable) {
            // Jangan gagalkan operasi utama bila logging bermasalah
        }
    }
}
