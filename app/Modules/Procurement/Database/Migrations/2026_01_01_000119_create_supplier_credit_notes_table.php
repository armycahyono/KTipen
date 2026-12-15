<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('supplier_credit_notes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('supplier_id')->constrained('suppliers')->restrictOnDelete();
            $table->foreignId('purchase_return_id')->nullable()->constrained('purchase_returns')->nullOnDelete();
            $table->string('credit_note_number', 50);
            $table->date('credit_note_date');
            $table->decimal('amount', 20, 4);
            $table->decimal('remaining_amount', 20, 4);
            $table->string('reason', 255)->nullable();
            $table->string('status', 50)->default('active'); // active, partially_applied, fully_applied, cancelled
            $table->timestamps();

            $table->unique(['tenant_id', 'credit_note_number']);
            $table->index(['tenant_id', 'supplier_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('supplier_credit_notes');
    }
};