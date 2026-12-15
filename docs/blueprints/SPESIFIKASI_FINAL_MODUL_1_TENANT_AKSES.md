# SALAMPOS 2.0 — SPESIFIKASI FINAL MODUL 1
## SAAS, TENANT, ORGANISASI, PENGGUNA, DAN HAK AKSES (CORE ENGINE)

**Status:** DIKUNCI — BASELINE DESAIN RESMI  
**Versi:** 1.0  
**Tanggal:** 23 November 2026  
**Arsitektur:** Modular Monolith (Laravel 11+ / PHP 8.3+)  
**Database:** MySQL 8.0+  
**Ruang Lingkup:** SaaS Multi-Tenant Engine, Business Profiles, Organisasi Cabang, Multi-Gudang (Gudang Pusat/Bersama), Pengguna Global, RBAC Granular Scoped, Subscription & Entitlements, Modul Dinamis, POS Terminals

---

# 1. TUJUAN & PRINSIP MULTI-TENANT

Modul 1 merupakan fondasi utama arsitektur SalamPOS 2.0. Modul ini mengatur identitas pemilik usaha, organisasi usaha, cabang, gudang, pengguna, hak akses, paket berlangganan, aktivasi modul, dan otorisasi perangkat POS.

SalamPOS dirancang sebagai platform SaaS yang melayani ribuan entitas usaha (tenant) dalam satu platform dengan pendekatan:

> **Shared Application + Shared Database + Tenant Isolation.**

### Aturan Utama Isolasi Data:
1. Satu aplikasi dan satu database MySQL digunakan bersama.
2. Setiap tenant memiliki identitas unik (`tenant_id`).
3. Seluruh data transaksi dan operasional wajib memiliki kolom `tenant_id`.
4. Setiap request HTTP / API wajib divalidasi konteks tenant-nya di backend (via Middleware & TenantContext).
5. Data milik tenant A **mustahil** diakses oleh tenant B.

```text
SALAMPOS PLATFORM
│
├── Tenant A (PT Retail Maju)
│   ├── Pengguna & RBAC
│   ├── Cabang 1 (Kasir 1, Gudang Toko)
│   ├── Cabang 2 (Kasir 2, Gudang Toko)
│   └── Gudang Pusat Konsolidasi
│
├── Tenant B (CV Berkah Abadi)
│   ├── Pengguna & RBAC
│   ├── Cabang Utama
│   └── Gudang Utama
│
└── Pengguna Global (1 Akun Email bisa mengakses Tenant A dan Tenant B)
```

---

# 2. MANAJEMEN TENANT & PROFIL USAHA

### 2.1. Tabel `tenants`

| Kolom | Tipe Data | Keterangan |
|---|---|---|
| `id` | BIGINT UNSIGNED AUTO_INCREMENT | Primary key internal |
| `name` | VARCHAR(150) | Nama merek / nama usaha tenant |
| `slug` | VARCHAR(100) UNIQUE | Identitas unik subdomain (`tokosaya.salampos.id`) |
| `business_code` | VARCHAR(50) UNIQUE | Kode unik registrasi usaha |
| `business_profile_id` | BIGINT UNSIGNED NULL | Referensi profil usaha awal |
| `owner_user_id` | BIGINT UNSIGNED FK (`users.id`) | Akun pengguna pemilik utama |
| `legal_name` | VARCHAR(200) NULL | Nama badan hukum (PT, CV, UD, Perorangan) |
| `tax_number` | VARCHAR(50) NULL | NPWP usaha |
| `email` | VARCHAR(100) | Email resmi tenant |
| `phone` | VARCHAR(30) | Nomor telepon resmi tenant |
| `address` | TEXT NULL | Alamat kantor pusat tenant |
| `logo` | VARCHAR(255) NULL | Path logo usaha |
| `timezone` | VARCHAR(50) DEFAULT 'Asia/Jakarta' | Zona waktu default tenant |
| `currency` | VARCHAR(10) DEFAULT 'IDR' | Mata uang default tenant |
| `status` | ENUM('active', 'suspended', 'inactive', 'pending') DEFAULT 'active' | Status operasional tenant |
| `created_at`, `updated_at` | DATETIME | Timestamp audit |

### 2.2. Tabel `tenant_settings`
Menyimpan konfigurasi fleksibel per tenant (format nomor faktur, pembulatan harga, kebijakan stok negatif default, pengaturan cetak struk kasir).

### 2.3. Tabel `tenant_domains`
Menampung domain/subdomain resmi tenant (`subdomain.salampos.id` atau *Custom Domain* di masa depan).

### 2.4. Business Profile (Profil Usaha Adaptif)
Menentukan jenis usaha awal (Retail, Grosir, Minimarket, Toko Bangunan, Distributor, Restoran/Kafe, Apotek, Jasa, Manufaktur).
* **Prinsip Desain:** Business Profile **bukan** paket langganan dan bukan pembatas mutlak. Fungsinya adalah memberikan konfigurasi awal, template satuan, dan rekomendasi modul yang relevan.

---

# 3. MANAJEMEN CABANG & GUDANG

## 3.1. Cabang Usaha (`branches`)
Setiap tenant dapat memiliki banyak cabang operasional.

| Kolom | Tipe Data | Keterangan |
|---|---|---|
| `id` | BIGINT UNSIGNED AUTO_INCREMENT | Primary key |
| `tenant_id` | BIGINT UNSIGNED FK | Pemilik cabang |
| `branch_code` | VARCHAR(50) | Kode unik cabang per tenant (misal: "CAB-JKT-01") |
| `name` | VARCHAR(150) | Nama cabang toko |
| `branch_type` | ENUM('store', 'outlet', 'office', 'kiosk') DEFAULT 'store' | Jenis cabang |
| `phone` | VARCHAR(30) NULL | Telepon cabang |
| `email` | VARCHAR(100) NULL | Email cabang |
| `address` | TEXT NULL | Alamat fisik cabang |
| `timezone` | VARCHAR(50) DEFAULT 'Asia/Jakarta' | Zona waktu spesifik cabang |
| `is_main_branch` | BOOLEAN DEFAULT FALSE | Penanda cabang utama/kantor pusat |
| `status` | ENUM('active', 'inactive') DEFAULT 'active' | Status operasional cabang |
| `created_at`, `updated_at` | DATETIME | Timestamp |

*Index Wajib:* `UNIQUE (tenant_id, id)`, `UNIQUE (tenant_id, branch_code)`

## 3.2. Gudang Penyimpanan (`warehouses`)
* `id` BIGINT UNSIGNED AUTO_INCREMENT PK
* `tenant_id` BIGINT UNSIGNED FK
* `branch_id` BIGINT UNSIGNED NULL FK (NULL = Gudang Pusat Konsolidasi / Gudang Bersama)
* `warehouse_code` VARCHAR(50) (Kode gudang per tenant)
* `name` VARCHAR(150)
* `warehouse_type` ENUM('storage', 'sales', 'transit', 'damaged', 'other') DEFAULT 'sales'
* `address` TEXT NULL
* `is_default` BOOLEAN DEFAULT FALSE
* `status` ENUM('active', 'inactive') DEFAULT 'active'
* `created_at`, `updated_at` DATETIME

> **Aturan Gudang Pusat:** Gudang dengan `branch_id = NULL` dapat melayani transfer stok ke beberapa cabang sekaligus tanpa terikat pada satu toko fisik.

---

# 4. PENGGUNA GLOBAL & KEANGGOTAAN TENANT

Akun pengguna bersifat global di tingkat platform SalamPOS. Satu orang pengguna dapat menjadi pemilik di Tenant A, manajer di Tenant B, dan kasir di Tenant C.

### 4.1. Tabel `users` (Global Platform Account)
* `id` BIGINT UNSIGNED AUTO_INCREMENT PK
* `name` VARCHAR(150)
* `email` VARCHAR(150) UNIQUE (Identitas login utama)
* `phone` VARCHAR(30) NULL (Identitas login alternatif)
* `password` VARCHAR(255)
* `email_verified_at` DATETIME NULL
* `phone_verified_at` DATETIME NULL
* `status` ENUM('active', 'inactive', 'suspended') DEFAULT 'active'
* `last_login_at` DATETIME NULL

### 4.2. Tabel `tenant_users` (Pivot Asosiasi)
* `id` BIGINT UNSIGNED AUTO_INCREMENT PK
* `tenant_id` BIGINT UNSIGNED FK
* `user_id` BIGINT UNSIGNED FK
* `membership_status` ENUM('active', 'invited', 'inactive') DEFAULT 'active'
* `joined_at` DATETIME
* *Index Wajib:* `UNIQUE (tenant_id, user_id)`

---

# 5. ROLE-BASED ACCESS CONTROL (RBAC) BER-SCOPE

Hak akses tidak ditanam permanen (*hardcoded*) di kode program, melainkan dikonfigurasi melalui tabel RBAC.

### 5.1. Struktur RBAC
* `permissions`: Kamus master izin sistem (`products.view`, `sales.create`, `inventory.adjust`, `reports.view`, dll.).
* `roles`: Peran pengguna milik tenant (`Owner`, `Administrator`, `Manager`, `Supervisor`, `Cashier`, `Warehouse`, `Purchasing`, `Finance`).
* `role_permissions`: Pivot relasi role dan permission.

### 5.2. Penugasan Scope Akses Cabang
* `user_role_assignments`:
  * `id`, `tenant_id`, `user_id`, `role_id`, `branch_id NULL`, `assigned_by`, `created_at`.
  * Jika `branch_id = NULL`, role berlaku di seluruh tenant.
* `user_branch_access`:
  * `id`, `tenant_id`, `user_id`, `branch_id`.
  * Mengatur cabang mana saja yang dapat dibuka/dioperasikan oleh staf tersebut.

> **Prinsip Validasi:** Memiliki role `Manager` tidak otomatis membuka semua cabang. Backend selalu memvalidasi izin role DAN izin cabang pengguna yang sedang aktif.

---

# 6. SUBSCRIPTION, ENTITLEMENTS & AKTIVASI MODUL

Sistem langganan mengatur kuota dan hak akses fitur tanpa menghapus data bisnis saat masa aktif berakhir.

### 6.1. Skema Langganan SaaS
* `subscription_plans`: Master paket (`Free`, `Basic`, `Professional`, `Enterprise`).
* `plan_entitlements`: Batasan kuota paket (`max_branches`, `max_users`, `max_warehouses`, `max_products`, `max_pos_terminals`, `offline_pos_allowed`).
* `tenant_subscriptions`: Status langganan tenant aktif (`tenant_id`, `subscription_plan_id`, `start_date`, `end_date`, `status: trial/active/expired/suspended`, `billing_cycle`).

### 6.2. Manajemen Modul Dinamis
* `modules`: Master katalog modul SalamPOS (`pos`, `product`, `inventory`, `purchasing`, `finance`, `accounting`, `crm`, `omnichannel`, `restaurant`).
* `plan_modules`: Modul yang disertakan pada paket tertentu.
* `tenant_modules`: Modul yang benar-benar aktif untuk tenant bersangkutan.

---

# 7. IDENTITAS TERMINAL POS (`pos_terminals`)

Setiap perangkat komputer kasir atau tablet kasir didaftarkan untuk audit dan sinkronisasi offline.

### 7.1. Tabel `pos_terminals`
* `id` BIGINT UNSIGNED AUTO_INCREMENT PK
* `tenant_id` BIGINT UNSIGNED FK
* `branch_id` BIGINT UNSIGNED FK
* `terminal_code` VARCHAR(50) (Contoh: "POS-JKT-01")
* `terminal_name` VARCHAR(100) (Contoh: "Kasir Meja 1")
* `device_identifier` VARCHAR(150) UNIQUE (UUID unik browser / perangkat fisik)
* `status` ENUM('active', 'inactive', 'blocked') DEFAULT 'active'
* `last_sync_at` DATETIME NULL
* `registered_at` DATETIME

---

# 8. DAFTAR 19 TABEL RESMI MODUL 1

| No. | Nama Tabel | Peran & Tanggung Jawab Utama |
|---:|---|---|
| 1 | `tenants` | Master identitas entitas usaha pelanggan platform SaaS |
| 2 | `tenant_settings` | Konfigurasi preferensi bisnis fleksibel per tenant |
| 3 | `tenant_domains` | Pengaturan subdomain/domain resmi toko tenant |
| 4 | `subscription_plans` | Master paket berlangganan platform SalamPOS |
| 5 | `plan_entitlements` | Batasan fitur dan kuota pemakaian per paket langganan |
| 6 | `tenant_subscriptions` | Riwayat dan status aktif masa berlangganan tenant |
| 7 | `modules` | Master katalog modul fungsional SalamPOS |
| 8 | `plan_modules` | Pemetaan modul bawaan untuk masing-masing paket |
| 9 | `tenant_modules` | Modul yang aktif dan dapat diakses oleh tenant |
| 10 | `users` | Akun identitas global pengguna platform SalamPOS |
| 11 | `tenant_users` | Pivot keanggotaan akun pengguna di dalam tenant |
| 12 | `branches` | Master cabang operasional toko milik tenant |
| 13 | `warehouses` | Master gudang penyimpanan (cabang maupun konsolidasi pusat) |
| 14 | `permissions` | Kamus hak akses teknis granular sistem |
| 15 | `roles` | Peran pengguna yang dapat dikonfigurasi per tenant |
| 16 | `role_permissions` | Pivot relasi antara role dan daftar permission |
| 17 | `user_role_assignments` | Penugasan role ke user dengan batasan scope cabang |
| 18 | `user_branch_access` | Daftar cabang yang diizinkan untuk diakses oleh user |
| 19 | `pos_terminals` | Master perangkat kasir terdaftar untuk identifikasi & offline sync |

---

# 9. KESIMPULAN

**STATUS DOKUMEN: BASELINE DESAIN MODUL 1 RESMI DIKUNCI.**

Modul 1 menjadi benteng pertahanan isolasi data multi-tenant dan fondasi organisasi bagi seluruh modul operasional SalamPOS 2.0.
