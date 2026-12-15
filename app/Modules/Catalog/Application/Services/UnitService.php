<?php

namespace App\Modules\Catalog\Application\Services;

use App\Modules\Catalog\Domain\Models\Product;
use App\Modules\Catalog\Domain\Models\ProductUnitConversion;
use App\Modules\Catalog\Domain\Models\ProductVariant;
use App\Modules\Catalog\Domain\Models\Unit;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

class UnitService
{
    public function list(int $tenantId, array $filters = []): Collection
    {
        $search = trim((string) ($filters['search'] ?? $filters['q'] ?? ''));
        $status = (string) ($filters['status'] ?? 'all');

        $query = Unit::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->withCount([
                'products' => fn ($q) => $q->withoutGlobalScopes()->where('tenant_id', $tenantId),
                'conversions' => fn ($q) => $q->withoutGlobalScopes()->where('tenant_id', $tenantId),
            ])
            ->orderBy('name');

        if ($search !== '') {
            $escaped = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $search);
            $query->where(function ($q) use ($escaped) {
                $q->where('name', 'like', "%{$escaped}%")
                    ->orWhere('symbol', 'like', "%{$escaped}%");
            });
        }

        if ($status === 'active') {
            $query->where('is_active', true);
        } elseif ($status === 'inactive') {
            $query->where('is_active', false);
        }

        return $query->get();
    }

    public function findOrFail(int $tenantId, int $unitId): Unit
    {
        return Unit::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->where('id', $unitId)
            ->withCount([
                'products' => fn ($q) => $q->withoutGlobalScopes()->where('tenant_id', $tenantId),
                'conversions' => fn ($q) => $q->withoutGlobalScopes()->where('tenant_id', $tenantId),
            ])
            ->firstOrFail();
    }

    public function create(int $tenantId, array $data): Unit
    {
        $symbol = strtoupper(trim((string) $data['symbol']));
        $name = trim((string) $data['name']);
        $category = !empty($data['category']) ? trim((string) $data['category']) : 'quantity';

        $this->assertUniqueSymbol($tenantId, $symbol);

        return Unit::withoutGlobalScopes()->create([
            'tenant_id' => $tenantId,
            'symbol' => $symbol,
            'name' => $name,
            'category' => $category,
            'is_active' => array_key_exists('is_active', $data) ? (bool) $data['is_active'] : true,
        ]);
    }

    public function update(int $tenantId, int $unitId, array $data): Unit
    {
        $unit = $this->findOrFail($tenantId, $unitId);

        $symbol = array_key_exists('symbol', $data)
            ? strtoupper(trim((string) $data['symbol']))
            : $unit->symbol;

        if ($symbol !== $unit->symbol) {
            $this->assertUniqueSymbol($tenantId, $symbol, $unit->id);
        }

        $unit->update([
            'symbol' => $symbol,
            'name' => array_key_exists('name', $data) ? trim((string) $data['name']) : $unit->name,
            'category' => array_key_exists('category', $data) ? trim((string) $data['category']) : $unit->category,
            'is_active' => array_key_exists('is_active', $data) ? (bool) $data['is_active'] : $unit->is_active,
        ]);

        return $this->findOrFail($tenantId, $unit->id);
    }

    public function delete(int $tenantId, int $unitId): void
    {
        $unit = $this->findOrFail($tenantId, $unitId);

        $usedInProducts = Product::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->where('base_unit_id', $unit->id)
            ->exists();

        $usedInVariants = ProductVariant::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->where('base_unit_id', $unit->id)
            ->exists();

        $usedInConversions = ProductUnitConversion::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->where('unit_id', $unit->id)
            ->exists();

        if ($usedInProducts || $usedInVariants || $usedInConversions) {
            throw ValidationException::withMessages([
                'unit' => ['Satuan tidak dapat dihapus karena masih digunakan oleh produk atau konversi satuan.'],
            ]);
        }

        $unit->delete();
    }

    private function assertUniqueSymbol(int $tenantId, string $symbol, ?int $ignoreId = null): void
    {
        $exists = Unit::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->where('symbol', $symbol)
            ->when($ignoreId !== null, fn ($q) => $q->where('id', '!=', $ignoreId))
            ->exists();

        if ($exists) {
            throw ValidationException::withMessages([
                'symbol' => ["Simbol satuan '{$symbol}' sudah terdaftar pada tenant ini."],
            ]);
        }
    }
}
