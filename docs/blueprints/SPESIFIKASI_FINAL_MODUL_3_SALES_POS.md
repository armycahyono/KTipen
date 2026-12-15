# SALAMPOS 2.0 — SPESIFIKASI FINAL MODUL 3
## POS, Penjualan, Pembayaran, dan Kasir

**Status:** DIKUNCI — BASELINE DESAIN RESMI  
**Versi:** 1.0  
**Tanggal:** 23 November 2026  
**Arsitektur:** Modular Monolith (Laravel 11+ / PHP 8.3+)  
**Database:** MySQL 8.0+  
**Ruang Lingkup:** POS Kasir, Omnichannel Sales, Payment Engine, Cashier Shift, Retur & Refund, Offline Sync

---

# 1. TUJUAN & PRINSIP ARSITEKTUR

Modul 3 mengelola seluruh proses transaksi penjualan SalamPOS 2.0, mulai dari transaksi langsung di kasir toko hingga penjualan melalui toko online, marketplace, WhatsApp, dan kanal pesanan lainnya.

Sistem dirancang sebagai **Unified Sales & Payment Engine** yang mendukung:
1. Penjualan langsung melalui POS (*in-store*).
2. Penjualan melalui toko online bawaan (*SalamPOS Store*).
3. Penjualan omnichannel terintegrasi (*Marketplace & Social Commerce*).
4. Penjualan manual / pesanan via WhatsApp & Telepon.
5. Pembayaran tunai dan non-tunai (Transfer, QRIS, EDC, E-Wallet).
6. Pembayaran campuran (*Split Tender*).
7. Pembayaran sebagian (*partial*) dan pelunasan piutang (*accounts receivable*).
8. Retur barang, pembatalan (*void*), dan pengembalian dana (*refund*).
9. Manajemen shift kerja kasir dan laci kas fisik (*cash registers*).
10. POS *offline-first* dengan sinkronisasi terjamin (*idempotent*).
11. Otorisasi supervisor berbasis PIN/Permission untuk tindakan berisiko.

### 1.1. Pemisahan Bounded Context

Modul 3 tidak menumpuk seluruh logika bisnis di satu tempat. Setiap domain memiliki batasan tanggung jawab yang ketat:

| Domain | Tanggung Jawab Utama |
|---|---|
| **Produk** | Master data produk, varian, SKU, barcode, multi-satuan, price list |
| **Penjualan (Sales)** | Dokumen faktur penjualan, snapshot harga, pajak, dan diskon item |
| **Pembayaran (Payment)** | Buku kas penerimaan, pengeluaran, uang kembalian, dan alokasi dokumen |
| **Kasir (Cashier)** | Sesi kerja shift, saldo laci kas riil, dan mutasi uang kasir |
| **Inventori** | Saldo fisik, reservasi stok, buku besar mutasi, inspeksi retur |
| **Omnichannel** | Pemrosesan pesanan online (*sales orders*) dan status pemenuhan logistik |
| **Keuangan & Akuntansi** | Rekening kas/bank, rekonsiliasi, dan jurnal *Double-Entry* via Outbox |

> **Prinsip Utama:** Penjualan bisnis, pergerakan uang, pergerakan stok, dan jurnal akuntansi adalah entitas terpisah yang saling terhubung melalui referensi dokumen sumber.

---

# 2. SISTEM PENJUALAN OMNICHANNEL

## 2.1. Satu Struktur Data untuk Seluruh Kanal
Semua transaksi penjualan menggunakan tabel inti yang sama (`sales` dan `sale_items`), terlepas dari kanal asalnya:
- `POS`: Kasir toko fisik.
- `SalamPOS Store`: Web e-commerce bawaan tenant.
- `Marketplace`: Integrasi Shopee, Tokopedia, TikTok Shop, dll.
- `WhatsApp / Manual`: Order via chat atau pemesanan telepon.

Pembeda kanal disimpan melalui `sales_channel_id` dan `source_type`.

## 2.2. Alur Pesanan Online ke Dokumen Penjualan
Pesanan online tidak langsung menjadi penjualan saat pelanggan mengklik tombol beli.

> **Keputusan Final:** Dokumen `sales` resmi baru dibuat ketika pesanan dikonfirmasi oleh pihak toko.

```text
[Pelanggan Checkout]
         │
         ▼
[sales_orders] (Status: Menunggu Konfirmasi Toko)
         │
         ├───────────────────────────────┐
         ▼ (Toko Setuju)                 ▼ (Toko Menolak)
  [sales] Terbit                  Pesanan Dibatalkan
(Stok Direservasi/Dipotong)       (Tidak Ada Penjualan)
```

## 2.3. Pemisahan Tripartit Status (State Machine)
Status transaksi, pembayaran, dan logistik pemenuhan berdiri sendiri tanpa saling tumpang tindih:

1. **Status Penjualan (`sales.status`):**
   * `draft`: Pesanan sedang diedit di keranjang kasir.
   * `posted`: Penjualan sah dan final (tidak dapat dihapus fisik).
   * `voided`: Penjualan dibatalkan dengan alasan audit.
2. **Status Pembayaran (`payments.status`):**
   * `pending`, `success`, `failed`, `cancelled`, `refunded`.
3. **Kondisi Pembayaran Turunan (*Computed State*):**
   * Ditentukan dari perbandingan `grand_total` dan `paid_total`:
     * `unpaid` (`paid_total = 0`)
     * `partial` (`0 < paid_total < grand_total`)
     * `paid` (`paid_total = grand_total`)
     * `overpaid` (`paid_total > grand_total`)
4. **Status Pemenuhan Logistik (*Fulfillment*):**
   * Dikelola modul omnichannel: `menunggu_diproses`, `sedang_disiapkan`, `siap_diambil`, `dalam_pengiriman`, `selesai`.

---

# 3. SPESIFIKASI DATABASE PENJUALAN

## 3.1. Tabel `sales` (Header Penjualan)

| Kolom | Tipe | Keterangan |
|---|---|---|
| `id` | BIGINT UNSIGNED AUTO_INCREMENT | Primary key internal |
| `tenant_id` | BIGINT UNSIGNED | Pemilik data |
| `branch_id` | BIGINT UNSIGNED | Cabang transaksi |
| `warehouse_id` | BIGINT UNSIGNED NULL | Gudang sumber pengeluaran barang |
| `sales_channel_id` | BIGINT UNSIGNED | ID kanal penjualan |
| `sales_order_id` | BIGINT UNSIGNED NULL | Referensi pesanan asal |
| `customer_id` | BIGINT UNSIGNED NULL | ID pelanggan (NULL = Pelanggan Umum) |
| `cashier_user_id` | BIGINT UNSIGNED | User/kasir yang menangani transaksi |
| `terminal_id` | BIGINT UNSIGNED NULL | Terminal POS penginput |
| `invoice_number` | VARCHAR(100) | Nomor faktur resmi (unik per tenant) |
| `source_type` | VARCHAR(50) | `pos`, `online_store`, `marketplace`, `whatsapp`, `manual` |
| `status` | ENUM('draft', 'posted', 'voided') | Status keabsahan dokumen |
| `subtotal` | DECIMAL(20,4) | Nilai sebelum diskon & pajak |
| `discount_total` | DECIMAL(20,4) DEFAULT 0 | Total diskon transaksi |
| `tax_total` | DECIMAL(20,4) DEFAULT 0 | Total pajak transaksi |
| `shipping_cost` | DECIMAL(20,4) DEFAULT 0 | Biaya ongkir |
| `grand_total` | DECIMAL(20,4) | Total tagihan bersih |
| `paid_total` | DECIMAL(20,4) DEFAULT 0 | Total pembayaran yang telah dialokasikan |
| `due_total` | DECIMAL(20,4) DEFAULT 0 | Sisa piutang (`grand_total - paid_total`) |
| `change_total` | DECIMAL(20,4) DEFAULT 0 | Total kembalian kasir |
| `notes` | TEXT NULL | Catatan transaksi |
| `posted_at` | DATETIME NULL | Waktu transaksi disahkan |
| `voided_at` | DATETIME NULL | Waktu pembatalan |
| `voided_by` | BIGINT UNSIGNED NULL | User supervisor pembatal |
| `client_transaction_uuid` | CHAR(36) NULL | UUID v7 dari klien kasir offline |
| `offline_created_at` | DATETIME NULL | Waktu dibuat saat offline |
| `synced_at` | DATETIME NULL | Waktu data tersinkronisasi ke server |

*Index Wajib:*
* `UNIQUE (tenant_id, client_transaction_uuid)`
* `INDEX (tenant_id, branch_id, posted_at)`
* `INDEX (tenant_id, invoice_number)`

## 3.2. Tabel `sale_items` (Rincian Item & Snapshot Historis)

| Kolom | Tipe | Keterangan |
|---|---|---|
| `id` | BIGINT UNSIGNED AUTO_INCREMENT | Primary key |
| `tenant_id` | BIGINT UNSIGNED | Pemilik data |
| `sale_id` | BIGINT UNSIGNED | FK ke header `sales` |
| `product_variant_id` | BIGINT UNSIGNED | FK ke varian produk |
| `product_name_snapshot` | VARCHAR(200) | Nama produk saat transaksi terjadi |
| `sku_snapshot` | VARCHAR(100) | SKU varian saat transaksi |
| `barcode_snapshot` | VARCHAR(100) NULL | Barcode yang discan kasir |
| `unit_id` | BIGINT UNSIGNED | Satuan penjualan yang dipilih |
| `unit_name_snapshot` | VARCHAR(50) | Nama satuan (Dus, Box, Pcs) |
| `conversion_factor_snapshot` | DECIMAL(20,6) | Faktor konversi ke satuan dasar saat itu |
| `quantity` | DECIMAL(20,6) | Jumlah yang dibeli |
| `base_quantity` | DECIMAL(20,6) | Jumlah dalam satuan dasar terkecil |
| `unit_price` | DECIMAL(20,4) | Harga satuan per unit |
| `discount_amount` | DECIMAL(20,4) DEFAULT 0 | Diskon item |
| `tax_amount` | DECIMAL(20,4) DEFAULT 0 | Pajak item |
| `line_total` | DECIMAL(20,4) | Total baris = `(quantity * unit_price) - disc + tax` |
| `cost_snapshot` | DECIMAL(20,4) | HPP Moving Average saat penjualan |
| `price_list_id` | BIGINT UNSIGNED NULL | Daftar harga yang diterapkan |

## 3.3. Tabel Pendukung Penjualan
* `sale_item_components`: Menyimpan snapshot bahan baku/komponen untuk produk bundle/resep.
* `sale_item_taxes`: Detail pajak per item (*Multiple Taxes ready*).
* `sale_discounts`: Detail diskon transaksi dan voucher promo yang diterapkan.
* `sale_number_sequences`: Pengaturan counter penomoran faktur per cabang/tenant.

---

# 4. SISTEM PEMBAYARAN & UANG KEMBALIAN

## 4.1. Formula Presisi Nilai Pembayaran Kasir
SalamPOS membedakan secara tegas tiga nilai moneter:
1. **`tender_amount`:** Uang fisik/elektronik yang diserahkan pelanggan.
2. **`change_amount`:** Uang kembalian yang diserahkan kasir kepada pelanggan.
3. **`net_amount`:** Uang bersih yang diterima oleh toko dan dialokasikan melunasi tagihan.

$$\text{net\_amount} = \text{tender\_amount} - \text{change\_amount}$$

> **Aturan Akuntansi:** Uang kembalian **bukan** alokasi negatif atau pengurang penjualan, melainkan hak pelanggan yang dikembalikan dari uang yang diserahkan. Laci kas hanya bertambah sebesar `net_amount`.

## 4.2. Struktur Tabel `payments` & `payment_allocations`

### `payments`
* `id` BIGINT UNSIGNED AUTO_INCREMENT PK
* `tenant_id`, `branch_id` BIGINT UNSIGNED
* `payment_number` VARCHAR(100) UNIQUE
* `direction` ENUM('incoming', 'outgoing') (Incoming = Penjualan/Piutang; Outgoing = Refund/Beban)
* `payment_method_id` BIGINT UNSIGNED FK
* `cash_account_id` BIGINT UNSIGNED FK (`cash_accounts.id` - Rekening Kas/Bank tujuan)
* `tender_amount` DECIMAL(20,4)
* `change_amount` DECIMAL(20,4) DEFAULT 0
* `net_amount` DECIMAL(20,4)
* `payment_date` DATETIME
* `reference_number` VARCHAR(100) NULL
* `status` ENUM('pending', 'success', 'failed', 'cancelled', 'refunded') DEFAULT 'success'
* `received_by` BIGINT UNSIGNED FK (`users.id`)
* `terminal_id` BIGINT UNSIGNED NULL FK
* `external_transaction_id` VARCHAR(150) NULL (ID dari Midtrans, Xendit, dll.)

### `payment_allocations` (Polymorphic Settlement)
* `id` BIGINT UNSIGNED AUTO_INCREMENT PK
* `tenant_id` BIGINT UNSIGNED FK
* `payment_id` BIGINT UNSIGNED FK
* `allocatable_type` VARCHAR(100) (`Sale`, `SalesReturn`, `CustomerReceivable`)
* `allocatable_id` BIGINT UNSIGNED
* `amount` DECIMAL(20,4) (Nominal yang dialokasikan = `payments.net_amount`)

### Tabel Tambahan:
* `payment_gateway_transactions`: Menyimpan webhook payload, signature, dan raw status dari gateway.
* `payment_refunds`: Dokumen otorisasi refund; pengeluaran dana riilnya tercatat di `payments` dengan `direction = 'outgoing'`.

---

# 5. MANAJEMEN KASIR & SESI KERJA (SHIFT)

## 5.1. Pemisahan Entitas
* **`cash_registers`:** Laci uang fisik di meja kasir (*Hardware Register*).
* **`pos_terminals`:** Perangkat komputer/tablet/browser yang menjalankan aplikasi kasir.
* **`cashier_shifts`:** Sesi kerja operasional kasir (waktu buka, waktu tutup, user kasir).

## 5.2. Formula Rekonsiliasi Kas Laci (Shift Closure)

$$\text{Expected Cash} = \text{Opening Cash} + \sum \text{Net Cash Received} + \sum \text{Cash In} - \sum \text{Cash Out}$$

*Pembayaran non-tunai (QRIS, Kartu, Transfer) tidak dihitung dalam kas fisik laci, melainkan direkapitulasi secara terpisah pada `cashier_shift_payments` untuk rekonsiliasi bank.*

## 5.3. Tabel Pergerakan Kas Laci (`cash_movements`)
Mencatat uang masuk/keluar di luar transaksi penjualan:
* `id`, `tenant_id`, `branch_id`, `cashier_shift_id`, `cash_register_id`, `user_id`
* `movement_type` ENUM('cash_in', 'cash_out', 'petty_cash', 'drop_to_safe', 'adjustment')
* `tender_amount`, `change_amount`, `net_amount`
* `reason`, `source_type`, `source_id`, `created_at`

---

# 6. RETUR, PEMBATALAN & INSPEKSI BARANG

## 6.1. Aturan Retur
* Retur penjualan (`sales_returns`) **wajib** merujuk pada faktur penjualan asli (`sales.id`).
* Kuantitas retur kumulatif per item tidak boleh melebihi kuantitas pada faktur asli.
* Dana pengembalian (*refund*) dicatat sebagai pembayaran keluar (`payments.direction = 'outgoing'`).

## 6.2. Inspeksi Barang Retur (`sales_return_inspections`)
Barang retur tidak boleh otomatis masuk ke stok tersedia. Setiap item diperiksa kondisinya:
* **`sellable`:** Barang utuh/segel; modul inventori mengembalikan stok ke gudang aktif.
* **`quarantine`:** Membutuhkan pengecekan teknis lebih lanjut.
* **`damaged`:** Barang rusak/cacat; dipindahkan ke gudang barang rusak (*damaged warehouse*) dan tidak boleh dijual kembali.

## 6.3. Pembatalan Transaksi (*Void*)
* Transaksi yang sudah `posted` **tidak boleh dihapus secara fisik**.
* Pembatalan dilakukan via mekanisme `void` yang mencatat user pembatal, alasan audit, dan memicu event pembalik (*reversal*) stok dan keuangan.

---

# 7. OTORISASI SUPERVISOR (`approval_requests`)

Tindakan kasir yang berisiko tinggi wajib meminta otorisasi supervisor:
1. `manual_discount`: Pemberian diskon manual di atas limit kewenangan kasir.
2. `manual_price_override`: Perubahan harga jual di luar daftar harga resmi.
3. `item_void`: Menghapus baris item belanjaan setelah dicetak atau kondisi tertentu.
4. `transaction_cancel`: Membatalkan transaksi yang sudah disahkan (*posted*).
5. `return_approval`: Persetujuan pengembalian barang dan refund dana.

*Keamanan:* Otorisasi menggunakan PIN supervisor terenkripsi atau token approval. Dilarang keras menggunakan PIN bersama (*shared PIN*).

---

# 8. POS OFFLINE-FIRST & IDEMPOTENCY

## 8.1. Arsitektur Offline POS
Kasir PWA tetap dapat beroperasi normal tanpa internet menggunakan penyimpanan lokal browser (IndexedDB / Dexie.js).

Katalog lokal yang disinkronkan:
* Master produk, varian, satuan, konversi, barcode, dan harga.
* Aturan pajak, promosi aktif, dan data pelanggan esensial.
* Snapshot izin akses kasir dan identitas terminal.

## 8.2. Mekanisme Idempotency Anti-Duplikasi
Setiap transaksi kasir offline membawa `client_transaction_uuid` (UUID v7).

*Aturan Backend Server:*
1. Server menerima paket batch transaksi dari kasir yang baru online.
2. Server memeriksa apakah `(tenant_id, client_transaction_uuid)` sudah ada di database.
3. **Jika belum ada:** Proses transaksi dalam 1 database transaction atomik.
4. **Jika sudah ada dengan request hash identik:** Kembalikan respon sukses sebelumnya tanpa memproses ulang (mencegah pencatatan dobel akibat network retry).
5. **Jika UUID sama dengan payload berbeda:** Tolak dan tandai sebagai konflik audit.

## 8.3. Snapshot Harga Offline
* Harga yang digunakan saat offline adalah **harga snapshot saat transaksi terjadi**.
* Server **tidak boleh** diam-diam mengganti harga transaksi offline mengikuti perubahan harga master server terbaru. Perbedaan harga dicatat di audit log.

---

# 9. INTEGRASI ANTAR-MODUL VIA TRANSACTIONAL OUTBOX

Modul 3 berkomunikasi dengan domain lain menggunakan pola **Transactional Outbox**:

```text
[Transaksi Penjualan Selesai]
         │
         ├── Simpan ke `sales`, `sale_items`, `payments`
         └── Simpan event `sale.posted` ke tabel `outbox_events`
         (Dalam 1 Database Transaction Atomik)
                     │
                     ▼
             [Background Queue Worker]
                     │
     ┌───────────────┴───────────────┐
     ▼                               ▼
[Modul Inventori]            [Modul Keuangan & Akuntansi]
Potong Stok Fisik            Posting Jurnal Double-Entry
(stock_movements)            (Debit Kas / Kredit Penjualan)
```

> **Jaminan Keandalan:** Jika worker antrean gagal atau modul akuntansi mengalami gangguan, transaksi penjualan kasir **tetap aman tersimpan dan tidak akan pernah hilang atau dobel**.

---

# 10. DAFTAR 21 TABEL FINAL MODUL 3

| No. | Nama Tabel | Peran & Tanggung Jawab |
|---:|---|---|
| 1 | `sales` | Header dokumen transaksi penjualan |
| 2 | `sale_items` | Rincian item produk yang dijual beserta snapshot historis |
| 3 | `sale_item_components` | Snapshot bahan baku/komponen untuk produk bundle & resep |
| 4 | `sale_item_taxes` | Rincian detail pajak per item |
| 5 | `sale_discounts` | Rincian diskon dan voucher promosi transaksi |
| 6 | `sale_number_sequences` | Manajemen counter urutan nomor faktur struk per cabang |
| 7 | `payment_methods` | Master metode pembayaran yang diaktifkan tenant |
| 8 | `payments` | Catatan buku besar arus uang masuk dan keluar (*Tender, Change, Net*) |
| 9 | `payment_allocations` | Alokasi pelunasan pembayaran ke dokumen tagihan |
| 10 | `payment_gateway_transactions` | Catatan transaksi, signature, dan webhook dari payment gateway |
| 11 | `payment_refunds` | Dokumen pengembalian dana kepada pelanggan |
| 12 | `cash_registers` | Master laci uang fisik (*cash drawer*) |
| 13 | `cashier_shifts` | Sesi kerja operasional kasir (waktu buka, waktu tutup, saldo) |
| 14 | `cashier_shift_payments` | Rekapitulasi pembayaran non-tunai per metode per shift |
| 15 | `cash_movements` | Mutasi kas masuk/keluar di luar transaksi kasir |
| 16 | `sales_returns` | Header dokumen retur penjualan |
| 17 | `sales_return_items` | Rincian item barang yang diretur |
| 18 | `sales_return_inspections` | Catatan kondisi fisik barang retur (*sellable, quarantine, damaged*) |
| 19 | `approval_requests` | Riwayat otorisasi supervisor untuk aksi berisiko |
| 20 | `offline_sync_batches` | Pelacakan batch pengiriman transaksi dari POS offline |
| 21 | `offline_sync_items` | Status pemrosesan sinkronisasi tiap baris transaksi offline |
| 22 | `pos_terminal_sync_states` | Status versi cache lokal dan penanda sinkronisasi terminal |

---

# 11. STATUS & KESIMPULAN

**STATUS DOKUMEN: BASELINE DESAIN MODUL 3 RESMI DIKUNCI.**

Semua keputusan arsitektur, normalisasi tabel, penanganan uang kembalian, pemisahan state machine, dan integrasi outbox pada dokumen ini menjadi acuan tunggal saat nanti masuk ke tahap pengkodean migration, model, action class, dan service layer di Laravel.
