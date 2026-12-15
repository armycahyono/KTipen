<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Platform\Application\Services\OutboundWebhookService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\TestCase;

class P1Stage5ApiOutboxWebhookFixesTest extends TestCase
{
    use DatabaseTransactions;

    public function test_api_01_02_outbox_dispatch_option_and_stale_processing_recovery(): void
    {
        // Pastikan event kita berada di depan antrean uji (dalam DatabaseTransactions)
        DB::table('integration_outbox')->where('status', 'pending')->update(['status' => 'published']);

        $eventId = DB::table('integration_outbox')->insertGetId([
            'event_id' => (string) Str::uuid(),
            'tenant_id' => 1,
            'aggregate_type' => 'TestAggregate',
            'aggregate_id' => 1,
            'event_type' => 'test.stage5.ping',
            'payload' => json_encode(['ok' => true]),
            'status' => 'processing',
            'attempts' => 0,
            'created_at' => now()->subMinutes(15),
            'updated_at' => now()->subMinutes(15),
        ]);

        $exitCode = Artisan::call('outbox:dispatch', ['--batch-size' => 50]);
        $this->assertEquals(0, $exitCode);

        $this->assertDatabaseHas('integration_outbox', [
            'id' => $eventId,
            'status' => 'published',
        ]);
    }

    public function test_api_03_outbound_webhook_performs_real_http_request_and_handles_failure(): void
    {
        Http::fake([
            'https://webhook-ok.example.test/*' => Http::response(['received' => true], 200),
            'https://webhook-fail.example.test/*' => Http::response('Server Error', 500),
        ]);

        $svc = app(OutboundWebhookService::class);
        $svc->registerWebhook(1, 'Hook OK', 'https://webhook-ok.example.test/hook', ['sale.posted']);
        $svc->registerWebhook(1, 'Hook Fail', 'https://webhook-fail.example.test/hook', ['sale.posted']);

        $deliveries = $svc->dispatchWebhook(1, 'sale.posted', ['sale_id' => 123]);

        $okDelivery = collect($deliveries)->firstWhere('response_status', 200);
        $failDelivery = collect($deliveries)->firstWhere('response_status', 500);

        $this->assertNotNull($okDelivery);
        $this->assertEquals('success', $okDelivery->delivery_status);

        $this->assertNotNull($failDelivery);
        $this->assertEquals('retrying', $failDelivery->delivery_status);
        $this->assertNotNull($failDelivery->next_retry_at);
    }

    public function test_api_04_and_08_marketplace_webhook_requires_identity_and_omnichannel_rejects_orphan(): void
    {
        $sfx = substr((string) uniqid(), -6);

        // API-04: Webhook marketplace tanpa external_shop_id / tenant_id -> 401 ERR_AMBIGUOUS_WEBHOOK_ACCOUNT
        $this->postJson('/api/v2/omnichannel/webhooks/shopee', [
            'external_order_id' => "SHP-{$sfx}",
            'customer_name' => 'Pembeli Uji',
            'items' => [[
                'sku' => 'SKU-TEST',
                'quantity' => 1,
                'unit_price' => 10000,
            ]],
        ])
            ->assertStatus(401)
            ->assertJsonPath('error_code', 'ERR_AMBIGUOUS_WEBHOOK_ACCOUNT');

        // API-08: User tanpa tenant tidak boleh jatuh ke tenant 1 pada endpoint omnichannel
        $orphan = User::factory()->create([
            'email' => "orphan-omni-{$sfx}@example.test",
            'role' => 'admin',
            'status' => 'active',
        ]);
        $this->actingAs($orphan, 'sanctum')
            ->withoutHeaders(['X-Tenant-ID', 'X-Branch-ID'])
            ->getJson('/api/v2/omnichannel/orders')
            ->assertStatus(400);
    }
}
