<?php

namespace Tests\Feature;

use App\Modules\SaaS\Application\Services\TenantProvisioningService;
use App\Modules\SaaS\Domain\Models\SubscriptionPlan;
use Database\Seeders\OperationalSeeder;
use Database\Seeders\PlatformSeeder;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class Phase6OrganizationManagementTest extends TestCase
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

    public function test_branch_warehouse_3x3_shared_warehouse_and_default_rules(): void
    {
        $prov = app(TenantProvisioningService::class);
        $res = $prov->registerAndProvision([
            'owner_name' => 'Owner Multi',
            'store_name' => 'Toko Multi Cabang',
            'email' => 'owner.multi@ktipen.test',
            'password' => 'OwnerPass123!',
        ]);
        $tenantId = (int) $res['tenant']->id;
        $ownerToken = $res['user']->createToken('owner')->plainTextToken;
        $branchA = (int) $res['branch']->id; // Cabang A (default)
        $whCentral = (int) $res['warehouse']->id; // Gudang Pusat (default)

        // 1. Duplikasi kode cabang ditolak (422)
        $this->withToken($ownerToken)
            ->withHeaders(['X-Tenant-ID' => (string) $tenantId])
            ->postJson('/api/v1/branches', ['code' => 'BR-01', 'name' => 'Duplikat'])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['code']);

        // 2. Buat Cabang B & Cabang C; semua dilayani Gudang Pusat (Shared Warehouse A, B, C)
        $branchB = (int) $this->withToken($ownerToken)
            ->withHeaders(['X-Tenant-ID' => (string) $tenantId])
            ->postJson('/api/v1/branches', ['name' => 'Cabang B', 'warehouse_ids' => [$whCentral]])
            ->assertStatus(201)
            ->json('data.id');

        $branchC = (int) $this->withToken($ownerToken)
            ->withHeaders(['X-Tenant-ID' => (string) $tenantId])
            ->postJson('/api/v1/branches', ['name' => 'Cabang C', 'warehouse_ids' => [$whCentral]])
            ->assertStatus(201)
            ->json('data.id');

        // 3. Buat Gudang Cabang A (melayani A saja) & Gudang Cabang B (melayani B saja)
        $whA = (int) $this->withToken($ownerToken)
            ->withHeaders(['X-Tenant-ID' => (string) $tenantId])
            ->postJson('/api/v1/warehouses', ['name' => 'Gudang Cabang A', 'type' => 'branch', 'branch_ids' => [$branchA]])
            ->assertStatus(201)
            ->json('data.id');

        $whB = (int) $this->withToken($ownerToken)
            ->withHeaders(['X-Tenant-ID' => (string) $tenantId])
            ->postJson('/api/v1/warehouses', ['name' => 'Gudang Cabang B', 'type' => 'branch', 'branch_ids' => [$branchB]])
            ->assertStatus(201)
            ->json('data.id');

        // 4. Verifikasi Gudang Pusat melayani 3 cabang (A, B, C) via GET /warehouses/{id}/branches
        $centralBranches = $this->withToken($ownerToken)
            ->withHeaders(['X-Tenant-ID' => (string) $tenantId])
            ->getJson("/api/v1/warehouses/{$whCentral}/branches")
            ->assertStatus(200)
            ->json('data');
        $this->assertCount(3, $centralBranches);

        // Verifikasi Cabang A memiliki 2 gudang (Gudang Pusat + Gudang Cabang A) via GET /branches/{id}/warehouses
        $branchAWarehouses = $this->withToken($ownerToken)
            ->withHeaders(['X-Tenant-ID' => (string) $tenantId])
            ->getJson("/api/v1/branches/{$branchA}/warehouses")
            ->assertStatus(200)
            ->json('data');
        $this->assertCount(2, $branchAWarehouses);

        // 5. Tidak boleh menonaktifkan cabang utama / gudang utama sebelum ada pengganti!
        $this->withToken($ownerToken)
            ->withHeaders(['X-Tenant-ID' => (string) $tenantId])
            ->patchJson("/api/v1/branches/{$branchA}/status", ['status' => 'inactive'])
            ->assertStatus(422);

        $this->withToken($ownerToken)
            ->withHeaders(['X-Tenant-ID' => (string) $tenantId])
            ->patchJson("/api/v1/warehouses/{$whCentral}/status", ['status' => 'inactive'])
            ->assertStatus(422);

        // 6. Ganti default branch ke B & default warehouse ke whB, lalu nonaktifkan branch C & whA
        $this->withToken($ownerToken)
            ->withHeaders(['X-Tenant-ID' => (string) $tenantId])
            ->patchJson("/api/v1/branches/{$branchB}/default")
            ->assertStatus(200)
            ->assertJsonPath('data.is_default', true);

        $this->withToken($ownerToken)
            ->withHeaders(['X-Tenant-ID' => (string) $tenantId])
            ->patchJson("/api/v1/warehouses/{$whB}/default")
            ->assertStatus(200)
            ->assertJsonPath('data.is_default', true);

        $this->withToken($ownerToken)
            ->withHeaders(['X-Tenant-ID' => (string) $tenantId])
            ->patchJson("/api/v1/branches/{$branchC}/status", ['status' => 'inactive'])
            ->assertStatus(200)
            ->assertJsonPath('data.status', 'inactive');

        // Sinkronisasi relasi cabang dari sisi gudang (PUT /warehouses/{id}/branches)
        $this->withToken($ownerToken)
            ->withHeaders(['X-Tenant-ID' => (string) $tenantId])
            ->putJson("/api/v1/warehouses/{$whA}/branches", ['branch_ids' => [$branchA, $branchB]])
            ->assertStatus(200)
            ->assertJsonPath('data.is_shared', true);

        // Pencarian cabang & informasi employees_count
        $this->withToken($ownerToken)
            ->withHeaders(['X-Tenant-ID' => (string) $tenantId])
            ->getJson('/api/v1/branches?search=Cabang%20B')
            ->assertStatus(200)
            ->assertJsonPath('data.0.name', 'Cabang B');
    }

    public function test_employee_roles_permissions_reset_password_and_default_deny_access(): void
    {
        $prov = app(TenantProvisioningService::class);
        $res = $prov->registerAndProvision([
            'owner_name' => 'Owner Org',
            'store_name' => 'Toko Organisasi',
            'email' => 'owner.org@ktipen.test',
            'password' => 'OwnerPass123!',
        ]);
        $tenantId = (int) $res['tenant']->id;
        $ownerToken = $res['user']->createToken('owner')->plainTextToken;
        $branch1Id = (int) $res['branch']->id;
        $wh1Id = (int) $res['warehouse']->id;

        $branch2Id = (int) $this->withToken($ownerToken)
            ->withHeaders(['X-Tenant-ID' => (string) $tenantId])
            ->postJson('/api/v1/branches', ['name' => 'Cabang Selatan', 'warehouse_ids' => [$wh1Id]])
            ->assertStatus(201)
            ->json('data.id');
        $wh2Id = (int) $this->withToken($ownerToken)
            ->withHeaders(['X-Tenant-ID' => (string) $tenantId])
            ->postJson('/api/v1/warehouses', ['name' => 'Gudang Selatan', 'branch_ids' => [$branch2Id]])
            ->assertStatus(201)
            ->json('data.id');

        // 1. Tambah Admin & Cashier
        $adminId = (int) $this->withToken($ownerToken)
            ->withHeaders(['X-Tenant-ID' => (string) $tenantId])
            ->postJson('/api/v1/employees', [
                'name' => 'Andi Admin',
                'email' => 'andi.admin@ktipen.test',
                'password' => 'AndiPass123!',
                'role' => 'admin',
                'branch_ids' => [$branch1Id],
                'warehouse_ids' => [$wh1Id],
            ])
            ->assertStatus(201)
            ->json('data.id');

        $cashierId = (int) $this->withToken($ownerToken)
            ->withHeaders(['X-Tenant-ID' => (string) $tenantId])
            ->postJson('/api/v1/employees', [
                'name' => 'Dewi Kasir',
                'email' => 'dewi@ktipen.test',
                'password' => 'DewiPass123!',
                'role' => 'cashier',
            ])
            ->assertStatus(201)
            ->json('data.id');

        // 2. Admin tidak boleh menaikkan role dirinya sendiri menjadi Owner (403)
        auth()->forgetGuards();
        $adminToken = $this->postJson('/api/v1/auth/login', [
            'email' => 'andi.admin@ktipen.test',
            'password' => 'AndiPass123!',
        ])->assertStatus(200)->json('data.token');

        auth()->forgetGuards();
        $this->withToken($adminToken)
            ->withHeaders(['X-Tenant-ID' => (string) $tenantId])
            ->patchJson("/api/v1/employees/{$adminId}/role", ['role' => 'owner'])
            ->assertStatus(403);

        // 3. Cashier default-deny & tidak dapat mengelola karyawan
        auth()->forgetGuards();
        $cashierToken = $this->postJson('/api/v1/auth/login', [
            'email' => 'dewi@ktipen.test',
            'password' => 'DewiPass123!',
        ])->assertStatus(200)->json('data.token');

        auth()->forgetGuards();
        $this->withToken($cashierToken)
            ->withHeaders(['X-Tenant-ID' => (string) $tenantId, 'X-Branch-ID' => (string) $branch1Id])
            ->getJson('/api/v1/branches')
            ->assertStatus(403);

        auth()->forgetGuards();
        $this->withToken($cashierToken)
            ->withHeaders(['X-Tenant-ID' => (string) $tenantId])
            ->getJson('/api/v1/employees')
            ->assertStatus(403);

        // 4. Berikan akses multi-cabang & 1 shared warehouse ke kasir -> akses branch1+wh1 lulus, wh2 ditolak
        auth()->forgetGuards();
        $this->withToken($ownerToken)
            ->withHeaders(['X-Tenant-ID' => (string) $tenantId])
            ->putJson("/api/v1/employees/{$cashierId}/branches", ['branch_ids' => [$branch1Id, $branch2Id]])
            ->assertStatus(200);
        $this->withToken($ownerToken)
            ->withHeaders(['X-Tenant-ID' => (string) $tenantId])
            ->putJson("/api/v1/employees/{$cashierId}/warehouses", ['warehouse_ids' => [$wh1Id]])
            ->assertStatus(200);

        auth()->forgetGuards();
        $this->withToken($cashierToken)
            ->withHeaders([
                'X-Tenant-ID' => (string) $tenantId,
                'X-Branch-ID' => (string) $branch1Id,
                'X-Warehouse-ID' => (string) $wh1Id,
            ])
            ->getJson('/api/v1/branches')
            ->assertStatus(200);

        auth()->forgetGuards();
        $this->withToken($cashierToken)
            ->withHeaders([
                'X-Tenant-ID' => (string) $tenantId,
                'X-Branch-ID' => (string) $branch2Id,
                'X-Warehouse-ID' => (string) $wh2Id,
            ])
            ->getJson('/api/v1/branches')
            ->assertStatus(403);

        // 5. Reset password karyawan oleh Owner -> token lama dicabut (401) & login password baru berhasil
        auth()->forgetGuards();
        $this->withToken($ownerToken)
            ->withHeaders(['X-Tenant-ID' => (string) $tenantId])
            ->postJson("/api/v1/employees/{$cashierId}/reset-password", [
                'password' => 'DewiNewPass123!',
                'password_confirmation' => 'DewiNewPass123!',
            ])
            ->assertStatus(200);

        auth()->forgetGuards();
        $this->withToken($cashierToken)
            ->withHeaders(['X-Tenant-ID' => (string) $tenantId])
            ->getJson('/api/v1/branches')
            ->assertStatus(401);

        auth()->forgetGuards();
        $newCashierToken = $this->postJson('/api/v1/auth/login', [
            'email' => 'dewi@ktipen.test',
            'password' => 'DewiNewPass123!',
        ])->assertStatus(200)->json('data.token');

        // 6. Role & Permission endpoints (/api/v1/roles, /api/v1/permissions, /api/v1/roles/{id}/permissions)
        auth()->forgetGuards();
        $rolesResp = $this->withToken($ownerToken)
            ->withHeaders(['X-Tenant-ID' => (string) $tenantId])
            ->getJson('/api/v1/roles')
            ->assertStatus(200)
            ->json('data');
        $cashierRole = collect($rolesResp)->firstWhere('name', 'cashier');
        $this->assertNotNull($cashierRole);

        $this->withToken($ownerToken)
            ->withHeaders(['X-Tenant-ID' => (string) $tenantId])
            ->getJson('/api/v1/permissions')
            ->assertStatus(200);

        $this->withToken($ownerToken)
            ->withHeaders(['X-Tenant-ID' => (string) $tenantId])
            ->putJson("/api/v1/roles/{$cashierRole['id']}/permissions", [
                'permissions' => ['pos.checkout', 'pos.shift', 'branches.view'],
            ])
            ->assertStatus(200)
            ->assertJsonPath('data.permissions', ['branches.view', 'pos.checkout', 'pos.shift']);

        // 7. Nonaktifkan keanggotaan karyawan -> token dicabut, tapi akun global `users` TIDAK terhapus!
        $this->withToken($ownerToken)
            ->withHeaders(['X-Tenant-ID' => (string) $tenantId])
            ->patchJson("/api/v1/employees/{$cashierId}/status", ['status' => 'inactive'])
            ->assertStatus(200);

        $this->assertDatabaseHas('users', ['id' => $cashierId, 'email' => 'dewi@ktipen.test', 'deleted_at' => null], 'operational');

        auth()->forgetGuards();
        $this->withToken($newCashierToken)
            ->withHeaders(['X-Tenant-ID' => (string) $tenantId])
            ->getJson('/api/v1/branches')
            ->assertStatus(401);
    }

    public function test_capacity_validation_active_counting_and_cross_tenant_isolation(): void
    {
        $prov = app(TenantProvisioningService::class);
        $a = $prov->registerAndProvision([
            'owner_name' => 'Owner Cap A',
            'store_name' => 'Toko Cap A',
            'email' => 'capa@ktipen.test',
            'password' => 'CapPass123!',
            'plan_code' => 'FREE',
        ]);
        $b = $prov->registerAndProvision([
            'owner_name' => 'Owner Cap B',
            'store_name' => 'Toko Cap B',
            'email' => 'capb@ktipen.test',
            'password' => 'CapPass123!',
            'plan_code' => 'FREE',
        ]);

        $tenantA = (int) $a['tenant']->id;
        $tokenA = $a['user']->createToken('ownerA')->plainTextToken;
        $branchB = (int) $b['branch']->id;
        $whB = (int) $b['warehouse']->id;

        // 1. Batas kapasitas dinamis dari Platform DB: max 1 cabang, 1 gudang, 1 karyawan
        SubscriptionPlan::on('platform')->where('code', 'FREE')->update([
            'limits' => [
                'max_branches' => 1,
                'max_warehouses' => 1,
                'max_users' => 1,
            ],
        ]);

        $this->withToken($tokenA)
            ->withHeaders(['X-Tenant-ID' => (string) $tenantA])
            ->postJson('/api/v1/branches', ['name' => 'Cabang Over Kuota'])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['capacity']);

        $this->withToken($tokenA)
            ->withHeaders(['X-Tenant-ID' => (string) $tenantA])
            ->postJson('/api/v1/warehouses', ['name' => 'Gudang Over Kuota'])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['capacity']);

        $this->withToken($tokenA)
            ->withHeaders(['X-Tenant-ID' => (string) $tenantA])
            ->postJson('/api/v1/employees', [
                'name' => 'Kasir Over Kuota',
                'email' => 'overquota@ktipen.test',
                'password' => 'OverPass123!',
                'role' => 'cashier',
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['capacity']);

        // 2. Naikkan kapasitas dari Platform DB -> penambahan cabang kini diizinkan!
        SubscriptionPlan::on('platform')->where('code', 'FREE')->update([
            'limits' => ['max_branches' => 2, 'max_warehouses' => 0, 'max_users' => 0],
        ]);

        $this->withToken($tokenA)
            ->withHeaders(['X-Tenant-ID' => (string) $tenantA])
            ->postJson('/api/v1/branches', ['name' => 'Cabang Kedua Valid'])
            ->assertStatus(201);

        // 3. Isolasi lintas tenant: Tenant A tidak boleh melihat cabang B atau menautkan gudang B
        $this->withToken($tokenA)
            ->withHeaders(['X-Tenant-ID' => (string) $tenantA])
            ->getJson("/api/v1/branches/{$branchB}")
            ->assertStatus(404);

        $this->withToken($tokenA)
            ->withHeaders(['X-Tenant-ID' => (string) $tenantA])
            ->putJson("/api/v1/branches/{$a['branch']->id}/warehouses", ['warehouse_ids' => [$whB]])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['warehouse_ids']);

        // 4. Verifikasi audit log tercatat di operational_audit_logs
        $this->assertTrue(
            DB::connection('operational')->table('operational_audit_logs')
                ->where('tenant_id', $tenantA)
                ->where('action', 'BRANCH_CREATED')
                ->exists()
        );
    }
}
