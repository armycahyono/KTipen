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
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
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
}
