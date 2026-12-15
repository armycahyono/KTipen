<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('customers') && !Schema::hasColumn('customers', 'store_credit_balance')) {
            Schema::table('customers', function (Blueprint $table) {
                $table->decimal('store_credit_balance', 20, 4)->default(0);
            });
        }

        if (Schema::hasTable('sales') && !Schema::hasColumn('sales', 'store_credit_amount')) {
            Schema::table('sales', function (Blueprint $table) {
                $table->decimal('store_credit_amount', 20, 4)->default(0)->after('paid_amount');
            });
        }

        if (!Schema::hasTable('customer_store_credit_ledgers')) {
            Schema::create('customer_store_credit_ledgers', function (Blueprint $table) {
                $table->id();
                $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
                $table->foreignId('customer_id')->constrained('customers')->cascadeOnDelete();
                $table->string('transaction_type', 40); // credit_from_return, redemption, adjustment
                $table->decimal('amount', 20, 4);
                $table->decimal('balance_before', 20, 4);
                $table->decimal('balance_after', 20, 4);
                $table->string('reference_type', 60)->nullable();
                $table->unsignedBigInteger('reference_id')->nullable();
                $table->string('idempotency_key', 100)->nullable();
                $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $table->string('notes', 255)->nullable();
                $table->timestamps();

                $table->index(['tenant_id', 'customer_id', 'created_at'], 'idx_cscl_tenant_cust');
                $table->unique(['tenant_id', 'idempotency_key'], 'uq_cscl_tenant_idempotency');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('customer_store_credit_ledgers');

        if (Schema::hasTable('sales') && Schema::hasColumn('sales', 'store_credit_amount')) {
            Schema::table('sales', function (Blueprint $table) {
                $table->dropColumn('store_credit_amount');
            });
        }

        if (Schema::hasTable('customers') && Schema::hasColumn('customers', 'store_credit_balance')) {
            Schema::table('customers', function (Blueprint $table) {
                $table->dropColumn('store_credit_balance');
            });
        }
    }
};
