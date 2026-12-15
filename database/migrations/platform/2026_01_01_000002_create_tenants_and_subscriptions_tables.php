<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    protected $connection = 'platform';

    public function up(): void
    {
        Schema::connection('platform')->create('tenants', function (Blueprint $table) {
            $table->id();
            $table->string('tenant_code', 40)->unique();
            $table->string('name', 160);
            $table->string('slug', 120)->unique();
            $table->string('owner_name', 150)->nullable();
            $table->string('owner_email', 190)->nullable()->index();
            $table->string('owner_phone', 32)->nullable();
            // Referensi logis ke ktipen_operational.users.id (tanpa FK lintas database)
            $table->unsignedBigInteger('owner_user_id')->nullable()->index();
            $table->string('logo_path', 255)->nullable();
            $table->string('timezone', 64)->default('Asia/Jakarta');
            $table->string('currency', 8)->default('IDR');
            $table->string('status', 24)->default('active')->index(); // active, suspended, inactive
            $table->json('settings')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::connection('platform')->create('subscription_plans', function (Blueprint $table) {
            $table->id();
            $table->string('code', 32)->unique(); // FREE, PRO, BUSINESS
            $table->string('name', 100);
            $table->text('description')->nullable();
            $table->decimal('price_monthly', 14, 2)->nullable();
            $table->decimal('price_yearly', 14, 2)->nullable();
            // Kapasitas & konfigurasi paket dinamis (dikelola melalui Platform Console)
            $table->json('limits')->nullable();
            $table->boolean('is_active')->default(true)->index();
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::connection('platform')->create('tenant_subscriptions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('subscription_plan_id')->constrained('subscription_plans')->restrictOnDelete();
            $table->string('billing_cycle', 24)->default('free'); // free, trial, monthly, yearly
            $table->string('status', 24)->default('active'); // trial, active, grace_period, expired, suspended, cancelled
            $table->timestamp('starts_at')->nullable();
            $table->timestamp('ends_at')->nullable()->index();
            $table->timestamp('trial_ends_at')->nullable();
            $table->unsignedSmallInteger('grace_days')->default(5);
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->index(['tenant_id', 'status'], 'ts_tenant_status_idx');
        });
    }

    public function down(): void
    {
        Schema::connection('platform')->dropIfExists('tenant_subscriptions');
        Schema::connection('platform')->dropIfExists('subscription_plans');
        Schema::connection('platform')->dropIfExists('tenants');
    }
};
