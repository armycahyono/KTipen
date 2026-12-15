# Audit Menyeluruh Alur Bisnis SalamPOS
**Jenis Audit:** Read-Only End-to-End Business Process & Workflow Audit  
**Tanggal Audit:** 7 Desember 2026  
**Cakupan:** 11 Modul Backend (`SaaS`, `Platform`, `Catalog`, `Sales`, `Inventory`, `Finance`, `CRM`, `Procurement`, `Omnichannel`, `Tax`, `Reporting`), 203 Tabel Kanonikal, dan Frontend PWA/Console/Storefront.  
**Status Perubahan:** **0 perubahan kode, 0 migration, 0 perubahan database/konfigurasi.**

---

## 1. Executive Summary

SalamPOS memiliki fondasi arsitektur modular yang kuat: skema 203 tabel kanonikal yang terstruktur, mesin *entitlement* & *capacity metering* komersial (Tahap C.1–C.4) yang rapi, inti transaksi POS (`PosSalesService`) dan *Quick Purchase* (`QuickPurchaseService`) yang sudah memakai `DB::transaction` + `lockForUpdate` + idempotensi, serta fondasi COA SAK EMKM (`StandardCoaService`, `GeneralLedgerService`).

Namun, audit end-to-end berbasis implementasi aktual menemukan **sejumlah celah kritis pada integrasi lintas-modul, akuntansi otomatis, kontrol akses (RBAC/Approval), dan kelengkapan siklus hidup bisnis** yang menyebabkan aplikasi **belum layak untuk produksi langsung** sebelum perbaikan prioritas diselesaikan:

1. **Integrasi Akuntansi Otomatis Terputus (CRITICAL):** `GeneralLedgerService::createSaleJournal()` adalah *dead code* (0 pemanggil di seluruh `app/`). Seluruh penjualan POS tunai/transfer/QRIS, penjualan toko online yang dikonfirmasi, retur penjualan, penyesuaian stok manual, dan *landed cost* **tidak memposting jurnal SAK EMKM maupun buku kas**. Penjualan tempo hanya memposting jurnal piutang parsial tanpa HPP/PPN/DP. Neraca (*Balance Sheet*) akan otomatis tidak seimbang (*unbalanced*) lintas tahun buku karena `Laba Periode Berjalan` hanya menghitung YTD tanpa mekanisme tutup buku tahunan.
2. **Onboarding Tenant Baru Langsung Gagal Checkout & Kebocoran Monetisasi (CRITICAL):** Tenant baru dan cabang baru tidak pernah mendapatkan baris `branch_warehouse`, sehingga setiap checkout POS langsung gagal (`ERR_WAREHOUSE_NOT_FOUND`). Selain itu, `AuthController::registerTenant()` masih mengizinkan `plan_code = pro` (yang sudah dihapus) dan langsung mengaktifkan paket berbayar `starter` secara gratis tanpa invoice.
3. **RBAC & Approval Bypass pada Endpoint Inti (CRITICAL):** Rute `Reporting` (`AnalyticsDashboardController`), `Catalog` (`POST /products`, `POST /branch-prices`), dan `Inventory` (`adjust`, `stock-counts/adjust`, `warehouses`, `transfers`) tidak memiliki middleware `role:`, sehingga **kasir dapat mengakses laporan BI/ekspor CSV, mengubah harga cabang, dan memanipulasi stok**. Persetujuan diskon supervisor di POS (`DiscountApprovalService`) sama sekali tidak divalidasi di backend `PosSalesService::checkout()`.
4. **Cacat Kritis pada Katalog, Retur, Pembatalan, & Opname (CRITICAL):** Tidak ada endpoint untuk **Edit/Hapus/Nonaktifkan Produk** maupun **Void/Pembatalan Penjualan**. `StockOpnameService::resolveVariantUnitCost()` membaca kolom yang tidak ada (`average_unit_cost` alih-alih `moving_average_cost`), menyebabkan valuasi opname `Rp0` dan mendilusi HPP Moving Average ke `0`. Pelunasan Utang Usaha (`AccountsPayableService::settlePayment`) tidak pernah memperbarui status `supplier_invoices`.
5. **Toko Online, Laporan, & Ekspor CSV (CRITICAL):** Reservasi stok pesanan online (`inventory_reservations`) **tidak pernah kedaluwarsa** (risiko *permanent stock lock* / DoS). Membatalkan pesanan online yang sudah dikonfirmasi/dikirim membiarkan `Sale`, `Payment`, dan pemotongan stok tetap aktif (*orphan*). Konfirmasi pesanan online di UI kasir men-hardcode `paymentMethodId = 2`, sehingga gagal (`422`) untuk semua tenant selain Tenant #1. Seluruh laporan penjualan/laba rugi tidak pernah memotong retur penjualan, dan 4 kolom pada ekspor CSV (`ReportStreamingExporterService`) merujuk nama kolom DB yang salah.

---

## 2. Business Flow Map

```mermaid
flowchart TD
    A["Registrasi & Onboarding Tenant (B1)"] --> B["Tenant Lifecycle & Subscription (B2-B4)"]
    B --> C["Entitlement & Capacity Metering (B5-B6)"]
    C --> D["Struktur Cabang/Gudang & RBAC User (C1-C2)"]

    D --> E["Master Produk, Harga & Stok Awal (E1)"]
    E --> F["Pembelian: PO / Quick Purchase -> GR -> AP Invoice (E2)"]
    F --> G["Inventory Ledger & Moving Average Cost (E3-E6)"]

    D --> H["Shift Kasir & POS Checkout / Offline Sync (D1-D5)"]
    G <--> H
    H --> I["Retur Penjualan & Void (D6)"]
    I --> G

    E --> J["Toko Online & Omnichannel Webhook (G1-G3)"]
    G <--> J
    J --> H

    H -. "TERPUTUS: createSaleJournal dead code" .-> K["Keuangan & Akuntansi SAK EMKM (F)"]
    I -. "TERPUTUS: Retur tanpa jurnal/AR/shift" .-> K
    F -. "PARSIAL: AP settle tidak sync supplier_invoices" .-> K
    G -. "PARSIAL: Adjust & Opname bug MAC/GL" .-> K
    J -. "TERPUTUS: Confirm online tanpa jurnal" .-> K

    H --> L["Laporan Operasional, BI & CSV Export (H)"]
    K --> L
    B --> M["Platform Billing & Verifikasi Pembayaran (B3)"]
```

---

## 3. Daftar Temuan Audit

> Seluruh temuan di bawah ini diverifikasi langsung dari kode aktual repository (status **CONFIRMED**, **PARTIAL**, atau **NOT IMPLEMENTED**).

---

### A. Platform SaaS, Onboarding, Lifecycle, Billing & Entitlements (B1–B6)

#### BF-SAAS-001
- **Nama Proses:** Registrasi & Onboarding Mandiri Tenant (Pilihan Paket)
- **Modul:** `SaaS` / `Auth` / Frontend
- **Alur yang Seharusnya:** Tenant baru memilih dari paket aktif yang tersedia untuk pelanggan baru (`TRIAL` 30 hari, `FREE`, `STARTER`, `BUSINESS`, `ENTERPRISE`); validasi backend dan UI konsisten.
- **Implementasi Aktual:** Migration `2026_12_07_000023` telah menghapus paket `PRO`, tetapi `AuthController::registerTenant()` masih memvalidasi `'plan_code' => ['nullable', 'in:trial,starter,pro']`, menolak `free`/`business`/`enterprise` dan meloloskan `pro` yang kemudian gagal di `TenantOnboardingService`. `NewTenantOnboardingModal.tsx` masih men-hardcode kartu `'pro'` dan menampilkan teks tidak konsisten ("30 Hari" vs "14 Hari").
- **Bukti Teknis:** [AuthController.php](file:///c:/laragon/www/SalamPOS/app/Modules/SaaS/Http/Controllers/AuthController.php#L36), [TenantOnboardingService.php](file:///c:/laragon/www/SalamPOS/app/Modules/SaaS/Application/Services/TenantOnboardingService.php#L162-L176), [NewTenantOnboardingModal.tsx](file:///c:/laragon/www/SalamPOS/frontend/src/features/auth/NewTenantOnboardingModal.tsx#L69-L73) & `#L558-L630` | Endpoint: `POST /api/v2/auth/register-tenant` | Tabel: `subscription_plans`, `tenant_subscriptions`.
- **Permasalahan:** Pilihan paket `pro` gagal saat submit; `FREE`/`BUSINESS`/`ENTERPRISE` tidak bisa dipilih; durasi trial di UI tidak konsisten.
- **Dampak Bisnis:** Kegagalan pendaftaran tenant baru secara langsung (kehilangan konversi).
- **Tingkat Prioritas:** **CRITICAL**
- **Rekomendasi:** Validasi `plan_code` secara dinamis terhadap `subscription_plans` (`is_active = true`, `is_available_for_new = true`), muat kartu paket onboarding dari backend, dan seragamkan teks Trial 30 hari.
- **Status:** **CONFIRMED**

#### BF-SAAS-002
- **Nama Proses:** Aktivasi Paket Berbayar Saat Registrasi Mandiri
- **Modul:** `SaaS` / `Platform Billing`
- **Alur yang Seharusnya:** Registrasi publik hanya mengaktifkan `TRIAL` atau `FREE`; bila memilih paket berbayar, sistem menerbitkan invoice `unpaid` terlebih dahulu.
- **Implementasi Aktual:** `TenantOnboardingService::registerTenant()` langsung membuat baris `tenant_subscriptions` dengan `status = 'active'` dan `end_date = now()->addMonth()` untuk paket berbayar (`starter`) tanpa membuat `saas_invoices` maupun verifikasi pembayaran.
- **Bukti Teknis:** [TenantOnboardingService.php](file:///c:/laragon/www/SalamPOS/app/Modules/SaaS/Application/Services/TenantOnboardingService.php#L178-L210) | Endpoint: `POST /api/v2/auth/register-tenant` | Tabel: `tenant_subscriptions`, `saas_invoices`.
- **Permasalahan:** Siapa pun dapat mendaftar paket berbayar dan langsung mendapat 1 bulan akses aktif gratis Rp0 tanpa jejak tagihan.
- **Dampak Bisnis:** Kebocoran pendapatan SaaS secara langsung dan ketidaksinkronan antara langganan aktif dengan histori invoice.
- **Tingkat Prioritas:** **CRITICAL**
- **Rekomendasi:** Batasi self-onboarding hanya ke `TRIAL` atau `FREE`, dan bila user memilih paket berbayar saat daftar, aktifkan `FREE`/`TRIAL` sambil otomatis membuat invoice `unpaid` untuk dibayar.
- **Status:** **CONFIRMED**

#### BF-SAAS-003
- **Nama Proses:** Pembuatan Cabang & Gudang Pertama Saat Onboarding / Tambah Cabang → POS Checkout
- **Modul:** `SaaS` / `Inventory` / `Sales`
- **Alur yang Seharusnya:** Tenant baru dan cabang baru langsung siap melakukan checkout POS karena gudang default sudah tertaut di `branch_warehouse` dan `user_warehouse_access`.
- **Implementasi Aktual:** `TenantOnboardingService::registerTenant()` dan `StoreSettingsController::storeBranch()` membuat baris di `branches` dan `warehouses`, tetapi **tidak pernah membuat baris di `branch_warehouse` maupun `user_warehouse_access`** (dan `storeBranch()` tidak dibungkus `DB::transaction`). Sementara itu, `PosCashierController::checkout()`, `PosSalesService::checkout()`, dan `User::canAccessWarehouse()` mewajibkan relasi aktif di `branch_warehouse` tanpa fallback ke `warehouses.branch_id`. Karena `POST /api/v2/inventory/branch-warehouses` dikunci fitur `inventory.multi_warehouse`, tenant `FREE`/`STARTER` bahkan tidak bisa memperbaikinya sendiri.
- **Bukti Teknis:** [TenantOnboardingService.php](file:///c:/laragon/www/SalamPOS/app/Modules/SaaS/Application/Services/TenantOnboardingService.php#L82-L126), [StoreSettingsController.php](file:///c:/laragon/www/SalamPOS/app/Modules/SaaS/Http/Controllers/StoreSettingsController.php#L680-L708), [PosCashierController.php](file:///c:/laragon/www/SalamPOS/app/Modules/Sales/Http/Controllers/PosCashierController.php#L298-L370), [PosSalesService.php](file:///c:/laragon/www/SalamPOS/app/Modules/Sales/Application/Services/PosSalesService.php#L87-L102), [User.php](file:///c:/laragon/www/SalamPOS/app/Models/User.php#L299-L311) | Tabel: `branches`, `warehouses`, `branch_warehouse`, `user_warehouse_access`.
- **Permasalahan:** Setiap tenant baru dan setiap cabang baru otomatis gagal checkout POS (`422 ERR_WAREHOUSE_NOT_FOUND`).
- **Dampak Bisnis:** Aplikasi POS sama sekali tidak dapat digunakan oleh seluruh pelanggan baru maupun cabang baru.
- **Tingkat Prioritas:** **CRITICAL**
- **Rekomendasi:** Sisipkan pembuatan baris default `branch_warehouse` (`is_default = true, status = 'active'`) dan `user_warehouse_access` secara atomik di dalam `DB::transaction` pada `TenantOnboardingService::registerTenant()` dan `StoreSettingsController::storeBranch()`.
- **Status:** **CONFIRMED**

#### BF-SAAS-004
- **Nama Proses:** Tenant Lifecycle (`suspend`, `expired`, `past_due`, `cancelled`, Offboarding)
- **Modul:** `Platform` / `SaaS` / `Core Tenancy`
- **Alur yang Seharusnya:** Suspend segera memblokir seluruh mutasi tenant; enum DB konsisten dengan validasi; kebijakan langganan berbayar kedaluwarsa ditegakkan jelas; tersedia alur offboarding/pembatalan.
- **Implementasi Aktual:**
  1. `PlatformConsoleController::toggleTenantStatus()` tidak mencabut token Sanctum saat suspend, dan rute `/api/v2/saas/*` tidak memakai middleware `tenant`, sehingga token lama tenant suspended tetap bisa mengubah `store-settings/*` dan `employees/*`.
  2. `updateTenantSubscription()` memvalidasi `past_due` padahal enum DB `tenant_subscriptions.status` hanya `['trial','active','expired','suspended']` (error DB jika dipakai).
  3. Langganan berbayar yang `expired` tetap bisa menjalankan checkout POS karena `pos.cashier_checkout` adalah Core Feature dan `PosSalesService::checkout()` tidak memblokir `lifecycle_state === 'suspended'`.
  4. Belum ada alur `pending` approval maupun offboarding/pembatalan langganan mandiri.
- **Bukti Teknis:** [PlatformConsoleController.php](file:///c:/laragon/www/SalamPOS/app/Modules/Platform/Http/Controllers/PlatformConsoleController.php#L252-L287) & `#L1272-L1319`, [api.php (SaaS)](file:///c:/laragon/www/SalamPOS/app/Modules/SaaS/Routes/api.php#L18-L49), [TenantEntitlementService.php](file:///c:/laragon/www/SalamPOS/app/Modules/SaaS/Application/Services/TenantEntitlementService.php#L162-L189).
- **Permasalahan:** Penegakan status lifecycle belum tuntas di semua jalur API dan enum tidak sinkron.
- **Dampak Bisnis:** Tenant suspended masih bisa mengubah pengaturan; error DB saat memilih `past_due`; tenant menunggak tetap bisa bertransaksi POS tanpa batas.
- **Tingkat Prioritas:** **HIGH**
- **Rekomendasi:** Cabut token atau blokir tenant non-`active` di seluruh rute mutasi (kecuali portal pembayaran/invoice untuk reaktivasi), selaraskan enum `tenant_subscriptions.status`, dan tentukan aturan tegas untuk POS saat langganan berbayar kedaluwarsa.
- **Status:** **CONFIRMED**

#### BF-SAAS-005
- **Nama Proses:** Antrean Verifikasi Invoice Add-on di Platform Billing Overview
- **Modul:** `Platform` (`Billing`)
- **Alur yang Seharusnya:** Seluruh invoice (paket, add-on, dan historis) tampil pada `GET /api/v2/platform/billing/overview`.
- **Implementasi Aktual:** `PlatformBillingController::overview()` memakai `INNER JOIN` ke `subscription_plans` (`->join('subscription_plans as sp', 'sp.id', '=', 'inv.subscription_plan_id')`). Karena invoice add-on (`planId = null`) dan invoice legacy `PRO` yang dilepas referensinya memiliki `subscription_plan_id = NULL`, seluruh invoice tersebut hilang dari daftar overview (meski terhitung di `pending_verification_count`).
- **Bukti Teknis:** [PlatformBillingController.php](file:///c:/laragon/www/SalamPOS/app/Modules/Platform/Http/Controllers/PlatformBillingController.php#L273-L298), [SubscriptionBillingService.php](file:///c:/laragon/www/SalamPOS/app/Modules/Platform/Application/Services/SubscriptionBillingService.php#L544) | Endpoint: `GET /api/v2/platform/billing/overview`.
- **Permasalahan:** Tim Finance Platform tidak dapat melihat atau memverifikasi tagihan add-on dari layar Billing Overview.
- **Dampak Bisnis:** Pembayaran add-on pelanggan tersangkut menunggu verifikasi.
- **Tingkat Prioritas:** **HIGH**
- **Rekomendasi:** Ubah `->join('subscription_plans ...')` menjadi `->leftJoin(...)` pada `PlatformBillingController::overview()`.
- **Status:** **CONFIRMED**

#### BF-SAAS-006
- **Nama Proses:** State Machine Invoice SaaS, Upload Bukti, Verifikasi, & Legacy Confirm
- **Modul:** `Platform` / `SaaS` (`Billing`)
- **Alur yang Seharusnya:** Transisi invoice satu arah, atomik dengan `lockForUpdate()`, menolak mutasi pada status terminal (`paid`/`cancelled`/`expired`), dan melarang pembuatan invoice Rp0 (`FREE`/`TRIAL`).
- **Implementasi Aktual:**
  1. `PlatformBillingController::tenantUploadProof()` tidak memeriksa status invoice, sehingga tenant dapat mengunggah bukti ke invoice `paid`, `cancelled`, atau `expired` dan meresetnya kembali ke `pending_verification`.
  2. `PlatformBillingController::verifyInvoice()` tidak memakai `DB::transaction` / `lockForUpdate()` dan tidak memblokir `action = 'reject'` terhadap invoice yang sudah `paid`.
  3. `createSubscriptionInvoice()` belum memblokir `FREE`/`TRIAL` dan belum memiliki *idempotency key* untuk mencegah invoice `unpaid` ganda.
  4. Endpoint legacy `PlatformConsoleController::confirmBilling()` langsung menimpa `end_date = now()->addMonth()` tanpa membuat `saas_invoices` maupun mencatat pemasukan di `platform_finance_transactions`.
- **Bukti Teknis:** [PlatformBillingController.php](file:///c:/laragon/www/SalamPOS/app/Modules/Platform/Http/Controllers/PlatformBillingController.php#L506-L596) & `#L858-L888`, [PlatformConsoleController.php](file:///c:/laragon/www/SalamPOS/app/Modules/Platform/Http/Controllers/PlatformConsoleController.php#L732-L777).
- **Permasalahan:** Status invoice terminal dapat ditimpa; jalur legacy melewati akuntansi keuangan platform.
- **Dampak Bisnis:** Kerusakan rekonsiliasi keuangan platform, potensi pembayaran ganda, dan manipulasi status tagihan.
- **Tingkat Prioritas:** **HIGH**
- **Rekomendasi:** Kunci transisi `tenantUploadProof` hanya untuk `unpaid`/`rejected` yang belum kedaluwarsa, bungkus `verifyInvoice` dalam `DB::transaction` + `lockForUpdate` + guard status terminal, tolak `FREE`/`TRIAL` di `createSubscriptionInvoice`, dan nonaktifkan `confirmBilling` legacy.
- **Status:** **CONFIRMED**

#### BF-SAAS-007
- **Nama Proses:** Upgrade & Downgrade Paket di Tengah Periode Berjalan
- **Modul:** `Platform` / `SaaS` (`Billing`)
- **Alur yang Seharusnya:** Upgrade di tengah periode memperhitungkan sisa nilai langganan (prorata) atau memberi pengungkapan eksplisit; downgrade di tengah periode dijadwalkan di akhir periode berjalan.
- **Implementasi Aktual:** `SubscriptionBillingService::activatePlanFromSnapshot()` menandai langganan lama sebagai `expired` dan memulai langganan baru dari `now()` dengan harga penuh setiap kali paket berubah (sisa hari hangus saat upgrade; fitur langsung terpotong saat downgrade).
- **Bukti Teknis:** [SubscriptionBillingService.php](file:///c:/laragon/www/SalamPOS/app/Modules/Platform/Application/Services/SubscriptionBillingService.php#L978-L1029).
- **Permasalahan:** Tidak ada kredit prorata pada upgrade dan tidak ada *end-of-cycle scheduling* pada downgrade.
- **Dampak Bisnis:** Potensi komplain/permintaan refund saat tenant upgrade dari paket tahunan.
- **Tingkat Prioritas:** **MEDIUM**
- **Rekomendasi:** Implementasikan kredit prorata untuk upgrade mid-cycle dan jadwal *effective_at_period_end* untuk downgrade.
- **Status:** **CONFIRMED**

#### BF-SAAS-008
- **Nama Proses:** Durasi TRIAL 30 Hari & Transisi Otomatis `TRIAL → FREE`
- **Modul:** `SaaS` / `Platform Billing`
- **Alur yang Seharusnya:** TRIAL berlangsung tepat 30 hari lalu berpindah ke FREE secara atomik dan bebas *race condition* dengan pembayaran upgrade.
- **Implementasi Aktual:**
  1. Migration `000018` menyalin `grace_period_days = 7` dari `BUSINESS` ke `TRIAL`, sehingga `TRIAL` efektif berlangsung **37 hari** (30 + 7).
  2. Di `SubscriptionBillingService::processExpirations()`, pengecekan `$hasInProgressPayment` dilakukan di luar `DB::transaction` tanpa lock pada `tenant_subscriptions`. Jika webhook/verifikasi upgrade berjalan bersamaan dengan scheduler `saas:process-expirations`, baris `FREE` yang baru disisipkan bisa memiliki `id` lebih besar dan menimpa paket berbayar yang baru aktif (`getLatestSubscription` memakai `orderByDesc('ts.id')`).
- **Bukti Teknis:** [SubscriptionBillingService.php](file:///c:/laragon/www/SalamPOS/app/Modules/Platform/Application/Services/SubscriptionBillingService.php#L782-L867), [TenantEntitlementService.php](file:///c:/laragon/www/SalamPOS/app/Modules/SaaS/Application/Services/TenantEntitlementService.php#L172-L188) & `#L710-L724`.
- **Permasalahan:** Durasi trial melebar 7 hari dan terdapat celah TOCTOU *race condition* yang bisa menurunkan pelanggan baru bayar ke `FREE`.
- **Dampak Bisnis:** Pelanggan yang baru membayar upgrade saat jam eksekusi scheduler berisiko kehilangan akses berbayarnya.
- **Tingkat Prioritas:** **HIGH**
- **Rekomendasi:** Set `grace_period_days = 0` untuk `TRIAL`, dan kunci baris `tenants` / `tenant_subscriptions` dengan `lockForUpdate()` di dalam transaksi baik pada `processExpirations()` maupun `activatePlanFromSnapshot()`.
- **Status:** **CONFIRMED**

#### BF-SAAS-009
- **Nama Proses:** Penegakan Fitur `catalog.product_images` & Koeksistensi Modul Legacy
- **Modul:** `Catalog` / `SaaS` / `Platform`
- **Alur yang Seharusnya:** Upload gambar produk selalu memeriksa entitlement `catalog.product_images`; sumber kebenaran entitlement tunggal.
- **Implementasi Aktual:** `POST /api/v2/catalog/products/{id}/image` memeriksa `feature:catalog.product_images`, tetapi `POST /api/v2/catalog/products` menerima dan menyimpan file `image` tanpa memeriksa `catalog.product_images`. Selain itu, endpoint legacy `PlatformConsoleController::toggleTenantModule()` (`tenant_modules`) masih hidup berdampingan dengan engine entitlement kanonikal.
- **Bukti Teknis:** [ProductCatalogController.php](file:///c:/laragon/www/SalamPOS/app/Modules/Catalog/Http/Controllers/ProductCatalogController.php#L478-L505), [PlatformConsoleController.php](file:///c:/laragon/www/SalamPOS/app/Modules/Platform/Http/Controllers/PlatformConsoleController.php#L1337-L1384).
- **Permasalahan:** Paywall gambar produk bisa dilewati saat membuat produk baru.
- **Dampak Bisnis:** Kebocoran entitlement pada paket `FREE`.
- **Tingkat Prioritas:** **MEDIUM**
- **Rekomendasi:** Periksa `hasFeature($tenantId, 'catalog.product_images')` saat `$request->hasFile('image')` di `ProductCatalogController::store()` dan nonaktifkan endpoint legacy `toggleTenantModule()`.
- **Status:** **CONFIRMED**

#### BF-SAAS-010
- **Nama Proses:** Capacity Metering & Quota Enforcement (Gudang, Storage Rollback, & API Metering)
- **Modul:** `SaaS` / `Catalog` / `Core`
- **Alur yang Seharusnya:** Seluruh 8 kapasitas ditegakkan konsisten di semua titik pembuatan data dan aman terhadap rollback.
- **Implementasi Aktual:**
  1. `StoreSettingsController::storeBranch()` membuat gudang baru otomatis tanpa memeriksa kuota `warehouses` (`max_warehouses` dapat dilewati lewat tambah cabang).
  2. `ProductCatalogController::store()` menyimpan file gambar ke disk sebelum transaksi selesai tanpa *cleanup* pada `catch` jika transaksi rollback (meninggalkan file yatim hingga rekonsiliasi harian pukul 03:15).
  3. Middleware `MeterTenantApiUsage` sudah dibuat namun belum didaftarkan di `bootstrap/app.php` (`CAP-API` belum aktif sesuai kebijakan).
- **Bukti Teknis:** [StoreSettingsController.php](file:///c:/laragon/www/SalamPOS/app/Modules/SaaS/Http/Controllers/StoreSettingsController.php#L655-L708), [ProductCatalogController.php](file:///c:/laragon/www/SalamPOS/app/Modules/Catalog/Http/Controllers/ProductCatalogController.php#L478-L525), [MeterTenantApiUsage.php](file:///c:/laragon/www/SalamPOS/app/Core/Authorization/MeterTenantApiUsage.php#L16-L52).
- **Permasalahan:** Bypass kuota gudang dan kebocoran file disk saat rollback pembuatan produk.
- **Dampak Bisnis:** Tenant bisa melampaui kuota gudang dan menyisakan file yatim di storage.
- **Tingkat Prioritas:** **HIGH**
- **Rekomendasi:** Periksa kuota `warehouses` di `storeBranch()` dan hapus `$storedImagePath` di blok `catch` `ProductCatalogController::store()`.
- **Status:** **CONFIRMED**

---

### B. Struktur Bisnis Tenant & RBAC / Permission (C1–C2)

#### BF-ORG-001
- **Nama Proses:** Pemutusan Relasi Cabang–Gudang (`detachBranchWarehouse`)
- **Modul:** `Inventory` / `Sales`
- **Alur yang Seharusnya:** Cabang aktif tidak boleh dibiarkan tanpa gudang aktif sama sekali (konsisten dengan proteksi metode pembayaran terakhir).
- **Implementasi Aktual:** `InventoryController::detachBranchWarehouse()` menghapus baris `branch_warehouse` tanpa memeriksa apakah itu gudang aktif terakhir cabang tersebut, sehingga POS cabang itu langsung mati (`ERR_WAREHOUSE_NOT_FOUND`).
- **Bukti Teknis:** [InventoryController.php](file:///c:/laragon/www/SalamPOS/app/Modules/Inventory/Http/Controllers/InventoryController.php#L852-L881) | Endpoint: `DELETE /api/v2/inventory/branch-warehouses/{id}`.
- **Permasalahan:** Tidak ada proteksi gudang terakhir per cabang aktif.
- **Dampak Bisnis:** Gangguan operasional kasir akibat salah konfigurasi gudang.
- **Tingkat Prioritas:** **HIGH**
- **Rekomendasi:** Tolak `detachBranchWarehouse()` dan penonaktifan `branch_warehouse` bila akan menyisakan 0 gudang aktif pada cabang aktif.
- **Status:** **CONFIRMED**

#### BF-AUTH-001
- **Nama Proses:** Penegakan RBAC pada Reporting BI, CSV Export, Catalog, & Inventory
- **Modul:** `Reporting` / `Catalog` / `Inventory` / `Core Authorization`
- **Alur yang Seharusnya:** Role `cashier` dibatasi pada operasional kasir dan dilarang mengakses laporan BI/margin/ekspor CSV, pembuatan produk/harga cabang, serta mutasi gudang/stok/opname.
- **Implementasi Aktual:**
  - `Reporting/Routes/api.php` tidak memasang middleware `role:` dan seluruh 9 endpoint di `AnalyticsDashboardController` (termasuk `streamExport` CSV & `sendDailySummary`) tidak mengecek role.
  - `Catalog/Routes/api.php` dan `ProductCatalogController` tidak mengecek role (`cashier` bisa memanggil `POST /products` dan `POST /branch-prices`; `saveBranchPrice` juga tidak memverifikasi kepemilikan `branch_id` terhadap tenant).
  - `Inventory/Routes/api.php` tidak memasang middleware `role:` (`cashier` bisa memanggil `POST /adjust`, `POST /stock-counts/{id}/adjust`, `POST/DELETE /warehouses`, `ship`/`receive`/`cancel` transfer).
- **Bukti Teknis:** [api.php (Reporting)](file:///c:/laragon/www/SalamPOS/app/Modules/Reporting/Routes/api.php#L11-L23), [AnalyticsDashboardController.php](file:///c:/laragon/www/SalamPOS/app/Modules/Reporting/Http/Controllers/AnalyticsDashboardController.php#L31-L299), [api.php (Catalog)](file:///c:/laragon/www/SalamPOS/app/Modules/Catalog/Routes/api.php#L12-L20), [ProductCatalogController.php](file:///c:/laragon/www/SalamPOS/app/Modules/Catalog/Http/Controllers/ProductCatalogController.php#L746-L805), [api.php (Inventory)](file:///c:/laragon/www/SalamPOS/app/Modules/Inventory/Routes/api.php#L10-L52).
- **Permasalahan:** Eskalasi hak akses vertikal pada 3 modul inti.
- **Dampak Bisnis:** Kebocoran data omzet/margin, manipulasi harga cabang, dan manipulasi stok untuk menutupi kecurangan.
- **Tingkat Prioritas:** **CRITICAL**
- **Rekomendasi:** Terapkan middleware `role:owner,admin,supervisor` pada seluruh rute `AnalyticsDashboardController`, rute mutasi `Catalog`, dan rute manajemen/mutasi `Inventory`, serta validasi `firstOrFail` + `canAccessBranch` pada `saveBranchPrice()`.
- **Status:** **CONFIRMED**

#### BF-AUTH-002
- **Nama Proses:** Perubahan Role Karyawan Mid-Session & Sinkronisasi `user_role_assignments`
- **Modul:** `SaaS` / `Core Authorization`
- **Alur yang Seharusnya:** Penurunan role karyawan langsung mencabut sesi aktif dan memperbarui tabel penugasan role secara konsisten.
- **Implementasi Aktual:** `StoreSettingsController::updateEmployee()` hanya mencabut token saat password berubah atau status `inactive` (tidak saat `role` berubah), dan hanya memperbarui `users.role` tanpa menyinkronkan `user_role_assignments`. Padahal `EnsureTenantRole` dan `isAdminRole()` memprioritaskan `user_role_assignments` jika ada barisnya, sehingga penurunan role bisa diabaikan sepenuhnya.
- **Bukti Teknis:** [StoreSettingsController.php](file:///c:/laragon/www/SalamPOS/app/Modules/SaaS/Http/Controllers/StoreSettingsController.php#L70-L95) & `#L1045-L1061`, [EnsureTenantRole.php](file:///c:/laragon/www/SalamPOS/app/Core/Authorization/EnsureTenantRole.php#L58-L82).
- **Permasalahan:** Karyawan yang diturunkan jabatannya tetap mempertahankan hak akses lama.
- **Dampak Bisnis:** Risiko akses tidak sah pasca-demosi staf.
- **Tingkat Prioritas:** **HIGH**
- **Rekomendasi:** Cabut token Sanctum setiap kali role/akses cabang berkurang dan sinkronkan `user_role_assignments` bersama `users.role` dalam satu transaksi.
- **Status:** **CONFIRMED**

#### BF-AUTH-003
- **Nama Proses:** Permission Granular (`role_permissions` & `PermissionService`)
- **Modul:** `SaaS` / `Core Authorization`
- **Alur yang Seharusnya:** Jika granular RBAC dipakai, `role_permissions` terisi otomatis saat onboarding.
- **Implementasi Aktual:** `TenantOnboardingService` membuat 4 role (`owner`, `admin`, `supervisor`, `cashier`) tanpa mengisi `role_permissions`; seluruh aplikasi masih menggunakan *coarse role-name RBAC*.
- **Bukti Teknis:** [TenantOnboardingService.php](file:///c:/laragon/www/SalamPOS/app/Modules/SaaS/Application/Services/TenantOnboardingService.php#L128-L159), [PermissionService.php](file:///c:/laragon/www/SalamPOS/app/Core/Authorization/PermissionService.php#L17-L96).
- **Permasalahan:** Skema permission granular belum diaktifkan/terisi.
- **Dampak Bisnis:** Kustomisasi izin per peran belum bisa diterapkan per tenant.
- **Tingkat Prioritas:** **MEDIUM**
- **Rekomendasi:** Dokumentasikan model role-name sebagai standar v2.0 saat ini atau seed `role_permissions` kanonikal saat onboarding sebelum mengaktifkan `PermissionService`.
- **Status:** **PARTIAL**

---

### C. POS Kasir, Diskon/Harga, Pembayaran, Shift & Retur (D1–D6)

#### BF-POS-001
- **Nama Proses:** POS Checkout → Auto-Journaling SAK EMKM & Buku Kas
- **Modul:** `Sales` / `Finance`
- **Alur yang Seharusnya:** Setiap penjualan POS selesai otomatis memposting jurnal *double-entry* (Kas/Bank/Piutang, Penjualan, PPN Keluaran, Pembulatan, HPP, Persediaan) dan mencatat arus masuk di `financial_transactions`.
- **Implementasi Aktual:** `GeneralLedgerService::createSaleJournal()` (141 baris) memiliki **0 pemanggil** di seluruh `app/`. `PosSalesService::checkout()` hanya menulis event `pos.sale.posted` ke `integration_outbox`, namun tidak ada satu pun *event listener* yang mendengarkannya. Penjualan tunai/transfer/QRIS menghasilkan **0 jurnal GL dan 0 entri buku kas**. Penjualan tempo hanya memicu fallback 2 baris di `AccountsReceivableService::createFromSale()` (`Dr Piutang / Cr Penjualan` sebesar sisa tempo saja — tanpa DP tunai, tanpa PPN Keluaran, tanpa HPP, dan tanpa kredit Persediaan).
- **Bukti Teknis:** [PosSalesService.php](file:///c:/laragon/www/SalamPOS/app/Modules/Sales/Application/Services/PosSalesService.php#L573-L612), [GeneralLedgerService.php](file:///c:/laragon/www/SalamPOS/app/Modules/Finance/Application/Services/GeneralLedgerService.php#L268-L409), [AccountsReceivableService.php](file:///c:/laragon/www/SalamPOS/app/Modules/Finance/Application/Services/AccountsReceivableService.php#L71-L112), [FinanceServiceProvider.php](file:///c:/laragon/www/SalamPOS/app/Modules/Finance/Providers/FinanceServiceProvider.php#L15-L26) | Tabel: `sales`, `journal_entries`, `journal_entry_lines`, `financial_transactions`.
- **Permasalahan:** Modul Penjualan POS terputus total dari Akuntansi SAK EMKM dan Buku Kas.
- **Dampak Bisnis:** Laporan Laba Rugi, Neraca, Trial Balance, dan saldo akun kas/bank di modul Keuangan sepenuhnya keliru dan tidak mencerminkan omzet maupun pengurangan persediaan POS.
- **Tingkat Prioritas:** **CRITICAL**
- **Rekomendasi:** Panggil `GeneralLedgerService::createSaleJournal($sale)` dan `recordFinancialTransaction()` secara sinkron dan idempoten di dalam transaksi `PosSalesService::checkout()` sebelum `createFromSale()`.
- **Status:** **CONFIRMED**

#### BF-POS-002
- **Nama Proses:** Sinkronisasi Offline PWA (`OFF-`) & Penanganan Shift
- **Modul:** `Sales` / Frontend Offline PWA
- **Alur yang Seharusnya:** Transaksi offline tersimpan di satu antrean IndexedDB, mengirim seluruh field checkout ke `/pos/sync/batch`, dan tetap dapat disinkronkan meski shift sudah ditutup saat kembali online.
- **Implementasi Aktual:**
  1. Terdapat 2 antrean Dexie terpisah (`syncService.ts` memakai `offlineDb.offlineSalesQueue` yang dipakai `PaymentModal.tsx`, sedangkan `syncEngine.ts` memantau `localDb.offlineSales`).
  2. Jika transaksi offline membawa `cashier_shift_id` dan shift sudah ditutup sebelum online kembali, `PosOfflineSyncController::syncBatch()` meneruskan ke `PosSalesService::checkout()` yang menolaknya permanen (`Shift kasir tidak aktif`).
  3. `syncBatch()` tidak meneruskan `redeem_points`, `disable_rounding`, `additional_charges`, `table_id`, dan men-hardcode `order_type = 'pos'`.
- **Bukti Teknis:** [PosOfflineSyncController.php](file:///c:/laragon/www/SalamPOS/app/Modules/Sales/Http/Controllers/PosOfflineSyncController.php#L337-L362), [PosSalesService.php](file:///c:/laragon/www/SalamPOS/app/Modules/Sales/Application/Services/PosSalesService.php#L269-L289), [PaymentModal.tsx](file:///c:/laragon/www/SalamPOS/frontend/src/features/sales/PaymentModal.tsx#L371-L390), [syncEngine.ts](file:///c:/laragon/www/SalamPOS/frontend/src/offline/syncEngine.ts#L42-L59).
- **Permasalahan:** Risiko transaksi offline gagal sinkron permanen atau kehilangan field saat jaringan pulih.
- **Dampak Bisnis:** Hilangnya catatan penjualan dan selisih stok pasca-gangguan internet.
- **Tingkat Prioritas:** **HIGH**
- **Rekomendasi:** Konsolidasikan ke satu antrean IndexedDB, teruskan seluruh field checkout di `syncBatch()`, dan izinkan rekonsiliasi transaksi offline untuk shift yang terlanjur ditutup dengan penanda *post-close variance*.
- **Status:** **CONFIRMED**

#### BF-POS-003
- **Nama Proses:** Penegakan `require_open_shift` pada Order Non-`pos` (`dine_in`, `takeaway`, `delivery`)
- **Modul:** `Sales`
- **Alur yang Seharusnya:** Semua transaksi kasir tunduk pada pengaturan wajib buka shift (`require_open_shift`).
- **Implementasi Aktual:** `PosSalesService::checkout()` hanya memeriksa `require_open_shift` jika `$orderType === 'pos'`.
- **Bukti Teknis:** [PosSalesService.php](file:///c:/laragon/www/SalamPOS/app/Modules/Sales/Application/Services/PosSalesService.php#L270).
- **Permasalahan:** Transaksi `dine_in`, `takeaway`, dan `delivery` melewati kewajiban buka shift.
- **Dampak Bisnis:** Uang kas dari pesanan F&B/delivery tidak tercatat di rekonsiliasi shift.
- **Tingkat Prioritas:** **MEDIUM**
- **Rekomendasi:** Terapkan pengecekan `require_open_shift` untuk semua `order_type` kasir (`pos`, `dine_in`, `takeaway`, `delivery`).
- **Status:** **CONFIRMED**

#### BF-POS-004
- **Nama Proses:** Multi-Satuan (Multi-Unit) & Konversi Harga POS
- **Modul:** `Sales` / `Catalog` / Frontend POS
- **Alur yang Seharusnya:** Satuan produk berasal dari database, harga satuan dan `unit_id` yang dijual tercatat akurat di `sale_items`.
- **Implementasi Aktual:** `usePosStore.ts` men-hardcode `Pcs (1)`, `Dus (12, diskon 5%)`, dan `Karton (24, diskon 10%)` di frontend; `PaymentModal.tsx` tidak mengirim `unit_id`; `PosSalesService::checkout()` menimpa `unit_price` dengan harga satuan dasar (menghapus diskon 5%/10% frontend) dan selalu menyimpan `unit_id = base_unit_id`.
- **Bukti Teknis:** [usePosStore.ts](file:///c:/laragon/www/SalamPOS/frontend/src/stores/usePosStore.ts#L578-L582), [PaymentModal.tsx](file:///c:/laragon/www/SalamPOS/frontend/src/features/sales/PaymentModal.tsx#L324-L331), [PosSalesService.php](file:///c:/laragon/www/SalamPOS/app/Modules/Sales/Application/Services/PosSalesService.php#L180-L206) & `#L473`.
- **Permasalahan:** Total di layar kasir tidak sama dengan `grand_total` di server saat memilih Dus/Karton.
- **Dampak Bisnis:** Kasir menagih nominal yang berbeda dengan nota server; riwayat satuan jual hilang.
- **Tingkat Prioritas:** **MEDIUM**
- **Rekomendasi:** Muat konversi satuan aktual dari backend, kirim `unit_id` saat checkout, dan simpan `unit_id` aktual di `sale_items` sembari memotong stok dalam satuan dasar.
- **Status:** **CONFIRMED**

#### BF-PRC-001
- **Nama Proses:** Persetujuan Diskon Supervisor (Discount Approval Rules)
- **Modul:** `Sales` / `Tax`
- **Alur yang Seharusnya:** Diskon yang melampaui ambang `discount_approval_rules` wajib ditolak server pada `POST /api/v2/pos/checkout` kecuali disertai `approval_request_id` sah yang telah diotorisasi PIN supervisor.
- **Implementasi Aktual:** `PosSalesService::checkout()` tidak pernah memanggil `DiscountApprovalService` maupun memeriksa `approval_requests`, sehingga kasir/API dapat mengirim diskon hingga 100% tanpa PIN supervisor. `DiscountModal.tsx` juga men-hardcode batas `> 15%` / `> Rp50.000` di client. Selain itu, `DiscountApprovalController` memakai `$user->tenant_id ?? 1` alih-alih `TenantContext`.
- **Bukti Teknis:** [PosSalesService.php](file:///c:/laragon/www/SalamPOS/app/Modules/Sales/Application/Services/PosSalesService.php#L176-L219), [DiscountApprovalController.php](file:///c:/laragon/www/SalamPOS/app/Modules/Sales/Http/Controllers/DiscountApprovalController.php#L27-L101), [DiscountModal.tsx](file:///c:/laragon/www/SalamPOS/frontend/src/features/sales/DiscountModal.tsx#L51-L80).
- **Permasalahan:** Persetujuan diskon hanya di sisi frontend dan 100% dapat dilewati via API.
- **Dampak Bisnis:** Celah kecurangan kasir (memberi diskon ilegal hingga 100%) dan kebocoran omzet.
- **Tingkat Prioritas:** **CRITICAL**
- **Rekomendasi:** Wajibkan validasi `DiscountApprovalService::checkRequiresApproval()` + konsumsi `approval_request_id` sekali pakai di dalam `PosSalesService::checkout()`, dan perbaiki resolusi tenant di `DiscountApprovalController`.
- **Status:** **CONFIRMED**

#### BF-PRC-002
- **Nama Proses:** Resolusi Harga Otoritatif (Branch Pricing, Tiered Pricing, Customer Tier)
- **Modul:** `Sales` / `Catalog`
- **Alur yang Seharusnya:** Checkout memanggil `PricingEngineService::resolvePrice()` untuk menegakkan harga cabang, harga bertingkat, tanggal berlaku, dan menolak manipulasi `unit_price` dari frontend.
- **Implementasi Aktual:** `PosSalesService::resolveAuthoritativeUnitPrice()` membuat query terpisah yang mengabaikan entitlement `catalog.branch_pricing`/`catalog.tiered_pricing`, tanggal berlaku (`valid_from`/`valid_until`), dan tier pelanggan. Jika suatu varian belum punya baris `price_list_items`, method mengembalikan `null` dan checkout **mempercayai `unit_price` kiriman client** (termasuk `Rp0`).
- **Bukti Teknis:** [PosSalesService.php](file:///c:/laragon/www/SalamPOS/app/Modules/Sales/Application/Services/PosSalesService.php#L201-L204) & `#L701-L766`, [PricingEngineService.php](file:///c:/laragon/www/SalamPOS/app/Modules/Catalog/Application/Services/PricingEngineService.php#L35-L194).
- **Permasalahan:** Kerentanan manipulasi harga ke `Rp0` dan inkonsistensi harga B2B/promo.
- **Dampak Bisnis:** Kerugian akibat harga diubah dari sisi client dan harga pelanggan B2B tidak berlaku di POS.
- **Tingkat Prioritas:** **HIGH**
- **Rekomendasi:** Delegasikan resolusi harga checkout ke `PricingEngineService::resolvePrice()` dan tolak (atau fallback ke harga dasar server) tanpa pernah mempercayai `unit_price` bebas dari client.
- **Status:** **CONFIRMED**

#### BF-CRM-001
- **Nama Proses:** Penerima Barang (`crm.delivery_recipients`) & Poin Loyalti
- **Modul:** `CRM` / `Sales`
- **Alur yang Seharusnya:** Checkout memeriksa entitlement `crm.delivery_recipients`, menyimpan data penerima terstruktur, menegakkan `minRedeemPoints` di backend, dan mengisi tabel rincian pajak/diskon.
- **Implementasi Aktual:** `PosSalesService::checkout()` tidak memeriksa `hasFeature($tenantId, 'crm.delivery_recipients')` dan tidak menyimpan `recipient_phone`/`recipient_notes` ke kolom terstruktur; `LoyaltyPointService::redeemPoints()` tidak menegakkan `minRedeemPoints` di server dan poin langsung diberikan atas transaksi Tempo yang belum dibayar; tabel `sale_discounts`/`sale_item_taxes` tidak diisi.
- **Bukti Teknis:** [PosSalesService.php](file:///c:/laragon/www/SalamPOS/app/Modules/Sales/Application/Services/PosSalesService.php#L105-L176) & `#L480`, [LoyaltyPointService.php](file:///c:/laragon/www/SalamPOS/app/Modules/CRM/Application/Services/LoyaltyPointService.php#L167-L208).
- **Permasalahan:** Bypass entitlement penerima di API checkout dan kelemahan kontrol loyalti/rincian diskon.
- **Dampak Bisnis:** Penyalahgunaan poin loyalti pada nota tempo dan data rincian pajak/diskon kurang terstruktur.
- **Tingkat Prioritas:** **MEDIUM**
- **Rekomendasi:** Cek `crm.delivery_recipients` di checkout, tegakkan `minRedeemPoints` di backend, dan beri poin hanya atas porsi terbayar.
- **Status:** **CONFIRMED**

#### BF-PAY-001
- **Nama Proses:** Pembayaran Non-Tunai Lebih Bayar, Fallback Metode Bayar, & Tombol Tempo
- **Modul:** `Sales` / Frontend POS
- **Alur yang Seharusnya:** Kembalian (`change_amount`) hanya untuk tunai; `payment_method_id` tidak valid ditolak `422`; Tempo tersedia di mode pembayaran tunggal.
- **Implementasi Aktual:**
  1. Lebih bayar via Transfer/QRIS mencatat `sales.change_amount > 0` sementara `payments.change_amount = 0`.
  2. `resolveTenantPaymentMethod()` diam-diam fallback ke metode pembayaran aktif pertama jika `payment_method_id` tidak valid.
  3. `PaymentModal.tsx` mode Single Payment tidak menampilkan tombol Tempo (hanya ada di Split Payment).
- **Bukti Teknis:** [PosSalesService.php](file:///c:/laragon/www/SalamPOS/app/Modules/Sales/Application/Services/PosSalesService.php#L358-L361), `#L508-L511`, `#L665-L696`, [PaymentModal.tsx](file:///c:/laragon/www/SalamPOS/frontend/src/features/sales/PaymentModal.tsx#L599-L653).
- **Permasalahan:** Inkonsistensi kembalian non-tunai, salah klasifikasi metode bayar diam-diam, dan UX Tempo 100% terhambat.
- **Dampak Bisnis:** Selisih rekonsiliasi pembayaran dan kasir kesulitan memproses penjualan kredit penuh.
- **Tingkat Prioritas:** **HIGH**
- **Rekomendasi:** Tolak lebih bayar untuk metode non-tunai, kembalikan `422` untuk `payment_method_id` tidak valid, dan tambahkan tombol Tempo pada Single Payment.
- **Status:** **CONFIRMED**

#### BF-PAY-002
- **Nama Proses:** Sinkronisasi Pelunasan Piutang ke `sales.payment_status` & Pembatalan Pembayaran
- **Modul:** `Sales` / `Finance`
- **Alur yang Seharusnya:** Pelunasan piutang (`collectPayment`) memperbarui `sales.paid_amount` dan `sales.payment_status`; tersedia pembatalan pembayaran keliru.
- **Implementasi Aktual:** `AccountsReceivableService::collectPayment()` hanya memperbarui tabel `receivables` dan **tidak pernah memperbarui `sales.paid_amount` maupun `sales.payment_status`**. Selain itu, pembulatan tunai pada split payment hanya memeriksa `payments[0]`, dan endpoint pembatalan pembayaran belum tersedia.
- **Bukti Teknis:** [AccountsReceivableService.php](file:///c:/laragon/www/SalamPOS/app/Modules/Finance/Application/Services/AccountsReceivableService.php#L176-L184), [PosSalesService.php](file:///c:/laragon/www/SalamPOS/app/Modules/Sales/Application/Services/PosSalesService.php#L159-L166).
- **Permasalahan:** Riwayat penjualan POS permanen menampilkan `unpaid`/`partially_paid` meski piutang sudah lunas.
- **Dampak Bisnis:** Data status tagihan antara modul POS dan Piutang saling bertentangan.
- **Tingkat Prioritas:** **HIGH**
- **Rekomendasi:** Perbarui `sales.paid_amount` dan `sales.payment_status` secara atomik di dalam `collectPayment()`, periksa seluruh leg pembayaran untuk pembulatan tunai, dan sediakan mekanisme reversal pembayaran.
- **Status:** **CONFIRMED**

#### BF-SHIFT-001
- **Nama Proses:** Rekonsiliasi Shift Kasir (Refund Tunai, Otorisasi Shift, Register & Multi-Shift)
- **Modul:** `Sales` / `Finance` / Frontend POS
- **Alur yang Seharusnya:** `expected_cash` shift mengurangi refund tunai; hanya pemilik shift atau supervisor cabang yang boleh mencatat mutasi kas/menutup shift; UI memilih register aktual; 1 kasir hanya boleh punya 1 shift terbuka lintas cabang; mutasi kas & selisih tutup shift tercatat ke akuntansi.
- **Implementasi Aktual:**
  1. `CashierShiftService::closeShift()` tidak mengurangi `payment_refunds` tunai dari `expected_cash` (dan tidak memfilter `s.status = 'completed'`), menyebabkan selisih kurang palsu setiap ada retur tunai.
  2. `cashMovement()` dan `closeShift()` tidak memvalidasi kepemilikan `shift->user_id`, cabang, maupun role supervisor (IDOR dalam tenant).
  3. `ShiftModal.tsx` mengirim `activeBranchId` sebagai `cash_register_id` dengan label hardcoded `"REG-01"`.
  4. Cek shift ganda di `openShift()` hanya per cabang (kasir bisa buka shift di 2 cabang sekaligus), `total_sales_amount` berubah definisi saat tutup shift, dan mutasi kas/selisih tutup shift tidak memposting jurnal GL.
- **Bukti Teknis:** [CashierShiftService.php](file:///c:/laragon/www/SalamPOS/app/Modules/Sales/Application/Services/CashierShiftService.php#L57-L79) & `#L130-L233`, [PosCashierController.php](file:///c:/laragon/www/SalamPOS/app/Modules/Sales/Http/Controllers/PosCashierController.php#L77-L140), [ShiftModal.tsx](file:///c:/laragon/www/SalamPOS/frontend/src/features/sales/ShiftModal.tsx#L49) & `#L215`.
- **Permasalahan:** Z-report shift tidak seimbang bila ada refund tunai, celah akses antar-shift, dan pemilihan mesin kasir tidak berfungsi.
- **Dampak Bisnis:** Kasir dituduh kurang kas secara keliru; pihak tak berwenang dapat menutup/memanipulasi shift kasir lain.
- **Tingkat Prioritas:** **HIGH**
- **Rekomendasi:** Kurangi refund tunai di `closeShift()`, tambahkan otorisasi pemilik/supervisor + cabang, sediakan `GET /pos/registers`, batasi 1 shift aktif per user lintas cabang, dan hubungkan selisih/mutasi kas shift ke GL.
- **Status:** **CONFIRMED**

#### BF-RET-001
- **Nama Proses:** Void / Pembatalan Transaksi Penjualan Selesai
- **Modul:** `Sales`
- **Alur yang Seharusnya:** Supervisor dapat membatalkan (*void*) transaksi POS keliru secara atomik (mengembalikan stok, membatalkan pembayaran/kas shift/piutang/poin loyalti, memposting jurnal balik, dan mencatat audit log).
- **Implementasi Aktual:** Meski enum `sales.status` memiliki `'voided'`, **tidak ada route, controller, maupun service** untuk melakukan void/cancel penjualan.
- **Bukti Teknis:** [api.php (Sales)](file:///c:/laragon/www/SalamPOS/app/Modules/Sales/Routes/api.php#L1-L41).
- **Permasalahan:** Fitur void/pembatalan transaksi POS belum diimplementasikan.
- **Dampak Bisnis:** Kesalahan input kasir tidak dapat dibatalkan secara bersih, merusak omzet, pajak, dan stok.
- **Tingkat Prioritas:** **CRITICAL**
- **Rekomendasi:** Implementasikan `POST /api/v2/pos/sales/{id}/void` dengan otorisasi supervisor dan pembalikan penuh stok, kas/AR, loyalti, jurnal GL, dan audit log.
- **Status:** **NOT IMPLEMENTED**

#### BF-RET-002
- **Nama Proses:** Retur Penjualan & Refund (`SalesReturnService::processReturn`)
- **Modul:** `Sales` / `Finance` / `Inventory` / `CRM`
- **Alur yang Seharusnya:** Retur membedakan barang layak jual vs barang rusak (`sales_return_inspections`), memposting jurnal balik SAK EMKM (Pendapatan, PPN, Kas/AR, Persediaan/HPP), mengurangi `receivables` untuk penjualan tempo, memperbarui `sales.status`, memotong kas shift aktif, menarik balik poin loyalti, memerlukan persetujuan supervisor (non-self-approval), dan mencatat audit log.
- **Implementasi Aktual:** `SalesReturnService::processReturn()` hanya menambah stok (bahkan untuk barang rusak — `sales_return_inspections` tidak dipakai) dan membuat baris `sales_returns`/`payment_refunds`. Tidak ada jurnal GL, tidak ada entri `financial_transactions`, **`receivables` tidak dikurangi untuk penjualan tempo** (pelanggan tetap ditagih 100% meski barang diretur!), `sales.status` tetap `'completed'`, poin loyalti tidak ditarik balik, `approved_by_user_id` di-hardcode sama dengan pembuat retur (self-approval), tanpa `TenantAuditLogger`, dan penomoran `RET-`/`REF-` rawan bentrok (`count() + 1`).
- **Bukti Teknis:** [SalesReturnService.php](file:///c:/laragon/www/SalamPOS/app/Modules/Sales/Application/Services/SalesReturnService.php#L84-L305) | Endpoint: `POST /api/v2/pos/returns` | Tabel: `sales_returns`, `payment_refunds`, `receivables`, `journal_entries`, `cashier_shifts`, `loyalty_transactions`.
- **Permasalahan:** Retur memutus konsistensi antara stok fisik, akuntansi, piutang pelanggan, kas shift, dan poin loyalti.
- **Dampak Bisnis:** Laba rugi & PPN terlalu tinggi, pelanggan kredit ditagih untuk barang yang sudah diretur, barang rusak kembali dijual di POS, dan celah fraud refund oleh kasir.
- **Tingkat Prioritas:** **CRITICAL**
- **Rekomendasi:** Lengkapi `SalesReturnService::processReturn()` dengan kondisi barang (`restock` vs `damaged`), pengurangan `receivables`, posting jurnal balik GL + buku kas, pembaruan `sales.status` & `cashier_shifts`, penarikan poin loyalti, otorisasi supervisor, idempotency key, dan audit log.
- **Status:** **CONFIRMED**

---

### D. Inventori, Pembelian, Moving Average Cost, Transfer & Opname (E1–E6)

#### BF-CAT-001
- **Nama Proses:** Siklus Hidup Master Produk, Varian, & Konversi Satuan
- **Modul:** `Catalog`
- **Alur yang Seharusnya:** Tersedia CRUD penuh produk & varian (edit nama/harga/SKU, aktif/nonaktif, hapus aman dengan proteksi histori transaksi, multi-varian, dan pengaturan `product_unit_conversions`).
- **Implementasi Aktual:** Hanya `GET /products`, `POST /products`, `POST /products/{id}/image`, dan `POST /branch-prices` yang tersedia. `store()` men-hardcode `has_variants = false` (1 varian `'Default'`). Tidak ada endpoint untuk edit produk/harga dasar, nonaktifkan/hapus produk, tambah varian, maupun CRUD konversi satuan. Selain itu, duplikasi SKU/kode/barcode mengembalikan HTTP 500 dengan pesan SQL mentah (`BF-CAT-002`).
- **Bukti Teknis:** [api.php (Catalog)](file:///c:/laragon/www/SalamPOS/app/Modules/Catalog/Routes/api.php#L12-L20), [ProductCatalogController.php](file:///c:/laragon/www/SalamPOS/app/Modules/Catalog/Http/Controllers/ProductCatalogController.php#L312-L601).
- **Permasalahan:** Master katalog hanya bisa dibuat sekali dan tidak dapat diedit, dinonaktifkan, atau dilengkapi varian/satuan.
- **Dampak Bisnis:** Hambatan operasional utama bagi seluruh toko retail/UMKM dalam mengelola harga dan katalog harian.
- **Tingkat Prioritas:** **CRITICAL**
- **Rekomendasi:** Bangun `ProductCatalogService` dan endpoint `GET/PUT/DELETE /products/{id}`, toggle aktif/nonaktif (tolak hard delete jika terpakai di transaksi), CRUD varian, CRUD konversi satuan, serta validasi `Rule::unique` per tenant.
- **Status:** **NOT IMPLEMENTED**

#### BF-PROC-001
- **Nama Proses:** Approval Purchase Order & Expense Voucher (Dead-End Workflow)
- **Modul:** `Procurement` / `Finance`
- **Alur yang Seharusnya:** Saat kebijakan persetujuan PO atau Biaya Operasional diaktifkan, dokumen `pending_approval` dapat disetujui/ditolak oleh approver berwenang via API dan UI.
- **Implementasi Aktual:** Method `PurchaseOrderService::approvePurchaseOrder()` dan `ExpenseService::approveExpenseVoucher()` sudah ada di service layer, namun **tidak ada satu pun route, controller, maupun tombol UI** yang memanggilnya. Dokumen yang masuk `pending_approval` terjebak permanen dan tidak bisa diterima di Goods Receipt atau dicairkan.
- **Bukti Teknis:** [PurchaseOrderService.php](file:///c:/laragon/www/SalamPOS/app/Modules/Procurement/Application/Services/PurchaseOrderService.php#L77-L164), [api.php (Procurement)](file:///c:/laragon/www/SalamPOS/app/Modules/Procurement/Routes/api.php#L21-L25), [ExpenseService.php](file:///c:/laragon/www/SalamPOS/app/Modules/Finance/Application/Services/ExpenseService.php#L98-L190), [api.php (Finance)](file:///c:/laragon/www/SalamPOS/app/Modules/Finance/Routes/api.php#L42-L46).
- **Permasalahan:** Alur approval buntu tanpa endpoint.
- **Dampak Bisnis:** Pengadaan dan pengeluaran operasional macet total jika fitur approval diaktifkan.
- **Tingkat Prioritas:** **HIGH**
- **Rekomendasi:** Ekspos `POST /api/v2/procurement/orders/{id}/approve` (dan `/cancel`) serta `POST /api/v2/finance/expenses/{id}/approve` (dan `/reject`) dengan `role:owner,admin,supervisor`, SoD, dan UI persetujuan.
- **Status:** **CONFIRMED**

#### BF-PROC-002
- **Nama Proses:** Goods Receipt (Idempotensi Parsial, Konversi Satuan, & Landed Cost)
- **Modul:** `Procurement` / `Inventory`
- **Alur yang Seharusnya:** Penerimaan barang parsial bersifat idempoten, mengonversi satuan PO ke satuan dasar, dan mengalokasikan landed cost menggunakan fallback harga PO bila `unit_cost` tidak diisi.
- **Implementasi Aktual:**
  1. `GoodsReceiptService::receiveFromPurchaseOrder()` tidak memiliki *idempotency key* — retry penerimaan parsial (misal 20 dari 100) menggandakan stok menjadi +40.
  2. Tidak memanggil `UnitConversionService::convertToBaseUnit()` (1 Box masuk sebagai 1 Pcs).
  3. Menghitung `$totalInboundValue` dari `$itemInput['unit_cost'] ?? 0` (bukan fallback `$poItem->unit_price`), sehingga bila `unit_cost` dikosongkan, `PurchaseLandedCost` dibuat namun **Rp0 dialokasikan** ke HPP.
- **Bukti Teknis:** [GoodsReceiptService.php](file:///c:/laragon/www/SalamPOS/app/Modules/Procurement/Application/Services/GoodsReceiptService.php#L94-L226), [ProcurementController.php](file:///c:/laragon/www/SalamPOS/app/Modules/Procurement/Http/Controllers/ProcurementController.php#L382-L446).
- **Permasalahan:** Risiko stok ganda pada retry parsial, salah kuantitas multi-satuan, dan landed cost hilang dari HPP.
- **Dampak Bisnis:** Inflasi stok dan distorsi HPP/margin.
- **Tingkat Prioritas:** **HIGH**
- **Rekomendasi:** Tambahkan `client_receipt_uuid` idempoten (seperti `QuickPurchaseService`), terapkan konversi satuan dasar, dan gunakan fallback `$poItem->unit_price` sebelum alokasi landed cost.
- **Status:** **CONFIRMED**

#### BF-PROC-003
- **Nama Proses:** Sinkronisasi Pelunasan Utang Usaha (`payables`) ke `supplier_invoices`
- **Modul:** `Finance` / `Procurement`
- **Alur yang Seharusnya:** Melunasi utang via `POST /api/v2/finance/payables/{id}/settle` otomatis memperbarui `paid_amount`, `outstanding_amount`, dan `status` pada `supplier_invoices` terkait.
- **Implementasi Aktual:** `AccountsPayableService::settlePayment()` hanya memperbarui tabel `payables` dan **tidak pernah menyentuh `supplier_invoices`**. Halaman profil supplier dan daftar tagihan pembelian permanen menampilkan faktur yang sudah lunas sebagai `unpaid`. Selain itu, `paymentMethodId` yang divalidasi tidak pernah dicatat ke tabel `payments`.
- **Bukti Teknis:** [AccountsPayableService.php](file:///c:/laragon/www/SalamPOS/app/Modules/Finance/Application/Services/AccountsPayableService.php#L80-L207), [ProcurementController.php](file:///c:/laragon/www/SalamPOS/app/Modules/Procurement/Http/Controllers/ProcurementController.php#L149-L152) & `#L452-L468`.
- **Permasalahan:** Desinkronisasi permanen antara sub-buku Utang dan Faktur Supplier.
- **Dampak Bisnis:** Risiko membayar tagihan supplier dua kali.
- **Tingkat Prioritas:** **CRITICAL**
- **Rekomendasi:** Perbarui baris `supplier_invoices` terkait secara atomik di dalam transaksi `AccountsPayableService::settlePayment()`.
- **Status:** **CONFIRMED**

#### BF-PROC-004
- **Nama Proses:** 3-Way Matching Supplier Invoice, Pajak/Diskon Baris, PPN Masukan, & Retur Pembelian
- **Modul:** `Procurement` / `Finance`
- **Alur yang Seharusnya:** 3-Way Matching menegakkan kecocokan item terhadap PO/GR; diskon/pajak per baris masuk total faktur; PPN Masukan dipisah dari nilai persediaan; retur pembelian tersedia; supplier nonaktif ditolak di PO.
- **Implementasi Aktual:**
  1. Jika `goods_receipt_item_id` dan `product_variant_id` dikosongkan (`nullable`), 3-Way Matching dilewati sepenuhnya.
  2. Total faktur hanya menghitung `subtotal - header_discount + header_tax` (mengabaikan diskon & pajak per baris).
  3. Jurnal `SupplierInvoiceService` memasukkan PPN Masukan ke `1-1400 Persediaan Barang` (bukan akun PPN Masukan terpisah), dan `recordLandedCost()` tidak memposting jurnal GL sama sekali.
  4. **Retur Pembelian (`purchase_returns`) belum diimplementasikan** (hanya ada tabel migrasi), dan `PurchaseOrderService` tidak mengecek `suppliers.is_active = true`.
- **Bukti Teknis:** [SupplierInvoiceService.php](file:///c:/laragon/www/SalamPOS/app/Modules/Procurement/Application/Services/SupplierInvoiceService.php#L134-L254), `#L344-L370`, `#L462-L495`, [PurchaseOrderService.php](file:///c:/laragon/www/SalamPOS/app/Modules/Procurement/Application/Services/PurchaseOrderService.php#L41-L47).
- **Permasalahan:** Celah verifikasi faktur supplier, kesalahan klasifikasi PPN Masukan, dan ketiadaan retur pembelian.
- **Dampak Bisnis:** Potensi kelebihan bayar supplier, nilai persediaan tidak sinkron dengan GL, dan tidak ada alur resmi retur ke supplier.
- **Tingkat Prioritas:** **HIGH**
- **Rekomendasi:** Wajibkan referensi item pada 3-Way Matching, hitung total dari baris, pisahkan akun PPN Masukan (`1-1500`), posting jurnal GL pada `recordLandedCost()`, validasi `is_active` supplier, dan implementasikan `PurchaseReturnService`.
- **Status:** **CONFIRMED** (Retur Pembelian: **NOT IMPLEMENTED**)

#### BF-INV-001
- **Nama Proses:** Valuasi Stock Opname & Moving Average Cost (`average_unit_cost` Typo)
- **Modul:** `Inventory` / `Finance`
- **Alur yang Seharusnya:** Stock Opname mengambil HPP dari `inventory_cost_balances.moving_average_cost` per `(tenant_id, warehouse_id, product_variant_id)` untuk menghitung selisih biaya dan memposting jurnal GL.
- **Implementasi Aktual:** `StockOpnameService::resolveVariantUnitCost()` membaca `$costBal->average_unit_cost` (**kolom tidak ada**; nama kolom sebenarnya `moving_average_cost`), sehingga selalu `0.0`! Fallback-nya mengecek tabel/kolom yang tidak ada lalu meng-query `goods_receipt_items` **tanpa filter `tenant_id` dan `warehouse_id`**. Akibatnya, valuasi opname menjadi `Rp0`, jurnal GL tidak terposting, dan opname surplus memanggil `recordStockIn(..., unitCost: 0.0)` yang **mendilusi MAC gudang mendekati `0`**.
- **Bukti Teknis:** [StockOpnameService.php](file:///c:/laragon/www/SalamPOS/app/Modules/Inventory/Application/Services/StockOpnameService.php#L244-L367) & `#L490-L542`.
- **Permasalahan:** Bug kolom fatal merusak valuasi opname, akuntansi selisih stok, dan HPP Moving Average.
- **Dampak Bisnis:** Nilai persediaan, beban susut (*shrinkage*), dan HPP pasca-opname rusak parah.
- **Tingkat Prioritas:** **CRITICAL**
- **Rekomendasi:** Ganti `resolveVariantUnitCost()` dengan `MovingAverageCostService::resolveReferenceUnitCost($tenantId, $warehouseId, $variantId)` dan kirim `null` (bukan `0.0`) bila biaya tidak diketahui.
- **Status:** **CONFIRMED**

#### BF-INV-002
- **Nama Proses:** Penyesuaian Stok Manual (`/inventory/adjust`), Concurrency MAC, & Alur Stock Opname
- **Modul:** `Inventory` / `Finance`
- **Alur yang Seharusnya:** Penyesuaian stok manual memposting jurnal GL, mengunci `on_hand_qty` dalam transaksi, mencegah baris `inventory_balances` ganda pada stok awal konkuren, dan opname hanya dapat disesuaikan setelah berstatus `completed` dengan `blind count` tersembunyi.
- **Implementasi Aktual:**
  1. `InventoryController::adjust()` tidak memposting jurnal GL sama sekali; untuk `adjustment_type = 'set'`, ia membaca `available_qty` di luar transaksi/lock (race condition & selisih salah saat ada `reserved_qty`).
  2. `inventory_balances` memiliki `UNIQUE(warehouse_id, warehouse_location_id, product_variant_id)` dengan `warehouse_location_id = NULL` — di MySQL `NULL != NULL`, sehingga 2 transaksi stok masuk pertama yang bersamaan dapat membuat **baris saldo ganda** (`BF-MAC-002`).
  3. `InventoryService::recordStockIn()` mencatat `new_cost` (post-blend MAC) alih-alih harga beli masuk aktual di `inventory_transaction_items` (`BF-MAC-001`), dan transfer/retur dengan `unitCost = 0.0` mendilusi MAC tujuan (`BF-MAC-003`).
  4. `StockOpnameService::reconcileAndAdjust()` mengizinkan sesi `in_progress` disesuaikan, `showStockCountSession()` membocorkan `system_qty` saat `is_blind_count = true`, tidak ada tombol/route cancel, dan diam-diam melewati posting GL jika COA belum dipetakan.
- **Bukti Teknis:** [InventoryController.php](file:///c:/laragon/www/SalamPOS/app/Modules/Inventory/Http/Controllers/InventoryController.php#L59-L160), [InventoryService.php](file:///c:/laragon/www/SalamPOS/app/Modules/Inventory/Application/Services/InventoryService.php#L51-L110) & `#L783-L794`, [StockOpnameService.php](file:///c:/laragon/www/SalamPOS/app/Modules/Inventory/Application/Services/StockOpnameService.php#L135-L240).
- **Permasalahan:** Sub-ledger persediaan menyimpang dari GL, celah duplikasi baris stok di MySQL, dan kontrol opname lemah.
- **Dampak Bisnis:** Saldo stok korup di bawah trafik bersamaan dan ketidaksesuaian permanen antara Kartu Stok dan Neraca.
- **Tingkat Prioritas:** **CRITICAL**
- **Rekomendasi:** Pindahkan `adjust()` ke `InventoryService` dengan `lockForUpdate()` pada `on_hand_qty` + posting GL wajib; perbaiki keunikan baris `inventory_balances` untuk `warehouse_location_id IS NULL`; perbaiki state machine & blind-count opname.
- **Status:** **CONFIRMED**

#### BF-INV-003
- **Nama Proses:** Transfer Antar-Gudang (Exception In-Transit, Idempotensi Parsial) & Reorder Point
- **Modul:** `Inventory` / `Procurement`
- **Alur yang Seharusnya:** Barang hilang/ditolak saat `in_transit` memiliki alur penyelesaian; penerimaan transfer parsial idempoten; Reorder Point memperhitungkan `max_stock_qty`, PO terbuka, dan terhubung ke pembuatan PO.
- **Implementasi Aktual:**
  1. Tidak ada endpoint untuk menutup/mengembalikan barang `in_transit` yang hilang/rusak (stok terkatung permanen). `receiveTransfer()` belum idempoten (retry parsial menggandakan stok masuk) dan `createStockTransfer()` tidak mencegah duplikasi `product_variant_id`.
  2. `getLowStockAlerts()` mengabaikan `max_stock_qty`, tidak mengurangi PO/transfer yang sedang berjalan, tidak memfilter produk nonaktif, dan belum memiliki jembatan pembuatan PO otomatis.
- **Bukti Teknis:** [InventoryService.php](file:///c:/laragon/www/SalamPOS/app/Modules/Inventory/Application/Services/InventoryService.php#L472-L933).
- **Permasalahan:** Risiko stok hilang permanen di transit, duplikasi penerimaan parsial, dan saran reorder kurang akurat.
- **Dampak Bisnis:** Stok tidak seimbang saat terjadi selisih pengiriman dan potensi kelebihan beli (*over-ordering*).
- **Tingkat Prioritas:** **HIGH**
- **Rekomendasi:** Tambahkan `close-with-variance` / `return-to-source` untuk transfer `in_transit`, tambahkan *idempotency key* pada `receiveTransfer()`, dan sempurnakan formula & integrasi PO pada Reorder Point.
- **Status:** **CONFIRMED** (Reorder Point: **PARTIAL**)

---

### E. Keuangan, Akuntansi SAK EMKM & Laporan (F & H)

#### BF-FIN-001
- **Nama Proses:** Neraca (*Balance Sheet*) Lintas Tahun Buku & Tutup Buku Periode Akuntansi
- **Modul:** `Finance`
- **Alur yang Seharusnya:** Neraca selalu seimbang (`Aset = Kewajiban + Ekuitas`) lintas tahun buku, didukung proses tutup periode (`accounting_periods`) dan jurnal penutup ke Laba Ditahan (`3-1200`).
- **Implementasi Aktual:** `FinancialReportService::getBalanceSheet()` menghitung Aset/Kewajiban/Ekuitas secara kumulatif (`<= as_of_date`), tetapi menghitung `Laba Periode Berjalan` (`3-PROFIT`) hanya untuk tahun berjalan (`startOfYear()` s/d `as_of_date`). Tidak ada endpoint/service untuk menutup periode atau membuat jurnal penutup tahunan.
- **Bukti Teknis:** [FinancialReportService.php](file:///c:/laragon/www/SalamPOS/app/Modules/Finance/Application/Services/FinancialReportService.php#L132-L276), [api.php (Finance)](file:///c:/laragon/www/SalamPOS/app/Modules/Finance/Routes/api.php#L1-L52).
- **Permasalahan:** Mulai 1 Januari tahun berikutnya, seluruh laba tahun sebelumnya hilang dari Ekuitas sehingga `is_balanced = false` secara permanen.
- **Dampak Bisnis:** Neraca tidak valid untuk pelaporan pajak, bank, maupun audit tahunan.
- **Tingkat Prioritas:** **CRITICAL**
- **Rekomendasi:** Hitung akumulasi laba tahun-tahun sebelumnya yang belum ditutup ke Laba Ditahan di `getBalanceSheet()`, serta implementasikan alur Period Close & Year-End Closing Journal.
- **Status:** **CONFIRMED**

#### BF-FIN-002
- **Nama Proses:** Rekonsiliasi Bank & Sub-Modul Keuangan Belum Lengkap (Transfer Kas/Bank, Pendapatan Lain, CRUD COA)
- **Modul:** `Finance`
- **Alur yang Seharusnya:** Rekonsiliasi bank membandingkan saldo rekening koran terhadap saldo buku per `statement_date` dengan pencocokan per item (`financial_reconciliation_items`) dan jurnal penyesuaian biaya/bunga bank; tersedia alur transfer antar kas/bank (`financial_transfers`) dan pendapatan non-penjualan (`other_incomes`).
- **Implementasi Aktual:** `ExpenseService::createBankReconciliation()` hanya mencatat snapshot perbandingan terhadap `current_balance` saat ini (mengabaikan `statement_date`), tabel `financial_reconciliation_items` tidak pernah dipakai, dan tidak ada endpoint pencocokan/penyesuaian/finalisasi. Selain itu, tabel `financial_transfers`, `other_incomes`, `receivable_adjustments`, `payable_adjustments` ada di skema DB namun belum memiliki route/service sama sekali.
- **Bukti Teknis:** [ExpenseService.php](file:///c:/laragon/www/SalamPOS/app/Modules/Finance/Application/Services/ExpenseService.php#L326-L365), [api.php (Finance)](file:///c:/laragon/www/SalamPOS/app/Modules/Finance/Routes/api.php#L1-L52).
- **Permasalahan:** Rekonsiliasi bank baru berupa pencatat saldo sederhana; setoran kas kasir ke bank tidak punya alur resmi.
- **Dampak Bisnis:** Rekonsiliasi mundur (*back-dated*) selalu menghasilkan selisih palsu dan operasional kas-ke-bank terpaksa lewat jurnal manual.
- **Tingkat Prioritas:** **MEDIUM**
- **Rekomendasi:** Hitung saldo buku per `statement_date`, aktifkan pencocokan `financial_reconciliation_items`, dan implementasikan endpoint `financial_transfers` & `other_incomes`.
- **Status:** **PARTIAL** / **NOT IMPLEMENTED**

#### BF-FIN-003
- **Nama Proses:** Ringkasan Pajak & Pembulatan (`getTaxAndRoundingSummary`)
- **Modul:** `Finance`
- **Alur yang Seharusnya:** Menggunakan `$user->resolveActiveTenantId()`, menegakkan scope cabang, dan memotong retur penjualan.
- **Implementasi Aktual:** `AccountingController::getTaxAndRoundingSummary()` membaca `$request->header('X-Tenant-ID')` langsung, tanpa filter cabang dan tanpa memotong retur.
- **Bukti Teknis:** [AccountingController.php](file:///c:/laragon/www/SalamPOS/app/Modules/Finance/Http/Controllers/AccountingController.php#L190-L234) | Endpoint: `GET /api/v2/finance/reports/tax-rounding-summary`.
- **Permasalahan:** Resolusi tenant tidak konsisten, isolasi cabang hilang, dan nilai pajak terlalu tinggi bila ada retur.
- **Dampak Bisnis:** Supervisor cabang melihat pajak seluruh tenant dan nominal PPN tidak net terhadap retur.
- **Tingkat Prioritas:** **MEDIUM**
- **Rekomendasi:** Gunakan `$user->resolveActiveTenantId()`, `resolveValidatedBranchId()`, dan kurangi pajak dari retur.
- **Status:** **CONFIRMED**

#### BF-RPT-001
- **Nama Proses:** Pengurangan Retur Penjualan & Konsistensi 2 Laporan Laba Rugi
- **Modul:** `Reporting` / `Finance`
- **Alur yang Seharusnya:** Seluruh laporan omzet, produk terlaris, performa kasir, pajak, dan Laba Rugi memotong retur penjualan, dan Laba Rugi di `Reporting` selaras dengan `Finance`.
- **Implementasi Aktual:**
  1. `AnalyticsAggregationService` dan `TenantReportsController` tidak pernah memotong `sales_returns`/`sales_return_items` (semua nota retur penuh tetap dihitung sebagai omzet 100%).
  2. `TenantReportsController::financePnl()` menghitung dari tabel operasional `sales` + `expenses`, sementara `FinancialReportService::getProfitAndLoss()` menghitung dari `journal_entries` (yang kosong penjualan kasir karena `BF-POS-001`), menghasilkan 2 angka Laba Rugi yang bertolak belakang total.
- **Bukti Teknis:** [AnalyticsAggregationService.php](file:///c:/laragon/www/SalamPOS/app/Modules/Reporting/Application/Services/AnalyticsAggregationService.php#L158-L466), [TenantReportsController.php](file:///c:/laragon/www/SalamPOS/app/Modules/Reporting/Http/Controllers/TenantReportsController.php#L532-L1920), [FinancialReportService.php](file:///c:/laragon/www/SalamPOS/app/Modules/Finance/Application/Services/FinancialReportService.php#L15-L127).
- **Permasalahan:** Omzet, laba kotor, dan pajak selalu menggelembung saat ada retur; dua laporan Laba Rugi menampilkan angka berbeda jauh.
- **Dampak Bisnis:** Keputusan manajemen dan pelaporan pajak didasarkan pada angka palsu.
- **Tingkat Prioritas:** **CRITICAL**
- **Rekomendasi:** Kurangi `sales_returns` di seluruh agregasi penjualan/pajak/laba, dan satukan sumber kebenaran Laba Rugi setelah `BF-POS-001` diperbaiki.
- **Status:** **CONFIRMED**

#### BF-RPT-002
- **Nama Proses:** Ekspor Streaming CSV (`ReportStreamingExporterService`)
- **Modul:** `Reporting`
- **Alur yang Seharusnya:** Data CSV identik dengan laporan UI (hanya transaksi `completed`, zona waktu tenant, formula laba kotor net pajak, dan nama kolom DB akurat).
- **Implementasi Aktual:** Ditemukan 6 cacat sekaligus:
  1. `streamSalesTransactions` & `streamSalesItems` tidak memfilter `status = 'completed'` (nota batal/draft ikut terekspor).
  2. Memakai `whereDate()` zona waktu server, bukan batas tanggal zona waktu tenant (`toAppDateBounds()`).
  3. `streamSalesItems` menghitung Subtotal Netto & Gross Profit dari `$item->total` (termasuk pajak), berbeda dari UI (`subtotal - discount_amount`).
  4. **4 nama kolom DB salah:** `movement_type` (seharusnya `transaction_type`), `$product->name` (seharusnya `product_name`), `transaction_count` (seharusnya `total_orders`), dan `cash_movements.movement_type` (seharusnya `type` → kolom Kas Masuk/Keluar di CSV **selalu `0.00`**!).
- **Bukti Teknis:** [ReportStreamingExporterService.php](file:///c:/laragon/www/SalamPOS/app/Modules/Reporting/Application/Services/ReportStreamingExporterService.php#L107-L385) | Endpoint: `GET /api/v2/reporting/export/stream`.
- **Permasalahan:** File CSV hasil unduhan korup/berisi angka `0.00` dan tidak cocok dengan tampilan layar.
- **Dampak Bisnis:** Ekspor laporan untuk akuntan/owner tidak dapat digunakan.
- **Tingkat Prioritas:** **CRITICAL**
- **Rekomendasi:** Perbaiki keempat nama kolom DB, tambahkan filter `status = 'completed'` + `whereNull('deleted_at')`, gunakan `toAppDateBounds()`, dan samakan formula laba kotor dengan UI.
- **Status:** **CONFIRMED**

#### BF-RPT-003
- **Nama Proses:** Ringkasan Harian Eksekutif, Laporan Arus Kas, Truncation KPI, Soft-Delete, & Tenant Fallback
- **Modul:** `Reporting`
- **Alur yang Seharusnya:** Ringkasan harian menampilkan kas fisik aktual & tanggal target; Arus Kas mencakup pelunasan piutang & refund; KPI dihitung sebelum `LIMIT`; query raw mengecualikan `deleted_at`; `getSchedules()` menggunakan `resolveTenantId()`.
- **Implementasi Aktual:**
  1. `DailyExecutiveSummaryService::generateSummary()` menjumlahkan `closing_cash_actual` (kolom salah; seharusnya `actual_cash` → **Kas Fisik selalu `Rp0`**) dan tidak meneruskan `period: 'custom'` sehingga tanggal historis diabaikan.
  2. `TenantReportsController::financeCashflow()` tidak memasukkan pelunasan piutang (`receivable_payment`), `payment_refunds`, dan `cash_movements`.
  3. 7 laporan (`financeCashflow`, `salesByCustomer`, `salesDiscountsTax`, `procurementOrders`, `financeTax`, `salesReturns`, `inventoryTransfers`) menghitung total KPI dengan `array_sum()` **setelah `->limit(100..250)`**, sehingga total bulanan/tahunan terpotong!
  4. Query raw `DB::table('sales')` di Reporting Center lupa menambahkan `whereNull('deleted_at')`.
  5. `AnalyticsDashboardController::getSchedules()` memakai `$user?->tenant_id ?? 1` (risiko kebocoran lintas tenant ke Tenant #1 bagi user multi-tenant).
  6. Label laporan masih menyebut `"HPP (FIFO)"` padahal perhitungan menggunakan Moving Average (MAC).
- **Bukti Teknis:** [DailyExecutiveSummaryService.php](file:///c:/laragon/www/SalamPOS/app/Modules/Reporting/Application/Services/DailyExecutiveSummaryService.php#L49-L67), [TenantReportsController.php](file:///c:/laragon/www/SalamPOS/app/Modules/Reporting/Http/Controllers/TenantReportsController.php#L857-L2356), [AnalyticsDashboardController.php](file:///c:/laragon/www/SalamPOS/app/Modules/Reporting/Http/Controllers/AnalyticsDashboardController.php#L299-L310).
- **Permasalahan:** Beberapa laporan menghasilkan angka terpotong/nol dan terdapat 1 titik kebocoran tenant di jadwal laporan.
- **Dampak Bisnis:** Laporan eksekutif & arus kas tidak akurat; risiko kebocoran jadwal laporan lintas tenant.
- **Tingkat Prioritas:** **HIGH**
- **Rekomendasi:** Perbaiki kolom `actual_cash` + `period: 'custom'`, lengkapi sumber `financeCashflow`, hitung KPI SQL sebelum `LIMIT`, tambahkan `whereNull('deleted_at')`, gunakan `resolveTenantId()` di `getSchedules()`, dan ganti label `FIFO` → `Moving Average (MAC)`.
- **Status:** **CONFIRMED**

---

### F. Toko Online, Omnichannel/Marketplace, Workflow, Integritas & UX (G1–G3, I, J, K)

#### BF-ECOM-001
- **Nama Proses:** Reservasi Stok Pesanan Online Tanpa Kedaluwarsa (TTL)
- **Modul:** `Omnichannel` / `Inventory`
- **Alur yang Seharusnya:** Reservasi stok pesanan online yang belum dibayar otomatis dilepas setelah TTL (`expires_at`, default 30 menit) melalui scheduler, dan pesanan `pending` dibatalkan otomatis.
- **Implementasi Aktual:** `InventoryService::reserveStock()` mengisi `expires_at` dan menaikkan `reserved_qty` (mengurangi `available_qty` di POS dan Toko Online), namun **tidak ada scheduler command maupun pengecekan lazy** yang pernah melepas reservasi kedaluwarsa. Endpoint checkout publik juga belum memiliki rate limiter ketat.
- **Bukti Teknis:** [InventoryService.php](file:///c:/laragon/www/SalamPOS/app/Modules/Inventory/Application/Services/InventoryService.php#L246-L309), [console.php](file:///c:/laragon/www/SalamPOS/routes/console.php#L19-L51).
- **Permasalahan:** Pesanan belum dibayar/ditinggalkan mengunci stok POS dan webstore secara permanen (celah DoS pengosongan stok).
- **Dampak Bisnis:** Toko kehabisan stok jualan di POS akibat keranjang/pesanan online yang ditinggalkan atau diserang bot.
- **Tingkat Prioritas:** **CRITICAL**
- **Rekomendasi:** Tambahkan command terjadwal per menit `inventory:release-expired-reservations` di `routes/console.php` untuk melepas reservasi kedaluwarsa + membatalkan `SalesOrder` pending, serta pasang throttle pada checkout publik.
- **Status:** **CONFIRMED**

#### BF-ECOM-002
- **Nama Proses:** Kelengkapan Checkout Toko Online (Ongkir, Bukti Bayar, Kupon, Tracking, Fulfillment)
- **Modul:** `Omnichannel` (`Online Store`)
- **Alur yang Seharusnya:** Pelanggan mendapat perhitungan ongkir, dapat memakai kupon, melihat instruksi transfer/QRIS + unggah bukti bayar, melacak status pesanan, dan pengiriman tercatat di `order_fulfillments`/`shipments`.
- **Implementasi Aktual:** `PublicStorefrontController::checkout()` selalu men-set `shipping_cost = 0`, tidak memanggil `CouponRedemptionService`, tidak menyediakan endpoint upload bukti bayar maupun pelacakan pesanan, keranjang hanya di `useState` React (hilang saat refresh), dan `updateOrderStatus()` hanya menulis nomor resi ke teks `notes` tanpa mengisi tabel `order_fulfillments`/`shipments`.
- **Bukti Teknis:** [api.php (Omnichannel)](file:///c:/laragon/www/SalamPOS/app/Modules/Omnichannel/Routes/api.php#L11-L13), [PublicStorefrontController.php](file:///c:/laragon/www/SalamPOS/app/Modules/Omnichannel/Http/Controllers/PublicStorefrontController.php#L245-L383), [OmnichannelOrderController.php](file:///c:/laragon/www/SalamPOS/app/Modules/Omnichannel/Http/Controllers/OmnichannelOrderController.php#L816-L852), [PublicStorefrontPage.tsx](file:///c:/laragon/www/SalamPOS/frontend/src/features/omnichannel/PublicStorefrontPage.tsx#L22-L180).
- **Permasalahan:** Alur e-commerce berhenti di pembuatan pesanan dasar dan bergantung pada konfirmasi WhatsApp manual.
- **Dampak Bisnis:** Konversi rendah dan beban kerja manual tinggi bagi admin toko.
- **Tingkat Prioritas:** **HIGH**
- **Rekomendasi:** Hubungkan `shipping_rates`, `CouponRedemptionService`, endpoint bukti bayar & tracking publik, persistensi keranjang `localStorage`, serta tabel `order_fulfillments`/`shipments`.
- **Status:** **PARTIAL**

#### BF-OMNI-001
- **Nama Proses:** Integrasi Pesanan Online ke Akuntansi, Pembatalan Pasca-Konfirmasi, Pajak, & Pembayaran
- **Modul:** `Omnichannel` ↔ `Sales` ↔ `Finance` ↔ `Inventory`
- **Alur yang Seharusnya:** Konfirmasi pesanan online memposting jurnal SAK EMKM (termasuk pajak & biaya marketplace), mewajibkan `payment_method_id`, dan melarang pembatalan langsung setelah dikonfirmasi (harus lewat alur Retur/Void).
- **Implementasi Aktual:**
  1. **0 Jurnal GL:** `OmnichannelOrderService::confirmOrder()` hanya memotong stok, membuat `Sale`/`Payment`, dan menulis outbox `omnichannel.order.confirmed` yang tidak punya listener → **0 jurnal akuntansi**.
  2. **Pembatalan Pasca-Konfirmasi Merusak Data:** `cancelOrder()` hanya memblokir `['cancelled', 'completed']`, sehingga pesanan `confirmed`/`processing`/`shipped`/`delivered` tetap bisa dibatalkan! Pembatalan tersebut hanya mengubah `sales_orders.status = 'cancelled'` tanpa membatalkan `Sale`, `Payment`, maupun mengembalikan `inventory_balances`.
  3. **Pajak selalu `0` & Paid Sale tanpa `Payment`:** `createOnlineOrder()` men-hardcode `tax_amount = 0.0`; `confirmOrder()` mengizinkan `payment_method_id = null` namun tetap menandai `Sale` sebagai `paid` tanpa baris `payments`; duplikasi varian dalam 1 order error saat `fulfillReservation`; dan controller masih memakai `$user->tenant_id` alih-alih `$this->resolveTenantId($request)`.
  *(Catatan positif: pada jalur normal `createOnlineOrder → confirmOrder`, pemotongan stok tidak ganda karena `reserveStock` hanya menaikkan `reserved_qty` dan `fulfillReservation` memotong `on_hand_qty` sekali.)*
- **Bukti Teknis:** [OmnichannelOrderService.php](file:///c:/laragon/www/SalamPOS/app/Modules/Omnichannel/Application/Services/OmnichannelOrderService.php#L83-L440), [OmnichannelOrderController.php](file:///c:/laragon/www/SalamPOS/app/Modules/Omnichannel/Http/Controllers/OmnichannelOrderController.php#L86-L150).
- **Permasalahan:** Desinkronisasi kritis antara pesanan online, penjualan POS, stok, pajak, dan akuntansi.
- **Dampak Bisnis:** Penjualan online hilang dari Laba Rugi, pesanan batal tetap dihitung omzet & stok hilang, serta PPN online tidak tercatat.
- **Tingkat Prioritas:** **CRITICAL**
- **Rekomendasi:** Posting jurnal GL di dalam transaksi `confirmOrder()`, batasi `cancelOrder()` hanya untuk status `pending`, hitung pajak via `TaxCalculationService`, wajibkan `payment_method_id`, dan gunakan `$this->resolveTenantId($request)`.
- **Status:** **CONFIRMED**

#### BF-MKT-001
- **Nama Proses:** Sinkronisasi Marketplace (Shopee, Tokopedia, TikTok Shop)
- **Modul:** `Omnichannel` (`Marketplace`)
- **Alur yang Seharusnya:** Membedakan secara jujur antara integrasi API eksternal nyata vs pemetaan lokal/simulasi.
- **Implementasi Aktual:** Pemetaan kanal/akun/SKU lokal dan penerima webhook generik ber-HMAC sudah ada, **tetapi tidak ada satu pun integrasi HTTP API keluar ke Shopee/Tokopedia/TikTok** (`0` panggilan `Http::`/Guzzle di `app/Modules/Omnichannel/`). Tombol *"Sinkronisasi Sekarang"* (`POST /api/v2/omnichannel/sync`) hanya menghitung baris `inventory_balances` lokal lalu menulis log sukses palsu (`status = 'success'`).
- **Bukti Teknis:** [OmnichannelOrderController.php](file:///c:/laragon/www/SalamPOS/app/Modules/Omnichannel/Http/Controllers/OmnichannelOrderController.php#L479-L537) & `#L922-L1208`.
- **Permasalahan:** UI mengklaim sinkronisasi berhasil padahal hanya simulasi lokal.
- **Dampak Bisnis:** Risiko *overselling* dan penalti marketplace bila merchant mengira stok benar-benar tersinkron otomatis.
- **Tingkat Prioritas:** **HIGH**
- **Rekomendasi:** Pastikan `ADD-MKT` tetap berstatus *Belum Dijual*, beri label jujur *"Connector Lokal / Webhook (Beta)"* di UI, dan jangan tampilkan pesan sukses sinkronisasi palsu sebelum adapter Open API resmi tersedia.
- **Status:** **NOT IMPLEMENTED** (API Eksternal) / **PARTIAL** (Mapping & Webhook Lokal)

#### BF-WF-001
- **Nama Proses:** Audit Trail Operasional Lintas Modul (`TenantAuditLogger`) & Self-Approval
- **Modul:** `Sales` / `Inventory` / `Finance` / `Procurement` / `CRM` / `Omnichannel`
- **Alur yang Seharusnya:** Seluruh perubahan sensitif (stok, retur, diskon, jurnal manual, AR/AP, PO/GR, reseller KYC, konfirmasi/batal order) tercatat di `audit_logs` dan tidak mengizinkan *self-approval*.
- **Implementasi Aktual:** `TenantAuditLogger` hanya dipanggil di `StoreSettingsController`, `ProductCatalogController`, `AuthController`, `TenantExperienceController`, dan hapus gudang. **0 pemanggilan audit log** di `Sales`, mutasi `Inventory`, `Finance`, `Procurement`, approval `CRM` reseller, dan `Omnichannel`. Selain itu, `approveTransfer()`, `reconcileAndAdjust()` opname, dan `processReturn()` mengizinkan pembuat dokumen menyetujui permintaannya sendiri (*self-approval*).
- **Bukti Teknis:** [InventoryService.php](file:///c:/laragon/www/SalamPOS/app/Modules/Inventory/Application/Services/InventoryService.php#L586-L608), [StockOpnameService.php](file:///c:/laragon/www/SalamPOS/app/Modules/Inventory/Application/Services/StockOpnameService.php#L222-L240), [SalesReturnService.php](file:///c:/laragon/www/SalamPOS/app/Modules/Sales/Application/Services/SalesReturnService.php#L299).
- **Permasalahan:** Titik buta audit pada hampir seluruh transaksi finansial & stok serta tidak adanya *Segregation of Duties*.
- **Dampak Bisnis:** Tidak dapat menelusuri penyebab selisih kas, penghapusan stok, atau persetujuan retur ilegal.
- **Tingkat Prioritas:** **HIGH**
- **Rekomendasi:** Instrumentasikan `TenantAuditLogger::logInternal()` pada seluruh mutasi kritis di 6 modul tersebut dan tegakkan `created_by_user_id !== $approverId` (kecuali `owner`).
- **Status:** **CONFIRMED**

#### BF-INT-001
- **Nama Proses:** Penomoran Dokumen Konkuren, Idempotensi Retry, & Hard-Delete Staf Platform
- **Modul:** `Omnichannel` / `Sales` / `Procurement` / `Finance` / `Platform`
- **Alur yang Seharusnya:** Penomoran dokumen aman di bawah trafik paralel; operasi mutasi mendukung `Idempotency-Key`; staf platform tidak dihapus permanen (*hard delete*).
- **Implementasi Aktual:** Penomoran `SO-`, `INV-ONL-`, `RET-`, `REF-`, `APR-`, `BILL-`, `AP-`, `SHF-` memakai `count() + 1` tanpa kunci baris (rawan error `1062` saat paralel); `createOnlineOrder`, `processReturn`, `createExpenseVoucher`, dan `receiveFromPurchaseOrder` belum punya *idempotency key*; `PlatformConsoleController` mengeksekusi `DB::table('users')->where('id', $id)->delete()` (hard delete) yang berisiko merusak referensi `verified_by_user_id` / `audit_logs`.
- **Bukti Teknis:** [OmnichannelOrderService.php](file:///c:/laragon/www/SalamPOS/app/Modules/Omnichannel/Application/Services/OmnichannelOrderService.php#L45-L50), [SalesReturnService.php](file:///c:/laragon/www/SalamPOS/app/Modules/Sales/Application/Services/SalesReturnService.php#L178-L184), [PlatformConsoleController.php](file:///c:/laragon/www/SalamPOS/app/Modules/Platform/Http/Controllers/PlatformConsoleController.php#L2004-L2005).
- **Permasalahan:** Rawan gagal/duplikat di bawah jaringan lambat atau trafik tinggi, dan potensi data orphan pada audit platform.
- **Dampak Bisnis:** Error checkout/retur saat ramai, duplikasi refund/penerimaan barang, dan putusnya jejak verifikasi invoice.
- **Tingkat Prioritas:** **MEDIUM**
- **Rekomendasi:** Gunakan generator nomor aman-konkurensi, dukung `Idempotency-Key` pada endpoint mutasi kritis, dan ganti hard delete staf platform menjadi deaktivasi (`status = 'inactive'`).
- **Status:** **CONFIRMED**

#### BF-UX-001
- **Nama Proses:** Konfirmasi Pesanan Online oleh Kasir/Admin pada Multi-Tenant & Dialog Native
- **Modul:** `Omnichannel` / `Sales` Frontend
- **Alur yang Seharusnya:** Pilihan default metode bayar mengambil daftar metode bayar aktif milik tenant login dan mengecek `type === 'cash'` untuk tautan shift.
- **Implementasi Aktual:** `OnlineOrdersCashierModal.tsx` men-hardcode `paymentMethodId = ... || 2` dan `paymentMethodId === 1 ? activeShift?.id : undefined`; `OmnichannelScreen.tsx` men-hardcode `useState<number>(2)`. Karena ID `2` hanya milik Tenant #1, **konfirmasi pesanan online langsung gagal `422` pada seluruh tenant selain Tenant #1** jika user tidak mengganti dropdown secara manual, dan pesanan tunai tidak tertaut ke shift. Selain itu, `OmnichannelScreen.tsx` masih memakai 21 panggilan `window.alert()`/`window.confirm()` yang mengganggu UX mobile/WebView.
- **Bukti Teknis:** [OnlineOrdersCashierModal.tsx](file:///c:/laragon/www/SalamPOS/frontend/src/features/sales/OnlineOrdersCashierModal.tsx#L57-L68), [OmnichannelScreen.tsx](file:///c:/laragon/www/SalamPOS/frontend/src/features/omnichannel/OmnichannelScreen.tsx#L107) & `#L281-L608`.
- **Permasalahan:** Fitur konfirmasi pesanan online rusak *out-of-the-box* untuk 99% tenant multi-tenant.
- **Dampak Bisnis:** Kasir/admin toko baru tidak dapat memproses pesanan toko online.
- **Tingkat Prioritas:** **CRITICAL**
- **Rekomendasi:** Inisialisasi `paymentMethodId` dari `paymentMethods[0]?.id` milik tenant, cek shift berdasarkan `method.type === 'cash'`, dan ganti `alert()`/`confirm()` dengan komponen toast/modal in-app.
- **Status:** **CONFIRMED**

---

## 4. Critical Business Issues (Wajib Diperbaiki Sebelum Produksi)

| No | ID | Masalah Kritis | Dampak Utama |
|---|---|---|---|
| 1 | **BF-SAAS-003** | Tenant baru & cabang baru tidak punya baris `branch_warehouse` | Seluruh tenant baru & cabang baru **gagal total** melakukan checkout POS (`ERR_WAREHOUSE_NOT_FOUND`). |
| 2 | **BF-SAAS-001 & 002** | Onboarding masih memuat `pro` (terhapus) & mengaktifkan `starter` gratis Rp0 | Kegagalan registrasi + kebocoran pendapatan SaaS tanpa invoice. |
| 3 | **BF-AUTH-001** | Tidak ada middleware `role:` di `AnalyticsDashboardController`, `Catalog`, & `Inventory` | Kasir bisa mengakses BI/ekspor CSV, ubah harga cabang, dan manipulasi stok. |
| 4 | **BF-POS-001** | `GeneralLedgerService::createSaleJournal()` adalah dead code (0 pemanggil) | Seluruh penjualan POS tunai/QRIS/transfer tidak masuk Laba Rugi, Neraca, maupun Buku Kas. |
| 5 | **BF-PRC-001** | Diskon POS tidak divalidasi terhadap `discount_approval_rules` di backend | Kasir/API bisa memberi diskon 100% tanpa PIN supervisor. |
| 6 | **BF-RET-001 & 002** | Void penjualan belum ada; retur tidak membalik GL, AR tempo, shift, barang rusak, & loyalti | Pelanggan tempo tetap ditagih meski retur; omzet/PPN/kas shift keliru; barang rusak dijual ulang. |
| 7 | **BF-CAT-001** | Tidak ada API Edit/Hapus/Nonaktifkan Produk, Multi-Varian, & Konversi Satuan | Merchant tidak dapat mengelola perubahan harga/nama/status katalog produk. |
| 8 | **BF-INV-001 & 002** | Typo `average_unit_cost` di Stock Opname + `/inventory/adjust` tanpa jurnal GL | Valuasi opname Rp0, HPP MAC terdilusi ke 0, dan Neraca Persediaan menyimpang permanen. |
| 9 | **BF-PROC-003** | Pelunasan Utang (`AccountsPayableService::settlePayment`) tidak memperbarui `supplier_invoices` | Faktur supplier yang sudah dibayar permanen tampil belum lunas (risiko bayar ganda). |
| 10 | **BF-FIN-001** | Neraca menghitung laba YTD tanpa tutup buku tahunan | Neraca otomatis tidak seimbang (`is_balanced = false`) lintas tahun buku. |
| 11 | **BF-RPT-001 & 002** | Retur tidak dipotong di laporan; 2 P&L bertentangan; 4 kolom CSV salah nama | Laporan keuangan/pajak salah dan CSV ekspor berisi kolom kosong/`0.00`. |
| 12 | **BF-ECOM-001** | Reservasi stok online (`inventory_reservations`) tidak pernah kedaluwarsa | Stok POS & online terkunci permanen oleh pesanan tak dibayar / celah DoS. |
| 13 | **BF-OMNI-001** | Order online terkonfirmasi tanpa jurnal GL; order terkonfirmasi masih bisa di-`cancel` | Penjualan online hilang dari akuntansi; pembatalan menyisakan `Sale` & stok hilang (*orphan*). |
| 14 | **BF-UX-001** | Hardcode `paymentMethodId = 2` di `OnlineOrdersCashierModal.tsx` | Konfirmasi order online gagal `422` untuk semua tenant selain Tenant #1. |

---

## 5. Missing Business Logic

1. **Void / Pembatalan Transaksi POS Selesai** (`BF-RET-001`) — belum ada route/service.
2. **Edit, Deaktivasi, Hapus Aman Produk, Multi-Varian, & CRUD Konversi Satuan** (`BF-CAT-001`) — belum ada endpoint.
3. **Retur Pembelian ke Supplier (`purchase_returns` / `supplier_credit_notes`)** (`BF-PROC-004`) — hanya tabel migrasi.
4. **Endpoint Approval PO & Expense Voucher** (`BF-PROC-001`) — service sudah ada namun tidak terekspos di route/UI.
5. **Tutup Periode Akuntansi & Jurnal Penutup Tahunan** (`BF-FIN-001`) — belum ada endpoint/service.
6. **Transfer Kas/Bank (`financial_transfers`), Pendapatan Lain (`other_incomes`), Pembatalan Pembayaran, & Rekonsiliasi Bank Per-Item** (`BF-FIN-002`, `BF-PAY-002`).
7. **Scheduler Pelepasan Reservasi Stok Online Kedaluwarsa** (`BF-ECOM-001`).
8. **Alur Penyelesaian Selisih Barang `in_transit` pada Transfer Gudang** (`BF-INV-003`).
9. **Integrasi API Eksternal Marketplace (Shopee/Tokopedia/TikTok)** (`BF-MKT-001`) — masih simulasi/webhook lokal.
10. **Offboarding Tenant & Prorata Upgrade / Scheduled Downgrade Paket** (`BF-SAAS-004`, `BF-SAAS-007`).

---

## 6. Cross-Module Issues

1. **Sales ↔ Finance:** Penjualan POS tunai/QRIS/transfer tidak memanggil `GeneralLedgerService::createSaleJournal()`; penjualan tempo hanya membuat jurnal AR parsial; retur tidak membalik GL/kas/AR; pelunasan AR tidak memperbarui `sales.payment_status`; mutasi kas & selisih shift tidak masuk GL.
2. **Procurement ↔ Finance:** Pelunasan AP (`payables`) tidak menyinkronkan `supplier_invoices`; GRN dan *landed cost* tidak memposting jurnal GL; PPN Masukan tercampur ke akun Persediaan.
3. **Inventory ↔ Finance:** Penyesuaian stok manual (`/inventory/adjust`) tidak memposting GL; Stock Opname gagal membaca `moving_average_cost` sehingga jurnal GL bernilai Rp0 dan MAC rusak.
4. **SaaS ↔ Inventory ↔ Sales:** Onboarding & tambah cabang tidak mengisi `branch_warehouse` sehingga POS gagal checkout; hapus `branch_warehouse` terakhir mematikan POS cabang.
5. **Omnichannel ↔ Sales ↔ Inventory ↔ Finance:** Konfirmasi order online tidak memposting GL & selalu `tax_amount = 0`; pembatalan order pasca-konfirmasi tidak membatalkan `Sale`/stok; reservasi stok online tidak pernah kedaluwarsa sehingga mengunci stok POS.
6. **Reporting ↔ Sales ↔ Finance:** Laporan penjualan & BI tidak memotong retur; dua endpoint Laba Rugi memakai sumber data berbeda yang tidak sinkron; ekspor CSV memakai kolom DB yang salah.

---

## 7. Business Readiness Matrix

| Domain | Status | Risiko Utama | Prioritas Perbaikan |
|---|---|---|---|
| **Platform SaaS** | **NOT READY** | Onboarding gagal (`PRO` terhapus, `branch_warehouse` kosong), aktivasi `starter` gratis tanpa invoice | **P0 (Critical)** |
| **Tenant Lifecycle** | **NEEDS IMPROVEMENT** | Suspend tidak mencabut token (`/saas/*` masih bisa ditulis), enum `past_due` invalid, expired paid tetap bisa POS | **P1 (High)** |
| **Subscription & Billing** | **NEEDS IMPROVEMENT** | Invoice add-on hilang dari Billing Overview (`INNER JOIN`), upload bukti/reject bisa menimpa status `paid`, race condition `TRIAL→FREE` | **P1 (High)** |
| **Entitlement & Add-on** | **READY WITH LIMITATIONS** | Core engine & anti-double-billing solid; minor bypass `catalog.product_images` saat create product & `CAP-API` belum dipasang | **P2 (Medium)** |
| **User & Permission** | **NOT READY** | Kasir bisa akses BI/CSV/Catalog/Inventory write routes; penurunan role tidak cabut token & desync `user_role_assignments` | **P0 (Critical)** |
| **POS** | **NOT READY** | Jurnal penjualan dead code, approval diskon 100% bypassable, bypass `PricingEngineService` (harga Rp0), multi-unit hardcoded, offline sync ganda | **P0 (Critical)** |
| **Payment** | **NEEDS IMPROVEMENT** | Tombol Tempo hilang di Single Payment, lebih bayar non-tunai korup `change_amount`, pelunasan AR tidak update `sales.payment_status` | **P1 (High)** |
| **Shift Kasir** | **NEEDS IMPROVEMENT** | Refund tunai tidak kurangi `expected_cash`, IDOR pada mutasi/tutup shift, `ShiftModal` kirim `branchId` sebagai `cash_register_id` | **P1 (High)** |
| **Inventory** | **NOT READY** | Tidak ada Edit/Hapus Produk & Varian, typo `average_unit_cost` di Opname, adjust tanpa GL & race condition, tanpa role RBAC | **P0 (Critical)** |
| **Purchasing** | **NEEDS IMPROVEMENT** | `QuickPurchase` baik, tapi AP settle tidak update `supplier_invoices`, approval PO dead-end, GR parsial tanpa idempotensi, tanpa retur beli | **P0 (Critical)** |
| **Moving Average Cost** | **NEEDS IMPROVEMENT** | Rumus inti baik, tapi rusak oleh typo Opname (`unitCost=0`), duplikasi baris MySQL `NULL` unique key, dan zero-cost transfer/return | **P0 (Critical)** |
| **Retur** | **NOT READY** | Void sale belum ada; retur tidak balik GL/AR/shift/loyalti, barang rusak masuk stok jual, self-approval | **P0 (Critical)** |
| **Accounting** | **NOT READY** | 0 jurnal POS kas/online/retur/adjust/landed-cost; Neraca tidak seimbang lintas tahun; approval expense dead-end; rekonsiliasi bank stub | **P0 (Critical)** |
| **Online Store** | **NOT READY** | Reservasi stok tak pernah kedaluwarsa (DoS lock stok POS), tanpa ongkir/bukti bayar/kupon/tracking, bug `paymentMethodId = 2` | **P0 (Critical)** |
| **Omnichannel** | **NOT IMPLEMENTED** *(API)* / **NOT READY** *(Integrasi)* | Sync Shopee/Tokopedia/TikTok hanya simulasi lokal; konfirmasi order tanpa GL/pajak; batal pasca-konfirmasi tinggalkan orphan `Sale` | **P1 (High)** |
| **Reporting** | **NOT READY** | Retur tidak dipotong, 2 P&L kontradiktif, 4 kolom CSV salah nama, Daily Summary kas fisik Rp0, KPI terpotong `LIMIT`, leak `tenant_id ?? 1` | **P0 (Critical)** |
| **Workflow & Approval** | **NOT READY** | Diskon POS bypassable, self-approval stok/retur, PO & Expense approval dead-end, audit log kosong di 6 modul inti | **P0 (Critical)** |
| **Data Integrity** | **NEEDS IMPROVEMENT** | TOCTOU `adjust(set)`, `verifyInvoice` non-atomik, `TRIAL→FREE` race, penomoran `count()+1`, idempotensi kurang di luar POS | **P1 (High)** |

---

## 8. Rekomendasi Prioritas Perbaikan

### Tahap 1: Critical Fixes (Blocker Keamanan, Onboarding & Korupsi Data)
1. **Onboarding & Struktur Cabang–Gudang:** Perbaiki `BF-SAAS-001` (validasi & UI paket), `BF-SAAS-002` (blokir aktivasi berbayar gratis), `BF-SAAS-003` (otomatis buat `branch_warehouse` & `user_warehouse_access`), dan `BF-ORG-001` (proteksi hapus gudang terakhir).
2. **RBAC & Otorisasi Kritis:** Perbaiki `BF-AUTH-001` (middleware `role:owner,admin,supervisor` di Reporting BI, Catalog, Inventory + validasi cabang di `saveBranchPrice`), `BF-AUTH-002` (cabut token & sinkron `user_role_assignments`), dan `BF-RPT-003` (`resolveTenantId()` di `getSchedules()`).
3. **Kontrol Fraud POS & Harga:** Perbaiki `BF-PRC-001` (validasi approval diskon di server) dan `BF-PRC-002` (pakai `PricingEngineService`, blokir manipulasi `unit_price`).
4. **Korupsi Stok & Reservasi Online:** Perbaiki `BF-INV-001` (typo `average_unit_cost` → `moving_average_cost` di Stock Opname), `BF-MAC-002` (cegah duplikasi baris `inventory_balances` di MySQL), `BF-ECOM-001` (scheduler pelepasan reservasi kedaluwarsa), `BF-OMNI-001` (blokir `cancelOrder` pasca-konfirmasi), dan `BF-UX-001` (hapus hardcode `paymentMethodId = 2`).

### Tahap 2: Core Business Flow Fixes (Katalog, Akuntansi POS, Retur, Void & Pembelian)
5. **Master Produk Lengkap:** Implementasikan `BF-CAT-001` (Edit/Nonaktif/Hapus Aman Produk, Multi-Varian, CRUD Konversi Satuan, validasi unique SKU/barcode).
6. **Integrasi Akuntansi SAK EMKM Otomatis:** Perbaiki `BF-POS-001` (hubungkan `GeneralLedgerService::createSaleJournal()` + `financial_transactions` di `PosSalesService::checkout()`), `BF-OMNI-001` (jurnal GL pada konfirmasi online order), `BF-INV-002` (jurnal GL pada `/inventory/adjust`), dan `BF-FIN-001` (Neraca lintas tahun buku & Period Close).
7. **Retur, Void, & Pelunasan AR/AP:** Implementasikan `BF-RET-001` (Void Sale), lengkapi `BF-RET-002` (retur lengkap dengan kondisi barang, jurnal GL, pengurangan AR, kas shift, loyalti, approval), perbaiki `BF-PROC-003` (AP settle sync `supplier_invoices`), dan `BF-PAY-002` (AR collect sync `sales.payment_status`).

### Tahap 3: Integration & Consistency Fixes (Laporan, CSV, Shift, Billing, & Approval)
8. **Laporan & Ekspor CSV Akurat:** Perbaiki `BF-RPT-001` (potong retur & selaraskan P&L), `BF-RPT-002` (4 kolom CSV salah + `completed` + timezone), `BF-RPT-003` (Daily Summary `actual_cash`, Cashflow AR/refund, KPI sebelum `LIMIT`, `whereNull('deleted_at')`).
9. **Shift, Pembayaran, & Procurement:** Perbaiki `BF-SHIFT-001` (refund tunai di `expected_cash`, otorisasi shift, `GET /pos/registers`, 1 shift/user), `BF-PAY-001` (tolak lebih bayar non-tunai, tombol Tempo Single mode), `BF-PROC-001` (ekspos route approval PO & Expense), `BF-PROC-002` (idempotensi GR parsial, konversi satuan, landed cost fallback), dan `BF-PROC-004` (3-Way Matching, PPN Masukan, Retur Pembelian).
10. **Platform Billing & Lifecycle Hardening:** Perbaiki `BF-SAAS-004` (cabut token suspend, enum `tenant_subscriptions`), `BF-SAAS-005` (`leftJoin` Billing Overview), `BF-SAAS-006` (state guard `upload-proof` & `verifyInvoice`), `BF-SAAS-008` (TRIAL 30 hari bersih & lock `TRIAL→FREE`), dan `BF-SAAS-010` (kuota gudang di `storeBranch` + cleanup file rollback).

### Tahap 4: UX & Operational Improvements
11. **Offline PWA & Multi-Unit:** Perbaiki `BF-POS-002` (satu antrean IndexedDB + sinkronisasi shift tertutup) dan `BF-POS-004` (multi-unit dari DB).
12. **Toko Online & Marketplace Jujur:** Lengkapi `BF-ECOM-002` (ongkir, bukti bayar, tracking, kupon, `order_fulfillments`) dan perbaiki `BF-MKT-001` (label jujur Beta/Webhook, hapus log sukses sinkronisasi palsu).
13. **Audit Trail & UX Dialog:** Instrumentasikan `TenantAuditLogger` di 6 modul inti (`BF-WF-001`), tambahkan `Idempotency-Key` & penomoran aman (`BF-INT-001`), dan ganti `window.alert/confirm` di Omnichannel (`BF-UX-001`).

### Tahap 5: Production Readiness
14. **E2E Regression & Reconciliation Suite:** Tambahkan test otomatis end-to-end (Onboarding → Produk → PO/GR → POS Checkout → Retur/Void → Tutup Shift → P&L & Neraca Seimbang → Ekspor CSV → Online Order → Expiry Reservasi), verifikasi cron (`schedule:run`), `CACHE_STORE=database/redis`, dan audit backup/restore.

---

## 9. Urutan Implementasi (Berbasis Dependency Antarmodul)

Agar tidak mengerjakan bagian yang sama berulang kali, ikuti urutan berantai berikut:

1. **Fondasi Tenant, Akses, & Struktur (`SaaS` → `Core Auth` → `Inventory`):**
   - Selesaikan `BF-SAAS-001/002/003`, `BF-ORG-001`, `BF-AUTH-001/002`, dan `BF-SAAS-004/005/006/008`.
   - *Alasan:* Semua modul operasional bergantung pada tenant onboarding yang valid, `branch_warehouse` yang terisi, dan RBAC/billing state yang bersih.
2. **Master Katalog & Fondasi Inventori/MAC (`Catalog` → `Inventory`):**
   - Selesaikan `BF-CAT-001/002`, `BF-INV-001/002/003`, dan `BF-MAC-001/002/003`.
   - *Alasan:* POS, Pembelian, dan Toko Online semuanya bergantung pada katalog yang bisa diedit dan valuasi MAC/saldo stok yang akurat.
3. **Pembelian & AP (`Procurement` ↔ `Finance`):**
   - Selesaikan `BF-PROC-001/002/003/004`.
   - *Alasan:* Stok masuk dan HPP berasal dari pembelian; pelunasan AP harus sinkron sebelum akuntansi diaudit.
4. **POS Checkout, Harga, Pembayaran, Shift, Retur, & Void (`Sales` ↔ `Finance` ↔ `CRM`):**
   - Selesaikan `BF-PRC-001/002`, `BF-POS-001/002/003/004`, `BF-PAY-001/002`, `BF-SHIFT-001`, dan `BF-RET-001/002`.
   - *Alasan:* Menyatukan seluruh transaksi kasir, retur, void, dan jurnal SAK EMKM otomatis sebagai satu sumber kebenaran.
5. **Akuntansi & Pelaporan (`Finance` → `Reporting`):**
   - Selesaikan `BF-FIN-001/002/003` dan `BF-RPT-001/002/003`.
   - *Alasan:* Laporan dan Neraca baru bisa diverifikasi akurat setelah seluruh jurnal dari Sales, Inventory, Procurement, dan Omnichannel terhubung.
6. **Toko Online, Omnichannel, Audit Trail, & UX Polish (`Omnichannel` → Cross-Module):**
   - Selesaikan `BF-ECOM-001/002`, `BF-OMNI-001`, `BF-MKT-001`, `BF-UX-001`, `BF-WF-001`, dan `BF-INT-001`.

---

## 10. Kesimpulan

**Penilaian Kesiapan Produksi SalamPOS Saat Ini:**

> ### **Layak untuk Internal Testing (Belum Layak Produksi / Belum Layak Pilot Tenant Publik)**

**Alasan Penilaian:**
- **Mengapa sudah layak untuk internal testing:** Arsitektur modular 11 modul, skema database 203 tabel, komersialisasi C.1–C.4 (paket `FREE`/`TRIAL`/`STARTER`/`BUSINESS`/`ENTERPRISE`, add-on, entitlement, capacity metering), serta jalur inti kasir/pembelian cepat sudah berjalan dan memiliki cakupan test otomatis yang baik untuk alur *happy path*.
- **Mengapa belum layak produksi maupun pilot tenant terbatas:**
  1. **Tenant baru hasil self-onboarding langsung tidak bisa melakukan checkout POS** (`BF-SAAS-003`) dan dapat mengaktifkan paket berbayar gratis (`BF-SAAS-002`).
  2. **Kasir memiliki akses bebas ke laporan BI, ekspor CSV, harga cabang, diskon 100%, dan manipulasi stok** (`BF-AUTH-001`, `BF-PRC-001`).
  3. **Akuntansi SAK EMKM dan Laporan Keuangan tidak akurat** karena penjualan POS tunai/QRIS/transfer, penjualan online, retur, dan penyesuaian stok tidak memposting jurnal GL (`BF-POS-001`, `BF-OMNI-001`, `BF-RET-002`, `BF-FIN-001`, `BF-RPT-001/002`).
  4. **Operasional harian penting masih buntu atau merusak data:** tidak bisa edit/nonaktifkan produk (`BF-CAT-001`), tidak bisa void nota (`BF-RET-001`), Stock Opname merusak MAC ke Rp0 (`BF-INV-001`), pelunasan utang tidak mengubah status faktur supplier (`BF-PROC-003`), dan reservasi stok online tidak pernah kedaluwarsa (`BF-ECOM-001`).

Setelah **Tahap 1 (Critical Fixes)** dan **Tahap 2 (Core Business Flow Fixes)** diselesaikan dan diverifikasi, SalamPOS akan siap masuk ke fase **Pilot Tenant Terbatas**, dan setelah **Tahap 3–5** rampung, siap untuk **Produksi Penuh**.

---

## Lampiran: Status Penyelesaian Perbaikan Tahap 1–5 (Terverifikasi 2026-12-07)

Seluruh rekomendasi prioritas **Tahap 1 hingga Tahap 5** telah selesai diimplementasikan dan diverifikasi melalui pengujian otomatis (`65 passed, 599 assertions`) serta build frontend (`tsc -b && vite build`):

- **Tahap 1 — Critical Fixes:** Selesai & terverifikasi di [AuditStage1CriticalFixesTest.php](file:///c:/laragon/www/SalamPOS/tests/Feature/AuditStage1CriticalFixesTest.php) (`BF-SAAS-001/002/003`, `BF-ORG-001`, `BF-AUTH-001/002`, `BF-RPT-003`, `BF-PRC-001/002`, `BF-INV-001`, `BF-ECOM-001`, `BF-OMNI-001`, `BF-UX-001`).
- **Tahap 2 — Core Business Flow Fixes:** Selesai & terverifikasi di [AuditStage2CoreBusinessFlowTest.php](file:///c:/laragon/www/SalamPOS/tests/Feature/AuditStage2CoreBusinessFlowTest.php) (`BF-CAT-001/002`, `BF-POS-001`, `BF-OMNI-001`, `BF-INV-002`, `BF-FIN-001`, `BF-RET-001/002`, `BF-PAY-002`, `BF-PROC-003`).
- **Tahap 3 — Integration & Consistency Fixes:** Selesai & terverifikasi di [AuditStage3IntegrationConsistencyTest.php](file:///c:/laragon/www/SalamPOS/tests/Feature/AuditStage3IntegrationConsistencyTest.php) (`BF-RPT-001/002/003`, `BF-SHIFT-001`, `BF-PAY-001`, `BF-PROC-001/002/004`, `BF-SAAS-004/005/006/008/009/010`).
- **Tahap 4 — UX & Operational Improvements:** Selesai & terverifikasi di [AuditStage4UxOperationalTest.php](file:///c:/laragon/www/SalamPOS/tests/Feature/AuditStage4UxOperationalTest.php) (`BF-POS-002/003/004`, `BF-ECOM-002`, `BF-MKT-001`, `BF-INT-001`, `BF-WF-001`, `BF-UX-001`).
- **Tahap 5 — Production Readiness:** Selesai & terverifikasi di [AuditStage5ProductionReadinessE2ETest.php](file:///c:/laragon/www/SalamPOS/tests/Feature/AuditStage5ProductionReadinessE2ETest.php) (alur E2E penuh: Onboarding → Master Produk → PO/GR/Landed Cost/AP → Shift/POS/Retur/Void/Tutup Shift → Neraca 100% Seimbang & P&L/CSV → Online Reservation Expiry).

### Checklist Konfigurasi Server Produksi (Wajib sebelum Go-Live)
1. **Cron Scheduler:** Pastikan cron server menjalankan `* * * * * php artisan schedule:run >> /dev/null 2>&1` untuk mengaktifkan 7 tugas terjadwal (`outbox:dispatch`, `inventory:release-expired-reservations`, `reporting:refresh`, `saas:process-expirations`, `saas:reconcile-capacities`, `reports:send-daily-summary`, `salampos:backup`).
2. **Cache & Queue Driver:** Lingkungan saat ini menggunakan `CACHE_STORE=file` dan `QUEUE_CONNECTION=sync` (cocok untuk single-server/Laragon lokal); untuk server produksi dengan trafik tinggi, ubah ke `CACHE_STORE=database` atau `redis` dan `QUEUE_CONNECTION=database`/`redis` + Supervisor worker.
3. **Runtime Safety:** `APP_ENV=production`, `APP_DEBUG=false`, `APP_TIMEZONE=Asia/Jakarta` sudah sesuai.
