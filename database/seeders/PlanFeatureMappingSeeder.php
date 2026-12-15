<?php

namespace Database\Seeders;

use App\Modules\SaaS\Domain\Models\Feature;
use App\Modules\SaaS\Domain\Models\PlanEntitlement;
use App\Modules\SaaS\Domain\Models\PlanFeature;
use App\Modules\SaaS\Domain\Models\SubscriptionPlan;
use Illuminate\Database\Seeder;

class PlanFeatureMappingSeeder extends Seeder
{
    public function run(): void
    {
        $this->call(FeatureCatalogSeeder::class);

        $coreKeys = [
            'pos.cashier_checkout',
            'pos.shift_management',
            'pos.sales_history',
            'catalog.products',
            'catalog.variants_barcode',
            'inventory.stock_balance',
            'inventory.stock_adjustment',
            'inventory.moving_average_cost',
            'crm.customers',
            'accounting.cash_accounts',
            'procurement.quick_purchase',
            'tax.basic_tax',
            'reporting.sales_summary',
        ];

        $starterKeys = array_merge($coreKeys, [
            'pos.offline_sync',
            'tax.cash_rounding',
        ]);

        $professionalKeys = array_merge($starterKeys, [
            'pos.sales_return',
            'pos.discount_approval',
            'catalog.multi_unit',
            'catalog.tiered_pricing',
            'procurement.suppliers',
            'procurement.purchase_order',
            'procurement.goods_receipt',
            'accounting.expenses',
            'accounting.receivables_payables',
            'reporting.inventory_reports',
            'reporting.csv_export',
        ]);

        $businessKeys = array_merge($professionalKeys, [
            'catalog.branch_pricing',
            'inventory.multi_warehouse',
            'inventory.stock_transfer',
            'inventory.stock_opname',
            'inventory.reorder_point',
            'crm.loyalty',
            'crm.credit_limit',
            'crm.reseller_management',
            'crm.customer_merge',
            'procurement.supplier_invoice',
            'omnichannel.online_store',
            'omnichannel.order_queue',
            'tax.multi_tax_rules',
            'reporting.executive_bi',
            'reporting.scheduled_summary',
        ]);

        $enterpriseKeys = array_merge($businessKeys, [
            'pos.fnb_tables',
            'pos.whatsapp_receipt',
            'accounting.general_ledger',
            'accounting.profit_loss',
            'accounting.balance_sheet',
            'accounting.bank_reconciliation',
            'omnichannel.marketplace_sync',
        ]);

        // TRIAL: seluruh fitur aktif yang sudah diimplementasikan (kecuali future & partial seperti omnichannel.marketplace_sync)
        $trialKeys = array_values(array_diff($enterpriseKeys, [
            'omnichannel.marketplace_sync',
        ]));

        $plansSpec = [
            [
                'code' => 'TRIAL',
                'name' => 'Uji Coba Gratis 30 Hari',
                'description' => 'Paket uji coba gratis 30 hari dengan seluruh fitur siap pakai.',
                'price_monthly' => 0,
                'price_yearly' => 0,
                'features' => $trialKeys,
                'quotas' => [
                    'max_branches' => '1',
                    'max_cashiers' => '2',
                    'max_products' => '100',
                    'grace_period_days' => '5',
                    'trial_days' => '30',
                ],
            ],
            [
                'code' => 'STARTER',
                'name' => 'Paket Starter',
                'description' => 'Paket dasar untuk kasir POS, stok inti, dan ringkasan penjualan.',
                'price_monthly' => 40000,
                'price_yearly' => 400000,
                'features' => $starterKeys,
                'quotas' => [
                    'max_branches' => '1',
                    'max_warehouses' => '1',
                    'max_cashiers' => '2',
                    'max_products' => '200',
                    'grace_period_days' => '5',
                ],
            ],
            [
                'code' => 'BUSINESS',
                'name' => 'Paket Business',
                'description' => 'Paket multi-cabang, multi-gudang, CRM lanjutan, online store, dan BI.',
                'price_monthly' => 119000,
                'price_yearly' => 1190000,
                'features' => $businessKeys,
                'quotas' => [
                    'max_branches' => '3',
                    'max_warehouses' => '3',
                    'max_cashiers' => '5',
                    'max_products' => '1000',
                    'grace_period_days' => '7',
                ],
            ],
            [
                'code' => 'ENTERPRISE',
                'name' => 'Paket Enterprise',
                'description' => 'Paket lengkap dengan akuntansi SAK EMKM, omnichannel marketplace, dan kapasitas besar.',
                'price_monthly' => 299000,
                'price_yearly' => 2990000,
                'features' => $enterpriseKeys,
                'quotas' => [
                    'max_branches' => '10',
                    'max_warehouses' => '10',
                    'max_cashiers' => '25',
                    'max_products' => '10000',
                    'grace_period_days' => '14',
                ],
            ],
        ];

        $activeFeaturesByKey = Feature::query()
            ->where('is_active', true)
            ->where('feature_type', '!=', Feature::TYPE_FUTURE)
            ->get()
            ->keyBy('feature_key');

        foreach ($plansSpec as $spec) {
            $plan = SubscriptionPlan::firstOrCreate(
                ['code' => $spec['code']],
                [
                    'name' => $spec['name'],
                    'description' => $spec['description'],
                    'price_monthly' => $spec['price_monthly'],
                    'price_yearly' => $spec['price_yearly'],
                    'is_active' => true,
                ]
            );

            foreach ($spec['features'] as $featureKey) {
                $feature = $activeFeaturesByKey->get($featureKey);
                if (!$feature) {
                    continue;
                }

                PlanFeature::firstOrCreate(
                    [
                        'subscription_plan_id' => $plan->id,
                        'feature_id' => $feature->id,
                    ],
                    [
                        'is_enabled' => true,
                    ]
                );
            }

            foreach ($spec['quotas'] as $entKey => $entValue) {
                PlanEntitlement::firstOrCreate(
                    [
                        'subscription_plan_id' => $plan->id,
                        'entitlement_key' => $entKey,
                    ],
                    [
                        'entitlement_value' => $entValue,
                    ]
                );
            }
        }
    }
}
