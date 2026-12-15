<?php

namespace Tests\Feature;

use App\Modules\CRM\Domain\Models\Customer;
use App\Modules\CRM\Domain\Models\CustomerRecipient;
use App\Modules\SaaS\Domain\Models\Feature;
use App\Modules\SaaS\Domain\Models\TenantEntitlementOverride;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class CustomerRecipientTest extends TestCase
{
    use DatabaseTransactions;

    protected string $token;

    protected function setUp(): void
    {
        parent::setUp();

        $res = $this->postJson('/api/v2/auth/login', [
            'email' => 'admin@salampos.id',
            'password' => 'password123',
        ]);

        $this->token = $res->json('data.token');
    }

    public function test_can_create_list_and_delete_customer_recipient(): void
    {
        $customer = Customer::withoutGlobalScopes()->create([
            'tenant_id' => 1,
            'customer_code' => 'CUST-REC-01',
            'customer_type' => 'business',
            'name' => 'Toko Reseller Jaya',
            'phone' => '081234560001',
            'is_active' => true,
        ]);

        // Tambah penerima tetap
        $createRes = $this->withHeader('Authorization', "Bearer {$this->token}")
            ->postJson('/api/v2/crm/recipients', [
                'customer_id' => $customer->id,
                'name' => 'Pak Anton (Kurir)',
                'phone' => '081234569999',
                'notes' => 'Ambil sore hari',
            ]);

        $createRes->assertStatus(201)
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('data.name', 'Pak Anton (Kurir)')
            ->assertJsonPath('data.customer_id', $customer->id);

        $recipientId = $createRes->json('data.id');

        // Ambil daftar penerima milik customer tersebut
        $listRes = $this->withHeader('Authorization', "Bearer {$this->token}")
            ->getJson("/api/v2/crm/recipients?customer_id={$customer->id}");

        $listRes->assertStatus(200)
            ->assertJsonPath('status', 'success')
            ->assertJsonFragment(['name' => 'Pak Anton (Kurir)']);

        // Hapus penerima
        $delRes = $this->withHeader('Authorization', "Bearer {$this->token}")
            ->deleteJson("/api/v2/crm/recipients/{$recipientId}");

        $delRes->assertStatus(200);
        $this->assertDatabaseMissing('customer_recipients', ['id' => $recipientId]);
    }

    public function test_pos_checkout_saves_recipient_id_and_recipient_name_on_sale(): void
    {
        $customer = Customer::withoutGlobalScopes()->create([
            'tenant_id' => 1,
            'customer_code' => 'CUST-REC-02',
            'customer_type' => 'individual',
            'name' => 'Ibu Siti (Jastip)',
            'phone' => '081234560002',
            'is_active' => true,
        ]);

        $recipient = CustomerRecipient::withoutGlobalScopes()->create([
            'tenant_id' => 1,
            'customer_id' => $customer->id,
            'name' => 'Mbak Rina (Tujuan)',
            'phone' => '081200009999',
        ]);

        $variant = DB::table('product_variants')->where('tenant_id', 1)->first();
        $paymentMethod = DB::table('payment_methods')->where('tenant_id', 1)->first();

        if (!$variant || !$paymentMethod) {
            $this->markTestSkipped('Data produk atau metode pembayaran demo belum tersedia.');
        }

        // Pastikan stok mencukupi di warehouse 1 untuk test checkout
        $balance = DB::table('inventory_balances')
            ->where('tenant_id', 1)
            ->where('product_variant_id', $variant->id)
            ->first();

        if (!$balance || (float) $balance->available_qty < 1) {
            $this->markTestSkipped('Stok varian produk demo belum tersedia untuk checkout.');
        }

        $price = (float) ($variant->selling_price ?? 10000);

        $checkoutRes = $this->withHeader('Authorization', "Bearer {$this->token}")
            ->postJson('/api/v2/pos/checkout', [
                'branch_id' => 1,
                'warehouse_id' => (int) $balance->warehouse_id,
                'customer_id' => $customer->id,
                'recipient_id' => $recipient->id,
                'recipient_name' => $recipient->name,
                'order_type' => 'pos',
                'items' => [
                    [
                        'product_variant_id' => $variant->id,
                        'quantity' => 1,
                        'unit_price' => $price,
                    ],
                ],
                'payments' => [
                    [
                        'payment_method_id' => $paymentMethod->id,
                        'tender_amount' => $price + 50000,
                    ],
                ],
                'notes' => 'Titipan Mbak Rina',
            ]);

        $checkoutRes->assertStatus(201)
            ->assertJsonPath('data.recipient_id', $recipient->id)
            ->assertJsonPath('data.recipient_name', 'Mbak Rina (Tujuan)');

        $this->assertDatabaseHas('sales', [
            'id' => $checkoutRes->json('data.id'),
            'customer_id' => $customer->id,
            'recipient_id' => $recipient->id,
            'recipient_name' => 'Mbak Rina (Tujuan)',
        ]);
    }

    public function test_listing_recipients_without_customer_id_does_not_leak_other_customers_recipients(): void
    {
        $customer = Customer::withoutGlobalScopes()->create([
            'tenant_id' => 1,
            'customer_code' => 'CUST-REC-LEAK',
            'customer_type' => 'business',
            'name' => 'Reseller Adi Jaya',
            'phone' => '081234560011',
            'is_active' => true,
        ]);

        CustomerRecipient::withoutGlobalScopes()->create([
            'tenant_id' => 1,
            'customer_id' => $customer->id,
            'name' => 'Budi Khusus Adi Jaya',
        ]);

        $res = $this->withHeader('Authorization', "Bearer {$this->token}")
            ->getJson('/api/v2/crm/recipients');

        $res->assertStatus(200)
            ->assertJsonMissing(['name' => 'Budi Khusus Adi Jaya']);
    }

    public function test_pos_checkout_accepts_other_recipient_and_rejects_mismatched_customer_recipient(): void
    {
        $adiJaya = Customer::withoutGlobalScopes()->create([
            'tenant_id' => 1,
            'customer_code' => 'CUST-ADI-01',
            'customer_type' => 'business',
            'name' => 'Reseller Adi Jaya',
            'phone' => '081234560021',
            'is_active' => true,
        ]);

        $tokoMakmur = Customer::withoutGlobalScopes()->create([
            'tenant_id' => 1,
            'customer_code' => 'CUST-MAKMUR-01',
            'customer_type' => 'business',
            'name' => 'Toko Makmur',
            'phone' => '081234560022',
            'is_active' => true,
        ]);

        $budi = CustomerRecipient::withoutGlobalScopes()->create([
            'tenant_id' => 1,
            'customer_id' => $adiJaya->id,
            'name' => 'Budi',
        ]);

        $variant = DB::table('product_variants')->where('tenant_id', 1)->first();
        $paymentMethod = DB::table('payment_methods')->where('tenant_id', 1)->first();
        $balance = $variant
            ? DB::table('inventory_balances')
                ->where('tenant_id', 1)
                ->where('product_variant_id', $variant->id)
                ->first()
            : null;

        if (!$variant || !$paymentMethod || !$balance || (float) $balance->available_qty < 2) {
            $this->markTestSkipped('Data demo atau stok varian belum mencukupi.');
        }

        $price = (float) ($variant->selling_price ?? 10000);

        // 1. Tolak jika penerima milik Adi Jaya dipakai untuk pelanggan Toko Makmur
        $mismatchRes = $this->withHeader('Authorization', "Bearer {$this->token}")
            ->postJson('/api/v2/pos/checkout', [
                'branch_id' => 1,
                'warehouse_id' => (int) $balance->warehouse_id,
                'customer_id' => $tokoMakmur->id,
                'recipient_id' => $budi->id,
                'recipient_name' => $budi->name,
                'items' => [['product_variant_id' => $variant->id, 'quantity' => 1, 'unit_price' => $price]],
                'payments' => [['payment_method_id' => $paymentMethod->id, 'tender_amount' => $price + 10000]],
            ]);

        $mismatchRes->assertStatus(422);

        // 2. Terima '+ Penerima Lain' (ekspedisi) tanpa recipient_id
        $otherRes = $this->withHeader('Authorization', "Bearer {$this->token}")
            ->postJson('/api/v2/pos/checkout', [
                'branch_id' => 1,
                'warehouse_id' => (int) $balance->warehouse_id,
                'customer_id' => $adiJaya->id,
                'recipient_name' => 'Ekspedisi JNE (Mas Eko)',
                'recipient_phone' => '081299998888',
                'recipient_notes' => 'Ambil paket reseller',
                'items' => [['product_variant_id' => $variant->id, 'quantity' => 1, 'unit_price' => $price]],
                'payments' => [['payment_method_id' => $paymentMethod->id, 'tender_amount' => $price + 10000]],
            ]);

        $otherRes->assertStatus(201)
            ->assertJsonPath('data.recipient_id', null)
            ->assertJsonPath('data.recipient_name', 'Ekspedisi JNE (Mas Eko)');
    }

    public function test_pos_checkout_enforces_recipient_mode_required_and_off(): void
    {
        $variant = DB::table('product_variants')->where('tenant_id', 1)->first();
        $paymentMethod = DB::table('payment_methods')->where('tenant_id', 1)->first();
        $balance = $variant
            ? DB::table('inventory_balances')
                ->where('tenant_id', 1)
                ->where('product_variant_id', $variant->id)
                ->first()
            : null;

        if (!$variant || !$paymentMethod || !$balance || (float) $balance->available_qty < 2) {
            $this->markTestSkipped('Data demo atau stok varian belum mencukupi.');
        }

        $price = (float) ($variant->selling_price ?? 10000);

        // Set recipientMode = required
        $settingsRes = $this->withHeader('Authorization', "Bearer {$this->token}")
            ->getJson('/api/v2/crm/settings');
        $settings = $settingsRes->json('data');
        $settings['recipientMode'] = 'required';

        $this->withHeader('Authorization', "Bearer {$this->token}")
            ->putJson('/api/v2/crm/settings', $settings)
            ->assertStatus(200)
            ->assertJsonPath('data.recipientMode', 'required');

        // Checkout tanpa penerima -> ditolak (422)
        $missingRes = $this->withHeader('Authorization', "Bearer {$this->token}")
            ->postJson('/api/v2/pos/checkout', [
                'branch_id' => 1,
                'warehouse_id' => (int) $balance->warehouse_id,
                'items' => [['product_variant_id' => $variant->id, 'quantity' => 1, 'unit_price' => $price]],
                'payments' => [['payment_method_id' => $paymentMethod->id, 'tender_amount' => $price + 10000]],
            ]);
        $missingRes->assertStatus(422);

        // Checkout dengan penerima -> berhasil (201)
        $okRes = $this->withHeader('Authorization', "Bearer {$this->token}")
            ->postJson('/api/v2/pos/checkout', [
                'branch_id' => 1,
                'warehouse_id' => (int) $balance->warehouse_id,
                'recipient_name' => 'Kurir Toko',
                'items' => [['product_variant_id' => $variant->id, 'quantity' => 1, 'unit_price' => $price]],
                'payments' => [['payment_method_id' => $paymentMethod->id, 'tender_amount' => $price + 10000]],
            ]);
        $okRes->assertStatus(201)
            ->assertJsonPath('data.recipient_name', 'Kurir Toko');

        // Set recipientMode = off -> penerima diabaikan/null
        $settings['recipientMode'] = 'off';
        $this->withHeader('Authorization', "Bearer {$this->token}")
            ->putJson('/api/v2/crm/settings', $settings)
            ->assertStatus(200)
            ->assertJsonPath('data.recipientMode', 'off');

        $offRes = $this->withHeader('Authorization', "Bearer {$this->token}")
            ->postJson('/api/v2/pos/checkout', [
                'branch_id' => 1,
                'warehouse_id' => (int) $balance->warehouse_id,
                'recipient_name' => 'Seharusnya Diabaikan',
                'items' => [['product_variant_id' => $variant->id, 'quantity' => 1, 'unit_price' => $price]],
                'payments' => [['payment_method_id' => $paymentMethod->id, 'tender_amount' => $price + 10000]],
            ]);
        $offRes->assertStatus(201)
            ->assertJsonPath('data.recipient_name', null);
    }

    public function test_whatsapp_receipt_includes_recipient_and_notes_in_receipt_format(): void
    {
        $customer = Customer::withoutGlobalScopes()->create([
            'tenant_id' => 1,
            'customer_code' => 'CUST-WA-01',
            'customer_type' => 'business',
            'name' => 'Reseller Adi Jaya',
            'phone' => '081234560099',
            'is_active' => true,
        ]);

        $recipient = CustomerRecipient::withoutGlobalScopes()->create([
            'tenant_id' => 1,
            'customer_id' => $customer->id,
            'name' => 'Budi',
            'phone' => '081200001111',
            'notes' => 'Ambil siang',
        ]);

        $variant = DB::table('product_variants')->where('tenant_id', 1)->first();
        $paymentMethod = DB::table('payment_methods')->where('tenant_id', 1)->first();
        $balance = $variant
            ? DB::table('inventory_balances')
                ->where('tenant_id', 1)
                ->where('product_variant_id', $variant->id)
                ->first()
            : null;

        if (!$variant || !$paymentMethod || !$balance || (float) $balance->available_qty < 1) {
            $this->markTestSkipped('Data demo atau stok varian belum mencukupi.');
        }

        $price = (float) ($variant->selling_price ?? 10000);

        $checkoutRes = $this->withHeader('Authorization', "Bearer {$this->token}")
            ->postJson('/api/v2/pos/checkout', [
                'branch_id' => 1,
                'warehouse_id' => (int) $balance->warehouse_id,
                'customer_id' => $customer->id,
                'recipient_id' => $recipient->id,
                'recipient_name' => $recipient->name,
                'items' => [['product_variant_id' => $variant->id, 'quantity' => 1, 'unit_price' => $price]],
                'payments' => [['payment_method_id' => $paymentMethod->id, 'tender_amount' => $price + 10000]],
                'notes' => 'Transaksi POS - Tunai | Penerima: Budi | Catatan: Tolong pisah plastik',
            ]);

        $checkoutRes->assertStatus(201);
        $invoiceNumber = $checkoutRes->json('data.invoice_number');

        $waFeature = Feature::where('feature_key', 'pos.whatsapp_receipt')->firstOrFail();
        TenantEntitlementOverride::create([
            'tenant_id' => 1,
            'override_type' => TenantEntitlementOverride::TYPE_FEATURE_GRANT,
            'target_key' => $waFeature->feature_key,
            'feature_id' => $waFeature->id,
            'reason' => 'Test fixture entitlement pos.whatsapp_receipt untuk verifikasi format struk WA.',
            'is_active' => true,
        ]);

        $waRes = $this->withHeader('Authorization', "Bearer {$this->token}")
            ->postJson('/api/v2/pos/whatsapp/receipt', [
                'invoice_number' => $invoiceNumber,
                'phone_number' => '081234560099',
            ]);

        $waRes->assertStatus(200);
        $message = (string) $waRes->json('data.message');
        $this->assertStringContainsString('Reseller Adi Jaya', $message);
        $this->assertStringContainsString('Budi (081200001111) - Ambil siang', $message);
        $this->assertStringContainsString('Tolong pisah plastik', $message);
        $this->assertStringContainsString('Powered by SalamPOS', $message);
    }
}
