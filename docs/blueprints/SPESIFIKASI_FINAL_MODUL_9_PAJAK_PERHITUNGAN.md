# SALAMPOS 2.0 — SPESIFIKASI FINAL MODUL 9
## PAJAK, DISKON, DAN PERHITUNGAN TRANSAKSI (CALCULATION ENGINE)

**Status:** DIKUNCI — BASELINE DESAIN RESMI  
**Versi:** 1.0  
**Tanggal:** 23 November 2026  
**Arsitektur:** Modular Monolith, Multi-Tenant  
**Teknologi:** Laravel (PHP 8.3+), MySQL 8.0+  
**Pola Perhitungan:** Transaction Calculation Pipeline Pattern

---

# BAGIAN I — TUJUAN DAN RUANG LINGKUP

## 1. Tujuan Modul
Modul 9 merupakan pusat mesin perhitungan matematis (*Centralized Calculation Engine*) untuk seluruh transaksi penjualan dan pembelian SalamPOS 2.0.

Modul ini bertanggung jawab menghitung:
* Pajak penjualan (PPN, PBJT / Pajak Resto, Pajak Hiburan, Pajak Khusus Daerah).
* Pajak pembelian (PPN Masukan).
* Pajak berbasis produk/varian (kena pajak vs bebas pajak / 0%).
* Pajak berbasis cabang dan wilayah administratif (Multi-Region / Kawasan Bebas FTZ).
* Metode pajak inklusif (*Tax Inclusive*) dan eksklusif (*Tax Exclusive*).
* Diskon per baris produk dan diskon transaksi global.
* Pemrosesan promosi dan voucher dari Modul 8.
* Biaya tambahan (*Service Charge*, Biaya Kemasan, Biaya Admin, Ongkir).
* Dasar Pengenaan Pajak (DPP).
* Nilai nominal pajak.
* Aturan pembulatan transaksi (*Rounding Rule*).
* Total akhir transaksi (*Grand Total*).

> **Prinsip Utama:** Seluruh saluran penjualan (POS Kasir, Toko Online, Marketplace, WhatsApp) **wajib menggunakan mesin perhitungan yang sama (Modul 9)** agar tidak ada selisih perhitungan atau perbedaan harga antar-kanal.

## 2. Prinsip Integritas Perhitungan
1. **Multi-Pajak:** Satu tenant dapat mengaktifkan lebih dari satu jenis pajak secara bersamaan.
2. **Pajak Tingkat Varian:** Perlakuan pajak dipetakan spesifik per varian produk.
3. **Pajak Wilayah / Cabang:** Mendukung perbedaan tarif pajak antarkota/cabang.
4. **Metode Ganda:** Mendukung metode *Tax Inclusive* (harga rak = harga bayar) dan *Tax Exclusive* (pajak ditambahkan di akhir).
5. **Plafon Diskon Kasir:** Kasir memiliki batas kewenangan diskon manual (persen/nominal).
6. **Otorisasi Supervisor:** Diskon di atas batas kewenangan kasir wajib meminta approval PIN supervisor.
7. **Objek Pajak Biaya Tambahan:** Biaya tambahan dapat ditentukan apakah termasuk objek pajak atau non-pajak.
8. **Pipeline Baku:** Urutan perhitungan menggunakan *Laravel Pipeline Pattern* terstandarisasi.
9. **Pembulatan Fleksibel:** Aturan pembulatan dikonfigurasi per tenant atau per cabang.
10. **Snapshot Permanen:** Seluruh hasil perhitungan (DPP, tarif %, pajak, diskon, pembulatan) wajib disimpan sebagai snapshot pada dokumen transaksi Modul 3.

---

# BAGIAN II — BATAS TANGGUNG JAWAB MODUL (BOUNDED CONTEXT)

| Modul | Batas Tanggung Jawab & Kepemilikan |
|---|---|
| **Modul 2 — Produk** | Master produk, varian, SKU, harga dasar, dan daftar harga (*Price Lists*) |
| **Modul 8 — Omnichannel** | Master promosi, kupon voucher, dan batasan saluran promosi |
| **Modul 9 — Calculation Engine** | **Mesin perhitungan matematis:** Pajak, Diskon, Biaya Tambahan, DPP, dan Pembulatan |
| **Modul 3 — POS dan Sales** | Menyimpan hasil perhitungan sebagai dokumen faktur transaksi penjualan resmi |
| **Modul 6 — Finance** | Pengakuan pendapatan bersih, kewajiban utang pajak (PPN/PBJT), dan jurnal selisih pembulatan |

> **Aturan Mutlak:** Modul 9 **tidak membuat ulang** master harga, tidak membuat voucher promo, tidak membuat dokumen penjualan, dan tidak memposting pembayaran. Modul 9 murni berupa mesin komputasi (*Pure Domain Calculation Service*).

---

# BAGIAN III — STRUKTUR DATABASE (11 TABEL)

## 1. `tax_categories` (Kategori Pajak)
Mengelompokkan jenis pajak:
* `id` BIGINT UNSIGNED AUTO_INCREMENT PK
* `tenant_id` BIGINT UNSIGNED NULL FK (NULL = Kategori Bawaan Sistem)
* `code` VARCHAR(50) (Contoh: "PPN", "PBJT_RESTO", "BEBAS_PAJAK")
* `name` VARCHAR(100) (Contoh: "Pajak Pertambahan Nilai", "Pajak Restoran Daerah")
* `description` TEXT NULL
* `tax_scope` ENUM('sales', 'purchase', 'both') DEFAULT 'both'
* `is_active` BOOLEAN DEFAULT TRUE
* `created_at`, `updated_at` DATETIME

## 2. `tax_rates` (Master Tarif & Masa Berlaku)
* `id` BIGINT UNSIGNED AUTO_INCREMENT PK
* `tenant_id` BIGINT UNSIGNED FK
* `tax_category_id` BIGINT UNSIGNED FK
* `code` VARCHAR(50)
* `name` VARCHAR(100) (Contoh: "PPN Standar 11%", "PBJT Resto 10%")
* `rate` DECIMAL(8,4) (Contoh: 11.0000%)
* `calculation_method` ENUM('percentage', 'fixed_amount', 'effective_rate', 'custom_formula') DEFAULT 'percentage'
* `calculation_order` INT DEFAULT 1 (Urutan perhitungan jika multi-tax)
* `effective_from` DATE
* `effective_until` DATE NULL
* `is_compound` BOOLEAN DEFAULT FALSE (True jika dihitung di atas pajak sebelumnya)
* `is_active` BOOLEAN DEFAULT TRUE
* `created_at`, `updated_at` DATETIME

## 3. `tax_rules` (Aturan Penerapan Pajak Cabang/Wilayah)
* `id` BIGINT UNSIGNED AUTO_INCREMENT PK
* `tenant_id` BIGINT UNSIGNED FK
* `tax_rate_id` BIGINT UNSIGNED FK
* `name` VARCHAR(150)
* `tax_scope` ENUM('sales', 'purchase', 'both')
* `branch_id` BIGINT UNSIGNED NULL FK (NULL = Berlaku semua cabang tenant)
* `region_code` VARCHAR(50) NULL (Kode wilayah/kota jika PBJT spesifik daerah)
* `calculation_priority` INT DEFAULT 1
* `inclusive_mode` ENUM('inclusive', 'exclusive') DEFAULT 'exclusive'
* `tax_base_type` ENUM('item_amount', 'discounted_amount', 'additional_charge', 'previous_tax_inclusive_amount', 'custom') DEFAULT 'discounted_amount'
* `effective_from` DATE, `effective_until` DATE NULL, `is_active` BOOLEAN DEFAULT TRUE

## 4. `product_taxes` (Pemetaan Pajak ke Varian Produk)
* `id` BIGINT UNSIGNED AUTO_INCREMENT PK
* `tenant_id` BIGINT UNSIGNED FK
* `product_variant_id` BIGINT UNSIGNED FK
* `tax_rule_id` BIGINT UNSIGNED FK
* `is_exempt` BOOLEAN DEFAULT FALSE (Penanda fasilitas bebas pajak)
* `effective_from` DATE, `effective_until` DATE NULL
* *Index:* `INDEX (tenant_id, product_variant_id)`

## 5. `tax_settings` (Konfigurasi Pajak Tenant)
* `id` BIGINT UNSIGNED AUTO_INCREMENT PK
* `tenant_id` BIGINT UNSIGNED UNIQUE FK
* `default_tax_inclusive` BOOLEAN DEFAULT FALSE (Default inclusive atau exclusive)
* `default_tax_calculation_method` VARCHAR(50) DEFAULT 'percentage'
* `default_tax_rounding_precision` INT DEFAULT 2
* `tax_registration_status` ENUM('non_pkp', 'pkp') DEFAULT 'non_pkp'
* `default_tax_region` VARCHAR(50) NULL
* `is_active` BOOLEAN DEFAULT TRUE

## 6. `discount_rules` (Kebijakan Diskon Manual Kasir)
* `id` BIGINT UNSIGNED AUTO_INCREMENT PK
* `tenant_id` BIGINT UNSIGNED FK
* `branch_id` BIGINT UNSIGNED NULL FK
* `name` VARCHAR(150) (Contoh: "Batas Diskon Kasir Reguler")
* `discount_type` ENUM('percentage', 'fixed_amount', 'both')
* `max_discount_percent` DECIMAL(8,4) DEFAULT 5.0000 (Maks 5%)
* `max_discount_amount` DECIMAL(20,4) DEFAULT 50000.0000 (Maks Rp50.000)
* `minimum_transaction_amount` DECIMAL(20,4) DEFAULT 0
* `maximum_transaction_amount` DECIMAL(20,4) NULL
* `applies_to` ENUM('item', 'transaction', 'both') DEFAULT 'both'
* `is_active` BOOLEAN DEFAULT TRUE

## 7. `discount_approval_rules` (Ambang Batas Otorisasi Supervisor)
* `id` BIGINT UNSIGNED AUTO_INCREMENT PK
* `tenant_id` BIGINT UNSIGNED FK
* `branch_id` BIGINT UNSIGNED NULL FK
* `discount_type` ENUM('percentage', 'fixed_amount')
* `minimum_discount_percent` DECIMAL(8,4) (Diskon di atas persentase ini butuh PIN)
* `minimum_discount_amount` DECIMAL(20,4) (Diskon di atas nominal ini butuh PIN)
* `approver_role_id` BIGINT UNSIGNED FK (`roles.id` - Role yang berhak approve)
* `approval_level` INT DEFAULT 1
* `is_active` BOOLEAN DEFAULT TRUE

## 8. `additional_charge_types` (Master Biaya Tambahan)
* `id` BIGINT UNSIGNED AUTO_INCREMENT PK
* `tenant_id` BIGINT UNSIGNED FK
* `code` VARCHAR(50) (Contoh: "SERVICE_CHARGE", "PACKING_FEE", "DELIVERY_FEE")
* `name` VARCHAR(100) (Contoh: "Biaya Layanan Resto", "Biaya Kemasan Takeaway")
* `calculation_type` ENUM('fixed', 'percentage', 'manual')
* `default_amount` DECIMAL(20,4) DEFAULT 0
* `default_percentage` DECIMAL(8,4) DEFAULT 0
* `is_taxable` BOOLEAN DEFAULT FALSE (True jika biaya ini dikenakan pajak)
* `default_tax_rule_id` BIGINT UNSIGNED NULL FK
* `is_active` BOOLEAN DEFAULT TRUE

## 9. `calculation_settings` (Pengaturan Mesin Perhitungan)
* `id` BIGINT UNSIGNED AUTO_INCREMENT PK
* `tenant_id` BIGINT UNSIGNED FK
* `branch_id` BIGINT UNSIGNED NULL FK
* `calculation_precision` INT DEFAULT 4 (Presisi desimal internal)
* `default_discount_order` ENUM('item_then_transaction', 'transaction_then_item') DEFAULT 'item_then_transaction'
* `tax_calculation_mode` ENUM('line_by_line', 'subtotal_aggregate') DEFAULT 'line_by_line'
* `rounding_scope` ENUM('transaction_total', 'payment_total') DEFAULT 'transaction_total'

## 10. `calculation_rounding_rules` (Aturan Pembulatan Transaksi)
* `id` BIGINT UNSIGNED AUTO_INCREMENT PK
* `tenant_id` BIGINT UNSIGNED FK
* `branch_id` BIGINT UNSIGNED NULL FK
* `rounding_mode` ENUM('none', 'floor', 'ceiling', 'nearest') DEFAULT 'nearest'
* `rounding_increment` INT DEFAULT 100 (1, 10, 100, 500, 1000)
* `rounding_scope` ENUM('transaction_total', 'payment_total') DEFAULT 'transaction_total'
* `is_active` BOOLEAN DEFAULT TRUE

## 11. `tax_exemptions` (Fasilitas & Pengecualian Pajak Khusus)
* `id` BIGINT UNSIGNED AUTO_INCREMENT PK
* `tenant_id` BIGINT UNSIGNED FK
* `customer_id` BIGINT UNSIGNED NULL FK
* `product_variant_id` BIGINT UNSIGNED NULL FK
* `tax_rule_id` BIGINT UNSIGNED FK
* `exemption_type` VARCHAR(100) (Contoh: "SKB_PPN", "DIPLOMATIK", "EKSPOR")
* `reference_number` VARCHAR(100) (Nomor surat keterangan bebas pajak)
* `document_path` VARCHAR(255) NULL
* `valid_from` DATE, `valid_until` DATE, `status` ENUM('active', 'expired', 'revoked')

---

# BAGIAN IV — TRANSACTION CALCULATION PIPELINE

Mesin perhitungan Modul 9 diimplementasikan menggunakan Laravel Pipeline Service yang dijalankan secara konsisten untuk seluruh saluran:

```text
[Payload Keranjang / Order]
             │
             ▼
1. ApplyItemDiscounts        (Diskon manual per item kasir)
             │
             ▼
2. ApplyPromotionRules       (Promo bundling, kupon diskon Modul 8)
             │
             ▼
3. CalculateSubtotal         (Agregasi total baris belanja bersih)
             │
             ▼
4. ApplyTransactionDiscounts (Diskon faktur global / persetujuan supervisor)
             │
             ▼
5. ApplyAdditionalCharges    (Service charge, biaya kemasan, ongkir)
             │
             ▼
6. CalculateTaxes            (Hitung DPP & Pajak Inklusif/Eksklusif per item)
             │
             ▼
7. ApplyRoundingRule         (Pembulatan akhir ke Rp100 / Rp500 terdekat)
             │
             ▼
8. BuildCalculationResult    (DTO Hasil Akhir Siap Diposting ke Modul 3)
```

### Rumus Baku Perpajakan:

#### A. Pajak Inklusif (*Tax Inclusive*):
Jika harga jual varian adalah $P$ dan tarif pajak $r$ (misal 11% = 0.11):
$$\text{Dasar Pengenaan Pajak (DPP)} = \frac{P}{1 + r}$$
$$\text{Nilai Pajak (Tax Amount)} = P - \text{DPP}$$

#### B. Pajak Eksklusif (*Tax Exclusive*):
Jika harga dasar varian adalah $P_{\text{base}}$:
$$\text{Dasar Pengenaan Pajak (DPP)} = P_{\text{base}}$$
$$\text{Nilai Pajak (Tax Amount)} = P_{\text{base}} \times r$$
$$\text{Total Baris} = P_{\text{base}} + \text{Nilai Pajak}$$

---

# BAGIAN V — SNAPSHOT TRANSAKSI DI MODUL 3 & KEUANGAN MODUL 6

Seluruh output dari Modul 9 disimpan secara permanen di Modul 3:
1. **Header `sales`:** Menyimpan `subtotal`, `item_discount_total`, `promotion_discount_total`, `transaction_discount_total`, `additional_charge_total`, `taxable_amount` (Total DPP), `tax_total`, `rounding_total`, dan `grand_total`.
2. **Detail `sale_items`:** Menyimpan `unit_price`, `discount_amount`, `taxable_amount`, `tax_amount`, dan `line_total`.
3. **Pajak Item `sale_item_taxes`:** Menyimpan snapshot nama pajak, tarif %, metode, dan nilai pajak.
4. **Diskon Item `sale_discounts`:** Menyimpan snapshot sumber diskon (manual/promo/kupon).
5. **Jurnal Pembulatan di Modul 6:**
   * Jika `rounding_total < 0` (pembulatan ke bawah) -> Dicatat sebagai **Beban Pembulatan (*Rounding Expense*)**.
   * Jika `rounding_total > 0` (pembulatan ke atas) -> Dicatat sebagai **Pendapatan Pembulatan (*Rounding Income*)**.

---

# BAGIAN VI — 10 KEPUTUSAN ATURAN BISNIS RESMI TERKUNCI

| No. | Topik Kebijakan | Keputusan Resmi Baseline (Locked) |
|---|---|---|
| 1 | **Multi-Pajak Transaksi** | **Didukung Penuh.** Satu transaksi dapat memuat lebih dari satu jenis pajak (misal PBJT Resto + Service Charge). |
| 2 | **Pajak Berbasis Varian** | **Didukung Penuh.** Pajak dipetakan pada tingkat varian produk via `product_taxes`. |
| 3 | **Pajak Cabang & Wilayah** | **Didukung Penuh.** Mendukung multi-region untuk PBJT daerah atau kawasan bebas (FTZ). |
| 4 | **Model Inklusif & Eksklusif** | **Keduanya Didukung.** Dapat dikonfigurasi per tenant atau per cabang. |
| 5 | **Diskon Manual Kasir** | **Didukung dengan Plafon.** Kasir dapat memberi diskon manual hingga batas limit tertentu. |
| 6 | **Otorisasi Supervisor Diskon** | **Wajib via PIN.** Diskon melebihi plafon kasir memicu approval request supervisor di Modul 3. |
| 7 | **Biaya Tambahan Kena Pajak** | **Configurable.** Service charge dapat dijadikan objek pajak; ongkos kirim non-pajak. |
| 8 | **Urutan Perhitungan** | **Pipeline Pattern Terpusat.** Seluruh kanal menggunakan alur perhitungan yang identik. |
| 9 | **Aturan Pembulatan** | **Konfigurasi Fleksibel.** Mendukung Floor, Ceiling, Nearest ke Rp10, Rp100, atau Rp500. |
| 10 | **Snapshot Hasil Perhitungan** | **Wajib & Permanen.** Perubahan aturan/tarif pajak negara tidak akan merusak data historis. |

---

# BAGIAN VII — KESIMPULAN

**STATUS DOKUMEN: BASELINE DESAIN MODUL 9 RESMI DIKUNCI.**

Modul 9 bertindak sebagai mesin komputasi matematis tunggal SalamPOS 2.0 yang menjamin keadilan perhitungan, kepatuhan audit perpajakan, dan konsistensi harga di seluruh kanal penjualan.
