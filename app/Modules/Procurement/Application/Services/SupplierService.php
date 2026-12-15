<?php

namespace App\Modules\Procurement\Application\Services;

use App\Modules\Procurement\Domain\Models\Supplier;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class SupplierService
{
    public function list(int $tenantId, array $filters = []): LengthAwarePaginator
    {
        $search = trim((string) ($filters['search'] ?? $filters['q'] ?? ''));
        $status = (string) ($filters['status'] ?? 'all');
        $perPage = max(1, min(100, (int) ($filters['per_page'] ?? 20)));

        $query = Supplier::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->withCount(['purchases' => fn ($q) => $q->withoutGlobalScopes()->where('tenant_id', $tenantId)])
            ->orderBy('name');

        if ($search !== '') {
            $escaped = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $search);
            $query->where(function ($q) use ($escaped) {
                $q->where('name', 'like', "%{$escaped}%")
                    ->orWhere('code', 'like', "%{$escaped}%")
                    ->orWhere('phone', 'like', "%{$escaped}%");
            });
        }

        if ($status === 'active') {
            $query->where('is_active', true);
        } elseif ($status === 'inactive') {
            $query->where('is_active', false);
        }

        return $query->paginate($perPage);
    }

    public function show(int $tenantId, int $supplierId): Supplier
    {
        return Supplier::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->where('id', $supplierId)
            ->with([
                'purchases' => fn ($q) => $q->withoutGlobalScopes()
                    ->where('tenant_id', $tenantId)
                    ->orderByDesc('id')
                    ->limit(20),
            ])
            ->firstOrFail();
    }

    public function create(int $tenantId, array $data, ?int $userId = null): Supplier
    {
        $code = !empty($data['code'])
            ? strtoupper(trim((string) $data['code']))
            : 'SUP-' . strtoupper(Str::random(6));

        $this->assertUniqueCode($tenantId, $code);

        $supplier = Supplier::withoutGlobalScopes()->create([
            'tenant_id' => $tenantId,
            'code' => $code,
            'name' => trim((string) $data['name']),
            'contact_person' => isset($data['contact_person']) ? trim((string) $data['contact_person']) : null,
            'phone' => isset($data['phone']) ? trim((string) $data['phone']) : null,
            'email' => isset($data['email']) ? trim((string) $data['email']) : null,
            'address' => isset($data['address']) ? trim((string) $data['address']) : null,
            'notes' => isset($data['notes']) ? trim((string) $data['notes']) : null,
            'is_active' => array_key_exists('is_active', $data) ? (bool) $data['is_active'] : true,
        ]);

        $this->logAudit($tenantId, $userId, 'SUPPLIER_CREATED', $supplier->id, "Menambahkan supplier {$supplier->name} ({$supplier->code}).");

        return $supplier;
    }

    public function update(int $tenantId, int $supplierId, array $data, ?int $userId = null): Supplier
    {
        $supplier = Supplier::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->where('id', $supplierId)
            ->firstOrFail();

        $code = array_key_exists('code', $data) && trim((string) $data['code']) !== ''
            ? strtoupper(trim((string) $data['code']))
            : $supplier->code;

        if ($code !== $supplier->code) {
            $this->assertUniqueCode($tenantId, $code, $supplier->id);
        }

        $supplier->update([
            'code' => $code,
            'name' => array_key_exists('name', $data) ? trim((string) $data['name']) : $supplier->name,
            'contact_person' => array_key_exists('contact_person', $data) ? ($data['contact_person'] !== null ? trim((string) $data['contact_person']) : null) : $supplier->contact_person,
            'phone' => array_key_exists('phone', $data) ? ($data['phone'] !== null ? trim((string) $data['phone']) : null) : $supplier->phone,
            'email' => array_key_exists('email', $data) ? ($data['email'] !== null ? trim((string) $data['email']) : null) : $supplier->email,
            'address' => array_key_exists('address', $data) ? ($data['address'] !== null ? trim((string) $data['address']) : null) : $supplier->address,
            'notes' => array_key_exists('notes', $data) ? ($data['notes'] !== null ? trim((string) $data['notes']) : null) : $supplier->notes,
            'is_active' => array_key_exists('is_active', $data) ? (bool) $data['is_active'] : $supplier->is_active,
        ]);

        $this->logAudit($tenantId, $userId, 'SUPPLIER_UPDATED', $supplier->id, "Memperbarui data supplier {$supplier->name}.");

        return $supplier->fresh();
    }

    public function updateStatus(int $tenantId, int $supplierId, bool $isActive, ?int $userId = null): Supplier
    {
        $supplier = Supplier::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->where('id', $supplierId)
            ->firstOrFail();

        $supplier->update(['is_active' => $isActive]);
        $this->logAudit($tenantId, $userId, 'SUPPLIER_STATUS_UPDATED', $supplier->id, "Mengubah status supplier {$supplier->name} menjadi " . ($isActive ? 'aktif' : 'nonaktif') . '.');

        return $supplier->fresh();
    }

    private function assertUniqueCode(int $tenantId, string $code, ?int $ignoreId = null): void
    {
        $exists = Supplier::withoutGlobalScopes()
            ->withTrashed()
            ->where('tenant_id', $tenantId)
            ->where('code', $code)
            ->when($ignoreId !== null, fn ($q) => $q->where('id', '!=', $ignoreId))
            ->exists();

        if ($exists) {
            throw ValidationException::withMessages([
                'code' => ["Kode supplier '{$code}' sudah digunakan pada tenant ini."],
            ]);
        }
    }

    private function logAudit(int $tenantId, ?int $userId, string $action, int $subjectId, string $description): void
    {
        DB::connection('operational')->table('operational_audit_logs')->insert([
            'tenant_id' => $tenantId,
            'user_id' => $userId,
            'module' => 'procurement',
            'action' => $action,
            'severity' => 'info',
            'subject_type' => 'Supplier',
            'subject_id' => $subjectId,
            'description' => $description,
            'ip_address' => request()?->ip(),
            'created_at' => now(),
        ]);
    }
}
