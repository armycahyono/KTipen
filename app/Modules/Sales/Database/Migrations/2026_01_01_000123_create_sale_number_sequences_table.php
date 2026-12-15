<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sale_number_sequences', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('branch_id')->constrained('branches')->cascadeOnDelete();
            $table->foreignId('pos_terminal_id')->nullable()->constrained('pos_terminals')->nullOnDelete();
            $table->string('prefix', 20)->default('INV');
            $table->string('date_key', 20); // e.g. 20260101
            $table->unsignedBigInteger('current_sequence')->default(0);
            $table->timestamps();

            $table->unique(['branch_id', 'pos_terminal_id', 'prefix', 'date_key'], 'uq_sns_b_t_p_d');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sale_number_sequences');
    }
};