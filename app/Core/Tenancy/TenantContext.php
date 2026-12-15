<?php

namespace App\Core\Tenancy;

class TenantContext
{
    private ?object $tenant = null;
    private ?object $branch = null;
    private ?object $user = null;

    /**
     * Set active tenant
     */
    public function setTenant(?object $tenant): void
    {
        $this->tenant = $tenant;
    }

    /**
     * Get active tenant
     */
    public function getTenant(): ?object
    {
        return $this->tenant;
    }

    /**
     * Get active tenant ID, throw exception if not initialized
     */
    public function id(): int
    {
        if (!$this->tenant) {
            throw new \RuntimeException("TenantContext belum diinisialisasi untuk request ini.");
        }

        return (int) $this->tenant->id;
    }

    /**
     * Get active tenant ID or null if not initialized
     */
    public function getTenantId(): ?int
    {
        return $this->tenant ? (int) $this->tenant->id : null;
    }

    /**
     * Check if tenant is initialized
     */
    public function hasTenant(): bool
    {
        return $this->tenant !== null;
    }

    /**
     * Set active branch
     */
    public function setBranch(?object $branch): void
    {
        $this->branch = $branch;
    }

    /**
     * Get active branch
     */
    public function getBranch(): ?object
    {
        return $this->branch;
    }

    /**
     * Get active branch ID
     */
    public function branchId(): ?int
    {
        return $this->branch ? (int) $this->branch->id : null;
    }

    /**
     * Set active user
     */
    public function setUser(?object $user): void
    {
        $this->user = $user;
    }

    /**
     * Get active user
     */
    public function user(): ?object
    {
        return $this->user;
    }

    /**
     * Reset context (useful between tests or queue jobs)
     */
    public function reset(): void
    {
        $this->tenant = null;
        $this->branch = null;
        $this->user = null;
    }
}
