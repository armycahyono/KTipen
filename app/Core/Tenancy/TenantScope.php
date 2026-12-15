<?php

namespace App\Core\Tenancy;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;

class TenantScope implements Scope
{
    /**
     * Apply the scope to a given Eloquent query builder.
     */
    public function apply(Builder $builder, Model $model): void
    {
        $context = app(TenantContext::class);

        if ($context->hasTenant()) {
            $builder->where($model->getTable() . '.tenant_id', '=', $context->id());
            return;
        }

        // Fail-closed pada request HTTP API jika TenantContext belum terbentuk agar data lintas tenant tidak bocor
        if (!app()->runningInConsole() && request()?->is('api/*')) {
            $builder->whereRaw('1 = 0');
        }
    }
}
