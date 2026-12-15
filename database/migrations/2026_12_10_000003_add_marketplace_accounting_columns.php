<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('sales_orders')) {
            Schema::table('sales_orders', function (Blueprint $table) {
                if (!Schema::hasColumn('sales_orders', 'marketplace_fee_amount')) {
                    $table->decimal('marketplace_fee_amount', 20, 4)->default(0)->after('shipping_cost');
                }
                if (!Schema::hasColumn('sales_orders', 'tax_withheld_amount')) {
                    $table->decimal('tax_withheld_amount', 20, 4)->default(0)->after('marketplace_fee_amount');
                }
                if (!Schema::hasColumn('sales_orders', 'tax_mode')) {
                    $table->string('tax_mode', 40)->default('store_tax')->after('tax_withheld_amount');
                }
                if (!Schema::hasColumn('sales_orders', 'net_payout_amount')) {
                    $table->decimal('net_payout_amount', 20, 4)->nullable()->after('tax_mode');
                }
            });
        }

        if (Schema::hasTable('sales')) {
            Schema::table('sales', function (Blueprint $table) {
                if (!Schema::hasColumn('sales', 'marketplace_fee_amount')) {
                    $table->decimal('marketplace_fee_amount', 20, 4)->default(0)->after('additional_charges_amount');
                }
                if (!Schema::hasColumn('sales', 'tax_withheld_amount')) {
                    $table->decimal('tax_withheld_amount', 20, 4)->default(0)->after('marketplace_fee_amount');
                }
                if (!Schema::hasColumn('sales', 'tax_mode')) {
                    $table->string('tax_mode', 40)->default('store_tax')->after('tax_withheld_amount');
                }
                if (!Schema::hasColumn('sales', 'net_payout_amount')) {
                    $table->decimal('net_payout_amount', 20, 4)->nullable()->after('tax_mode');
                }
            });
        }
    }

    public function down(): void
    {
        foreach (['sales', 'sales_orders'] as $tbl) {
            if (Schema::hasTable($tbl)) {
                Schema::table($tbl, function (Blueprint $table) use ($tbl) {
                    $cols = array_values(array_filter(
                        ['marketplace_fee_amount', 'tax_withheld_amount', 'tax_mode', 'net_payout_amount'],
                        fn ($col) => Schema::hasColumn($tbl, $col)
                    ));
                    if (!empty($cols)) {
                        $table->dropColumn($cols);
                    }
                });
            }
        }
    }
};
