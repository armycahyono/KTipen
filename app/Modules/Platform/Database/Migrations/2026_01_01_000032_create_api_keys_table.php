<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('api_keys', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->string('name', 150);
            $table->string('key_prefix', 16);
            $table->string('key_hash', 128)->unique('uq_api_key_hash');
            $table->json('allowed_scopes');
            $table->json('ip_whitelist')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamp('last_used_at')->nullable();
            $table->boolean('is_active')->default(true);
            $table->foreignId('created_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['key_prefix', 'is_active'], 'idx_api_key_lookup');
            $table->index(['tenant_id', 'is_active'], 'idx_api_key_tenant');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('api_keys');
    }
};