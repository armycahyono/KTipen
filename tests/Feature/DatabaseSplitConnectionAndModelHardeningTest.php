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
        $this->withHeaders([
            'Authorization' => "Bearer {$ownerToken}",
            'X-Tenant-Id' => (string) $tenantId,
            'X-Branch-Id' => (string) $branchId,
            'Accept' => 'application/json',
        ])->postJson('/api/v1/saas/subscription-requests', [
            'subscription_plan_id' => $proPlanId,
            'duration_months' => 12,
            'notes' => 'Upgrade tahunan Phase 4C',
        ])->assertStatus(201);

        $this->assertTrue(
            DB::connection('platform')->table('support_tickets')->where('tenant_id', $tenantId)->exists()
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
}
