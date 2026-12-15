<?php

namespace App\Core\Audit;

use App\Core\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;

class AuditService
{
    /**
     * Kunci data sensitif yang wajib di-redact
     */
    protected array $sensitiveKeys = [
        'password',
        'password_confirmation',
        'pin',
        'token',
        'secret',
        'card_number',
        'cvv',
    ];

    public function __construct(
        protected TenantContext $context
    ) {}

    /**
     * Catat audit log aktivitas penting secara append-only
     */
    public function log(
        string $action,
        string $auditableType,
        int|string $auditableId,
        ?array $oldValues = null,
        ?array $newValues = null
    ): void {
        $tenantId = $this->context->hasTenant() ? $this->context->id() : null;
        $userId = $this->context->user() ? $this->context->user()->id : null;

        DB::table('audit_logs')->insert([
            'tenant_id' => $tenantId,
            'user_id' => $userId,
            'action' => $action,
            'auditable_type' => $auditableType,
            'auditable_id' => (string) $auditableId,
            'old_values' => $oldValues ? json_encode($this->sanitize($oldValues)) : null,
            'new_values' => $newValues ? json_encode($this->sanitize($newValues)) : null,
            'ip_address' => request()->ip(),
            'user_agent' => substr((string) request()->userAgent(), 0, 255),
            'created_at' => now(),
        ]);
    }

    /**
     * Sanitasi data sensitif dari log
     */
    protected function sanitize(array $data): array
    {
        foreach ($data as $key => $value) {
            if (in_array(strtolower($key), $this->sensitiveKeys, true)) {
                $data[$key] = '***REDACTED***';
            } elseif (is_array($value)) {
                $data[$key] = $this->sanitize($value);
            }
        }
        return $data;
    }
}
