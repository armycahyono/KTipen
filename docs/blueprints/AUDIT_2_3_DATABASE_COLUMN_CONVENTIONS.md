# SALAMPOS 2.0 — DATABASE COLUMN, TENANCY & FOREIGN KEY INTEGRITY STANDARDS
# TAHAP 2.3: STANDARISASI KOLOM, ATRIBUT AUDIT, ZONA WAKTU & ATURAN FK TERPADU

**Proyek:** SalamPOS 2.0  
**Status:** DIKUNCI — MASTER SCHEMA & CONVENTIONS BASELINE  
**Lingkup:** Seluruh 203 Tabel Kanonikal SalamPOS 2.0  
**Tujuan Dokumen:** Mengintegrasikan konvensi kolom, aturan Foreign Key terpadu, presisi tipe data, jejak audit pengguna, dan tata kelola zona waktu multi-cabang.

---

## 1. TIGA TINGKATAN KONTEKS MULTI-TENANCY

Setiap tabel di SalamPOS 2.0 wajib tunduk pada salah satu dari 3 kategori konteks berikut:

```text
┌────────────────────────────────────────────────────────────────────────┐
│ 1. GLOBAL PLATFORM CONTEXT (6 Tabel)                                   │
│    - Tanpa kolom tenant_id dan tanpa kolom branch_id.                   │
│    - Dikelola langsung oleh platform SaaS SalamPOS.                    │
│    - Tabel: subscription_plans, plan_entitlements, modules,            │
│             plan_modules, users, currencies.                           │
└────────────────────────────────────────────────────────────────────────┘
                                    │
                                    ▼
┌────────────────────────────────────────────────────────────────────────┐
│ 2. TENANT-LEVEL CONTEXT (115 Tabel)                                    │
│    - Wajib kolom: tenant_id BIGINT UNSIGNED NOT NULL.                  │
│    - Kolom branch_id bersifat NULLABLE atau TIDAK ADA.                 │
│    - Jika branch_id IS NULL: Menandakan entitas berlaku universal      │
│      di seluruh cabang milik tenant (misal: Produk, Pelanggan,         │
│      Supplier, Chart of Accounts, Gudang Pusat Konsolidasi, Aturan).   │
│    - Dilindungi Eloquent Global Scope: BelongsToTenant.                │
└────────────────────────────────────────────────────────────────────────┘
                                    │
                                    ▼
┌────────────────────────────────────────────────────────────────────────┐
│ 3. BRANCH-SCOPED CONTEXT (82 Tabel)                                    │
│    - Wajib kolom: tenant_id NOT NULL DAN branch_id NOT NULL.           │
│    - Mengikat transaksi dan saldo operasional toko fisik tertentu.     │
│    - Tabel: pos_terminals, sales, sale_items, cashier_shifts,          │
│             inventory_balances, goods_receipts, receivables, payables. │
│    - Dilindungi Foreign Key Komposit:                                  │
│      FOREIGN KEY (tenant_id, branch_id) REFERENCES branches(tenant_id, id)
└────────────────────────────────────────────────────────────────────────┘
```

---

## 2. ATURAN BAKU FOREIGN KEY & PENGHAPUSAN DRAFT TERKONTROL

1. **Composite Foreign Key (Anti-Tenant Leakage):**  
   Seluruh relasi anak-ke-induk yang berada dalam tenant yang sama wajib memvalidasi kepemilikan tenant:
   ```sql
   -- Induk:
   UNIQUE KEY uq_table_tenant (tenant_id, id)
   -- Anak:
   CONSTRAINT fk_child_parent FOREIGN KEY (tenant_id, parent_id) 
       REFERENCES parent_table(tenant_id, id) ON DELETE RESTRICT
   ```
2. **Penolakan Conditional Cascade (Draft Deletion Pattern):**  
   Database MySQL tidak mendukung conditional cascade (`ON DELETE CASCADE WHERE status = 'draft'`). Oleh karena itu:
   - Seluruh Foreign Key header-ke-detail (`sales -> sale_items`, `purchase_orders -> purchase_order_items`) menggunakan **`ON DELETE RESTRICT`**.
   - Penghapusan dokumen konsep (*draft*) wajib dilakukan melalui **Service Layer Laravel** dalam transaksi atomik:
     ```php
     DB::transaction(function () use ($saleId, $tenantId) {
         $sale = Sale::where('tenant_id', $tenantId)->where('id', $saleId)->lockForUpdate()->firstOrFail();
         if ($sale->status !== 'draft') {
             throw new CannotDeletePostedDocumentException("Dokumen yang sudah posted dilarang dihapus.");
         }
         // Hapus anak terlebih dahulu, lalu header
         $sale->items()->delete();
         $sale->taxes()->delete();
         $sale->discounts()->delete();
         $sale->delete();
     });
     ```
3. **Restriksi Mutlak Data Bersejarah (`ON DELETE RESTRICT`):**  
   Data master (`products`, `customers`, `suppliers`, `branches`, `warehouses`, `chart_of_accounts`) yang pernah direferensikan dalam transaksi finansial atau persediaan dilarang dihapus secara fisik (`RESTRICT`). Nonaktifkan menggunakan status `is_active = FALSE` atau `status = 'inactive'`.

---

## 3. STANDARISASI PRESISI TIPE DATA

| Klasifikasi Data | Tipe Data MySQL | Contoh Kolom | Aturan Presisi & Format |
|---|---|---|---|
| **Primary & Foreign Keys** | `BIGINT UNSIGNED` | `id`, `tenant_id`, `branch_id`, `product_variant_id` | Standar PK dan FK seluruh 203 tabel |
| **UUID v7 (Offline Sync)** | `CHAR(36)` | `offline_sale_uuid`, `idempotency_key` | Unik global dan urut berbasis waktu |
| **Kuantitas Fisik Barang** | `DECIMAL(20,6)` | `quantity`, `on_hand_qty`, `reserved_qty` | 6 desimal mutlak (Kg, Liter, Meter, Pcs) |
| **Nilai Uang & Harga** | `DECIMAL(20,4)` | `unit_price`, `subtotal`, `grand_total`, `amount` | 4 desimal komputasi; dibulatkan 2 desimal di UI |
| **Tarif Pajak & Diskon** | `DECIMAL(8,4)` | `tax_rate`, `discount_percent` | Contoh: 11.0000% (PPN), 5.5000% |
| **Atribut Boolean** | `BOOLEAN` (`TINYINT(1)`) | `is_active`, `is_taxable`, `is_read`, `is_exempt` | NOT NULL DEFAULT TRUE/FALSE |
| **String Polimorfik Stabil** | `VARCHAR(50)` | `source_type`, `allocatable_type`, `reference_type`| String bisnis stabil (`'sale'`, `'purchase_order'`) |
| **Struktur Dinamis** | `JSON` | `payload`, `properties`, `metadata` | Payload terstruktur fleksibel |

---

## 4. STANDARISASI ATRIBUT JEJAK AUDIT & ZONA WAKTU

### A. Kolom Jejak Pengguna
- `created_by` BIGINT UNSIGNED NOT NULL FK (`users.id`) — Pengguna pembuat dokumen awal.
- `posted_by` BIGINT UNSIGNED NULL FK (`users.id`) — Otorisator yang membukukan transaksi.
- `posted_at` TIMESTAMP NULL — Waktu resmi dokumen dibukukan.
- `voided_by` BIGINT UNSIGNED NULL FK (`users.id`) — Staf yang membatalkan (jika void).
- `voided_at` TIMESTAMP NULL — Waktu resmi dokumen dibatalkan.
- `void_reason` TEXT NULL — Alasan pembatalan resmi untuk audit forensik.

### B. Standarisasi Zona Waktu (UTC Storage, Local Branch Display)
- **Database Storage:** Kolom `created_at`, `updated_at`, `posted_at`, `occurred_at`, `published_at` disimpan dalam **UTC**.
- **Display & Financial Date:** Konversi waktu ke zona lokal cabang (`branches.timezone`, misal `'Asia/Jakarta'`, `'Asia/Makassar'`, `'Asia/Jayapura'`) dilakukan saat data disajikan ke kasir dan saat menentukan tanggal transaksi buku besar (`sales.sale_date`, `journal_entries.entry_date`).
