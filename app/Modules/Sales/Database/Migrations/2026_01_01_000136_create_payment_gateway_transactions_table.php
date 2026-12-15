<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payment_gateway_transactions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('payment_id')->nullable()->constrained('payments')->cascadeOnDelete();
            $table->string('gateway_provider', 50); // midtrans, xendit, doku, duitku
            $table->string('transaction_id', 100);
            $table->string('order_id', 100);
            $table->decimal('gross_amount', 20, 4);
            $table->string('payment_type', 50);
            $table->string('transaction_status', 50);
            $table->json('raw_payload')->nullable();
            $table->string('signature_key', 255)->nullable();
            $table->timestamps();

            $table->unique(['gateway_provider', 'transaction_id'], 'uq_pgt_provider_trx');
            $table->index(['tenant_id', 'payment_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payment_gateway_transactions');
    }
};