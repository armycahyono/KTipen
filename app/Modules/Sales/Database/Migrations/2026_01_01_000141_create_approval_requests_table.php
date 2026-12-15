<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('approval_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('branch_id')->nullable()->constrained('branches')->nullOnDelete();
            $table->string('request_number', 50);
            $table->string('source_type', 50); // sale, sale_item, discount, refund, purchase_order, expense
            $table->unsignedBigInteger('source_id')->nullable();
            $table->string('action_requested', 50); // void_sale, item_discount, manual_discount, price_override, refund, expense
            $table->decimal('threshold_amount', 20, 4)->default(0.0000);
            $table->string('reason', 255);
            $table->string('status', 50)->default('pending'); // pending, approved, rejected, cancelled
            $table->foreignId('requested_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('responded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('responded_at')->nullable();
            $table->timestamps();

            $table->unique(['tenant_id', 'request_number']);
            $table->index(['tenant_id', 'branch_id', 'status', 'created_at'], 'idx_ar_search');
            $table->index(['source_type', 'source_id'], 'idx_ar_source');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('approval_requests');
    }
};