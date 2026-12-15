<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('tenant_capacity_usage')) {
            return;
        }

        Schema::create('tenant_capacity_usage', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tenant_id')->index();
            $table->string('metric_key', 64);
            $table->string('period_key', 16)->default('lifetime');
            $table->unsignedBigInteger('used_value')->default(0);
            $table->timestamp('last_reconciled_at')->nullable();
            $table->timestamps();

            $table->unique(['tenant_id', 'metric_key', 'period_key'], 'uniq_tenant_capacity_metric_period');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tenant_capacity_usage');
    }
};
