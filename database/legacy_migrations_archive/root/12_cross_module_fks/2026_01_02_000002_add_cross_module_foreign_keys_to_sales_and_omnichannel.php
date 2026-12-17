<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('price_list_assignments', function (Blueprint $table) {
            $table->foreign('customer_group_id', 'fk_pla_cust_group')
                ->references('id')
                ->on('customer_groups')
                ->cascadeOnDelete();

            $table->foreign('customer_id', 'fk_pla_cust_id')
                ->references('id')
                ->on('customers')
                ->cascadeOnDelete();

            $table->foreign('sales_channel_id', 'fk_pla_channel_id')
                ->references('id')
                ->on('sales_channels')
                ->cascadeOnDelete();
        });

        Schema::table('product_channel_listings', function (Blueprint $table) {
            $table->foreign('online_store_id', 'fk_pcl_store_id')
                ->references('id')
                ->on('online_stores')
                ->cascadeOnDelete();

            $table->foreign('sales_channel_account_id', 'fk_pcl_account_id')
                ->references('id')
                ->on('sales_channel_accounts')
                ->cascadeOnDelete();
        });

        Schema::table('sales', function (Blueprint $table) {
            $table->foreign('sales_order_id', 'fk_sales_order_id')
                ->references('id')
                ->on('sales_orders')
                ->restrictOnDelete();

            $table->unique(['tenant_id', 'sales_order_id'], 'uq_sales_order_source');
        });
    }

    public function down(): void
    {
        Schema::table('sales', function (Blueprint $table) {
            $table->dropForeign('fk_sales_order_id');
            $table->dropUnique('uq_sales_order_source');
        });

        Schema::table('product_channel_listings', function (Blueprint $table) {
            $table->dropForeign('fk_pcl_store_id');
            $table->dropForeign('fk_pcl_account_id');
        });

        Schema::table('price_list_assignments', function (Blueprint $table) {
            $table->dropForeign('fk_pla_cust_group');
            $table->dropForeign('fk_pla_cust_id');
            $table->dropForeign('fk_pla_channel_id');
        });
    }
};
