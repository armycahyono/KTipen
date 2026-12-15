<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('tenants', 'is_platform_demo')) {
            Schema::table('tenants', function (Blueprint $table) {
                $table->boolean('is_platform_demo')
                    ->default(false)
                    ->after('status')
                    ->index('idx_tenants_is_platform_demo');
            });
        }

        if (!Schema::hasTable('platform_demo_access')) {
            Schema::create('platform_demo_access', function (Blueprint $table) {
                $table->id();
                $table->foreignId('user_id')
                    ->constrained('users')
                    ->cascadeOnDelete();
                $table->foreignId('tenant_id')
                    ->constrained('tenants')
                    ->cascadeOnDelete();
                $table->enum('access_level', ['view', 'operational', 'full'])
                    ->default('view');
                $table->foreignId('granted_by')
                    ->nullable()
                    ->constrained('users')
                    ->nullOnDelete();
                $table->timestamp('expires_at')->nullable()->index('idx_platform_demo_access_expires_at');
                $table->timestamps();

                $table->unique(['user_id', 'tenant_id'], 'platform_demo_access_user_tenant_unique');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('platform_demo_access');

        if (Schema::hasColumn('tenants', 'is_platform_demo')) {
            Schema::table('tenants', function (Blueprint $table) {
                $table->dropIndex('idx_tenants_is_platform_demo');
                $table->dropColumn('is_platform_demo');
            });
        }
    }
};
