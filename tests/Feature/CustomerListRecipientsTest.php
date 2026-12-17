<?php

namespace Tests\Feature;

use App\Modules\Customer\Application\Services\CustomerService;
use App\Modules\Customer\Domain\Models\Customer;
use App\Modules\Customer\Domain\Models\CustomerRecipient;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class CustomerListRecipientsTest extends TestCase
{
    private static bool $migrated = false;

    protected function setUp(): void
    {
        parent::setUp();

        $this->assertSame('ktipen_platform_test', config('database.connections.platform.database'));
        $this->assertSame('ktipen_operational_test', config('database.connections.operational.database'));

        if (!self::$migrated) {
            Artisan::call('migrate:fresh', [
                '--database' => 'platform',
                '--path' => 'database/migrations/platform',
                '--force' => true,
            ]);
            Artisan::call('migrate:fresh', [
                '--database' => 'operational',
                '--path' => 'database/migrations/operational',
                '--force' => true,
            ]);
            self::$migrated = true;
        }
    }

    public function test_customer_list_includes_recipients_and_supports_search_by_recipient_name(): void
    {
        $tenantId = DB::connection('platform')->table('tenants')->insertGetId([
            'tenant_code' => 'TNT-' . strtoupper(substr(uniqid(), -6)),
            'name' => 'Toko Test Penerima',
            'slug' => 'toko-test-penerima-' . uniqid(),
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $customer = Customer::withoutGlobalScopes()->create([
            'tenant_id' => $tenantId,
            'customer_code' => 'CUST-001',
            'name' => 'PT Sinar Abadi',
            'phone' => '+6281234567890',
            'is_active' => true,
        ]);

        CustomerRecipient::withoutGlobalScopes()->create([
            'tenant_id' => $tenantId,
            'customer_id' => $customer->id,
            'name' => 'Budi Santoso',
            'phone' => '+6281298765432',
            'is_default' => true,
        ]);

        CustomerRecipient::withoutGlobalScopes()->create([
            'tenant_id' => $tenantId,
            'customer_id' => $customer->id,
            'name' => 'Ani Wijaya',
            'is_default' => false,
        ]);

        $service = app(CustomerService::class);
        $result = $service->list($tenantId);
        $items = $result->items();

        $this->assertCount(1, $items);
        $this->assertSame('PT Sinar Abadi', $items[0]->name);
        $this->assertCount(2, $items[0]->recipients);
        $this->assertSame('Budi Santoso', $items[0]->recipients[0]->name);
        $this->assertSame('Ani Wijaya', $items[0]->recipients[1]->name);

        // Search by recipient name
        $searchResult = $service->list($tenantId, 'Budi');
        $this->assertCount(1, $searchResult->items());
        $this->assertSame($customer->id, $searchResult->items()[0]->id);
    }
}
