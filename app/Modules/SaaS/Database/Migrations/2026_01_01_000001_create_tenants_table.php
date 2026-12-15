<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tenants', function (Blueprint $table) {
            $table->id();
            $table->string('name', 150);
            $table->string('slug', 100)->unique();
            $table->string('business_code', 50)->unique();
            $table->unsignedBigInteger('business_profile_id')->nullable();
            $table->unsignedBigInteger('owner_user_id')->nullable()->index();
            $table->string('legal_name', 200)->nullable();
            $table->string('tax_number', 50)->nullable();
            $table->string('email', 100);
            $table->string('phone', 30);
            $table->text('address')->nullable();
            $table->string('logo', 255)->nullable();
            $table->string('timezone', 50)->default('Asia/Jakarta');
            $table->string('currency', 10)->default('IDR');
            $table->enum('status', ['active', 'suspended', 'inactive', 'pending'])->default('active')->index();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tenants');
    }
};