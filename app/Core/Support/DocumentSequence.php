<?php

namespace App\Core\Support;

use Illuminate\Support\Facades\DB;

class DocumentSequence
{
    /**
     * Generate nomor dokumen berurutan secara atomik per tenant dengan mengunci baris tenant
     * sebelum membaca suffix maksimum agar aman terhadap transaksi paralel dan baris kosong.
     */
    public static function next(
        int $tenantId,
        string $table,
        string $column,
        string $prefix,
        int $padLength = 4
    ): string {
        DB::connection('platform')->table('tenants')
            ->where('id', $tenantId)
            ->lockForUpdate()
            ->first();

        $existingNumbers = DB::table($table)
            ->where('tenant_id', $tenantId)
            ->where($column, 'like', $prefix . '%')
            ->pluck($column);

        $prefixLen = strlen($prefix);
        $maxSeq = 0;

        foreach ($existingNumbers as $num) {
            $suffix = (int) substr((string) $num, $prefixLen);
            if ($suffix > $maxSeq) {
                $maxSeq = $suffix;
            }
        }

        $next = $maxSeq + 1;
        while (DB::table($table)->where('tenant_id', $tenantId)->where($column, sprintf('%s%0' . $padLength . 'd', $prefix, $next))->exists()) {
            $next++;
        }

        return sprintf('%s%0' . $padLength . 'd', $prefix, $next);
    }
}
