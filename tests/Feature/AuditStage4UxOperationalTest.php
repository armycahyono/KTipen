<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Inventory\Application\Services\InventoryService;
use App\Modules\Inventory\Domain\Models\InventoryBalance;
use App\Modules\Sales\Application\Services\CashierShiftService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AuditStage4UxOperationalTest extends TestCase
{
    use DatabaseTransactions;

    private function onboardTrialTenant(string $tag): array
    {
        $sfx = substr(uniqid(), -6);
        $res = $this->postJson('/api/v2/auth/register-tenant', [
            'owner_name' => "Owner {$tag}",
            'email' => "owner-{$tag}-{$sfx}@salampos.test",
            'password' => 'Secret123!',
            'store_name' => "Toko {$tag} {$sfx}",
            'plan_code' => 'trial',
        ])->assertStatus(201);

        $tenantId = (int) $res->json('data.tenant.id');
        $branchId = (int) $res->json('data.branch.id');
        $ownerId = (int) $res->json('data.user.id');
        $warehouseId = (int) DB::table('warehouses')->where('tenant_id', $tenantId)->value('id');
        $cashPmId = (int) DB::table('payment_methods')->where('tenant_id', $tenantId)->where('is_cash', true)->where('is_active', true)->value('id');
        $owner = User::findOrFail($ownerId);

        return compact('sfx', 'tenantId', 'branchId', 'ownerId', 'owner', 'warehouseId', 'cashPmId');
    }

    public function test_1_offline_sync_succeeds_after_shift_closed_and_require_open_shift_applies_to_dine_in(): void
    {
        $ctx = $this->onboardTrialTenant('off4');
        Sanctum::actingAs($ctx['owner'], ["tenant:{$ctx['tenantId']}", "branch:{$ctx['branchId']}", 'role:owner']);
        $headers = ['X-Tenant-ID' => (string) $ctx['tenantId']];

        $prodRes = $this->withHeaders($headers)->postJson('/api/v2/catalog/products', [
            'product_name' => 'Nasi Goreng',
            'selling_price' => 25000,
            'cost_price' => 12000,
            'initial_stock' => 20,
            'warehouse_id' => $ctx['warehouseId'],
        ])->assertStatus(201);
        $variantId = (int) $prodRes->json('data.variant.id');

        // Enable require_open_shift
        DB::table('tenant_settings')->updateOrInsert(
            ['tenant_id' => $ctx['tenantId'], 'setting_key' => 'store_shift_settings'],
            ['setting_value' => json_encode(['require_open_shift' => true]), 'updated_at' => now()]
        );

        // 1. dine_in without open shift must be rejected (422) — BF-POS-003
        $this->withHeaders($headers)->postJson('/api/v2/pos/checkout', [
            'branch_id' => $ctx['branchId'],
            'warehouse_id' => $ctx['warehouseId'],
            'order_type' => 'dine_in',
            'items' => [['product_variant_id' => $variantId, 'quantity' => 1, 'unit_price' => 25000]],
            'payments' => [['payment_method_id' => $ctx['cashPmId'], 'tender_amount' => 30000]],
        ])->assertStatus(422);

        // 2. Open shift, then close it, then sync an offline sale referencing that closed shift -> must SUCCEED (BF-POS-002)
        $regId = (int) (DB::table('cash_registers')->where('tenant_id', $ctx['tenantId'])->where('branch_id', $ctx['branchId'])->value('id')
            ?: DB::table('cash_registers')->insertGetId([
                'tenant_id' => $ctx['tenantId'],
                'branch_id' => $ctx['branchId'],
                'code' => 'REG-01',
                'name' => 'Laci 1',
                'status' => 'active',
                'created_at' => now(),
                'updated_at' => now(),
            ]));
        $shiftSvc = app(CashierShiftService::class);
        $shift = $shiftSvc->openShift($ctx['tenantId'], $ctx['branchId'], $regId, $ctx['ownerId'], null, 100000);
        $shiftSvc->closeShift($ctx['tenantId'], $shift->id, 100000, null, $ctx['ownerId']);

        // Grant pos.offline_sync directly via tenant_feature_overrides / check response
        $offlineFeatId = DB::table('features')->where('feature_key', 'pos.offline_sync')->value('id');
        if ($offlineFeatId) {
            DB::table('tenant_entitlement_overrides')->updateOrInsert(
                ['tenant_id' => $ctx['tenantId'], 'feature_id' => $offlineFeatId, 'target_key' => 'pos.offline_sync'],
                ['override_type' => 'feature_grant', 'reason' => 'Test offline sync', 'created_at' => now(), 'updated_at' => now()]
            );
            \Illuminate\Support\Facades\Cache::flush();
        }

        DB::table('pos_terminals')->insert([
            'tenant_id' => $ctx['tenantId'],
            'branch_id' => $ctx['branchId'],
            'terminal_code' => 'TERM-01',
            'terminal_name' => 'Kasir Test',
            'device_identifier' => 'DEV-TEST-01',
            'status' => 'active',
            'registered_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $offlineUuid = (string) Str::uuid();
        $syncRes = $this->withHeaders(array_merge($headers, ['X-Branch-ID' => (string) $ctx['branchId']]))->postJson('/api/v2/pos/sync/batch', [
            'batch_id' => 'BATCH-' . Str::random(8),
            'device_id' => 'TERM-01',
            'transactions' => [[
                'offline_sale_uuid' => $offlineUuid,
                'branch_id' => $ctx['branchId'],
                'warehouse_id' => $ctx['warehouseId'],
                'cashier_shift_id' => $shift->id,
                'order_type' => 'takeaway',
                'items' => [['product_variant_id' => $variantId, 'quantity' => 1, 'unit_price' => 25000]],
                'payments' => [['payment_method_id' => $ctx['cashPmId'], 'tender_amount' => 30000]],
            ]],
        ]);
        $this->assertSame(200, $syncRes->status(), $syncRes->getContent());

        $this->assertSame(1, (int) $syncRes->json('data.processed_count'));
        $syncedSale = DB::table('sales')->where('tenant_id', $ctx['tenantId'])->where('offline_sale_uuid', $offlineUuid)->first();
        $this->assertNotNull($syncedSale);
        $this->assertSame('takeaway', $syncedSale->order_type);
        $this->assertStringContainsString('Post-Close Offline Sync', (string) $syncedSale->notes);
    }

    public function test_2_public_storefront_order_tracking_and_payment_proof_upload(): void
    {
        $ctx = $this->onboardTrialTenant('ec4');
        $slug = "toko-ec4-{$ctx['sfx']}";
        DB::table('online_stores')->updateOrInsert(
            ['tenant_id' => $ctx['tenantId']],
            [
                'name' => "Toko Online {$ctx['sfx']}",
                'slug' => $slug,
                'is_published' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]
        );

        $orderNumber = "SO-TRK-{$ctx['sfx']}";
        $orderId = DB::table('sales_orders')->insertGetId([
            'tenant_id' => $ctx['tenantId'],
            'order_number' => $orderNumber,
            'customer_name' => 'Budi Pembeli',
            'customer_phone' => '081234567890',
            'subtotal' => 50000,
            'discount_amount' => 0,
            'tax_amount' => 0,
            'shipping_cost' => 0,
            'grand_total' => 50000,
            'status' => 'pending',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // 4-digit suffix only -> 422 (full normalized phone required)
        $this->getJson("/api/v2/omnichannel/public/store/{$slug}/orders/{$orderNumber}?phone=7890")
            ->assertStatus(422);

        // Wrong full phone -> 403
        $this->getJson("/api/v2/omnichannel/public/store/{$slug}/orders/{$orderNumber}?phone=081299999999")
            ->assertStatus(403);

        // Matching normalized full phone -> 200
        $this->getJson("/api/v2/omnichannel/public/store/{$slug}/orders/{$orderNumber}?phone=" . urlencode('+6281234567890'))
            ->assertStatus(200)
            ->assertJsonPath('data.order_number', $orderNumber)
            ->assertJsonPath('data.status', 'pending');

        // Upload payment proof -> 200
        Storage::fake('local');
        $file = UploadedFile::fake()->image('bukti.jpg', 100, 100);
        $this->post("/api/v2/omnichannel/public/store/{$slug}/orders/{$orderNumber}/payment-proof", [
            'customer_phone' => '081234567890',
            'sender_name' => 'Budi Pembeli',
            'proof' => $file,
        ], ['Accept' => 'application/json'])->assertStatus(200)
            ->assertJsonPath('data.proof_uploaded', true);

        $notesAfter = (string) DB::table('sales_orders')->where('id', $orderId)->value('notes');
        $this->assertStringContainsString('Bukti Bayar Diunggah oleh Budi Pembeli', $notesAfter);
    }

    public function test_3_platform_staff_safe_deactivation_and_transfer_self_approval_blocked(): void
    {
        $ctx = $this->onboardTrialTenant('sod4');

        // 1. Platform staff delete deactivates instead of hard-deleting (BF-INT-001)
        $superAdmin = User::where('role', 'super_admin')->first() ?: User::create([
            'name' => 'Super Admin',
            'email' => "sa-{$ctx['sfx']}@salampos.test",
            'password' => Hash::make('Secret123!'),
            'role' => 'super_admin',
            'status' => 'active',
        ]);
        $staff = User::create([
            'name' => 'Staff Finance Platform',
            'email' => "staff-fin-{$ctx['sfx']}@salampos.test",
            'password' => Hash::make('Secret123!'),
            'role' => 'platform_finance',
            'status' => 'active',
        ]);
        $staff->createToken('staff-token');

        Sanctum::actingAs($superAdmin, ['role:super_admin']);
        $this->deleteJson("/api/v2/platform/team/{$staff->id}")
            ->assertStatus(200)
            ->assertJsonPath('data.status', 'inactive');

        $staffRow = DB::table('users')->where('id', $staff->id)->first();
        $this->assertNotNull($staffRow, 'Operator platform tidak boleh di-hard-delete agar jejak audit utuh.');
        $this->assertSame('inactive', $staffRow->status);
        $this->assertSame(0, DB::table('personal_access_tokens')->where('tokenable_id', $staff->id)->count());

        // 2. Non-owner supervisor cannot self-approve their own stock transfer (BF-WF-001)
        $sup = User::create([
            'name' => 'Supervisor Gudang',
            'email' => "sup-wh-{$ctx['sfx']}@salampos.test",
            'password' => Hash::make('Secret123!'),
            'role' => 'supervisor',
            'status' => 'active',
        ]);
        DB::table('tenant_users')->insert(['tenant_id' => $ctx['tenantId'], 'user_id' => $sup->id, 'membership_status' => 'active', 'joined_at' => now(), 'created_at' => now(), 'updated_at' => now()]);

        $wh2Id = DB::table('warehouses')->insertGetId([
            'tenant_id' => $ctx['tenantId'],
            'branch_id' => $ctx['branchId'],
            'warehouse_code' => "WH2-{$ctx['sfx']}",
            'name' => 'Gudang Cabang 2',
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $transferId = DB::table('stock_transfers')->insertGetId([
            'tenant_id' => $ctx['tenantId'],
            'transfer_number' => "TRF-{$ctx['sfx']}",
            'source_warehouse_id' => $ctx['warehouseId'],
            'destination_warehouse_id' => $wh2Id,
            'transfer_date' => now()->toDateString(),
            'status' => 'draft',
            'created_by_user_id' => $sup->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $selfBlocked = false;
        try {
            app(InventoryService::class)->approveTransfer($ctx['tenantId'], $transferId, $sup->id);
        } catch (\Illuminate\Validation\ValidationException) {
            $selfBlocked = true;
        }
        $this->assertTrue($selfBlocked, 'Supervisor tidak boleh menyetujui transfer stok buatannya sendiri.');
    }
}
