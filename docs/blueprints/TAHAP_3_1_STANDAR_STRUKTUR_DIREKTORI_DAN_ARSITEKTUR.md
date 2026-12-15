# SALAMPOS 2.0
## TAHAP 3.1 — STANDAR STRUKTUR DIREKTORI DAN ARSITEKTUR FRONTEND-BACKEND

**Status:** DISETUJUI & DIKUNCI — MASTER BASELINE TAHAP 3.1  
**Backend:** Laravel 13 + PHP 8.3+  
**Frontend:** React + TypeScript + Vite  
**UI System:** Tailwind CSS + shadcn/ui + Lucide Icons  
**State Management:** Zustand (Client State) + TanStack Query (Server State)  
**Offline Engine:** IndexedDB + Dexie.js + Workbox (PWA)  
**Arsitektur:** Modular Monolith, API-first (/api/v1)  
**Database:** MySQL (203 Tabel Kanonikal)  
**Cache dan Queue:** Redis  

---

# 1. Prinsip Arsitektur

SalamPOS 2.0 menggunakan pendekatan Modular Monolith.

Artinya:
- Aplikasi tetap satu kesatuan.
- Database utama tetap satu (`salampos_db`).
- Setiap modul memiliki tanggung jawab bisnis sendiri.
- Modul tidak boleh sembarangan mengakses atau mengubah data milik modul lain.
- Komunikasi antarmodul dilakukan melalui kontrak layanan, event, dan mekanisme yang ditentukan.
- Arsitektur harus memungkinkan modul dikembangkan atau dipisahkan pada masa depan tanpa harus membangun ulang seluruh aplikasi.

Tidak menggunakan microservices pada tahap awal.

## 1.1 Prinsip utama

1. API-first: frontend berkomunikasi dengan backend melalui REST API (/api/v1).
2. Tenant-aware: seluruh operasi data harus memperhatikan konteks tenant.
3. Module ownership: setiap tabel memiliki satu modul pemilik resmi dari 203 tabel kanonis.
4. Separation of concerns: UI, controller, business logic, dan database dipisahkan.
5. Transaction safety: operasi bisnis penting harus menggunakan transaksi database (ACID).
6. Offline-first untuk POS: transaksi kasir dapat berjalan tanpa koneksi internet.
7. Event-driven: proses lintas modul dan pekerjaan asinkron menggunakan event dan transactional outbox.
8. Reusable UI: komponen antarmuka digunakan bersama (shadcn/ui).
9. Security by design: autentikasi, otorisasi, validasi tenant, dan audit menjadi bagian dari fondasi.

---

# 2. Struktur Direktori Utama

Direktori utama menggunakan satu repository (Monorepo) dengan backend Laravel dan frontend React.

```text
salampos/
│
├── app/
│   ├── Core/                           <-- Fondasi teknis bersama
│   ├── Modules/                        <-- 11 Bounded Context Modul Bisnis
│   ├── Providers/
│   └── Exceptions/
│
├── bootstrap/
├── config/
├── database/
│   ├── factories/
│   └── seeders/
│
├── docs/
│   ├── blueprints/                     <-- Dokumen arsitektur yang telah disepakati
│   ├── architecture/
│   ├── api/
│   ├── database/
│   └── implementation/
│
├── frontend/                           <-- Aplikasi React + TypeScript + Vite + PWA
│
├── public/
├── resources/
├── routes/
│
├── storage/
├── tests/
│
├── artisan
├── composer.json
├── package.json
├── vite.config.ts
└── README.md
```

Catatan:
- `app/Core` berisi fondasi teknis bersama.
- `app/Modules` berisi 11 modul bisnis.
- `frontend` berisi aplikasi React.
- `docs/blueprints` menyimpan dokumen arsitektur yang telah disepakati.
- `database/factories` dan `database/seeders` berisi fasilitas pengujian serta data awal.
- `routes` hanya berisi route aplikasi yang bersifat global atau pengarah ke route modul.

---

# 3. Struktur Backend Laravel

## 3.1 Core

Core bukan modul bisnis. Core menyediakan kemampuan teknis bersama yang digunakan oleh semua modul.

```text
app/Core/
│
├── Tenancy/
│   ├── TenantContext.php
│   ├── TenantResolver.php
│   └── TenantScope.php
│
├── Authorization/
│   ├── PermissionService.php
│   └── AccessContext.php
│
├── Database/
│   └── TransactionManager.php
│
├── Events/
│   ├── EventEnvelope.php
│   └── EventDispatcher.php
│
├── Outbox/
│   ├── OutboxService.php
│   └── OutboxPublisher.php
│
├── Api/
│   ├── ApiResponse.php
│   └── ApiExceptionHandler.php
│
├── Audit/
│   └── AuditService.php
│
├── Support/
│   ├── Enums/
│   ├── Exceptions/
│   └── Helpers/
│
└── Contracts/
```

### Tanggung jawab Core

**Tenancy**
- Mengidentifikasi tenant aktif.
- Menyediakan konteks tenant.
- Membantu memastikan data tidak menyeberang tenant.

**Authorization**
- Mengelola pemeriksaan permission.
- Memeriksa akses tenant dan cabang.

**Events dan Outbox**
- Menyediakan standar event.
- Menyimpan event secara transaksional.
- Mengirim event setelah transaksi berhasil commit.

**Audit**
- Menyediakan mekanisme pencatatan aktivitas penting.

**API**
- Menstandarkan format respons dan penanganan kesalahan.

Core tidak boleh menjadi tempat menampung seluruh business logic aplikasi.

## 3.2 Struktur 11 Modul Bisnis

Gunakan nama direktori dan namespace konsisten.

```text
app/Modules/
│
├── SaaS/                               <-- MODUL 1  (19 Tabel)
├── Catalog/                            <-- MODUL 2  (19 Tabel)
├── Sales/                              <-- MODUL 3  (24 Tabel)
├── Inventory/                          <-- MODUL 4  (18 Tabel)
├── Procurement/                        <-- MODUL 5  (23 Tabel)
├── Finance/                            <-- MODUL 6  (24 Tabel)
├── CRM/                                <-- MODUL 7  (14 Tabel)
├── Omnichannel/                        <-- MODUL 8  (19 Tabel)
├── Tax/                                <-- MODUL 9  (11 Tabel)
├── Reporting/                          <-- MODUL 10 (16 Tabel)
└── Platform/                           <-- MODUL 11 (16 Tabel)
```

Pemetaan nama dan kode kanonis:

| No. | Kode Modul | Nama Modul | Nama Direktori | Jumlah Tabel |
|---|---|---|---|:---:|
| 1 | M1 | SaaS, Tenant & Access | `SaaS` | 19 |
| 2 | M2 | Product & Catalog | `Catalog` | 19 |
| 3 | M3 | POS, Sales & Payment | `Sales` | 24 |
| 4 | M4 | Inventory & Stock | `Inventory` | 18 |
| 5 | M5 | Procurement & Supplier | `Procurement` | 23 |
| 6 | M6 | Finance & Accounting | `Finance` | 24 |
| 7 | M7 | Customer & CRM | `CRM` | 14 |
| 8 | M8 | Omnichannel & Store | `Omnichannel` | 19 |
| 9 | M9 | Tax & Calculation | `Tax` | 11 |
| 10 | M10 | Reports & Analytics | `Reporting` | 16 |
| 11 | M11 | Notifications, Audit & Workflow | `Platform` | 16 |
| **Total** | | | | **203 Tabel** |

## 3.3 Struktur Internal Setiap Modul

Setiap modul mengikuti pola standar berikut:

```text
app/Modules/<ModuleName>/
│
├── Application/
│   ├── Actions/
│   ├── DTOs/
│   ├── Services/
│   └── Queries/
│
├── Domain/
│   ├── Models/
│   ├── Enums/
│   ├── Events/
│   ├── Exceptions/
│   ├── Rules/
│   └── Contracts/
│
├── Infrastructure/
│   ├── Persistence/
│   ├── Integrations/
│   └── Listeners/
│
├── Http/
│   ├── Controllers/
│   ├── Requests/
│   ├── Resources/
│   └── Middleware/
│
├── Database/
│   ├── Migrations/
│   ├── Seeders/
│   └── Factories/
│
├── Providers/
│   └── <ModuleName>ServiceProvider.php
│
├── Routes/
│   └── api.php
│
└── Tests/
```

### Pembagian Tanggung Jawab

| Bagian | Tanggung Jawab |
|---|---|
| **Domain** | Aturan dan konsep bisnis murni, entity models, domain events, domain contracts |
| **Application** | Use case, alur pekerjaan (*command handlers*), DTOs, application services |
| **Infrastructure** | Implementasi persistensi database, integrasi eksternal, event listeners |
| **Http** | Controller, form request validation, API resource responses |
| **Database** | Migration tabel milik modul, data seeders, testing factories |
| **Providers** | Registrasi dependency injection (IoC) dan boot modul |
| **Routes** | Definisi endpoint API modul (otomatis diprefix `/api/v1/<modul>`) |
| **Tests** | Pengujian unit dan feature lokal modul |

### Aturan Penting

- Controller tidak boleh berisi business logic kompleks.
- Model tidak boleh menjadi tempat seluruh proses bisnis.
- Business logic ditempatkan dalam Application Service atau Action.
- Validasi HTTP ditempatkan pada Form Request.
- Respons API menggunakan API Resource.
- Query laporan kompleks ditempatkan pada Query Service.
- Integrasi antarmodul menggunakan kontrak yang jelas.
- Repository pattern tidak wajib untuk semua model. Gunakan ketika memang memberikan manfaat abstraksi.
- Hindari membuat terlalu banyak lapisan yang hanya meneruskan pemanggilan tanpa menambah fungsi.

---

# 4. Standar Kepemilikan Modul dan Database

Setiap tabel dari 203 tabel yang sudah disepakati harus mempunyai satu pemilik resmi.

| Modul | Kepemilikan Utama |
|---|---|
| **SaaS** | Tenant, user, branch, warehouse, role, subscription (19 tabel) |
| **Catalog** | Product, variant, barcode, unit, price list (19 tabel) |
| **Sales** | Sales, sale items, payments, cashier shifts (24 tabel) |
| **Inventory** | Stock, inventory movements, reservations, transfers (18 tabel) |
| **Procurement** | Supplier, PO, GRN, supplier invoice (23 tabel) |
| **Finance** | Cash/bank ledger, receivables, payables, accounting (24 tabel) |
| **CRM** | Customer, loyalty, customer activities (14 tabel) |
| **Omnichannel** | Store, cart, order, fulfillment, marketplace (19 tabel) |
| **Tax** | Tax rules, discount rules, calculation rules (11 tabel) |
| **Reporting** | Dashboard, reports, analytics (16 tabel) |
| **Platform** | Audit, workflow, notifications, outbox, integrations (16 tabel) |

### Aturan Database

1. Setiap tabel bisnis mengikuti kepemilikan modul.
2. Migration disimpan di direktori modul pemilik (`app/Modules/<ModuleName>/Database/Migrations/`).
3. Modul lain tidak boleh mengubah tabel milik modul tersebut secara langsung.
4. Hubungan antarmodul menggunakan foreign key sesuai blueprint dan kontrak layanan.
5. Operasi lintas modul yang harus atomik dilakukan melalui layanan yang terkoordinasi dalam satu transaksi database.
6. Operasi asinkron menggunakan event dan transactional outbox.
7. Tidak boleh membuat tabel bisnis baru tanpa persetujuan perubahan master registry 203 tabel.

---

# 5. Struktur Frontend React

Frontend menggunakan React + TypeScript + Vite.

```text
frontend/
│
├── public/
│
├── src/
│   ├── app/
│   │   ├── router/
│   │   ├── providers/
│   │   ├── layouts/
│   │   └── config/
│   │
│   ├── components/
│   │   ├── ui/
│   │   ├── forms/
│   │   ├── tables/
│   │   ├── dialogs/
│   │   └── feedback/
│   │
│   ├── features/
│   │   ├── saas/
│   │   ├── catalog/
│   │   ├── sales/
│   │   ├── inventory/
│   │   ├── procurement/
│   │   ├── finance/
│   │   ├── crm/
│   │   ├── omnichannel/
│   │   ├── tax/
│   │   ├── reporting/
│   │   └── platform/
│   │
│   ├── services/
│   │   ├── api/
│   │   ├── auth/
│   │   └── storage/
│   │
│   ├── stores/
│   ├── hooks/
│   ├── lib/
│   ├── types/
│   ├── offline/
│   ├── styles/
│   └── main.tsx
│
├── index.html
├── package.json
├── tsconfig.json
└── vite.config.ts
```

## 5.1 Komponen UI Bersama

Menggunakan:
- Tailwind CSS
- shadcn/ui
- Lucide Icons

Komponen bersama ditempatkan dalam `components/ui`.
Komponen bisnis yang hanya digunakan oleh satu modul ditempatkan dalam direktori `features` modul tersebut.

Contoh:
- DataTable umum → `components/tables`
- ProductSelector → `features/sales`
- StockMovementForm → `features/inventory`
- PaymentDialog → `features/sales`

## 5.2 Pengelolaan State

| Teknologi | Penggunaan |
|---|---|
| **Zustand** | State global aplikasi (keranjang kasir, shift aktif, active branch/tenant) |
| **TanStack Query** | Data API dan server cache (query, prefetch, invalidasi) |
| **React State** | State lokal komponen (toggle modal, tab aktif, local input) |
| **IndexedDB + Dexie.js** | Data lokal katalog produk dan antrean transaksi offline |

---

# 6. Standar Layout Aplikasi

SalamPOS menggunakan satu sistem desain dengan tiga tata letak (*layout*):

## 6.1 Admin Layout
Untuk: Owner, Administrator tenant, Manager, Staf administrasi.  
Karakteristik:
- Sidebar desktop navigatif.
- Header dengan pemilih tenant dan cabang aktif.
- Dashboard analitik widget.
- Tabel data dinamis dengan filter canggih.
- Form modal dan slide-over panel.
- Navigasi berdasarkan RBAC permissions.

## 6.2 POS Layout
Untuk: Kasir toko fisik.  
Karakteristik:
- Tampilan khusus transaksi retail/F&B.
- Tombol besar, ramah sentuhan (*touch-friendly*), dan mendukung keyboard shortcuts.
- Kolom barcode scanner super cepat.
- Keranjang belanja selalu terlihat di samping kanan.
- Dialog pembayaran cepat (Tender, Pas, Kartu, QRIS, Split Payment).
- Indikator status koneksi (Online/Offline) dan antrean sinkronisasi.

## 6.3 Mobile Layout
Untuk: Akses smartphone oleh Owner/Supervisor di lapangan.  
Karakteristik:
- Navigasi sederhana bottom navigation bar.
- Form ramah layar kecil.
- PWA responsif.

---

# 7. Arsitektur Komunikasi Frontend dan Backend

Frontend tidak boleh mengakses database secara langsung. Seluruh komunikasi melalui REST API.

```text
React Frontend
      │
      ▼
API Client (Axios / TanStack Query)
      │
      ▼
Laravel 13 API
      │
      ▼
Middleware Pipeline:
  ├── Authenticate (Sanctum)
  ├── IdentifyTenant
  ├── EnforceBranchScope
  ├── AuthorizePermission
  └── ValidateRequest
      │
      ▼
Module Controller
      │
      ▼
Application Service
      │
      ▼
Domain / Infrastructure
      │
      ▼
MySQL (salampos_db)
```

Standar endpoint:
```text
/api/v1/...
```

Autentikasi menggunakan Laravel Sanctum. Format respons mematuhi RFC 7807 jika terjadi kesalahan (*Problem Details for HTTP APIs*).

---

# 8. Standar Multi-Tenancy di Frontend dan Backend

1. Tenant aktif harus diverifikasi pada backend.
2. Cabang aktif harus diverifikasi terhadap hak akses pengguna di `user_branch_access`.
3. Backend tidak mempercayai `tenant_id` dari request body pengguna biasa; `tenant_id` disematkan otomatis dari `TenantContext`.
4. Semua query tenant-owned dibatasi oleh Global Scope `TenantScope`.
5. Background queue jobs membawa `tenant_id` dan `branch_id` di payload.
6. Perpindahan tenant membersihkan seluruh cache lokal TanStack Query dan Zustand.

---

# 9. Standar POS Offline

Komponen:
- React PWA
- IndexedDB + Dexie.js
- Workbox Service Worker
- Local Transaction Queue (UUID v7)
- Background Sync Engine

Alur:
1. Kasir input transaksi -> Simpan di Dexie.js -> Cetak struk lokal.
2. Jika online: langsung dikirim ke `/api/v1/sales/sync`.
3. Jika offline: transaksi masuk antrean `pending_sync`.
4. Saat online pulih: Sync engine mengirimkan batch transaksi secara idempotent.

---

# 10. Standar Integrasi dan Event

| Kebutuhan | Mekanisme |
|---|---|
| **Operasi yang harus atomik** | Application Service dan DB Transaction |
| **Komunikasi internal langsung** | Contract / Service Interface |
| **Pekerjaan asinkron** | Domain Event + Transactional Outbox (`integration_outbox`) |

---

# 11. Standar Tampilan dan Identitas Produk

- **Nama Aplikasi:** `SalamPOS`
- **Versi Produk:** `2.0`
- **Nama Teknis Proyek:** `salampos`
- **Database:** `salampos_db`
- **API Prefix:** `/api/v1`

---

# 12. Aturan Pengembangan untuk Coding Agent

1. Membaca blueprint arsitektur sebelum mengubah kode.
2. Tidak mengubah 203 tabel kanonis tanpa persetujuan.
3. Tidak membuat modul baru di luar 11 modul tanpa persetujuan.
4. Tidak memindahkan kepemilikan tabel antarmodul.
5. Tidak menempatkan business logic kompleks di Controller.
6. Tidak membuat query lintas tenant tanpa pembatasan tenant.
7. Tidak mengubah data modul lain secara langsung.
8. Menggunakan standar API yang telah ditetapkan (`/api/v1`).
9. Menggunakan transaksi database untuk operasi bisnis yang membutuhkan atomicity.
10. Menggunakan transactional outbox untuk event asinkron.
11. Tidak menghapus transaksi yang sudah diposting.
12. Mengutamakan komponen UI bersama.
13. Tidak membuat duplikasi fitur atau tabel yang sudah tersedia.
14. Melaporkan file yang dibuat/diubah dan alasan perubahan.
15. Tidak menjalankan migrasi produksi tanpa persetujuan.

---

# 13. Keputusan Implementasi Resmi (Final Decisions)

1. **Modularisasi Laravel:** Menggunakan **Modularisasi Internal Murni** berbasis namespace (`App\Modules\<ModuleName>\`) dan Service Provider (`ModularMonolithServiceProvider`), tanpa dependensi paket `nwidart/laravel-modules`.
2. **Deployment Frontend:** Monorepo. Pada tahap awal, build frontend React disajikan dari domain/host yang sama dengan backend (atau via proxy Vite saat development).
3. **Repository:** **Satu Repository (Monorepo)** di `c:\laragon\www\SalamPOS` dengan folder backend di `app/` dan frontend di `frontend/`.
