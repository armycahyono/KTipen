<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class OperationalSeeder extends Seeder
{
    public function run(): void
    {
        $db = DB::connection('operational');
        $now = now();

        // 1. System Roles (tenant_id = null menandakan template peran sistem)
        $roles = [
            ['name' => 'owner', 'display_name' => 'Owner', 'description' => 'Pemilik usaha dengan akses penuh seluruh cabang & gudang', 'is_system' => true],
            ['name' => 'admin', 'display_name' => 'Admin', 'description' => 'Administrator operasional tenant', 'is_system' => true],
            ['name' => 'supervisor', 'display_name' => 'Supervisor', 'description' => 'Kepala cabang / pengawas operasional & stok', 'is_system' => true],
            ['name' => 'cashier', 'display_name' => 'Cashier', 'description' => 'Kasir POS transaksi harian', 'is_system' => true],
        ];

        foreach ($roles as $role) {
            $exists = $db->table('roles')
                ->whereNull('tenant_id')
                ->where('name', $role['name'])
                ->exists();

            if (!$exists) {
                $db->table('roles')->insert(array_merge($role, [
                    'tenant_id' => null,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]));
            }
        }

        // 2. Baseline Permissions
        $permissions = [
            ['code' => 'pos.checkout', 'name' => 'Transaksi Kasir POS', 'module' => 'sales'],
            ['code' => 'pos.shift', 'name' => 'Buka & Tutup Shift Kasir', 'module' => 'sales'],
            ['code' => 'pos.void', 'name' => 'Batalkan (Void) Transaksi', 'module' => 'sales'],
            ['code' => 'pos.return', 'name' => 'Retur Penjualan', 'module' => 'sales'],
            ['code' => 'sales.view', 'name' => 'Lihat Riwayat Penjualan', 'module' => 'sales'],
            ['code' => 'sales.create', 'name' => 'Buat Transaksi Penjualan', 'module' => 'sales'],
            ['code' => 'sales.discount', 'name' => 'Berikan Diskon Transaksi', 'module' => 'sales'],
            ['code' => 'sales.void', 'name' => 'Batalkan (Void) Penjualan', 'module' => 'sales'],
            ['code' => 'sales.return', 'name' => 'Proses Retur Penjualan', 'module' => 'sales'],
            ['code' => 'sales.view_cost', 'name' => 'Lihat HPP & Laba Penjualan', 'module' => 'sales'],
            ['code' => 'sales.manage_payments', 'name' => 'Kelola Pembayaran Penjualan', 'module' => 'sales'],
            ['code' => 'shifts.view', 'name' => 'Lihat Shift Kasir', 'module' => 'sales'],
            ['code' => 'shifts.open', 'name' => 'Buka Shift Kasir', 'module' => 'sales'],
            ['code' => 'shifts.close', 'name' => 'Tutup Shift Kasir', 'module' => 'sales'],
            ['code' => 'held_transactions.manage', 'name' => 'Kelola Transaksi Tertahan', 'module' => 'sales'],
            ['code' => 'catalog.view', 'name' => 'Lihat Katalog Produk', 'module' => 'catalog'],
            ['code' => 'catalog.manage', 'name' => 'Kelola Produk & Harga', 'module' => 'catalog'],
            ['code' => 'products.view', 'name' => 'Lihat Daftar Produk', 'module' => 'catalog'],
            ['code' => 'products.create', 'name' => 'Tambah Produk', 'module' => 'catalog'],
            ['code' => 'products.update', 'name' => 'Ubah Produk', 'module' => 'catalog'],
            ['code' => 'products.delete', 'name' => 'Hapus Produk', 'module' => 'catalog'],
            ['code' => 'products.manage', 'name' => 'Kelola Penuh Produk, Varian & Barcode', 'module' => 'catalog'],
            ['code' => 'categories.view', 'name' => 'Lihat Kategori Produk', 'module' => 'catalog'],
            ['code' => 'categories.manage', 'name' => 'Kelola Kategori Produk', 'module' => 'catalog'],
            ['code' => 'units.view', 'name' => 'Lihat Satuan Produk', 'module' => 'catalog'],
            ['code' => 'units.manage', 'name' => 'Kelola Satuan Produk', 'module' => 'catalog'],
            ['code' => 'inventory.view', 'name' => 'Lihat Stok & Kartu Stok', 'module' => 'inventory'],
            ['code' => 'inventory.manage', 'name' => 'Penyesuaian & Transfer Stok', 'module' => 'inventory'],
            ['code' => 'inventory.stock_in', 'name' => 'Catat Stok Masuk & Stok Awal', 'module' => 'inventory'],
            ['code' => 'inventory.stock_out', 'name' => 'Catat Stok Keluar', 'module' => 'inventory'],
            ['code' => 'inventory.adjust', 'name' => 'Buat & Posting Penyesuaian Stok', 'module' => 'inventory'],
            ['code' => 'inventory.transfer', 'name' => 'Buat & Posting Transfer Gudang', 'module' => 'inventory'],
            ['code' => 'inventory.opname', 'name' => 'Buat & Posting Stock Opname', 'module' => 'inventory'],
            ['code' => 'inventory.view_cost', 'name' => 'Lihat Harga Modal & Nilai Persediaan', 'module' => 'inventory'],
            ['code' => 'procurement.manage', 'name' => 'Kelola Supplier & Pembelian', 'module' => 'procurement'],
            ['code' => 'procurement.view', 'name' => 'Lihat Daftar Pembelian', 'module' => 'procurement'],
            ['code' => 'procurement.create', 'name' => 'Buat Draft Pembelian', 'module' => 'procurement'],
            ['code' => 'procurement.update', 'name' => 'Ubah Draft Pembelian', 'module' => 'procurement'],
            ['code' => 'procurement.receive', 'name' => 'Terima Barang Pembelian', 'module' => 'procurement'],
            ['code' => 'procurement.cancel', 'name' => 'Batalkan Draft Pembelian', 'module' => 'procurement'],
            ['code' => 'procurement.return', 'name' => 'Retur Pembelian ke Supplier', 'module' => 'procurement'],
            ['code' => 'procurement.payment', 'name' => 'Catat Pembayaran Supplier', 'module' => 'procurement'],
            ['code' => 'procurement.view_cost', 'name' => 'Lihat Harga Beli Pembelian', 'module' => 'procurement'],
            ['code' => 'suppliers.view', 'name' => 'Lihat Daftar Supplier', 'module' => 'procurement'],
            ['code' => 'suppliers.create', 'name' => 'Tambah Supplier', 'module' => 'procurement'],
            ['code' => 'suppliers.update', 'name' => 'Ubah Data Supplier', 'module' => 'procurement'],
            ['code' => 'suppliers.manage', 'name' => 'Kelola Status Supplier', 'module' => 'procurement'],
            ['code' => 'customers.manage', 'name' => 'Kelola Data Pelanggan', 'module' => 'customer'],
            ['code' => 'expenses.manage', 'name' => 'Catat & Kelola Pengeluaran', 'module' => 'expense'],
            ['code' => 'expenses.view', 'name' => 'Lihat Daftar Pengeluaran', 'module' => 'expense'],
            ['code' => 'expenses.create', 'name' => 'Catat Pengeluaran', 'module' => 'expense'],
            ['code' => 'expenses.update', 'name' => 'Ubah Pengeluaran', 'module' => 'expense'],
            ['code' => 'expenses.cancel', 'name' => 'Batalkan Pengeluaran', 'module' => 'expense'],
            ['code' => 'expense_categories.manage', 'name' => 'Kelola Kategori Pengeluaran', 'module' => 'expense'],
            ['code' => 'reporting.view', 'name' => 'Lihat Laporan Usaha', 'module' => 'reporting'],
            ['code' => 'reports.view', 'name' => 'Lihat Dashboard & Laporan', 'module' => 'reporting'],
            ['code' => 'reports.sales.view', 'name' => 'Lihat Laporan Penjualan', 'module' => 'reporting'],
            ['code' => 'reports.profit.view', 'name' => 'Lihat Laporan Laba Kotor & HPP', 'module' => 'reporting'],
            ['code' => 'reports.inventory.view', 'name' => 'Lihat Laporan Persediaan', 'module' => 'reporting'],
            ['code' => 'reports.inventory_cost.view', 'name' => 'Lihat Nilai Persediaan (MAC)', 'module' => 'reporting'],
            ['code' => 'reports.procurement.view', 'name' => 'Lihat Laporan Pembelian', 'module' => 'reporting'],
            ['code' => 'reports.expenses.view', 'name' => 'Lihat Laporan Pengeluaran', 'module' => 'reporting'],
            ['code' => 'reports.shifts.view', 'name' => 'Lihat Laporan Shift Kasir', 'module' => 'reporting'],
            ['code' => 'reports.export', 'name' => 'Ekspor Laporan CSV', 'module' => 'reporting'],
            ['code' => 'employees.manage', 'name' => 'Kelola Karyawan & Akses', 'module' => 'employee'],
            ['code' => 'employees.view', 'name' => 'Lihat Daftar Karyawan', 'module' => 'employee'],
            ['code' => 'employees.create', 'name' => 'Tambah Karyawan', 'module' => 'employee'],
            ['code' => 'employees.update', 'name' => 'Edit Data Karyawan', 'module' => 'employee'],
            ['code' => 'employees.manage_status', 'name' => 'Aktifkan/Nonaktifkan Karyawan', 'module' => 'employee'],
            ['code' => 'employees.assign_role', 'name' => 'Atur Role Karyawan', 'module' => 'employee'],
            ['code' => 'employees.manage_access', 'name' => 'Atur Akses Cabang & Gudang', 'module' => 'employee'],
            ['code' => 'branches.manage', 'name' => 'Kelola Cabang & Gudang', 'module' => 'branch'],
            ['code' => 'branches.view', 'name' => 'Lihat Daftar Cabang', 'module' => 'branch'],
            ['code' => 'branches.create', 'name' => 'Tambah Cabang', 'module' => 'branch'],
            ['code' => 'branches.update', 'name' => 'Edit Cabang', 'module' => 'branch'],
            ['code' => 'branches.manage_status', 'name' => 'Aktifkan/Nonaktifkan Cabang', 'module' => 'branch'],
            ['code' => 'warehouses.view', 'name' => 'Lihat Daftar Gudang', 'module' => 'warehouse'],
            ['code' => 'warehouses.create', 'name' => 'Tambah Gudang', 'module' => 'warehouse'],
            ['code' => 'warehouses.update', 'name' => 'Edit Gudang', 'module' => 'warehouse'],
            ['code' => 'warehouses.manage_status', 'name' => 'Aktifkan/Nonaktifkan Gudang', 'module' => 'warehouse'],
            ['code' => 'roles.view', 'name' => 'Lihat Role & Permission', 'module' => 'employee'],
            ['code' => 'roles.manage', 'name' => 'Atur Permission Role', 'module' => 'employee'],
            ['code' => 'settings.manage', 'name' => 'Kelola Pengaturan Toko', 'module' => 'saas'],
        ];

        foreach ($permissions as $perm) {
            $db->table('permissions')->updateOrInsert(
                ['code' => $perm['code']],
                array_merge($perm, ['updated_at' => $now, 'created_at' => $now])
            );
        }

        // 3. Default Role -> Permission Mapping
        $roleIds = $db->table('roles')->whereNull('tenant_id')->pluck('id', 'name');
        $permIds = $db->table('permissions')->pluck('id', 'code');

        $matrix = [
            'owner' => $permIds->keys()->all(),
            'admin' => $permIds->keys()->all(),
            'supervisor' => [
                'pos.checkout', 'pos.shift', 'pos.void', 'pos.return',
                'sales.view', 'sales.create', 'sales.discount', 'sales.void', 'sales.return', 'sales.view_cost', 'sales.manage_payments',
                'shifts.view', 'shifts.open', 'shifts.close', 'held_transactions.manage',
                'catalog.view', 'catalog.manage',
                'products.view', 'products.create', 'products.update', 'products.delete', 'products.manage',
                'categories.view', 'categories.manage', 'units.view', 'units.manage',
                'inventory.view', 'inventory.manage',
                'inventory.stock_in', 'inventory.stock_out', 'inventory.adjust',
                'inventory.transfer', 'inventory.opname', 'inventory.view_cost',
                'procurement.manage',
                'procurement.view', 'procurement.create', 'procurement.update', 'procurement.receive',
                'procurement.cancel', 'procurement.return', 'procurement.payment', 'procurement.view_cost',
                'suppliers.view', 'suppliers.create', 'suppliers.update', 'suppliers.manage',
                'customers.manage',
                'expenses.manage', 'expenses.view', 'expenses.create', 'expenses.update', 'expenses.cancel', 'expense_categories.manage',
                'reporting.view',
                'reports.view', 'reports.sales.view', 'reports.profit.view',
                'reports.inventory.view', 'reports.inventory_cost.view',
                'reports.procurement.view', 'reports.expenses.view',
                'reports.shifts.view', 'reports.export',
            ],
            'cashier' => [
                'pos.checkout', 'pos.shift',
                'sales.view', 'sales.create', 'sales.manage_payments',
                'shifts.view', 'shifts.open', 'shifts.close', 'held_transactions.manage',
                'catalog.view', 'products.view', 'categories.view', 'units.view',
                'inventory.view',
                'customers.manage',
                'reports.shifts.view',
            ],
        ];

        foreach ($matrix as $roleName => $codes) {
            $roleId = $roleIds[$roleName] ?? null;
            if (!$roleId) {
                continue;
            }
            foreach ($codes as $code) {
                $permId = $permIds[$code] ?? null;
                if (!$permId) {
                    continue;
                }
                $db->table('role_permissions')->updateOrInsert(
                    ['role_id' => $roleId, 'permission_id' => $permId],
                    ['updated_at' => $now, 'created_at' => $now]
                );
            }
        }
    }
}
