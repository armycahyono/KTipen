<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('user_warehouse_access', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->unsignedBigInteger('warehouse_id');
            $table->timestamps();

            $table->foreign(['tenant_id', 'warehouse_id'], 'fk_uwa_tenant_warehouse')
                ->references(['tenant_id', 'id'])
                ->on('warehouses')
                ->cascadeOnDelete();

            $table->unique(['tenant_id', 'user_id', 'warehouse_id'], 'uq_uwa_tenant_user_wh');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('user_warehouse_access');
    }
};
