<?php

namespace App\Modules\SaaS\Application\Services;

use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

class CapacityMeteringService
{
    public const METRIC_STORAGE_BYTES = 'storage_bytes';
    public const METRIC_MONTHLY_TRANSACTIONS = 'monthly_transactions';
    public const METRIC_MONTHLY_API_REQUESTS = 'monthly_api_requests';

    public function currentPeriodKey(): string
    {
        return Carbon::now()->format('Y-m');
    }

    public function getStorageUsedBytes(int $tenantId): int
    {
        if (!Schema::hasTable('tenant_capacity_usage')) {
            return 0;
        }

        $row = DB::table('tenant_capacity_usage')
            ->where('tenant_id', $tenantId)
            ->where('metric_key', self::METRIC_STORAGE_BYTES)
            ->where('period_key', 'lifetime')
            ->first(['used_value']);

        if ($row !== null) {
            return (int) $row->used_value;
        }

        return $this->reconcileStorage($tenantId);
    }

    public function checkStorageQuota(int $tenantId, int $incomingBytes, float $maxStorageGb): ?array
    {
        if ($maxStorageGb <= 0) {
            return null;
        }

        $limitBytes = (int) round($maxStorageGb * 1024 * 1024 * 1024);
        $usedBytes = $this->getStorageUsedBytes($tenantId);

        if (($usedBytes + max(0, $incomingBytes)) > $limitBytes) {
            $usedMb = round($usedBytes / (1024 * 1024), 2);
            $limitMb = round($limitBytes / (1024 * 1024), 2);

            return [
                'code' => 'ERR_QUOTA_STORAGE_EXCEEDED',
                'title' => 'Kuota Penyimpanan Tercapai',
                'message' => "Penyimpanan toko telah mencapai batas paket ({$usedMb} MB / {$limitMb} MB). Silakan upgrade paket atau tambah Add-On penyimpanan.",
            ];
        }

        return null;
    }

    public function recordStorageDelta(int $tenantId, int $deltaBytes): void
    {
        if (!Schema::hasTable('tenant_capacity_usage') || $deltaBytes === 0) {
            return;
        }

        // Pastikan baris awal ada sebelum lock
        if (!DB::table('tenant_capacity_usage')
            ->where('tenant_id', $tenantId)
            ->where('metric_key', self::METRIC_STORAGE_BYTES)
            ->where('period_key', 'lifetime')
            ->exists()) {
            $this->reconcileStorage($tenantId);
        }

        DB::transaction(function () use ($tenantId, $deltaBytes) {
            $now = now();
            DB::table('tenant_capacity_usage')->insertOrIgnore([
                'tenant_id' => $tenantId,
                'metric_key' => self::METRIC_STORAGE_BYTES,
                'period_key' => 'lifetime',
                'used_value' => 0,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            $delta = (int) $deltaBytes;
            DB::table('tenant_capacity_usage')
                ->where('tenant_id', $tenantId)
                ->where('metric_key', self::METRIC_STORAGE_BYTES)
                ->where('period_key', 'lifetime')
                ->update([
                    'used_value' => DB::raw("CASE WHEN (used_value + ({$delta})) < 0 THEN 0 ELSE (used_value + ({$delta})) END"),
                    'updated_at' => $now,
                ]);
        }, 5);
    }

    public function reconcileStorage(int $tenantId): int
    {
        $seen = [];
        $totalBytes = 0;

        $scanDirs = [
            ['disk' => 'public', 'dir' => "tenants/{$tenantId}"],
            ['disk' => 'local', 'dir' => "tenants/{$tenantId}"],
        ];

        foreach ($scanDirs as $target) {
            $disk = Storage::disk($target['disk']);
            try {
                $files = $disk->allFiles($target['dir']);
            } catch (\Throwable) {
                continue;
            }
            foreach ($files as $filePath) {
                $uniqueKey = $target['disk'] . ':' . $filePath;
                if (isset($seen[$uniqueKey])) {
                    continue;
                }
                $seen[$uniqueKey] = true;
                $totalBytes += max(0, (int) $disk->size($filePath));
            }
        }

        if (Schema::hasTable('tenant_capacity_usage')) {
            $now = now();
            DB::table('tenant_capacity_usage')->upsert(
                [
                    [
                        'tenant_id' => $tenantId,
                        'metric_key' => self::METRIC_STORAGE_BYTES,
                        'period_key' => 'lifetime',
                        'used_value' => $totalBytes,
                        'last_reconciled_at' => $now,
                        'updated_at' => $now,
                        'created_at' => $now,
                    ],
                ],
                ['tenant_id', 'metric_key', 'period_key'],
                ['used_value', 'last_reconciled_at', 'updated_at']
            );
        }

        return $totalBytes;
    }

    public function getMonthlyTransactionCount(int $tenantId, ?string $periodKey = null): int
    {
        $periodKey ??= $this->currentPeriodKey();
        if (!Schema::hasTable('tenant_capacity_usage')) {
            return 0;
        }

        $row = DB::table('tenant_capacity_usage')
            ->where('tenant_id', $tenantId)
            ->where('metric_key', self::METRIC_MONTHLY_TRANSACTIONS)
            ->where('period_key', $periodKey)
            ->first(['used_value']);

        if ($row !== null) {
            return (int) $row->used_value;
        }

        return $this->reconcileMonthlyTransactions($tenantId, $periodKey);
    }

    public function consumeTransactionQuota(int $tenantId, float $maxTransactions, ?string $periodKey = null): void
    {
        if (!Schema::hasTable('tenant_capacity_usage')) {
            return;
        }

        $periodKey ??= $this->currentPeriodKey();

        // Pastikan baris periode ini ada dari rekonsiliasi awal agar transaksi historis bulan berjalan terhitung
        if (!DB::table('tenant_capacity_usage')
            ->where('tenant_id', $tenantId)
            ->where('metric_key', self::METRIC_MONTHLY_TRANSACTIONS)
            ->where('period_key', $periodKey)
            ->exists()) {
            $this->reconcileMonthlyTransactions($tenantId, $periodKey);
        }

        $row = DB::table('tenant_capacity_usage')
            ->where('tenant_id', $tenantId)
            ->where('metric_key', self::METRIC_MONTHLY_TRANSACTIONS)
            ->where('period_key', $periodKey)
            ->lockForUpdate()
            ->first();

        $current = $row ? (int) $row->used_value : 0;
        if ($maxTransactions > 0 && $current >= (int) round($maxTransactions)) {
            throw ValidationException::withMessages([
                'quota' => [
                    "Kuota transaksi bulanan toko Anda telah mencapai batas paket ({$current} / " . (int) round($maxTransactions) . " transaksi). Silakan upgrade paket atau tambah Add-On transaksi.",
                ],
            ]);
        }

        DB::table('tenant_capacity_usage')
            ->where('tenant_id', $tenantId)
            ->where('metric_key', self::METRIC_MONTHLY_TRANSACTIONS)
            ->where('period_key', $periodKey)
            ->update([
                'used_value' => $current + 1,
                'updated_at' => now(),
            ]);
    }

    public function releaseTransactionQuota(int $tenantId, ?string $periodKey = null): void
    {
        if (!Schema::hasTable('tenant_capacity_usage')) {
            return;
        }

        $periodKey ??= $this->currentPeriodKey();

        DB::transaction(function () use ($tenantId, $periodKey) {
            $row = DB::table('tenant_capacity_usage')
                ->where('tenant_id', $tenantId)
                ->where('metric_key', self::METRIC_MONTHLY_TRANSACTIONS)
                ->where('period_key', $periodKey)
                ->lockForUpdate()
                ->first();

            if (!$row) {
                return;
            }

            DB::table('tenant_capacity_usage')
                ->where('id', $row->id)
                ->update([
                    'used_value' => max(0, (int) $row->used_value - 1),
                    'updated_at' => now(),
                ]);
        });
    }

    public function reconcileMonthlyTransactions(int $tenantId, ?string $periodKey = null): int
    {
        $periodKey ??= $this->currentPeriodKey();
        $start = Carbon::createFromFormat('Y-m', $periodKey)->startOfMonth();
        $end = $start->copy()->endOfMonth();

        $count = Schema::hasTable('sales')
            ? (int) DB::table('sales')
                ->where('tenant_id', $tenantId)
                ->whereNull('deleted_at')
                ->whereIn('status', ['completed', 'returned'])
                ->whereBetween('sale_date', [$start, $end])
                ->count()
            : 0;

        if (Schema::hasTable('tenant_capacity_usage')) {
            $now = now();
            DB::table('tenant_capacity_usage')->upsert(
                [
                    [
                        'tenant_id' => $tenantId,
                        'metric_key' => self::METRIC_MONTHLY_TRANSACTIONS,
                        'period_key' => $periodKey,
                        'used_value' => $count,
                        'last_reconciled_at' => $now,
                        'updated_at' => $now,
                        'created_at' => $now,
                    ],
                ],
                ['tenant_id', 'metric_key', 'period_key'],
                ['used_value', 'last_reconciled_at', 'updated_at']
            );
        }

        return $count;
    }

    public function getMonthlyApiRequests(int $tenantId, ?string $periodKey = null): int
    {
        $periodKey ??= $this->currentPeriodKey();
        if (!Schema::hasTable('tenant_capacity_usage')) {
            return 0;
        }

        return (int) (DB::table('tenant_capacity_usage')
            ->where('tenant_id', $tenantId)
            ->where('metric_key', self::METRIC_MONTHLY_API_REQUESTS)
            ->where('period_key', $periodKey)
            ->value('used_value') ?? 0);
    }

    public function recordApiRequest(int $tenantId, float $maxApiRequests = 0, ?string $periodKey = null): bool
    {
        if (!Schema::hasTable('tenant_capacity_usage') || $tenantId <= 0) {
            return true;
        }

        $periodKey ??= $this->currentPeriodKey();
        if ($maxApiRequests > 0) {
            $current = $this->getMonthlyApiRequests($tenantId, $periodKey);
            if ($current >= (int) round($maxApiRequests)) {
                return false;
            }
        }

        $now = now()->toDateTimeString();
        DB::statement(
            'INSERT INTO tenant_capacity_usage (tenant_id, metric_key, period_key, used_value, created_at, updated_at)
             VALUES (?, ?, ?, 1, ?, ?)
             ON DUPLICATE KEY UPDATE used_value = used_value + 1, updated_at = VALUES(updated_at)',
            [$tenantId, self::METRIC_MONTHLY_API_REQUESTS, $periodKey, $now, $now]
        );

        return true;
    }

    public function reconcileAll(int $tenantId): array
    {
        $periodKey = $this->currentPeriodKey();
        return [
            'storage_bytes' => $this->reconcileStorage($tenantId),
            'monthly_transactions' => $this->reconcileMonthlyTransactions($tenantId, $periodKey),
            'monthly_api_requests' => $this->getMonthlyApiRequests($tenantId, $periodKey),
        ];
    }

    /**
     * Rekonsiliasi satu tenant dengan lock eksklusif & isolasi kegagalan per jenis kapasitas.
     */
    public function reconcileTenantSafely(int $tenantId, ?string $periodKey = null, int $lockTtlSeconds = 120): array
    {
        $periodKey ??= $this->currentPeriodKey();
        $lock = Cache::lock("capacity_reconcile:tenant:{$tenantId}", $lockTtlSeconds);

        if (!$lock->get()) {
            return [
                'status' => 'skipped_locked',
                'tenant_id' => $tenantId,
                'storage_bytes' => null,
                'monthly_transactions' => null,
                'errors' => [],
            ];
        }

        $errors = [];
        $storageBytes = null;
        $monthlyTx = null;

        try {
            try {
                $storageBytes = $this->reconcileStorage($tenantId);
            } catch (\Throwable $e) {
                $errors[self::METRIC_STORAGE_BYTES] = $e->getMessage();
                Log::error('Capacity reconciliation failed', [
                    'tenant_id' => $tenantId,
                    'capacity_type' => self::METRIC_STORAGE_BYTES,
                    'timestamp' => now()->toIso8601String(),
                    'error' => $e->getMessage(),
                ]);
            }

            try {
                $monthlyTx = $this->reconcileMonthlyTransactions($tenantId, $periodKey);
            } catch (\Throwable $e) {
                $errors[self::METRIC_MONTHLY_TRANSACTIONS] = $e->getMessage();
                Log::error('Capacity reconciliation failed', [
                    'tenant_id' => $tenantId,
                    'capacity_type' => self::METRIC_MONTHLY_TRANSACTIONS,
                    'timestamp' => now()->toIso8601String(),
                    'error' => $e->getMessage(),
                ]);
            }
        } finally {
            optional($lock)->release();
        }

        return [
            'status' => empty($errors) ? 'ok' : 'partial_error',
            'tenant_id' => $tenantId,
            'storage_bytes' => $storageBytes,
            'monthly_transactions' => $monthlyTx,
            'errors' => $errors,
        ];
    }

    private const RECONCILE_CURSOR_CACHE_KEY = 'capacity_reconcile:batch_cursor';
    private const RECONCILE_BATCH_LOCK_KEY = 'capacity_reconcile:batch';

    /**
     * Rekonsiliasi seluruh tenant secara bertahap (chunking) dengan batas waktu proses,
     * lock tingkat batch, serta checkpoint/cursor persisten agar batch dapat dilanjutkan
     * dan memulai siklus baru tanpa race condition antar-proses.
     */
    public function reconcileAllTenantsInChunks(
        int $chunkSize = 50,
        float $maxSeconds = 300,
        ?callable $perTenantRunner = null
    ): array {
        $startedAt = microtime(true);
        $chunkSize = max(1, $chunkSize);
        $maxSeconds = max(0.001, $maxSeconds);
        $periodKey = $this->currentPeriodKey();

        $batchLockTtl = max(60, (int) ceil($maxSeconds) + 60);
        $batchLock = Cache::lock(self::RECONCILE_BATCH_LOCK_KEY, $batchLockTtl);

        if (!$batchLock->get()) {
            $cursor = Cache::get(self::RECONCILE_CURSOR_CACHE_KEY);
            $summary = [
                'status' => 'skipped_batch_locked',
                'processed' => 0,
                'succeeded' => 0,
                'skipped_locked' => 0,
                'failed' => 0,
                'stopped_by_timeout' => false,
                'cycle_completed' => false,
                'cursor_tenant_id' => $cursor !== null ? (int) $cursor : null,
                'duration_ms' => (int) round((microtime(true) - $startedAt) * 1000),
            ];

            Log::info('Capacity batch reconciliation skipped: batch lock active', $summary);

            return $summary;
        }

        $processed = 0;
        $succeeded = 0;
        $skippedLocked = 0;
        $failed = 0;
        $stoppedByTimeout = false;
        $lastProcessedTenantId = (int) Cache::get(self::RECONCILE_CURSOR_CACHE_KEY, 0);

        try {
            if (Schema::hasTable('tenants')) {
                $query = DB::table('tenants')
                    ->where('status', '!=', 'suspended')
                    ->orderBy('id')
                    ->select('id');

                if ($lastProcessedTenantId > 0) {
                    $query->where('id', '>', $lastProcessedTenantId);
                }

                $query->chunkById($chunkSize, function ($tenants) use (
                        $startedAt,
                        $maxSeconds,
                        $periodKey,
                        $perTenantRunner,
                        &$processed,
                        &$succeeded,
                        &$skippedLocked,
                        &$failed,
                        &$stoppedByTimeout,
                        &$lastProcessedTenantId
                    ) {
                        foreach ($tenants as $tenant) {
                            if ((microtime(true) - $startedAt) >= $maxSeconds) {
                                $stoppedByTimeout = true;
                                return false;
                            }

                            $tenantId = (int) $tenant->id;
                            $processed++;

                            try {
                                $res = $perTenantRunner
                                    ? $perTenantRunner($tenantId, $periodKey)
                                    : $this->reconcileTenantSafely($tenantId, $periodKey);

                                $status = $res['status'] ?? 'ok';
                                if ($status === 'skipped_locked') {
                                    $skippedLocked++;
                                } elseif ($status === 'partial_error' || !empty($res['errors'])) {
                                    $failed++;
                                } else {
                                    $succeeded++;
                                }
                            } catch (\Throwable $e) {
                                $failed++;
                                Log::error('Capacity reconciliation failed', [
                                    'tenant_id' => $tenantId,
                                    'capacity_type' => 'all',
                                    'timestamp' => now()->toIso8601String(),
                                    'error' => $e->getMessage(),
                                ]);
                            }

                            // Checkpoint hanya maju setelah tenant selesai diproses agar restart/timeout
                            // tidak melewatkan tenant yang belum tuntas, dan kegagalan 1 tenant tidak menghentikan berikutnya.
                            $lastProcessedTenantId = $tenantId;
                            Cache::forever(self::RECONCILE_CURSOR_CACHE_KEY, $lastProcessedTenantId);
                        }

                        return true;
                    }, 'id');
            }

            $cycleCompleted = !$stoppedByTimeout;
            if ($cycleCompleted) {
                Cache::forget(self::RECONCILE_CURSOR_CACHE_KEY);
            }
        } finally {
            optional($batchLock)->release();
        }

        $summary = [
            'status' => 'ok',
            'processed' => $processed,
            'succeeded' => $succeeded,
            'skipped_locked' => $skippedLocked,
            'failed' => $failed,
            'stopped_by_timeout' => $stoppedByTimeout,
            'cycle_completed' => $cycleCompleted,
            'cursor_tenant_id' => $cycleCompleted ? null : ($lastProcessedTenantId > 0 ? $lastProcessedTenantId : null),
            'duration_ms' => (int) round((microtime(true) - $startedAt) * 1000),
        ];

        Log::info('Capacity batch reconciliation completed', $summary);

        return $summary;
    }
}
