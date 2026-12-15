<?php

namespace Tests\Feature;

use App\Modules\CRM\Application\Services\LoyaltyPointService;
use App\Modules\CRM\Domain\Models\Customer;
use App\Modules\CRM\Domain\Models\CustomerGroup;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class CrmSettingsTest extends TestCase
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

    public function test_admin_can_get_and_update_crm_loyalty_and_credit_settings(): void
    {
        $getRes = $this->withHeader('Authorization', "Bearer {$this->token}")
            ->getJson('/api/v2/crm/settings');

        $getRes->assertStatus(200)
            ->assertJsonPath('status', 'success')
            ->assertJsonStructure([
                'data' => [
                    'earnPerAmount',
                    'pointValue',
                    'minRedeemPoints',
                    'showPointsOnReceipt',
                    'tiers',
                    'defaultPaymentTerms',
                    'blockOverdueCredit',
                ],
            ]);

        $payload = [
            'earnPerAmount' => 5000,
            'pointValue' => 250,
            'minRedeemPoints' => 20,
            'showPointsOnReceipt' => false,
            'tiers' => [
                ['name' => 'Reguler', 'discountPercent' => 0, 'pointMultiplier' => 1, 'minPoints' => 0],
                ['name' => 'Silver', 'discountPercent' => 3, 'pointMultiplier' => 1.5, 'minPoints' => 100],
                ['name' => 'Gold', 'discountPercent' => 6, 'pointMultiplier' => 2, 'minPoints' => 400],
                ['name' => 'Reseller', 'discountPercent' => 10, 'pointMultiplier' => 1, 'minPoints' => 0],
            ],
            'defaultPaymentTerms' => 30,
            'blockOverdueCredit' => true,
        ];

        $putRes = $this->withHeader('Authorization', "Bearer {$this->token}")
            ->putJson('/api/v2/crm/settings', $payload);

        $putRes->assertStatus(200)
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('data.earnPerAmount', 5000)
            ->assertJsonPath('data.pointValue', 250)
            ->assertJsonPath('data.minRedeemPoints', 20)
            ->assertJsonPath('data.defaultPaymentTerms', 30);

        $this->assertDatabaseHas('loyalty_programs', [
            'tenant_id' => 1,
            'is_active' => 1,
            'points_per_amount' => 5000,
            'redemption_value' => 250,
        ]);

        $this->assertDatabaseHas('tenant_settings', [
            'tenant_id' => 1,
            'setting_key' => 'crm_loyalty_settings',
        ]);
    }

    public function test_earn_points_applies_tier_multiplier_from_crm_settings(): void
    {
        $this->withHeader('Authorization', "Bearer {$this->token}")
            ->putJson('/api/v2/crm/settings', [
                'earnPerAmount' => 10000,
                'pointValue' => 100,
                'minRedeemPoints' => 10,
                'showPointsOnReceipt' => true,
                'tiers' => [
                    ['name' => 'Reguler', 'discountPercent' => 0, 'pointMultiplier' => 1, 'minPoints' => 0],
                    ['name' => 'Silver', 'discountPercent' => 2, 'pointMultiplier' => 1.5, 'minPoints' => 150],
                    ['name' => 'Gold', 'discountPercent' => 5, 'pointMultiplier' => 2, 'minPoints' => 500],
                    ['name' => 'Reseller', 'discountPercent' => 8, 'pointMultiplier' => 1, 'minPoints' => 0],
                ],
                'defaultPaymentTerms' => 14,
                'blockOverdueCredit' => true,
            ])
            ->assertStatus(200);

        $goldGroup = CustomerGroup::withoutGlobalScopes()->firstOrCreate(
            ['tenant_id' => 1, 'group_code' => 'GOLD-TEST'],
            ['group_name' => 'Gold', 'is_active' => true]
        );

        $customer = Customer::withoutGlobalScopes()->create([
            'tenant_id' => 1,
            'customer_code' => 'CUST-GOLD-TEST',
            'customer_type' => 'individual',
            'name' => 'Member Gold Test',
            'is_active' => true,
        ]);

        DB::table('customer_group_assignments')->insert([
            'tenant_id' => 1,
            'customer_id' => $customer->id,
            'customer_group_id' => $goldGroup->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        /** @var LoyaltyPointService $service */
        $service = app(LoyaltyPointService::class);
        $tx = $service->earnPoints(1, $customer->id, 100000, 999999);

        $this->assertNotNull($tx);
        // 100.000 / 10.000 = 10 base points * 2x (Gold) = 20 points
        $this->assertEquals(20.0, (float) $tx->points);
    }

    public function test_credit_check_enforces_detailed_reseller_tempo_rules(): void
    {
        $this->withHeader('Authorization', "Bearer {$this->token}")
            ->putJson('/api/v2/crm/settings', [
                'earnPerAmount' => 10000,
                'pointValue' => 100,
                'minRedeemPoints' => 10,
                'showPointsOnReceipt' => true,
                'tiers' => [
                    ['name' => 'Reguler', 'discountPercent' => 0, 'pointMultiplier' => 1, 'minPoints' => 0],
                    ['name' => 'Silver', 'discountPercent' => 2, 'pointMultiplier' => 1.5, 'minPoints' => 150],
                    ['name' => 'Gold', 'discountPercent' => 5, 'pointMultiplier' => 2, 'minPoints' => 500],
                    ['name' => 'Reseller', 'discountPercent' => 8, 'pointMultiplier' => 1, 'minPoints' => 0],
                ],
                'defaultPaymentTerms' => 14,
                'defaultCreditLimit' => 5000000,
                'minTempoTransaction' => 100000,
                'maxUnpaidInvoices' => 3,
                'overdueGraceDays' => 0,
                'blockOverdueCredit' => true,
                'resellerOnlyTempo' => true,
            ])
            ->assertStatus(200);

        $indiv = Customer::withoutGlobalScopes()->create([
            'tenant_id' => 1,
            'customer_code' => 'CUST-IND-TEMPO',
            'customer_type' => 'individual',
            'name' => 'Pelanggan Biasa',
            'is_active' => true,
        ]);

        // Individu ditolak karena resellerOnlyTempo = true
        $resIndiv = $this->withHeader('Authorization', "Bearer {$this->token}")
            ->postJson('/api/v2/crm/customers/credit/check', [
                'customer_id' => $indiv->id,
                'amount' => 200000,
            ]);
        $resIndiv->assertStatus(200)
            ->assertJsonPath('data.allowed', false);

        $reseller = Customer::withoutGlobalScopes()->create([
            'tenant_id' => 1,
            'customer_code' => 'CUST-RES-TEMPO',
            'customer_type' => 'business',
            'name' => 'Toko Reseller Mitra',
            'is_active' => true,
        ]);

        DB::table('customer_credit_profiles')->insert([
            'tenant_id' => 1,
            'customer_id' => $reseller->id,
            'credit_limit' => 2000000,
            'payment_term_days' => 14,
            'allow_overdue_sales' => false,
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // Di bawah minTempoTransaction (100.000) -> ditolak
        $resBelowMin = $this->withHeader('Authorization', "Bearer {$this->token}")
            ->postJson('/api/v2/crm/customers/credit/check', [
                'customer_id' => $reseller->id,
                'amount' => 50000,
            ]);
        $resBelowMin->assertStatus(200)
            ->assertJsonPath('data.allowed', false);

        // Di atas minTempoTransaction dan masih dalam plafon -> diizinkan
        $resAllowed = $this->withHeader('Authorization', "Bearer {$this->token}")
            ->postJson('/api/v2/crm/customers/credit/check', [
                'customer_id' => $reseller->id,
                'amount' => 500000,
            ]);
        $resAllowed->assertStatus(200)
            ->assertJsonPath('data.allowed', true);
    }

    public function test_anti_fraud_registration_and_daily_point_cap(): void
    {
        $this->withHeader('Authorization', "Bearer {$this->token}")
            ->putJson('/api/v2/crm/settings', [
                'earnPerAmount' => 10000,
                'pointValue' => 100,
                'minRedeemPoints' => 10,
                'showPointsOnReceipt' => true,
                'tiers' => [
                    ['name' => 'Reguler', 'discountPercent' => 0, 'pointMultiplier' => 1, 'minPoints' => 0],
                    ['name' => 'Silver', 'discountPercent' => 2, 'pointMultiplier' => 1.5, 'minPoints' => 150],
                    ['name' => 'Gold', 'discountPercent' => 5, 'pointMultiplier' => 2, 'minPoints' => 500],
                    ['name' => 'Reseller', 'discountPercent' => 8, 'pointMultiplier' => 1, 'minPoints' => 0],
                ],
                'defaultPaymentTerms' => 14,
                'blockOverdueCredit' => true,
                'requirePhoneForMember' => true,
                'restrictResellerAndCreditToAdmin' => true,
                'maxMemberTransactionsPerDay' => 1,
            ])
            ->assertStatus(200);

        // 1. Pendaftaran tanpa No. HP ditolak
        $noPhoneRes = $this->withHeader('Authorization', "Bearer {$this->token}")
            ->postJson('/api/v2/crm/customers', [
                'customer_type' => 'individual',
                'name' => 'Member Tanpa HP',
            ]);
        $noPhoneRes->assertStatus(422)
            ->assertJsonPath('error_code', 'ERR_PHONE_REQUIRED');

        // 2. Kasir dilarang mendaftarkan Reseller / Plafon Kredit
        $cashier = \App\Models\User::where('email', 'kasir@salampos.id')->firstOrFail();
        $cashierRes = $this->actingAs($cashier, 'sanctum')
            ->postJson('/api/v2/crm/customers', [
                'customer_type' => 'business',
                'name' => 'Reseller Ilegal Kasir',
                'phone' => '081233344455',
                'credit_limit' => 5000000,
            ]);
        $cashierRes->assertStatus(403)
            ->assertJsonPath('error_code', 'ERR_ADMIN_ONLY_RESELLER_CREDIT');

        // 3. Batas maksimal transaksi poin per hari (1x/hari)
        $member = Customer::withoutGlobalScopes()->create([
            'tenant_id' => 1,
            'customer_code' => 'CUST-CAP-DAY',
            'customer_type' => 'individual',
            'name' => 'Member Cap Harian',
            'phone' => '+6281277788899',
            'is_active' => true,
        ]);

        /** @var LoyaltyPointService $service */
        $service = app(LoyaltyPointService::class);
        $tx1 = $service->earnPoints(1, $member->id, 50000, 888001);
        $tx2 = $service->earnPoints(1, $member->id, 50000, 888002);

        $this->assertNotNull($tx1);
        $this->assertNull($tx2);
    }
}
