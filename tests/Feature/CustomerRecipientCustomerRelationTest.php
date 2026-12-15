<?php

namespace Tests\Feature;

use App\Modules\CRM\Domain\Models\Customer;
use App\Modules\CRM\Domain\Models\CustomerRecipient;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CustomerRecipientCustomerRelationTest extends TestCase
{
    use RefreshDatabase;

    /** @test */
    public function it_returns_recipients_for_a_given_customer()
    {
        $tenantId = 1;
        // create a customer
        $customer = Customer::factory()->create([
            'tenant_id' => $tenantId,
            'name' => 'Army',
        ]);

        // create three recipients linked to this customer
        CustomerRecipient::factory()->createMany([
            ['tenant_id' => $tenantId, 'customer_id' => $customer->id, 'name' => 'Futuch'],
            ['tenant_id' => $tenantId, 'customer_id' => $customer->id, 'name' => 'Alfredo'],
            ['tenant_id' => $tenantId, 'customer_id' => $customer->id, 'name' => 'Asrining'],
        ]);

        // call endpoint
        $response = $this->actingAs($customer->owner) // assuming owner relationship exists; fallback to a user with tenant_id=1
                         ->getJson('/api/v2/crm/customers/' . $customer->id . '/recipients');

        $response->assertOk();
        $response->assertJsonCount(3, 'data');
        $names = collect($response->json('data'))->pluck('name')->all();
        $this->assertContains('Futuch', $names);
        $this->assertContains('Alfredo', $names);
        $this->assertContains('Asrining', $names);
    }
}
