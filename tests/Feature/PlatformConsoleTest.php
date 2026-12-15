<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class PlatformConsoleTest extends TestCase
{
    private function actingAsSuperAdmin(): User
    {
        $superAdmin = User::where('role', 'super_admin')->firstOrFail();
        Sanctum::actingAs($superAdmin);
        return $superAdmin;
    }

    public function test_non_super_admin_cannot_access_platform_console_endpoints(): void
    {
        $cashier = User::where('role', 'cashier')->firstOrFail();
        Sanctum::actingAs($cashier);

        $this->getJson('/api/v2/platform/overview')->assertStatus(403);
        $this->getJson('/api/v2/platform/tenants')->assertStatus(403);
        $this->getJson('/api/v2/platform/plans')->assertStatus(403);
        $this->getJson('/api/v2/platform/billing')->assertStatus(403);
        $this->getJson('/api/v2/platform/announcements')->assertStatus(403);
        $this->getJson('/api/v2/platform/console-audit')->assertStatus(403);
    }

    public function test_super_admin_can_fetch_overview_tenants_billing_and_audit(): void
    {
        $this->actingAsSuperAdmin();

        $this->getJson('/api/v2/platform/overview')
            ->assertStatus(200)
            ->assertJsonPath('status', 'success')
            ->assertJsonStructure([
                'data' => [
                    'total_tenants',
                    'active_tenants',
                    'trial_tenants',
                    'total_transactions',
                    'total_gmv',
                    'estimated_mrr',
                    'onboarding_funnel',
                    'plan_distribution',
                    'recent_tenants',
                ],
            ]);

        $this->getJson('/api/v2/platform/tenants')
            ->assertStatus(200)
            ->assertJsonPath('status', 'success');

        $this->getJson('/api/v2/platform/billing')
            ->assertStatus(200)
            ->assertJsonPath('status', 'success');

        $this->getJson('/api/v2/platform/console-audit')
            ->assertStatus(200)
            ->assertJsonPath('status', 'success');
    }

    public function test_super_admin_can_create_and_update_subscription_plan(): void
    {
        $this->actingAsSuperAdmin();

        $code = 'TST' . rand(1000, 9999);
        $createRes = $this->postJson('/api/v2/platform/plans', [
            'code' => $code,
            'name' => 'Paket Audit Test',
            'description' => 'Deskripsi test',
            'price_monthly' => 199000,
            'price_yearly' => 1990000,
            'max_branches' => 2,
            'max_cashiers' => 4,
            'features' => ['Fitur A', 'Fitur B'],
        ]);

        $createRes->assertStatus(201)->assertJsonPath('status', 'success');
        $planId = $createRes->json('data.id');

        $this->putJson("/api/v2/platform/plans/{$planId}", [
            'name' => 'Paket Audit Updated',
            'description' => 'Deskripsi updated',
            'price_monthly' => 249000,
            'price_yearly' => 2490000,
            'max_branches' => 3,
            'max_cashiers' => 6,
            'features' => ['Fitur A', 'Fitur B', 'Fitur C'],
        ])->assertStatus(200)->assertJsonPath('status', 'success');

        // Cleanup test plan
        DB::table('plan_entitlements')->where('subscription_plan_id', $planId)->delete();
        DB::table('subscription_plans')->where('id', $planId)->delete();
    }

    public function test_super_admin_can_publish_and_toggle_announcement(): void
    {
        $this->actingAsSuperAdmin();

        $createRes = $this->postJson('/api/v2/platform/announcements', [
            'title' => 'Uji Pengumuman Global',
            'message' => 'Pesan uji coba dari automated test.',
            'level' => 'info',
        ]);

        $createRes->assertStatus(201)->assertJsonPath('status', 'success');
        $annId = $createRes->json('data.id');

        $this->postJson("/api/v2/platform/announcements/{$annId}/toggle")
            ->assertStatus(200)
            ->assertJsonPath('data.is_active', false);

        // Cleanup test announcement
        DB::table('system_notifications')->where('id', $annId)->delete();
    }

    public function test_super_admin_can_access_360_tenant_retention_tickets_team_and_health(): void
    {
        $this->actingAsSuperAdmin();

        $this->getJson('/api/v2/platform/tenants/1')
            ->assertStatus(200)
            ->assertJsonStructure([
                'data' => [
                    'tenant',
                    'available_plans',
                    'modules',
                    'domains',
                    'branches',
                    'staff',
                    'invoices',
                    'recent_sales',
                    'activity_logs',
                    'tickets',
                ],
            ]);

        $this->getJson('/api/v2/platform/retention')
            ->assertStatus(200)
            ->assertJsonStructure(['data' => ['summary', 'tenants']]);

        $this->getJson('/api/v2/platform/tickets')->assertStatus(200);
        $this->getJson('/api/v2/platform/team')->assertStatus(200);
        $this->getJson('/api/v2/platform/health')
            ->assertStatus(200)
            ->assertJsonPath('data.db_status', 'healthy')
            ->assertJsonStructure([
                'data' => [
                    'server_resources' => [
                        'hostname',
                        'os',
                        'is_container',
                        'environment_label',
                        'cpu' => ['cores', 'usage_percent'],
                        'memory' => ['total_bytes', 'used_bytes', 'free_bytes', 'usage_percent', 'source'],
                        'disk' => ['path', 'total_bytes', 'used_bytes', 'free_bytes', 'usage_percent'],
                    ],
                ],
            ]);

        $noteCreate = $this->postJson('/api/v2/platform/notes', [
            'title' => 'Catatan Uji',
            'content' => 'Isi catatan uji',
            'tag' => 'todo',
            'is_pinned' => true,
        ])->assertStatus(201);

        $noteId = $noteCreate->json('data.id');
        $this->getJson('/api/v2/platform/notes')->assertStatus(200);
        $this->putJson("/api/v2/platform/notes/{$noteId}", ['is_pinned' => false])->assertStatus(200);
        $this->deleteJson("/api/v2/platform/notes/{$noteId}")->assertStatus(200);
    }

    public function test_hybrid_plan_modules_grace_period_and_entitlements_api(): void
    {
        $this->actingAsSuperAdmin();

        $modRes = $this->getJson('/api/v2/platform/modules')->assertStatus(200);
        $moduleIds = collect($modRes->json('data'))->pluck('id')->take(3)->all();

        $code = 'HYB' . rand(1000, 9999);
        $createRes = $this->postJson('/api/v2/platform/plans', [
            'code' => $code,
            'name' => 'Paket Hybrid Uji',
            'price_monthly' => 299000,
            'price_yearly' => 2990000,
            'max_branches' => 2,
            'max_cashiers' => 5,
            'max_products' => 1000,
            'trial_days' => 21,
            'grace_period_days' => 7,
            'billing_tiers' => [
                ['months' => 1, 'discount_type' => 'percent', 'discount_value' => 0, 'is_active' => true],
                ['months' => 12, 'discount_type' => 'fixed_price', 'discount_value' => 2500000, 'is_active' => true],
            ],
            'module_ids' => $moduleIds,
        ])->assertStatus(201);

        $planId = $createRes->json('data.id');

        $plansRes = $this->getJson('/api/v2/platform/plans')->assertStatus(200);
        $created = collect($plansRes->json('data'))->firstWhere('id', $planId);
        $this->assertEquals(21, $created['trial_days']);
        $this->assertEquals(7, $created['grace_period_days']);
        $this->assertEquals(1000, $created['max_products']);
        $this->assertCount(3, $created['module_ids']);
        $tier1 = collect($created['billing_tiers'])->firstWhere('months', 1);
        $tier12 = collect($created['billing_tiers'])->firstWhere('months', 12);
        $this->assertTrue($tier1['is_active']);
        $this->assertEquals(2990000, $tier12['final_price']);
        $this->assertTrue($tier12['is_active']);

        $this->withHeader('X-Tenant-ID', '1')
            ->getJson('/api/v2/saas/entitlements')
            ->assertStatus(200)
            ->assertJsonStructure([
                'data' => ['lifecycle_state', 'grace_period_days', 'quotas', 'modules'],
            ]);

        // Cleanup
        DB::table('plan_modules')->where('subscription_plan_id', $planId)->delete();
        DB::table('plan_entitlements')->where('subscription_plan_id', $planId)->delete();
        DB::table('subscription_plans')->where('id', $planId)->delete();
    }

    public function test_custom_domain_resolves_to_tenant_storefront(): void
    {
        $this->actingAsSuperAdmin();

        $domain = 'tokoaudit' . rand(100, 999) . '.test';
        $addRes = $this->postJson('/api/v2/platform/tenants/1/domains', [
            'domain' => $domain,
            'domain_type' => 'custom',
        ])->assertStatus(201);

        $domainId = $addRes->json('data.id');

        $resolver = app(\App\Core\Tenancy\EcosystemResolver::class);
        $req = \Illuminate\Http\Request::create("https://{$domain}/");
        $resolved = $resolver->resolve($req);

        $this->assertEquals('storefront', $resolved['ecosystem']);
        $this->assertNotEmpty($resolved['store_slug']);

        // Cleanup
        $this->deleteJson("/api/v2/platform/tenants/1/domains/{$domainId}")->assertStatus(200);
    }

    public function test_tenant_admin_can_view_plans_and_submit_renewal_request(): void
    {
        $admin = User::where('email', 'admin@salampos.id')->firstOrFail();
        \Laravel\Sanctum\Sanctum::actingAs($admin);

        $plansRes = $this->getJson('/api/v2/saas/subscription-plans')->assertStatus(200);
        $firstPlanId = $plansRes->json('data.0.id');
        $this->assertNotNull($firstPlanId);

        $reqRes = $this->postJson('/api/v2/saas/subscription-requests', [
            'subscription_plan_id' => $firstPlanId,
            'duration_months' => 12,
            'notes' => 'Uji pengajuan perpanjangan 1 tahun',
        ])->assertStatus(201);

        $reqId = $reqRes->json('data.request_id');
        DB::table('system_notifications')->where('id', $reqId)->delete();
    }

    public function test_full_manual_and_automatic_saas_billing_flow(): void
    {
        $origSub = DB::table('tenant_subscriptions')->where('tenant_id', 1)->orderByDesc('id')->first();
        $admin = User::where('email', 'admin@salampos.id')->firstOrFail();
        $planId = DB::table('subscription_plans')->value('id');
        $this->assertNotNull($planId);

        // 1. Tenant creates manual transfer invoice
        \Laravel\Sanctum\Sanctum::actingAs($admin);
        $invRes = $this->postJson('/api/v2/saas/invoices', [
            'subscription_plan_id' => $planId,
            'duration_months' => 1,
            'payment_mode' => 'manual_transfer',
        ])->assertStatus(201);

        $invId = $invRes->json('data.id');
        $invNumber = $invRes->json('data.invoice_number');

        // 2. Tenant submits transfer confirmation
        $this->postJson("/api/v2/saas/invoices/{$invId}/upload-proof", [
            'sender_name' => 'Budi Santoso',
            'sender_bank' => 'BCA',
        ])->assertStatus(200)->assertJsonPath('data.status', 'pending_verification');

        // 3. Super Admin verifies and approves
        $this->actingAsSuperAdmin();
        $this->getJson('/api/v2/platform/billing/overview')
            ->assertStatus(200)
            ->assertJsonStructure(['data' => ['summary', 'invoices', 'subscriptions', 'payment_config']]);

        $this->postJson("/api/v2/platform/billing/invoices/{$invId}/verify", [
            'action' => 'approve',
        ])->assertStatus(200)->assertJsonPath('data.status', 'paid');

        // 4. Automatic gateway webhook flow
        \Laravel\Sanctum\Sanctum::actingAs($admin);
        $gwRes = $this->postJson('/api/v2/saas/invoices', [
            'subscription_plan_id' => $planId,
            'duration_months' => 1,
            'payment_mode' => 'payment_gateway',
        ])->assertStatus(201);
        $gwInvId = $gwRes->json('data.id');
        $gwInvNum = $gwRes->json('data.invoice_number');
        $gwPayable = (string) $gwRes->json('data.total_payable');

        $serverKey = 'test-midtrans-server-key';
        config(['services.payment_gateway.webhook_secret' => $serverKey]);
        $signatureKey = hash('sha512', $gwInvNum . '200' . $gwPayable . $serverKey);

        $this->postJson('/api/v2/platform/billing/webhook/midtrans', [
            'order_id' => $gwInvNum,
            'status_code' => '200',
            'gross_amount' => $gwPayable,
            'signature_key' => $signatureKey,
            'transaction_status' => 'settlement',
            'transaction_id' => 'MID-TEST-999',
        ])->assertStatus(200)->assertJsonPath('data.received', true);

        // Idempotency check: webhook kedua tidak memproses ulang
        $this->postJson('/api/v2/platform/billing/webhook/midtrans', [
            'order_id' => $gwInvNum,
            'status_code' => '200',
            'gross_amount' => $gwPayable,
            'signature_key' => $signatureKey,
            'transaction_status' => 'settlement',
            'transaction_id' => 'MID-TEST-999',
        ])->assertStatus(200)->assertJsonPath('data.already_paid', true);

        $this->assertEquals('paid', DB::table('saas_invoices')->where('id', $gwInvId)->value('status'));

        // Cleanup test invoices & restore subscription
        DB::table('saas_invoices')->whereIn('id', [$invId, $gwInvId])->delete();
        if ($origSub) {
            DB::table('tenant_subscriptions')->where('id', $origSub->id)->update([
                'subscription_plan_id' => $origSub->subscription_plan_id,
                'billing_cycle' => $origSub->billing_cycle,
                'status' => $origSub->status,
                'end_date' => $origSub->end_date,
                'updated_at' => $origSub->updated_at,
            ]);
        }
    }

    public function test_platform_notifications_inbox_and_pic_follow_up(): void
    {
        $superAdmin = $this->actingAsSuperAdmin();

        $tktRes = $this->postJson('/api/v2/platform/tickets', [
            'tenant_id' => 1,
            'subject' => 'Uji Notifikasi & PIC',
            'description' => 'Kendala test untuk notifikasi.',
            'priority' => 'high',
        ])->assertStatus(201);

        $notifId = $tktRes->json('data.id');

        $this->getJson('/api/v2/platform/notifications/inbox')
            ->assertStatus(200)
            ->assertJsonStructure(['data' => ['unread_count', 'items', 'staff_options']]);

        $this->postJson("/api/v2/platform/notifications/{$notifId}/follow-up", [
            'status' => 'resolved',
            'assigned_to_user_id' => $superAdmin->id,
            'follow_up_note' => 'Sudah dibantu oleh Super Admin.',
        ])->assertStatus(200)->assertJsonPath('data.status', 'resolved');

        $this->postJson('/api/v2/platform/notifications/read-all')->assertStatus(200);

        DB::table('system_notifications')->where('id', $notifId)->delete();
    }

    public function test_dynamic_addon_pricing_and_invoice_with_addons(): void
    {
        $this->actingAsSuperAdmin();

        $this->getJson('/api/v2/platform/addon-pricing')
            ->assertStatus(200)
            ->assertJsonStructure(['data' => ['branch_monthly', 'cashier_monthly', 'product_500_monthly']]);

        $this->putJson('/api/v2/platform/addon-pricing', [
            'branch_monthly' => 50000,
            'cashier_monthly' => 25000,
            'product_500_monthly' => 20000,
            'is_active' => true,
        ])->assertStatus(200);

        $admin = User::where('email', 'admin@salampos.id')->firstOrFail();
        $planId = DB::table('subscription_plans')->value('id');
        \Laravel\Sanctum\Sanctum::actingAs($admin);

        $invRes = $this->postJson('/api/v2/saas/invoices', [
            'subscription_plan_id' => $planId,
            'duration_months' => 1,
            'payment_mode' => 'manual_transfer',
            'addon_branches' => 1,
            'addon_cashiers' => 2,
            'addon_product_packs' => 1,
        ])->assertStatus(201);

        $invId = $invRes->json('data.id');
        $stored = DB::table('saas_invoices')->where('id', $invId)->first();
        $this->assertNotNull($stored->addon_payload);
        $decoded = json_decode($stored->addon_payload, true);
        $this->assertEquals(1, $decoded['addon_extra_branches']);
        $this->assertEquals(2, $decoded['addon_extra_cashiers']);
        $this->assertEquals(500, $decoded['addon_extra_products']);
        $this->assertEquals((50000 + 50000 + 20000) * 1, $decoded['addon_amount']);

        DB::table('saas_invoices')->where('id', $invId)->delete();
    }

    public function test_qris_payment_channel_and_professional_invoice_verification(): void
    {
        $this->actingAsSuperAdmin();
        $origSub = DB::table('tenant_subscriptions')->where('tenant_id', 1)->orderByDesc('id')->first();
        $origConfig = DB::table('tenant_settings')
            ->where('tenant_id', 1)
            ->where('setting_key', 'platform_payment_config')
            ->first();

        $this->putJson('/api/v2/platform/billing/payment-config', [
            'manual_transfer_enabled' => true,
            'manual_banks' => [
                ['bank_name' => 'BCA', 'account_number' => '1234567890', 'account_holder' => 'PT SalamPOS Teknologi Indonesia'],
            ],
            'qris_enabled' => true,
            'qris_merchant_name' => 'SalamPOS Official Test',
            'qris_nmid' => 'ID1020304050',
            'gateway_enabled' => false,
            'gateway_provider' => 'midtrans',
            'gateway_mode' => 'sandbox',
        ])->assertStatus(200)->assertJsonPath('data.qris_enabled', true);

        $qrisFile = UploadedFile::fake()->create('qris.png', 20, 'image/png');
        $uploadRes = $this->post('/api/v2/platform/billing/qris-image', [
            'qris_image' => $qrisFile,
        ])->assertStatus(200);
        $this->assertTrue((bool) $uploadRes->json('data.has_qris_image'));
        $storedQrisPath = $uploadRes->json('data.qris_image_path');

        $this->get('/api/v2/saas/qris-image')->assertStatus(200);

        $admin = User::where('email', 'admin@salampos.id')->firstOrFail();
        $planId = DB::table('subscription_plans')->value('id');
        \Laravel\Sanctum\Sanctum::actingAs($admin);

        $invRes = $this->postJson('/api/v2/saas/invoices', [
            'subscription_plan_id' => $planId,
            'duration_months' => 1,
            'payment_mode' => 'qris',
        ])->assertStatus(201);

        $invId = $invRes->json('data.id');
        $this->assertEquals('QRIS Statis', $invRes->json('data.payment_channel'));

        // Blind approval on unpaid invoice must be blocked (422)
        $this->actingAsSuperAdmin();
        $this->postJson("/api/v2/platform/billing/invoices/{$invId}/verify", [
            'action' => 'approve',
        ])->assertStatus(422)->assertJsonPath('error_code', 'ERR_VERIFICATION_DETAILS_REQUIRED');

        // Approval with sender details, reference, and proof file succeeds
        $proofFile = UploadedFile::fake()->create('bukti_qris.png', 30, 'image/png');
        $this->post("/api/v2/platform/billing/invoices/{$invId}/verify", [
            'action' => 'approve',
            'sender_name' => 'Toko Audit QRIS',
            'sender_bank' => 'QRIS GoPay',
            'payment_reference' => 'REF-QRIS-001',
            'admin_notes' => 'Terverifikasi cocok dengan mutasi.',
            'proof' => $proofFile,
        ])->assertStatus(200)->assertJsonPath('data.status', 'paid');

        $this->get("/api/v2/platform/billing/invoices/{$invId}/proof")->assertStatus(200);

        $invRow = DB::table('saas_invoices')->where('id', $invId)->first();
        if ($invRow?->proof_path && Storage::disk('local')->exists($invRow->proof_path)) {
            Storage::disk('local')->delete($invRow->proof_path);
        }
        if ($storedQrisPath && Storage::disk('public')->exists($storedQrisPath)) {
            Storage::disk('public')->delete($storedQrisPath);
        }
        DB::table('saas_invoices')->where('id', $invId)->delete();
        if ($origSub) {
            DB::table('tenant_subscriptions')->where('id', $origSub->id)->update([
                'subscription_plan_id' => $origSub->subscription_plan_id,
                'billing_cycle' => $origSub->billing_cycle,
                'status' => $origSub->status,
                'end_date' => $origSub->end_date,
                'updated_at' => $origSub->updated_at,
            ]);
        }
        if ($origConfig) {
            DB::table('tenant_settings')
                ->where('tenant_id', 1)
                ->where('setting_key', 'platform_payment_config')
                ->update(['setting_value' => $origConfig->setting_value, 'updated_at' => $origConfig->updated_at]);
        } else {
            DB::table('tenant_settings')
                ->where('tenant_id', 1)
                ->where('setting_key', 'platform_payment_config')
                ->delete();
        }
    }

    public function test_tenant_audit_trail_separates_internal_and_platform_logs_with_rbac(): void
    {
        // 1. Kasir tidak boleh mengakses Audit Trail Tenant (403)
        $cashier = User::where('role', 'cashier')->firstOrFail();
        \Laravel\Sanctum\Sanctum::actingAs($cashier);
        $this->getJson('/api/v2/saas/audit-trail')
            ->assertStatus(403)
            ->assertJsonPath('error_code', 'ERR_AUDIT_FORBIDDEN');

        // 2. Super Admin membuka Support Mode session (log Platform)
        $this->actingAsSuperAdmin();
        $this->postJson('/api/v2/platform/tenants/1/impersonate-session', [])
            ->assertStatus(200)
            ->assertJsonPath('data.logged', true);

        // 3. Tenant Admin melakukan update pengaturan pajak (log Internal) lalu membaca Audit Trail
        $admin = User::where('email', 'admin@salampos.id')->firstOrFail();
        \Laravel\Sanctum\Sanctum::actingAs($admin);

        $origTaxSetting = DB::table('tenant_settings')
            ->where('tenant_id', 1)
            ->where('setting_key', 'store_tax_settings')
            ->first();

        $this->putJson('/api/v2/saas/store-settings/tax', [
            'tax_enabled' => true,
            'tax_name' => 'PPN Audit',
            'tax_rate' => 11,
            'tax_inclusive' => false,
            'rounding_mode' => 0,
            'rounding_label' => 'Pembulatan Kasir',
            'rounding_direction' => 'nearest',
        ])->assertStatus(200);

        $res = $this->getJson('/api/v2/saas/audit-trail')->assertStatus(200);
        $res->assertJsonStructure([
            'data' => [
                'summary' => ['internal_today_count', 'sensitive_count', 'platform_events_count', 'support_sessions_count'],
                'branches',
                'actors',
                'internal_activities',
                'platform_activities',
            ],
        ]);

        $internalActions = collect($res->json('data.internal_activities'))->pluck('action')->all();
        $platformActivities = collect($res->json('data.platform_activities'));
        $platformActions = $platformActivities->pluck('action')->all();

        $this->assertContains('TAX_POLICY_UPDATED', $internalActions);
        $this->assertContains('SUPPORT_IMPERSONATION_STARTED', $platformActions);
        $supportEntry = $platformActivities->firstWhere('action', 'SUPPORT_IMPERSONATION_STARTED');
        $this->assertEquals('normal', $supportEntry['severity'] ?? null);

        // Cleanup test logs & restore tax setting
        DB::table('activity_logs')
            ->where('tenant_id', 1)
            ->whereIn('action', ['TAX_POLICY_UPDATED', 'SUPPORT_IMPERSONATION_STARTED'])
            ->where('created_at', '>=', now()->subMinutes(2))
            ->delete();

        if ($origTaxSetting) {
            DB::table('tenant_settings')
                ->where('tenant_id', 1)
                ->where('setting_key', 'store_tax_settings')
                ->update(['setting_value' => $origTaxSetting->setting_value, 'updated_at' => $origTaxSetting->updated_at]);
        }
    }

    public function test_platform_finance_treasury_rbac_auto_invoice_sync_and_manual_tx(): void
    {
        // 1. Non-finance role receives 403 ERR_PLATFORM_FINANCE_ONLY
        $tenantAdmin = User::where('email', 'owner@salampos.id')->firstOrFail();
        \Laravel\Sanctum\Sanctum::actingAs($tenantAdmin);

        $this->getJson('/api/v2/platform/finance/overview')
            ->assertStatus(403)
            ->assertJsonPath('error_code', 'ERR_PLATFORM_FINANCE_ONLY');

        // 2. Super Admin accesses overview (auto-seeds default accounts)
        $superAdmin = User::where('email', 'superadmin@salam.id')->firstOrFail();
        \Laravel\Sanctum\Sanctum::actingAs($superAdmin);

        $overviewRes = $this->getJson('/api/v2/platform/finance/overview')
            ->assertStatus(200)
            ->assertJsonStructure([
                'data' => [
                    'summary' => ['total_balance', 'income_this_month', 'expense_this_month', 'net_profit_this_month', 'profit_margin_pct'],
                    'monthly_trend',
                    'accounts',
                    'transactions',
                    'pnl' => ['period', 'income_by_category', 'expense_by_category', 'total_income', 'total_expense', 'net_profit'],
                    'categories' => ['income', 'expense'],
                ],
            ]);

        $accounts = $overviewRes->json('data.accounts');
        $this->assertNotEmpty($accounts);
        $sourceAccountId = $accounts[0]['id'];

        // 3. Create & update a custom platform finance account
        $createAccRes = $this->postJson('/api/v2/platform/finance/accounts', [
            'code' => 'TEST-FIN-' . time(),
            'name' => 'Rekening Test PHPUnit',
            'account_type' => 'bank',
            'account_number' => '1234567890',
            'account_holder' => 'PT SalamPOS Test',
            'opening_balance' => 1000000,
        ])->assertStatus(201);

        $testAccId = $createAccRes->json('data.id');
        $this->assertNotNull($testAccId);

        $this->putJson("/api/v2/platform/finance/accounts/{$testAccId}", [
            'name' => 'Rekening Test PHPUnit Updated',
            'account_type' => 'bank',
            'opening_balance' => 1500000,
            'is_active' => true,
        ])->assertStatus(200);

        // 4. Record expense and transfer transactions
        $expRes = $this->postJson('/api/v2/platform/finance/transactions', [
            'tx_type' => 'expense',
            'account_id' => $testAccId,
            'category' => 'Infrastruktur Cloud & Server',
            'amount' => 250000,
            'tx_date' => now()->toDateString(),
            'description' => 'Test biaya server PHPUnit',
        ])->assertStatus(201);
        $expTxId = $expRes->json('data.id');

        $trfRes = $this->postJson('/api/v2/platform/finance/transactions', [
            'tx_type' => 'transfer',
            'account_id' => $testAccId,
            'to_account_id' => $sourceAccountId,
            'category' => 'Transfer Antar Rekening',
            'amount' => 100000,
            'tx_date' => now()->toDateString(),
            'description' => 'Test transfer kas PHPUnit',
        ])->assertStatus(201);
        $trfTxId = $trfRes->json('data.id');

        // 5. Approving a pending SaaS invoice auto-records income once (idempotent)
        $planId = DB::table('subscription_plans')->value('id');
        $invoiceNumber = 'INV-TEST-FIN-' . time();
        $invoiceId = DB::table('saas_invoices')->insertGetId([
            'tenant_id' => 1,
            'subscription_plan_id' => $planId,
            'invoice_number' => $invoiceNumber,
            'duration_months' => 1,
            'amount' => 399000,
            'unique_code' => 123,
            'total_payable' => 399123,
            'payment_mode' => 'manual_transfer',
            'status' => 'pending_verification',
            'due_date' => now()->addDays(7)->toDateString(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->postJson("/api/v2/platform/billing/invoices/{$invoiceId}/verify", [
            'action' => 'approve',
            'notes' => 'Auto sync finance test',
        ])->assertStatus(200);

        $recordedCount = DB::table('platform_finance_transactions')
            ->where('saas_invoice_id', $invoiceId)
            ->where('tx_type', 'income')
            ->count();
        $this->assertEquals(1, $recordedCount);

        // Overview refresh remains idempotent
        $this->getJson('/api/v2/platform/finance/overview')->assertStatus(200);
        $this->assertEquals(
            1,
            DB::table('platform_finance_transactions')->where('saas_invoice_id', $invoiceId)->count()
        );

        // Cleanup test records
        DB::table('platform_finance_transactions')
            ->whereIn('id', array_filter([$expTxId, $trfTxId]))
            ->delete();
        DB::table('platform_finance_transactions')
            ->where('saas_invoice_id', $invoiceId)
            ->delete();
        DB::table('platform_finance_accounts')
            ->where('id', $testAccId)
            ->delete();
        DB::table('saas_invoices')
            ->where('id', $invoiceId)
            ->delete();
    }

    public function test_billing_payment_channels_sync_with_platform_finance_accounts(): void
    {
        $superAdmin = User::where('email', 'superadmin@salam.id')->firstOrFail();
        \Laravel\Sanctum\Sanctum::actingAs($superAdmin);

        $origPaymentConfigRow = DB::table('tenant_settings')
            ->where('tenant_id', 1)
            ->where('setting_key', 'platform_payment_config')
            ->first();

        // 1. Create a bank account in Platform Finance with is_billing_channel = true
        $createRes = $this->postJson('/api/v2/platform/finance/accounts', [
            'code' => 'BANK-SYNC-' . time(),
            'name' => 'Bank BSI Operasional',
            'account_type' => 'bank',
            'bank_name' => 'BSI',
            'account_number' => '7788990011',
            'account_holder' => 'PT SalamPOS Sync Test',
            'opening_balance' => 0,
            'is_billing_channel' => true,
        ])->assertStatus(201);

        $syncAccId = (int) $createRes->json('data.id');

        // 2. Verify it appears in Billing Overview payment_config.manual_banks
        $billingOverview = $this->getJson('/api/v2/platform/billing/overview')->assertStatus(200);
        $paymentConfig = $billingOverview->json('data.payment_config');
        $foundInBilling = collect($paymentConfig['manual_banks'])->firstWhere('account_id', $syncAccId);
        $this->assertNotNull($foundInBilling);
        $this->assertEquals('7788990011', $foundInBilling['account_number']);

        // 3. Select / deselect bank account from Billing Payment Config via selected_bank_account_ids
        $otherBankIds = collect($paymentConfig['available_bank_accounts'] ?? [])
            ->pluck('id')
            ->filter(fn ($id) => (int) $id !== $syncAccId)
            ->values()
            ->all();

        $this->putJson('/api/v2/platform/billing/payment-config', [
            'manual_transfer_enabled' => $paymentConfig['manual_transfer_enabled'],
            'selected_bank_account_ids' => $otherBankIds,
            'qris_enabled' => $paymentConfig['qris_enabled'],
            'qris_merchant_name' => $paymentConfig['qris_merchant_name'],
            'qris_nmid' => $paymentConfig['qris_nmid'],
            'qris_notes' => $paymentConfig['qris_notes'],
            'gateway_enabled' => $paymentConfig['gateway_enabled'],
            'gateway_provider' => $paymentConfig['gateway_provider'],
            'gateway_mode' => $paymentConfig['gateway_mode'],
            'gateway_client_key' => $paymentConfig['gateway_client_key'],
            'gateway_server_key' => $paymentConfig['gateway_server_key'],
        ])->assertStatus(200);

        $accAfterDeselect = DB::table('platform_finance_accounts')->where('id', $syncAccId)->first();
        $this->assertFalse((bool) $accAfterDeselect->is_billing_channel);

        // 4. Edit account details from Platform Finance (single source of truth) & re-enable billing channel -> syncs to Billing
        $this->putJson("/api/v2/platform/finance/accounts/{$syncAccId}", [
            'name' => 'Bank BSI Operasional',
            'account_type' => 'bank',
            'bank_name' => 'BSI',
            'account_number' => '7788990033',
            'account_holder' => 'PT SalamPOS Updated Finance',
            'opening_balance' => 0,
            'is_active' => true,
            'is_billing_channel' => true,
        ])->assertStatus(200);

        $billingOverview2 = $this->getJson('/api/v2/platform/billing/overview')->assertStatus(200);
        $foundAfterFinEdit = collect($billingOverview2->json('data.payment_config.manual_banks'))
            ->firstWhere('account_id', $syncAccId);
        $this->assertEquals('7788990033', $foundAfterFinEdit['account_number']);
        $this->assertEquals('PT SalamPOS Updated Finance', $foundAfterFinEdit['account_holder']);

        // Cleanup test account and restore original payment config
        DB::table('platform_finance_accounts')->where('id', $syncAccId)->delete();
        if ($origPaymentConfigRow) {
            DB::table('tenant_settings')
                ->where('tenant_id', 1)
                ->where('setting_key', 'platform_payment_config')
                ->update([
                    'setting_value' => $origPaymentConfigRow->setting_value,
                    'updated_at' => $origPaymentConfigRow->updated_at,
                ]);
        }
    }

    public function test_tenant_can_create_and_list_support_tickets_visible_in_platform(): void
    {
        $tenantAdmin = User::where('email', 'owner@salampos.id')->firstOrFail();
        \Laravel\Sanctum\Sanctum::actingAs($tenantAdmin);

        $createRes = $this->postJson('/api/v2/saas/support-tickets', [
            'subject' => 'Kendala Printer Struk PHPUnit',
            'priority' => 'high',
            'description' => 'Printer thermal 58mm tidak merespons setelah ganti kertas.',
        ])->assertStatus(201);

        $ticketId = (int) $createRes->json('data.id');
        $this->assertGreaterThan(0, $ticketId);

        // Tenant can see their ticket
        $tenantList = $this->getJson('/api/v2/saas/support-tickets')->assertStatus(200);
        $this->assertTrue(collect($tenantList->json('data'))->contains('id', $ticketId));

        // Platform Super Admin can see the same ticket in Platform Console
        $superAdmin = User::where('email', 'superadmin@salam.id')->firstOrFail();
        \Laravel\Sanctum\Sanctum::actingAs($superAdmin);

        $platformList = $this->getJson('/api/v2/platform/tickets')->assertStatus(200);
        $this->assertTrue(collect($platformList->json('data'))->contains('id', $ticketId));

        // Cleanup test ticket & activity log
        DB::table('system_notifications')->where('id', $ticketId)->delete();
        DB::table('activity_logs')
            ->where('action', 'TENANT_SUPPORT_TICKET_CREATED')
            ->where('subject_id', $ticketId)
            ->delete();
    }

    public function test_platform_finance_and_support_roles_login_and_rbac(): void
    {
        $superAdmin = User::where('email', 'superadmin@salam.id')->firstOrFail();
        \Laravel\Sanctum\Sanctum::actingAs($superAdmin);

        $finEmail = 'fin.test.' . time() . '@salam.id';
        $supEmail = 'sup.test.' . time() . '@salam.id';

        $finUserId = (int) $this->postJson('/api/v2/platform/team', [
            'name' => 'Tim Finance Test',
            'email' => $finEmail,
            'password' => 'Secret1234!',
            'role' => 'platform_finance',
        ])->assertStatus(201)->json('data.id');

        $supUserId = (int) $this->postJson('/api/v2/platform/team', [
            'name' => 'Tim Support Test',
            'email' => $supEmail,
            'password' => 'Secret1234!',
            'role' => 'platform_support',
        ])->assertStatus(201)->json('data.id');

        // 1. Login as platform_finance
        $finLogin = $this->postJson('/api/v2/auth/login', [
            'email' => $finEmail,
            'password' => 'Secret1234!',
        ])->assertStatus(200)->assertJsonPath('data.role', 'platform_finance');
        $this->assertNotEmpty($finLogin->json('data.token'));

        \Laravel\Sanctum\Sanctum::actingAs(User::findOrFail($finUserId));
        $this->getJson('/api/v2/platform/overview')->assertStatus(200);
        $this->getJson('/api/v2/platform/finance/overview')->assertStatus(200);
        $this->getJson('/api/v2/platform/billing/overview')->assertStatus(200);
        $this->getJson('/api/v2/platform/team')->assertStatus(403);
        $this->getJson('/api/v2/platform/tenants')->assertStatus(403);

        // 2. Login as platform_support
        $supLogin = $this->postJson('/api/v2/auth/login', [
            'email' => $supEmail,
            'password' => 'Secret1234!',
        ])->assertStatus(200)->assertJsonPath('data.role', 'platform_support');
        $this->assertNotEmpty($supLogin->json('data.token'));

        \Laravel\Sanctum\Sanctum::actingAs(User::findOrFail($supUserId));
        $this->getJson('/api/v2/platform/overview')->assertStatus(200);
        $this->getJson('/api/v2/platform/tenants')->assertStatus(200);
        $this->getJson('/api/v2/platform/tickets')->assertStatus(200);
        $this->getJson('/api/v2/platform/finance/overview')->assertStatus(403);
        $this->getJson('/api/v2/platform/team')->assertStatus(403);

        // Cleanup
        DB::table('personal_access_tokens')
            ->where('tokenable_type', User::class)
            ->whereIn('tokenable_id', [$finUserId, $supUserId])
            ->delete();
        DB::table('users')->whereIn('id', [$finUserId, $supUserId])->delete();
        DB::table('activity_logs')
            ->where('action', 'PLATFORM_STAFF_ADDED')
            ->whereIn('subject_id', [$finUserId, $supUserId])
            ->delete();
    }

    public function test_tenant_employee_creation_and_login_flow(): void
    {
        $tenantAdmin = User::where('email', 'owner@salampos.id')->firstOrFail();
        \Laravel\Sanctum\Sanctum::actingAs($tenantAdmin);

        // 1. Verify StoreSettings employee quota guard works when plan limit is reached
        $empEmail = 'spv.test.' . time() . '@salampos.id';
        $quotaRes = $this->postJson('/api/v2/saas/store-settings/employees', [
            'name' => 'Supervisor Uji Coba',
            'email' => $empEmail,
            'role' => 'supervisor',
            'password' => 'Kasir1234!',
        ]);
        $this->assertContains($quotaRes->status(), [201, 422]);

        if ($quotaRes->status() === 201) {
            $empId = (int) $quotaRes->json('data.id');
        } else {
            // Create employee record directly to verify tenant employee login & RBAC
            $empId = DB::table('users')->insertGetId([
                'name' => 'Supervisor Uji Coba',
                'email' => $empEmail,
                'role' => 'supervisor',
                'status' => 'active',
                'password' => \Illuminate\Support\Facades\Hash::make('Kasir1234!'),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            DB::table('tenant_users')->insert([
                'tenant_id' => 1,
                'user_id' => $empId,
                'membership_status' => 'active',
                'joined_at' => now(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            $branchId = (int) DB::table('branches')->where('tenant_id', 1)->where('status', 'active')->value('id');
            if ($branchId > 0) {
                DB::table('user_branch_access')->insert([
                    'tenant_id' => 1,
                    'user_id' => $empId,
                    'branch_id' => $branchId,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        }

        // 2. Employee can log in and receive tenant + branch + supervisor role (from users.role fallback)
        $empLogin = $this->postJson('/api/v2/auth/login', [
            'email' => $empEmail,
            'password' => 'Kasir1234!',
        ])->assertStatus(200)->assertJsonPath('data.role', 'supervisor');

        $this->assertNotEmpty($empLogin->json('data.token'));
        $this->assertNotNull($empLogin->json('data.tenant.id'));

        \Laravel\Sanctum\Sanctum::actingAs(User::findOrFail($empId), ['tenant:1', 'branch:1', 'role:supervisor']);
        $this->withHeader('X-Tenant-ID', '1')->getJson('/api/v2/pos/history')->assertStatus(200);
        $this->withHeader('X-Tenant-ID', '1')->getJson('/api/v2/platform/overview')->assertStatus(403);

        // Cleanup employee
        DB::table('personal_access_tokens')
            ->where('tokenable_type', User::class)
            ->where('tokenable_id', $empId)
            ->delete();
        DB::table('user_branch_access')->where('user_id', $empId)->delete();
        DB::table('tenant_users')->where('user_id', $empId)->delete();
        DB::table('users')->where('id', $empId)->delete();
    }
}
