<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    protected $connection = 'operational';

    public function up(): void
    {
        if (!Schema::connection('operational')->hasTable('customer_recipients')) {
            Schema::connection('operational')->create('customer_recipients', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('tenant_id')->index();
                $table->foreignId('customer_id')->constrained('customers')->cascadeOnDelete();
                $table->string('name', 150);
                $table->string('phone', 30)->nullable();
                $table->string('address', 500)->nullable();
                $table->string('notes', 500)->nullable();
                $table->boolean('is_default')->default(false);
                $table->timestamps();

                $table->index(['tenant_id', 'customer_id'], 'idx_customer_recipients_tenant_cust');
            });
        }

        if (!Schema::connection('operational')->hasTable('restaurant_tables')) {
            Schema::connection('operational')->create('restaurant_tables', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('tenant_id')->index();
                $table->foreignId('branch_id')->constrained('branches')->cascadeOnDelete();
                $table->string('table_number', 50);
                $table->string('section', 80)->default('Utama');
                $table->unsignedInteger('capacity')->default(4);
                $table->string('status', 20)->default('available');
                $table->unsignedBigInteger('current_sale_id')->nullable();
                $table->boolean('is_active')->default(true);
                $table->timestamps();

                $table->unique(['tenant_id', 'branch_id', 'table_number'], 'uq_restaurant_tables_branch_num');
                $table->index(['tenant_id', 'branch_id', 'status'], 'idx_restaurant_tables_status');
            });
        }

        Schema::connection('operational')->table('sales', function (Blueprint $table) {
            if (!Schema::connection('operational')->hasColumn('sales', 'recipient_id')) {
                $table->unsignedBigInteger('recipient_id')->nullable()->after('customer_id');
            }
            if (!Schema::connection('operational')->hasColumn('sales', 'recipient_name')) {
                $table->string('recipient_name', 150)->nullable()->after('recipient_id');
            }
            if (!Schema::connection('operational')->hasColumn('sales', 'recipient_phone')) {
                $table->string('recipient_phone', 30)->nullable()->after('recipient_name');
            }
            if (!Schema::connection('operational')->hasColumn('sales', 'recipient_notes')) {
                $table->string('recipient_notes', 500)->nullable()->after('recipient_phone');
            }
            if (!Schema::connection('operational')->hasColumn('sales', 'order_type')) {
                $table->string('order_type', 30)->default('pos')->after('recipient_notes');
            }
            if (!Schema::connection('operational')->hasColumn('sales', 'table_id')) {
                $table->unsignedBigInteger('table_id')->nullable()->after('order_type');
            }
            if (!Schema::connection('operational')->hasColumn('sales', 'table_number')) {
                $table->string('table_number', 50)->nullable()->after('table_id');
            }
        });
    }

    public function down(): void
    {
        Schema::connection('operational')->table('sales', function (Blueprint $table) {
            $cols = array_filter([
                'recipient_id',
                'recipient_name',
                'recipient_phone',
                'recipient_notes',
                'order_type',
                'table_id',
                'table_number',
            ], fn ($c) => Schema::connection('operational')->hasColumn('sales', $c));

            if (!empty($cols)) {
                $table->dropColumn($cols);
            }
        });

        Schema::connection('operational')->dropIfExists('restaurant_tables');
        Schema::connection('operational')->dropIfExists('customer_recipients');
    }
};
