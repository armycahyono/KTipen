<?php

namespace App\Core\Tenancy;

use Illuminate\Database\Eloquent\Model;

trait BelongsToTenant
{
    /**
     * Boot the trait to attach global scope and auto-assign tenant_id.
     */
    public static function bootBelongsToTenant(): void
    {
        // 1. Injeksi Global Scope "WHERE tenant_id = ?"
        static::addGlobalScope(new TenantScope());

        // 2. Isi tenant_id secara otomatis saat membuat record baru jika belum diisi
        static::creating(function (Model $model) {
            $context = app(TenantContext::class);
            if (!$model->tenant_id && $context->hasTenant()) {
                $model->tenant_id = $context->id();
            }
        });
    }

    /**
     * Relasi ke model Tenant di Modul SaaS
     */
    public function tenant()
    {
        return $this->belongsTo(\App\Modules\SaaS\Domain\Models\Tenant::class, 'tenant_id');
    }
}
