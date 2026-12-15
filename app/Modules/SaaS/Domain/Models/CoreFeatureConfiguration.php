<?php

namespace App\Modules\SaaS\Domain\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CoreFeatureConfiguration extends Model
{
    protected $table = 'core_feature_configurations';

    protected $fillable = [
        'feature_id',
        'is_enabled',
        'reason',
        'created_by',
        'updated_by',
    ];

    protected $casts = [
        'feature_id' => 'integer',
        'is_enabled' => 'boolean',
        'created_by' => 'integer',
        'updated_by' => 'integer',
    ];

    public function feature(): BelongsTo
    {
        return $this->belongsTo(Feature::class, 'feature_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function updater(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }
}
