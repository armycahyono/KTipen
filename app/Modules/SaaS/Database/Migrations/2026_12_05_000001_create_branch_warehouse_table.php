<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('branch_warehouse', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->unsignedBigInteger('branch_id');
            $table->unsignedBigInteger('warehouse_id');
            $table->boolean('is_default')->default(false);
            $table->enum('status', ['active', 'inactive'])->default('active');
            $table->timestamps();

            $table->foreign(['tenant_id', 'branch_id'], 'fk_bw_tenant_branch')
                ->references(['tenant_id', 'id'])
                ->on('branches')
                ->cascadeOnDelete();

            $table->foreign(['tenant_id', 'warehouse_id'], 'fk_bw_tenant_warehouse')
                ->references(['tenant_id', 'id'])
                ->on('warehouses')
                ->cascadeOnDelete();

            $table->unique(['tenant_id', 'branch_id', 'warehouse_id'], 'uq_bw_tenant_branch_wh');
            $table->index(['tenant_id', 'branch_id', 'is_default', 'status'], 'idx_bw_default_lookup');
            $table->index(['tenant_id', 'warehouse_id', 'status'], 'idx_bw_wh_status');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('branch_warehouse');
    }
};
