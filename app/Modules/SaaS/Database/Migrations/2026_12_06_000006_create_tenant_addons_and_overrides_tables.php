<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('tenant_addons')) {
            Schema::create('tenant_addons', function (Blueprint $table) {
                $table->id();
                $table->foreignId('tenant_id')
                    ->constrained('tenants')
                    ->cascadeOnDelete();
                $table->foreignId('addon_product_id')
                    ->constrained('addon_products')
                    ->restrictOnDelete();
                $table->unsignedInteger('quantity')->default(1);
                $table->enum('status', ['active', 'suspended', 'cancelled', 'expired'])
                    ->default('active')
                    ->index('idx_tenant_addons_status');
                $table->timestamp('starts_at')->nullable();
                $table->timestamp('expires_at')->nullable();
                $table->string('notes', 255)->nullable();
                $table->json('metadata')->nullable();
                $table->timestamps();

                $table->index(['tenant_id', 'status'], 'idx_tenant_addons_tenant_status');
                $table->index(['tenant_id', 'addon_product_id'], 'idx_tenant_addons_tenant_addon');
            });
        }

        if (!Schema::hasTable('tenant_entitlement_overrides')) {
            Schema::create('tenant_entitlement_overrides', function (Blueprint $table) {
                $table->id();
                $table->foreignId('tenant_id')
                    ->constrained('tenants')
                    ->cascadeOnDelete();
                $table->enum('override_type', ['feature_grant', 'feature_revoke', 'quota_adjustment'])
                    ->index('idx_tenant_overrides_type');
                $table->string('target_key', 100)->index('idx_tenant_overrides_target_key');
                $table->foreignId('feature_id')
                    ->nullable()
                    ->constrained('features')
                    ->restrictOnDelete();
                $table->decimal('value', 16, 4)->nullable();
                $table->string('reason', 500)->nullable();
                $table->boolean('is_active')->default(true)->index('idx_tenant_overrides_active');
                $table->timestamp('starts_at')->nullable();
                $table->timestamp('expires_at')->nullable();
                $table->unsignedBigInteger('created_by')->nullable();
                $table->timestamps();

                $table->index(['tenant_id', 'is_active'], 'idx_tenant_overrides_tenant_active');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('tenant_entitlement_overrides');
        Schema::dropIfExists('tenant_addons');
    }
};
