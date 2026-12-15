<?php

namespace App\Modules\SaaS\Domain\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PlanEntitlement extends Model
{
    protected $table = 'plan_entitlements';

    protected $fillable = [
        'subscription_plan_id',
        'entitlement_key',
        'entitlement_value',
    ];

    protected $casts = [
        'subscription_plan_id' => 'integer',
    ];

    public function plan(): BelongsTo
    {
        return $this->belongsTo(SubscriptionPlan::class, 'subscription_plan_id');
    }
}
