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

        if ($schema->hasTable('sales')) {
            $schema->table('sales', function (Blueprint $table) use ($schema) {
                if (!$schema->hasColumn('sales', 'idempotency_fingerprint')) {
                    $table->string('idempotency_fingerprint', 64)->nullable()->after('idempotency_key');
                }
                if (!$schema->hasColumn('sales', 'voided_at')) {
                    $table->timestamp('voided_at')->nullable()->after('receipt_snapshot');
                }
                if (!$schema->hasColumn('sales', 'voided_by')) {
                    $table->foreignId('voided_by')->nullable()->after('voided_at')->constrained('users')->nullOnDelete();
                }
                if (!$schema->hasColumn('sales', 'void_reason')) {
                    $table->string('void_reason', 255)->nullable()->after('voided_by');
                }
            });
        }

        if ($schema->hasTable('sale_items')) {
            $schema->table('sale_items', function (Blueprint $table) use ($schema) {
                if (!$schema->hasColumn('sale_items', 'product_id')) {
                    $table->unsignedBigInteger('product_id')->nullable()->after('sale_id')->index();
                }
                if (!$schema->hasColumn('sale_items', 'variant_name_snapshot')) {
                    $table->string('variant_name_snapshot', 180)->nullable()->after('sku_snapshot');
                }
                if (!$schema->hasColumn('sale_items', 'unit_id')) {
                    $table->unsignedBigInteger('unit_id')->nullable()->after('variant_name_snapshot');
                }
                if (!$schema->hasColumn('sale_items', 'unit_symbol_snapshot')) {
                    $table->string('unit_symbol_snapshot', 24)->nullable()->after('unit_id');
                }
                if (!$schema->hasColumn('sale_items', 'conversion_factor_snapshot')) {
                    $table->decimal('conversion_factor_snapshot', 15, 6)->default(1)->after('unit_symbol_snapshot');
                }
                if (!$schema->hasColumn('sale_items', 'base_quantity')) {
                    $table->decimal('base_quantity', 15, 4)->default(0)->after('quantity');
                }
                if (!$schema->hasColumn('sale_items', 'total_cost_snapshot')) {
                    $table->decimal('total_cost_snapshot', 18, 4)->default(0)->after('unit_cost_snapshot');
                }
            });
        }

        if ($schema->hasTable('held_transactions')) {
            $schema->table('held_transactions', function (Blueprint $table) use ($schema) {
                if (!$schema->hasColumn('held_transactions', 'warehouse_id')) {
                    $table->unsignedBigInteger('warehouse_id')->nullable()->after('branch_id');
                }
                if (!$schema->hasColumn('held_transactions', 'label')) {
                    $table->string('label', 120)->nullable()->after('hold_code');
                }
            });
        }

        if (!$schema->hasTable('sales_returns')) {
            $schema->create('sales_returns', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('tenant_id')->index();
                $table->foreignId('branch_id')->constrained('branches')->restrictOnDelete();
                $table->foreignId('warehouse_id')->constrained('warehouses')->restrictOnDelete();
                $table->foreignId('sale_id')->constrained('sales')->restrictOnDelete();
                $table->string('return_number', 64);
                $table->timestamp('return_date')->useCurrent();
                $table->string('reason', 255);
                $table->decimal('refund_amount', 15, 4)->default(0);
                $table->foreignId('refund_method_id')->nullable()->constrained('payment_methods')->nullOnDelete();
                $table->string('status', 24)->default('completed');
                $table->text('notes')->nullable();
                $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();

                $table->unique(['tenant_id', 'return_number'], 'sr_tenant_num_uq');
                $table->index(['tenant_id', 'sale_id'], 'sr_tenant_sale_idx');
            });
        }

        if (!$schema->hasTable('sales_return_items')) {
            $schema->create('sales_return_items', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('tenant_id')->index();
                $table->foreignId('sales_return_id')->constrained('sales_returns')->cascadeOnDelete();
                $table->foreignId('sale_item_id')->constrained('sale_items')->restrictOnDelete();
                $table->unsignedBigInteger('product_id')->nullable();
                $table->foreignId('product_variant_id')->constrained('product_variants')->restrictOnDelete();
                $table->decimal('quantity', 15, 4);
                $table->decimal('base_quantity', 15, 4);
                $table->decimal('unit_price', 15, 4);
                $table->decimal('unit_cost_snapshot', 15, 4)->default(0);
                $table->decimal('refund_subtotal', 15, 4)->default(0);
                $table->boolean('restock')->default(true);
                $table->string('condition_note', 120)->nullable();
                $table->timestamps();

                $table->index(['tenant_id', 'sale_item_id'], 'sri_tenant_sale_item_idx');
            });
        }
    }

    public function down(): void
    {
        $schema = Schema::connection('operational');

        $schema->dropIfExists('sales_return_items');
        $schema->dropIfExists('sales_returns');

        if ($schema->hasTable('held_transactions')) {
            $schema->table('held_transactions', function (Blueprint $table) use ($schema) {
                foreach (['label', 'warehouse_id'] as $col) {
                    if ($schema->hasColumn('held_transactions', $col)) {
                        $table->dropColumn($col);
                    }
                }
            });
        }

        if ($schema->hasTable('sale_items')) {
            $schema->table('sale_items', function (Blueprint $table) use ($schema) {
                foreach ([
                    'total_cost_snapshot',
                    'base_quantity',
                    'conversion_factor_snapshot',
                    'unit_symbol_snapshot',
                    'unit_id',
                    'variant_name_snapshot',
                    'product_id',
                ] as $col) {
                    if ($schema->hasColumn('sale_items', $col)) {
                        $table->dropColumn($col);
                    }
                }
            });
        }

        if ($schema->hasTable('sales')) {
            $schema->table('sales', function (Blueprint $table) use ($schema) {
                if ($schema->hasColumn('sales', 'void_reason')) {
                    $table->dropColumn('void_reason');
                }
                if ($schema->hasColumn('sales', 'voided_by')) {
                    $table->dropForeign(['voided_by']);
                    $table->dropColumn('voided_by');
                }
                if ($schema->hasColumn('sales', 'voided_at')) {
                    $table->dropColumn('voided_at');
                }
                if ($schema->hasColumn('sales', 'idempotency_fingerprint')) {
                    $table->dropColumn('idempotency_fingerprint');
                }
            });
        }
    }
};
