<?php

namespace App\Modules\Catalog\Application\Services;

use App\Modules\Catalog\Domain\Models\Product;
use App\Modules\Catalog\Domain\Models\ProductCategory;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class CategoryService
{
    public function list(int $tenantId, array $filters = []): Collection
    {
        $search = trim((string) ($filters['search'] ?? $filters['q'] ?? ''));
        $status = (string) ($filters['status'] ?? 'all');

        $query = ProductCategory::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->with('parent:id,name')
            ->withCount(['products' => function ($q) use ($tenantId) {
                $q->withoutGlobalScopes()->where('tenant_id', $tenantId);
            }])
            ->orderBy('sort_order')
            ->orderBy('name');

        if ($search !== '') {
            $escaped = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $search);
            $query->where(function ($q) use ($escaped) {
                $q->where('name', 'like', "%{$escaped}%")
                    ->orWhere('slug', 'like', "%{$escaped}%");
            });
        }

        if ($status === 'active') {
            $query->where('is_active', true);
        } elseif ($status === 'inactive') {
            $query->where('is_active', false);
        }

        return $query->get();
    }

    public function findOrFail(int $tenantId, int $categoryId): ProductCategory
    {
        return ProductCategory::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->where('id', $categoryId)
            ->with('parent:id,name')
            ->withCount(['products' => function ($q) use ($tenantId) {
                $q->withoutGlobalScopes()->where('tenant_id', $tenantId);
            }])
            ->firstOrFail();
    }

    public function create(int $tenantId, array $data): ProductCategory
    {
        $name = trim((string) $data['name']);
        $slug = !empty($data['slug'])
            ? Str::slug((string) $data['slug'])
            : Str::slug($name);

        if ($slug === '') {
            $slug = 'cat-' . strtolower(Str::random(6));
        }

        $this->assertUniqueSlug($tenantId, $slug);

        $parentId = !empty($data['parent_id']) ? (int) $data['parent_id'] : null;
        if ($parentId !== null) {
            $this->assertValidParent($tenantId, $parentId);
        }

        return ProductCategory::withoutGlobalScopes()->create([
            'tenant_id' => $tenantId,
            'parent_id' => $parentId,
            'name' => $name,
            'slug' => $slug,
            'description' => isset($data['description']) ? trim((string) $data['description']) : null,
            'sort_order' => (int) ($data['sort_order'] ?? 0),
            'is_active' => array_key_exists('is_active', $data) ? (bool) $data['is_active'] : true,
        ]);
    }

    public function update(int $tenantId, int $categoryId, array $data): ProductCategory
    {
        $category = $this->findOrFail($tenantId, $categoryId);

        $name = array_key_exists('name', $data) ? trim((string) $data['name']) : $category->name;
        $slug = array_key_exists('slug', $data) && trim((string) $data['slug']) !== ''
            ? Str::slug((string) $data['slug'])
            : $category->slug;

        if ($slug !== $category->slug) {
            $this->assertUniqueSlug($tenantId, $slug, $category->id);
        }

        $parentId = array_key_exists('parent_id', $data)
            ? (!empty($data['parent_id']) ? (int) $data['parent_id'] : null)
            : $category->parent_id;

        if ($parentId !== null) {
            $this->assertValidParent($tenantId, $parentId, $category->id);
        }

        $category->update([
            'parent_id' => $parentId,
            'name' => $name,
            'slug' => $slug,
            'description' => array_key_exists('description', $data)
                ? ($data['description'] !== null ? trim((string) $data['description']) : null)
                : $category->description,
            'sort_order' => array_key_exists('sort_order', $data)
                ? (int) $data['sort_order']
                : $category->sort_order,
            'is_active' => array_key_exists('is_active', $data)
                ? (bool) $data['is_active']
                : $category->is_active,
        ]);

        return $this->findOrFail($tenantId, $category->id);
    }

    public function delete(int $tenantId, int $categoryId): void
    {
        $category = $this->findOrFail($tenantId, $categoryId);

        $usedByProducts = Product::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->where('category_id', $category->id)
            ->exists();

        if ($usedByProducts) {
            throw ValidationException::withMessages([
                'category' => ['Kategori tidak dapat dihapus karena masih digunakan oleh produk aktif/terdaftar.'],
            ]);
        }

        $hasChildren = ProductCategory::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->where('parent_id', $category->id)
            ->exists();

        if ($hasChildren) {
            throw ValidationException::withMessages([
                'category' => ['Kategori tidak dapat dihapus karena masih memiliki sub-kategori.'],
            ]);
        }

        $category->delete();
    }

    private function assertUniqueSlug(int $tenantId, string $slug, ?int $ignoreId = null): void
    {
        $exists = ProductCategory::withoutGlobalScopes()
            ->withTrashed()
            ->where('tenant_id', $tenantId)
            ->where('slug', $slug)
            ->when($ignoreId !== null, fn ($q) => $q->where('id', '!=', $ignoreId))
            ->exists();

        if ($exists) {
            throw ValidationException::withMessages([
                'slug' => ["Slug kategori '{$slug}' sudah digunakan pada tenant ini."],
            ]);
        }
    }

    private function assertValidParent(int $tenantId, int $parentId, ?int $selfId = null): void
    {
        if ($selfId !== null && $parentId === $selfId) {
            throw ValidationException::withMessages([
                'parent_id' => ['Kategori tidak dapat menjadi induk bagi dirinya sendiri.'],
            ]);
        }

        $parent = ProductCategory::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->where('id', $parentId)
            ->first();

        if (!$parent) {
            throw ValidationException::withMessages([
                'parent_id' => ['Kategori induk tidak ditemukan pada tenant ini.'],
            ]);
        }

        if ($selfId !== null) {
            $cursor = $parent;
            $guard = 0;
            while ($cursor && $cursor->parent_id !== null && $guard < 20) {
                if ((int) $cursor->parent_id === $selfId) {
                    throw ValidationException::withMessages([
                        'parent_id' => ['Relasi induk kategori tidak boleh membentuk siklus melingkar.'],
                    ]);
                }
                $cursor = ProductCategory::withoutGlobalScopes()
                    ->where('tenant_id', $tenantId)
                    ->where('id', $cursor->parent_id)
                    ->first();
                $guard++;
            }
        }
    }
}
