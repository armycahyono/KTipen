# SALAMPOS 2.0 — BLUEPRINT TAHAP 2 (VERSI 2.0 FINAL)
## ERD Detail, Rancangan Database & Spesifikasi Arsitektur

**Status:** Disetujui & Terkunci sebagai *Single Source of Truth*  
**Arsitektur:** Modular Monolith  
**Backend:** Laravel (PHP 8.3+)  
**Database:** MySQL 8.0+  
**Model SaaS:** Multi-Tenant Shared Database dengan Composite Context Isolation  
**POS:** Web Backoffice, PWA POS, Offline-First Ready dengan Idempotency

---

# BAB I. PRINSIP INTI & PEMISAHAN 4 LAPISAN PENCATATAN

Fondasi utama SalamPOS 2.0 memisahkan 4 jenis pencatatan ekonomi yang saling independen tetapi terhubung secara konsisten:

```text
                           DOKUMEN BISNIS
                 (sales, purchases, returns)
                               │
            ┌──────────────────┼──────────────────┐
            ▼                  ▼                  ▼
      PERGERAKAN UANG    PERGERAKAN STOK    OPERASIONAL KASIR
         (payments,      (stock_movements)   (cashier_shifts,
    payment_allocations)                     cash_movements)
            │                  │                  │
            └──────────────────┼──────────────────┘
                               ▼
                         OUTBOX EVENT
                        (outbox_events)
                               │
                               ▼ (Asynchronous Queue)
                           AKUNTANSI
                       (journal_entries,
                      journal_entry_lines)
```

| Lapisan Pencatatan | Tabel Utama | Tanggung Jawab & Karakteristik |
|---|---|---|
| **1. Transaksi Bisnis** | `sales`, `purchases`, `sale_returns` | Mencatat komitmen dan kejadian operasional bisnis (faktur, item, pajak, diskon). |
| **2. Pergerakan Stok** | `stock_movements` | Buku besar fisik persediaan dengan kuantitas dan valuasi HPP (*unit cost*). |
| **3. Pergerakan Uang** | `payments`, `payment_allocations` | Arus uang riil (*Tender, Change, Net*) yang dialokasikan ke dokumen tagihan. |
| **4. Akuntansi Formal** | `journal_entries`, `lines` | Pembukuan debit/kredit (*Double-Entry*) yang diposting secara asinkron (*Event-Driven*). |

---

# BAB II. SPESIFIKASI SKEMA TABEL PER DOMAIN

## 2.1. Modul Platform SaaS

### `tenants`
* `id` BIGINT UNSIGNED AUTO_INCREMENT PK
* `uuid` CHAR(36) UNIQUE (UUID v7)
* `code` VARCHAR(50) UNIQUE (Kode unik usaha)
* `name` VARCHAR(150) (Nama badan usaha)
* `slug` VARCHAR(100) UNIQUE (Subdomain/identitas URL)
* `email` VARCHAR(100)
* `phone` VARCHAR(30)
* `status` ENUM('trial', 'active', 'suspended', 'inactive') DEFAULT 'trial'
* `owner_user_id` BIGINT UNSIGNED FK (`users.id`)
* `timezone` VARCHAR(50) DEFAULT 'Asia/Jakarta'
* `currency` VARCHAR(10) DEFAULT 'IDR'
* `created_at`, `updated_at`, `deleted_at` DATETIME

### `subscription_plans`, `modules`, `features`, `plan_modules`, `plan_features`
Mengelola paket langganan, fitur berbayar, dan kuota modul (cabang, user, gudang, modul akuntansi, offline POS).

### `subscriptions`, `subscription_items`, `saas_invoices`, `saas_payments`
Pengelolaan penagihan dan pembayaran langganan SaaS (terisolasi penuh dari transaksi penjualan tenant).

---

## 2.2. Modul Organisasi Tenant & Isolasi Komposit

### `tenant_profiles` & `business_types`
* `tenant_profiles`: Profil legal, NPWP, alamat, logo, deskripsi usaha, konfigurasi JSON.
* `business_types`: Klasifikasi (Retail, Grosir, Minimarket, Distributor, Resto/Kafe, Apotek, Jasa).

### `branches`
* `id` BIGINT UNSIGNED AUTO_INCREMENT PK
* `tenant_id` BIGINT UNSIGNED FK
* `code` VARCHAR(50)
* `name` VARCHAR(150)
* `address` TEXT, `phone` VARCHAR(30), `email` VARCHAR(100)
* `timezone` VARCHAR(50) DEFAULT 'Asia/Jakarta'
* `is_main` BOOLEAN DEFAULT FALSE
* `status` ENUM('active', 'inactive') DEFAULT 'active'
* *Index:* `UNIQUE (tenant_id, id)`, `UNIQUE (tenant_id, code)`

### `warehouses`
* `id` BIGINT UNSIGNED AUTO_INCREMENT PK
* `tenant_id` BIGINT UNSIGNED FK
* `branch_id` BIGINT UNSIGNED NULL FK (NULL = Gudang Konsolidasi/Pusat)
* `code` VARCHAR(50)
* `name` VARCHAR(150)
* `warehouse_type` ENUM('storage', 'sales', 'transit', 'damaged', 'other') DEFAULT 'sales'
* `is_default` BOOLEAN DEFAULT FALSE
* `status` ENUM('active', 'inactive') DEFAULT 'active'
* *Index:* `UNIQUE (tenant_id, id)`, `UNIQUE (tenant_id, code)`
* *Composite Foreign Key:* `(tenant_id, branch_id) REFERENCES branches(tenant_id, id)`

---

## 2.3. Modul Pengguna & Hak Akses (RBAC Ter-Scope)

### `users` (Global Platform Account)
* `id` BIGINT UNSIGNED AUTO_INCREMENT PK
* `name` VARCHAR(150)
* `email` VARCHAR(150) UNIQUE
* `phone` VARCHAR(30) NULL
* `password` VARCHAR(255)
* `email_verified_at` DATETIME NULL
* `status` ENUM('active', 'inactive', 'suspended') DEFAULT 'active'
* `last_login_at` DATETIME NULL

### `tenant_users` & `user_role_assignments`
* `tenant_users`: Relasi akun global ke tenant (`tenant_id`, `user_id`, `status`, `joined_at`).
* `roles`, `permissions`, `role_permissions`: Kamus peran dan perizinan teknis.
* `user_role_assignments`: Mengikat `user_id`, `role_id` dengan scope spesifik:
  * `branch_id NULL` -> Berlaku di semua cabang tenant jika NULL, atau spesifik cabang tertentu.
  * `warehouse_id NULL` -> Berlaku di semua gudang jika NULL, atau spesifik gudang tertentu.

---

## 2.4. Modul Produk, Satuan, Resep & Bundle

### `products`, `product_variants`, `units`, `product_units`, `product_barcodes`
* Master produk di tingkat tenant dengan SKU unik per tenant.
* Multi-satuan (`product_units`) menyimpan `conversion_factor` terhadap `base_unit_id` (Satuan Terkecil Stok).
* Multi-barcode (`product_barcodes`) dapat dipetakan per varian dan satuan.

### `product_compositions`
Menentukan jenis perlakuan produk komposit:
* `id` BIGINT UNSIGNED AUTO_INCREMENT PK
* `tenant_id` BIGINT UNSIGNED FK
* `product_variant_id` BIGINT UNSIGNED FK
* `composition_type` ENUM('bundle', 'recipe', 'manufactured')
* `active_recipe_id` BIGINT UNSIGNED NULL FK
* `is_active` BOOLEAN DEFAULT TRUE

### `product_recipes` & `product_recipe_items`
* `product_recipes`: Header formula (`product_variant_id`, `recipe_name`, `output_quantity`, `output_unit_id`, `version`, `effective_from`, `effective_until`).
* `product_recipe_items`: Rincian bahan (`product_recipe_id`, `component_product_variant_id`, `quantity`, `unit_id`, `wastage_percentage`).

### `price_lists` & `product_prices`
Daftar harga multi-tier (Retail, Grosir, VIP, Cabang).
* Aturan prioritas evaluasi harga:
  1. Harga Spesifik Cabang (`branch_id IS NOT NULL`)
  2. Daftar Harga Kelompok Pelanggan (`customer_group_id`)
  3. Harga Default Tenant (`branch_id IS NULL`)

---

## 2.5. Modul Pajak & Otorisasi Supervisor

### `tax_rates`, `product_taxes`, `tax_settings`
* `tax_rates`: Master tarif pajak (`name`, `rate`, `tax_type`).
* `product_taxes`: Pemetaan varian produk kena pajak / bebas pajak.
* `tax_settings`: Konfigurasi tenant (`tax_calculation_mode`, `default_tax_included`).

### `approval_requests` (Otorisasi Supervisor)
* `id` BIGINT UNSIGNED AUTO_INCREMENT PK
* `tenant_id` BIGINT UNSIGNED FK
* `branch_id` BIGINT UNSIGNED FK
* `requested_by` BIGINT UNSIGNED FK (`users.id`)
* `approved_by` BIGINT UNSIGNED NULL FK (`users.id`)
* `approval_type` ENUM('manual_discount', 'manual_price_override', 'item_void', 'transaction_cancel', 'stock_adjustment', 'return_approval')
* `source_type` VARCHAR(100), `source_id` BIGINT UNSIGNED
* `reason` TEXT
* `status` ENUM('pending', 'approved', 'rejected') DEFAULT 'pending'
* `requested_at`, `approved_at` DATETIME

---

## 2.6. Modul Penjualan & POS (Web/PWA/Offline)

### `sales`
* `id` BIGINT UNSIGNED AUTO_INCREMENT PK
* `tenant_id` BIGINT UNSIGNED FK
* `branch_id` BIGINT UNSIGNED FK
* `warehouse_id` BIGINT UNSIGNED FK
* `customer_id` BIGINT UNSIGNED NULL FK
* `cashier_id` BIGINT UNSIGNED FK (`users.id`)
* `cashier_shift_id` BIGINT UNSIGNED NULL FK
* `terminal_id` BIGINT UNSIGNED NULL FK
* `invoice_number` VARCHAR(100) (Nomor Struk Resmi)
* `client_transaction_uuid` CHAR(36) NULL (UUID v7 dari POS Klien Offline)
* `offline_created_at` DATETIME NULL
* `synced_at` DATETIME NULL
* `transaction_date` DATETIME
* `subtotal` DECIMAL(20,4)
* `discount_total` DECIMAL(20,4) DEFAULT 0
* `tax_total` DECIMAL(20,4) DEFAULT 0
* `rounding_total` DECIMAL(20,4) DEFAULT 0
* `grand_total` DECIMAL(20,4)
* `paid_total` DECIMAL(20,4) DEFAULT 0 (Total uang diserahkan)
* `change_total` DECIMAL(20,4) DEFAULT 0 (Total uang kembalian)
* `due_total` DECIMAL(20,4) DEFAULT 0 (Sisa piutang penjualan tempo)
* `status` ENUM('draft', 'completed', 'partially_paid', 'unpaid', 'cancelled') DEFAULT 'completed'
* `notes` TEXT NULL
* *Index:* `UNIQUE (tenant_id, client_transaction_uuid)`, `INDEX (tenant_id, branch_id, transaction_date)`

### `sale_items`
Snapshot lengkap produk terjual:
* `id`, `tenant_id`, `sale_id`, `product_id`, `product_variant_id`, `product_name_snapshot`, `sku_snapshot`, `unit_id`, `unit_name_snapshot`, `quantity`, `conversion_factor_snapshot`, `base_quantity`, `unit_price`, `discount_amount`, `tax_amount`, `subtotal`, `total`, `cost_snapshot`.

### `sale_item_components` (Snapshot Bahan/Komponen Terjual)
* `id` BIGINT UNSIGNED AUTO_INCREMENT PK
* `tenant_id` BIGINT UNSIGNED FK
* `sale_item_id` BIGINT UNSIGNED FK
* `component_product_variant_id` BIGINT UNSIGNED FK
* `product_recipe_id` BIGINT UNSIGNED NULL FK
* `component_name_snapshot` VARCHAR(200)
* `quantity` DECIMAL(20,6)
* `unit_id` BIGINT UNSIGNED FK
* `conversion_factor_snapshot` DECIMAL(20,6)
* `base_quantity` DECIMAL(20,6)
* `unit_cost_snapshot` DECIMAL(20,4)
* *Fungsi:* Menjamin bahwa jika resep berubah di kemudian hari, riwayat bahan dan HPP transaksi historis tetap 100% konsisten.

---

## 2.7. Modul Pembayaran Universal & Uang Kembalian

### `payments` (Penyelarasan Tiga Nilai Pembayaran)
* `id` BIGINT UNSIGNED AUTO_INCREMENT PK
* `tenant_id` BIGINT UNSIGNED FK
* `branch_id` BIGINT UNSIGNED FK
* `payment_number` VARCHAR(100) UNIQUE
* `direction` ENUM('incoming', 'outgoing')
* `payment_method_id` BIGINT UNSIGNED FK
* `cash_account_id` BIGINT UNSIGNED FK (`cash_accounts.id` - Kas/Bank penerima/penyedia)
* **`tender_amount`** DECIMAL(20,4) (Uang fisik diserahkan pelanggan)
* **`change_amount`** DECIMAL(20,4) DEFAULT 0 (Uang kembalian)
* **`net_amount`** DECIMAL(20,4) (Nilai bersih = `tender_amount - change_amount`)
* `payment_date` DATETIME
* `reference_number` VARCHAR(100) NULL
* `status` ENUM('pending', 'verified', 'cancelled') DEFAULT 'verified'
* `received_by` BIGINT UNSIGNED FK (`users.id`)

### `payment_allocations` (Polymorphic Allocation)
* `id` BIGINT UNSIGNED AUTO_INCREMENT PK
* `tenant_id` BIGINT UNSIGNED FK
* `payment_id` BIGINT UNSIGNED FK
* `allocatable_type` VARCHAR(100) (Contoh: `Sale`, `PurchaseInvoice`)
* `allocatable_id` BIGINT UNSIGNED
* `amount` DECIMAL(20,4) (Jumlah pelunasan dokumen = `net_amount`)

### `cashier_shifts` & `cash_movements`
* `cash_movements`: Menyimpan `tender_amount`, `change_amount`, dan `net_amount` untuk rekonsiliasi kas.
* Rumus kas yang diharapkan saat tutup shift:
  $$\text{Expected Cash} = \text{Opening Cash} + \sum \text{Net Cash Payments} + \sum \text{Cash Movement In} - \sum \text{Cash Movement Out}$$

---

## 2.8. Modul Inventaris & Persediaan (Ledger Valuasi)

### `stock_balances`
Proyeksi saldo cepat: `quantity_on_hand`, `quantity_reserved`, `quantity_available`, `current_average_cost`.

### `stock_movements` (Buku Besar Mutasi & Biaya)
* `id` BIGINT UNSIGNED AUTO_INCREMENT PK
* `tenant_id` BIGINT UNSIGNED FK
* `branch_id` BIGINT UNSIGNED FK
* `warehouse_id` BIGINT UNSIGNED FK
* `product_variant_id` BIGINT UNSIGNED FK
* `product_batch_id` BIGINT UNSIGNED NULL FK
* `movement_type` ENUM('opening', 'purchase', 'sale', 'sale_return', 'purchase_return', 'transfer_in', 'transfer_out', 'adjustment', 'production', 'composite_usage', 'other')
* `quantity_in` DECIMAL(20,6) DEFAULT 0
* `quantity_out` DECIMAL(20,6) DEFAULT 0
* `balance_after` DECIMAL(20,6)
* **`unit_cost`** DECIMAL(20,4) (HPP Moving Average saat mutasi terjadi)
* **`total_cost`** DECIMAL(20,4) (Valuasi moneter mutasi)
* `source_type` VARCHAR(100), `source_id` BIGINT UNSIGNED
* `movement_date` DATETIME, `created_by` BIGINT UNSIGNED FK

### `stock_transfers`, `stock_opnames`, `stock_adjustments`, `product_batches`
Mengelola perpindahan antar gudang dengan status transit, stok opname fisik, dan pelacakan batch/kadaluwarsa.

---

## 2.9. Modul Pembelian (3-Way Matching Standard)

* `suppliers`: Rekanan pemasok.
* `purchase_orders` & `items`: Pesanan pembelian.
* `goods_receipts` & `items`: Penerimaan barang fisik (pemicu penambahan stok dan perhitungan HPP baru).
* `purchase_invoices` & `items`: Faktur tagihan supplier (pencatatan utang usaha *Accounts Payable*).
* `purchase_returns`: Retur pembelian barang rusak/cacat.

---

## 2.10. Modul Keuangan & Akuntansi Double-Entry

### `cash_accounts`, `financial_transactions`, `expenses`, `account_transfers`
Pengelolaan kas dan bank operasional harian.

### `outbox_events` (Pola Transactional Outbox)
* `id` BIGINT UNSIGNED AUTO_INCREMENT PK
* `tenant_id` BIGINT UNSIGNED FK
* `event_uuid` CHAR(36) UNIQUE (UUID v7)
* `event_type` VARCHAR(100) (Contoh: `sale.completed`, `purchase.posted`)
* `aggregate_type` VARCHAR(100), `aggregate_id` BIGINT UNSIGNED
* `payload` JSON
* `status` ENUM('pending', 'processing', 'completed', 'failed') DEFAULT 'pending'
* `attempts` INT DEFAULT 0
* `processed_at`, `created_at` DATETIME

### `chart_of_accounts`, `accounting_periods`, `journal_entries`, `journal_entry_lines`
* Standar akuntansi *Double-Entry*.
* Background worker membaca `outbox_events` dan memposting jurnal otomatis dengan syarat validasi:
  $$\sum \text{Debit} = \sum \text{Credit}$$

---

## 2.11. Modul POS Offline & Idempotency Sync

### `pos_terminals`
Pendaftaran mesin/browser kasir (`terminal_code`, `device_uuid`, `last_sync_at`).

### `offline_sync_batches` & `offline_sync_items`
* Melacak paket sinkronisasi offline.
* `offline_sync_items` mencatat `client_transaction_uuid`, `client_sequence`, `request_hash`, dan status pemrosesan.
* **Mekanisme Idempotency:** Jika `client_transaction_uuid` sudah pernah diproses dengan `request_hash` yang identik, server mengembalikan respon sukses sebelumnya secara atomik tanpa memproses ulang transaksi.

---

# BAB III. 22 KEPUTUSAN ARSITEKTUR TERKUNCI

| No. | Topik Bisnis / Teknis | Keputusan Resmi (Locked) |
|---|---|---|
| 1 | **SaaS Multi-Tenant** | Shared Database dengan isolasi ketat via `tenant_id` dan Composite Foreign Key. |
| 2 | **Multi-Cabang & Multi-Gudang** | Didukung penuh; cabang boleh tanpa gudang (jasa) atau terhubung ke gudang bersama. |
| 3 | **User Lintas Tenant** | 1 akun email global dapat mengakses banyak tenant dengan role/scope terpisah. |
| 4 | **Produk & Varian** | Master milik tenant; produk tunggal memiliki 1 varian default. |
| 5 | **Multi-Satuan (UOM)** | Seluruh perhitungan stok berbasis *Base Unit* (Satuan Terkecil). |
| 6 | **Hierarki Harga** | 1. Harga Cabang -> 2. Daftar Harga Pelanggan -> 3. Harga Default Tenant. |
| 7 | **POS Online & Offline** | Offline-ready via PWA + IndexedDB; sync otomatis saat internet kembali. |
| 8 | **Pembayaran Campuran** | 1 faktur dapat dibayar dengan beberapa metode via `payment_allocations`. |
| 9 | **Pembayaran Sebagian** | Pelunasan bertahap/tempo dilacak via `due_total` pada dokumen penjualan/pembelian. |
| 10 | **Pemisahan Uang Kembalian** | `net_amount = tender_amount - change_amount`; kembalian tidak dianggap alokasi negatif. |
| 11 | **Metode HPP Persediaan** | *Moving Average Cost* (Rata-rata Bergerak) yang dihitung ulang saat barang masuk. |
| 12 | **Kebijakan Stok Negatif** | Mode default: **Strict (Ditolak)**. Dapat diubah ke *Warning/Authorized* per tenant. |
| 13 | **Pemeriksaan Retur Barang** | Wajib memilih kondisi: Layak Jual (Restock), Karantina, atau Rusak. |
| 14 | **Bundle vs Resep** | Bundle memotong stok produk jadi; Resep memotong stok bahan baku berdasarkan formula aktif. |
| 15 | **Snapshot Komposisi** | Komposisi bahan tersimpan di `sale_item_components` agar perubahan resep tidak merusak histori. |
| 16 | **Composite Foreign Key** | MySQL menegakkan `UNIQUE (tenant_id, id)` untuk mencegah kebocoran data antar-tenant. |
| 17 | **Idempotency UUID** | Transaksi POS wajib memiliki UUID v7 unik; duplikasi payload identik dikembalikan sukses. |
| 18 | **Akuntansi Double-Entry** | Modul opsional; saldo debit harus sama dengan kredit sebelum diposting. |
| 19 | **Pola Transactional Outbox** | Transaksi penjualan dan event outbox ditulis atomik; worker queue membuat jurnal akuntansi. |
| 20 | **Fleksibilitas Pajak** | Mendukung *Include Tax* dan *Exclude Tax* per item atau per transaksi. |
| 21 | **Otorisasi Supervisor** | Tindakan rawan (Void, Diskon di luar batas, Batal Struk) wajib persetujuan PIN supervisor. |
| 22 | **Audit Trail Immutability** | Transaksi final tidak boleh dihapus fisik; perubahan master dicatat di `audit_logs`. |

---

# BAB IV. URUTAN TAHAPAN EKSEKUSI MIGRATION LARAVEL

Saat tahap coding dimulai, migration Laravel akan dijalankan mengikuti 17 tahap dependensi relasi:

```text
[Tahap 1: Platform Core]      tenants, subscription_plans, modules, features
           │
[Tahap 2: Organisasi]         business_types, tenant_profiles, branches, warehouses
           │
[Tahap 3: Pengguna & RBAC]    users, tenant_users, roles, permissions, user_role_assignments
           │
[Tahap 4: Langganan SaaS]     subscriptions, subscription_items, saas_invoices, saas_payments
           │
[Tahap 5: Master Produk]      product_categories, brands, units, products, product_variants
           │
[Tahap 6: Harga & Resep]      product_units, product_barcodes, price_lists, product_prices,
                              product_compositions, product_recipes, product_recipe_items
           │
[Tahap 7: Relasi Kontak]      customer_groups, customers, suppliers
           │
[Tahap 8: Pajak & Supervisor] tax_rates, product_taxes, tax_settings, approval_requests
           │
[Tahap 9: POS & Kasir]        pos_terminals, cashier_shifts, cash_movements, promotions, coupons,
                              sales, sale_items, sale_item_components
           │
[Tahap 10: Pembayaran Universal] cash_accounts, payment_methods, payments, payment_allocations
           │
[Tahap 11: Retur Penjualan]   sale_returns, sale_return_items
           │
[Tahap 12: Inventaris Ledger] product_batches, stock_balances, stock_movements,
                              stock_transfers, stock_opnames, stock_adjustments
           │
[Tahap 13: Pembelian/PO]      purchase_orders, goods_receipts, purchase_invoices, purchase_returns
           │
[Tahap 14: Keuangan Toko]     expenses, expense_categories, account_transfers, financial_transactions
           │
[Tahap 15: Outbox & Akuntansi] outbox_events, chart_of_accounts, accounting_periods,
                              journal_entries, journal_entry_lines, accounting_settings
           │
[Tahap 16: Sinkronisasi POS]  offline_sync_batches, offline_sync_items
           │
[Tahap 17: Pengaturan/Audit]  tenant_settings, branch_settings, tenant_module_settings, audit_logs
```
