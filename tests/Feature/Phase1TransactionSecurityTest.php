<?php

namespace Tests\Feature;

use App\Modules\Sales\Application\Services\PosSalesService;
use App\Modules\Tax\Application\Services\TransactionCalculationPipeline;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class Phase1TransactionSecurityTest extends TestCase
{
    use DatabaseTransactions;

    protected string $token;
    protected int $tenantId = 1;
    protected int $branchId = 1;
    protected int $warehouseId = 1;
    protected int $variantId;
    protected float $catalogPrice;
    protected int $cashMethodId;

    protected function setUp(): void
    {
        parent::setUp();

        $loginRes = $this->postJson('/api/v2/auth/login', [
            'email' => 'kasir@salampos.id',
            'password' => 'password123',
        ]);
        $loginRes->assertStatus(200);
        $this->token = (string) $loginRes->json('data.token');

        $product = DB::table('product_variants as pv')
            ->join('products as p', 'p.id', '=', 'pv.product_id')
            ->join('price_list_items as pli', 'pli.product_variant_id', '=', 'pv.id')
            ->join('price_lists as pl', 'pl.id', '=', 'pli.price_list_id')
            ->join('inventory_balances as ib', function ($join) {
                $join->on('ib.product_variant_id', '=', 'pv.id')
                    ->where('ib.warehouse_id', '=', $this->warehouseId);
            })
            ->where('p.tenant_id', $this->tenantId)
            ->where('p.is_active', true)
            ->where('pv.is_active', true)
            ->where('pl.is_active', true)
            ->where('pli.unit_price', '>', 1000)
            ->where('ib.available_qty', '>=', 10)
            ->select('pv.id as variant_id', 'pli.unit_price')
            ->first();

        $this->assertNotNull($product, 'Produk aktif dengan stok >= 10 dan harga > 1000 wajib tersedia di seeder.');
        $this->variantId = (int) $product->variant_id;
        $this->catalogPrice = (float) $product->unit_price;

        $this->cashMethodId = (int) (DB::table('payment_methods')
            ->where('tenant_id', $this->tenantId)
            ->where('is_active', true)
            ->where('is_cash', true)
            ->value('id') ?? 1);
    }

    public function test_pos_checkout_ignores_manipulated_unit_price_from_frontend(): void
    {
        $uuid = (string) Str::uuid();
        $res = $this->withHeader('Authorization', "Bearer {$this->token}")
            ->postJson('/api/v2/pos/checkout', [
                'branch_id' => $this->branchId,
                'warehouse_id' => $this->warehouseId,
                'offline_sale_uuid' => $uuid,
                'disable_rounding' => true,
                'items' => [
                    [
                        'product_variant_id' => $this->variantId,
                        'quantity' => 1,
                        'unit_price' => 1, // Percobaan manipulasi harga ke Rp 1
                    ],
                ],
                'payments' => [
                    [
                        'payment_method_id' => $this->cashMethodId,
                        'tender_amount' => $this->catalogPrice * 2,
                    ],
                ],
            ]);

        $res->assertStatus(201);
        $this->assertGreaterThanOrEqual($this->catalogPrice, (float) $res->json('data.subtotal'));
        $this->assertEquals($this->catalogPrice, (float) $res->json('data.items.0.unit_price'));
    }

    public function test_pos_checkout_rejects_variant_without_configured_price_with_422(): void
    {
        DB::table('price_list_items')
            ->where('tenant_id', $this->tenantId)
            ->where('product_variant_id', $this->variantId)
            ->delete();

        $res = $this->withHeader('Authorization', "Bearer {$this->token}")
            ->postJson('/api/v2/pos/checkout', [
                'branch_id' => $this->branchId,
                'warehouse_id' => $this->warehouseId,
                'offline_sale_uuid' => (string) Str::uuid(),
                'items' => [
                    [
                        'product_variant_id' => $this->variantId,
                        'quantity' => 1,
                        'unit_price' => 15000, // Fallback klien tidak boleh dipakai
                    ],
                ],
                'payments' => [
                    [
                        'payment_method_id' => $this->cashMethodId,
                        'tender_amount' => 15000,
                    ],
                ],
            ]);

        $res->assertStatus(422);
    }

    public function test_negative_additional_charges_are_rejected_at_controller_and_pipeline(): void
    {
        $res = $this->withHeader('Authorization', "Bearer {$this->token}")
            ->postJson('/api/v2/pos/checkout', [
                'branch_id' => $this->branchId,
                'warehouse_id' => $this->warehouseId,
                'offline_sale_uuid' => (string) Str::uuid(),
                'items' => [
                    [
                        'product_variant_id' => $this->variantId,
                        'quantity' => 1,
                    ],
                ],
                'additional_charges' => [
                    [
                        'name' => 'Biaya Palsu Negatif',
                        'amount' => -5000,
                    ],
                ],
                'payments' => [
                    [
                        'payment_method_id' => $this->cashMethodId,
                        'tender_amount' => $this->catalogPrice,
                    ],
                ],
            ]);

        $res->assertStatus(422);

        $this->expectException(ValidationException::class);
        app(TransactionCalculationPipeline::class)->calculate(
            tenantId: $this->tenantId,
            items: [
                [
                    'product_variant_id' => $this->variantId,
                    'quantity' => 1,
                    'unit_price' => $this->catalogPrice,
                ],
            ],
            additionalCharges: [
                ['name' => 'Negative Bypass', 'amount' => -1000],
            ],
            branchId: $this->branchId
        );
    }

    public function test_supervisor_discount_approval_works_and_cannot_be_reused(): void
    {
        // Pastikan rule diskon approval aktif untuk tenant 1 (maks 15% atau Rp 50.000)
        DB::table('discount_approval_rules')->updateOrInsert(
            ['tenant_id' => $this->tenantId, 'threshold_type' => 'percentage'],
            [
                'threshold_value' => 15.0,
                'is_active' => true,
                'updated_at' => now(),
                'created_at' => now(),
            ]
        );

        // Pastikan kasir tidak berrole supervisor
        $kasir = DB::table('users')->where('email', 'kasir@salampos.id')->first();
        $this->assertNotNull($kasir);

        // 1. Checkout tanpa approval untuk diskon 50% harus ditolak 403
        $halfPrice = round($this->catalogPrice * 0.5, 2);
        $blockedRes = $this->withHeader('Authorization', "Bearer {$this->token}")
            ->postJson('/api/v2/pos/checkout', [
                'branch_id' => $this->branchId,
                'warehouse_id' => $this->warehouseId,
                'offline_sale_uuid' => (string) Str::uuid(),
                'disable_rounding' => true,
                'items' => [
                    [
                        'product_variant_id' => $this->variantId,
                        'quantity' => 1,
                        'discount_amount' => $halfPrice,
                    ],
                ],
                'payments' => [
                    [
                        'payment_method_id' => $this->cashMethodId,
                        'tender_amount' => $this->catalogPrice,
                    ],
                ],
            ]);
        $blockedRes->assertStatus(403)
            ->assertJsonPath('error_code', 'DISCOUNT_APPROVAL_REQUIRED');

        // 2. Otorisasi PIN supervisor (menggunakan kredensial supervisor/owner demo)
        $authRes = $this->withHeader('Authorization', "Bearer {$this->token}")
            ->postJson('/api/v2/pos/approval/authorize', [
                'pin' => 'password123',
                'discount_type' => 'percent',
                'discount_value' => 50,
                'reason' => 'Test approval Phase 1',
            ]);
        $authRes->assertStatus(200);
        $approvalNumber = (string) $authRes->json('data.approval_request_number');
        $this->assertNotEmpty($approvalNumber);

        // 3. Checkout pertama dengan approvalNumber harus berhasil
        $okRes = $this->withHeader('Authorization', "Bearer {$this->token}")
            ->postJson('/api/v2/pos/checkout', [
                'branch_id' => $this->branchId,
                'warehouse_id' => $this->warehouseId,
                'offline_sale_uuid' => (string) Str::uuid(),
                'approval_request_number' => $approvalNumber,
                'disable_rounding' => true,
                'items' => [
                    [
                        'product_variant_id' => $this->variantId,
                        'quantity' => 1,
                        'discount_amount' => $halfPrice,
                    ],
                ],
                'payments' => [
                    [
                        'payment_method_id' => $this->cashMethodId,
                        'tender_amount' => $this->catalogPrice,
                    ],
                ],
            ]);
        $okRes->assertStatus(201);

        // 4. Replay approvalNumber yang sama pada transaksi baru harus ditolak
        $replayRes = $this->withHeader('Authorization', "Bearer {$this->token}")
            ->postJson('/api/v2/pos/checkout', [
                'branch_id' => $this->branchId,
                'warehouse_id' => $this->warehouseId,
                'offline_sale_uuid' => (string) Str::uuid(),
                'approval_request_number' => $approvalNumber,
                'disable_rounding' => true,
                'items' => [
                    [
                        'product_variant_id' => $this->variantId,
                        'quantity' => 1,
                        'discount_amount' => $halfPrice,
                    ],
                ],
                'payments' => [
                    [
                        'payment_method_id' => $this->cashMethodId,
                        'tender_amount' => $this->catalogPrice,
                    ],
                ],
            ]);
        $replayRes->assertStatus(403)
            ->assertJsonPath('error_code', 'DISCOUNT_APPROVAL_REQUIRED');
    }

    public function test_supervisor_approval_enforces_cashier_binding_limit_and_rollback_consistency(): void
    {
        DB::table('discount_approval_rules')->updateOrInsert(
            ['tenant_id' => $this->tenantId, 'threshold_type' => 'percentage'],
            [
                'threshold_value' => 15.0,
                'is_active' => true,
                'updated_at' => now(),
                'created_at' => now(),
            ]
        );

        // 1. Minta approval 25% oleh kasir utama
        $authRes = $this->withHeader('Authorization', "Bearer {$this->token}")
            ->postJson('/api/v2/pos/approval/authorize', [
                'pin' => 'password123',
                'discount_type' => 'percent',
                'discount_value' => 25,
                'reason' => 'Test binding & limit',
            ]);
        $authRes->assertStatus(200);
        $approvalNumber = (string) $authRes->json('data.approval_request_number');

        // 2. Kasir lain di tenant & cabang yang sama tidak boleh memakai approvalNumber tersebut
        $otherCashierId = DB::table('users')->insertGetId([
            'name' => 'Kasir Lain',
            'email' => 'kasir.lain.' . Str::random(6) . '@salampos.id',
            'password' => bcrypt('password123'),
            'role' => 'cashier',
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('tenant_users')->insert([
            'tenant_id' => $this->tenantId,
            'user_id' => $otherCashierId,
            'membership_status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('user_branch_access')->insert([
            'tenant_id' => $this->tenantId,
            'user_id' => $otherCashierId,
            'branch_id' => $this->branchId,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('user_warehouse_access')->insert([
            'tenant_id' => $this->tenantId,
            'user_id' => $otherCashierId,
            'warehouse_id' => $this->warehouseId,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $otherCashier = \App\Models\User::findOrFail($otherCashierId);
        $otherToken = $otherCashier->createToken('test-other-cashier')->plainTextToken;

        $this->app['auth']->forgetGuards();
        $stolenRes = $this->withHeader('Authorization', "Bearer {$otherToken}")
            ->postJson('/api/v2/pos/checkout', [
                'branch_id' => $this->branchId,
                'warehouse_id' => $this->warehouseId,
                'offline_sale_uuid' => (string) Str::uuid(),
                'approval_request_number' => $approvalNumber,
                'disable_rounding' => true,
                'items' => [[
                    'product_variant_id' => $this->variantId,
                    'quantity' => 1,
                    'discount_amount' => round($this->catalogPrice * 0.25, 2),
                ]],
                'payments' => [[
                    'payment_method_id' => $this->cashMethodId,
                    'tender_amount' => $this->catalogPrice,
                ]],
            ]);
        $stolenRes->assertStatus(403)
            ->assertJsonPath('error_code', 'DISCOUNT_APPROVAL_REQUIRED');

        // 3. Kasir peminta mencoba diskon 60% padahal yang disetujui hanya 25% -> ditolak DISCOUNT_APPROVAL_EXCEEDED
        $this->app['auth']->forgetGuards();
        $exceedRes = $this->withHeader('Authorization', "Bearer {$this->token}")
            ->postJson('/api/v2/pos/checkout', [
                'branch_id' => $this->branchId,
                'warehouse_id' => $this->warehouseId,
                'offline_sale_uuid' => (string) Str::uuid(),
                'approval_request_number' => $approvalNumber,
                'disable_rounding' => true,
                'items' => [[
                    'product_variant_id' => $this->variantId,
                    'quantity' => 1,
                    'discount_amount' => round($this->catalogPrice * 0.60, 2),
                ]],
                'payments' => [[
                    'payment_method_id' => $this->cashMethodId,
                    'tender_amount' => $this->catalogPrice,
                ]],
            ]);
        $exceedRes->assertStatus(403)
            ->assertJsonPath('error_code', 'DISCOUNT_APPROVAL_EXCEEDED');

        // 4. Jika checkout gagal karena pembayaran kurang, approval tetap belum terpakai (source_id = null)
        $failedPayRes = $this->withHeader('Authorization', "Bearer {$this->token}")
            ->postJson('/api/v2/pos/checkout', [
                'branch_id' => $this->branchId,
                'warehouse_id' => $this->warehouseId,
                'offline_sale_uuid' => (string) Str::uuid(),
                'approval_request_number' => $approvalNumber,
                'disable_rounding' => true,
                'items' => [[
                    'product_variant_id' => $this->variantId,
                    'quantity' => 1,
                    'discount_amount' => round($this->catalogPrice * 0.25, 2),
                ]],
                'payments' => [[
                    'payment_method_id' => $this->cashMethodId,
                    'tender_amount' => 1,
                ]],
            ]);
        $failedPayRes->assertStatus(422);

        $stillUnused = DB::table('approval_requests')
            ->where('tenant_id', $this->tenantId)
            ->where('request_number', $approvalNumber)
            ->first();
        $this->assertNotNull($stillUnused);
        $this->assertNull($stillUnused->source_id);

        // 5. Checkout valid berikutnya dengan nominal <= 25% berhasil & mengunci approval
        $validAfterFail = $this->withHeader('Authorization', "Bearer {$this->token}")
            ->postJson('/api/v2/pos/checkout', [
                'branch_id' => $this->branchId,
                'warehouse_id' => $this->warehouseId,
                'offline_sale_uuid' => (string) Str::uuid(),
                'approval_request_number' => $approvalNumber,
                'disable_rounding' => true,
                'items' => [[
                    'product_variant_id' => $this->variantId,
                    'quantity' => 1,
                    'discount_amount' => round($this->catalogPrice * 0.25, 2),
                ]],
                'payments' => [[
                    'payment_method_id' => $this->cashMethodId,
                    'tender_amount' => $this->catalogPrice,
                ]],
            ]);
        $validAfterFail->assertStatus(201);

        $consumed = DB::table('approval_requests')
            ->where('tenant_id', $this->tenantId)
            ->where('request_number', $approvalNumber)
            ->first();
        $this->assertNotNull($consumed->source_id);
        $this->assertEquals('sale', $consumed->source_type);
    }

    public function test_inactive_product_and_inactive_variant_are_rejected_with_422(): void
    {
        $productId = (int) DB::table('product_variants')->where('id', $this->variantId)->value('product_id');

        // 1. Varian nonaktif
        DB::table('product_variants')->where('id', $this->variantId)->update(['is_active' => false]);
        $resVariant = $this->withHeader('Authorization', "Bearer {$this->token}")
            ->postJson('/api/v2/pos/checkout', [
                'branch_id' => $this->branchId,
                'warehouse_id' => $this->warehouseId,
                'offline_sale_uuid' => (string) Str::uuid(),
                'items' => [['product_variant_id' => $this->variantId, 'quantity' => 1]],
                'payments' => [['payment_method_id' => $this->cashMethodId, 'tender_amount' => $this->catalogPrice]],
            ]);
        $resVariant->assertStatus(422);

        // Kembalikan varian aktif, nonaktifkan produk induk
        DB::table('product_variants')->where('id', $this->variantId)->update(['is_active' => true]);
        DB::table('products')->where('id', $productId)->update(['is_active' => false]);

        $resProduct = $this->withHeader('Authorization', "Bearer {$this->token}")
            ->postJson('/api/v2/pos/checkout', [
                'branch_id' => $this->branchId,
                'warehouse_id' => $this->warehouseId,
                'offline_sale_uuid' => (string) Str::uuid(),
                'items' => [['product_variant_id' => $this->variantId, 'quantity' => 1]],
                'payments' => [['payment_method_id' => $this->cashMethodId, 'tender_amount' => $this->catalogPrice]],
            ]);
        $resProduct->assertStatus(422);
    }

    public function test_atomic_invoice_sequence_prevents_collision_and_idempotency_and_rollback_work(): void
    {
        $service = app(PosSalesService::class);
        $inv1 = DB::transaction(fn () => $service->generateNextInvoiceNumber($this->tenantId, $this->branchId, 'INV', 5));
        $inv2 = DB::transaction(fn () => $service->generateNextInvoiceNumber($this->tenantId, $this->branchId, 'INV', 5));
        $this->assertNotEquals($inv1, $inv2);

        $onl1 = DB::transaction(fn () => $service->generateNextInvoiceNumber($this->tenantId, $this->branchId, 'INV-ONL', 4));
        $onl2 = DB::transaction(fn () => $service->generateNextInvoiceNumber($this->tenantId, $this->branchId, 'INV-ONL', 4));
        $this->assertNotEquals($onl1, $onl2);
        $this->assertStringStartsWith('INV-ONL-', $onl1);

        // Idempotency check
        $stockBefore = (float) DB::table('inventory_balances')
            ->where('warehouse_id', $this->warehouseId)
            ->where('product_variant_id', $this->variantId)
            ->value('on_hand_qty');

        $idemUuid = (string) Str::uuid();
        $payload = [
            'branch_id' => $this->branchId,
            'warehouse_id' => $this->warehouseId,
            'offline_sale_uuid' => $idemUuid,
            'disable_rounding' => true,
            'items' => [['product_variant_id' => $this->variantId, 'quantity' => 1]],
            'payments' => [['payment_method_id' => $this->cashMethodId, 'tender_amount' => $this->catalogPrice * 2]],
        ];

        $first = $this->withHeader('Authorization', "Bearer {$this->token}")
            ->postJson('/api/v2/pos/checkout', $payload);
        $second = $this->withHeader('Authorization', "Bearer {$this->token}")
            ->postJson('/api/v2/pos/checkout', $payload);

        $first->assertStatus(201);
        $second->assertStatus(201);
        $this->assertEquals($first->json('data.invoice_number'), $second->json('data.invoice_number'));

        $stockAfterIdem = (float) DB::table('inventory_balances')
            ->where('warehouse_id', $this->warehouseId)
            ->where('product_variant_id', $this->variantId)
            ->value('on_hand_qty');
        $this->assertEquals($stockBefore - 1, $stockAfterIdem);

        // Rollback check: pembayaran kurang harus rollback stok
        $failRes = $this->withHeader('Authorization', "Bearer {$this->token}")
            ->postJson('/api/v2/pos/checkout', [
                'branch_id' => $this->branchId,
                'warehouse_id' => $this->warehouseId,
                'offline_sale_uuid' => (string) Str::uuid(),
                'disable_rounding' => true,
                'items' => [['product_variant_id' => $this->variantId, 'quantity' => 1]],
                'payments' => [['payment_method_id' => $this->cashMethodId, 'tender_amount' => 1]],
            ]);
        $failRes->assertStatus(422);

        $stockAfterFail = (float) DB::table('inventory_balances')
            ->where('warehouse_id', $this->warehouseId)
            ->where('product_variant_id', $this->variantId)
            ->value('on_hand_qty');
        $this->assertEquals($stockAfterIdem, $stockAfterFail);
    }
}
