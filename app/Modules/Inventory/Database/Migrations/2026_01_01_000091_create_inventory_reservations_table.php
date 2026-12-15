<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('inventory_reservations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('warehouse_id')->constrained('warehouses')->restrictOnDelete();
            $table->foreignId('product_variant_id')->constrained('product_variants')->restrictOnDelete();
            $table->foreignId('warehouse_location_id')->nullable()->constrained('warehouse_locations')->nullOnDelete();
            $table->string('reservation_type', 50)->default('omnichannel'); // omnichannel, pos_held, b2b_order
            $table->unsignedBigInteger('reference_id')->nullable();
            $table->decimal('reserved_qty', 20, 6);
            $table->string('status', 50)->default('active'); // active, fulfilled, expired, cancelled
            $table->dateTime('expires_at');
            $table->timestamps();

            $table->index(['tenant_id', 'warehouse_id', 'product_variant_id', 'status'], 'idx_inv_res_search');
            $table->index(['expires_at', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('inventory_reservations');
    }
};