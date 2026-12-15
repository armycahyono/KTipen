# BLUEPRINT SALAMPOS 2.0 (REVISI TERAKHIR)
## Tahap 1 — Arsitektur Sistem dan Struktur Modul

**Status:** Disetujui & Terintegrasi dengan Rekomendasi Arsitektur  
**Model aplikasi:** SaaS Multi-Tenant (Shared Database dengan Context Isolation)  
**Backend:** Laravel (Modular Monolith)  
**Database:** MySQL 8+  
**Frontend:** React, Tailwind CSS, Tabler Icons, PWA (Offline-Ready POS)  
**Target pengguna:** Berbagai jenis usaha (Retail, Grosir, F&B/Resto, Apotek, Jasa), multi-cabang, multi-gudang, dan multi-kasir.

---

# BAB I. VISI DAN KONSEP SISTEM

## 1.1. Visi SalamPOS
SalamPOS 2.0 merupakan platform Point of Sale (POS) dan pengelolaan operasional usaha (Mini ERP) berbasis SaaS yang independen (tidak terikat lisensi pihak ketiga) dan dirancang untuk skalabilitas tinggi.

Satu platform melayani banyak entitas usaha (Tenant). Setiap tenant dapat memiliki banyak cabang (*branches*), gudang (*warehouses*), pengguna (*users*), dan kasir (*cashiers*).

## 1.2. Prinsip Utama
1. **Multi-Tenant:** Banyak usaha dalam satu infrastruktur dengan isolasi data yang aman.
2. **Multi-Cabang & Multi-Gudang:** Fleksibilitas pemetaan gudang (gudang cabang, gudang pusat, gudang transit).
3. **Modular Monolith:** Seluruh modul berada dalam satu codebase Laravel terstruktur, berkomunikasi via Contract/Interface & Domain Events, siap dipecah jika skala menuntut.
4. **API-First & Headless:** Seluruh interaksi UI (Web Backoffice, POS PWA, Mobile) berkomunikasi via RESTful API.
5. **Offline Ready & Resilient:** Kasir tetap beroperasi normal saat koneksi internet terputus menggunakan local cache (IndexedDB), antrean sinkronisasi, dan Idempotency Key.
6. **Double-Entry & Ledger Principle:** Tidak ada mutasi stok atau keuangan tanpa pencatatan ledger (*audit trail* lengkap).
7. **Secure by Design:** Otentikasi berbasis token dengan klaim tenant/cabang, role-permission dinamis, dan query scope berlapis.

---

# BAB II. ARSITEKTUR TEKNOLOGI

## 2.1. Pendekatan Arsitektur: Modular Monolith
Aplikasi dibangun menggunakan modular monolith di Laravel:
- Menghindari overhead jaringan dan orkestrasi microservices.
- Transaksi database ACID antar-domain tetap terjamin.
- Batasan komunikasi antar-modul diatur melalui **Service Layer**, **Action Classes**, dan **Domain Events**.

## 2.2. Rekomendasi Stack Teknologi

| Komponen | Pilihan Teknologi | Peran & Alasan |
|---|---|---|
| **Backend** | Laravel 11+ / PHP 8.3+ | Framework inti dengan ekosistem enterprise yang matang |
| **Database** | MySQL 8.0+ | RDBMS utama (dukungan JSON, UUID v7, CTE, window functions) |
| **API Auth** | Laravel Sanctum | Token-based auth dengan penanaman klaim Tenant & Branch Context |
| **Frontend Backoffice** | React + Inertia.js / SPA REST | UI manajemen dashboard yang reaktif dan cepat |
| **POS Frontend** | React PWA + IndexedDB + Dexie.js | Kasir offline-ready, service worker, responsif |
| **Styling & Icon** | Tailwind CSS + Tabler Icons | Konsistensi antarmuka modern dan ringan |
| **Cache & Session** | Redis | Caching tenant settings, permissions, dan rate limiting |
| **Queue Worker** | Laravel Queue (Redis Driver) | Pemrosesan sinkronisasi offline, email, rekap laporan |
| **Realtime Engine** | Laravel Reverb (WebSockets) | Update stok lintas kasir, notifikasi order dapur (Kitchen Display) |
| **ID Standard** | UUID v7 / CUID2 | Time-ordered unique identifier untuk primary key & offline transactions |
| **Costing Engine** | Moving Average Cost | Standar perhitungan HPP otomatis saat barang masuk |

---

# BAB III. STRUKTUR TENANT DAN ORGANISASI

## 3.1. Resolusi Tenant & Global Account
- **Model Akun Global:** Pengguna mendaftarkan 1 email global. Satu pengguna dapat menjadi owner di Tenant A dan kasir di Tenant B.
- **Resolusi Tenant di API:**
  1. Header request `X-Tenant-ID` atau identitas subdomain `tenant.salampos.id`.
  2. Divalidasi silang terhadap token sesi pengguna saat *handshake* otentikasi.
  3. Konteks tenant (`TenantContext`) diinjeksikan sebagai singleton service di lifecycle Laravel.

## 3.2. Strategi Multi-Tenant (Shared Database)
- Semua tabel milik tenant wajib menyertakan kolom `tenant_id`.
- Setiap query Eloquent wajib mengimplementasikan **Global Scope** (`BelongsToTenant`).
- Setiap query transaksional menggunakan komposit index dengan `tenant_id` di posisi pertama: `INDEX (tenant_id, branch_id, ...)`.

---

# BAB IV. STRUKTUR FOLDER LARAVEL (MODULAR MONOLITH)

Struktur direktori dirancang tanpa dependensi liar:

```text
app/
├── Core/
│   ├── Tenancy/          # Context Manager, TenantScope, Middleware
│   ├── Auth/             # Global Auth, Token Manager
│   ├── Events/           # Domain Event Bus
│   └── Exceptions/
├── Shared/
│   ├── Traits/           # BelongsToTenant, HasUuid
│   ├── Contracts/        # Interfaces antar modul
│   └── ValueObjects/     # Money, Quantity, UOM
Modules/
├── SaaS/                 # Tenant Management, Billing, Plans, Invoices
├── Core/
│   ├── Organization/     # Tenant Profile, Branches, Warehouses
│   ├── UserAccess/       # Users, Roles, Permissions, Branch Assignments
│   └── Settings/         # General, Receipts, Taxes, Audit Logs
├── Product/              # Products, Variants, Units (UOM), Pricing
├── POS/                  # Cashier Shift, Cart, Sale Transactions, Receipts
├── Inventory/            # Stock Balances, Stock Movements (Ledger), Transfers, Opname
├── Purchasing/           # PO, Goods Receipt, Purchase Invoices, Supplier Payments
├── Contact/              # Customers, Suppliers, Customer Groups, Receivables/Payables
├── Finance/              # Cash Accounts, Expense, Account Transfers, Financial Transactions
└── Report/               # Sales, Profit/Loss, Stock Valuation, Cashier Shift Reports
```

---

# BAB V. ATURAN KOMUNIKASI DAN INTEGRITAS BISNIS

1. **Komunikasi Antar-Modul via Event & Contract:**
   - Modul POS tidak boleh langsung meng-update tabel saldo stok secara mentah.
   - Modul POS menembak event `SaleCompleted` -> Modul `Inventory` mengeksekusi `DeductStockAction` -> mencatat mutasi di `stock_movements`.
2. **Kekebalan Mutasi (Immutability):**
   - Transaksi yang sudah status `completed` tidak boleh diubah nilainya atau di-hard-delete.
   - Koreksi dilakukan melalui transaksi pembalik (*reversal* / retur / adjustment) yang mencatat histori baru.
3. **Idempotency Sinkronisasi POS Offline:**
   - Transaksi kasir offline menghasilkan `transaction_uuid` di browser kasir.
   - Saat online kembali, data dipush ke API. Jika terjadi *network retry*, backend memeriksa keunikan `idempotency_key` / `uuid` agar tidak terjadi pencatatan dobel.
4. **Multi-Satuan (UOM):**
   - Stok fisik selalu dikonversi dan disimpan dalam **Base Unit** (Satuan Terkecil). Satuan bertingkat (Dus/Lusin) dikonversi otomatis menggunakan `conversion_factor`.
5. **Moving Average Costing (HPP):**
   - Setiap penerimaan barang (`goods_receipts`) menghitung ulang HPP rata-rata produk yang bersangkutan.
