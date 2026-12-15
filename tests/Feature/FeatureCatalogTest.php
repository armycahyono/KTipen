<?php

namespace Tests\Feature;

use App\Modules\SaaS\Application\Services\TenantEntitlementService;
use App\Modules\SaaS\Domain\Models\Feature;
use App\Modules\SaaS\Domain\Models\Module;
use Database\Seeders\FeatureCatalogSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class FeatureCatalogTest extends TestCase
{
    use DatabaseTransactions;

    public function test_feature_catalog_schema_relations_idempotency_and_backward_compatibility(): void
    {
        // 1. Struktur tabel features & kompatibilitas tabel SaaS lama
        $this->assertTrue(Schema::hasTable('features'));
        $this->assertTrue(Schema::hasTable('modules'));
        $this->assertTrue(Schema::hasTable('plan_modules'));
        $this->assertTrue(Schema::hasTable('plan_entitlements'));
        $this->assertTrue(Schema::hasTable('tenant_modules'));

        // 2. Seeder idempoten dijalankan dua kali tanpa duplikasi
        $this->seed(FeatureCatalogSeeder::class);
        $countAfterFirst = Feature::count();
        $this->seed(FeatureCatalogSeeder::class);
        $countAfterSecond = Feature::count();

        $this->assertGreaterThanOrEqual(40, $countAfterFirst);
        $this->assertSame($countAfterFirst, $countAfterSecond);

        // 3. Relasi Eloquent Feature <-> Module berfungsi
        $multiWh = Feature::where('feature_key', 'inventory.multi_warehouse')->first();
        $this->assertNotNull($multiWh);
        $this->assertInstanceOf(Module::class, $multiWh->module);
        $this->assertSame('inventory', $multiWh->module->code);
        $this->assertSame(Feature::TYPE_ADDON, $multiWh->feature_type);
        $this->assertTrue($multiWh->module->features->contains('feature_key', 'inventory.stock_transfer'));

        // 3b. Klasifikasi add-on selaras dengan ADD-WH, ADD-CRM, ADD-BRANCH, ADD-ACC
        $addonKeys = [
            'inventory.multi_warehouse',
            'inventory.stock_transfer',
            'inventory.stock_opname',
            'inventory.reorder_point',
            'crm.loyalty',
            'crm.credit_limit',
            'crm.reseller_management',
            'catalog.branch_pricing',
            'accounting.general_ledger',
            'accounting.profit_loss',
            'accounting.balance_sheet',
            'accounting.bank_reconciliation',
        ];
        foreach ($addonKeys as $key) {
            $this->assertSame(
                Feature::TYPE_ADDON,
                Feature::where('feature_key', $key)->value('feature_type'),
                "Expected {$key} to be classified as addon."
            );
        }

        // 4. Klasifikasi future (is_active = false) untuk fitur belum siap jual
        $purchaseReturn = Feature::where('feature_key', 'procurement.purchase_return')->first();
        $this->assertNotNull($purchaseReturn);
        $this->assertSame(Feature::TYPE_FUTURE, $purchaseReturn->feature_type);
        $this->assertFalse($purchaseReturn->is_active);

        // 5. Unique constraint feature_key bekerja
        $threw = false;
        try {
            DB::table('features')->insert([
                'module_id' => $multiWh->module_id,
                'feature_key' => 'inventory.multi_warehouse',
                'name' => 'Duplicate Key',
                'feature_type' => 'plan',
                'is_core' => false,
                'is_active' => true,
                'sort_order' => 999,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        } catch (QueryException) {
            $threw = true;
        }
        $this->assertTrue($threw, 'Expected unique constraint violation on duplicate feature_key.');

        // 6. Foreign key module_id invalid ditolak
        $fkThrew = false;
        try {
            DB::table('features')->insert([
                'module_id' => 99999999,
                'feature_key' => 'invalid.module_fk',
                'name' => 'Invalid FK',
                'feature_type' => 'plan',
                'is_core' => false,
                'is_active' => true,
                'sort_order' => 999,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        } catch (QueryException) {
            $fkThrew = true;
        }
        $this->assertTrue($fkThrew, 'Expected foreign key violation on invalid module_id.');

        // 6b. Foreign key module_id menggunakan restrictOnDelete (module yang punya feature tidak boleh terhapus)
        $restrictThrew = false;
        try {
            DB::table('modules')->where('id', $multiWh->module_id)->delete();
        } catch (QueryException) {
            $restrictThrew = true;
        }
        $this->assertTrue($restrictThrew, 'Expected restrictOnDelete violation when deleting module with features.');

        // 7. Kompatibilitas TenantEntitlementService tetap berjalan normal pada tenant lama (#1)
        $ent = app(TenantEntitlementService::class)->getEffectiveEntitlements(1);
        $this->assertSame(1, $ent['tenant_id']);
        $this->assertArrayHasKey('modules', $ent);
        $this->assertArrayHasKey('quotas', $ent);
    }
}
