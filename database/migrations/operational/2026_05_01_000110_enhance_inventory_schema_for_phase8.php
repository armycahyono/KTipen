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

        if ($schema->hasTable('inventory_transactions')) {
            $schema->table('inventory_transactions', function (Blueprint $table) use ($schema) {
                if (!$schema->hasColumn('inventory_transactions', 'branch_id')) {
                    $table->unsignedBigInteger('branch_id')->nullable()->after('tenant_id')->index();
                }
                if (!$schema->hasColumn('inventory_transactions', 'reversed_transaction_id')) {
                    $table->unsignedBigInteger('reversed_transaction_id')->nullable()->after('reference_id');
                    $table->unique(['tenant_id', 'reversed_transaction_id'], 'itx_tenant_reversed_uq');
                }
            });
        }

        if ($schema->hasTable('inventory_transaction_items')) {
            $schema->table('inventory_transaction_items', function (Blueprint $table) use ($schema) {
                if (!$schema->hasColumn('inventory_transaction_items', 'product_id')) {
                    $table->unsignedBigInteger('product_id')->nullable()->after('inventory_transaction_id')->index();
                }
                if (!$schema->hasColumn('inventory_transaction_items', 'quantity_in')) {
                    $table->decimal('quantity_in', 15, 4)->default(0)->after('product_variant_id');
                }
                if (!$schema->hasColumn('inventory_transaction_items', 'quantity_out')) {
                    $table->decimal('quantity_out', 15, 4)->default(0)->after('quantity_in');
                }
            });
        }

        if ($schema->hasTable('stock_transfers')) {
            $schema->table('stock_transfers', function (Blueprint $table) use ($schema) {
                if (!$schema->hasColumn('stock_transfers', 'posted_at')) {
                    $table->timestamp('posted_at')->nullable()->after('received_by');
                }
                if (!$schema->hasColumn('stock_transfers', 'posted_by')) {
                    $table->foreignId('posted_by')->nullable()->after('posted_at')->constrained('users')->nullOnDelete();
                }
                if (!$schema->hasColumn('stock_transfers', 'cancelled_at')) {
                    $table->timestamp('cancelled_at')->nullable()->after('posted_by');
                }
            });
        }

        if (!$schema->hasTable('stock_adjustments')) {
            $schema->create('stock_adjustments', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('tenant_id')->index();
                $table->unsignedBigInteger('branch_id')->nullable()->index();
                $table->foreignId('warehouse_id')->constrained('warehouses')->restrictOnDelete();
                $table->string('adjustment_number', 64);
                $table->date('adjustment_date');
                $table->string('reason', 120);
                $table->string('status', 24)->default('draft'); // draft, posted, cancelled
                $table->text('notes')->nullable();
                $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $table->foreignId('posted_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('posted_at')->nullable();
                $table->timestamps();

                $table->unique(['tenant_id', 'adjustment_number'], 'sadj_tenant_num_uq');
                $table->index(['tenant_id', 'warehouse_id', 'status'], 'sadj_tenant_wh_status_idx');
            });
        }

        if (!$schema->hasTable('stock_adjustment_items')) {
            $schema->create('stock_adjustment_items', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('tenant_id')->index();
                $table->foreignId('stock_adjustment_id')->constrained('stock_adjustments')->cascadeOnDelete();
                $table->foreignId('product_id')->constrained('products')->restrictOnDelete();
                $table->foreignId('product_variant_id')->constrained('product_variants')->restrictOnDelete();
                $table->string('direction', 12); // in, out
                $table->decimal('quantity', 15, 4);
                $table->decimal('unit_cost', 15, 4)->default(0);
                $table->decimal('total_cost', 18, 4)->default(0);
                $table->text('notes')->nullable();
                $table->timestamps();

                $table->index(['tenant_id', 'product_variant_id'], 'sadji_tenant_var_idx');
            });
        }

        if (!$schema->hasTable('stock_opnames')) {
            $schema->create('stock_opnames', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('tenant_id')->index();
                $table->unsignedBigInteger('branch_id')->nullable()->index();
                $table->foreignId('warehouse_id')->constrained('warehouses')->restrictOnDelete();
                $table->string('opname_number', 64);
                $table->date('opname_date');
                $table->string('status', 24)->default('draft'); // draft, posted, cancelled
                $table->text('notes')->nullable();
                $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $table->foreignId('posted_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('posted_at')->nullable();
                $table->timestamps();

                $table->unique(['tenant_id', 'opname_number'], 'sop_tenant_num_uq');
                $table->index(['tenant_id', 'warehouse_id', 'status'], 'sop_tenant_wh_status_idx');
            });
        }

        if (!$schema->hasTable('stock_opname_items')) {
            $schema->create('stock_opname_items', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('tenant_id')->index();
                $table->foreignId('stock_opname_id')->constrained('stock_opnames')->cascadeOnDelete();
                $table->foreignId('product_id')->constrained('products')->restrictOnDelete();
                $table->foreignId('product_variant_id')->constrained('product_variants')->restrictOnDelete();
                $table->decimal('system_qty', 15, 4)->default(0);
                $table->decimal('counted_qty', 15, 4)->default(0);
                $table->decimal('difference_qty', 15, 4)->default(0);
                $table->decimal('unit_cost', 15, 4)->default(0);
                $table->text('notes')->nullable();
                $table->timestamps();

                $table->unique(['stock_opname_id', 'product_variant_id'], 'sopi_opname_var_uq');
                $table->index(['tenant_id', 'product_variant_id'], 'sopi_tenant_var_idx');
            });
        }
    }

    public function down(): void
    {
        $schema = Schema::connection('operational');

        $schema->dropIfExists('stock_opname_items');
        $schema->dropIfExists('stock_opnames');
        $schema->dropIfExists('stock_adjustment_items');
        $schema->dropIfExists('stock_adjustments');

        if ($schema->hasTable('stock_transfers')) {
            $schema->table('stock_transfers', function (Blueprint $table) use ($schema) {
                if ($schema->hasColumn('stock_transfers', 'cancelled_at')) {
                    $table->dropColumn('cancelled_at');
                }
                if ($schema->hasColumn('stock_transfers', 'posted_by')) {
                    $table->dropForeign(['posted_by']);
                    $table->dropColumn('posted_by');
                }
                if ($schema->hasColumn('stock_transfers', 'posted_at')) {
                    $table->dropColumn('posted_at');
                }
            });
        }

        if ($schema->hasTable('inventory_transaction_items')) {
            $schema->table('inventory_transaction_items', function (Blueprint $table) use ($schema) {
                foreach (['quantity_out', 'quantity_in', 'product_id'] as $col) {
                    if ($schema->hasColumn('inventory_transaction_items', $col)) {
                        $table->dropColumn($col);
                    }
                }
            });
        }

        if ($schema->hasTable('inventory_transactions')) {
            $schema->table('inventory_transactions', function (Blueprint $table) use ($schema) {
                if ($schema->hasColumn('inventory_transactions', 'reversed_transaction_id')) {
                    $table->dropUnique('itx_tenant_reversed_uq');
                    $table->dropColumn('reversed_transaction_id');
                }
                if ($schema->hasColumn('inventory_transactions', 'branch_id')) {
                    $table->dropColumn('branch_id');
                }
            });
        }
    }
};
