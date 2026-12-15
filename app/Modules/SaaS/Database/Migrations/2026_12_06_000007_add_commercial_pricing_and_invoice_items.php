<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('addon_products')) {
            Schema::table('addon_products', function (Blueprint $table) {
                if (!Schema::hasColumn('addon_products', 'price_monthly')) {
                    $table->decimal('price_monthly', 14, 4)->default(0)->after('unit');
                }
                if (!Schema::hasColumn('addon_products', 'price_yearly')) {
                    $table->decimal('price_yearly', 14, 4)->default(0)->after('price_monthly');
                }
                if (!Schema::hasColumn('addon_products', 'is_sellable')) {
                    $table->boolean('is_sellable')->default(true)->after('is_active');
                }
            });

            // One-time backfill of initial commercial catalog prices (never overwritten by seeders)
            $initialPricing = [
                'ADD-RESTO' => ['monthly' => 75000, 'yearly' => 750000, 'sellable' => true],
                'ADD-BRANCH' => ['monthly' => 100000, 'yearly' => 1000000, 'sellable' => true],
                'ADD-WH' => ['monthly' => 75000, 'yearly' => 750000, 'sellable' => true],
                'ADD-CRM' => ['monthly' => 75000, 'yearly' => 750000, 'sellable' => true],
                'ADD-ACC' => ['monthly' => 100000, 'yearly' => 1000000, 'sellable' => true],
                'ADD-ECOM' => ['monthly' => 100000, 'yearly' => 1000000, 'sellable' => true],
                'ADD-MKT' => ['monthly' => 125000, 'yearly' => 1250000, 'sellable' => true],
                'ADD-REPORT' => ['monthly' => 75000, 'yearly' => 750000, 'sellable' => true],
                'ADD-AUTO' => ['monthly' => 0, 'yearly' => 0, 'sellable' => false],
                'ADD-API' => ['monthly' => 0, 'yearly' => 0, 'sellable' => false],
                'CAP-BRANCH' => ['monthly' => 50000, 'yearly' => 500000, 'sellable' => true],
                'CAP-WH' => ['monthly' => 35000, 'yearly' => 350000, 'sellable' => true],
                'CAP-CASHIER' => ['monthly' => 25000, 'yearly' => 250000, 'sellable' => true],
                'CAP-PRODUCT' => ['monthly' => 15000, 'yearly' => 150000, 'sellable' => true],
                'CAP-STAFF' => ['monthly' => 0, 'yearly' => 0, 'sellable' => false],
                'CAP-STORAGE' => ['monthly' => 0, 'yearly' => 0, 'sellable' => false],
                'CAP-API' => ['monthly' => 0, 'yearly' => 0, 'sellable' => false],
                'CAP-TRANSACTION' => ['monthly' => 0, 'yearly' => 0, 'sellable' => false],
            ];

            foreach ($initialPricing as $code => $cfg) {
                DB::table('addon_products')
                    ->where('addon_code', $code)
                    ->update([
                        'price_monthly' => $cfg['monthly'],
                        'price_yearly' => $cfg['yearly'],
                        'is_sellable' => $cfg['sellable'],
                        'updated_at' => now(),
                    ]);
            }
        }

        if (Schema::hasTable('saas_invoices')) {
            Schema::table('saas_invoices', function (Blueprint $table) {
                $table->unsignedBigInteger('subscription_plan_id')->nullable()->change();

                if (!Schema::hasColumn('saas_invoices', 'purchase_type')) {
                    $table->string('purchase_type', 30)->default('subscription')->after('subscription_plan_id');
                }
                if (!Schema::hasColumn('saas_invoices', 'billing_cycle')) {
                    $table->string('billing_cycle', 20)->nullable()->after('duration_months');
                }
                if (!Schema::hasColumn('saas_invoices', 'subtotal_amount')) {
                    $table->decimal('subtotal_amount', 16, 2)->nullable()->after('billing_cycle');
                }
                if (!Schema::hasColumn('saas_invoices', 'discount_amount')) {
                    $table->decimal('discount_amount', 16, 2)->default(0)->after('subtotal_amount');
                }
                if (!Schema::hasColumn('saas_invoices', 'tax_amount')) {
                    $table->decimal('tax_amount', 16, 2)->default(0)->after('discount_amount');
                }
                if (!Schema::hasColumn('saas_invoices', 'cancelled_at')) {
                    $table->timestamp('cancelled_at')->nullable()->after('paid_at');
                }
            });
        }

        if (!Schema::hasTable('saas_invoice_items')) {
            Schema::create('saas_invoice_items', function (Blueprint $table) {
                $table->id();
                $table->foreignId('saas_invoice_id')
                    ->constrained('saas_invoices')
                    ->cascadeOnDelete();
                $table->string('item_type', 30)->index('idx_saas_invoice_items_type');
                $table->unsignedBigInteger('reference_id')->nullable();
                $table->string('product_code', 50);
                $table->string('product_name', 150);
                $table->string('billing_cycle', 20)->default('monthly');
                $table->unsignedInteger('duration_months')->default(1);
                $table->unsignedInteger('quantity')->default(1);
                $table->decimal('unit_price', 16, 2);
                $table->decimal('proration_factor', 8, 6)->default(1.000000);
                $table->decimal('discount_amount', 16, 2)->default(0);
                $table->decimal('tax_amount', 16, 2)->default(0);
                $table->decimal('subtotal', 16, 2);
                $table->decimal('total', 16, 2);
                $table->timestamp('period_start')->nullable();
                $table->timestamp('period_end')->nullable();
                $table->json('metadata')->nullable();
                $table->timestamps();

                $table->index(['saas_invoice_id', 'item_type'], 'idx_saas_invoice_items_inv_type');
            });
        }

        if (Schema::hasTable('tenant_addons') && !Schema::hasColumn('tenant_addons', 'saas_invoice_id')) {
            Schema::table('tenant_addons', function (Blueprint $table) {
                $table->unsignedBigInteger('saas_invoice_id')
                    ->nullable()
                    ->after('addon_product_id')
                    ->index('idx_tenant_addons_invoice');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('tenant_addons') && Schema::hasColumn('tenant_addons', 'saas_invoice_id')) {
            Schema::table('tenant_addons', function (Blueprint $table) {
                $table->dropIndex('idx_tenant_addons_invoice');
                $table->dropColumn('saas_invoice_id');
            });
        }

        Schema::dropIfExists('saas_invoice_items');

        if (Schema::hasTable('saas_invoices')) {
            Schema::table('saas_invoices', function (Blueprint $table) {
                $cols = array_values(array_filter([
                    'purchase_type',
                    'billing_cycle',
                    'subtotal_amount',
                    'discount_amount',
                    'tax_amount',
                    'cancelled_at',
                ], fn ($c) => Schema::hasColumn('saas_invoices', $c)));

                if (!empty($cols)) {
                    $table->dropColumn($cols);
                }
            });
        }

        if (Schema::hasTable('addon_products')) {
            Schema::table('addon_products', function (Blueprint $table) {
                $cols = array_values(array_filter([
                    'price_monthly',
                    'price_yearly',
                    'is_sellable',
                ], fn ($c) => Schema::hasColumn('addon_products', $c)));

                if (!empty($cols)) {
                    $table->dropColumn($cols);
                }
            });
        }
    }
};
