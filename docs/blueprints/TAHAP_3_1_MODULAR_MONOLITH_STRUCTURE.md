# SALAMPOS 2.0 — TECHNICAL IMPLEMENTATION BLUEPRINT
# TAHAP 3.1: FINAL LARAVEL DIRECTORY STRUCTURE & MODULAR MONOLITH BLUEPRINT

**Proyek:** SalamPOS 2.0  
**Status:** DIKUNCI — MASTER BASELINE STRUKTUR SISTEM (TAHAP 3.1)  
**Versi:** 1.0  
**Target Pengguna Dokumen:** AI Coding Agent & Software Engineering Team  
**Teknologi Utama:**  
- **Backend:** Laravel 13.x, PHP 8.3+, MySQL 8.4+, Redis 7.x  
- **Frontend POS & Backoffice:** React, TypeScript, Vite  
- **UI System:** Tailwind CSS + shadcn/ui  
- **State Management:** Zustand  
- **API & Cache:** TanStack Query (React Query)  
- **Offline Storage:** IndexedDB + Dexie.js  
- **PWA Engine:** Workbox  
- **Pola Arsitektur:** Modular Monolith, API-first (REST RFC 7807), Offline-First PWA

---

# 1. PRINSIP STRUKTUR APLIKASI & PEMISAHAN KEPENTINGAN

Untuk memastikan sistem skala enterprise tetap mudah dirawat, bebas dari regresi, dan dapat dikerjakan secara paralel oleh beberapa agen coding maupun developer, arsitektur SalamPOS 2.0 menganut 5 aturan mutlak:

1. **Strict Bounded Context:**  
   Setiap modul adalah unit bisnis mandiri. Modul A dilarang melakukan query langsung (`SELECT`, `INSERT`, `UPDATE`, `DELETE`) ke tabel database yang dimiliki secara eksklusif oleh Modul B.
2. **Contract-Driven Communication:**  
   Komunikasi langsung antar-modul hanya diizinkan melalui **Service Interface (Contract)** yang didefinisikan di direktori `Contracts/` modul penyedia.
3. **Event-Driven Decoupling via Transactional Outbox:**  
   Dampak transaksi yang tidak memerlukan konsistensi seketika (seperti pembentukan jurnal akuntansi, agregasi analitik, pengiriman struk WhatsApp/Email) dikomunikasikan secara asinkron melalui **Domain Events** yang dicatat ke `integration_outbox`.
4. **Pemisahan Tabel Bisnis vs Infrastruktur Framework:**  
   Master Table Registry 203 tabel adalah milik data bisnis murni. Tabel bawaan Laravel (`migrations`, `personal_access_tokens`, `failed_jobs`, `cache`, `sessions`) adalah tabel infrastruktur framework dan tidak boleh disalahgunakan untuk menyimpan data bisnis.
5. **Single Repository, Dedicated Frontend Workspace:**  
   Kode backend Laravel dan frontend React PWA berada dalam satu repositori kerja (*Monorepo*), tetapi terpisah secara fisik dalam direktori mandiri (`frontend-pwa/` dan `app/`).

---

# 2. POHON STRUKTUR FOLDER LARAVEL 11 UTAMA

Berikut adalah susunan direktori root backend SalamPOS 2.0:

```text
c:\laragon\www\SalamPOS\
├── app/
│   ├── Core/                           <-- Fondasi Lintas Modul & Infrastruktur Global
│   │   ├── Context/                    <-- TenantContext, BranchContext, DeviceContext (Singleton)
│   │   ├── Contracts/                  <-- Interface universal dasar (BaseRepository, BaseDTO)
│   │   ├── Exceptions/                 <-- Exception Handler global & format RFC 7807
│   │   ├── Http/
│   │   │   ├── Middleware/             <-- IdentifyTenant, EnforceBranchScope, RequireActiveModule
│   │   │   └── Responses/              <-- ApiResponse, ApiErrorResponse, PaginatedResponse
│   │   ├── Scopes/                     <-- Global Scope: TenantScope, BranchScope
│   │   ├── Support/                    <-- Helpers matematika keuangan, string formatters
│   │   └── Traits/                     <-- BelongsToTenant, BelongsToBranch, GeneratesUuidV7, HasAuditTrail
│   │
│   ├── Modules/                        <-- 11 Bounded Context Modul Bisnis SalamPOS 2.0
│   │   ├── TenancyAndAccess/           <-- MODUL 1  (19 Tabel Kanonikal)
│   │   ├── ProductCatalog/             <-- MODUL 2  (19 Tabel Kanonikal)
│   │   ├── SalesAndPos/                <-- MODUL 3  (24 Tabel Kanonikal)
│   │   ├── InventoryAndCosting/        <-- MODUL 4  (18 Tabel Kanonikal)
│   │   ├── Procurement/                <-- MODUL 5  (23 Tabel Kanonikal)
│   │   ├── FinanceAndAccounting/       <-- MODUL 6  (24 Tabel Kanonikal)
│   │   ├── CustomerCrm/                <-- MODUL 7  (14 Tabel Kanonikal)
│   │   ├── OmnichannelStore/           <-- MODUL 8  (19 Tabel Kanonikal)
│   │   ├── TaxAndCalculation/          <-- MODUL 9  (11 Tabel Kanonikal)
│   │   ├── ReportingAndAnalytics/      <-- MODUL 10 (16 Tabel Kanonikal)
│   │   └── SharedInfrastructure/       <-- MODUL 11 (16 Tabel Kanonikal)
│   │
│   └── Providers/
│       ├── AppServiceProvider.php
│       └── ModularMonolithServiceProvider.php  <-- Master Orchestrator Pemuat 11 Modul
│
├── bootstrap/
│   ├── app.php                         <-- Konfigurasi Middleware & Routing Laravel 11
│   └── providers.php                   <-- Registrasi Service Providers
│
├── config/
│   ├── app.php
│   ├── auth.php                        <-- Konfigurasi Guard & Provider Sanctum
│   ├── database.php                    <-- Koneksi MySQL 8 & Redis
│   ├── modules.php                     <-- Manifest & Fitur Modul Dinamis
│   ├── outbox.php                      <-- Konfigurasi Worker Transactional Outbox
│   ├── sanctum.php
│   └── tenancy.php                     <-- Konfigurasi Subdomain & Header Isolation
│
├── database/
│   ├── migrations/                     <-- 203 Migration terbagi dalam 12 Batch Terstruktur
│   │   ├── 01_tenancy/                 <-- 19 Migration Modul 1
│   │   ├── 02_infrastructure/          <-- 16 Migration Modul 11
│   │   ├── 03_product/                 <-- 19 Migration Modul 2
│   │   ├── 04_crm/                     <-- 14 Migration Modul 7
│   │   ├── 05_tax/                     <-- 11 Migration Modul 9
│   │   ├── 06_inventory/               <-- 18 Migration Modul 4
│   │   ├── 07_procurement/             <-- 23 Migration Modul 5
│   │   ├── 08_sales/                   <-- 24 Migration Modul 3
│   │   ├── 09_omnichannel/             <-- 19 Migration Modul 8
│   │   ├── 10_finance/                 <-- 24 Migration Modul 6
│   │   ├── 11_reporting/               <-- 16 Migration Modul 10
│   │   └── 12_cross_module_fks/        <-- Migrasi Penutup Foreign Key Lintas Modul
│   ├── seeders/
│   │   ├── DatabaseSeeder.php
│   │   ├── MasterPermissionSeeder.php
│   │   ├── StandardRoleSeeder.php
│   │   ├── CurrencySeeder.php
│   │   └── StandardChartOfAccountsSeeder.php
│   └── factories/                      <-- Model Factories untuk Unit/Feature Testing
│
├── docs/blueprints/                    <-- SINGLE SOURCE OF TRUTH (Seluruh File Blueprint Markdown)
│
├── frontend-pwa/                       <-- Single Page Application React 18+ (POS & Backoffice)
│
├── public/                             <-- Public Assets & Entrypoint index.php
├── resources/views/                    <-- Template Email Blade & Cetak PDF Formal
├── routes/
│   ├── api.php                         <-- Pintu gerbang API global
│   ├── console.php                     <-- Artisan scheduled tasks & outbox daemon
│   └── web.php
├── storage/
│   ├── app/private/                    <-- File ekspor Excel/CSV terenkripsi sementara
│   └── logs/
└── tests/
    ├── Feature/                        <-- End-to-End API Integration Tests per Modul
    └── Unit/                           <-- Mathematical & Business Rule Unit Tests
```

---

# 3. ANATOMI STANDAR SATU MODUL (INTERNAL DIRECTORY SPECIFICATION)

Setiap modul di bawah `app/Modules/<ModuleName>/` wajib mengikuti pola struktur yang identik:

```text
app/Modules/<ModuleName>/
│
├── Contracts/                          <-- INTERFACE PUBLIK (Hanya bagian ini yang boleh di-import modul lain)
│   ├── <Domain>ServiceInterface.php
│   └── <Domain>QueryInterface.php
│
├── Controllers/                        <-- Adapter HTTP / Presentation Layer
│   ├── Api/V2/                         <-- REST API Controllers
│   │   └── ...Controller.php
│   └── Web/                            <-- Controller jika ada rendering web/admin khusus
│
├── DTOs/                               <-- Data Transfer Objects (Type-safe input & output)
│   ├── Requests/                       <-- DTO untuk data masuk dari Controller
│   ├── Responses/                      <-- DTO untuk penyajian data
│   └── Events/                         <-- DTO payload Domain Events
│
├── Events/                             <-- Domain Events yang dipancarkan modul ini
│   └── ...Event.php                    <-- (misal: SalePostedEvent, GoodsReceiptPostedEvent)
│
├── Listeners/                          <-- Event Listener yang mengonsumsi event modul lain
│   └── ...Listener.php                 <-- (misal: RecordJournalOnSalePosted)
│
├── Jobs/                               <-- Asynchronous Background Jobs
│   └── ...Job.php                      <-- (misal: GenerateDailyAnalyticsJob)
│
├── Models/                             <-- Eloquent Models (Protected by BelongsToTenant)
│   └── ...php                          <-- (Entity representasi tabel database)
│
├── Policies/                           <-- Otorisasi hak akses granular (Laravel Policy)
│   └── ...Policy.php
│
├── Providers/                          <-- Registrasi internal modul
│   ├── <ModuleName>ServiceProvider.php <-- Master provider modul (Binding IoC, routes, events)
│   └── RouteServiceProvider.php        <-- Pendaftaran route API modul
│
├── Repositories/                       <-- Abstraksi kueri database kompleks (Opsional/Sesuai Kebutuhan)
│   ├── Contracts/
│   └── Eloquent/
│
├── Routes/                             <-- Berkas rute khusus modul ini
│   └── api.php                         <-- Otomatis diprefix dengan `/api/v2/<module-name>`
│
├── Services/                           <-- BUSINESS LOGIC UTAMA (Domain Services & Action Classes)
│   ├── <Domain>Service.php             <-- Implementasi dari Interface publik
│   └── Actions/                        <-- Single Responsibility Action Classes (misal: CalculateTaxAction)
│
└── Tests/                              <-- Pengujian otomatis lokal modul
    ├── Feature/
    └── Unit/
```

---

# 4. PENEMPATAN ELEMEN ARSITEKTUR KHUSUS

Untuk mencegah kebingungan saat coding, tabel berikut menentukan letak pasti setiap jenis komponen:

| Komponen Arsitektur | Lokasi Direktori | Aturan Akses & Keterangan |
|---|---|---|
| **Eloquent Models** | `app/Modules/<Modul>/Models/` | Wajib menyematkan trait `BelongsToTenant`. **DILARANG** di-import langsung oleh Controller modul lain. |
| **Service Interfaces** | `app/Modules/<Modul>/Contracts/` | **PUBLIC**. Ini adalah satu-satunya jembatan pemanggilan sinkron yang diizinkan lintas modul. |
| **Service Implementations** | `app/Modules/<Modul>/Services/` | **INTERNAL**. Berisi logika bisnis murni, mutasi database, dan kalkulasi. Dibind ke Interface di Service Provider. |
| **REST API Controllers** | `app/Modules/<Modul>/Controllers/Api/V2/` | Bertanggung jawab memvalidasi request HTTP, mengemas DTO, memanggil Service, dan mereturn `ApiResponse`. |
| **Data Transfer Objects (DTO)**| `app/Modules/<Modul>/DTOs/` | Wajib type-hinting penuh, immutability (`readonly`), dan memiliki helper method `fromRequest()` & `toArray()`. |
| **Domain Events** | `app/Modules/<Modul>/Events/` | Mewakili peristiwa masa lalu yang sah (`<Entity><VerbPast>Event`). Membawa DTO data, `tenant_id`, dan timestamp. |
| **Event Listeners** | `app/Modules/<Modul>/Listeners/` | Menangani efek samping di modul konsumen. Dijalankan via Redis Queue Worker (`ShouldQueue`). |
| **Background Jobs** | `app/Modules/<Modul>/Jobs/` | Pekerjaan asinkron berat (misal: rekap analitik harian, pengiriman WhatsApp, export CSV besar). |
| **Policies** | `app/Modules/<Modul>/Policies/` | Memeriksa izin pengguna (`permissions`) terhadap operasi dokumen (create, view, void, approve). |
| **Module Providers** | `app/Modules/<Modul>/Providers/` | Mendaftarkan route, singleton service binding, listener event, dan observer model modul bersangkutan. |

---

# 5. ATURAN BATAS AKSES ANTARMODUL (BOUNDED CONTEXT ACCESS RULES)

```text
┌────────────────────────────────────────────────────────────────────────┐
│                      MATRIKS IZIN PANGGILAN ANTARMODUL                 │
├────────────────────────────────┬───────────────────────────────────────┤
│ Modul Pemanggil (Consumer)     │ Modul Penyedia (Provider) yang Boleh  │
├────────────────────────────────┼───────────────────────────────────────┤
│ Modul 3 (Sales & POS)          │ M1 (Access), M2 (Pricing), M4 (Stock),│
│                                │ M7 (CRM Limit), M9 (Tax Engine), M11  │
├────────────────────────────────┼───────────────────────────────────────┤
│ Modul 5 (Procurement)          │ M1, M2 (Product), M4 (Receipt Stock), │
│                                │ M9 (Purchase Tax), M11 (Workflow)     │
├────────────────────────────────┼───────────────────────────────────────┤
│ Modul 8 (Omnichannel)          │ M1, M2 (Catalog), M3 (Create Sale),   │
│                                │ M4 (Reservation), M7 (Customer), M9   │
├────────────────────────────────┼───────────────────────────────────────┤
│ Modul 6 (Finance & Accounting) │ Mengonsumsi Event Asinkron M3, M5, M7 │
│                                │ (Tidak memanggil sinkron transaksi)   │
├────────────────────────────────┼───────────────────────────────────────┤
│ Modul 10 (Reporting CQRS)      │ Read-Only ke Proyeksi Analitik & View │
├────────────────────────────────┼───────────────────────────────────────┤
│ Modul 11 (Shared Services)     │ Menerima panggilan horizontal seluruh │
│                                │ modul (Audit, Log, Outbox, Notif)     │
└────────────────────────────────┴───────────────────────────────────────┘
```

### Larangan Keras Antarmodul:
1. **Dilarang Direct Cross-Module Model Query:** Modul 3 dilarang menulis `\App\Modules\InventoryAndCosting\Models\InventoryBalance::where(...)`. Mutasi stok wajib memanggil `InventoryServiceInterface::deductStockForSale(...)`.
2. **Dilarang Cross-Module Database Transaction Coupling:** Transaksi database (`DB::transaction`) di Modul 3 dilarang membungkus proses akuntansi Modul 6. Modul 3 selesai saat faktur kasir terbit; pencatatan jurnal akuntansi terjadi secara asinkron via event `sale.posted`.

---

# 6. PENEMPATAN FRONTEND REACT PWA & KODE POS OFFLINE

Aplikasi antarmuka kasir dan backoffice dibangun di bawah direktori `frontend-pwa/` sebagai proyek mandiri berbasis Vite:

```text
frontend-pwa/
├── public/
│   ├── favicon.ico
│   ├── manifest.json                   <-- Web App Manifest (PWA Installable)
│   └── sw.js                           <-- Service Worker (Asset Caching & Network Fallback)
│
├── src/
│   ├── core/                           <-- FONDASI KODE POS OFFLINE & INFRASTRUKTUR
│   │   ├── api/
│   │   │   ├── apiClient.ts            <-- Axios client (Auto inject Token & Tenant Header)
│   │   │   └── endpoints.ts
│   │   ├── auth/
│   │   │   ├── AuthContext.tsx         <-- State login kasir, role, dan branch aktif
│   │   │   └── useAuth.ts
│   │   ├── database/                   <-- LOCAL CLIENT DATABASE (OFFLINE STORAGE)
│   │   │   ├── db.ts                   <-- Dexie.js (IndexedDB wrapper)
│   │   │   └── repositories/
│   │   │       ├── localProductRepo.ts <-- Lookup produk lokal (< 50ms)
│   │   │       ├── localSaleQueueRepo.ts<-- Antrean transaksi offline
│   │   │       └── localShiftRepo.ts   <-- Status modal laci kasir lokal
│   │   ├── sync/                       <-- MESIN SINKRONISASI OFFLINE-TO-ONLINE
│   │   │   ├── SyncEngine.ts           <-- Background Sync Worker (Heartbeat & Batch Flush)
│   │   │   ├── ConflictResolver.ts     <-- Penanganan idempotensi & stok minus pasca-sync
│   │   │   └── useSyncStatus.ts        <-- Hook UI indikator online/offline & pending queue
│   │   └── utils/
│   │       ├── uuid.ts                 <-- Generator UUID v7 lokal
│   │       ├── currency.ts             <-- Formatter Rupiah presisi
│   │       └── barcodeParser.ts        <-- Scanner listener & keyboard buffer
│   │
│   ├── modules/                        <-- FITUR & LAYAR OPERASIONAL KASIR
│   │   ├── pos/
│   │   │   ├── components/             <-- ProductGrid, Cart, BarcodeScanner, NumPad
│   │   │   ├── hooks/                  <-- useCart, useCheckout, useBarcodeScanner
│   │   │   └── PosScreen.tsx           <-- Layar Utama Kasir (Full-Screen POS)
│   │   ├── payment/
│   │   │   ├── components/             <-- CashPaymentModal, QrisModal, SplitPaymentModal
│   │   │   └── PaymentModal.tsx
│   │   ├── shift/
│   │   │   ├── components/             <-- OpenShiftModal, CashMovementModal, CloseShiftModal
│   │   │   └── ShiftScreen.tsx         <-- Layar Rekonsiliasi Kas Laci
│   │   ├── return/
│   │   │   └── SalesReturnScreen.tsx   <-- Layar Retur Penjualan Kasir
│   │   └── history/
│   │       └── OrderHistoryScreen.tsx  <-- Riwayat Struk Toko & Status Sync
│   │
│   ├── shared/                         <-- KOMPONEN UI & DRIVER HARDWARE
│   │   ├── components/                 <-- Buttons, Modals, Badges, Toast Notifications
│   │   └── drivers/
│   │       ├── EscPosDriver.ts         <-- Parser bahasa printer thermal ESC/POS
│   │       ├── WebBluetoothPrinter.ts  <-- Cetak langsung via Bluetooth browser
│   │       └── WebUsbPrinter.ts        <-- Cetak via kabel USB thermal printer
│   │
│   ├── App.tsx
│   ├── main.tsx
│   └── index.css                       <-- Tailwind CSS
│
├── package.json
├── tsconfig.json
└── vite.config.ts                      <-- Konfigurasi Vite & VitePWA Plugin
```

---

# 7. ATURAN PENAMAAN DAN NAMESPACE KANONIKAL

Seluruh kode yang ditulis oleh AI agent maupun tim pengembang wajib mematuhi konvensi baku berikut:

| Kategori Elemen | Format / Konvensi | Contoh Baku Resmi |
|---|---|---|
| **Root Namespace Modul** | `App\Modules\<ModuleName>` | `App\Modules\SalesAndPos` |
| **Model Eloquent** | PascalCase Tunggal | `Sale`, `InventoryBalance`, `SupplierInvoice` |
| **Nama Tabel Database** | snake_case Jamak (203 Kanonikal) | `sales`, `inventory_balances`, `supplier_invoices` |
| **Service Interface** | `<Entity/Domain>ServiceInterface` | `InventoryServiceInterface`, `PricingServiceInterface` |
| **Service Concrete Class**| `<Entity/Domain>Service` | `InventoryService`, `PricingService` |
| **Single Action Class** | `<ActionVerb><Entity>Action` | `CalculateSaleTaxesAction`, `VoidSaleAction` |
| **Data Transfer Object** | `<Action/Entity>DTO` | `CreateSaleRequestDTO`, `SaleCalculationResultDTO` |
| **Domain Event Class** | `<Aggregate><VerbPast>Event` | `SalePostedEvent`, `PaymentReceivedEvent` |
| **Domain Event Name** | String `<aggregate>.<verb_past>` | `'sale.posted'`, `'payment.received'` |
| **Event Listener Class** | `<ActionVerb>On<EventName>` | `PostJournalOnSalePosted`, `SendReceiptOnPaymentReceived` |
| **Background Job Class** | `<ActionVerb><Target>Job` | `AggregateDailySalesJob`, `ExportSalesReportJob` |
| **Laravel Policy Class** | `<ModelName>Policy` | `SalePolicy`, `InventoryTransactionPolicy` |
| **Database Migrations** | `<YYYY_MM_DD_HHMMSS>_create_<table_name>_table.php` | `2026_11_23_000001_create_sales_table.php` |
| **API Route URL** | `/api/v2/<kebab-case-resource>` | `/api/v2/sales/checkout`, `/api/v2/pos/sync/batch` |

---

# 8. KESIMPULAN & TAHAP BERIKUTNYA

Dengan diterbitkannya dokumen ini:
1. **Pondasi Direktori Tuntas:** Struktur backend Laravel 11, pembagian 11 modul, dan penempatan frontend React PWA telah dibakukan secara definitif.
2. **Batas Akses Terkunci:** Aturan larangan kueri langsung antar-model dan kewajiban Service Contract telah menjadi hukum arsitektur.
3. **Kesiapan Eksekusi:** Coding agent memiliki panduan penempatan file yang presisi tanpa ruang untuk improvisasi struktur liar.

Dokumen ini menjadi acuan mutlak sebelum kita memasuki perumusan detail **Rencana Eksekusi Migrasi 203 Tabel (Migration Execution Plan Detail)** pada tahap selanjutnya.
