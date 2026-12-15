<?php

namespace App\Core\Authorization;

class AccessContext
{
    /**
     * @param array<string> $permissions Daftar nama permission aktif pengguna
     * @param array<string> $roles Daftar nama role aktif pengguna
     * @param array<int> $accessibleBranchIds Daftar ID cabang yang diizinkan
     * @param bool $isOwner Apakah pengguna adalah pemilik tenant
     */
    public function __construct(
        public readonly int $userId,
        public readonly int $tenantId,
        public readonly array $permissions = [],
        public readonly array $roles = [],
        public readonly array $accessibleBranchIds = [],
        public readonly bool $isOwner = false
    ) {}

    /**
     * Periksa apakah pengguna memiliki permission tertentu
     */
    public function hasPermission(string $permission): bool
    {
        if ($this->isOwner) {
            return true;
        }

        return in_array($permission, $this->permissions, true) || in_array('*', $this->permissions, true);
    }

    /**
     * Periksa apakah pengguna memiliki akses ke cabang tertentu
     */
    public function canAccessBranch(?int $branchId): bool
    {
        if ($this->isOwner || $branchId === null) {
            return true;
        }

        return in_array($branchId, $this->accessibleBranchIds, true);
    }
}
