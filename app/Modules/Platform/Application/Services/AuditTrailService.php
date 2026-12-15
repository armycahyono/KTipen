<?php

namespace App\Modules\Platform\Application\Services;

use App\Modules\Platform\Domain\Models\ActivityLog;
use App\Modules\Platform\Domain\Models\AuditLog;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

class AuditTrailService
{
    /**
     * Daftar field sensitif yang wajib di-sanitasi (Redaction)
     */
    protected array $sensitiveFields = [
        'password',
        'password_hash',
        'pin',
        'secret',
        'api_key',
        'secret_key',
        'token',
        'cvv',
        'card_number',
    ];

    /**
     * Catat Audit Mutasi Data Kritis (Before vs After Diff) - Append Only
     */
    public function logAudit(
        int $tenantId,
        ?int $userId,
        string $event, // created, updated, deleted, restored, force_deleted
        string $auditableType,
        int $auditableId,
        ?array $oldValues = null,
        ?array $newValues = null,
        ?string $ipAddress = null,
        ?string $userAgent = null,
        string $source = 'web',
        ?string $requestId = null
    ): AuditLog {
        $sanitizedOld = $oldValues ? $this->sanitizePayload($oldValues) : null;
        $sanitizedNew = $newValues ? $this->sanitizePayload($newValues) : null;

        return AuditLog::withoutGlobalScopes()->create([
            'tenant_id' => $tenantId,
            'user_id' => $userId,
            'impersonator_id' => null,
            'source' => $source,
            'event' => $event,
            'auditable_type' => $auditableType,
            'auditable_id' => $auditableId,
            'old_values' => $sanitizedOld,
            'new_values' => $sanitizedNew,
            'ip_address' => $ipAddress,
            'user_agent' => $userAgent ? substr($userAgent, 0, 255) : null,
            'request_id' => $requestId ?? (string) Str::uuid(),
            'created_at' => Carbon::now(),
        ]);
    }

    /**
     * Catat Aktivitas Operasional Pengguna (Human-Readable Activity Narrative)
     */
    public function logActivity(
        int $tenantId,
        ?int $branchId,
        ?int $userId,
        string $module,
        string $action,
        string $description,
        ?string $subjectType = null,
        ?int $subjectId = null,
        ?array $properties = null,
        ?string $ipAddress = null
    ): ActivityLog {
        return ActivityLog::withoutGlobalScopes()->create([
            'tenant_id' => $tenantId,
            'branch_id' => $branchId,
            'user_id' => $userId,
            'module' => $module,
            'action' => $action,
            'description' => $description,
            'subject_type' => $subjectType,
            'subject_id' => $subjectId,
            'properties' => $properties ? $this->sanitizePayload($properties) : null,
            'ip_address' => $ipAddress,
            'created_at' => Carbon::now(),
        ]);
    }

    /**
     * Sanitasi data sensitif
     */
    protected function sanitizePayload(array $data): array
    {
        $sanitized = [];
        foreach ($data as $key => $value) {
            if (is_array($value)) {
                $sanitized[$key] = $this->sanitizePayload($value);
            } elseif (in_array(strtolower($key), $this->sensitiveFields, true)) {
                $sanitized[$key] = '[REDACTED]';
            } else {
                $sanitized[$key] = $value;
            }
        }
        return $sanitized;
    }
}
