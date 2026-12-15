<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    protected $connection = 'operational';

    public function up(): void
    {
        Schema::connection('operational')->create('customers', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tenant_id')->index();
            $table->string('customer_code', 48);
            $table->string('name', 150);
            $table->string('phone', 32)->nullable();
            $table->string('email', 190)->nullable();
            $table->text('address')->nullable();
            $table->text('notes')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['tenant_id', 'customer_code'], 'cust_tenant_code_uq');
            $table->index(['tenant_id', 'name'], 'cust_tenant_name_idx');
            $table->index(['tenant_id', 'phone'], 'cust_tenant_phone_idx');
        });

        Schema::connection('operational')->create('suppliers', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tenant_id')->index();
            $table->string('code', 48);
            $table->string('name', 150);
            $table->string('contact_person', 120)->nullable();
            $table->string('phone', 32)->nullable();
            $table->string('email', 190)->nullable();
            $table->text('address')->nullable();
            $table->text('notes')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['tenant_id', 'code'], 'supp_tenant_code_uq');
            $table->index(['tenant_id', 'name'], 'supp_tenant_name_idx');
        });
    }

    public function down(): void
    {
        Schema::connection('operational')->dropIfExists('suppliers');
        Schema::connection('operational')->dropIfExists('customers');
    }
};
