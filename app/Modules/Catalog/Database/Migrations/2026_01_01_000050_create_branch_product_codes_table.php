<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('branch_product_codes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('branch_id')->constrained('branches')->cascadeOnDelete();
            $table->foreignId('product_variant_id')->constrained('product_variants')->cascadeOnDelete();
            $table->string('local_code', 50);
            $table->timestamps();

            $table->unique(['tenant_id', 'branch_id', 'local_code'], 'uq_bpc_tenant_branch_code');
            $table->index(['tenant_id', 'product_variant_id'], 'idx_bpc_variant');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('branch_product_codes');
    }
};