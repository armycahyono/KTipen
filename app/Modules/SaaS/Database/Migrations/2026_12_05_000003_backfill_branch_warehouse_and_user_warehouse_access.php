<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('branch_warehouse') || !Schema::hasTable('user_warehouse_access')) {
            return;
        }

        $now = now();

        // 1. Backfill branch_warehouse untuk gudang yang sudah memiliki branch_id valid pada tenant yang sama.
        // Gudang dengan branch_id IS NULL dibiarkan tidak terpetakan (unmapped).
        $warehouses = DB::table('warehouses as w')
            ->join('branches as b', function ($join) {
                $join->on('b.id', '=', 'w.branch_id')
                    ->on('b.tenant_id', '=', 'w.tenant_id');
            })
            ->whereNotNull('w.branch_id')
            ->orderBy('w.id')
            ->get([
                'w.id as warehouse_id',
                'w.tenant_id',
                'w.branch_id',
                'w.is_default',
                'w.status',
            ]);

        $defaultAssigned = [];
        // Tandai cabang yang sudah memiliki default aktif di branch_warehouse (idempoten)
        $existingDefaults = DB::table('branch_warehouse')
            ->where('is_default', true)
            ->where('status', 'active')
            ->get(['tenant_id', 'branch_id']);

        foreach ($existingDefaults as $ed) {
            $defaultAssigned["{$ed->tenant_id}:{$ed->branch_id}"] = true;
        }

        foreach ($warehouses as $w) {
            $key = "{$w->tenant_id}:{$w->branch_id}";
            $isActive = ($w->status === 'active');
            $wantsDefault = $isActive && (bool) $w->is_default;
            $isDefault = false;

            if ($wantsDefault && empty($defaultAssigned[$key])) {
                $isDefault = true;
                $defaultAssigned[$key] = true;
            }

            DB::table('branch_warehouse')->insertOrIgnore([
                'tenant_id' => (int) $w->tenant_id,
                'branch_id' => (int) $w->branch_id,
                'warehouse_id' => (int) $w->warehouse_id,
                'is_default' => $isDefault,
                'status' => $w->status === 'inactive' ? 'inactive' : 'active',
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        // 2. Backfill user_warehouse_access untuk pengguna non-owner yang sudah memiliki user_branch_access.
        // Hanya mencakup gudang yang berasal dari cabang yang memang dapat diakses pengguna (bukan branch_id NULL).
        $accessRows = DB::table('user_branch_access as uba')
            ->join('tenants as t', 't.id', '=', 'uba.tenant_id')
            ->join('users as u', 'u.id', '=', 'uba.user_id')
            ->join('warehouses as w', function ($join) {
                $join->on('w.tenant_id', '=', 'uba.tenant_id')
                    ->on('w.branch_id', '=', 'uba.branch_id');
            })
            ->whereColumn('u.id', '!=', 't.owner_user_id')
            ->whereRaw("LOWER(COALESCE(u.role, '')) NOT IN ('owner', 'super_admin')")
            ->select([
                'uba.tenant_id',
                'uba.user_id',
                'w.id as warehouse_id',
            ])
            ->distinct()
            ->get();

        foreach ($accessRows as $row) {
            DB::table('user_warehouse_access')->insertOrIgnore([
                'tenant_id' => (int) $row->tenant_id,
                'user_id' => (int) $row->user_id,
                'warehouse_id' => (int) $row->warehouse_id,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }
    }

    public function down(): void
    {
        // Tidak menghapus data backfill secara terpisah karena tabel di-drop oleh migration pembuatnya.
    }
};
