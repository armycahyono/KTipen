<?php

namespace Tests\Feature;

use App\Modules\SaaS\Application\Services\TenantEntitlementService;
use App\Modules\SaaS\Domain\Models\AddonDependency;
use App\Modules\SaaS\Domain\Models\AddonEntitlement;
use App\Modules\SaaS\Domain\Models\AddonProduct;
use Database\Seeders\AddonCatalogSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class AddonCatalogTest extends TestCase
{
    use DatabaseTransactions;

    public function test_addon_catalog_schema_seeder_relations_dependencies_and_constraints(): void
    {
        // 1. Tabel katalog add-on tersedia
        $this->assertTrue(Schema::hasTable('addon_products'));
        $this->assertTrue(Schema::hasTable('addon_entitlements'));
        $this->assertTrue(Schema::hasTable('addon_dependencies'));

        // 2. Seeder idempoten dijalankan dua kali tanpa duplikasi
        $this->seed(AddonCatalogSeeder::class);
        $totalFirst = AddonProduct::count();
        $entFirst = AddonEntitlement::count();
        $depFirst = AddonDependency::count();

        $this->seed(AddonCatalogSeeder::class);
        $this->assertSame($totalFirst, AddonProduct::count());
        $this->assertSame($entFirst, AddonEntitlement::count());
        $this->assertSame($depFirst, AddonDependency::count());

        // 3. Tepat 10 Functional Add-on dan 8 Capacity Add-on
        $this->assertSame(10, AddonProduct::where('addon_type', AddonProduct::TYPE_FUNCTIONAL)->count());
        $this->assertSame(8, AddonProduct::where('addon_type', AddonProduct::TYPE_CAPACITY)->count());
        $this->assertSame(18, $totalFirst);

        // 4. Relasi Functional Add-on -> Features
        $addWh = AddonProduct::where('addon_code', 'ADD-WH')->firstOrFail();
        $whKeys = $addWh->features()->pluck('features.feature_key')->sort()->values()->all();
        $this->assertSame([
            'inventory.multi_warehouse',
            'inventory.reorder_point',
            'inventory.stock_opname',
            'inventory.stock_transfer',
        ], $whKeys);

        $addAcc = AddonProduct::where('addon_code', 'ADD-ACC')->firstOrFail();
        $accKeys = $addAcc->features()->pluck('features.feature_key')->sort()->values()->all();
        $this->assertSame([
            'accounting.balance_sheet',
            'accounting.bank_reconciliation',
            'accounting.general_ledger',
            'accounting.profit_loss',
        ], $accKeys);

        // 5. Capacity Add-on memiliki nilai numerik & unit jelas
        $capBranch = AddonProduct::where('addon_code', 'CAP-BRANCH')->firstOrFail();
        $capEnt = $capBranch->entitlements()->firstOrFail();
        $this->assertSame(AddonEntitlement::TYPE_QUOTA, $capEnt->entitlement_type);
        $this->assertSame('max_branches', $capEnt->entitlement_key);
        $this->assertEquals(1.0, (float) $capEnt->entitlement_value);
        $this->assertSame('branch', $capEnt->unit);

        // 6. Add-on yang belum siap secara teknis ditandai nonaktif (is_active = false),
        // ADD-MKT berstatus Belum Dijual (is_available_for_new = false), sedangkan CAP-* aktif (Commercial C.4)
        foreach (['ADD-AUTO', 'ADD-API', 'CAP-API'] as $plannedCode) {
            $planned = AddonProduct::where('addon_code', $plannedCode)->firstOrFail();
            $this->assertFalse($planned->is_active, "Expected {$plannedCode} to be inactive until implemented.");
        }
        $addMktCheck = AddonProduct::where('addon_code', 'ADD-MKT')->firstOrFail();
        $this->assertFalse((bool) $addMktCheck->is_available_for_new, 'Expected ADD-MKT to be unavailable for new purchase.');
        foreach (['CAP-STAFF', 'CAP-STORAGE', 'CAP-TRANSACTION'] as $meteredCode) {
            $metered = AddonProduct::where('addon_code', $meteredCode)->firstOrFail();
            $this->assertTrue($metered->is_active, "Expected {$meteredCode} to be active after C.4 metering.");
        }

        // 7. Dependency ADD-MKT -> ADD-ECOM tersimpan dan terbaca
        $addMkt = AddonProduct::where('addon_code', 'ADD-MKT')->firstOrFail();
        $this->assertTrue($addMkt->requiredAddons()->where('addon_code', 'ADD-ECOM')->exists());

        // 8. Unique constraint addon_code bekerja
        $dupThrew = false;
        try {
            DB::table('addon_products')->insert([
                'addon_code' => 'ADD-WH',
                'name' => 'Duplicate',
                'addon_type' => 'functional',
                'is_active' => true,
                'sort_order' => 999,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        } catch (QueryException) {
            $dupThrew = true;
        }
        $this->assertTrue($dupThrew);

        // 8b. Foreign key restrictOnDelete mencegah penghapusan fisik Add-on yang memiliki entitlement/dependency
        $restrictEntThrew = false;
        try {
            DB::table('addon_products')->where('id', $addWh->id)->delete();
        } catch (QueryException) {
            $restrictEntThrew = true;
        }
        $this->assertTrue($restrictEntThrew, 'Expected restrictOnDelete when deleting addon with entitlements.');

        $restrictDepThrew = false;
        try {
            DB::table('addon_products')->where('id', $addMkt->id)->delete();
        } catch (QueryException) {
            $restrictDepThrew = true;
        }
        $this->assertTrue($restrictDepThrew, 'Expected restrictOnDelete when deleting addon with dependencies.');

        // Penonaktifan melalui is_active = false tetap berjalan tanpa menghapus relasi
        $addWh->update(['is_active' => false]);
        $this->assertFalse($addWh->fresh()->is_active);
        $this->assertSame(4, $addWh->entitlements()->count());

        // 9. TenantEntitlementService lama tidak berubah
        $ent = app(TenantEntitlementService::class)->getEffectiveEntitlements(1);
        $this->assertSame(1, $ent['tenant_id']);
        $this->assertArrayHasKey('quotas', $ent);
    }
}
