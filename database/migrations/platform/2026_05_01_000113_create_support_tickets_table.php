<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    protected $connection = 'platform';

    public function up(): void
    {
        if (!Schema::connection('platform')->hasTable('support_tickets')) {
            Schema::connection('platform')->create('support_tickets', function (Blueprint $table) {
                $table->id();
                $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
                $table->unsignedBigInteger('created_by_user_id')->nullable();
                $table->string('creator_name', 150)->nullable();
                $table->string('ticket_code', 32)->unique();
                $table->string('subject', 150);
                $table->text('description');
                $table->enum('priority', ['low', 'normal', 'high'])->default('normal');
                $table->enum('status', ['open', 'in_progress', 'resolved', 'closed'])->default('open');
                $table->unsignedBigInteger('assigned_to_platform_user_id')->nullable();
                $table->string('assigned_to_name', 150)->nullable();
                $table->text('follow_up_note')->nullable();
                $table->timestamps();

                $table->index(['tenant_id', 'status']);
                $table->index(['tenant_id', 'created_at']);
            });
        }
    }

    public function down(): void
    {
        Schema::connection('platform')->dropIfExists('support_tickets');
    }
};
