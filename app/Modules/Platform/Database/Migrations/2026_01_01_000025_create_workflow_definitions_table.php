<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('workflow_definitions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->string('name', 150);
            $table->enum('document_type', [
                'sales_void',
                'sales_discount_override',
                'purchase_order',
                'goods_receipt_variance',
                'inventory_adjustment',
                'stock_transfer',
                'expense_voucher',
                'customer_credit_override',
                'customer_merge'
            ]);
            $table->string('description', 255)->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['tenant_id', 'document_type'], 'uq_wf_def_tenant_doc');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('workflow_definitions');
    }
};