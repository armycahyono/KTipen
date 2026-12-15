<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    protected $connection = 'operational';

    public function up(): void
    {
        $schema = Schema::connection('operational');

        if ($schema->hasTable('purchase_orders')) {
            $schema->table('purchase_orders', function (Blueprint $table) use ($schema) {
                if (!$schema->hasColumn('purchase_orders', 'subtotal')) {
                    $table->decimal('subtotal', 15, 4)->default(0)->after('expected_date');
                }
                if (!$schema->hasColumn('purchase_orders', 'discount_amount')) {
                    $table->decimal('discount_amount', 15, 4)->default(0)->after('subtotal');
                }
                if (!$schema->hasColumn('purchase_orders', 'paid_amount')) {
                    $table->decimal('paid_amount', 15, 4)->default(0)->after('total_amount');
                }
                if (!$schema->hasColumn('purchase_orders', 'payment_status')) {
                    $table->string('payment_status', 24)->default('unpaid')->after('paid_amount');
                }
                if (!$schema->hasColumn('purchase_orders', 'received_at')) {
                    $table->timestamp('received_at')->nullable()->after('approved_by');
                }
                if (!$schema->hasColumn('purchase_orders', 'received_by')) {
                    $table->foreignId('received_by')->nullable()->after('received_at')->constrained('users')->nullOnDelete();
                }
                if (!$schema->hasColumn('purchase_orders', 'cancelled_at')) {
                    $table->timestamp('cancelled_at')->nullable()->after('received_by');
                }
                $table->index(['tenant_id', 'supplier_id', 'po_date'], 'po_tenant_supp_date_idx');
            });
        }

        if ($schema->hasTable('purchase_order_items')) {
            $schema->table('purchase_order_items', function (Blueprint $table) use ($schema) {
                if (!$schema->hasColumn('purchase_order_items', 'product_id')) {
                    $table->unsignedBigInteger('product_id')->nullable()->after('purchase_order_id')->index();
                }
                if (!$schema->hasColumn('purchase_order_items', 'product_name_snapshot')) {
                    $table->string('product_name_snapshot', 180)->nullable()->after('product_variant_id');
                }
                if (!$schema->hasColumn('purchase_order_items', 'sku_snapshot')) {
                    $table->string('sku_snapshot', 80)->nullable()->after('product_name_snapshot');
                }
                if (!$schema->hasColumn('purchase_order_items', 'variant_name_snapshot')) {
                    $table->string('variant_name_snapshot', 180)->nullable()->after('sku_snapshot');
                }
                if (!$schema->hasColumn('purchase_order_items', 'unit_id')) {
                    $table->unsignedBigInteger('unit_id')->nullable()->after('variant_name_snapshot');
                }
                if (!$schema->hasColumn('purchase_order_items', 'unit_symbol_snapshot')) {
                    $table->string('unit_symbol_snapshot', 24)->nullable()->after('unit_id');
                }
                if (!$schema->hasColumn('purchase_order_items', 'conversion_factor_snapshot')) {
                    $table->decimal('conversion_factor_snapshot', 15, 6)->default(1)->after('unit_symbol_snapshot');
                }
                if (!$schema->hasColumn('purchase_order_items', 'base_quantity')) {
                    $table->decimal('base_quantity', 15, 4)->default(0)->after('ordered_qty');
                }
                if (!$schema->hasColumn('purchase_order_items', 'discount_amount')) {
                    $table->decimal('discount_amount', 15, 4)->default(0)->after('unit_cost');
                }
            });
        }

        if (!$schema->hasTable('purchase_returns')) {
            $schema->create('purchase_returns', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('tenant_id')->index();
                $table->foreignId('branch_id')->constrained('branches')->restrictOnDelete();
                $table->foreignId('warehouse_id')->constrained('warehouses')->restrictOnDelete();
                $table->foreignId('purchase_order_id')->constrained('purchase_orders')->restrictOnDelete();
                $table->foreignId('supplier_id')->constrained('suppliers')->restrictOnDelete();
                $table->string('return_number', 64);
                $table->date('return_date');
                $table->string('reason', 255);
                $table->decimal('total_amount', 15, 4)->default(0);
                $table->string('status', 24)->default('completed');
                $table->text('notes')->nullable();
                $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();

                $table->unique(['tenant_id', 'return_number'], 'pr_tenant_num_uq');
                $table->index(['tenant_id', 'purchase_order_id'], 'pr_tenant_po_idx');
            });
        }

        if (!$schema->hasTable('purchase_return_items')) {
            $schema->create('purchase_return_items', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('tenant_id')->index();
                $table->foreignId('purchase_return_id')->constrained('purchase_returns')->cascadeOnDelete();
                $table->foreignId('purchase_order_item_id')->constrained('purchase_order_items')->restrictOnDelete();
                $table->unsignedBigInteger('product_id')->nullable();
                $table->foreignId('product_variant_id')->constrained('product_variants')->restrictOnDelete();
                $table->decimal('quantity', 15, 4);
                $table->decimal('base_quantity', 15, 4);
                $table->decimal('unit_cost', 15, 4);
                $table->decimal('subtotal', 15, 4);
                $table->string('notes', 255)->nullable();
                $table->timestamps();

                $table->index(['tenant_id', 'purchase_order_item_id'], 'pri_tenant_po_item_idx');
            });
        }

        if (!$schema->hasTable('supplier_payments')) {
            $schema->create('supplier_payments', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('tenant_id')->index();
                $table->foreignId('branch_id')->constrained('branches')->restrictOnDelete();
                $table->foreignId('purchase_order_id')->constrained('purchase_orders')->restrictOnDelete();
                $table->foreignId('supplier_id')->constrained('suppliers')->restrictOnDelete();
                $table->foreignId('payment_method_id')->constrained('payment_methods')->restrictOnDelete();
                $table->string('payment_number', 64);
                $table->date('payment_date');
                $table->decimal('amount', 15, 4);
                $table->string('reference_number', 120)->nullable();
                $table->text('notes')->nullable();
                $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();

                $table->unique(['tenant_id', 'payment_number'], 'spay_tenant_num_uq');
                $table->index(['tenant_id', 'purchase_order_id'], 'spay_tenant_po_idx');
            });
        }

        if ($schema->hasTable('expenses')) {
            $schema->table('expenses', function (Blueprint $table) use ($schema) {
                if (!$schema->hasColumn('expenses', 'payment_method_id')) {
                    $table->foreignId('payment_method_id')->nullable()->after('amount')->constrained('payment_methods')->nullOnDelete();
                }
                if (!$schema->hasColumn('expenses', 'recipient')) {
                    $table->string('recipient', 150)->nullable()->after('payment_method_id');
                }
                if (!$schema->hasColumn('expenses', 'description')) {
                    $table->string('description', 255)->nullable()->after('recipient');
                }
                if (!$schema->hasColumn('expenses', 'status')) {
                    $table->string('status', 24)->default('recorded')->after('notes');
                }
                if (!$schema->hasColumn('expenses', 'cancelled_at')) {
                    $table->timestamp('cancelled_at')->nullable()->after('status');
                }
                if (!$schema->hasColumn('expenses', 'cancelled_by')) {
                    $table->foreignId('cancelled_by')->nullable()->after('cancelled_at')->constrained('users')->nullOnDelete();
                }
                if (!$schema->hasColumn('expenses', 'cancel_reason')) {
                    $table->string('cancel_reason', 255)->nullable()->after('cancelled_by');
                }
                $table->index(['tenant_id', 'status'], 'exp_tenant_status_idx');
            });
        }
    }

    public function down(): void
    {
        $schema = Schema::connection('operational');

        if ($schema->hasTable('expenses')) {
            $schema->table('expenses', function (Blueprint $table) use ($schema) {
                $table->dropIndex('exp_tenant_status_idx');
                if ($schema->hasColumn('expenses', 'cancel_reason')) {
                    $table->dropColumn('cancel_reason');
                }
                if ($schema->hasColumn('expenses', 'cancelled_by')) {
                    $table->dropForeign(['cancelled_by']);
                    $table->dropColumn('cancelled_by');
                }
                if ($schema->hasColumn('expenses', 'cancelled_at')) {
                    $table->dropColumn('cancelled_at');
                }
                if ($schema->hasColumn('expenses', 'status')) {
                    $table->dropColumn('status');
                }
                if ($schema->hasColumn('expenses', 'description')) {
                    $table->dropColumn('description');
                }
                if ($schema->hasColumn('expenses', 'recipient')) {
                    $table->dropColumn('recipient');
                }
                if ($schema->hasColumn('expenses', 'payment_method_id')) {
                    $table->dropForeign(['payment_method_id']);
                    $table->dropColumn('payment_method_id');
                }
            });
        }

        $schema->dropIfExists('supplier_payments');
        $schema->dropIfExists('purchase_return_items');
        $schema->dropIfExists('purchase_returns');

        if ($schema->hasTable('purchase_order_items')) {
            $schema->table('purchase_order_items', function (Blueprint $table) use ($schema) {
                foreach ([
                    'discount_amount',
                    'base_quantity',
                    'conversion_factor_snapshot',
                    'unit_symbol_snapshot',
                    'unit_id',
                    'variant_name_snapshot',
                    'sku_snapshot',
                    'product_name_snapshot',
                    'product_id',
                ] as $col) {
                    if ($schema->hasColumn('purchase_order_items', $col)) {
                        $table->dropColumn($col);
                    }
                }
            });
        }

        if ($schema->hasTable('purchase_orders')) {
            $schema->table('purchase_orders', function (Blueprint $table) use ($schema) {
                $table->dropIndex('po_tenant_supp_date_idx');
                if ($schema->hasColumn('purchase_orders', 'cancelled_at')) {
                    $table->dropColumn('cancelled_at');
                }
                if ($schema->hasColumn('purchase_orders', 'received_by')) {
                    $table->dropForeign(['received_by']);
                    $table->dropColumn('received_by');
                }
                if ($schema->hasColumn('purchase_orders', 'received_at')) {
                    $table->dropColumn('received_at');
                }
                foreach (['payment_status', 'paid_amount', 'discount_amount', 'subtotal'] as $col) {
                    if ($schema->hasColumn('purchase_orders', $col)) {
                        $table->dropColumn($col);
                    }
                }
            });
        }
    }
};
