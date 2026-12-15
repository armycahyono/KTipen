<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Finance\Application\Services\GeneralLedgerService;
use App\Modules\Reporting\Application\Services\ReportStreamingExporterService;
use App\Modules\Sales\Application\Services\CashierShiftService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use InvalidArgumentException;
use RuntimeException;
use Tests\TestCase;

class Sprint4AuditHardeningTest extends TestCase
{
    use DatabaseTransactions;

    private function registerTenant(string $suffix): array
    {
        $res = $this->postJson('/api/v2/auth/register-tenant', [
            'owner_name' => "Owner {$suffix}",
            'email' => "owner-s4-{$suffix}@salampos.test",
            'password' => 'Secret123!',
            'store_name' => "Toko S4 {$suffix}",
            'plan_code' => 'trial',
        ])->assertStatus(201);

        $ownerId = (int) $res->json('data.user.id');

        return [
            'tenant_id' => (int) $res->json('data.tenant.id'),
            'branch_id' => (int) $res->json('data.branch.id'),
            'owner' => User::findOrFail($ownerId),
        ];
    }

    public function test_1_reset_tenant_owner_password_revokes_active_sanctum_tokens(): void
    {
        $sfx = substr((string) uniqid(), -6);
        $tenant = $this->registerTenant($sfx . 'pw');
        /** @var User $owner */
        $owner = $tenant['owner'];

        $owner->createToken('stolen-session-token');
        $this->assertGreaterThan(
            0,
            DB::table('personal_access_tokens')
                ->where('tokenable_type', User::class)
                ->where('tokenable_id', $owner->id)
                ->count()
        );

        $superAdmin = User::factory()->create([
            'email' => "sa-s4-{$sfx}@salampos.test",
            'role' => 'super_admin',
            'status' => 'active',
        ]);

        $this->actingAs($superAdmin, 'sanctum')
            ->postJson("/api/v2/platform/tenants/{$tenant['tenant_id']}/reset-password", [
                'new_password' => 'NewSecret123!',
            ])
            ->assertStatus(200);

        $this->assertSame(
            0,
            DB::table('personal_access_tokens')
                ->where('tokenable_type', User::class)
                ->where('tokenable_id', $owner->id)
                ->count()
        );

        // platform_support MUST NOT reset password or change status of tenant owner via /platform/users/{id}/...
        $support = User::factory()->create([
            'email' => "support-s4-{$sfx}@salampos.test",
            'role' => 'platform_support',
            'status' => 'active',
        ]);

        $this->actingAs($support, 'sanctum')
            ->postJson("/api/v2/platform/users/{$owner->id}/reset-password", [
                'password' => 'HijackPass123!',
                'password_confirmation' => 'HijackPass123!',
            ])
            ->assertStatus(403);

        $this->actingAs($support, 'sanctum')
            ->postJson("/api/v2/platform/users/{$owner->id}/status", [
                'status' => 'suspended',
                'reason' => 'Unauthorized attempt',
            ])
            ->assertStatus(403);
    }

    public function test_2_csv_streaming_export_sanitizes_formula_injection_cells(): void
    {
        $sfx = substr((string) uniqid(), -6);
        $tenant = $this->registerTenant($sfx . 'csv');
        $tenantId = $tenant['tenant_id'];
        $branchId = $tenant['branch_id'];
        /** @var User $owner */
        $owner = $tenant['owner'];

        $registerId = (int) (DB::table('cash_registers')->where('tenant_id', $tenantId)->value('id') ?: DB::table('cash_registers')->insertGetId([
            'tenant_id' => $tenantId,
            'branch_id' => $branchId,
            'register_name' => 'Kasir 1',
            'register_code' => "REG-{$sfx}",
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]));

        $shiftId = DB::table('cashier_shifts')->insertGetId([
            'tenant_id' => $tenantId,
            'branch_id' => $branchId,
            'cash_register_id' => $registerId,
            'user_id' => $owner->id,
            'shift_number' => "SHF-{$sfx}",
            'opened_at' => now(),
            'opening_cash' => 100000,
            'status' => 'open',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('cash_movements')->insert([
            'tenant_id' => $tenantId,
            'cashier_shift_id' => $shiftId,
            'user_id' => $owner->id,
            'type' => 'cash_in',
            'amount' => 50000,
            'reason' => '=CMD|"/C calc"!A0',
            'movement_time' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        /** @var ReportStreamingExporterService $exporter */
        $exporter = app(ReportStreamingExporterService::class);
        $response = $exporter->streamExport($tenantId, 'cash_book', [], $owner->id);

        ob_start();
        $response->sendContent();
        $csvOutput = (string) ob_get_clean();

        $this->assertStringContainsString("'=CMD|", $csvOutput);
        $this->assertStringNotContainsString(",=CMD|", $csvOutput);
    }

    public function test_3_accounting_period_rejects_overlapping_dates(): void
    {
        $sfx = substr((string) uniqid(), -6);
        $tenant = $this->registerTenant($sfx . 'gl');
        $tenantId = $tenant['tenant_id'];
        /** @var User $owner */
        $owner = $tenant['owner'];

        /** @var GeneralLedgerService $gl */
        $gl = app(GeneralLedgerService::class);
        $gl->closeAccountingPeriod($tenantId, 'Januari 2026', '2026-01-01', '2026-01-31', $owner->id, false);

        $this->expectException(RuntimeException::class);
        $gl->closeAccountingPeriod($tenantId, 'Overlap Period', '2026-01-15', '2026-02-15', $owner->id, false);
    }

    public function test_4_shift_enforces_require_variance_note_and_blind_close(): void
    {
        $sfx = substr((string) uniqid(), -6);
        $tenant = $this->registerTenant($sfx . 'shf');
        $tenantId = $tenant['tenant_id'];
        $branchId = $tenant['branch_id'];
        /** @var User $owner */
        $owner = $tenant['owner'];

        DB::table('tenant_settings')->updateOrInsert(
            ['tenant_id' => $tenantId, 'setting_key' => 'store_shift_settings'],
            [
                'setting_value' => json_encode([
                    'require_open_shift' => true,
                    'default_opening_cash' => 100000,
                    'variance_tolerance' => 5000,
                    'blind_close' => true,
                    'require_variance_note' => true,
                ]),
                'setting_type' => 'json',
                'is_encrypted' => false,
                'created_at' => now(),
                'updated_at' => now(),
            ]
        );

        $registerId = (int) (DB::table('cash_registers')->where('tenant_id', $tenantId)->value('id') ?: DB::table('cash_registers')->insertGetId([
            'tenant_id' => $tenantId,
            'branch_id' => $branchId,
            'register_name' => 'Kasir 1',
            'register_code' => "REG-{$sfx}",
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]));

        $shiftId = DB::table('cashier_shifts')->insertGetId([
            'tenant_id' => $tenantId,
            'branch_id' => $branchId,
            'cash_register_id' => $registerId,
            'user_id' => $owner->id,
            'shift_number' => "SHF-{$sfx}",
            'opened_at' => now(),
            'opening_cash' => 100000,
            'expected_cash' => 100000,
            'status' => 'open',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // currentShift must mask expected_cash when blind_close is true
        $res = $this->actingAs($owner, 'sanctum')
            ->withHeaders([
                'X-Tenant-ID' => (string) $tenantId,
                'X-Branch-ID' => (string) $branchId,
            ])
            ->getJson("/api/v2/pos/shifts/current?branch_id={$branchId}")
            ->assertStatus(200);
        $this->assertNull($res->json('data.expected_cash'));
        $this->assertTrue((bool) $res->json('data.blind_close'));

        // closeShift without variance note when difference > 5000 must throw InvalidArgumentException
        /** @var CashierShiftService $shiftService */
        $shiftService = app(CashierShiftService::class);
        $this->expectException(InvalidArgumentException::class);
        $shiftService->closeShift($tenantId, $shiftId, 50000.0, null, $owner->id);
    }

    public function test_5_offline_sync_batch_rejects_more_than_50_transactions(): void
    {
        $sfx = substr((string) uniqid(), -6);
        $tenant = $this->registerTenant($sfx . 'off');
        /** @var User $owner */
        $owner = $tenant['owner'];

        $transactions = [];
        for ($i = 0; $i < 51; $i++) {
            $transactions[] = [
                'offline_sale_uuid' => (string) \Illuminate\Support\Str::uuid(),
                'items' => [['product_variant_id' => 1, 'quantity' => 1]],
            ];
        }

        $this->actingAs($owner, 'sanctum')
            ->withHeaders(['X-Tenant-ID' => (string) $tenant['tenant_id']])
            ->postJson('/api/v2/pos/sync/batch', [
                'batch_id' => "batch_{$sfx}",
                'transactions' => $transactions,
            ])
            ->assertStatus(422);
    }
}
