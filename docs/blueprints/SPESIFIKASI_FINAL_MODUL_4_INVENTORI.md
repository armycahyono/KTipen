# SALAMPOS 2.0 — SPESIFIKASI FINAL MODUL 4
## INVENTORI DAN MANAJEMEN STOK (VERSI 1.1 TERPADU)

**Status:** DIKUNCI — BASELINE DESAIN RESMI  
**Versi:** 1.1 (Penyempurnaan Concurrency, Valuasi & Constraint Database)  
**Tanggal:** 23 November 2026  
**Arsitektur:** Modular Monolith (Laravel 11+ / PHP 8.3+)  
**Database:** MySQL 8.0+  
**Ruang Lingkup:** Persediaan Multi-Gudang, Lokasi Rak, Reservasi Omnichannel, Ledger Mutasi, Valuasi HPP Moving Average, Stok Opname, Lot/Serial Number

---

# 1. TUJUAN & PRINSIP ARSITEKTUR

Modul Inventori bertanggung jawab mengelola seluruh aktivitas persediaan barang milik tenant, mulai dari penerimaan, penyimpanan, pemindahan, pengeluaran, pemeriksaan, hingga penyesuaian stok.

Modul ini menjadi **pusat pengendalian persediaan tunggal (*Single Source of Inventory Truth*)** untuk seluruh kanal bisnis SalamPOS 2.0.

Fungsi utama:
1. Mengelola stok setiap produk dan varian secara presisi.
2. Mendukung multi-gudang (gudang cabang, gudang pusat, gudang transit, gudang rusak).
3. Mendukung hierarki lokasi penyimpanan (*aisle, rack, bin, shelf*).
4. Mencatat seluruh mutasi barang masuk dan keluar berbasis *ledger*.
5. Mengelola transfer antargudang dan antarcabang dengan status *in-transit*.
6. Mengelola reservasi stok pesanan omnichannel untuk mencegah *overselling*.
7. Mengelola stok opname saat toko beroperasi (*time-snapshot reconciliation*).
8. Mengelola barang rusak (*damaged*), barang hilang, dan karantina (*quarantine*).
9. Menghitung HPP menggunakan metode **Moving Average Cost (MAC)** per varian per gudang.
10. Mendukung pelacakan batch/lot, tanggal kedaluwarsa (*FEFO*), dan nomor seri (*serial number*).
11. Menyediakan riwayat mutasi persediaan yang tidak dapat diubah (*immutable audit trail*).

### 1.1. Prinsip Integritas Mutasi
Semua perubahan stok wajib melalui **Sistem Ledger Inventori Terpusat**:
* POS tidak boleh mengubah saldo stok secara langsung.
* Pembelian tidak boleh menambah saldo stok tanpa dokumen penerimaan barang (*goods receipts*).
* Transfer antargudang tidak boleh memindahkan stok tanpa pencatatan mutasi transit.
* Retur barang tidak otomatis menambah stok layak jual tanpa melalui inspeksi.
* Produksi tidak boleh mengurangi bahan baku tanpa pencatatan konsumsi resep (*bill of materials*).
* **Ledger mutasi (`inventory_transactions` & `items`) adalah sumber sejarah permanen, sedangkan tabel saldo (`inventory_balances`) adalah proyeksi terindeks untuk mempercepat pembacaan stok operasional.**

---

# 2. STRUKTUR GUDANG & LOKASI PENYIMPANAN

## 2.1. Hierarki Gudang Tenant
* Satu tenant dapat memiliki banyak gudang.
* Gudang cabang terikat pada `branch_id`.
* Gudang pusat (*Central Warehouse*) atau gudang konsolidasi memiliki `branch_id = NULL` dan dapat melayani transfer ke berbagai cabang.
* Gudang yang telah memiliki riwayat transaksi **tidak boleh dihapus secara fisik** (hanya boleh dinonaktifkan).

## 2.2. Lokasi Penyimpanan Terperinci (`warehouse_locations`)
Satu gudang dapat memiliki pembagian area bertingkat (*hierarchical locations*):

```text
Gudang Utama
│
├── Area A (Penyimpanan)
│   ├── Rak A-01 (Bin 01, Bin 02)
│   └── Rak A-02
├── Area B (Display Toko)
└── Area Karantina & Retur
```

Tabel `warehouse_locations`:
* `id` BIGINT UNSIGNED AUTO_INCREMENT PK
* `tenant_id` BIGINT UNSIGNED FK
* `warehouse_id` BIGINT UNSIGNED FK
* `parent_id` BIGINT UNSIGNED NULL FK
* `location_code` VARCHAR(50) (Contoh: "A-01-02")
* `location_name` VARCHAR(100)
* `location_type` ENUM('storage', 'display', 'receiving', 'shipping', 'quarantine', 'damaged') DEFAULT 'storage'
* `is_active` BOOLEAN DEFAULT TRUE
* *Index:* `UNIQUE (tenant_id, warehouse_id, location_code)`

---

# 3. KLASIFIKASI STOK & RUMUS KETERSEDIAAN

Sistem tidak menyimpan satu angka stok tunggal, melainkan membedakan status fisik persediaan:

| Jenis Stok | Definisi & Karakteristik |
|---|---|
| **On Hand** | Total stok fisik riil yang tercatat berada di dalam gudang |
| **Reserved** | Stok fisik yang sudah dialokasikan untuk pesanan pelanggan yang belum diserahkan |
| **Available** | Stok bersih yang siap dijual atau dijanjikan kepada pembeli |
| **Quarantine** | Stok yang ditahan sementara untuk pengecekan kualitas atau retur pelanggan |
| **Damaged** | Stok fisik yang rusak/cacat dan tidak boleh dijual |
| **In Transit** | Stok yang telah keluar dari gudang asal tetapi belum dikonfirmasi tiba di gudang tujuan |

### Rumus Ketersediaan Stok Layak Jual:
$$\text{Available Stock} = \text{On Hand} - \text{Reserved}$$

*Stok karantina dan stok rusak tidak dihitung ke dalam stok tersedia (Available).*

---

# 4. STRUKTUR DATABASE UTAMA INVENTORI

## 4.1. Pemisahan Saldo Gudang & Saldo Lokasi Rak
Untuk menghindari celah `NULL` pada constraint unik MySQL:

### A. Tabel `inventory_balances` (Saldo Agregat Gudang)
Tabel ini menjadi acuan utama pemeriksaan stok cepat pada kasir POS dan sistem checkout e-commerce.
* `id` BIGINT UNSIGNED AUTO_INCREMENT PK
* `tenant_id` BIGINT UNSIGNED FK
* `warehouse_id` BIGINT UNSIGNED FK
* `product_variant_id` BIGINT UNSIGNED FK
* `on_hand_qty` DECIMAL(20,6) DEFAULT 0
* `reserved_qty` DECIMAL(20,6) DEFAULT 0
* `quarantine_qty` DECIMAL(20,6) DEFAULT 0
* `damaged_qty` DECIMAL(20,6) DEFAULT 0
* `updated_at` DATETIME
* *Index Wajib:* `UNIQUE KEY uq_inv_balance (tenant_id, warehouse_id, product_variant_id)`

### B. Tabel `inventory_location_balances` (Saldo Rinci per Rak/Bin - Opsional)
Digunakan hanya jika tenant mengaktifkan manajemen lokasi rak/gudang terperinci.
* `id` BIGINT UNSIGNED AUTO_INCREMENT PK
* `tenant_id` BIGINT UNSIGNED FK
* `warehouse_id` BIGINT UNSIGNED FK
* `warehouse_location_id` BIGINT UNSIGNED FK
* `product_variant_id` BIGINT UNSIGNED FK
* `quantity` DECIMAL(20,6) DEFAULT 0
* `updated_at` DATETIME
* *Index Wajib:* `UNIQUE KEY uq_inv_loc_balance (tenant_id, warehouse_location_id, product_variant_id)`

---

## 4.2. Buku Besar Mutasi Inventori (Inventory Ledger)

### `inventory_transactions` (Header Dokumen Mutasi)
* `id` BIGINT UNSIGNED AUTO_INCREMENT PK
* `tenant_id` BIGINT UNSIGNED FK
* `transaction_number` VARCHAR(100) UNIQUE (Nomor Mutasi Resmi)
* `transaction_type` ENUM(
    'opening_balance', 'purchase_receipt', 'sale_issue', 'sales_return',
    'purchase_return', 'transfer_out', 'transfer_in', 'adjustment_in',
    'adjustment_out', 'stock_count_adjustment', 'production_consumption',
    'production_output', 'internal_usage'
  )
* `source_type` VARCHAR(100) (Polymorphic: `Sale`, `GoodsReceipt`, `StockTransfer`, `StockCount`, etc.)
* `source_id` BIGINT UNSIGNED NULL
* `status` ENUM('draft', 'posted', 'cancelled') DEFAULT 'posted'
* `transaction_date` DATETIME
* `created_by` BIGINT UNSIGNED FK (`users.id`)
* `approved_by` BIGINT UNSIGNED NULL FK (`users.id`)
* `posted_at` DATETIME
* `notes` TEXT NULL

### `inventory_transaction_items` (Rincian Mutasi & Snapshot Biaya)
* `id` BIGINT UNSIGNED AUTO_INCREMENT PK
* `tenant_id` BIGINT UNSIGNED FK
* `inventory_transaction_id` BIGINT UNSIGNED FK
* `product_variant_id` BIGINT UNSIGNED FK
* `warehouse_id` BIGINT UNSIGNED FK
* `warehouse_location_id` BIGINT UNSIGNED NULL FK
* `inventory_lot_id` BIGINT UNSIGNED NULL FK
* `quantity` DECIMAL(20,6) (Kuantitas dalam satuan transaksi)
* `base_quantity` DECIMAL(20,6) (Kuantitas dalam satuan dasar produk)
* `unit_id` BIGINT UNSIGNED FK
* `conversion_factor_snapshot` DECIMAL(20,6)
* `direction` ENUM('in', 'out')
* `unit_cost` DECIMAL(20,4) (HPP rata-rata per unit saat transaksi)
* `total_cost` DECIMAL(20,4) (Valuasi moneter = `base_quantity * unit_cost`)
* *Index Wajib:* `INDEX (tenant_id, warehouse_id, product_variant_id, created_at)`

---

# 5. SISTEM RESERVASI STOK OMNICHANNEL

Reservasi menjamin stok pesanan dari toko online atau marketplace tidak diserobot oleh kasir toko fisik saat pesanan sedang disiapkan.

### `inventory_reservations`
* `id` BIGINT UNSIGNED AUTO_INCREMENT PK
* `tenant_id` BIGINT UNSIGNED FK
* `warehouse_id` BIGINT UNSIGNED FK
* `product_variant_id` BIGINT UNSIGNED FK
* `source_type` VARCHAR(100) (Contoh: `SalesOrder`)
* `source_id` BIGINT UNSIGNED
* `reserved_qty` DECIMAL(20,6)
* `fulfilled_qty` DECIMAL(20,6) DEFAULT 0
* `released_qty` DECIMAL(20,6) DEFAULT 0
* `status` ENUM('active', 'partially_fulfilled', 'fulfilled', 'released', 'expired', 'cancelled') DEFAULT 'active'
* `reserved_at` DATETIME
* `expires_at` DATETIME NULL (Batas waktu pembayaran)
* `released_at` DATETIME NULL

### Siklus Reservasi:
1. Pesanan dikonfirmasi -> Sistem membuat reservasi (`reserved_qty = X`, `inventory_balances.reserved_qty += X`). Stok fisik `on_hand` belum berkurang.
2. Saat barang dikirim/diserahkan -> Mutasi `sale_issue` memotong `on_hand_qty` dan menyelesaikan reservasi (`status = 'fulfilled'`).
3. Jika pesanan dibatalkan/kadaluwarsa -> Reservasi dilepas (`status = 'released'`, `inventory_balances.reserved_qty -= X`).

---

# 6. TRANSFER STOK & MANAJEMEN IN-TRANSIT

Barang yang berpindah antar-gudang atau antar-cabang tidak boleh langsung muncul di gudang tujuan.

Tabel:
* `stock_transfers`: Header pengiriman (`transfer_number`, `source_warehouse_id`, `destination_warehouse_id`, `status: draft/sent/partially_received/received/cancelled`, `shipped_at`, `received_at`).
* `stock_transfer_items`: Rincian barang yang dikirim (`quantity_shipped`, `quantity_received`, `difference_quantity`).
* `stock_transfer_receipts`: Riwayat penerimaan fisik bertahap oleh petugas gudang tujuan.

### Penanganan Selisih Transfer:
Jika dikirim 100 unit dan hanya diterima 95 unit:
* 95 unit masuk ke saldo gudang tujuan.
* 5 unit selisih wajib dicatat alasannya (`damaged_in_transit` atau `lost_in_transit`).
* Sistem otomatis menerbitkan mutasi penyesuaian biaya kehilangan/kerusakan.

---

# 7. STOK OPNAME SAAT OPERASIONAL AKTIF (SNAPSHOT TIME RECONCILIATION)

Toko tidak perlu tutup saat melakukan penghitungan fisik stok (*stock take*).

Tabel:
* `stock_counts`: Sesi stok opname (`count_number`, `warehouse_id`, `snapshot_at`, `status: in_progress/approved/cancelled`).
* `stock_count_items`: Rincian penghitungan (`system_snapshot_qty`, `counted_qty`, `interim_movements_qty`, `final_discrepancy_qty`).
* `stock_count_adjustments`: Dokumen penyesuaian stok yang disetujui supervisor.

### Rumus Rekonsiliasi Opname Berjalan:
$$\text{Final Discrepancy} = \text{Counted Qty} - (\text{System Snapshot Qty} + \Delta \text{Mutasi Pasca-Snapshot})$$
*Jika opname dimulai pukul 10.00 (stok tercatat 100), lalu pukul 10.15 ada penjualan 5 unit, dan fisik dihitung 95 unit pada 10.30: Sistem mengenali bahwa selisih riil adalah 0 (bukan selisih -5).*

---

# 8. VALUASI PERSADAAN: MOVING AVERAGE COST (MAC)

SalamPOS 2.0 menetapkan **Moving Average Cost (MAC)** sebagai metode kalkulasi HPP resmi.

### 8.1. Rumus HPP Bergerak:
$$\text{New Average Cost} = \frac{(\text{Current Qty} \times \text{Current Avg Cost}) + (\text{Incoming Qty} \times \text{Incoming Purchase Price})}{\text{Current Qty} + \text{Incoming Qty}}$$

### 8.2. Tabel Valuasi Persediaan:
* `inventory_cost_balances`:
  * `id`, `tenant_id`, `warehouse_id`, `product_variant_id`
  * `quantity` DECIMAL(20,6)
  * `average_unit_cost` DECIMAL(20,4)
  * `total_inventory_value` DECIMAL(20,4)
  * `updated_at` DATETIME
  * *Index:* `UNIQUE (tenant_id, warehouse_id, product_variant_id)`
* `inventory_cost_adjustments`:
  * Mencatat riwayat perubahan nilai persediaan akibat rekonsiliasi stok negatif, koreksi harga beli retroaktif, atau penyesuaian nilai buku.

---

# 9. KEBIJAKAN STOK NEGATIF & RETROACTIVE COGS RECONCILIATION

Default kebijakan tenant adalah **`strict` (Transaksi ditolak jika stok kurang)**.

Jika tenant memilih mode `warning` atau `authorized` (misal kasir offline atau ritel cepat):
1. Transaksi penjualan diizinkan dengan stok menjadi negatif.
2. HPP sementara menggunakan `average_unit_cost` terakhir yang diketahui.
3. **Mekanisme Rekonsiliasi Retroaktif (*Retroactive COGS Variance*):**
   * Saat barang fisik masuk dari pemasok dengan harga beli riil yang baru:
   * Sistem menghitung varians antara HPP sementara dan HPP riil terhadap kuantitas yang sempat minus.
   * Selisih nilai dicatat ke `inventory_cost_adjustments`.
   * Sistem menerbitkan event outbox ke modul **Keuangan & Akuntansi** untuk mem-posting **Jurnal Selisih HPP (*COGS Variance Journal*)** secara otomatis.

---

# 10. BATCH, EXPIRY DATE (FEFO), & SERIAL NUMBER

Konfigurasi pelacakan diaktifkan per produk/varian:
* `tracking_type`: `none`, `lot`, `serial`.
* `inventory_lots`: Data batch (`lot_number`, `production_date`, `expiry_date`, `supplier_id`).
* `inventory_serials`: Data nomor seri individual (`serial_number`, `status: in_stock/sold/damaged`).
* `inventory_lot_balances`: Saldo stok per lot dan gudang.

Metode pengeluaran otomatis:
* **FEFO (First Expired, First Out):** Mengeluarkan lot dengan tanggal kedaluwarsa terdekat (wajib untuk Makanan, Minuman, Farmasi/Apotek).
* **FIFO (First In, First Out):** Mengeluarkan lot yang pertama kali diterima.

---

# 11. PENCEGAHAN RACE CONDITION (CONCURRENCY CONTROL)

Untuk mencegah dua kasir/pesanan online memotong unit barang terakhir secara bersamaan:

### Aturan Wajib di Service Layer Laravel:
1. **Pessimistic Locking (`lockForUpdate`):**
   Setiap transaksi pengurangan/reservasi stok wajib mengunci baris saldo:
   ```php
   $balance = InventoryBalance::where('tenant_id', $tenantId)
       ->where('warehouse_id', $warehouseId)
       ->where('product_variant_id', $variantId)
       ->lockForUpdate()
       ->first();
   ```
2. **Atomic Conditional Decrement (Sebagai Layer Pertahanan Kedua):**
   ```sql
   UPDATE inventory_balances 
   SET on_hand_qty = on_hand_qty - :qty,
       updated_at = NOW()
   WHERE id = :id 
     AND (on_hand_qty - reserved_qty) >= :qty;
   ```
   *Jika baris yang ter-update = 0 (karena stok sudah terpotong transaksi lain), sistem otomatis membatalkan transaksi dan melempar `InsufficientStockException`.*

---

# 12. DAFTAR TABEL FINAL MODUL 4

| No. | Nama Tabel | Tanggung Jawab Utama |
|---:|---|---|
| 1 | `inventory_settings` | Konfigurasi umum inventori tingkat tenant |
| 2 | `inventory_warehouse_settings` | Konfigurasi khusus per gudang (batas min/max, gudang default) |
| 3 | `warehouse_locations` | Struktur area, rak, dan bin penyimpanan bertingkat |
| 4 | `inventory_balances` | Saldo agregat cepat per varian per gudang (On Hand, Reserved, Available) |
| 5 | `inventory_location_balances` | Saldo detail per lokasi rak/bin penyimpanan |
| 6 | `inventory_transactions` | Header dokumen transaksi mutasi persediaan |
| 7 | `inventory_transaction_items` | Rincian baris mutasi stok beserta kuantitas dan valuasi HPP |
| 8 | `inventory_cost_balances` | Saldo nilai buku persediaan dan HPP Moving Average per gudang |
| 9 | `inventory_cost_adjustments` | Catatan penyesuaian nilai persediaan dan rekonsiliasi varians HPP |
| 10 | `inventory_reservations` | Alokasi reservasi stok untuk pesanan omnichannel |
| 11 | `stock_transfers` | Header dokumen mutasi transfer antargudang |
| 12 | `stock_transfer_items` | Rincian barang transfer (jumlah dikirim vs jumlah diterima) |
| 13 | `stock_transfer_receipts` | Riwayat konfirmasi penerimaan fisik transfer bertahap |
| 14 | `stock_counts` | Sesi stok opname fisik dan snapshot waktu |
| 15 | `stock_count_items` | Rincian penghitungan fisik opname dan komparasi sistem |
| 16 | `stock_count_adjustments` | Penyesuaian persediaan hasil rekonsiliasi opname |
| 17 | `inventory_lots` | Master data nomor batch dan tanggal kedaluwarsa |
| 18 | `inventory_lot_balances` | Saldo persediaan per batch/lot |
| 19 | `inventory_serials` | Master nomor seri individual (*Serial Number Tracking*) |

---

# 13. KESIMPULAN

**STATUS DOKUMEN: BASELINE DESAIN MODUL 4 RESMI DIKUNCI.**

Modul Inventori kini memiliki arsitektur yang sangat tangguh:
- Bebas dari anomali `NULL` pada unique key MySQL.
- Bebas dari *race condition* kasir bersamaan melalui *Pessimistic Locking*.
- Mendukung stok opname saat toko buka tanpa bias penjualan.
- Mendukung rekonsiliasi varians HPP retroaktif saat stok sempat minus.
- Memisahkan secara disiplin antara buku besar historis dan saldo operasional cepat.
