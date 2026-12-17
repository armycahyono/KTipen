<?php

namespace App\Modules\Customer\Application\Services;

use App\Core\Support\DocumentSequence;
use App\Core\Support\PhoneNumber;
use App\Modules\Customer\Domain\Models\Customer;
use App\Modules\Customer\Domain\Models\CustomerRecipient;
use App\Modules\Sales\Domain\Models\Sale;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CustomerService
{
    public function list(int $tenantId, ?string $search = null, ?bool $onlyActive = null, int $perPage = 25): LengthAwarePaginator
    {
        $query = Customer::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->whereNull('deleted_at')
            ->withCount('recipients')
            ->with(['recipients' => fn ($q) => $q
                ->orderByDesc('is_default')
                ->orderBy('name')
                ->select(['id', 'customer_id', 'name', 'phone', 'notes', 'is_default'])]);

        if ($onlyActive !== null) {
            $query->where('is_active', $onlyActive);
        }

        if ($search !== null && trim($search) !== '') {
            $term = '%' . trim($search) . '%';
            $query->where(function ($q) use ($term) {
                $q->where('name', 'like', $term)
                    ->orWhere('phone', 'like', $term)
                    ->orWhere('customer_code', 'like', $term)
                    ->orWhereHas('recipients', fn ($rq) => $rq->where('name', 'like', $term));
            });
        }

        return $query->orderBy('name')->paginate($perPage);
    }

    public function searchQuick(int $tenantId, string $keyword, int $limit = 15): Collection
    {
        $term = '%' . trim($keyword) . '%';

        return Customer::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->whereNull('deleted_at')
            ->where('is_active', true)
            ->where(function ($q) use ($term) {
                $q->where('name', 'like', $term)
                    ->orWhere('phone', 'like', $term)
                    ->orWhere('customer_code', 'like', $term);
            })
            ->with(['recipients' => fn ($q) => $q
                ->orderByDesc('is_default')
                ->orderBy('name')
                ->select(['id', 'customer_id', 'name', 'phone', 'notes', 'is_default'])])
            ->orderBy('name')
            ->limit($limit)
            ->get(['id', 'customer_code', 'name', 'phone', 'address']);
    }

    public function create(int $tenantId, array $data): Customer
    {
        $phone = isset($data['phone']) && trim((string) $data['phone']) !== ''
            ? PhoneNumber::normalizeE164((string) $data['phone'])
            : null;

        return Customer::withoutGlobalScopes()->create([
            'tenant_id' => $tenantId,
            'customer_code' => $data['customer_code'] ?? DocumentSequence::next($tenantId, 'customers', 'customer_code', 'CUST'),
            'name' => trim((string) $data['name']),
            'phone' => $phone,
            'email' => $data['email'] ?? null,
            'address' => $data['address'] ?? null,
            'notes' => $data['notes'] ?? null,
            'is_active' => $data['is_active'] ?? true,
        ]);
    }

    public function update(int $tenantId, int $customerId, array $data): Customer
    {
        $customer = Customer::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->findOrFail($customerId);

        if (array_key_exists('phone', $data) && $data['phone'] !== null && trim((string) $data['phone']) !== '') {
            $data['phone'] = PhoneNumber::normalizeE164((string) $data['phone']);
        }

        $customer->fill(array_intersect_key($data, array_flip([
            'name',
            'phone',
            'email',
            'address',
            'notes',
            'is_active',
        ])));
        $customer->save();

        return $customer;
    }

    public function delete(int $tenantId, int $customerId): void
    {
        $customer = Customer::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->findOrFail($customerId);

        $customer->delete();
    }

    public function transactionHistory(int $tenantId, int $customerId, int $perPage = 20): LengthAwarePaginator
    {
        Customer::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->findOrFail($customerId);

        return Sale::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->where('customer_id', $customerId)
            ->orderByDesc('sale_date')
            ->paginate($perPage);
    }

    public function listRecipients(int $tenantId, int $customerId): Collection
    {
        Customer::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->findOrFail($customerId);

        return CustomerRecipient::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->where('customer_id', $customerId)
            ->orderByDesc('is_default')
            ->orderBy('name')
            ->get();
    }

    public function createRecipient(int $tenantId, int $customerId, array $data): CustomerRecipient
    {
        Customer::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->findOrFail($customerId);

        return DB::connection('operational')->transaction(function () use ($tenantId, $customerId, $data): CustomerRecipient {
            $isDefault = (bool) ($data['is_default'] ?? false);
            if ($isDefault) {
                CustomerRecipient::withoutGlobalScopes()
                    ->where('tenant_id', $tenantId)
                    ->where('customer_id', $customerId)
                    ->update(['is_default' => false]);
            }

            $phone = isset($data['phone']) && trim((string) $data['phone']) !== ''
                ? PhoneNumber::normalizeE164((string) $data['phone'])
                : null;

            return CustomerRecipient::withoutGlobalScopes()->create([
                'tenant_id' => $tenantId,
                'customer_id' => $customerId,
                'name' => trim((string) $data['name']),
                'phone' => $phone,
                'address' => $data['address'] ?? null,
                'notes' => $data['notes'] ?? null,
                'is_default' => $isDefault,
            ]);
        });
    }

    public function updateRecipient(int $tenantId, int $customerId, int $recipientId, array $data): CustomerRecipient
    {
        Customer::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->findOrFail($customerId);

        return DB::connection('operational')->transaction(function () use ($tenantId, $customerId, $recipientId, $data): CustomerRecipient {
            $recipient = CustomerRecipient::withoutGlobalScopes()
                ->where('tenant_id', $tenantId)
                ->where('customer_id', $customerId)
                ->findOrFail($recipientId);

            if (!empty($data['is_default'])) {
                CustomerRecipient::withoutGlobalScopes()
                    ->where('tenant_id', $tenantId)
                    ->where('customer_id', $customerId)
                    ->where('id', '!=', $recipientId)
                    ->update(['is_default' => false]);
            }

            if (array_key_exists('phone', $data) && $data['phone'] !== null && trim((string) $data['phone']) !== '') {
                $data['phone'] = PhoneNumber::normalizeE164((string) $data['phone']);
            }

            $recipient->fill(array_intersect_key($data, array_flip([
                'name',
                'phone',
                'address',
                'notes',
                'is_default',
            ])));
            $recipient->save();

            return $recipient;
        });
    }

    public function deleteRecipient(int $tenantId, int $customerId, int $recipientId): void
    {
        $recipient = CustomerRecipient::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->where('customer_id', $customerId)
            ->findOrFail($recipientId);

        $usedInSales = Sale::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->where('recipient_id', $recipientId)
            ->exists();

        if ($usedInSales) {
            throw ValidationException::withMessages([
                'recipient' => ['Penerima barang tidak dapat dihapus karena sudah digunakan pada transaksi penjualan.'],
            ]);
        }

        $recipient->delete();
    }
}
