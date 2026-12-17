<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('sales') && Schema::hasColumn('sales', 'offline_sale_uuid')) {
            if (!$this->hasIndex('sales', 'uq_sales_tenant_offline_uuid')) {
                Schema::table('sales', function (Blueprint $table) {
                    $table->unique(['tenant_id', 'offline_sale_uuid'], 'uq_sales_tenant_offline_uuid');
                });
            }
        }

        if (Schema::hasTable('payments') && Schema::hasColumn('payments', 'idempotency_key')) {
            if (!$this->hasIndex('payments', 'uq_payments_tenant_idempotency_key')) {
                Schema::table('payments', function (Blueprint $table) {
                    $table->unique(['tenant_id', 'idempotency_key'], 'uq_payments_tenant_idempotency_key');
                });
            }
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('sales') && $this->hasIndex('sales', 'uq_sales_tenant_offline_uuid')) {
            Schema::table('sales', function (Blueprint $table) {
                $table->dropUnique('uq_sales_tenant_offline_uuid');
            });
        }

        if (Schema::hasTable('payments') && $this->hasIndex('payments', 'uq_payments_tenant_idempotency_key')) {
            Schema::table('payments', function (Blueprint $table) {
                $table->dropUnique('uq_payments_tenant_idempotency_key');
            });
        }
    }

    private function hasIndex(string $table, string $indexName): bool
    {
        $driver = DB::getDriverName();
        if ($driver === 'mysql' || $driver === 'mariadb') {
            $rows = DB::select("SHOW INDEX FROM `{$table}` WHERE Key_name = ?", [$indexName]);
            return count($rows) > 0;
        }

        return false;
    }
};
