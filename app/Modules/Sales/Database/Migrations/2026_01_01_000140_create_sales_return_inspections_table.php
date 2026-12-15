<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sales_return_inspections', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('sales_return_item_id')->constrained('sales_return_items')->cascadeOnDelete();
            $table->string('condition_status', 50)->default('sellable'); // sellable, quarantine, damaged, disposed
            $table->string('action_taken', 50)->default('restock'); // restock, write_off, repair
            $table->text('notes')->nullable();
            $table->foreignId('inspected_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['sales_return_item_id'], 'uq_sri_item_inspect');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sales_return_inspections');
    }
};