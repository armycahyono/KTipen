<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('offline_sync_batches', function (Blueprint $table) {
            $table->dropUnique(['batch_uuid']);
            $table->unique(['tenant_id', 'batch_uuid'], 'uq_osb_tenant_batch_uuid');
        });

        Schema::table('offline_sync_items', function (Blueprint $table) {
            $table->index(['tenant_id', 'item_uuid', 'status'], 'idx_osi_tenant_item_status');
        });
    }

    public function down(): void
    {
        Schema::table('offline_sync_items', function (Blueprint $table) {
            $table->dropIndex('idx_osi_tenant_item_status');
        });

        Schema::table('offline_sync_batches', function (Blueprint $table) {
            $table->dropUnique('uq_osb_tenant_batch_uuid');
            $table->unique(['batch_uuid']);
        });
    }
};
