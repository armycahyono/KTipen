<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Platform\Domain\Models\OutboundWebhook;
use App\Modules\Tax\Application\Services\TransactionCalculationPipeline;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class Sprint5InfraAndPipelineTest extends TestCase
{
    use DatabaseTransactions;

    private function registerTenant(string $suffix): array
    {
        $res = $this->postJson('/api/v2/auth/register-tenant', [
            'owner_name' => "Owner {$suffix}",
            'email' => "owner-s5-{$suffix}@salampos.test",
            'password' => 'Secret123!',
            'store_name' => "Toko S5 {$suffix}",
            'plan_code' => 'trial',
        ])->assertStatus(201);

        $ownerId = (int) $res->json('data.user.id');

        return [
            'tenant_id' => (int) $res->json('data.tenant.id'),
            'branch_id' => (int) $res->json('data.branch.id'),
            'owner' => User::findOrFail($ownerId),
        ];
    }

    public function test_1_tax_pipeline_clamps_negative_discounts_and_offline_sync_rejects_invalid_items(): void
    {
        $sfx = substr((string) uniqid(), -6);
        $tenant = $this->registerTenant($sfx . 'tax');
        /** @var User $owner */
        $owner = $tenant['owner'];

        $tenantId = $tenant['tenant_id'];
        $catId = (int) (DB::table('product_categories')->where('tenant_id', $tenantId)->value('id') ?: DB::table('product_categories')->insertGetId([
            'tenant_id' => $tenantId,
            'name' => 'Umum',
            'slug' => "umum-{$sfx}",
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]));
        $unitId = (int) DB::table('units')->where('tenant_id', $tenantId)->value('id');
        $productId = DB::table('products')->insertGetId([
            'tenant_id' => $tenantId,
            'product_category_id' => $catId,
            'product_code' => "P-{$sfx}",
            'product_name' => 'Produk Clamp',
            'slug' => "p-{$sfx}",
            'product_type' => 'goods',
            'has_variants' => false,
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $variantId = DB::table('product_variants')->insertGetId([
            'tenant_id' => $tenantId,
            'product_id' => $productId,
            'sku' => "SKU-{$sfx}",
            'variant_name' => 'Default',
            'base_unit_id' => $unitId,
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        /** @var TransactionCalculationPipeline $pipeline */
        $pipeline = app(TransactionCalculationPipeline::class);
        $result = $pipeline->calculate($tenantId, [
            [
                'product_variant_id' => $variantId,
                'quantity' => 2,
                'unit_price' => 10000,
                'discount_amount' => -5000,
                'discount_percent' => -10,
            ],
        ]);

        // Negative discount must be clamped to 0, never inflating subtotal above 20000
        $this->assertEquals(20000.0, (float) $result['subtotal']);
        $this->assertEquals(0.0, (float) $result['discount_total']);
        $this->assertEquals(20000.0 + (float) $result['tax_total'], (float) $result['grand_total']);

        // Offline sync controller must reject negative discount_amount or zero quantity
        $this->actingAs($owner, 'sanctum')
            ->withHeaders(['X-Tenant-ID' => (string) $tenant['tenant_id']])
            ->postJson('/api/v2/pos/sync/batch', [
                'batch_id' => "batch_{$sfx}",
                'transactions' => [
                    [
                        'offline_sale_uuid' => (string) \Illuminate\Support\Str::uuid(),
                        'items' => [
                            [
                                'product_variant_id' => 1,
                                'quantity' => 1,
                                'discount_amount' => -1000,
                            ],
                        ],
                    ],
                ],
            ])
            ->assertStatus(422);
    }

    public function test_2_outbox_dispatch_forwards_tenant_events_to_outbound_webhook_service(): void
    {
        $sfx = substr((string) uniqid(), -6);
        $tenant = $this->registerTenant($sfx . 'obx');
        $tenantId = $tenant['tenant_id'];

        Http::fake([
            'https://example.com/*' => Http::response(['ok' => true], 200),
        ]);

        OutboundWebhook::withoutGlobalScopes()->create([
            'tenant_id' => $tenantId,
            'name' => 'Order Hook',
            'target_url' => 'https://example.com/events',
            'subscribed_events' => ['sales.sale.completed'],
            'secret_key' => 'whsec_test_12345',
            'is_active' => true,
        ]);

        // Bersihkan antrean pending lama dalam transaksi test agar outbox:dispatch langsung memproses event uji
        DB::table('integration_outbox')->where('status', 'pending')->update(['status' => 'published']);

        $outboxId = DB::table('integration_outbox')->insertGetId([
            'tenant_id' => $tenantId,
            'aggregate_type' => 'Sale',
            'aggregate_id' => 999,
            'event_type' => 'sales.sale.completed',
            'payload' => json_encode(['sale_id' => 999, 'grand_total' => 50000]),
            'status' => 'pending',
            'attempts' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->artisan('outbox:dispatch', ['--batch-size' => 10])
            ->assertExitCode(0);

        $this->assertSame('published', DB::table('integration_outbox')->where('id', $outboxId)->value('status'));
        Http::assertSent(fn ($request) => $request->url() === 'https://example.com/events');
    }

    public function test_3_restaurant_table_move_prevents_overwriting_occupied_target_and_cross_branch(): void
    {
        $sfx = substr((string) uniqid(), -6);
        $tenant = $this->registerTenant($sfx . 'tbl');
        $tenantId = $tenant['tenant_id'];
        $branchId = $tenant['branch_id'];
        /** @var User $owner */
        $owner = $tenant['owner'];

        $branch2Id = DB::table('branches')->insertGetId([
            'tenant_id' => $tenantId,
            'name' => "Cabang 2 {$sfx}",
            'branch_code' => "B2-{$sfx}",
            'branch_type' => 'store',
            'status' => 'active',
            'is_main_branch' => false,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $srcId = DB::table('restaurant_tables')->insertGetId([
            'tenant_id' => $tenantId,
            'branch_id' => $branchId,
            'table_number' => 'T01',
            'capacity' => 4,
            'status' => 'occupied',
            'customer_name' => 'Budi',
            'current_cart' => json_encode([['name' => 'Nasi Goreng', 'qty' => 2]]),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $occupiedTargetId = DB::table('restaurant_tables')->insertGetId([
            'tenant_id' => $tenantId,
            'branch_id' => $branchId,
            'table_number' => 'T02',
            'capacity' => 4,
            'status' => 'occupied',
            'customer_name' => 'Siti',
            'current_cart' => json_encode([['name' => 'Soto', 'qty' => 1]]),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $otherBranchTableId = DB::table('restaurant_tables')->insertGetId([
            'tenant_id' => $tenantId,
            'branch_id' => $branch2Id,
            'table_number' => 'T99',
            'capacity' => 4,
            'status' => 'available',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $freeTargetId = DB::table('restaurant_tables')->insertGetId([
            'tenant_id' => $tenantId,
            'branch_id' => $branchId,
            'table_number' => 'T03',
            'capacity' => 4,
            'status' => 'available',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        /** @var \App\Modules\Sales\Http\Controllers\RestaurantTableController $controller */
        $controller = app(\App\Modules\Sales\Http\Controllers\RestaurantTableController::class);

        $callMove = function (int $sourceTableId, int $targetTableId) use ($controller, $owner) {
            $req = \Illuminate\Http\Request::create('/api/v2/pos/tables/move', 'POST', [
                'source_table_id' => $sourceTableId,
                'target_table_id' => $targetTableId,
            ]);
            $req->setUserResolver(fn () => $owner);
            return $controller->moveTable($req);
        };

        // 1. Must reject moving onto an occupied table
        $resOccupied = $callMove($srcId, $occupiedTargetId);
        $this->assertSame(422, $resOccupied->getStatusCode());

        // 2. Must reject moving across branches
        $resCrossBranch = $callMove($srcId, $otherBranchTableId);
        $this->assertSame(422, $resCrossBranch->getStatusCode());

        // 3. Moving onto available table in same branch succeeds
        $resOk = $callMove($srcId, $freeTargetId);
        $this->assertSame(200, $resOk->getStatusCode());

        $this->assertSame('available', DB::table('restaurant_tables')->where('id', $srcId)->value('status'));
        $this->assertSame('occupied', DB::table('restaurant_tables')->where('id', $freeTargetId)->value('status'));
        $this->assertSame('Budi', DB::table('restaurant_tables')->where('id', $freeTargetId)->value('customer_name'));
    }
}
