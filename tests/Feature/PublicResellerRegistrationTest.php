<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class PublicResellerRegistrationTest extends TestCase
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

        $this->token = (string) $res->json('data.token');
    }

    public function test_public_reseller_registration_and_admin_approval_flow(): void
    {
        Storage::fake('local');

        $tenant = DB::table('tenants')->where('id', 1)->first();
        $this->assertNotNull($tenant);

        // 1. Cek info toko publik berdasarkan slug
        $infoRes = $this->getJson("/api/v2/crm/public/reseller-register/{$tenant->slug}");
        $infoRes->assertStatus(200)
            ->assertJsonPath('data.slug', $tenant->slug)
            ->assertJsonPath('data.name', $tenant->name);

        $badInfo = $this->getJson('/api/v2/crm/public/reseller-register/toko-tidak-ada-999');
        $badInfo->assertStatus(404);

        // 2. Submit pendaftaran mandiri dengan KYC + alamat lengkap
        $submitRes = $this->post("/api/v2/crm/public/reseller-register/{$tenant->slug}", [
            'name' => 'Budi Reseller Mandiri',
            'business_name' => 'Toko Budi Jaya',
            'phone' => '081288899900',
            'email' => 'budi.reseller@example.com',
            'identity_number' => '3273011234560001',
            'address' => 'Jl. Asia Afrika No. 88',
            'province' => 'Jawa Barat',
            'city' => 'Kota Bandung',
            'district' => 'Sumur Bandung',
            'village' => 'Braga',
            'postal_code' => '40111',
            'id_card_photo' => UploadedFile::fake()->image('ktp.jpg'),
            'selfie_photo' => UploadedFile::fake()->image('selfie.jpg'),
            'store_photo' => UploadedFile::fake()->image('toko.jpg'),
        ], ['Accept' => 'application/json']);

        $submitRes->assertStatus(201)
            ->assertJsonPath('data.verification_status', 'pending')
            ->assertJsonPath('data.business_name', 'Toko Budi Jaya');

        $customer = DB::table('customers')
            ->where('tenant_id', 1)
            ->where('identity_number', '3273011234560001')
            ->first();

        $this->assertNotNull($customer);
        $this->assertEquals(0, (int) $customer->is_active);
        $this->assertEquals('pending', $customer->verification_status);
        Storage::disk('local')->assertExists($customer->id_card_photo_path);
        Storage::disk('local')->assertExists($customer->selfie_photo_path);

        $this->assertDatabaseHas('customer_addresses', [
            'tenant_id' => 1,
            'customer_id' => $customer->id,
            'city' => 'Kota Bandung',
            'province' => 'Jawa Barat',
        ]);

        // 3. Kasir tidak boleh approve
        $cashier = User::where('email', 'kasir@salampos.id')->firstOrFail();
        $this->actingAs($cashier, 'sanctum')
            ->postJson("/api/v2/crm/customers/{$customer->id}/approve-reseller", [
                'credit_limit' => 5000000,
                'payment_term_days' => 14,
            ])
            ->assertStatus(403);

        // 4. Admin approve & tetapkan plafon kredit
        $admin = User::where('email', 'admin@salampos.id')->firstOrFail();
        $approveRes = $this->actingAs($admin, 'sanctum')
            ->postJson("/api/v2/crm/customers/{$customer->id}/approve-reseller", [
                'credit_limit' => 7500000,
                'payment_term_days' => 30,
            ]);

        $approveRes->assertStatus(200)
            ->assertJsonPath('data.verification_status', 'approved')
            ->assertJsonPath('data.is_active', true);

        $this->assertDatabaseHas('customer_credit_profiles', [
            'tenant_id' => 1,
            'customer_id' => $customer->id,
            'credit_limit' => 7500000,
            'payment_term_days' => 30,
        ]);
    }
}
