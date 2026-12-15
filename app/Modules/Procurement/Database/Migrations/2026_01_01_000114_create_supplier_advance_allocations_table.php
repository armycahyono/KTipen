<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('supplier_advance_allocations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('supplier_advance_id')->constrained('supplier_advances')->cascadeOnDelete();
            $table->foreignId('supplier_invoice_id')->constrained('supplier_invoices')->restrictOnDelete();
            $table->decimal('allocated_amount', 20, 4);
            $table->date('allocation_date');
            $table->string('notes', 255)->nullable();
            $table->timestamps();

            $table->index(['supplier_advance_id'], 'idx_saa_adv_id');
            $table->index(['supplier_invoice_id'], 'idx_saa_inv_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('supplier_advance_allocations');
    }
};