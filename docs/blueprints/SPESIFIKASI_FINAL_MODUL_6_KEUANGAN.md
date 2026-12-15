# SALAMPOS 2.0 — SPESIFIKASI FINAL MODUL 6
## KEUANGAN DAN AKUNTANSI (FINANCE & ACCOUNTING)

**Status:** DIKUNCI — BASELINE DESAIN RESMI  
**Versi:** 1.0  
**Tanggal:** 23 November 2026  
**Arsitektur:** Modular Monolith (Laravel 11+ / PHP 8.3+)  
**Database:** MySQL 8.0+  
**Ruang Lingkup:** Arus Kas Operasional, Buku Kas/Bank, Piutang (AR), Utang (AP), Uang Muka, Biaya Operasional, Rekonsiliasi Bank, Akuntansi Lengkap Double-Entry (COA, Jurnal, Buku Besar, Neraca, Laba Rugi SAK)

---

# 1. TUJUAN & PRINSIP DUA LAPISAN (TWO-TIER ARCHITECTURE)

Modul Keuangan dan Akuntansi mengelola seluruh aspek moneter tenant, mulai dari pencatatan arus uang tunai harian di toko, pengelolaan rekening bank, pemantauan jatuh tempo utang-piutang, hingga pembukuan akuntansi formal *Double-Entry* berbasis akrual.

### 1.1. Arsitektur Dua Lapisan Terpadu (*Two-Tier Finance Architecture*)
Sistem dirancang dengan pemisahan lapisan yang bersih agar ramah bagi UMKM ritel sederhana sekaligus siap untuk korporasi menengah/besar tanpa perlu migrasi data:

```text
┌────────────────────────────────────────────────────────────────────────┐
│                   LAPISAN A: KEUANGAN OPERASIONAL                      │
│                      (Wajib untuk Semua Tenant)                        │
│                                                                        │
│   • Kas Laci, Kas Kecil, Rekening Bank, Saldo QRIS/E-Wallet           │
│   • Penerimaan & Pengeluaran Uang Riil (Cash Basis)                   │
│   • Piutang Pelanggan (AR) & Utang Pemasok (AP)                       │
│   • Uang Muka Pelanggan & Pemasok (Down Payment)                       │
│   • Biaya Operasional Harian (Expenses) & Pendapatan Lain              │
│   • Rekonsiliasi Kas Fisik & Rekonsiliasi Bank                        │
│   • Laporan Arus Kas Sederhana & Buku Kas Cabang                      │
└───────────────────────────────────┬────────────────────────────────────┘
                                    │
                         Transactional Outbox Event
                        (Otomatis & Asinkron di Background)
                                    │
┌───────────────────────────────────▼────────────────────────────────────┐
│                   LAPISAN B: AKUNTANSI LENGKAP                         │
│             (Fitur Lanjutan / Add-on Paket Pro & Enterprise)           │
│                                                                        │
│   • Chart of Accounts (COA) Bertingkat (SAK EMKM / SAK Umum)          │
│   • Pemetaan Akun Otomatis (Account Mappings)                          │
│   • Automated Journal Posting (Penjualan, HPP, Pembelian, Beban)       │
│   • Jurnal Umum Manual & Jurnal Penyesuaian (Accrual Basis)           │
│   • Buku Besar (General Ledger) & Neraca Saldo (Trial Balance)        │
│   • Laporan Finansial: Laba Rugi (P&L), Neraca, Arus Kas (Metode Kas) │
│   • Segment Reporting: Laba Rugi per Cabang (Branch P&L)               │
│   • Periode Akuntansi & Tutup Buku Bulanan/Tahunan                    │
└────────────────────────────────────────────────────────────────────────┘
```

> **Prinsip Utama:** Transaksi harian di kasir atau gudang tidak pernah memusingkan staf dengan debit/kredit. Begitu tenant mengaktifkan Lapisan B, sistem secara otomatis menerjemahkan seluruh riwayat transaksi menjadi jurnal akuntansi melalui *account mappings*.

---

# 2. MASTER REKENING KAS & BANK (`financial_accounts`)

Tenant dapat mengelola banyak titik penyimpanan dan lalu lintas dana.

### 2.1. Tabel `financial_accounts`

| Kolom | Tipe Data | Keterangan |
|---|---|---|
| `id` | BIGINT UNSIGNED AUTO_INCREMENT | Primary key internal |
| `tenant_id` | BIGINT UNSIGNED | Pemilik data |
| `account_code` | VARCHAR(50) | Kode akun keuangan internal tenant |
| `account_name` | VARCHAR(100) | Nama akun (contoh: "Rekening Operasional BCA", "Kas Kecil") |
| `account_type` | ENUM('cash', 'bank', 'ewallet', 'clearing') | Klasifikasi fisik rekening |
| `branch_id` | BIGINT UNSIGNED NULL FK | NULL = Rekening Bersama/Pusat; Terisi = Spesifik Cabang |
| `currency_code` | VARCHAR(10) DEFAULT 'IDR' | Mata uang rekening |
| `chart_of_account_id` | BIGINT UNSIGNED NULL FK | Pemetaan ke akun COA (Lapisan B) |
| `opening_balance` | DECIMAL(20,4) DEFAULT 0 | Saldo awal pembukaan |
| `opening_balance_date` | DATE | Tanggal saldo awal berlaku |
| `current_balance` | DECIMAL(20,4) DEFAULT 0 | Saldo proyeksi terkini |
| `bank_name` | VARCHAR(100) NULL | Nama lembaga bank |
| `bank_account_number` | VARCHAR(50) NULL | Nomor rekening resmi |
| `bank_account_name` | VARCHAR(100) NULL | Atas nama rekening |
| `is_active` | BOOLEAN DEFAULT TRUE | Status rekening |
| `created_at`, `updated_at` | DATETIME | Timestamp audit |

*Index Wajib:* `UNIQUE (tenant_id, account_code)`, `INDEX (tenant_id, branch_id)`

---

# 3. BUKU MUTASI KAS/BANK TERPADU (`financial_transactions`)

Tabel `financial_transactions` diposisikan sebagai **Buku Kas/Bank Tunggal (*Universal Cash Book Ledger*)**.

Setiap kali terjadi aliran dana riil dari:
1. `payments` (Modul 3 - Penjualan, Piutang, Faktur Pembelian, DP, Refund),
2. `expenses` (Modul 6 - Biaya operasional rutin/non-faktur),
3. `other_incomes` (Modul 6 - Pendapatan non-penjualan),
4. `financial_transfers` (Modul 6 - Mutasi antar-rekening),

Sistem secara otomatis menulis 1 baris mutasi terstandarisasi ke `financial_transactions`.

### 3.1. Tabel `financial_transactions`

| Kolom | Tipe Data | Keterangan |
|---|---|---|
| `id` | BIGINT UNSIGNED AUTO_INCREMENT | Primary key internal |
| `tenant_id` | BIGINT UNSIGNED | Pemilik data |
| `branch_id` | BIGINT UNSIGNED NULL | Cabang terkait mutasi |
| `financial_account_id` | BIGINT UNSIGNED FK | Akun kas/bank yang bertambah/berkurang |
| `transaction_number` | VARCHAR(100) UNIQUE | Nomor bukti transaksi kas |
| `direction` | ENUM('in', 'out') | Arah aliran dana |
| `source_type` | VARCHAR(100) | Polymorphic: `Payment`, `Expense`, `OtherIncome`, `Transfer` |
| `source_id` | BIGINT UNSIGNED | ID dokumen asal |
| `transaction_date` | DATETIME | Waktu transaksi kas riil |
| `amount` | DECIMAL(20,4) | Nominal uang mutasi |
| `balance_after` | DECIMAL(20,4) | Saldo rekening setelah transaksi |
| `description` | TEXT | Keterangan mutasi buku kas |
| `status` | ENUM('draft', 'posted', 'cancelled') DEFAULT 'posted' | Status transaksi |
| `created_by` | BIGINT UNSIGNED FK (`users.id`) | Petugas penginput |
| `approved_by` | BIGINT UNSIGNED NULL FK (`users.id`) | Supervisor penyetuju |
| `posted_at` | DATETIME NULL | Waktu posting resmi |

*Index Wajib:* `INDEX (tenant_id, financial_account_id, transaction_date)`

---

# 4. TRANSFER ANTAR-REKENING KAS & BANK (`financial_transfers`)

Fitur untuk memindahkan dana antarkas dan bank (misal: Setoran uang tunai kasir harian ke rekening Bank BCA, atau penarikan tunai bank ke kas kecil toko).

### 4.1. Tabel `financial_transfers`
* `id` BIGINT UNSIGNED AUTO_INCREMENT PK
* `tenant_id` BIGINT UNSIGNED FK
* `transfer_number` VARCHAR(100) UNIQUE
* `source_account_id` BIGINT UNSIGNED FK (`financial_accounts.id` - Akun Asal)
* `destination_account_id` BIGINT UNSIGNED FK (`financial_accounts.id` - Akun Tujuan)
* `transfer_date` DATETIME
* `amount` DECIMAL(20,4) (Nominal yang dipindahkan)
* `transfer_fee` DECIMAL(20,4) DEFAULT 0 (Biaya admin transfer antar-bank)
* `fee_account_id` BIGINT UNSIGNED NULL FK (Rekening pemotong biaya admin)
* `description` TEXT NULL
* `status` ENUM('draft', 'posted', 'cancelled') DEFAULT 'posted'
* `created_by` BIGINT UNSIGNED FK, `approved_by` BIGINT UNSIGNED NULL FK

> **Aturan Finansial:** Transfer saldo antar-rekening **bukan** pendapatan atau beban. Biaya admin transfer (`transfer_fee`) otomatis dicatat sebagai beban operasional tersendiri.

---

# 5. PIUTANG PELANGGAN (ACCOUNTS RECEIVABLE - AR)

Piutang timbul saat transaksi penjualan dilakukan secara tempo (*credit sales*) atau pembayaran sebagian.

### 5.1. Tabel `receivables`
* `id` BIGINT UNSIGNED AUTO_INCREMENT PK
* `tenant_id` BIGINT UNSIGNED FK
* `branch_id` BIGINT UNSIGNED FK
* `customer_id` BIGINT UNSIGNED FK
* `source_type` VARCHAR(100) (Contoh: `Sale`)
* `source_id` BIGINT UNSIGNED
* `receivable_number` VARCHAR(100) UNIQUE
* `invoice_date` DATE
* `due_date` DATE (Tanggal jatuh tempo tagihan)
* `original_amount` DECIMAL(20,4) (Nilai awal piutang)
* `paid_amount` DECIMAL(20,4) DEFAULT 0 (Akumulasi yang telah dilunasi)
* `outstanding_amount` DECIMAL(20,4) (Sisa piutang = `original - paid - adjustments`)
* `status` ENUM('unpaid', 'partially_paid', 'paid', 'bad_debt', 'cancelled') DEFAULT 'unpaid'

### 5.2. Tabel `receivable_adjustments`
Mencatat penghapusan piutang tak tertagih (*Bad Debt Write-off*), diskon pelunasan cepat, atau koreksi selisih dengan persetujuan supervisor.

---

# 6. UTANG PEMASOK (ACCOUNTS PAYABLE - AP)

Utang muncul dari pengakuan tagihan resmi pemasok (`supplier_invoices` dari Modul 5).

### 6.1. Tabel `payables`
* `id` BIGINT UNSIGNED AUTO_INCREMENT PK
* `tenant_id` BIGINT UNSIGNED FK
* `branch_id` BIGINT UNSIGNED FK
* `supplier_id` BIGINT UNSIGNED FK
* `source_type` VARCHAR(100) (Contoh: `SupplierInvoice`)
* `source_id` BIGINT UNSIGNED
* `payable_number` VARCHAR(100) UNIQUE
* `invoice_date` DATE
* `due_date` DATE (Jatuh tempo pembayaran)
* `original_amount` DECIMAL(20,4)
* `paid_amount` DECIMAL(20,4) DEFAULT 0
* `outstanding_amount` DECIMAL(20,4) (Sisa utang yang harus dibayar)
* `status` ENUM('unpaid', 'partially_paid', 'paid', 'disputed', 'cancelled') DEFAULT 'unpaid'

### 6.2. Tabel `payable_adjustments`
Mencatat potongan dari Nota Kredit supplier (*Credit Note*) atau koreksi utang resmi.

---

# 7. UANG MUKA & DEPOSIT (`financial_advances`)

Mengelola uang muka pelanggan (*Customer Down Payment*) maupun uang muka kepada pemasok (*Supplier Down Payment*).

### 7.1. Tabel `financial_advances`
* `id` BIGINT UNSIGNED AUTO_INCREMENT PK
* `tenant_id` BIGINT UNSIGNED FK
* `branch_id` BIGINT UNSIGNED FK
* `advance_number` VARCHAR(100) UNIQUE
* `advance_type` ENUM('customer', 'supplier')
* `party_id` BIGINT UNSIGNED (ID Customer atau ID Supplier)
* `source_type` VARCHAR(100) NULL (Contoh: `PurchaseOrder`, `SalesOrder`)
* `source_id` BIGINT UNSIGNED NULL
* `transaction_date` DATE
* `original_amount` DECIMAL(20,4) (Nominal uang muka yang disetor)
* `allocated_amount` DECIMAL(20,4) DEFAULT 0 (Nominal yang sudah dipotongkan ke faktur)
* `remaining_amount` DECIMAL(20,4) (Sisa saldo deposit = `original - allocated`)
* `status` ENUM('active', 'partially_used', 'fully_used', 'refunded', 'cancelled') DEFAULT 'active'

### 7.2. Tabel `financial_advance_allocations`
Mencatat histori pemotongan uang muka terhadap faktur penjualan atau faktur tagihan supplier.

---

# 8. BIAYA OPERASIONAL & PENDAPATAN LAINNYA

## 8.1. Beban Operasional Toko (`expenses` & `expense_categories`)
Mencatat pengeluaran rutin toko di luar tagihan barang dagang (Listrik, Air, Gaji Karyawan, Sewa Ruko, Transportasi, Perlengkapan Kasir).

* `expense_categories`: Klasifikasi berjenjang (`category_code`, `category_name`, `parent_id`, `chart_of_account_id`).
* `expenses`: Dokumen biaya operasional:
  * `id`, `tenant_id`, `branch_id`, `expense_number`, `expense_category_id`, `financial_account_id`, `expense_date`, `payee_name`, `amount`, `tax_amount`, `payment_status: paid/unpaid`, `status: draft/pending_approval/approved/posted`, `created_by`, `approved_by`.
* `expense_items`: Rincian pemecahan pos biaya dalam 1 kuitansi pengeluaran.

### Aturan Otorisasi Biaya (*Approval Threshold*):
* Pengeluaran di bawah limit tenant (contoh: < Rp500.000) dapat langsung `posted` oleh kasir/admin.
* Pengeluaran di atas limit wajib berstatus `pending_approval` dan memerlukan otorisasi PIN/Supervisor sebelum saldo kas terpotong.

## 8.2. Pendapatan Non-Operasional (`other_incomes` & `income_categories`)
Mencatat pendapatan di luar transaksi penjualan produk (Bunga Bank, Pendapatan Sewa Teras/Booth Toko, Komisi Agen, Klaim Asuransi).

---

# 9. REKONSILIASI KAS & BANK (`financial_reconciliations`)

Memastikan kesesuaian antara catatan sistem dengan saldo fisik laci kasir dan rekening koran bank (*Bank Statement*).

Tabel:
* `financial_reconciliations`: Header periode rekonsiliasi (`financial_account_id`, `period_start`, `period_end`, `statement_ending_balance`, `system_ending_balance`, `difference_amount`, `status: draft/reconciled`).
* `financial_reconciliation_items`: Menandai transaksi yang sudah klop (*cleared*), transaksi tertunda (*outstanding checks/deposits in transit*), dan biaya admin bank yang belum tercatat.

---

# 10. LAPISAN B: AKUNTANSI LENGKAP DOUBLE-ENTRY

Lapisan ini aktif untuk tenant paket Pro/Enterprise yang membutuhkan pembukuan formal berstandar akuntansi Indonesia (SAK EMKM / SAK Umum).

## 10.1. Chart of Accounts (COA) Bertingkat
Tabel `chart_of_accounts`:
* `id` BIGINT UNSIGNED AUTO_INCREMENT PK
* `tenant_id` BIGINT UNSIGNED FK
* `account_code` VARCHAR(50) (Contoh: "1110.01", "4100", "5100")
* `account_name` VARCHAR(150)
* `account_type` ENUM('asset', 'liability', 'equity', 'revenue', 'expense')
* `normal_balance` ENUM('debit', 'credit')
* `parent_id` BIGINT UNSIGNED NULL FK
* `is_control_account` BOOLEAN DEFAULT FALSE (Akun induk penampung)
* `is_active` BOOLEAN DEFAULT TRUE
* *Index Wajib:* `UNIQUE (tenant_id, account_code)`

## 10.2. Pemetaan Akun Otomatis (`account_mappings`)
Menentukan akun default yang dijurnal otomatis saat terjadi aktivitas bisnis:
* Penjualan Tunai / Kredit -> Debit Kas/Piutang, Kredit Penjualan.
* HPP & Persediaan -> Debit Beban Pokok Penjualan (HPP), Kredit Persediaan Barang.
* Faktur Pembelian -> Debit Persediaan / Beban, Kredit Utang Usaha.
* Beban Operasional -> Debit Beban Terkait, Kredit Kas/Bank.
* Varians HPP Retroaktif -> Debit/Kredit Selisih HPP (*COGS Variance*).

## 10.3. Jurnal Umum & Buku Besar (`journal_entries` & `journal_entry_lines`)
* `journal_entries`: Header jurnal (`journal_number`, `journal_date`, `source_type`, `source_id`, `status: draft/posted/reversed`, `posted_at`).
* `journal_entry_lines`:
  * `id`, `tenant_id`, `journal_entry_id`, `chart_of_account_id`, **`branch_id`** (Wajib untuk Laba Rugi per Cabang), `debit`, `credit`, `description`.

> **Prinsip Validasi Akuntansi:**
> $$\sum \text{Debit} \equiv \sum \text{Credit}$$
> Jurnal yang tidak berimbang (*unbalanced*) akan ditolak secara atomik oleh sistem.

## 10.4. Periode Akuntansi & Tutup Buku (`accounting_periods`)
* Mengunci transaksi pada bulan/tahun yang sudah diaudit dan ditutup (`status: open/closing/closed`).
* Transaksi baru tidak boleh diposting ke periode yang telah berstatus `closed`.

---

# 11. SISTEM MULTI-MATA UANG (MULTI-CURRENCY)

* `currencies`: Master kode mata uang (`code`, `name`, `symbol`, `decimal_places`).
* `exchange_rates`: Riwayat kurs harian terhadap mata uang dasar tenant (*base currency*). Setiap transaksi mencatat kurs snapshot saat transaksi terjadi.

---

# 12. TUJUH KEPUTUSAN ATURAN BISNIS RESMI TERKUNCI

| No. | Topik Kebijakan | Keputusan Resmi Baseline (Locked) |
|---|---|---|
| 1 | **Status Keuangan Dasar vs Akuntansi** | **Keuangan Operasional Wajib untuk Semua Tenant.** Akuntansi Lengkap (COA, Jurnal, Neraca) bersifat opsional / add-on paket Pro/Enterprise. |
| 2 | **Struktur Akun Kas & Bank** | **Banyak Akun & Multi-Cabang.** Didukung penuh; akun dengan `branch_id = NULL` adalah akun pusat/konsolidasi, sedangkan terisi `branch_id` adalah rekening spesifik cabang. |
| 3 | **Laporan Keuangan per Cabang** | **Segment Reporting Didukung.** Seluruh baris jurnal dan biaya membawa `branch_id` sehingga Laba Rugi per Cabang (*Branch P&L*) dapat ditarik secara mandiri. |
| 4 | **Otorisasi Biaya Operasional** | **Batas Nominal (*Approval Threshold*).** Biaya di bawah batas tertentu dapat langsung *posted*; biaya di atas batas memerlukan persetujuan supervisor/owner. |
| 5 | **Aset Tetap & Penyusutan (*CapEx*)** | **Fase 2.1 (Post-MVP).** Pada rilis v2.0, pembelian aset dicatat ke akun COA Aset Tetap, dan penyusutan diinput via Jurnal Umum manual berkala. |
| 6 | **Standar Pelaporan Akuntansi** | **Standar Akuntansi Indonesia (SAK EMKM / SAK Umum).** Format Neraca, Laba Rugi, dan Arus Kas disesuaikan dengan standar pelaporan keuangan Indonesia. |
| 7 | **Metode Kas vs Akrual** | **Model Hybrid:** Keuangan Operasional berjalan berbasis **Kas (*Cash Basis*)**; Akuntansi Lengkap berjalan berbasis **Akrual (*Accrual Basis*)**. |

---

# 13. DAFTAR 24 TABEL RESMI MODUL 6

| No. | Nama Tabel | Peran & Tanggung Jawab Utama |
|---:|---|---|
| 1 | `financial_accounts` | Master rekening kas, bank, e-wallet, dan rekening penampung |
| 2 | `financial_transactions` | Buku mutasi kas/bank tunggal (*Universal Cash Book Ledger*) |
| 3 | `financial_transaction_items` | Rincian alokasi biaya/kategori dalam satu transaksi mutasi |
| 4 | `financial_transfers` | Pencatatan mutasi pemindahan dana antarkas dan rekening bank |
| 5 | `receivables` | Buku pembantu piutang pelanggan (*Accounts Receivable*) |
| 6 | `receivable_adjustments` | Penyesuaian, koreksi selisih, dan penghapusan piutang |
| 7 | `payables` | Buku pembantu utang pemasok (*Accounts Payable*) |
| 8 | `payable_adjustments` | Penyesuaian utang dan kompensasi Nota Kredit (*Credit Note*) |
| 9 | `financial_advances` | Pengelolaan saldo uang muka pelanggan dan uang muka pemasok |
| 10 | `financial_advance_allocations` | Alokasi pemotongan uang muka ke dokumen faktur |
| 11 | `expense_categories` | Kategori klasifikasi biaya operasional bertingkat |
| 12 | `expenses` | Header dokumen pencatatan biaya dan pengeluaran operasional |
| 13 | `expense_items` | Rincian pemecahan baris biaya dalam satu dokumen pengeluaran |
| 14 | `income_categories` | Kategori pendapatan di luar penjualan produk |
| 15 | `other_incomes` | Dokumen pencatatan pendapatan non-operasional |
| 16 | `financial_reconciliations` | Sesi rekonsiliasi berkala saldo kas fisik dan rekening koran bank |
| 17 | `financial_reconciliation_items` | Rincian pencocokan baris transaksi rekonsiliasi (*cleared items*) |
| 18 | `currencies` | Master mata uang yang didukung sistem |
| 19 | `exchange_rates` | Riwayat kurs konversi harian terhadap mata uang dasar tenant |
| 20 | `chart_of_accounts` | Daftar bagan akun akuntansi bertingkat (*COA*) |
| 21 | `journal_entries` | Header jurnal umum dan jurnal otomatis sistem |
| 22 | `journal_entry_lines` | Rincian debit dan kredit jurnal beserta tag cabang |
| 23 | `account_mappings` | Konfigurasi pemetaan otomatis transaksi bisnis ke akun COA |
| 24 | `accounting_periods` | Manajemen periode pembukuan bulanan/tahunan dan tutup buku |

---

# 14. KESIMPULAN

**STATUS DOKUMEN: BASELINE DESAIN MODUL 6 RESMI DIKUNCI.**

Modul Keuangan dan Akuntansi SalamPOS 2.0 telah memiliki fondasi terpadu:
- Menyediakan operasional kas yang ringan untuk kasir dan pemilik usaha ritel.
- Menyediakan pembukuan *Double-Entry* otomatis yang akurat untuk staf akuntan.
- Memiliki satu buku mutasi kas/bank tunggal yang efisien tanpa query gabungan lambat.
- Mampu menyajikan laporan performa keuangan gabungan maupun Laba Rugi per Cabang (*Multi-Segment P&L*).
