<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('supplier_credit_note_redemptions')) {
            Schema::create('supplier_credit_note_redemptions', function (Blueprint $table) {
                $table->id();
                $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
                $table->foreignId('supplier_credit_note_id')->constrained('supplier_credit_notes')->cascadeOnDelete();
                $table->foreignId('payable_id')->constrained('payables')->cascadeOnDelete();
                $table->foreignId('supplier_invoice_id')->nullable()->constrained('supplier_invoices')->nullOnDelete();
                $table->foreignId('payable_adjustment_id')->nullable()->constrained('payable_adjustments')->nullOnDelete();
                $table->string('idempotency_key', 100)->nullable();
                $table->decimal('amount', 20, 4);
                $table->foreignId('redeemed_by_user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->string('notes', 255)->nullable();
                $table->timestamps();

                $table->index(['tenant_id', 'supplier_credit_note_id'], 'idx_scnr_tenant_cn');
                $table->index(['tenant_id', 'payable_id'], 'idx_scnr_tenant_payable');
                $table->unique(['tenant_id', 'idempotency_key'], 'uq_scnr_tenant_idempotency');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('supplier_credit_note_redemptions');
    }
};
