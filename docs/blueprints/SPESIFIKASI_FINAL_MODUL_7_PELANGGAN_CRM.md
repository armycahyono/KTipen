# SALAMPOS 2.0 — SPESIFIKASI FINAL MODUL 7
## MANAJEMEN PELANGGAN DAN CRM (CUSTOMER RELATIONSHIP MANAGEMENT)

**Status:** DIKUNCI — BASELINE DESAIN RESMI  
**Versi:** 1.0 (Terpadu dengan Addendum Teknis)  
**Tanggal:** 23 November 2026  
**Arsitektur:** Modular Monolith (Laravel 11+ / PHP 8.3+)  
**Database:** MySQL 8.0+  
**Ruang Lingkup:** Master Pelanggan B2C/B2B, Multi-Alamat, Kelompok & Segmentasi, Akun Toko Online, Plafon Kredit & Piutang, Program Loyalitas (Poin), Interaksi CRM, Kepatuhan Privasi (UU PDP), Customer Merge, Asynchronous RFM

---

# 1. TUJUAN & PRINSIP ARSITEKTUR

Modul 7 mengelola identitas pelanggan dan hubungan bisnis antara tenant dengan pelanggannya secara omnichannel.

Sistem dirancang untuk mendukung berbagai tipe pelanggan:
* **Konsumen Perorangan (B2C):** Pelanggan retail harian, pembeli toko online, member loyalitas.
* **Badan Usaha / Korporasi (B2B):** Perusahaan distributor, toko grosir, rekanan reseller dengan multi-kontak (PIC).
* **Pelanggan Kredit / Tempo:** Rekanan dengan fasilitas plafon kredit dan termin pembayaran (*payment terms*).
* **Pelanggan Umum (*Guest / Walk-in*):** Pembeli langsung tanpa registrasi akun.

### 1.1. Prinsip Integritas Data Pelanggan
1. **Satu Identitas Omnichannel:** Satu data pelanggan berlaku di seluruh cabang toko fisik dan toko online tenant.
2. **Immutability Transaksi Bisnis:** Riwayat transaksi penjualan tetap bersumber dari Modul 3, dan piutang tetap bersumber dari Modul 6. Menonaktifkan data pelanggan **tidak boleh menghapus atau merusak riwayat transaksi finansial lampau**.
3. **Pemisahan Akun Pembeli vs Pengguna Internal:** Akun e-commerce pembeli (`customer_accounts`) terisolasi penuh dari akun staf/kasir toko (`users`) untuk mencegah celah keamanan privilese.
4. **Kepatuhan Privasi (UU PDP):** Pemasaran berkala (WhatsApp/Email) wajib menghormati status persetujuan (*consent*) pelanggan.

---

# 2. MASTER PELANGGAN (`customers`) & PENCARIAN CEPAT KASIR

### 2.1. Tabel `customers`

| Kolom | Tipe Data | Keterangan |
|---|---|---|
| `id` | BIGINT UNSIGNED AUTO_INCREMENT | Primary key internal |
| `tenant_id` | BIGINT UNSIGNED | Pemilik data |
| `customer_code` | VARCHAR(50) | Kode pelanggan unik per tenant |
| `customer_type` | ENUM('individual', 'business') | Tipe pelanggan |
| `name` | VARCHAR(150) | Nama lengkap pelanggan atau nama badan usaha |
| `display_name` | VARCHAR(150) NULL | Nama panggilan / alias cepat di kasir |
| `phone` | VARCHAR(30) NULL | Nomor telepon utama (format internasional `+628...`) |
| `phone_last4` | CHAR(4) NULL | Proyeksi 4 digit terakhir nomor HP untuk pencarian instan |
| `email` | VARCHAR(100) NULL | Alamat email resmi |
| `tax_number` | VARCHAR(50) NULL | NPWP untuk pelanggan korporat B2B |
| `identity_number` | VARCHAR(50) NULL | NIK / KTP (opsional) |
| `gender` | ENUM('male', 'female', 'other') NULL | Jenis kelamin |
| `birth_date` | DATE NULL | Tanggal lahir (untuk promo ulang tahun) |
| `contact_person` | VARCHAR(100) NULL | Nama PIC utama pelanggan badan usaha |
| `notes` | TEXT NULL | Catatan preferensi pelanggan |
| `is_general_guest` | BOOLEAN DEFAULT FALSE | True jika merupakan akun penampung "Pelanggan Umum" |
| `is_active` | BOOLEAN DEFAULT TRUE | Status aktif operasional |
| `merged_to_id` | BIGINT UNSIGNED NULL FK | ID akun target jika pelanggan ini telah digabungkan (*merged*) |
| `merged_at` | DATETIME NULL | Waktu penggabungan akun |
| `merged_by` | BIGINT UNSIGNED NULL FK | User supervisor yang melakukan merge |
| `created_at`, `updated_at` | DATETIME | Timestamp audit |

*Index Wajib:*
* `UNIQUE (tenant_id, customer_code)`
* `INDEX (tenant_id, phone)`
* `INDEX (tenant_id, phone_last4)` *(Pencarian 4 digit super cepat)*
* `INDEX (tenant_id, email)`
* `INDEX (tenant_id, name)`

### 2.2. Strategi Pencarian Multi-Identifier Kasir
Kasir dapat menemukan pelanggan dalam 1 kolom pencarian menggunakan:
* 4 digit terakhir nomor HP (mencari ke kolom `phone_last4` via *exact index scan*).
* Nomor HP lengkap.
* Barcode / QR Code kartu member fisik atau digital.
* Kode pelanggan atau nama.

> **Perilaku Antarmuka Kasir:** Jika pencarian menghasilkan lebih dari 1 pelanggan (misal nomor HP keluarga dipakai bersama), UI kasir menampilkan modal seleksi cepat (Nama, Kode, Kelompok Member). Sistem dilarang memilih secara acak.

---

# 3. ALAMAT & KONTAK BADAN USAHA B2B

### 3.1. Multi-Alamat Pelanggan (`customer_addresses`)
Mendukung banyak alamat per pelanggan (Rumah, Kantor, Gudang Cabang):
* `id`, `tenant_id`, `customer_id`, `label`, `recipient_name`, `phone`, `address`, `province`, `city`, `district`, `village`, `postal_code`, `latitude`, `longitude`, `is_default`.
* *Snapshot Transaksi:* Alamat yang dicetak pada dokumen faktur penjualan/surat jalan wajib disimpan sebagai snapshot agar perubahan alamat di masa depan tidak mengubah histori dokumen pengiriman lama.

### 3.2. Kontak Perusahaan B2B (`customer_contacts`)
Untuk pelanggan berbadan hukum (PT/CV/Toko Grosir):
* `id`, `tenant_id`, `customer_id`, `contact_name`, `position` (Bagian Pembelian, Finance, Direktur), `phone`, `email`, `is_primary`, `notes`.

---

# 4. KELOMPOK PELANGGAN & HARGA BERTINGKAT

Segmentasi pelanggan digunakan oleh Modul 2 untuk menentukan **Daftar Harga (*Price Lists*)** dan aturan diskon khusus.

* `customer_groups`: Master kelompok (`group_code`, `group_name`, `description`, `is_active`). Contoh: Retail, Reseller, Grosir, VIP Member, Mitra Korporat.
* `customer_group_assignments`: Pivot relasi multi-kelompok (`customer_id`, `customer_group_id`). Satu pelanggan dapat memiliki lebih dari satu kelompok (misal: Reseller berstatus VIP).

---

# 5. AKUN TOKO ONLINE & PELANGGAN UMUM (GUEST CHECKOUT)

### 5.1. Akun E-Commerce (`customer_accounts`)
Menyimpan kredensial pembeli di toko online bawaan (*SalamPOS Store*):
* `id`, `tenant_id`, `customer_id`, `email`, `phone`, `password`, `email_verified_at`, `status: active/blocked`, `last_login_at`.
* *Keamanan:* Terisolasi penuh dari tabel `users` internal kasir/admin.

### 5.2. Pelanggan Umum (*General Guest*) & Validasi Ketat Piutang
Setiap tenant memiliki 1 baris pelanggan default: `Pelanggan Umum` (`is_general_guest = TRUE`).

> **Aturan Validasi Mutlak (Backend Level):**
> Penjualan kredit/tempo (`due_total > 0`) **dilarang keras** menggunakan Pelanggan Umum atau `customer_id = NULL`.
> ```php
> if ($sale->due_total > 0 && ($sale->customer_id === null || $sale->customer->is_general_guest)) {
>     throw ValidationException::withMessages([
>         'customer_id' => 'Penjualan kredit/tempo wajib memilih pelanggan terdaftar dengan identitas valid.'
>     ]);
> }
> ```

---

# 6. FASILITAS KREDIT & PLAFON PIUTANG (`customer_credit_profiles`)

Mengontrol batas transaksi piutang bagi pelanggan grosir/reseller/korporat.

### 6.1. Tabel `customer_credit_profiles`
* `id` BIGINT UNSIGNED AUTO_INCREMENT PK
* `tenant_id` BIGINT UNSIGNED FK
* `customer_id` BIGINT UNSIGNED UNIQUE FK
* `credit_limit` DECIMAL(20,4) DEFAULT 0 (Plafon maksimal piutang)
* `payment_term_days` INT DEFAULT 0 (Jangka waktu jatuh tempo, misal: 14 hari, 30 hari)
* `allow_overdue_sales` BOOLEAN DEFAULT FALSE (Izin transaksi baru saat ada faktur lewat jatuh tempo)
* `status` ENUM('active', 'suspended', 'revoked') DEFAULT 'active'
* `approved_by` BIGINT UNSIGNED FK (`users.id`), `approved_at` DATETIME

*Validasi POS/Sales:* Sebelum transaksi tempo disahkan, sistem memverifikasi bahwa:
$$\text{Total Piutang Berjalan} + \text{Nilai Transaksi Baru} \le \text{credit\_limit}$$
Jika melebihi limit, transaksi ditahan dan membutuhkan otorisasi supervisor via Modul 3.

---

# 7. PROGRAM LOYALITAS PELANGGAN & PENANGANAN CLAWBACK

Mengelola pengumpulan poin belanja dan penukaran reward.

### 7.1. Struktur Tabel Loyalitas
* `loyalty_programs`: Aturan reward (`program_name`, `points_per_amount`, `minimum_transaction`, `redemption_value`, `expiry_days`, `status`).
* `loyalty_accounts`: Saldo poin aktif pelanggan (`customer_id`, `current_points`, `lifetime_points`, `redeemed_points`).
* `loyalty_transactions`: Buku besar mutasi poin:
  * `id`, `tenant_id`, `customer_id`, `loyalty_program_id`, `source_type`, `source_id`
  * `transaction_type` ENUM('earn', 'redeem', 'expired', 'earn_reversal', 'clawback', 'refund_deduction', 'manual_adjustment')
  * `points`, `balance_after`, `expires_at`, `created_at`

### 7.2. Mekanisme *Clawback* Poin saat Barang Diretur
Jika pelanggan meretur barang, sistem menarik kembali poin yang pernah diberikan:
1. **Kebijakan Default (`negative_points`):**
   * Poin ditarik kembali via mutasi `clawback`. Jika saldo poin sudah habis ditukarkan pelanggan, saldo `current_points` menjadi **negatif**, dan akan otomatis terpotong saat transaksi belanja berikutnya.
2. **Kebijakan Alternatif (`refund_deduction`):**
   * Nilai uang pengembalian dana retur (*refund*) dipotong sebesar ekuivalen rupiah dari poin yang telah terlanjur digunakan pelanggan.

---

# 8. PENGGABUNGAN DATA PELANGGAN DUPLIKAT (CUSTOMER MERGE)

Fitur resmi untuk menyatukan dua profil pelanggan yang identik secara atomik dalam 1 Database Transaction.

### 8.1. Prosedur Merge:
1. Supervisor memilih **Akun Utama (*Target*)** dan **Akun Duplikat (*Source*)**.
2. Seluruh relasi di tabel `sales`, `receivables`, `customer_addresses`, `customer_contacts`, `customer_group_assignments`, `customer_activities`, dan `loyalty_transactions` dialihkan ke Akun Utama.
3. Akun Duplikat ditandai:
   * `is_active = FALSE`
   * `merged_to_id = target_customer_id`
   * `merged_at = NOW()`
   * `merged_by = auth_user_id`
4. Seluruh rincian proses dicatat ke tabel audit `customer_merge_logs`.

### 8.2. Tabel `customer_merge_logs`
* `id` BIGINT UNSIGNED AUTO_INCREMENT PK
* `tenant_id` BIGINT UNSIGNED FK
* `source_customer_id` BIGINT UNSIGNED (ID yang digabungkan/dinonaktifkan)
* `target_customer_id` BIGINT UNSIGNED (ID utama yang dipertahankan)
* `reason` TEXT
* `details` JSON (Snapshot data sebelum penggabungan)
* `merged_by` BIGINT UNSIGNED FK (`users.id`)
* `merged_at` DATETIME

---

# 9. SEGMENTASI RFM ASINKRON (`customer_rfm_segments`)

Analisis perilaku belanja pelanggan (Recency, Frequency, Monetary) dijalankan melalui **Scheduled Background Worker** agar tidak membebani transaksi kasir.

### 9.1. Tabel Proyeksi `customer_rfm_segments`
* `id` BIGINT UNSIGNED AUTO_INCREMENT PK
* `tenant_id` BIGINT UNSIGNED FK
* `customer_id` BIGINT UNSIGNED UNIQUE FK
* `recency_days` INT (Jumlah hari sejak transaksi valid terakhir)
* `frequency_count` INT (Jumlah frekuensi transaksi dalam periode audit)
* `monetary_value` DECIMAL(20,4) (Total nominal belanja bersih = Penjualan - Retur)
* `recency_score` TINYINT (Skor 1 - 5)
* `frequency_score` TINYINT (Skor 1 - 5)
* `monetary_score` TINYINT (Skor 1 - 5)
* `rfm_score` VARCHAR(10) (Contoh: "555", "542", "111")
* `segment_label` ENUM('champions', 'loyal', 'potential', 'new_customers', 'need_attention', 'at_risk', 'hibernating')
* `calculated_at` DATETIME

> **Karakteristik Arsitektur:** Tabel ini bersifat proyeksi analitik murni. Kasir membaca label segmen pelanggan ("Juara", "Beresiko Hilang") secara instan dari tabel ini tanpa komputasi agregasi berat.

---

# 10. AKTIVITAS CRM & KEPATUHAN PRIVASI (UU PDP)

* `customer_activities`: Log interaksi staf sales B2B (`call`, `visit`, `meeting`, `complaint`, `follow_up`, `notes`).
* `customer_consents`: Mencatat status persetujuan komunikasi promosi (`channel: whatsapp/email/sms`, `consent_status: granted/revoked`, `consent_date`, `revoked_at`). Broadcast promosi dilarang mengirim ke nomor yang berstatus *revoked*.

---

# 11. DAFTAR 14 TABEL RESMI MODUL 7

| No. | Nama Tabel | Peran & Tanggung Jawab Utama |
|---:|---|---|
| 1 | `customers` | Master data pelanggan perorangan & korporat B2B |
| 2 | `customer_addresses` | Multi-alamat pengiriman barang pesanan pelanggan |
| 3 | `customer_groups` | Master kelompok segmentasi & penetapan harga khusus |
| 4 | `customer_group_assignments` | Relasi multi-kelompok untuk tiap pelanggan |
| 5 | `customer_contacts` | Daftar PIC kontak badan usaha untuk pelanggan B2B |
| 6 | `customer_accounts` | Kredensial login akun pembeli toko online (*E-Commerce*) |
| 7 | `customer_credit_profiles` | Batasan plafon kredit, limit saldo piutang, dan termin bayar |
| 8 | `loyalty_programs` | Master aturan perolehan dan penukaran poin reward |
| 9 | `loyalty_accounts` | Saldo poin aktif akumulasi per pelanggan |
| 10 | `loyalty_transactions` | Buku besar mutasi perolehan, penukaran, dan clawback poin |
| 11 | `customer_rfm_segments` | Tabel proyeksi segmentasi perilaku belanja asinkron (RFM) |
| 12 | `customer_merge_logs` | Audit trail penggabungan akun pelanggan duplikat |
| 13 | `customer_activities` | Catatan aktivitas tindak lanjut, kunjungan, dan keluhan CRM |
| 14 | `customer_consents` | Pencatatan izin komunikasi pemasaran (WhatsApp/Email Opt-in) |

---

# 12. KESIMPULAN

**STATUS DOKUMEN: BASELINE DESAIN MODUL 7 RESMI DIKUNCI.**

Modul Manajemen Pelanggan dan CRM SalamPOS 2.0 kini memiliki arsitektur yang sangat tangguh:
- Pencarian kasir secepat kilat dengan indeks `phone_last4`.
- Validasi ketat yang mencegah piutang liar pada Pelanggan Umum.
- Mekanisme rekonsiliasi poin retur (*Clawback*) yang adil.
- Prosedur penggabungan pelanggan duplikat (*Customer Merge*) yang atomik dan ter-audit.
- Segmentasi analitik RFM berkinerja tinggi berbasis *background worker*.
- Kepatuhan hukum terhadap privasi data pribadi konsumen (UU PDP).
