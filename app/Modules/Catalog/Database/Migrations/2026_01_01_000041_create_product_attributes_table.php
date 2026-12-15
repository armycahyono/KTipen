<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('product_attributes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->string('attribute_name', 100);
            $table->timestamps();

            $table->unique(['tenant_id', 'attribute_name'], 'uq_attr_tenant_name');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('product_attributes');
    }
};