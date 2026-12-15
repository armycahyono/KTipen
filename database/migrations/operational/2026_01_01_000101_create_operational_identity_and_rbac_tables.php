<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    protected $connection = 'operational';

    public function up(): void
    {
        Schema::connection('operational')->create('users', function (Blueprint $table) {
            $table->id();
            $table->string('name', 150);
            $table->string('email', 190)->unique();
            $table->string('phone', 32)->nullable()->index();
            $table->string('avatar_path', 255)->nullable();
            $table->string('password');
            $table->string('role', 32)->default('cashier'); // owner, admin, supervisor, cashier
            $table->string('status', 24)->default('active')->index(); // active, inactive, suspended
            $table->timestamp('email_verified_at')->nullable();
            $table->timestamp('last_login_at')->nullable();
            $table->rememberToken();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::connection('operational')->create('personal_access_tokens', function (Blueprint $table) {
            $table->id();
            $table->morphs('tokenable', 'op_pat_tokenable_idx');
            $table->string('name');
            $table->string('token', 64)->unique();
            $table->text('abilities')->nullable();
            $table->timestamp('last_used_at')->nullable();
            $table->timestamp('expires_at')->nullable()->index();
            $table->timestamps();
        });

        Schema::connection('operational')->create('password_reset_tokens', function (Blueprint $table) {
            $table->string('email', 190)->primary();
            $table->string('token');
            $table->timestamp('created_at')->nullable();
        });

        Schema::connection('operational')->create('tenant_users', function (Blueprint $table) {
            $table->id();
            // Referensi logis ke ktipen_platform.tenants.id (tanpa FK lintas database)
            $table->unsignedBigInteger('tenant_id')->index();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('role', 32)->default('cashier'); // owner, admin, supervisor, cashier
            $table->string('membership_status', 24)->default('active'); // active, inactive, suspended
            $table->timestamp('joined_at')->nullable();
            $table->timestamps();

            $table->unique(['tenant_id', 'user_id'], 'tu_tenant_user_uq');
            $table->index(['tenant_id', 'membership_status'], 'tu_tenant_status_idx');
        });

        Schema::connection('operational')->create('roles', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tenant_id')->nullable()->index();
            $table->string('name', 64);
            $table->string('display_name', 100);
            $table->string('description', 255)->nullable();
            $table->boolean('is_system')->default(false);
            $table->timestamps();

            $table->unique(['tenant_id', 'name'], 'roles_tenant_name_uq');
        });

        Schema::connection('operational')->create('permissions', function (Blueprint $table) {
            $table->id();
            $table->string('code', 100)->unique();
            $table->string('name', 120);
            $table->string('module', 64)->index();
            $table->string('description', 255)->nullable();
            $table->timestamps();
        });

        Schema::connection('operational')->create('role_permissions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('role_id')->constrained('roles')->cascadeOnDelete();
            $table->foreignId('permission_id')->constrained('permissions')->cascadeOnDelete();
            $table->timestamps();

            $table->unique(['role_id', 'permission_id'], 'rp_role_perm_uq');
        });

        Schema::connection('operational')->create('user_role_assignments', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tenant_id')->index();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('role_id')->constrained('roles')->cascadeOnDelete();
            $table->unsignedBigInteger('branch_id')->nullable()->index();
            $table->timestamps();

            $table->index(['tenant_id', 'user_id'], 'ura_tenant_user_idx');
        });
    }

    public function down(): void
    {
        Schema::connection('operational')->dropIfExists('user_role_assignments');
        Schema::connection('operational')->dropIfExists('role_permissions');
        Schema::connection('operational')->dropIfExists('permissions');
        Schema::connection('operational')->dropIfExists('roles');
        Schema::connection('operational')->dropIfExists('tenant_users');
        Schema::connection('operational')->dropIfExists('password_reset_tokens');
        Schema::connection('operational')->dropIfExists('personal_access_tokens');
        Schema::connection('operational')->dropIfExists('users');
    }
};
