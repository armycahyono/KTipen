<?php

namespace App\Modules\SaaS\Domain\Models;

use Illuminate\Database\Eloquent\Model;

class SaasInvoiceItem extends Model
{
    public const TYPE_PLAN = 'plan';
    public const TYPE_FUNCTIONAL_ADDON = 'functional_addon';
    public const TYPE_CAPACITY_ADDON = 'capacity_addon';
    public const TYPE_LEGACY_CAPACITY = 'legacy_capacity';

    protected $table = 'saas_invoice_items';

    protected $fillable = [
        'saas_invoice_id',
        'item_type',
        'reference_id',
        'product_code',
        'product_name',
        'billing_cycle',
        'duration_months',
        'quantity',
        'unit_price',
        'proration_factor',
        'discount_amount',
        'tax_amount',
        'subtotal',
        'total',
        'period_start',
        'period_end',
        'metadata',
    ];

    protected $casts = [
        'duration_months' => 'integer',
        'quantity' => 'integer',
        'unit_price' => 'decimal:2',
        'proration_factor' => 'decimal:6',
        'discount_amount' => 'decimal:2',
        'tax_amount' => 'decimal:2',
        'subtotal' => 'decimal:2',
        'total' => 'decimal:2',
        'period_start' => 'datetime',
        'period_end' => 'datetime',
        'metadata' => 'array',
    ];
}
