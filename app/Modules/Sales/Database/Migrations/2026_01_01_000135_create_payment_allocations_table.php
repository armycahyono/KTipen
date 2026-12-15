<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payment_allocations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('payment_id')->constrained('payments')->restrictOnDelete();
            $table->string('allocatable_type', 50); // sale, receivable
            $table->unsignedBigInteger('allocatable_id');
            $table->decimal('amount', 20, 4);
            $table->timestamps();

            $table->index(['payment_id'], 'idx_pa_payment_id');
            $table->index(['allocatable_type', 'allocatable_id'], 'idx_pa_allocatable');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payment_allocations');
    }
};