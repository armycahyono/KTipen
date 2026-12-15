<?php

namespace App\Console\Commands;

use App\Modules\SaaS\Application\Services\CapacityMeteringService;
use Illuminate\Console\Command;

class ReconcileTenantCapacitiesCommand extends Command
{
    protected $signature = 'saas:reconcile-capacities
                            {--chunk=50 : Jumlah tenant per batch}
                            {--max-seconds=300 : Batas waktu eksekusi maksimal (detik)}
                            {--tenant-id= : Jalankan rekonsiliasi hanya untuk 1 tenant tertentu}';

    protected $description = 'Rekonsiliasi berkala pemakaian storage dan transaksi bulanan seluruh tenant secara bertahap dan idempoten';

    public function handle(CapacityMeteringService $meteringService): int
    {
        $tenantIdOpt = $this->option('tenant-id');
        if ($tenantIdOpt !== null && $tenantIdOpt !== '') {
            $res = $meteringService->reconcileTenantSafely((int) $tenantIdOpt);
            $this->info(sprintf(
                'Tenant #%d status=%s storage=%s tx=%s',
                (int) $tenantIdOpt,
                $res['status'],
                $res['storage_bytes'] ?? 'n/a',
                $res['monthly_transactions'] ?? 'n/a'
            ));

            return $res['status'] === 'partial_error' ? self::FAILURE : self::SUCCESS;
        }

        $chunk = max(1, (int) $this->option('chunk'));
        $maxSeconds = max(1, (int) $this->option('max-seconds'));
        $summary = $meteringService->reconcileAllTenantsInChunks($chunk, $maxSeconds);

        $this->info(sprintf(
            'Rekonsiliasi kapasitas selesai: processed=%d succeeded=%d skipped_locked=%d failed=%d duration=%dms',
            $summary['processed'],
            $summary['succeeded'],
            $summary['skipped_locked'],
            $summary['failed'],
            $summary['duration_ms']
        ));

        return self::SUCCESS;
    }
}
