<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('supplier_category_assignments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('supplier_id')->constrained('suppliers')->cascadeOnDelete();
            $table->foreignId('supplier_category_id')->constrained('supplier_categories')->restrictOnDelete();
            $table->timestamps();

            $table->unique(['supplier_id', 'supplier_category_id'], 'uq_sca_sup_cat');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('supplier_category_assignments');
    }
};