<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\SaaS\Application\Services\CapacityMeteringService;
use App\Modules\SaaS\Application\Services\TenantEntitlementService;
use App\Modules\SaaS\Domain\Models\SubscriptionPlan;
use App\Modules\SaaS\Domain\Models\TenantEntitlementOverride;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class CapacityMeteringAndEnforcementTest extends TestCase
{
    use DatabaseTransactions;

    private CapacityMeteringService $meteringService;
    private TenantEntitlementService $entitlementService;

    protected function setUp(): void
    {
        parent::setUp();
        $this->meteringService = app(CapacityMeteringService::class);
        $this->entitlementService = app(TenantEntitlementService::class);
    }

    private function createUser(string $role, ?int $tenantId = null, string $status = 'active'): User
    {
        $user = User::create([
            'name' => ucfirst($role) . ' ' . Str::random(4),
            'email' => $role . '-' . Str::lower(Str::random(8)) . '@example.test',
            'phone' => '081200004444',
            'password' => Hash::make('password123'),
            'role' => $role,
            'status' => $status,
        ]);

        if ($tenantId !== null) {
            DB::table('tenant_users')->insert([
                'tenant_id' => $tenantId,
                'user_id' => $user->id,
                'membership_status' => 'active',
                'joined_at' => now(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        return $user;
    }

    private function createTenant(string $planCode = 'BUSINESS'): int
    {
        $now = now();
        $plan = SubscriptionPlan::where('code', $planCode)->firstOrFail();

        $tenantId = DB::table('tenants')->insertGetId([
            'name' => 'Toko C4 ' . Str::random(5),
            'slug' => 'toko-c4-' . Str::lower(Str::random(8)),
            'business_code' => 'BIZ-' . Str::upper(Str::random(6)),
            'email' => 'toko-c4-' . Str::lower(Str::random(6)) . '@example.test',
            'phone' => '081200005555',
            'status' => 'active',
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        DB::table('tenant_subscriptions')->insert([
            'tenant_id' => $tenantId,
            'subscription_plan_id' => $plan->id,
            'billing_cycle' => 'monthly',
            'status' => 'active',
            'start_date' => $now->copy()->subDays(2),
            'end_date' => $now->copy()->addDays(28),
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        return $tenantId;
    }

    public function test_1_and_2_cap_staff_isolates_tenants_excludes_inactive_and_enforces_reactivation_and_role_switch(): void
    {
        $tenantA = $this->createTenant('BUSINESS');
        $tenantB = $this->createTenant('BUSINESS');

        // Beri tenant A batas max_staff = 1
        TenantEntitlementOverride::create([
            'tenant_id' => $tenantA,
            'override_type' => TenantEntitlementOverride::TYPE_QUOTA_ADJUSTMENT,
            'target_key' => 'max_staff',
            'value' => 1,
            'reason' => 'Uji kuota staf 1',
            'is_active' => true,
        ]);

        $ownerA = $this->createUser('owner', $tenantA, 'active'); // 1 staff aktif
        $inactiveStaffA = $this->createUser('supervisor', $tenantA, 'inactive'); // tidak dihitung
        $cashierA = $this->createUser('cashier', $tenantA, 'active');
        $this->createUser('supervisor', $tenantB, 'active'); // tenant B terisolasi

        $quotasA = $this->entitlementService->getQuotasSummary($tenantA);
        $this->assertSame(1, $quotasA['max_staff']['used']);
        $this->assertSame('exceeded', $quotasA['max_staff']['status']);

        Sanctum::actingAs($ownerA);

        // Re-aktivasi staf nonaktif ditolak karena max_staff = 1 sudah penuh
        $this->putJson("/api/v2/saas/store-settings/employees/{$inactiveStaffA->id}", [
            'name' => $inactiveStaffA->name,
            'role' => 'supervisor',
            'status' => 'active',
        ])->assertStatus(422);

        // Ubah kasir menjadi supervisor (masuk ke staff) juga ditolak
        $this->putJson("/api/v2/saas/store-settings/employees/{$cashierA->id}", [
            'name' => $cashierA->name,
            'role' => 'supervisor',
            'status' => 'active',
        ])->assertStatus(422);
    }

    public function test_3_cap_storage_meters_reconciles_blocks_over_quota_and_preserves_files_on_downgrade(): void
    {
        Storage::fake('public');
        Storage::fake('local');

        $tenantId = $this->createTenant('BUSINESS');
        $owner = $this->createUser('owner', $tenantId, 'active');

        // Simpan file produk 150 KB (public) + file KYC reseller (local) dan pastikan rekonsiliasi menghitung tepat 1x
        $storedPath = "tenants/{$tenantId}/products/item.jpg";
        Storage::disk('public')->put($storedPath, str_repeat('A', 153600));
        Storage::disk('local')->put("tenants/{$tenantId}/reseller-kyc/ktp.jpg", str_repeat('B', 20480));
        Storage::disk('public')->put('platform/landing/banner.jpg', str_repeat('C', 500000)); // internal platform dikecualikan

        $reconciledBytes = $this->meteringService->reconcileStorage($tenantId);
        $this->assertSame(153600 + 20480, $reconciledBytes);
        $this->assertSame($reconciledBytes, $this->meteringService->getStorageUsedBytes($tenantId));

        // Set batas max_storage_gb = 0.0001 GB (~104 KB) -> upload logo baru ditolak, file lama tidak dihapus
        TenantEntitlementOverride::create([
            'tenant_id' => $tenantId,
            'override_type' => TenantEntitlementOverride::TYPE_QUOTA_ADJUSTMENT,
            'target_key' => 'max_storage_gb',
            'value' => 0.0001,
            'reason' => 'Uji batas storage',
            'is_active' => true,
        ]);

        Sanctum::actingAs($owner);
        $this->post('/api/v2/saas/store-settings/profile', [
            'name' => 'Toko Storage Limit',
            'email' => 'storage@example.test',
            'phone' => '081200005555',
            'logo' => UploadedFile::fake()->image('logo.png', 200, 200),
        ], ['Accept' => 'application/json'])->assertStatus(422);

        // File lama tetap ada (tidak dihapus)
        $this->assertTrue(Storage::disk('public')->exists($storedPath));
    }

    public function test_4_and_5_cap_transaction_and_api_monthly_metering_enforcement_and_reconciliation(): void
    {
        $tenantId = $this->createTenant('BUSINESS');

        // Transaksi bulanan: konsumsi 2 transaksi dengan batas 2 -> ke-3 ditolak
        $this->meteringService->consumeTransactionQuota($tenantId, 2);
        $this->meteringService->consumeTransactionQuota($tenantId, 2);
        $this->assertSame(2, $this->meteringService->getMonthlyTransactionCount($tenantId));

        $blocked = false;
        try {
            $this->meteringService->consumeTransactionQuota($tenantId, 2);
        } catch (ValidationException $e) {
            $blocked = true;
        }
        $this->assertTrue($blocked);

        // Rekonsiliasi hanya menghitung status sah ('completed', 'returned') dan mengabaikan 'draft', 'voided', 'cancelled'
        $branchId = DB::table('branches')->insertGetId([
            'tenant_id' => $tenantId, 'branch_code' => 'C4B', 'name' => 'Cabang C4', 'status' => 'active', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $whId = DB::table('warehouses')->insertGetId([
            'tenant_id' => $tenantId, 'branch_id' => $branchId, 'warehouse_code' => 'W4B', 'name' => 'Gudang C4', 'status' => 'active', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $userId = $this->createUser('cashier', $tenantId)->id;

        foreach (['completed', 'returned', 'draft', 'voided', 'cancelled'] as $idx => $st) {
            DB::table('sales')->insert([
                'tenant_id' => $tenantId, 'branch_id' => $branchId, 'warehouse_id' => $whId, 'user_id' => $userId,
                'invoice_number' => "INV-C4-{$idx}-" . Str::random(4),
                'sale_date' => now(), 'order_type' => 'pos',
                'subtotal' => 10000, 'grand_total' => 10000, 'paid_amount' => 10000,
                'payment_status' => 'paid', 'status' => $st,
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        $reconciledTx = $this->meteringService->reconcileMonthlyTransactions($tenantId);
        $this->assertSame(2, $reconciledTx);

        // CAP-API: catat 2 request dengan batas 2 -> request ke-3 ditolak
        $this->assertTrue($this->meteringService->recordApiRequest($tenantId, 2));
        $this->assertTrue($this->meteringService->recordApiRequest($tenantId, 2));
        $this->assertFalse($this->meteringService->recordApiRequest($tenantId, 2));
    }

    public function test_6_platform_reconcile_endpoint_requires_super_admin_and_returns_quota_status(): void
    {
        $tenantId = $this->createTenant('BUSINESS');
        $support = $this->createUser('platform_support');
        $superAdmin = $this->createUser('super_admin');

        Sanctum::actingAs($support);
        $this->postJson("/api/v2/platform/commercial/tenants/{$tenantId}/reconcile-capacity")->assertStatus(403);

        Sanctum::actingAs($superAdmin);
        $res = $this->postJson("/api/v2/platform/commercial/tenants/{$tenantId}/reconcile-capacity")->assertStatus(200);
        $this->assertArrayHasKey('max_storage_gb', $res->json('data.quotas'));
        $this->assertArrayHasKey('max_transactions', $res->json('data.quotas'));
        $this->assertArrayHasKey('status', $res->json('data.quotas.max_branches'));
    }

    public function test_7_safe_file_replacement_and_check_quota_delegation(): void
    {
        Storage::fake('public');
        $tenantId = $this->createTenant('BUSINESS');
        $owner = $this->createUser('owner', $tenantId, 'active');

        // Upload logo 1 lalu ganti logo 2 -> file lama terhapus & counter konsisten dengan rekonsiliasi
        Sanctum::actingAs($owner);
        $this->post('/api/v2/saas/store-settings/profile', [
            'name' => 'Toko Logo 1',
            'email' => 'logo1@example.test',
            'phone' => '081200005555',
            'logo' => UploadedFile::fake()->image('logo1.png', 100, 100),
        ], ['Accept' => 'application/json'])->assertStatus(200);

        $firstLogo = DB::table('tenants')->where('id', $tenantId)->value('logo');
        $this->assertTrue(Storage::disk('public')->exists($firstLogo));

        $this->post('/api/v2/saas/store-settings/profile', [
            'name' => 'Toko Logo 2',
            'email' => 'logo2@example.test',
            'phone' => '081200005555',
            'logo' => UploadedFile::fake()->image('logo2.png', 150, 150),
        ], ['Accept' => 'application/json'])->assertStatus(200);

        $secondLogo = DB::table('tenants')->where('id', $tenantId)->value('logo');
        $this->assertFalse(Storage::disk('public')->exists($firstLogo));
        $this->assertTrue(Storage::disk('public')->exists($secondLogo));
        $this->assertSame(
            $this->meteringService->reconcileStorage($tenantId),
            $this->meteringService->getStorageUsedBytes($tenantId)
        );

        // checkQuota('transactions') terdelegasi ke CapacityMeteringService
        TenantEntitlementOverride::create([
            'tenant_id' => $tenantId,
            'override_type' => TenantEntitlementOverride::TYPE_QUOTA_ADJUSTMENT,
            'target_key' => 'max_transactions',
            'value' => 1,
            'reason' => 'Uji delegasi checkQuota transactions',
            'is_active' => true,
        ]);
        $this->meteringService->consumeTransactionQuota($tenantId, 1);
        $txErr = $this->entitlementService->checkQuota($tenantId, 'transactions');
        $this->assertNotNull($txErr);
        $this->assertSame('ERR_QUOTA_TRANSACTION_EXCEEDED', $txErr['code']);
    }

    public function test_8_scheduled_reconciliation_chunks_tenants_isolates_failures_prevents_concurrent_lock_and_is_idempotent(): void
    {
        Storage::fake('public');
        Storage::fake('local');

        $tenantA = $this->createTenant('BUSINESS');
        $tenantB = $this->createTenant('BUSINESS');

        Storage::disk('public')->put("tenants/{$tenantA}/products/a.jpg", str_repeat('A', 4096));
        Storage::disk('public')->put("tenants/{$tenantB}/products/b.jpg", str_repeat('B', 8192));

        // 1. Jalankan command artisan secara bertahap (chunk=1) dan ulangi 2x (idempoten)
        $this->artisan('saas:reconcile-capacities', ['--chunk' => 1, '--max-seconds' => 60])
            ->assertExitCode(0);
        $this->artisan('saas:reconcile-capacities', ['--chunk' => 1, '--max-seconds' => 60])
            ->assertExitCode(0);

        $this->assertSame(4096, $this->meteringService->getStorageUsedBytes($tenantA));
        $this->assertSame(8192, $this->meteringService->getStorageUsedBytes($tenantB));

        // 2. Pencegahan proses ganda via per-tenant lock
        $lock = Cache::lock("capacity_reconcile:tenant:{$tenantA}", 60);
        $this->assertTrue($lock->get());
        try {
            $lockedRes = $this->meteringService->reconcileTenantSafely($tenantA);
            $this->assertSame('skipped_locked', $lockedRes['status']);

            // Tenant B tetap berjalan normal tanpa terganggu oleh lock Tenant A
            $resB = $this->meteringService->reconcileTenantSafely($tenantB);
            $this->assertSame('ok', $resB['status']);
            $this->assertSame(8192, $resB['storage_bytes']);
        } finally {
            $lock->release();
        }

        // 3. Kegagalan satu tenant tidak menghentikan tenant lain & tidak men-nol-kan counter
        Log::shouldReceive('error')->once();
        Log::shouldReceive('info')->once();

        $summary = $this->meteringService->reconcileAllTenantsInChunks(1, 60, function (int $tid) use ($tenantA) {
            if ($tid === $tenantA) {
                throw new \RuntimeException('Simulated disk read error');
            }
            return $this->meteringService->reconcileTenantSafely($tid);
        });

        $this->assertGreaterThanOrEqual(1, $summary['failed']);
        $this->assertGreaterThanOrEqual(1, $summary['succeeded']);
        // Counter tenantA yang gagal tetap 4096 (tidak menjadi 0)
        $this->assertSame(4096, $this->meteringService->getStorageUsedBytes($tenantA));
    }

    public function test_9_batch_continuation_persists_cursor_handles_failures_and_resets_cycle(): void
    {
        Cache::forget('capacity_reconcile:batch_cursor');

        $this->createTenant('BUSINESS');
        $this->createTenant('BUSINESS');
        $this->createTenant('BUSINESS');
        $this->createTenant('BUSINESS');

        $allTenantIds = DB::table('tenants')
            ->where('status', '!=', 'suspended')
            ->orderBy('id')
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->all();

        $this->assertGreaterThanOrEqual(4, count($allTenantIds));
        $firstId = $allTenantIds[0];
        $secondId = $allTenantIds[1];
        $thirdId = $allTenantIds[2];
        $remainingIds = array_slice($allTenantIds, 2);

        // 1. Run 1 berhenti karena batas waktu (maxSeconds = 0.08s) setelah memproses 2 tenant pertama
        $run1Order = [];
        $cursorInsideSecond = null;
        $run1 = $this->meteringService->reconcileAllTenantsInChunks(
            1,
            0.08,
            function (int $tid) use (&$run1Order, &$cursorInsideSecond, $secondId) {
                if ($tid === $secondId) {
                    // Pastikan checkpoint belum maju ke $secondId saat $secondId masih diproses
                    $cursorInsideSecond = Cache::get('capacity_reconcile:batch_cursor');
                }
                $run1Order[] = $tid;
                usleep(45_000);

                return ['status' => 'ok'];
            }
        );

        $this->assertSame([$firstId, $secondId], $run1Order);
        $this->assertSame($firstId, $cursorInsideSecond);
        $this->assertTrue($run1['stopped_by_timeout']);
        $this->assertFalse($run1['cycle_completed']);
        $this->assertSame($secondId, $run1['cursor_tenant_id']);
        $this->assertSame($secondId, Cache::get('capacity_reconcile:batch_cursor'));

        // 2. Run 2 melanjutkan dari tenant berikutnya, dan kegagalan tenant ke-3 tidak menghentikan tenant berikutnya
        $run2Order = [];
        $run2 = $this->meteringService->reconcileAllTenantsInChunks(
            1,
            60,
            function (int $tid) use (&$run2Order, $thirdId) {
                $run2Order[] = $tid;
                if ($tid === $thirdId) {
                    throw new \RuntimeException('Simulated failure on third tenant');
                }

                return ['status' => 'ok'];
            }
        );

        $this->assertSame($remainingIds, $run2Order);
        $this->assertSame(count($remainingIds), $run2['processed']);
        $this->assertSame(1, $run2['failed']);
        $this->assertSame(count($remainingIds) - 1, $run2['succeeded']);
        $this->assertFalse($run2['stopped_by_timeout']);
        $this->assertTrue($run2['cycle_completed']);
        $this->assertNull($run2['cursor_tenant_id']);
        $this->assertNull(Cache::get('capacity_reconcile:batch_cursor'));

        // 3. Run 3 memulai siklus baru dari tenant pertama setelah siklus sebelumnya selesai
        $run3Order = [];
        $run3 = $this->meteringService->reconcileAllTenantsInChunks(
            2,
            60,
            function (int $tid) use (&$run3Order) {
                $run3Order[] = $tid;

                return ['status' => 'ok'];
            }
        );

        $this->assertSame($allTenantIds, $run3Order);
        $this->assertSame(count($allTenantIds), $run3['processed']);
        $this->assertSame(count($allTenantIds), $run3['succeeded']);
        $this->assertTrue($run3['cycle_completed']);
        $this->assertNull(Cache::get('capacity_reconcile:batch_cursor'));
    }

    public function test_10_batch_level_lock_prevents_concurrent_batch_cursor_race(): void
    {
        Cache::forget('capacity_reconcile:batch_cursor');
        $tenantId = $this->createTenant('BUSINESS');

        // Simulasikan cursor yang sudah tersimpan dari batch sebelumnya
        Cache::forever('capacity_reconcile:batch_cursor', $tenantId);

        $batchLock = Cache::lock('capacity_reconcile:batch', 60);
        $this->assertTrue($batchLock->get());

        try {
            // Pemanggilan batch kedua (misal manual CLI saat scheduler masih jalan) harus di-skip
            $skipped = $this->meteringService->reconcileAllTenantsInChunks(10, 60);
            $this->assertSame('skipped_batch_locked', $skipped['status']);
            $this->assertSame(0, $skipped['processed']);
            $this->assertSame($tenantId, $skipped['cursor_tenant_id']);
            // Cursor global tidak berubah/tertimpa
            $this->assertSame($tenantId, Cache::get('capacity_reconcile:batch_cursor'));

            // Lock per-tenant tetap independen dari lock tingkat batch
            $singleRes = $this->meteringService->reconcileTenantSafely($tenantId);
            $this->assertSame('ok', $singleRes['status']);
        } finally {
            $batchLock->release();
        }

        // Setelah batch lock dilepas, batch berikutnya dapat berjalan normal dan menyelesaikan siklus
        $resumed = $this->meteringService->reconcileAllTenantsInChunks(10, 60, fn () => ['status' => 'ok']);
        $this->assertSame('ok', $resumed['status']);
        $this->assertTrue($resumed['cycle_completed']);
        $this->assertNull(Cache::get('capacity_reconcile:batch_cursor'));
    }
}
