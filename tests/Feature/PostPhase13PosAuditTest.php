<?php

namespace Tests\Feature;

use App\Modules\SaaS\Application\Services\TenantProvisioningService;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class PostPhase13PosAuditTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->assertSame('ktipen_platform_test', (string) config('database.connections.platform.database'));
        $this->assertSame('ktipen_operational_test', (string) config('database.connections.operational.database'));

        Artisan::call('migrate:fresh', [
            '--database' => 'platform',
            '--path' => 'database/migrations/platform',
        ]);
        Artisan::call('migrate:fresh', [
            '--database' => 'operational',
            '--path' => 'database/migrations/operational',
        ]);
        Artisan::call('db:seed', ['--class' => 'Database\\Seeders\\PlatformSeeder']);
        Artisan::call('db:seed', ['--class' => 'Database\\Seeders\\OperationalSeeder']);
    }

    private function provisionTenant(string $suffix): array
    {
        $res = app(TenantProvisioningService::class)->registerAndProvision([
            'owner_name' => "Owner {$suffix}",
            'store_name' => "Toko {$suffix}",
            'email' => "owner.{$suffix}@ktipen.test",
            'password' => 'SecretPass123!',
            'plan_code' => 'BUSINESS',
        ]);
        $res['token'] = $res['user']->createToken("owner-{$suffix}")->plainTextToken;

        return $res;
    }

    private function headers(string $token, int $tenantId, ?int $branchId = null): array
    {
        $h = [
            'Authorization' => "Bearer {$token}",
            'X-Tenant-Id' => (string) $tenantId,
            'Accept' => 'application/json',
        ];
        if ($branchId !== null) {
            $h['X-Branch-Id'] = (string) $branchId;
        }
        return $h;
    }

    public function test_split_payment_validation_idempotency_void_return_and_reporting(): void
    {
        $a = $this->provisionTenant('sp_a');
        $tenantId = (int) $a['tenant']->id;
        $branchId = (int) $a['branch']->id;
        $whId = (int) $a['warehouse']->id;
        $headers = $this->headers($a['token'], $tenantId, $branchId);

        $ctx = $this->withHeaders($headers)->getJson('/api/v1/pos/context')->assertStatus(200)->json('data');
        $cashPmId = (int) collect($ctx['payment_methods'])->firstWhere('code', 'CASH')['id'];
        $qrisPmId = (int) collect($ctx['payment_methods'])->firstWhere('code', 'QRIS')['id'];
        $trfPmId = (int) collect($ctx['payment_methods'])->firstWhere('code', 'TRANSFER')['id'];

        $shift = $this->withHeaders($headers)->postJson('/api/v1/shifts/open', [
            'branch_id' => $branchId,
            'opening_cash' => 100000,
        ])->assertStatus(201)->json('data');

        $prod = $this->withHeaders($headers)->postJson('/api/v1/products', [
            'product_name' => 'Teh Tarik',
            'sku' => 'TEH-01',
            'product_type' => 'goods',
            'selling_price' => 20000,
            'track_inventory' => true,
        ])->assertStatus(201)->json('data');
        $varId = (int) $prod['variants'][0]['id'];

        $this->withHeaders($headers)->postJson('/api/v1/inventory/opening-stock', [
            'warehouse_id' => $whId,
            'product_variant_id' => $varId,
            'quantity' => 20,
            'unit_cost' => 8000,
        ])->assertStatus(201);

        // 1. Reject underpayment, duplicate payment method, and non-cash overpayment
        $this->withHeaders($headers)->postJson('/api/v1/pos/checkout', [
            'branch_id' => $branchId,
            'warehouse_id' => $whId,
            'payments' => [
                ['payment_method_id' => $cashPmId, 'tender_amount' => 10000],
                ['payment_method_id' => $qrisPmId, 'tender_amount' => 5000],
            ],
            'items' => [['product_variant_id' => $varId, 'quantity' => 1]],
        ])->assertStatus(422);

        $this->withHeaders($headers)->postJson('/api/v1/pos/checkout', [
            'branch_id' => $branchId,
            'warehouse_id' => $whId,
            'payments' => [
                ['payment_method_id' => $cashPmId, 'tender_amount' => 10000],
                ['payment_method_id' => $cashPmId, 'tender_amount' => 10000],
            ],
            'items' => [['product_variant_id' => $varId, 'quantity' => 1]],
        ])->assertStatus(422);

        $this->withHeaders($headers)->postJson('/api/v1/pos/checkout', [
            'branch_id' => $branchId,
            'warehouse_id' => $whId,
            'payments' => [
                ['payment_method_id' => $qrisPmId, 'tender_amount' => 15000],
                ['payment_method_id' => $trfPmId, 'tender_amount' => 10000],
            ],
            'items' => [['product_variant_id' => $varId, 'quantity' => 1]],
        ])->assertStatus(422);

        // 2. Valid Split Cash (30,000 tender -> 10,000 change) + QRIS (20,000) with 20% discount on 2*20,000 = 40,000 -> grand_total 32,000?
        // Wait: 20% of 50,000? Let's buy 3 qty = 60,000, 10% discount = 6,000, grand_total = 54,000.
        // Pay QRIS 24,000 + Cash 50,000 => change 20,000, Cash allocated = 30,000.
        $idempKey = 'AUDIT-SPLIT-001';
        $splitPayload = [
            'branch_id' => $branchId,
            'warehouse_id' => $whId,
            'idempotency_key' => $idempKey,
            'discount_percent' => 10,
            'payments' => [
                ['payment_method_id' => $qrisPmId, 'tender_amount' => 24000],
                ['payment_method_id' => $cashPmId, 'tender_amount' => 50000],
            ],
            'items' => [['product_variant_id' => $varId, 'quantity' => 3, 'notes' => 'Es sedikit']],
        ];

        $sale = $this->withHeaders($headers)->postJson('/api/v1/pos/checkout', $splitPayload)->assertStatus(201)->json('data');
        $this->assertSame('54000.0000', $sale['grand_total']);
        $this->assertSame('20000.0000', $sale['change_amount']);
        $this->assertCount(2, $sale['payments']);

        // Idempotent replay with identical payload returns 200, different payments returns 409
        $this->withHeaders($headers)->postJson('/api/v1/pos/checkout', $splitPayload)->assertStatus(200);
        $diffPayload = $splitPayload;
        $diffPayload['payments'] = [
            ['payment_method_id' => $trfPmId, 'tender_amount' => 24000],
            ['payment_method_id' => $cashPmId, 'tender_amount' => 50000],
        ];
        $this->withHeaders($headers)->postJson('/api/v1/pos/checkout', $diffPayload)->assertStatus(409);

        // Shift summary must count 1 tx, cash_sales = 30,000, non_cash_sales = 24,000
        $sum = $this->withHeaders($headers)->getJson("/api/v1/shifts/{$shift['id']}/summary")->assertStatus(200)->json('data');
        $this->assertSame(1, $sum['transaction_count']);
        $this->assertSame('30000.0000', $sum['cash_sales']);
        $this->assertSame('24000.0000', $sum['non_cash_sales']);
        $this->assertSame('130000.0000', $sum['expected_cash']);

        // Sales report must not double-count split payment transactions
        $salesReport = $this->withHeaders($headers)->getJson('/api/v1/reports/sales')->assertStatus(200)->json('data');
        $this->assertEquals(1, $salesReport['summary']['transactions_count']);
        $this->assertEquals(30000, (float) $salesReport['summary']['cash_payments_total']);
        $this->assertEquals(24000, (float) $salesReport['summary']['non_cash_payments_total']);

        // Partial return (1 unit = 18,000 net? Wait: item unit_price=20,000, proportional refund) -> restocks 1 -> stock 17 + 1 = 18
        $saleItemId = (int) $sale['items'][0]['id'];
        $this->withHeaders($headers)->postJson("/api/v1/sales/{$sale['id']}/returns", [
            'reason' => 'Tukar 1 gelas',
            'refund_method_id' => $cashPmId,
            'items' => [['sale_item_id' => $saleItemId, 'quantity' => 1, 'restock' => true]],
        ])->assertStatus(201);

        $stockAfterRet = DB::connection('operational')->table('inventory_balances')
            ->where('tenant_id', $tenantId)->where('warehouse_id', $whId)->where('product_variant_id', $varId)->value('on_hand_qty');
        $this->assertSame('18.0000', $stockAfterRet);

        // Split 2 non-cash methods (QRIS + Transfer), then Void -> all payments become voided
        $sale2 = $this->withHeaders($headers)->postJson('/api/v1/pos/checkout', [
            'branch_id' => $branchId,
            'warehouse_id' => $whId,
            'payments' => [
                ['payment_method_id' => $qrisPmId, 'tender_amount' => 10000],
                ['payment_method_id' => $trfPmId, 'tender_amount' => 10000],
            ],
            'items' => [['product_variant_id' => $varId, 'quantity' => 1]],
        ])->assertStatus(201)->json('data');

        $voided = $this->withHeaders($headers)->postJson("/api/v1/sales/{$sale2['id']}/void", ['reason' => 'Batal order'])->assertStatus(200)->json('data');
        foreach ($voided['payments'] as $p) {
            $this->assertSame('voided', $p['status']);
        }
    }

    public function test_cash_movement_authorization_recipients_required_and_fnb_table_isolation(): void
    {
        $a = $this->provisionTenant('iso_a');
        $b = $this->provisionTenant('iso_b');

        $tenantA = (int) $a['tenant']->id;
        $branchA = (int) $a['branch']->id;
        $whA = (int) $a['warehouse']->id;
        $headersA = $this->headers($a['token'], $tenantA, $branchA);

        $tenantB = (int) $b['tenant']->id;
        $branchB = (int) $b['branch']->id;
        $headersB = $this->headers($b['token'], $tenantB, $branchB);

        // Create Cashier 2 in Tenant A
        $this->withHeaders($headersA)->postJson('/api/v1/employees', [
            'name' => 'Kasir Dua',
            'email' => 'kasir2.audit@ktipen.test',
            'password' => 'KasirPass123!',
            'role' => 'cashier',
            'branch_ids' => [$branchA],
            'warehouse_ids' => [$whA],
        ])->assertStatus(201);

        auth()->forgetGuards();
        $cashier2Token = $this->postJson('/api/v1/auth/login', [
            'email' => 'kasir2.audit@ktipen.test',
            'password' => 'KasirPass123!',
        ])->assertStatus(200)->json('data.token');
        auth()->forgetGuards();
        $cashier2Headers = $this->headers($cashier2Token, $tenantA, $branchA);

        // Owner opens shift
        $shiftA = $this->withHeaders($headersA)->postJson('/api/v1/shifts/open', [
            'branch_id' => $branchA,
            'opening_cash' => 50000,
        ])->assertStatus(201)->json('data');

        // Cashier 2 cannot record cash movement on Owner's shift (403)
        auth()->forgetGuards();
        $this->withHeaders($cashier2Headers)->postJson("/api/v1/shifts/{$shiftA['id']}/cash-movements", [
            'type' => 'cash_out',
            'amount' => 10000,
            'reason' => 'Unauthorized',
        ])->assertStatus(403);
        auth()->forgetGuards();

        // Close shift -> further cash movements rejected (422)
        $this->withHeaders($headersA)->postJson("/api/v1/shifts/{$shiftA['id']}/close", ['actual_cash' => 50000])->assertStatus(200);
        $this->withHeaders($headersA)->postJson("/api/v1/shifts/{$shiftA['id']}/cash-movements", [
            'type' => 'cash_in',
            'amount' => 10000,
            'reason' => 'After close',
        ])->assertStatus(422);

        // Re-open shift for checkout tests
        $shiftA2 = $this->withHeaders($headersA)->postJson('/api/v1/shifts/open', [
            'branch_id' => $branchA,
            'opening_cash' => 50000,
        ])->assertStatus(201)->json('data');

        // Set recipient_mode = 'required' in Tenant A
        $this->withHeaders($headersA)->putJson('/api/v1/saas/store-settings/pos', [
            'enable_fnb_mode' => true,
            'enable_multi_unit' => true,
            'recipient_mode' => 'required',
            'allow_negative_stock' => false,
        ])->assertStatus(200);

        $ctxA = $this->withHeaders($headersA)->getJson('/api/v1/pos/context')->assertStatus(200)->json('data');
        $cashPmId = (int) collect($ctxA['payment_methods'])->firstWhere('code', 'CASH')['id'];

        $prodA = $this->withHeaders($headersA)->postJson('/api/v1/products', [
            'product_name' => 'Nasi Goreng',
            'sku' => 'NASGOR-01',
            'product_type' => 'service',
            'selling_price' => 30000,
            'track_inventory' => false,
        ])->assertStatus(201)->json('data');
        $varA = (int) $prodA['variants'][0]['id'];

        // Checkout without recipient when recipient_mode=required MUST fail (422)
        $this->withHeaders($headersA)->postJson('/api/v1/pos/checkout', [
            'branch_id' => $branchA,
            'warehouse_id' => $whA,
            'payment_method_id' => $cashPmId,
            'tender_amount' => 30000,
            'items' => [['product_variant_id' => $varA, 'quantity' => 1]],
        ])->assertStatus(422);

        // Tenant B creates a table; Tenant A cannot use Tenant B's table_id (422)
        auth()->forgetGuards();
        $tableB = $this->withHeaders($headersB)->postJson('/api/v1/pos/tables', [
            'branch_id' => $branchB,
            'table_number' => 'B-99',
        ])->assertStatus(201)->json('data');
        auth()->forgetGuards();

        $custA = $this->withHeaders($headersA)->postJson('/api/v1/customers', ['name' => 'Pelanggan A'])->assertStatus(201)->json('data');
        $recA = $this->withHeaders($headersA)->postJson("/api/v1/customers/{$custA['id']}/recipients", [
            'name' => 'Penerima A',
            'phone' => '081111111111',
        ])->assertStatus(201)->json('data');

        $this->withHeaders($headersA)->postJson('/api/v1/pos/checkout', [
            'branch_id' => $branchA,
            'warehouse_id' => $whA,
            'customer_id' => $custA['id'],
            'recipient_id' => $recA['id'],
            'order_type' => 'dine_in',
            'table_id' => $tableB['id'],
            'payment_method_id' => $cashPmId,
            'tender_amount' => 30000,
            'items' => [['product_variant_id' => $varA, 'quantity' => 1]],
        ])->assertStatus(422);

        // Tenant A creates own table -> checkout succeeds -> recipient cannot be deleted (422)
        $tableA = $this->withHeaders($headersA)->postJson('/api/v1/pos/tables', [
            'branch_id' => $branchA,
            'table_number' => 'VIP-01',
        ])->assertStatus(201)->json('data');

        $this->withHeaders($headersA)->postJson('/api/v1/pos/checkout', [
            'branch_id' => $branchA,
            'warehouse_id' => $whA,
            'cashier_shift_id' => $shiftA2['id'],
            'customer_id' => $custA['id'],
            'recipient_id' => $recA['id'],
            'order_type' => 'dine_in',
            'table_id' => $tableA['id'],
            'payment_method_id' => $cashPmId,
            'tender_amount' => 30000,
            'items' => [['product_variant_id' => $varA, 'quantity' => 1]],
        ])->assertStatus(201);

        // Recipient used in sales cannot be deleted
        $this->withHeaders($headersA)->deleteJson("/api/v1/customers/{$custA['id']}/recipients/{$recA['id']}")->assertStatus(422);
        // Tenant B cannot read Tenant A's recipients (404)
        auth()->forgetGuards();
        $this->withHeaders($headersB)->getJson("/api/v1/customers/{$custA['id']}/recipients")->assertStatus(404);
    }
}
