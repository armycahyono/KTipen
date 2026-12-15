<?php

namespace App\Core\Database;

use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Atomic Advisory Lock berbasis MySQL (`GET_LOCK` / `RELEASE_LOCK`) pada koneksi `operational`.
 *
 * Keunggulan untuk arsitektur KTipen (tanpa wajib Redis):
 * - Dibagikan oleh seluruh proses PHP dan seluruh instance aplikasi yang terhubung ke `ktipen_operational`.
 * - Tidak kedaluwarsa saat proses masih berjalan (terikat lifecycle sesi koneksi DB).
 * - Dilepaskan secara pasti pada blok `finally` dan otomatis dilepas MySQL bila proses terhenti mendadak.
 * - Tidak pernah dilewati bila lock gagal diperoleh (fail-closed).
 */
class OperationalLock
{
    /**
     * @template T
     * @param callable(): T $callback
     * @return T
     */
    public static function run(string $lockName, callable $callback, int $timeoutSeconds = 5): mixed
    {
        $conn = DB::connection('operational');
        $safeName = substr($lockName, 0, 64);

        $row = $conn->selectOne('SELECT GET_LOCK(?, ?) AS acquired', [$safeName, max(0, $timeoutSeconds)]);
        $acquired = (int) ($row->acquired ?? 0);

        if ($acquired !== 1) {
            throw new RuntimeException('Sistem sedang memproses permintaan kapasitas lain. Silakan coba kembali.');
        }

        try {
            return $callback();
        } finally {
            try {
                $conn->selectOne('SELECT RELEASE_LOCK(?) AS released', [$safeName]);
            } catch (\Throwable) {
                // MySQL otomatis melepas advisory lock saat koneksi ditutup
            }
        }
    }
}
