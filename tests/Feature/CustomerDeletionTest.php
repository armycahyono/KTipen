<?php

namespace Tests\Feature;

use App\Modules\CRM\Domain\Models\Customer;
use App\Modules\Finance\Domain\Models\Receivable;
use App\Modules\Omnichannel\Domain\Models\SalesOrder;
use App\Modules\Sales\Domain\Models\Sale;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class CustomerDeletionTest extends TestCase
{
    use DatabaseTransactions;

    protected string $token;
    protected int $tenantId = 1;
    protected int $branchId = 1;
    protected int $warehouseId = 1;

    protected function setUp(): void
    {
        parent::setUp();

        $res = $this->postJson('/api/v2/auth/login', [
            'email' => 'admin@salampos.id',
            'password' => 'password123',
        ]);

        $res->assertStatus(200);
        $this->token = $res->json('data.token');
    }

    private function createCustomer(array $overrides = []): Customer
    {
        return Customer::withoutGlobalScopes()->create(array_merge([
            'tenant_id' => $this->tenantId,
            'customer_code' => 'CUST-DEL-' . uniqid(),
            'customer_type' => 'individual',
            'name' => 'Pelanggan Uji ' . uniqid(),
            'phone' => '0812' . random_int(10000000, 99999999),
            'is_general_guest' => false,
            'is_active' => true,
        ], $overrides));
    }

    public function test_clean_customer_without_transactions_debt_or_deposit_can_be_hard_deleted(): void
    {
        $customer = $this->createCustomer(['name' => 'Pelanggan Bersih']);

        $response = $this->withHeader('Authorization', "Bearer {$this->token}")
            ->deleteJson("/api/v2/crm/customers/{$customer->id}?mode=hard");

        $response->assertStatus(200)
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('data.deletion_type', 'hard');

        $this->assertDatabaseMissing('customers', [
            'id' => $customer->id,
        ]);
    }

    public function test_customer_with_pos_sale_cannot_be_hard_deleted_but_can_be_soft_deleted_and_restored(): void
    {
        $customer = $this->createCustomer(['name' => 'Pelanggan Dengan Transaksi']);

        Sale::withoutGlobalScopes()->create([
            'tenant_id' => $this->tenantId,
            'branch_id' => $this->branchId,
            'warehouse_id' => $this->warehouseId,
            'user_id' => 1,
            'customer_id' => $customer->id,
            'invoice_number' => 'INV-DEL-' . uniqid(),
            'sale_date' => now(),
            'order_type' => 'pos',
            'subtotal' => 50000,
            'discount_amount' => 0,
            'tax_amount' => 0,
            'additional_charges_amount' => 0,
            'rounding_amount' => 0,
            'grand_total' => 50000,
            'paid_amount' => 50000,
            'change_amount' => 0,
            'payment_status' => 'paid',
            'status' => 'completed',
        ]);

        // Hard delete harus ditolak
        $hardRes = $this->withHeader('Authorization', "Bearer {$this->token}")
            ->deleteJson("/api/v2/crm/customers/{$customer->id}?mode=hard");

        $hardRes->assertStatus(422)
            ->assertJsonPath('error_code', 'ERR_HARD_DELETE_NOT_ALLOWED');

        // Soft delete harus berhasil karena tidak ada hutang
        $softRes = $this->withHeader('Authorization', "Bearer {$this->token}")
            ->deleteJson("/api/v2/crm/customers/{$customer->id}?mode=soft");

        $softRes->assertStatus(200)
            ->assertJsonPath('data.deletion_type', 'soft');

        $this->assertSoftDeleted('customers', ['id' => $customer->id]);
        $this->assertDatabaseHas('customers', [
            'id' => $customer->id,
            'is_active' => 0,
        ]);

        // Restore harus memulihkan pelanggan
        $restoreRes = $this->withHeader('Authorization', "Bearer {$this->token}")
            ->postJson("/api/v2/crm/customers/{$customer->id}/restore");

        $restoreRes->assertStatus(200)
            ->assertJsonPath('data.id', $customer->id)
            ->assertJsonPath('data.is_active', true);

        $this->assertDatabaseHas('customers', [
            'id' => $customer->id,
            'deleted_at' => null,
            'is_active' => 1,
        ]);
    }

    public function test_customer_with_sales_order_cannot_be_hard_deleted_but_can_be_soft_deleted(): void
    {
        $customer = $this->createCustomer(['name' => 'Pelanggan Sales Order']);

        SalesOrder::withoutGlobalScopes()->create([
            'tenant_id' => $this->tenantId,
            'order_number' => 'SO-DEL-' . uniqid(),
            'customer_id' => $customer->id,
            'customer_name' => $customer->name,
            'subtotal' => 75000,
            'grand_total' => 75000,
            'payment_status' => 'paid',
            'status' => 'delivered',
        ]);

        $hardRes = $this->withHeader('Authorization', "Bearer {$this->token}")
            ->deleteJson("/api/v2/crm/customers/{$customer->id}?mode=hard");

        $hardRes->assertStatus(422)
            ->assertJsonPath('error_code', 'ERR_HARD_DELETE_NOT_ALLOWED');

        $softRes = $this->withHeader('Authorization', "Bearer {$this->token}")
            ->deleteJson("/api/v2/crm/customers/{$customer->id}?mode=soft");

        $softRes->assertStatus(200)
            ->assertJsonPath('data.deletion_type', 'soft');

        $this->assertSoftDeleted('customers', ['id' => $customer->id]);
    }

    public function test_customer_with_deposit_cannot_be_hard_deleted_but_can_be_soft_deleted(): void
    {
        $customer = $this->createCustomer(['name' => 'Pelanggan Deposito']);

        DB::table('financial_advances')->insert([
            'tenant_id' => $this->tenantId,
            'customer_id' => $customer->id,
            'advance_number' => 'DEP-' . uniqid(),
            'advance_type' => 'customer',
            'amount' => 250000,
            'allocated_amount' => 0,
            'remaining_amount' => 250000,
            'advance_date' => now()->toDateString(),
            'status' => 'active',
            'created_by_user_id' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $hardRes = $this->withHeader('Authorization', "Bearer {$this->token}")
            ->deleteJson("/api/v2/crm/customers/{$customer->id}?mode=hard");

        $hardRes->assertStatus(422)
            ->assertJsonPath('error_code', 'ERR_HARD_DELETE_NOT_ALLOWED');

        $softRes = $this->withHeader('Authorization', "Bearer {$this->token}")
            ->deleteJson("/api/v2/crm/customers/{$customer->id}?mode=soft");

        $softRes->assertStatus(200)
            ->assertJsonPath('data.deletion_type', 'soft');

        $this->assertSoftDeleted('customers', ['id' => $customer->id]);
    }

    public function test_customer_with_active_debt_cannot_be_hard_or_soft_deleted(): void
    {
        $customer = $this->createCustomer(['name' => 'Pelanggan Berhutang']);

        Receivable::withoutGlobalScopes()->create([
            'tenant_id' => $this->tenantId,
            'branch_id' => $this->branchId,
            'customer_id' => $customer->id,
            'receivable_number' => 'AR-DEL-' . uniqid(),
            'source_type' => 'manual_entry',
            'issue_date' => now()->toDateString(),
            'due_date' => now()->addDays(14)->toDateString(),
            'original_amount' => 150000,
            'paid_amount' => 50000,
            'remaining_amount' => 100000,
            'status' => 'partially_paid',
        ]);

        $softRes = $this->withHeader('Authorization', "Bearer {$this->token}")
            ->deleteJson("/api/v2/crm/customers/{$customer->id}?mode=soft");

        $softRes->assertStatus(422)
            ->assertJsonPath('error_code', 'ERR_CUSTOMER_HAS_DEBT');

        $hardRes = $this->withHeader('Authorization', "Bearer {$this->token}")
            ->deleteJson("/api/v2/crm/customers/{$customer->id}?mode=hard");

        $hardRes->assertStatus(422)
            ->assertJsonPath('error_code', 'ERR_CUSTOMER_HAS_DEBT');

        $this->assertDatabaseHas('customers', [
            'id' => $customer->id,
            'deleted_at' => null,
        ]);
    }

    public function test_customer_with_paid_receivable_cannot_be_hard_deleted_but_can_be_soft_deleted(): void
    {
        $customer = $this->createCustomer(['name' => 'Pelanggan Hutang Lunas']);

        Receivable::withoutGlobalScopes()->create([
            'tenant_id' => $this->tenantId,
            'branch_id' => $this->branchId,
            'customer_id' => $customer->id,
            'receivable_number' => 'AR-PAID-' . uniqid(),
            'source_type' => 'manual_entry',
            'issue_date' => now()->toDateString(),
            'due_date' => now()->addDays(14)->toDateString(),
            'original_amount' => 100000,
            'paid_amount' => 100000,
            'remaining_amount' => 0,
            'status' => 'paid',
        ]);

        $hardRes = $this->withHeader('Authorization', "Bearer {$this->token}")
            ->deleteJson("/api/v2/crm/customers/{$customer->id}?mode=hard");

        $hardRes->assertStatus(422)
            ->assertJsonPath('error_code', 'ERR_HARD_DELETE_NOT_ALLOWED');

        $softRes = $this->withHeader('Authorization', "Bearer {$this->token}")
            ->deleteJson("/api/v2/crm/customers/{$customer->id}?mode=soft");

        $softRes->assertStatus(200)
            ->assertJsonPath('data.deletion_type', 'soft');

        $this->assertSoftDeleted('customers', ['id' => $customer->id]);
    }

    public function test_general_guest_customer_cannot_be_deleted(): void
    {
        $guest = Customer::withoutGlobalScopes()
            ->where('tenant_id', $this->tenantId)
            ->where('is_general_guest', true)
            ->first();

        if (!$guest) {
            $guest = $this->createCustomer([
                'customer_code' => 'CUST-GUEST',
                'name' => 'Pelanggan Umum',
                'is_general_guest' => true,
            ]);
        }

        $res = $this->withHeader('Authorization', "Bearer {$this->token}")
            ->deleteJson("/api/v2/crm/customers/{$guest->id}?mode=soft");

        $res->assertStatus(422)
            ->assertJsonPath('error_code', 'ERR_GUEST_CUSTOMER_PROTECTED');
    }

    public function test_customer_index_includes_deletion_eligibility_and_trashed_filter(): void
    {
        $clean = $this->createCustomer(['name' => 'EligClean ' . uniqid()]);
        $softDeleted = $this->createCustomer(['name' => 'EligTrashed ' . uniqid()]);

        $this->withHeader('Authorization', "Bearer {$this->token}")
            ->deleteJson("/api/v2/crm/customers/{$softDeleted->id}?mode=soft")
            ->assertStatus(200);

        $indexRes = $this->withHeader('Authorization', "Bearer {$this->token}")
            ->getJson('/api/v2/crm/customers?q=' . urlencode($clean->name));

        $indexRes->assertStatus(200);
        $items = $indexRes->json('data.data');
        $found = collect($items)->firstWhere('id', $clean->id);
        $this->assertNotNull($found);
        $this->assertTrue($found['deletion_eligibility']['can_hard_delete']);
        $this->assertTrue($found['deletion_eligibility']['can_soft_delete']);

        $trashedRes = $this->withHeader('Authorization', "Bearer {$this->token}")
            ->getJson('/api/v2/crm/customers?trashed=only&q=' . urlencode($softDeleted->name));

        $trashedRes->assertStatus(200);
        $trashedItems = $trashedRes->json('data.data');
        $this->assertNotNull(collect($trashedItems)->firstWhere('id', $softDeleted->id));
    }
}
