<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payment_methods', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->string('code', 50);
            $table->string('name', 100);
            $table->string('type', 50)->default('cash'); // cash, card, ewallet, qr, bank_transfer, credit_tempo, voucher
            $table->boolean('is_cash')->default(false);
            $table->boolean('requires_approval')->default(false);
            $table->decimal('fee_percentage', 8, 4)->default(0.0000);
            $table->decimal('fee_fixed', 20, 4)->default(0.0000);
            $table->boolean('is_active')->default(true);
            $table->integer('sort_order')->default(0);
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['tenant_id', 'code']);
            $table->index(['tenant_id', 'is_active']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payment_methods');
    }
};