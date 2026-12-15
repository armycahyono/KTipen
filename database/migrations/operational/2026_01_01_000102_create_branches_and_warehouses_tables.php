<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    protected $connection = 'operational';

    public function up(): void
    {
        Schema::connection('operational')->create('branches', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tenant_id')->index();
            $table->string('code', 40);
            $table->string('name', 150);
            $table->text('address')->nullable();
            $table->string('phone', 32)->nullable();
            $table->string('status', 24)->default('active'); // active, inactive
            $table->boolean('is_default')->default(false);
            $table->json('settings')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['tenant_id', 'code'], 'branches_tenant_code_uq');
            $table->index(['tenant_id', 'status'], 'branches_tenant_status_idx');
        });

        Schema::connection('operational')->create('warehouses', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tenant_id')->index();
            $table->string('code', 40);
            $table->string('name', 150);
            $table->string('type', 24)->default('branch'); // central, branch
            $table->text('address')->nullable();
            $table->string('status', 24)->default('active'); // active, inactive
            $table->boolean('is_default')->default(false);
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['tenant_id', 'code'], 'warehouses_tenant_code_uq');
            $table->index(['tenant_id', 'status'], 'warehouses_tenant_status_idx');
        });

        // Shared warehouse pivot: satu gudang dapat melayani banyak cabang & satu cabang dapat mengakses banyak gudang
        Schema::connection('operational')->create('branch_warehouse', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tenant_id')->index();
            $table->foreignId('branch_id')->constrained('branches')->cascadeOnDelete();
            $table->foreignId('warehouse_id')->constrained('warehouses')->cascadeOnDelete();
            $table->boolean('is_default')->default(false);
            $table->string('status', 24)->default('active'); // active, inactive
            $table->timestamps();

            $table->unique(['tenant_id', 'branch_id', 'warehouse_id'], 'bw_tenant_branch_wh_uq');
            $table->index(['tenant_id', 'branch_id', 'status'], 'bw_tenant_branch_status_idx');
        });

        // Default-deny branch access per karyawan
        Schema::connection('operational')->create('user_branch_access', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tenant_id')->index();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('branch_id')->constrained('branches')->cascadeOnDelete();
            $table->timestamps();

            $table->unique(['tenant_id', 'user_id', 'branch_id'], 'uba_tenant_user_branch_uq');
        });

        // Default-deny warehouse access per karyawan
        Schema::connection('operational')->create('user_warehouse_access', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tenant_id')->index();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('warehouse_id')->constrained('warehouses')->cascadeOnDelete();
            $table->timestamps();

            $table->unique(['tenant_id', 'user_id', 'warehouse_id'], 'uwa_tenant_user_wh_uq');
        });
    }

    public function down(): void
    {
        Schema::connection('operational')->dropIfExists('user_warehouse_access');
        Schema::connection('operational')->dropIfExists('user_branch_access');
        Schema::connection('operational')->dropIfExists('branch_warehouse');
        Schema::connection('operational')->dropIfExists('warehouses');
        Schema::connection('operational')->dropIfExists('branches');
    }
};
