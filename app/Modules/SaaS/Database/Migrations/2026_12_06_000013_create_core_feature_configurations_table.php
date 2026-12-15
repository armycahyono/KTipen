<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('core_feature_configurations')) {
            return;
        }

        Schema::create('core_feature_configurations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('feature_id')
                ->unique()
                ->constrained('features')
                ->cascadeOnDelete();
            $table->boolean('is_enabled')->default(false);
            $table->string('reason', 500)->nullable();
            $table->foreignId('created_by')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();
            $table->foreignId('updated_by')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();
            $table->timestamps();

            $table->index('is_enabled');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('core_feature_configurations');
    }
};
