<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('inventory_settings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->unique()->constrained('tenants')->cascadeOnDelete();
            $table->boolean('allow_negative_stock')->default(false);
            $table->string('valuation_method', 50)->default('moving_average'); // moving_average, fifo
            $table->boolean('enable_lot_tracking')->default(false);
            $table->boolean('enable_serial_tracking')->default(false);
            $table->boolean('auto_generate_transfers')->default(false);
            $table->integer('default_reservation_ttl_minutes')->default(30);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('inventory_settings');
    }
};