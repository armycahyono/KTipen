<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pos_terminal_sync_states', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('pos_terminal_id')->unique()->constrained('pos_terminals')->cascadeOnDelete();
            $table->string('catalog_version', 50)->nullable();
            $table->dateTime('last_catalog_sync_at')->nullable();
            $table->string('price_version', 50)->nullable();
            $table->dateTime('last_price_sync_at')->nullable();
            $table->string('customer_version', 50)->nullable();
            $table->dateTime('last_customer_sync_at')->nullable();
            $table->dateTime('last_transaction_sync_at')->nullable();
            $table->string('client_app_version', 50)->nullable();
            $table->timestamps();

            $table->index(['tenant_id', 'pos_terminal_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pos_terminal_sync_states');
    }
};