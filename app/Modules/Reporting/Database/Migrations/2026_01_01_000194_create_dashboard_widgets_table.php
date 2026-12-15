<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('dashboard_widgets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('dashboard_definition_id')->constrained('dashboard_definitions')->cascadeOnDelete();
            $table->string('widget_code', 50);
            $table->string('title', 150);
            $table->string('widget_type', 50); // metric_card, bar_chart, line_chart, pie_chart, table
            $table->string('data_endpoint', 150);
            $table->integer('default_width')->default(4);
            $table->integer('default_height')->default(3);
            $table->integer('default_position_x')->default(0);
            $table->integer('default_position_y')->default(0);
            $table->json('config')->nullable();
            $table->timestamps();

            $table->index(['dashboard_definition_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('dashboard_widgets');
    }
};