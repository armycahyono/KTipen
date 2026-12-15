# SALAMPOS 2.0 — SPESIFIKASI FINAL MODUL 5
## PEMBELIAN DAN MANAJEMEN PEMASOK (PROCUREMENT & SUPPLIER MANAGEMENT)

**Status:** DIKUNCI — BASELINE DESAIN RESMI  
**Versi:** 1.0  
**Tanggal:** 23 November 2026  
**Arsitektur:** Modular Monolith (Laravel 11+ / PHP 8.3+)  
**Database:** MySQL 8.0+  
**Ruang Lingkup:** Pengadaan Barang/Jasa, Pemasok, PR, RFQ, PO, Goods Receipt, Landed Cost, Faktur Tagihan Supplier, Uang Muka (DP), Retur & Credit Note

---

# 1. TUJUAN & PRINSIP ARSITEKTUR

Modul Pembelian mengelola seluruh siklus pengadaan barang dagang, bahan baku, dan jasa dari pemasok, mulai dari registrasi rekanan, permintaan pembelian, pemesanan, penerimaan fisik di gudang, pengalokasian ongkos kirim ke HPP (*Landed Cost*), retur pembelian, hingga pencatatan kewajiban tagihan pemasok (*Accounts Payable*).

Modul ini terintegrasi secara modular dengan:
* **Modul 1 (Organisasi):** Tenant, cabang pemesan, gudang penerima, otorisasi pengguna.
* **Modul 2 (Produk):** Master produk, varian, SKU, satuan beli (UOM), dan faktor konversi.
* **Modul 3 (Pembayaran):** Aliran dana keluar (*outgoing payments*), uang muka (*down payment*), dan rekonsiliasi kas/bank.
* **Modul 4 (Inventori):** Pencatatan barang masuk (*Goods Receipt*), penambahan saldo fisik, nomor batch/kedaluwarsa, dan pembaruan HPP Moving Average.
* **Modul Keuangan & Akuntansi:** Pengakuan utang usaha (*Accounts Payable*), nota kredit supplier (*Credit Note*), dan jurnal akuntansi akrual melalui outbox.

### 1.1. Prinsip 3-Way Matching Standar Korporat
Pengadaan barang dagang menerapkan prinsip pencocokan 3 arah (*3-Way Matching*):
1. **Purchase Order (PO):** Dokumen komitmen harga dan kuantitas yang dipesan.
2. **Goods Receipt (GR):** Dokumen fisik barang riil yang diterima dan lolos inspeksi di gudang.
3. **Supplier Invoice (Bill):** Dokumen tagihan finansial resmi dari pihak pemasok.

> **Aturan Mutlak:** Dokumen pemesanan (PO) tidak boleh menambah stok fisik persediaan. Stok hanya bertambah saat dokumen **Goods Receipt** diposting di Modul 4. Dokumen tagihan supplier tidak otomatis dianggap lunas tanpa adanya alokasi pembayaran keluar dari modul keuangan.

---

# 2. MASTER PEMASOK (SUPPLIER MANAGEMENT)

Pemasok adalah entitas tingkat **tenant**. Satu pemasok dapat melayani seluruh cabang dan gudang dalam tenant yang sama, namun riwayat transaksi, utang, dan performa pengiriman dapat difilter per cabang.

### 2.1. Tabel `suppliers`

| Kolom | Tipe Data | Keterangan |
|---|---|---|
| `id` | BIGINT UNSIGNED AUTO_INCREMENT | Primary key internal |
| `tenant_id` | BIGINT UNSIGNED | Pemilik data |
| `supplier_code` | VARCHAR(50) | Kode unik pemasok per tenant |
| `name` | VARCHAR(150) | Nama perusahaan / nama toko rekanan |
| `supplier_type` | ENUM('company', 'individual') | Badan hukum atau perorangan |
| `contact_person` | VARCHAR(100) NULL | Nama PIC / sales representative |
| `phone` | VARCHAR(30) | Nomor telepon / WhatsApp kantor |
| `email` | VARCHAR(100) NULL | Email korespondensi PO |
| `address` | TEXT NULL | Alamat kantor / gudang supplier |
| `city` | VARCHAR(100) NULL | Kota |
| `tax_number` | VARCHAR(50) NULL | NPWP / Nomor Pokok Wajib Pajak |
| `payment_term_days` | INT DEFAULT 0 | Termin pembayaran default (0 = COD / Tunai; 30 = Net 30 hari) |
| `credit_limit` | DECIMAL(20,4) DEFAULT 0 | Batas plafon kredit yang diberikan pemasok |
| `bank_name` | VARCHAR(100) NULL | Nama bank tujuan transfer |
| `bank_account_number` | VARCHAR(50) NULL | Nomor rekening supplier |
| `bank_account_name` | VARCHAR(100) NULL | Atas nama rekening |
| `notes` | TEXT NULL | Catatan khusus rekanan |
| `is_active` | BOOLEAN DEFAULT TRUE | Status aktif operasional |
| `created_at`, `updated_at` | DATETIME | Timestamp audit |

*Index Wajib:* `UNIQUE (tenant_id, supplier_code)`

### 2.2. Tabel `supplier_categories` & `supplier_category_assignments`
* `supplier_categories`: Kategori rekanan (`Distributor Utama`, `Prinsipal / Pabrik`, `Grosir Pasar`, `Penyedia Jasa & Perlengkapan`, `Supplier Bahan Baku`).
* `supplier_category_assignments`: Pivot relasi multi-kategori (`supplier_id`, `category_id`).

---

# 3. PERMINTAAN PEMBELIAN & PENAWARAN HARGA (PR & RFQ)

## 3.1. Permintaan Pembelian (Purchase Requisition - PR)
Dokumen usulan kebutuhan barang internal dari cabang atau kepala gudang sebelum disetujui untuk dibelanjakan. Fitur ini bersifat **opsional per tenant** (toko kecil dapat langsung membuat PO).

* `purchase_requisitions`:
  * `id`, `tenant_id`, `requisition_number`, `branch_id`, `warehouse_id`, `requested_by`, `requisition_date`, `required_date`, `priority: low/normal/high/urgent`, `status: draft/submitted/approved/rejected/partially_ordered/fully_ordered/cancelled`, `notes`, `approved_by`, `approved_at`.
* `purchase_requisition_items`:
  * `id`, `tenant_id`, `purchase_requisition_id`, `product_variant_id`, `unit_id`, `quantity`, `base_quantity`, `estimated_unit_price`, `notes`.

## 3.2. Permintaan Penawaran Harga (Request for Quotation - RFQ)
Untuk pengadaan besar yang membandingkan harga dari 2 atau 3 pemasok berbeda.
* `purchase_quotations`: Dokumen penawaran harga dari supplier (`quotation_number`, `supplier_id`, `valid_until`, `status`).
* `purchase_quotation_items`: Penawaran harga per unit, diskon bertingkat, dan estimasi waktu pengiriman (*lead time*).

---

# 4. PESANAN PEMBELIAN (PURCHASE ORDER - PO)

PO adalah dokumen komitmen legal pemesanan barang dagang atau jasa kepada pemasok.

### 4.1. Tabel `purchase_orders`

| Kolom | Tipe Data | Keterangan |
|---|---|---|
| `id` | BIGINT UNSIGNED AUTO_INCREMENT | Primary key internal |
| `tenant_id` | BIGINT UNSIGNED | Pemilik transaksi |
| `po_number` | VARCHAR(100) | Nomor PO resmi (unik per tenant) |
| `supplier_id` | BIGINT UNSIGNED FK | Rekanan pemasok |
| `branch_id` | BIGINT UNSIGNED FK | Cabang pemesan |
| `warehouse_id` | BIGINT UNSIGNED FK | Gudang tujuan penerimaan |
| `purchase_requisition_id` | BIGINT UNSIGNED NULL FK | Referensi PR asal |
| `order_date` | DATE | Tanggal pemesanan |
| `expected_delivery_date` | DATE NULL | Estimasi tanggal tiba barang |
| `currency_code` | VARCHAR(10) DEFAULT 'IDR' | Mata uang transaksi |
| `subtotal` | DECIMAL(20,4) | Total harga item sebelum diskon & pajak |
| `discount_total` | DECIMAL(20,4) DEFAULT 0 | Potongan harga global |
| `tax_total` | DECIMAL(20,4) DEFAULT 0 | Nilai pajak pertambahan nilai (PPN) |
| `shipping_cost` | DECIMAL(20,4) DEFAULT 0 | Estimasi ongkos kirim kargo |
| `grand_total` | DECIMAL(20,4) | Total komitmen pemesanan |
| `down_payment_total` | DECIMAL(20,4) DEFAULT 0 | Total uang muka yang telah dibayarkan |
| `payment_term_days` | INT DEFAULT 0 | Termin pembayaran disepakati |
| `status` | ENUM('draft', 'submitted', 'approved', 'partially_received', 'fully_received', 'closed', 'cancelled') | Siklus dokumen PO |
| `is_direct_purchase` | BOOLEAN DEFAULT FALSE | True jika pembelian langsung kasir/tanpa proses PO terpisah |
| `notes` | TEXT NULL | Instruksi khusus pengiriman |
| `created_by` | BIGINT UNSIGNED FK (`users.id`) | Staff pembuat |
| `approved_by` | BIGINT UNSIGNED NULL FK (`users.id`) | Supervisor / Manager penyetuju |
| `approved_at` | DATETIME NULL | Waktu persetujuan |

*Index Wajib:* `UNIQUE (tenant_id, po_number)`, `INDEX (tenant_id, supplier_id, order_date)`

### 4.2. Tabel `purchase_order_items` (Snapshot Historis)
* `id` BIGINT UNSIGNED AUTO_INCREMENT PK
* `tenant_id` BIGINT UNSIGNED FK
* `purchase_order_id` BIGINT UNSIGNED FK
* `product_variant_id` BIGINT UNSIGNED FK
* `item_type` ENUM('goods', 'service') DEFAULT 'goods' (Jika 'service', tidak memotong/menambah stok fisik di Modul 4)
* `description_snapshot` VARCHAR(255) (Nama produk saat dipesan)
* `sku_snapshot` VARCHAR(100) (SKU produk saat dipesan)
* `unit_id` BIGINT UNSIGNED FK (Satuan beli yang digunakan, misal: Dus/Karton)
* `unit_name_snapshot` VARCHAR(50) (Nama satuan beli saat itu)
* `conversion_factor_snapshot` DECIMAL(20,6) (Contoh: 1 Dus = 24 Pcs)
* `quantity_ordered` DECIMAL(20,6) (Kuantitas dalam satuan beli)
* `base_quantity` DECIMAL(20,6) (Kuantitas konversi ke satuan dasar stok)
* `quantity_received` DECIMAL(20,6) DEFAULT 0 (Total akumulasi yang sudah diterima fisik)
* `quantity_cancelled` DECIMAL(20,6) DEFAULT 0 (Kuantitas yang dibatalkan/tidak dikirim)
* `unit_price` DECIMAL(20,4) (Harga beli per satuan beli)
* `discount_amount` DECIMAL(20,4) DEFAULT 0 (Diskon per baris item)
* `tax_amount` DECIMAL(20,4) DEFAULT 0 (Pajak per baris item)
* `line_total` DECIMAL(20,4) (Nilai bersih item)
* `notes` TEXT NULL

---

# 5. PENERIMAAN BARANG & BIAYA PENGADAAN (LANDED COST)

Penerimaan barang fisik (*Goods Receipt*) menjadi **pemicu resmi pertambahan persediaan di Modul 4** dan rekalkulasi HPP (*Moving Average Cost*).

### 5.1. Tabel `goods_receipts`
* `id` BIGINT UNSIGNED AUTO_INCREMENT PK
* `tenant_id` BIGINT UNSIGNED FK
* `receipt_number` VARCHAR(100) UNIQUE (Nomor BPB / Bukti Penerimaan Barang)
* `purchase_order_id` BIGINT UNSIGNED FK (`purchase_orders.id`)
* `supplier_id` BIGINT UNSIGNED FK
* `branch_id` BIGINT UNSIGNED FK
* `warehouse_id` BIGINT UNSIGNED FK (Gudang fisik penerima)
* `receipt_date` DATE (Tanggal fisik barang tiba)
* `supplier_delivery_number` VARCHAR(100) NULL (Nomor Surat Jalan dari Supplier)
* `total_landed_cost` DECIMAL(20,4) DEFAULT 0 (Total biaya angkut/asuransi tambahan)
* `landed_cost_allocation_method` ENUM('none', 'by_value', 'by_quantity') DEFAULT 'none'
* `received_by` BIGINT UNSIGNED FK (`users.id` - Petugas gudang)
* `status` ENUM('draft', 'inspected', 'posted', 'cancelled') DEFAULT 'posted'
* `notes` TEXT NULL
* `posted_at` DATETIME NULL

### 5.2. Tabel `goods_receipt_items` (Integrasi Lot/Batch ke Modul 4)
* `id` BIGINT UNSIGNED AUTO_INCREMENT PK
* `tenant_id` BIGINT UNSIGNED FK
* `goods_receipt_id` BIGINT UNSIGNED FK
* `purchase_order_item_id` BIGINT UNSIGNED FK
* `product_variant_id` BIGINT UNSIGNED FK
* `unit_id` BIGINT UNSIGNED FK
* `quantity_received` DECIMAL(20,6) (Kuantitas fisik yang tiba)
* `accepted_quantity` DECIMAL(20,6) (Kuantitas lolos QC; masuk stok layak jual)
* `rejected_quantity` DECIMAL(20,6) DEFAULT 0 (Kuantitas cacat/tolak di tempat; tidak masuk stok)
* `base_quantity` DECIMAL(20,6) (Kuantitas lolos dalam satuan dasar)
* `purchase_unit_price` DECIMAL(20,4) (Harga beli dasar per unit)
* `allocated_landed_cost` DECIMAL(20,4) DEFAULT 0 (Porsi ongkir yang dibebankan ke item ini)
* `final_unit_cost` DECIMAL(20,4) (HPP Masuk Riil = `purchase_unit_price + allocated_landed_cost`)
* **`batch_number`** VARCHAR(100) NULL (Nomor lot dari pabrik)
* **`production_date`** DATE NULL (Tanggal pembuatan produk)
* **`expiry_date`** DATE NULL (Tanggal kedaluwarsa untuk FEFO di Modul 4)
* `notes` TEXT NULL

### 5.3. Formula Alokasi Biaya Pengadaan (*Landed Cost Calculation*)
Jika barang didatangkan dengan ekspedisi kargo senilai $L$:
* **Berdasarkan Nilai (*By Value*):**
  $$\text{Allocated Cost}_i = L \times \frac{\text{Line Total}_i}{\sum \text{Line Total}}$$
* Nilai $\text{Allocated Cost}_i$ langsung ditambahkan ke harga pokok barang saat mutasi masuk dicatat di Modul 4, sehingga laporan HPP dan laba kotor 100% akurat.

---

# 6. FAKTUR TAGIHAN PEMASOK (SUPPLIER INVOICES) & UTANG USAHA

Faktur tagihan dari pemasok (*Supplier Invoice / Bill*) adalah dasar pengakuan kewajiban **Utang Usaha (*Accounts Payable*)**.

### 6.1. Tabel `supplier_invoices`

| Kolom | Tipe Data | Keterangan |
|---|---|---|
| `id` | BIGINT UNSIGNED AUTO_INCREMENT | Primary key internal |
| `tenant_id` | BIGINT UNSIGNED | Pemilik data |
| `invoice_number` | VARCHAR(100) | Nomor tagihan internal SalamPOS |
| `supplier_invoice_number` | VARCHAR(100) | Nomor faktur asli dari supplier (Faktur Pajak / Invoice Supplier) |
| `supplier_id` | BIGINT UNSIGNED FK | Rekanan pemasok |
| `purchase_order_id` | BIGINT UNSIGNED NULL FK | Referensi PO jika ada |
| `invoice_date` | DATE | Tanggal tagihan supplier |
| `due_date` | DATE | Tanggal jatuh tempo pembayaran |
| `subtotal` | DECIMAL(20,4) | Total nilai barang / jasa |
| `discount_total` | DECIMAL(20,4) DEFAULT 0 | Diskon tagihan |
| `tax_total` | DECIMAL(20,4) DEFAULT 0 | PPN Masukan |
| `shipping_cost` | DECIMAL(20,4) DEFAULT 0 | Biaya kirim yang ditagihkan |
| `grand_total` | DECIMAL(20,4) | Total kewajiban tagihan |
| `down_payment_applied` | DECIMAL(20,4) DEFAULT 0 | Kompensasi uang muka yang memotong tagihan ini |
| `paid_total` | DECIMAL(20,4) DEFAULT 0 | Total pembayaran kas/bank yang dialokasikan |
| `credit_note_applied` | DECIMAL(20,4) DEFAULT 0 | Total potongan dari Nota Kredit retur |
| `due_total` | DECIMAL(20,4) | Sisa utang = `grand_total - DP - paid - credit_note` |
| `matching_status` | ENUM('matched', 'discrepancy_tolerated', 'discrepancy_rejected', 'pending_approval') | Status 3-Way Matching |
| `status` | ENUM('draft', 'posted', 'partially_paid', 'paid', 'cancelled') DEFAULT 'posted' | Status pembayaran tagihan |
| `notes` | TEXT NULL | Catatan verifikasi akunting |

*Index Wajib:* `UNIQUE (tenant_id, invoice_number)`, `INDEX (tenant_id, supplier_id, due_date)`

### 6.2. Tabel `supplier_invoice_receipts` (Relasi Many-to-Many GR ke Invoice)
Menghubungkan faktur dengan satu atau beberapa tanda terima barang:
* `id`, `tenant_id`, `supplier_invoice_id`, `goods_receipt_id`, `allocated_amount`.
* *Kasus Bisnis:* 1 tagihan bulanan dari distributor untuk 5 kali pengiriman barang dalam sebulan.

---

# 7. UANG MUKA PEMBELIAN (DOWN PAYMENT)

Untuk pemasok yang mewajibkan pembayaran uang muka sebelum pesanan dikirim:
1. Uang muka dicatat melalui Modul Pembayaran (`payments` dengan `direction = 'outgoing'`).
2. Alokasi pembayaran diarahkan secara polimorfik ke `purchase_orders` (`allocatable_type = 'PurchaseOrder'`).
3. Kolom `purchase_orders.down_payment_total` otomatis bertambah.
4. Saat faktur `supplier_invoices` terbit, pengguna mencentang kompensasi uang muka:
   * Kolom `down_payment_applied` terisi.
   * Nilai sisa utang (`due_total`) berkurang secara otomatis.

---

# 8. RETUR PEMBELIAN & NOTA KREDIT (PURCHASE RETURNS & CREDIT NOTES)

Ketika barang yang diterima rusak, cacat, kedaluwarsa, atau salah kirim, barang dikembalikan ke pemasok.

### 8.1. Tabel `purchase_returns`
* `id` BIGINT UNSIGNED AUTO_INCREMENT PK
* `tenant_id` BIGINT UNSIGNED FK
* `return_number` VARCHAR(100) UNIQUE (Nomor Retur Resmi)
* `supplier_id` BIGINT UNSIGNED FK
* `branch_id` BIGINT UNSIGNED FK
* `warehouse_id` BIGINT UNSIGNED FK (Gudang asal barang dikeluarkan)
* `purchase_order_id` BIGINT UNSIGNED NULL FK
* `goods_receipt_id` BIGINT UNSIGNED NULL FK (Dokumen penerimaan asal)
* `supplier_invoice_id` BIGINT UNSIGNED NULL FK (Tagihan yang dipotong)
* `return_date` DATE
* `resolution_type` ENUM('credit_note', 'cash_refund', 'replacement_goods') (Bentuk kompensasi)
* `total_return_amount` DECIMAL(20,4)
* `status` ENUM('draft', 'approved', 'shipped', 'completed', 'cancelled') DEFAULT 'draft'
* `notes` TEXT NULL
* `created_by` BIGINT UNSIGNED FK, `approved_by` BIGINT UNSIGNED NULL FK

### 8.2. Tabel `purchase_return_items`
* `id`, `tenant_id`, `purchase_return_id`, `product_variant_id`, `unit_id`, `quantity`, `base_quantity`, `unit_cost_snapshot`, `line_total`, `reason_code: damaged/expired/wrong_item/over_shipment`, `notes`.

### 8.3. Dampak Integrasi Retur Pembelian:
1. **Ke Modul 4 (Inventori):** Saat status retur menjadi `shipped`, sistem menerbitkan transaksi mutasi keluar (`purchase_return`) di Modul 4 untuk memotong stok fisik.
2. **Ke Modul Keuangan:**
   * Jika resolusi = `credit_note`: Saldo nota kredit bertambah dan dapat digunakan memotong tagihan `supplier_invoices` berikutnya.
   * Jika resolusi = `cash_refund`: Kas/bank masuk dicatat di `payments` dengan `direction = 'incoming'`.

---

# 9. RIWAYAT & KATALOG HARGA BELI PEMASOK

### `supplier_product_prices` (Index Cepat Katalog Pembelian)
* `id` BIGINT UNSIGNED AUTO_INCREMENT PK
* `tenant_id` BIGINT UNSIGNED FK
* `supplier_id` BIGINT UNSIGNED FK
* `product_variant_id` BIGINT UNSIGNED FK
* `unit_id` BIGINT UNSIGNED FK
* `supplier_sku` VARCHAR(100) NULL (Kode SKU versi supplier)
* `last_purchase_price` DECIMAL(20,4) (Harga beli bersih terakhir)
* `last_purchase_date` DATE (Waktu pembelian terakhir)
* `minimum_order_quantity` DECIMAL(20,6) DEFAULT 1 (MOQ supplier)
* `lead_time_days` INT DEFAULT 1 (Rata-rata kecepatan pengiriman dalam hari)
* `is_preferred` BOOLEAN DEFAULT FALSE (Penanda supplier utama/rekomendasi)
* *Index:* `UNIQUE (tenant_id, supplier_id, product_variant_id, unit_id)`

---

# 10. TUJUH KEPUTUSAN ATURAN BISNIS RESMI TERKUNCI

| No. | Topik Kebijakan | Keputusan Resmi Baseline (Locked) |
|---|---|---|
| 1 | **Status Alur PR** | **Opsional per Tenant.** Toko kecil dapat langsung membuat PO tanpa PR. Bisnis enterprise dapat mengunci validasi PR wajib. |
| 2 | **Pembelian Langsung (*Direct Purchase*)** | **Didukung Penuh.** Pengguna kasir/operasional dapat mencatat pembelian tunai langsung (*Direct Purchase*) yang otomatis menerbitkan GR dan Faktur lunas secara simultan. |
| 3 | **Faktur Sebelum Barang Tiba** | **Didukung (*Pre-billing*).** Faktur dapat diposting sebelum barang datang untuk mengakomodasi supplier yang menerapkan sistem *pre-paid*. |
| 4 | **Uang Muka Pembelian (*Down Payment*)** | **Didukung Penuh.** DP dibayarkan via modul pembayaran yang menunjuk dokumen PO, kemudian otomatis mengurangi sisa tagihan saat faktur terbit. |
| 5 | **Toleransi Selisih (*3-Way Matching*)** | **Ambang Batas Toleransi (*Tolerance Threshold*).** Selisih kuantitas atau harga di atas batas toleransi tenant (misal > 2%) wajib otorisasi supervisor sebelum faktur dapat diposting. |
| 6 | **Pemasok Lintas Cabang** | **Master Tingkat Tenant.** Satu rekanan pemasok dapat melayani seluruh cabang dalam tenant yang sama dengan riwayat terpisah. |
| 7 | **Pengadaan Jasa & Beban Non-Stok** | **Didukung Penuh.** PO dan Faktur dapat memuat item bertipe `service` (ongkir, perbaikan, sewa) tanpa memicu mutasi stok fisik di Modul 4. |

---

# 11. DAFTAR 17 TABEL RESMI MODUL 5

| No. | Nama Tabel | Peran & Tanggung Jawab Utama |
|---:|---|---|
| 1 | `suppliers` | Master data rekanan pemasok barang dan penyedia jasa |
| 2 | `supplier_categories` | Kategori klasifikasi pemasok (Distributor, Grosir, Pabrik) |
| 3 | `supplier_category_assignments` | Pemetaan multi-kategori untuk rekanan pemasok |
| 4 | `purchase_requisitions` | Header usulan permintaan pembelian internal (PR) |
| 5 | `purchase_requisition_items` | Rincian komoditas barang yang diajukan internal |
| 6 | `purchase_quotations` | Header permintaan penawaran harga kepada rekanan (RFQ) |
| 7 | `purchase_quotation_items` | Rincian komparasi harga dan diskon dari penawaran supplier |
| 8 | `purchase_orders` | Header dokumen resmi pesanan pembelian kepada pemasok (PO) |
| 9 | `purchase_order_items` | Rincian komoditas barang/jasa yang dipesan beserta snapshot |
| 10 | `goods_receipts` | Header bukti penerimaan barang fisik di gudang (*Goods Receipt*) |
| 11 | `goods_receipt_items` | Rincian fisik barang yang diterima, lolos QC, ditolak, dan lot/batch |
| 12 | `supplier_invoices` | Header faktur tagihan resmi supplier (*Accounts Payable*) |
| 13 | `supplier_invoice_items` | Rincian komponen tagihan barang, diskon, dan PPN Masukan |
| 14 | `supplier_invoice_receipts` | Tabel relasi many-to-many antara faktur dan bukti penerimaan fisik |
| 15 | `purchase_returns` | Header dokumen pengembalian barang cacat/rusak ke pemasok |
| 16 | `purchase_return_items` | Rincian item barang yang diretur beserta alasan audit |
| 17 | `supplier_product_prices` | Ringkasan katalog harga beli terakhir dan pemasok prioritas |

---

# 12. KESIMPULAN

**STATUS DOKUMEN: BASELINE DESAIN MODUL 5 RESMI DIKUNCI.**

Modul Pembelian kini telah memiliki arsitektur pengadaan yang teruji:
- Menerapkan prinsip *3-Way Matching* standar korporasi.
- Menjamin keakuratan HPP melalui alokasi ongkos kirim (*Landed Cost*).
- Menghubungkan secara mulus data nomor batch/kedaluwarsa saat penerimaan ke Modul 4.
- Mengakomodasi alur fleksibel: mulai dari pembelian tunai langsung tanpa PO hingga alur ketat dengan PR, RFQ, DP, dan Nota Kredit.
