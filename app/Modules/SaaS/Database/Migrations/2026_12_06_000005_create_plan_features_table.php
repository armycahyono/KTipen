<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('plan_features')) {
            Schema::create('plan_features', function (Blueprint $table) {
                $table->id();
                $table->foreignId('subscription_plan_id')
                    ->constrained('subscription_plans')
                    ->cascadeOnDelete();
                $table->foreignId('feature_id')
                    ->constrained('features')
                    ->restrictOnDelete();
                $table->boolean('is_enabled')->default(true);
                $table->timestamps();

                $table->unique(['subscription_plan_id', 'feature_id'], 'plan_features_plan_feature_unique');
                $table->index(['subscription_plan_id', 'is_enabled'], 'idx_plan_features_enabled');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('plan_features');
    }
};
