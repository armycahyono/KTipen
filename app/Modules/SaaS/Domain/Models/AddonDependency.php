<?php

namespace App\Modules\SaaS\Domain\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AddonDependency extends Model
{
    public const TYPE_REQUIRES = 'requires';
    public const TYPE_RECOMMENDED = 'recommended';

    public const TYPES = [
        self::TYPE_REQUIRES,
        self::TYPE_RECOMMENDED,
    ];

    protected $table = 'addon_dependencies';

    protected $fillable = [
        'addon_product_id',
        'required_addon_product_id',
        'dependency_type',
        'notes',
    ];

    protected $casts = [
        'addon_product_id' => 'integer',
        'required_addon_product_id' => 'integer',
    ];

    public function addonProduct(): BelongsTo
    {
        return $this->belongsTo(AddonProduct::class, 'addon_product_id');
    }

    public function requiredAddon(): BelongsTo
    {
        return $this->belongsTo(AddonProduct::class, 'required_addon_product_id');
    }
}
