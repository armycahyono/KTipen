<?php

namespace Tests\Feature;

use App\Core\Authorization\PermissionService;
use App\Core\Database\OperationalLock;
use App\Modules\SaaS\Application\Services\TenantProvisioningService;
use App\Modules\SaaS\Domain\Models\SubscriptionPlan;
use Database\Seeders\OperationalSeeder;
use Database\Seeders\PlatformSeeder;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use PDO;
use RuntimeException;
use Tests\TestCase;

class Phase61SecurityVerificationTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->assertSame('ktipen_platform_test', config('database.connections.platform.database'));
        $this->assertSame('ktipen_operational_test', config('database.connections.operational.database'));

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

        (new PlatformSeeder())->run();
        (new OperationalSeeder())->run();
    }

    public function test_role_and_permission_isolation_between_tenants_and_owner_protection(): void
    {
        $prov = app(TenantProvisioningService::class);
        $a = $prov->registerAndProvision([
            'owner_name' => 'Owner A',
            'store_name' => 'Toko A',
            'email' => 'ownera.sec@ktipen.test',
            'password' => 'OwnerPass123!',
        ]);
        $b = $prov->registerAndProvision([
            'owner_name' => 'Owner B',
            'store_name' => 'Toko B',
            'email' => 'ownerb.sec@ktipen.test',
            'password' => 'OwnerPass123!',
        ]);

        $tenantA = (int) $a['tenant']->id;
        $tenantB = (int) $b['tenant']->id;
        $ownerAToken = $a['user']->createToken('ownerA')->plainTextToken;
        $ownerBToken = $b['user']->createToken('ownerB')->plainTextToken;

        // 1. Tenant A dan Tenant B masing-masing membuat karyawan Admin
        $adminAId = (int) $this->withToken($ownerAToken)
            ->withHeaders(['X-Tenant-ID' => (string) $tenantA])
            ->postJson('/api/v1/employees', [
                'name' => 'Admin A',
                'email' => 'admina.sec@ktipen.test',
                'password' => 'AdminPass123!',
                'role' => 'admin',
                'branch_ids' => [(int) $a['branch']->id],
                'warehouse_ids' => [(int) $a['warehouse']->id],
            ])
            ->assertStatus(201)
            ->json('data.id');

        auth()->forgetGuards();
        $adminBId = (int) $this->withToken($ownerBToken)
            ->withHeaders(['X-Tenant-ID' => (string) $tenantB])
            ->postJson('/api/v1/employees', [
                'name' => 'Admin B',
                'email' => 'adminb.sec@ktipen.test',
                'password' => 'AdminPass123!',
                'role' => 'admin',
                'branch_ids' => [(int) $b['branch']->id],
                'warehouse_ids' => [(int) $b['warehouse']->id],
            ])
            ->assertStatus(201)
            ->json('data.id');

        $permService = app(PermissionService::class);

        // Sebelum kustomisasi: Admin A dan Admin B sama-sama punya expenses.manage & reporting.view
        $ctxABefore = $permService->resolveAccessContext($adminAId, $tenantA);
        $ctxBBefore = $permService->resolveAccessContext($adminBId, $tenantB);
        $this->assertTrue($ctxABefore->hasPermission('expenses.manage'));
        $this->assertTrue($ctxBBefore->hasPermission('expenses.manage'));

        // Ambil system admin role ID
        $sysAdminRoleId = (int) DB::connection('operational')->table('roles')
            ->whereNull('tenant_id')
            ->where('name', 'admin')
            ->value('id');
        $sysAdminPermCountBefore = DB::connection('operational')->table('role_permissions')
            ->where('role_id', $sysAdminRoleId)
            ->count();

        // 2. Tenant A mengubah permission role Admin menjadi hanya ['pos.checkout', 'branches.view']
        auth()->forgetGuards();
        $this->withToken($ownerAToken)
            ->withHeaders(['X-Tenant-ID' => (string) $tenantA])
            ->putJson("/api/v1/roles/{$sysAdminRoleId}/permissions", [
                'permissions' => ['pos.checkout', 'branches.view'],
            ])
            ->assertStatus(200)
            ->assertJsonPath('data.permissions', ['branches.view', 'pos.checkout']);

        // 3. Template global sistem TIDAK berubah sama sekali
        $sysAdminPermCountAfter = DB::connection('operational')->table('role_permissions')
            ->where('role_id', $sysAdminRoleId)
            ->count();
        $this->assertSame($sysAdminPermCountBefore, $sysAdminPermCountAfter);

        // 4. Tenant A & Tenant B memiliki hasil authorization independen
        $ctxAAfter = $permService->resolveAccessContext($adminAId, $tenantA);
        $ctxBAfter = $permService->resolveAccessContext($adminBId, $tenantB);
        $this->assertTrue($ctxAAfter->hasPermission('pos.checkout'));
        $this->assertTrue($ctxAAfter->hasPermission('branches.view'));
        $this->assertFalse($ctxAAfter->hasPermission('expenses.manage'));
        $this->assertFalse($ctxAAfter->hasPermission('reporting.view'));

        $this->assertTrue($ctxBAfter->hasPermission('expenses.manage'));
        $this->assertTrue($ctxBAfter->hasPermission('reporting.view'));

        // Tenant B tidak boleh mengakses role_id kustom milik Tenant A (404)
        $tenantACustomRoleId = (int) DB::connection('operational')->table('roles')
            ->where('tenant_id', $tenantA)
            ->where('name', 'admin')
            ->value('id');
        $this->assertGreaterThan(0, $tenantACustomRoleId);

        auth()->forgetGuards();
        $this->withToken($ownerBToken)
            ->withHeaders(['X-Tenant-ID' => (string) $tenantB])
            ->getJson("/api/v1/roles/{$tenantACustomRoleId}")
            ->assertStatus(404);

        // 5. Owner A tetap memiliki kontrol penuh meskipun role Admin dibatasi
        $ownerACtx = $permService->resolveAccessContext((int) $a['user']->id, $tenantA);
        $this->assertTrue($ownerACtx->isOwner);
        $this->assertTrue($ownerACtx->hasPermission('expenses.manage'));
        $this->assertTrue($ownerACtx->hasPermission('roles.manage'));

        // 6 & 7. Admin A tidak dapat mengubah role Owner A maupun menaikkan role dirinya sendiri
        auth()->forgetGuards();
        $adminAToken = $this->postJson('/api/v1/auth/login', [
            'email' => 'admina.sec@ktipen.test',
            'password' => 'AdminPass123!',
        ])->assertStatus(200)->json('data.token');

        auth()->forgetGuards();
        $this->withToken($adminAToken)
            ->withHeaders(['X-Tenant-ID' => (string) $tenantA])
            ->patchJson("/api/v1/employees/{$a['user']->id}/role", ['role' => 'cashier'])
            ->assertStatus(403);

        auth()->forgetGuards();
        $this->withToken($adminAToken)
            ->withHeaders(['X-Tenant-ID' => (string) $tenantA])
            ->patchJson("/api/v1/employees/{$adminAId}/role", ['role' => 'owner'])
            ->assertStatus(403);
    }

    public function test_operational_lock_is_atomic_fail_closed_and_prevents_concurrent_capacity_overflow(): void
    {
        // 1. Verifikasi lock fail-closed lintas sesi koneksi MySQL terpisah
        $host = config('database.connections.operational.host');
        $port = config('database.connections.operational.port');
        $dbName = config('database.connections.operational.database');
        $user = config('database.connections.operational.username');
        $pass = config('database.connections.operational.password');

        $externalPdo = new PDO("mysql:host={$host};port={$port};dbname={$dbName}", $user, $pass);
        $lockName = 'ktipen_cap_test_lock_' . uniqid();
        $acquired = (int) $externalPdo->query("SELECT GET_LOCK('{$lockName}', 2)")->fetchColumn();
        $this->assertSame(1, $acquired);

        // Selama sesi eksternal memegang lock, OperationalLock dengan timeout 0 HARUS gagal (fail-closed)
        $failedClosed = false;
        try {
            OperationalLock::run($lockName, fn () => 'should-not-run', 0);
        } catch (RuntimeException) {
            $failedClosed = true;
        }
        $this->assertTrue($failedClosed, 'OperationalLock tidak boleh melewati lock ketika gagal diperoleh.');

        // Lepaskan lock dari sesi eksternal -> kini OperationalLock harus berhasil dan melepaskan kembali
        $externalPdo->query("SELECT RELEASE_LOCK('{$lockName}')");
        $val = OperationalLock::run($lockName, fn () => 'acquired-ok', 2);
        $this->assertSame('acquired-ok', $val);

        // Pastikan lock sudah dilepaskan setelah callback selesai (sesi eksternal bisa mengambilnya langsung)
        $reacquired = (int) $externalPdo->query("SELECT GET_LOCK('{$lockName}', 0)")->fetchColumn();
        $this->assertSame(1, $reacquired);
        $externalPdo->query("SELECT RELEASE_LOCK('{$lockName}')");

        // 2. Uji 2 proses PHP paralel (concurrent) mencoba membuat cabang terakhir saat max_branches = 2
        $prov = app(TenantProvisioningService::class);
        $res = $prov->registerAndProvision([
            'owner_name' => 'Owner Concurrency',
            'store_name' => 'Toko Concurrency',
            'email' => 'conc@ktipen.test',
            'password' => 'ConcPass123!',
            'plan_code' => 'FREE',
        ]);
        $tenantId = (int) $res['tenant']->id;
        $ownerId = (int) $res['user']->id;

        SubscriptionPlan::on('platform')->where('code', 'FREE')->update([
            'limits' => ['max_branches' => 2],
        ]);

        // Jalankan 2 worker PHP bersamaan yang sama-sama memanggil BranchService::create() pada ktipen_*_test
        $workerScript = base_path('bootstrap/app.php');
        $inline = sprintf(
            'require %s; $app = require %s; $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap(); '
            . 'config(["database.connections.platform.database" => "ktipen_platform_test", "database.connections.operational.database" => "ktipen_operational_test"]); '
            . 'Illuminate\Support\Facades\DB::purge("platform"); Illuminate\Support\Facades\DB::purge("operational"); '
            . '$u = App\Models\User::on("operational")->findOrFail(%d); '
            . 'try { app(App\Modules\Branch\Application\Services\BranchService::class)->create(%d, $u, ["name" => "Cabang Paralel " . getmypid()]); echo "CREATED"; } '
            . 'catch (Illuminate\Validation\ValidationException $e) { echo "CAPACITY_REJECTED"; } '
            . 'catch (Throwable $e) { echo "ERR:" . $e->getMessage(); }',
            var_export(base_path('vendor/autoload.php'), true),
            var_export($workerScript, true),
            $ownerId,
            $tenantId
        );

        $cmd = [PHP_BINARY, '-r', $inline];
        $descriptors = [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']];
        $p1 = proc_open($cmd, $descriptors, $pipes1, base_path());
        $p2 = proc_open($cmd, $descriptors, $pipes2, base_path());

        $out1 = stream_get_contents($pipes1[1]);
        $out2 = stream_get_contents($pipes2[1]);
        fclose($pipes1[0]); fclose($pipes1[1]); fclose($pipes1[2]);
        fclose($pipes2[0]); fclose($pipes2[1]); fclose($pipes2[2]);
        proc_close($p1);
        proc_close($p2);

        $results = [trim((string) $out1), trim((string) $out2)];
        sort($results);

        $this->assertSame(['CAPACITY_REJECTED', 'CREATED'], $results, 'Tepat 1 dari 2 proses paralel harus berhasil dan 1 ditolak oleh kapasitas.');

        $activeBranches = (int) DB::connection('operational')->table('branches')
            ->where('tenant_id', $tenantId)
            ->where('status', 'active')
            ->whereNull('deleted_at')
            ->count();
        $this->assertSame(2, $activeBranches, 'Jumlah cabang aktif tidak boleh melebihi kapasitas paket (2).');
    }
}
