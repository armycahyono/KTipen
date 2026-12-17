<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Catalog\Domain\Models\Product;
use App\Modules\Catalog\Domain\Models\ProductVariant;
use App\Modules\Expense\Domain\Models\Expense;
use App\Modules\Inventory\Domain\Models\InventoryBalance;
use App\Modules\Inventory\Domain\Models\Warehouse;
use App\Modules\Platform\Domain\Models\PlatformUser;
use App\Modules\Procurement\Domain\Models\GoodsReceipt;
use App\Modules\Procurement\Domain\Models\GoodsReceiptItem;
use App\Modules\Procurement\Domain\Models\PurchaseOrder;
use App\Modules\SaaS\Application\Services\TenantAuditLogger;
use App\Modules\SaaS\Application\Services\TenantProvisioningService;
use App\Modules\SaaS\Domain\Models\Branch;
use App\Modules\SaaS\Domain\Models\SubscriptionPlan;
use App\Modules\SaaS\Domain\Models\Tenant;
use App\Modules\SaaS\Domain\Models\TenantSubscription;
use App\Modules\Sales\Domain\Models\CashMovement;
use App\Modules\Sales\Domain\Models\CashRegister;
use App\Modules\Sales\Domain\Models\Sale;
use App\Modules\Sales\Domain\Models\SaleItem;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class DatabaseSplitConnectionAndModelHardeningTest extends TestCase
{
    private static bool $migrated = false;

    protected function setUp(): void
    {
        parent::setUp();

        $this->assertSame('ktipen_platform_test', (string) config('database.connections.platform.database'));
        $this->assertSame('ktipen_operational_test', (string) config('database.connections.operational.database'));

        if (!self::$migrated) {
            Artisan::call('migrate:fresh', [
                '--database' => 'platform',
                '--path' => 'database/migrations/platform',
                '--force' => true,
            ]);
            Artisan::call('migrate:fresh', [
                '--database' => 'operational',
                '--path' => 'database/migrations/operational',
                '--force' => true,
            ]);
            Artisan::call('db:seed', ['--class' => 'Database\\Seeders\\PlatformSeeder']);
            Artisan::call('db:seed', ['--class' => 'Database\\Seeders\\OperationalSeeder']);
            self::$migrated = true;
        }
    }

    public function test_official_migration_paths_are_isolated_from_root_legacy_migrations(): void
    {
        $rootFiles = glob(database_path('migrations/*.php')) ?: [];
        $this->assertCount(0, $rootFiles, 'Root database/migrations/ tidak boleh berisi file migration.');

        $platformFiles = glob(database_path('migrations/platform/*.php')) ?: [];
        $operationalFiles = glob(database_path('migrations/operational/*.php')) ?: [];
        $this->assertCount(4, $platformFiles);
        $this->assertCount(13, $operationalFiles);
    }

    public function test_platform_and_operational_models_use_explicit_connections_independent_of_default(): void
    {
        $originalDefault = DB::getDefaultConnection();

        try {
            // Simulasikan default connection berubah ke 'platform' -> model operational harus tetap memakai 'operational'
            DB::setDefaultConnection('platform');

            $operationalModels = [
                User::class,
                Branch::class,
                Warehouse::class,
                CashRegister::class,
                CashMovement::class,
                GoodsReceipt::class,
                GoodsReceiptItem::class,
                Product::class,
                ProductVariant::class,
                InventoryBalance::class,
                Sale::class,
                SaleItem::class,
                PurchaseOrder::class,
                Expense::class,
            ];

            foreach ($operationalModels as $modelClass) {
                $instance = new $modelClass();
                $this->assertSame(
                    'operational',
                    $instance->getConnectionName(),
                    "{$modelClass} wajib memakai koneksi eksplisit 'operational'."
                );
            }

            // Simulasikan default connection berubah ke 'operational' -> model platform harus tetap memakai 'platform'
            DB::setDefaultConnection('operational');

            $platformModels = [
                PlatformUser::class,
                Tenant::class,
                SubscriptionPlan::class,
                TenantSubscription::class,
            ];

            foreach ($platformModels as $modelClass) {
                $instance = new $modelClass();
                $this->assertSame(
                    'platform',
                    $instance->getConnectionName(),
                    "{$modelClass} wajib memakai koneksi eksplisit 'platform'."
                );
            }
        } finally {
            DB::setDefaultConnection($originalDefault);
        }
    }

    public function test_core_model_relations_and_audit_logger_work_on_split_databases(): void
    {
        $provisioned = app(TenantProvisioningService::class)->registerAndProvision([
            'owner_name' => 'Owner Hardening',
            'store_name' => 'Toko Hardening',
            'email' => 'hardening.' . uniqid() . '@ktipen.test',
            'password' => 'SecretPass123!',
            'plan_code' => 'BUSINESS',
            'start_trial' => true,
        ]);

        $tenant = Tenant::with(['subscriptions.plan'])->find($provisioned['tenant']->id);
        $this->assertNotNull($tenant);
        $this->assertNotEmpty($tenant->subscriptions);
        $this->assertNotNull($tenant->subscriptions->first()->plan);

        $branch = Branch::withoutGlobalScopes()->with('warehouses')->find($provisioned['branch']->id);
        $this->assertNotNull($branch);
        $this->assertGreaterThanOrEqual(1, $branch->warehouses->count());

        // Pastikan TenantAuditLogger menulis ke tabel aktif operational_audit_logs & platform_audit_logs
        TenantAuditLogger::logInternal(
            request: null,
            tenantId: (int) $tenant->id,
            module: 'saas',
            action: 'PHASE4B_AUDIT_CHECK',
            description: 'Verifikasi penulisan audit log operasional.',
            severity: 'info'
        );

        $opLogExists = DB::connection('operational')
            ->table('operational_audit_logs')
            ->where('tenant_id', $tenant->id)
            ->where('action', 'PHASE4B_AUDIT_CHECK')
            ->exists();
        $this->assertTrue($opLogExists);

        TenantAuditLogger::logPlatform(
            request: null,
            tenantId: (int) $tenant->id,
            action: 'PHASE4B_PLATFORM_CHECK',
            description: 'Verifikasi penulisan audit log platform.',
            severity: 'info'
        );

        $platLogExists = DB::connection('platform')
            ->table('platform_audit_logs')
            ->where('tenant_id', $tenant->id)
            ->where('action', 'PHASE4B_PLATFORM_CHECK')
            ->exists();
        $this->assertTrue($platLogExists);
    }

    public function test_platform_audit_logger_records_platform_user_id_only_for_platform_admin(): void
    {
        $provisioned = app(TenantProvisioningService::class)->registerAndProvision([
            'owner_name' => 'Owner Audit',
            'store_name' => 'Toko Audit',
            'email' => 'audit.op.' . uniqid() . '@ktipen.test',
            'password' => 'SecretPass123!',
            'plan_code' => 'FREE',
        ]);
        $tenantId = (int) $provisioned['tenant']->id;
        /** @var User $operationalUser */
        $operationalUser = $provisioned['user'];

        $platformUser = PlatformUser::on('platform')->create([
            'name' => 'Platform Auditor',
            'email' => 'plat.audit.' . uniqid() . '@ktipen.test',
            'password' => Hash::make('SecretPass123!'),
            'role' => 'super_admin',
            'is_active' => true,
        ]);

        // 1. Ketika request berasal dari PlatformUser -> platform_user_id wajib tercatat
        $platformRequest = Request::create('/api/v1/platform/test', 'POST');
        $platformRequest->setUserResolver(static fn () => $platformUser);

        TenantAuditLogger::logPlatform(
            request: $platformRequest,
            tenantId: $tenantId,
            action: 'ADMIN_ACTION_TEST',
            description: 'Aksi oleh administrator platform.',
            severity: 'important'
        );

        $adminLog = DB::connection('platform')
            ->table('platform_audit_logs')
            ->where('tenant_id', $tenantId)
            ->where('action', 'ADMIN_ACTION_TEST')
            ->first();
        $this->assertNotNull($adminLog);
        $this->assertSame((int) $platformUser->id, (int) $adminLog->platform_user_id);

        // 2. Ketika request berasal dari User operasional -> platform_user_id wajib NULL (tidak salah dicatat)
        $operationalRequest = Request::create('/api/v1/saas/test', 'POST');
        $operationalRequest->setUserResolver(static fn () => $operationalUser);

        TenantAuditLogger::logPlatform(
            request: $operationalRequest,
            tenantId: $tenantId,
            action: 'OP_TRIGGERED_PLATFORM_LOG',
            description: 'Event platform yang dipicu pengguna operasional.',
            severity: 'info'
        );

        $opTriggeredLog = DB::connection('platform')
            ->table('platform_audit_logs')
            ->where('tenant_id', $tenantId)
            ->where('action', 'OP_TRIGGERED_PLATFORM_LOG')
            ->first();
        $this->assertNotNull($opTriggeredLog);
        $this->assertNull($opTriggeredLog->platform_user_id);
        $decodedNew = json_decode((string) $opTriggeredLog->new_values, true);
        $this->assertSame((int) $operationalUser->id, (int) ($decodedNew['operational_user_id'] ?? 0));
    }

    public function test_platform_billing_console_and_tenant_subscription_request_work_on_split_db(): void
    {
        $provisioned = app(TenantProvisioningService::class)->registerAndProvision([
            'owner_name' => 'Owner Billing',
            'store_name' => 'Toko Billing',
            'email' => 'billing.op.' . uniqid() . '@ktipen.test',
            'password' => 'SecretPass123!',
            'plan_code' => 'BUSINESS',
            'start_trial' => true,
        ]);
        $tenantId = (int) $provisioned['tenant']->id;
        $branchId = (int) $provisioned['branch']->id;
        $subscriptionId = (int) $provisioned['subscription']->id;
        $ownerToken = $provisioned['user']->createToken('owner-billing', ["tenant:{$tenantId}", 'role:owner'])->plainTextToken;

        $proPlanId = (int) DB::connection('platform')->table('subscription_plans')
            ->where('code', 'PRO')
            ->value('id');

        // 1. Tenant mengajukan permintaan upgrade paket -> membuat support_ticket di platform + operational_audit_logs
        $subReqResponse = $this->withHeaders([
            'Authorization' => "Bearer {$ownerToken}",
            'X-Tenant-Id' => (string) $tenantId,
            'X-Branch-Id' => (string) $branchId,
            'Accept' => 'application/json',
        ])->postJson('/api/v1/saas/subscription-requests', [
            'subscription_plan_id' => $proPlanId,
            'duration_months' => 12,
            'notes' => 'Upgrade tahunan Phase 4C',
        ])->assertStatus(201);

        $ticketRecord = DB::connection('platform')->table('support_tickets')
            ->where('tenant_id', $tenantId)
            ->orderByDesc('id')
            ->first();
        $this->assertNotNull($ticketRecord);
        $this->assertSame(
            $ticketRecord->ticket_code,
            $subReqResponse->json('data.ticket_code'),
            'ticket_code pada respons API harus identik dengan yang tersimpan di support_tickets.'
        );
        $this->assertTrue(
            DB::connection('operational')->table('operational_audit_logs')
                ->where('tenant_id', $tenantId)
                ->where('action', 'SUBSCRIPTION_RENEWAL_REQUESTED')
                ->exists()
        );

        // 2. Platform admin membaca GET /api/v1/platform/billing & konfirmasi langganan
        $platformUser = PlatformUser::on('platform')->create([
            'name' => 'Platform Finance',
            'email' => 'plat.fin.' . uniqid() . '@ktipen.test',
            'password' => Hash::make('SecretPass123!'),
            'role' => 'platform_finance',
            'is_active' => true,
        ]);
        $platToken = $platformUser->createToken('plat-fin', ['platform:access', 'platform:role:platform_finance'])->plainTextToken;

        $this->app['auth']->forgetGuards();
        $this->withHeaders([
            'Authorization' => "Bearer {$platToken}",
            'Accept' => 'application/json',
        ])->getJson('/api/v1/platform/billing')
            ->assertStatus(200)
            ->assertJsonFragment(['tenant_id' => $tenantId]);

        $this->withHeaders([
            'Authorization' => "Bearer {$platToken}",
            'Accept' => 'application/json',
        ])->postJson("/api/v1/platform/billing/{$subscriptionId}/confirm")
            ->assertStatus(200)
            ->assertJsonPath('data.status', 'active');

        $updatedSub = DB::connection('platform')->table('tenant_subscriptions')->where('id', $subscriptionId)->first();
        $this->assertSame('active', $updatedSub->status);
        $this->assertNotNull($updatedSub->ends_at);
    }

    public function test_foreign_key_restrict_and_soft_delete_preserve_transaction_and_billing_history(): void
    {
        $provisioned = app(TenantProvisioningService::class)->registerAndProvision([
            'owner_name' => 'Owner FK',
            'store_name' => 'Toko FK',
            'email' => 'fk.op.' . uniqid() . '@ktipen.test',
            'password' => 'SecretPass123!',
            'plan_code' => 'PRO',
        ]);
        $tenantId = (int) $provisioned['tenant']->id;
        $branchId = (int) $provisioned['branch']->id;
        $whId = (int) $provisioned['warehouse']->id;
        $userId = (int) $provisioned['user']->id;

        // Buat 1 transaksi penjualan pada branch & warehouse tersebut
        DB::connection('operational')->table('sales')->insert([
            'tenant_id' => $tenantId,
            'branch_id' => $branchId,
            'warehouse_id' => $whId,
            'user_id' => $userId,
            'invoice_number' => 'INV-FK-' . uniqid(),
            'subtotal' => 10000,
            'grand_total' => 10000,
            'paid_amount' => 10000,
            'payment_status' => 'paid',
            'status' => 'completed',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // Penghapusan fisik branch yang sudah memiliki transaksi wajib ditolak FK RESTRICT
        $threwRestrict = false;
        try {
            DB::connection('operational')->table('branches')->where('id', $branchId)->delete();
        } catch (\Illuminate\Database\QueryException) {
            $threwRestrict = true;
        }
        $this->assertTrue($threwRestrict, 'Penghapusan fisik branch yang sudah memiliki transaksi wajib ditolak FK.');

        // Soft delete pada Tenant tidak memicu cascade hapus tenant_subscriptions
        $tenantModel = Tenant::findOrFail($tenantId);
        $tenantModel->delete();
        $this->assertTrue(
            DB::connection('platform')->table('tenant_subscriptions')->where('tenant_id', $tenantId)->exists()
        );
    }

    public function test_platform_admin_can_create_and_update_tenant_subscription_on_split_db(): void
    {
        $provisioned = app(TenantProvisioningService::class)->registerAndProvision([
            'owner_name' => 'Owner Sub Test',
            'store_name' => 'Toko Sub Test',
            'email' => 'sub.op.' . uniqid() . '@ktipen.test',
            'password' => 'SecretPass123!',
            'plan_code' => 'FREE',
            'start_trial' => false,
        ]);
        $tenantId = (int) $provisioned['tenant']->id;
        $branchCountBefore = DB::connection('operational')->table('branches')->where('tenant_id', $tenantId)->count();
        $userCountBefore = DB::connection('operational')->table('users')->count();

        // Hapus subscription awal untuk menguji skenario tenant belum memiliki subscription
        DB::connection('platform')->table('tenant_subscriptions')->where('tenant_id', $tenantId)->delete();

        $platformUser = PlatformUser::on('platform')->create([
            'name' => 'Super Admin Sub',
            'email' => 'super.sub.' . uniqid() . '@ktipen.test',
            'password' => Hash::make('SecretPass123!'),
            'role' => 'super_admin',
            'is_active' => true,
        ]);
        $platToken = $platformUser->createToken('super-sub', ['platform:access', 'platform:role:super_admin'])->plainTextToken;

        $proPlanId = (int) DB::connection('platform')->table('subscription_plans')->where('code', 'PRO')->value('id');
        $businessPlanId = (int) DB::connection('platform')->table('subscription_plans')->where('code', 'BUSINESS')->value('id');

        $entitlementService = app(\App\Modules\SaaS\Application\Services\TenantEntitlementService::class);
        $entitlementService->forgetCache($tenantId);

        // Skenario 1: Membuat subscription ketika tenant belum memiliki subscription (status = trial)
        $this->app['auth']->forgetGuards();
        $this->withHeaders([
            'Authorization' => "Bearer {$platToken}",
            'Accept' => 'application/json',
        ])->postJson("/api/v1/platform/tenants/{$tenantId}/subscription", [
            'subscription_plan_id' => $proPlanId,
            'status' => 'trial',
            'duration_months' => 1,
            'notes' => 'Aktivasi trial dari konsol',
        ])->assertStatus(200);

        $createdSub = DB::connection('platform')->table('tenant_subscriptions')
            ->where('tenant_id', $tenantId)
            ->first();
        $this->assertNotNull($createdSub);
        $this->assertSame($proPlanId, (int) $createdSub->subscription_plan_id);
        $this->assertSame('trial', $createdSub->status);
        $this->assertNotNull($createdSub->starts_at);
        $this->assertNotNull($createdSub->ends_at);
        $this->assertNotNull($createdSub->trial_ends_at);

        // Hangatkan cache entitlement agar perubahan berikutnya terverifikasi membatalkan cache
        $cachedBeforeUpdate = $entitlementService->getEffectiveEntitlements($tenantId);
        $this->assertSame('PRO', $cachedBeforeUpdate['plan_code'] ?? null);

        // Skenario 2: Memperbarui subscription yang sudah ada (status = active -> BUSINESS)
        $this->withHeaders([
            'Authorization' => "Bearer {$platToken}",
            'Accept' => 'application/json',
        ])->postJson("/api/v1/platform/tenants/{$tenantId}/subscription", [
            'subscription_plan_id' => $businessPlanId,
            'status' => 'active',
            'duration_months' => 12,
            'notes' => 'Upgrade ke BUSINESS tahunan',
        ])->assertStatus(200);

        $updatedSub = DB::connection('platform')->table('tenant_subscriptions')
            ->where('id', $createdSub->id)
            ->first();
        $this->assertNotNull($updatedSub);
        $this->assertSame($businessPlanId, (int) $updatedSub->subscription_plan_id);
        $this->assertSame('active', $updatedSub->status);
        $this->assertNotNull($updatedSub->starts_at);
        $this->assertNotNull($updatedSub->ends_at);
        $this->assertSame($createdSub->trial_ends_at, $updatedSub->trial_ends_at);

        // Pastikan cache entitlement ter-invalidate sehingga membaca paket BUSINESS terbaru
        $cachedAfterUpdate = $entitlementService->getEffectiveEntitlements($tenantId);
        $this->assertSame('BUSINESS', $cachedAfterUpdate['plan_code'] ?? null);

        // Pastikan data operasional tidak berubah akibat pembaruan subscription
        $this->assertSame($branchCountBefore, DB::connection('operational')->table('branches')->where('tenant_id', $tenantId)->count());
        $this->assertSame($userCountBefore, DB::connection('operational')->table('users')->count());
    }

    public function test_platform_console_endpoints_work_on_split_db(): void
    {
        $provisioned = app(TenantProvisioningService::class)->registerAndProvision([
            'owner_name' => 'Owner Console',
            'store_name' => 'Toko Console',
            'email' => 'console.op.' . uniqid() . '@ktipen.test',
            'password' => 'SecretPass123!',
            'plan_code' => 'PRO',
        ]);
        $tenantId = (int) $provisioned['tenant']->id;

        $superAdmin = PlatformUser::on('platform')->create([
            'name' => 'Super Admin Console',
            'email' => 'super.console.' . uniqid() . '@ktipen.test',
            'password' => Hash::make('SecretPass123!'),
            'role' => 'super_admin',
            'is_active' => true,
        ]);
        $token = $superAdmin->createToken('super-console', ['platform:access', 'platform:role:super_admin'])->plainTextToken;
        $headers = [
            'Authorization' => "Bearer {$token}",
            'Accept' => 'application/json',
        ];

        $this->app['auth']->forgetGuards();

        // Overview & Health
        $this->withHeaders($headers)->getJson('/api/v1/platform/overview')->assertStatus(200);
        $this->withHeaders($headers)->getJson('/api/v1/platform/health')->assertStatus(200);

        // Tickets (support_tickets on platform DB)
        $ticketCreate = $this->withHeaders($headers)->postJson('/api/v1/platform/tickets', [
            'tenant_id' => $tenantId,
            'subject' => 'Kendala Printer Kasir',
            'description' => 'Butuh panduan koneksi printer 58mm.',
            'priority' => 'normal',
            'assigned_to_user_id' => $superAdmin->id,
        ])->assertStatus(201);
        $ticketId = (int) $ticketCreate->json('data.id');
        $this->withHeaders($headers)->getJson('/api/v1/platform/tickets')
            ->assertStatus(200)
            ->assertJsonFragment(['id' => $ticketId]);
        $this->withHeaders($headers)->postJson("/api/v1/platform/tickets/{$ticketId}/status", [
            'status' => 'in_progress',
            'follow_up_note' => 'Sedang dicek tim support.',
        ])->assertStatus(200);

        // Announcements (platform_settings on platform DB)
        $annCreate = $this->withHeaders($headers)->postJson('/api/v1/platform/announcements', [
            'title' => 'Pemeliharaan Terjadwal',
            'message' => 'Maintenance sistem pukul 23:00 WIB.',
            'level' => 'info',
        ])->assertStatus(201);
        $annId = (int) $annCreate->json('data.id');
        $this->withHeaders($headers)->getJson('/api/v1/platform/announcements')
            ->assertStatus(200)
            ->assertJsonFragment(['id' => $annId]);
        $this->withHeaders($headers)->postJson("/api/v1/platform/announcements/{$annId}/toggle")
            ->assertStatus(200)
            ->assertJsonPath('data.is_active', false);

        // Team (platform_users on platform DB)
        $this->withHeaders($headers)->getJson('/api/v1/platform/team')
            ->assertStatus(200)
            ->assertJsonFragment(['email' => $superAdmin->email]);
        $this->withHeaders($headers)->postJson('/api/v1/platform/team', [
            'name' => 'Support Baru',
            'email' => 'support.new.' . uniqid() . '@ktipen.test',
            'password' => 'SecretPass123!',
            'role' => 'platform_support',
        ])->assertStatus(201);

        // Store Plan (subscription_plans on platform DB)
        $this->withHeaders($headers)->postJson('/api/v1/platform/plans', [
            'code' => 'CUSTOM_' . strtoupper(substr(uniqid(), -4)),
            'name' => 'Custom Plan',
            'price_monthly' => 99000,
            'max_branches' => 2,
            'max_cashiers' => 4,
        ])->assertStatus(201);
    }

    public function test_platform_team_role_member_and_delete_protections_on_split_db(): void
    {
        // Pastikan hanya ada 1 super_admin aktif untuk menguji perlindungan Super Admin terakhir
        DB::connection('platform')->table('platform_users')
            ->where('role', 'super_admin')
            ->update(['is_active' => false]);

        $superAdmin = PlatformUser::on('platform')->create([
            'name' => 'Sole Super Admin',
            'email' => 'sole.super.' . uniqid() . '@ktipen.test',
            'password' => Hash::make('SecretPass123!'),
            'role' => 'super_admin',
            'is_active' => true,
        ]);
        $supportStaff = PlatformUser::on('platform')->create([
            'name' => 'Support Staff',
            'email' => 'support.staff.' . uniqid() . '@ktipen.test',
            'password' => Hash::make('SecretPass123!'),
            'role' => 'platform_support',
            'is_active' => true,
        ]);

        $superToken = $superAdmin->createToken('sole-super', ['platform:access', 'platform:role:super_admin'])->plainTextToken;
        $supportStaff->createToken('support-session', ['platform:access', 'platform:role:platform_support']);

        $opUsersCountBefore = DB::connection('operational')->table('users')->count();
        $headers = [
            'Authorization' => "Bearer {$superToken}",
            'Accept' => 'application/json',
        ];
        $this->app['auth']->forgetGuards();

        // A. updateTeamRole
        // 1. 404 untuk ID tidak ditemukan
        $this->withHeaders($headers)
            ->postJson('/api/v1/platform/team/999999/role', ['role' => 'platform_finance'])
            ->assertStatus(404);

        // 2. Tidak dapat menurunkan role diri sendiri / Super Admin terakhir -> 422
        $this->withHeaders($headers)
            ->postJson("/api/v1/platform/team/{$superAdmin->id}/role", ['role' => 'platform_support'])
            ->assertStatus(422);

        // 3. Berhasil mengubah role anggota tim biasa & mencabut token platform target
        $this->assertSame(
            1,
            DB::connection('platform')->table('platform_personal_access_tokens')->where('tokenable_id', $supportStaff->id)->count()
        );
        $this->withHeaders($headers)
            ->postJson("/api/v1/platform/team/{$supportStaff->id}/role", ['role' => 'platform_finance'])
            ->assertStatus(200)
            ->assertJsonPath('data.role', 'platform_finance');

        $this->assertSame(
            'platform_finance',
            DB::connection('platform')->table('platform_users')->where('id', $supportStaff->id)->value('role')
        );
        $this->assertSame(
            0,
            DB::connection('platform')->table('platform_personal_access_tokens')->where('tokenable_id', $supportStaff->id)->count()
        );
        $this->assertTrue(
            DB::connection('platform')->table('platform_audit_logs')
                ->where('action', 'PLATFORM_STAFF_ROLE_UPDATED')
                ->exists()
        );

        // B. updateTeamMember
        // 1. Super Admin terakhir tetap terlindungi dari penurunan role / penonaktifan -> 422
        $this->withHeaders($headers)
            ->putJson("/api/v1/platform/team/{$superAdmin->id}", [
                'name' => $superAdmin->name,
                'email' => $superAdmin->email,
                'role' => 'platform_support',
                'status' => 'active',
            ])->assertStatus(422);

        // 2. Berhasil mengubah data anggota & mencabut token saat role/status berubah
        $supportStaff->createToken('support-session-2', ['platform:access', 'platform:role:platform_finance']);
        $this->withHeaders($headers)
            ->putJson("/api/v1/platform/team/{$supportStaff->id}", [
                'name' => 'Support Updated',
                'email' => $supportStaff->email,
                'role' => 'platform_support',
                'status' => 'active',
            ])->assertStatus(200);
        $this->assertSame(
            0,
            DB::connection('platform')->table('platform_personal_access_tokens')->where('tokenable_id', $supportStaff->id)->count()
        );

        // C. deleteTeamMember
        // 1. Akun yang sedang digunakan / Super Admin terakhir tidak dapat menonaktifkan dirinya sendiri -> 422
        $this->withHeaders($headers)
            ->deleteJson("/api/v1/platform/team/{$superAdmin->id}")
            ->assertStatus(422);

        // 2. Buat Super Admin kedua untuk memastikan Super Admin terakhir tetap terlindungi meski bukan diri sendiri
        $secondSuper = PlatformUser::on('platform')->create([
            'name' => 'Second Super Admin',
            'email' => 'second.super.' . uniqid() . '@ktipen.test',
            'password' => Hash::make('SecretPass123!'),
            'role' => 'super_admin',
            'is_active' => true,
        ]);
        $secondToken = $secondSuper->createToken('second-super', ['platform:access', 'platform:role:super_admin'])->plainTextToken;
        $secondHeaders = [
            'Authorization' => "Bearer {$secondToken}",
            'Accept' => 'application/json',
        ];
        // Nonaktifkan secondSuper oleh superAdmin -> berhasil karena superAdmin masih aktif
        $this->withHeaders($headers)->deleteJson("/api/v1/platform/team/{$secondSuper->id}")->assertStatus(200);
        // Sekarang superAdmin adalah satu-satunya Super Admin aktif; jika ada admin lain mencoba menonaktifkan superAdmin via deleteTeamMember?
        // Uji anggota biasa dinonaktifkan & tokennya dicabut
        $supportStaff->createToken('support-session-3', ['platform:access', 'platform:role:platform_support']);
        $this->withHeaders($headers)
            ->deleteJson("/api/v1/platform/team/{$supportStaff->id}")
            ->assertStatus(200)
            ->assertJsonPath('data.status', 'inactive');
        $this->assertFalse((bool) DB::connection('platform')->table('platform_users')->where('id', $supportStaff->id)->value('is_active'));
        $this->assertSame(
            0,
            DB::connection('platform')->table('platform_personal_access_tokens')->where('tokenable_id', $supportStaff->id)->count()
        );
        // Pastikan secondHeaders tidak lagi bisa mengakses setelah dinonaktifkan (token dicabut)
        $this->assertSame(
            0,
            DB::connection('platform')->table('platform_personal_access_tokens')->where('tokenable_id', $secondSuper->id)->count()
        );
        unset($secondHeaders);

        // Pastikan tidak ada perubahan pada database operational
        $this->assertSame($opUsersCountBefore, DB::connection('operational')->table('users')->count());
    }

    public function test_platform_update_ticket_status_returns_404_when_missing_on_split_db(): void
    {
        $provisioned = app(TenantProvisioningService::class)->registerAndProvision([
            'owner_name' => 'Owner Ticket 404',
            'store_name' => 'Toko Ticket 404',
            'email' => 'tkt404.op.' . uniqid() . '@ktipen.test',
            'password' => 'SecretPass123!',
            'plan_code' => 'PRO',
        ]);
        $tenantId = (int) $provisioned['tenant']->id;

        $superAdmin = PlatformUser::on('platform')->create([
            'name' => 'Ticket Admin',
            'email' => 'ticket.admin.' . uniqid() . '@ktipen.test',
            'password' => Hash::make('SecretPass123!'),
            'role' => 'super_admin',
            'is_active' => true,
        ]);
        $token = $superAdmin->createToken('tkt-admin', ['platform:access', 'platform:role:super_admin'])->plainTextToken;
        $headers = [
            'Authorization' => "Bearer {$token}",
            'Accept' => 'application/json',
        ];
        $this->app['auth']->forgetGuards();

        // 1. ID tiket tidak ada -> HTTP 404
        $this->withHeaders($headers)
            ->postJson('/api/v1/platform/tickets/999999/status', [
                'status' => 'resolved',
                'follow_up_note' => 'Tidak ada tiket',
            ])->assertStatus(404);

        // 2. Tiket yang ada berhasil diperbarui & tersimpan di database platform
        $createRes = $this->withHeaders($headers)->postJson('/api/v1/platform/tickets', [
            'tenant_id' => $tenantId,
            'subject' => 'Butuh Bantuan Shift',
            'description' => 'Kasir tidak bisa tutup shift.',
            'priority' => 'high',
        ])->assertStatus(201);
        $ticketId = (int) $createRes->json('data.id');

        $this->withHeaders($headers)
            ->postJson("/api/v1/platform/tickets/{$ticketId}/status", [
                'status' => 'resolved',
                'assigned_to_user_id' => $superAdmin->id,
                'follow_up_note' => 'Sudah diselesaikan.',
            ])->assertStatus(200)
            ->assertJsonPath('data.status', 'resolved');

        $ticketRow = DB::connection('platform')->table('support_tickets')->where('id', $ticketId)->first();
        $this->assertNotNull($ticketRow);
        $this->assertSame('resolved', $ticketRow->status);
        $this->assertSame('Sudah diselesaikan.', $ticketRow->follow_up_note);
    }
}
