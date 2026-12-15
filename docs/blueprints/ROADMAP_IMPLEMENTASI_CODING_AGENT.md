# ROADMAP IMPLEMENTASI & PANDUAN EKSEKUSI CODING AGENT
# SALAMPOS 2.0 STEP-BY-STEP IMPLEMENTATION ROADMAP (CANONICAL ALIGNED)

**Proyek:** SalamPOS 2.0  
**Status:** DIKUNCI — BASELINE RESMI (CANONICAL ALIGNED)  
**Target Pembaca:** AI Coding Agent / Software Engineering Team  
**Prinsip Eksekusi:** *Spec-Driven Development*, TDD (Test-Driven Development), Isolasi Tahapan, Nol Asumsi Liar.

---

## 1. STRATEGI IMPLEMENTASI UMUM

Dokumen ini menjadi **instruksi operasional resmi** sebelum baris kode `.php` atau migrasi database pertama dibuat. Setiap tahap harus diselesaikan dan diverifikasi sebelum melanjutkan ke tahap berikutnya.

### Aturan Utama Koding:
1. **Dilarang keras mengubah penamaan kanonikal:** Seluruh nama tabel, kolom, tipe data, dan foreign key wajib mengikuti [MASTER_ERD_SKEMA_DATABASE_GLOBAL.md](file:///c:/laragon/www/SalamPOS/docs/blueprints/MASTER_ERD_SKEMA_DATABASE_GLOBAL.md).
2. **Modular Directory Structure:** Kode diletakkan di bawah `app/Modules/<ModuleName>/` yang memuat:
   - `Models/`
   - `Controllers/`
   - `Services/` (Internal Service & Interface Kontrak)
   - `DTOs/`
   - `Events/` (Standard Domain Events)
   - `Listeners/`
   - `Routes/`
3. **Tenant Scope Otomatis:** Setiap Eloquent Model yang memiliki kolom `tenant_id` wajib menggunakan `BelongsToTenant` trait yang menyematkan Global Scope (`WHERE tenant_id = current_tenant_id()`).
4. **Isolasi Mutasi Antarmodul:** Modul konsumen **DILARANG** melakukan query SQL mutasi langsung (`INSERT/UPDATE/DELETE`) pada tabel milik modul lain. Akses mutasi wajib melalui *Service Interface* modul pemilik (misal: mutasi stok wajib memanggil `InventoryService`).

---

## 2. PEMBAGIAN FASE DAN TAHAPAN IMPLEMENTASI (BERDASARKAN BUILD ORDER RESMI)

```text
┌────────────────────────────────────────────────────────────────────────┐
│  FASE 1: SETUP LARAVEL, TENANCY CORE & MIGRATION SKELETON (184 TABEL)  │
│  (Modul 1: Tenancy & RBAC + Modul 11: Audit, Logs, Workflow & Outbox)  │
└────────────────────────────────────┬───────────────────────────────────┘
                                     │
┌────────────────────────────────────┴───────────────────────────────────┐
│  FASE 2: MASTER DATA, CRM & ENGINE PERHITUNGAN (MODUL 2, 7, 9)         │
│  (Modul 2: Produk & Harga, Modul 7: Pelanggan/CRM, Modul 9: Kalkulasi) │
└────────────────────────────────────┬───────────────────────────────────┘
                                     │
┌────────────────────────────────────┴───────────────────────────────────┐
│  FASE 3: LOGISTIK, MANAJEMEN STOK & PENGADAAN (MODUL 4 & 5)            │
│  (Modul 4: Inventori, MAC HPP & Lot, Modul 5: Supplier, PO, GRN)       │
└────────────────────────────────────┬───────────────────────────────────┘
                                     │
┌────────────────────────────────────┴───────────────────────────────────┐
│  FASE 4: KANAL PENJUALAN TRANSAKSIONAL (MODUL 3 & 8)                   │
│  (Modul 3: Sales, Shift POS & Kasir, Modul 8: Omnichannel Toko Online) │
└────────────────────────────────────┬───────────────────────────────────┘
                                     │
┌────────────────────────────────────┴───────────────────────────────────┐
│  FASE 5: SISTEM KEUANGAN, KAS & AKUNTANSI DOUBLE-ENTRY (MODUL 6)       │
│  (Universal Cash Book & Jurnal Otomatis Berbasis Domain Events)        │
└────────────────────────────────────┬───────────────────────────────────┘
                                     │
┌────────────────────────────────────┴───────────────────────────────────┐
│  FASE 6: REPORTING ENGINE, ANALYTICS CQRS & DASHBOARD (MODUL 10)       │
│  (Aggregation Worker, Streaming Exporter & Scheduled Reports)          │
└────────────────────────────────────┬───────────────────────────────────┘
                                     │
┌────────────────────────────────────┴───────────────────────────────────┐
│  FASE 7: PWA POS CLIENT OFFLINE-FIRST & BIDIRECTIONAL SYNC             │
│  (React PWA, IndexedDB Storage, Idempotent Batch Sync Engine)          │
└────────────────────────────────────────────────────────────────────────┘
```

---

## 3. CHECKLIST RINCI TAHAP DEMI TAHAP

### **Fase 1: Setup Proyek, Tenancy Core & Shared Infrastructure (Modul 1 & 11)**
- [ ] Inisialisasi Laravel 11+ pada working directory.
- [ ] Konfigurasi MySQL 8.0+ dan Redis connection.
- [ ] Buat Tenancy Middleware (`IdentifyTenantBySubdomainOrHeader`).
- [ ] Implementasi Trait `BelongsToTenant` dan `BelongsToBranch`.
- [ ] Implementasi migration database 184 tabel kanonikal secara berurutan sesuai [PETA_KETERGANTUNGAN_MODUL_1_SD_11.md](file:///c:/laragon/www/SalamPOS/docs/blueprints/PETA_KETERGANTUNGAN_MODUL_1_SD_11.md).
- [ ] Verifikasi eksekusi `php artisan migrate` 184 tabel tanpa error constraint foreign key.
- [ ] Buat Seeder dasar: Master permissions, roles standar (Superadmin, Owner, Store Manager, Cashier, Warehouseman, Accountant).
- [ ] Implementasi `AuditService` (append-only dengan sanitasi data sensitif) dan Transactional Outbox dispatcher via Redis Queue.

### **Fase 2: Master Data, CRM & Engine Kalkulasi (Modul 2, 7, 9)**
- [ ] CRUD Master Produk, Multi-Satuan UOM bertingkat, dan Multi-Barcode.
- [ ] Implementasi Multi-Tier Pricing Engine (7-Tier Price hierarchy).
- [ ] Modul 7: CRM Pelanggan, pengecekan credit limit, dan ledger poin loyalitas.
- [ ] Modul 9: Transaction Calculation Pipeline Service (Pajak inclusive/exclusive untuk transaksi penjualan & pembelian, diskon bertingkat, biaya tambahan, pembulatan).
- [ ] Unit Test: Kalkulasi DPP dan pajak 11% presisi 2 desimal pada kondisi diskon dan pembulatan.

### **Fase 3: Logistik Persediaan, HPP & Pengadaan (Modul 4 & 5)**
- [ ] Implementasi Moving Average Cost (MAC) kalkulator saat penerimaan barang (*goods_receipt.posted*).
- [ ] Buku Besar Stok Fisik (`inventory_transaction_items`) dan Saldo Cepat (`inventory_balances`) dengan concurrency locking (`lockForUpdate`).
- [ ] Alur 3-Way Matching PO: `purchase_orders` -> `goods_receipts` -> `supplier_invoices`.
- [ ] Alokasi Landed Cost (ongkir, bea cukai) proporsional ke HPP barang.
- [ ] Fitur Stok Opname (`stock_counts`) dan pembentukan selisih stok (`stock_adjustments`).

### **Fase 4: Kanal Penjualan Transaksional (Modul 3 & 8)**
- [ ] State Machine Penjualan Kasir: `draft` -> `pending` -> `processing` -> `completed` -> `void`.
- [ ] Shift Kasir POS (Open cash, Cash movements, Close shift, Selisih fisik).
- [ ] Unified Payment Model (Tender, Change, Net, dan Split Payment).
- [ ] Alur Retur Penjualan (Tukar barang, Cash refund, atau Deposit saldo pelanggan).
- [ ] Modul 8: Storefront Public API, mekanisme soft reservation stok (TTL 30 menit), dan mapping pesanan marketplace.
- [ ] Event Emitter baku: `sale.posted`, `payment.received`, `sales_order.placed`, `sales_order.confirmed`.

### **Fase 5: Two-Tier Financial Engine & Akuntansi (Modul 6)**
- [ ] Buku Kas Harian Operasional (*Universal Cash Book*).
- [ ] Pencatatan Biaya Operasional (*Expense Vouchers*).
- [ ] Chart of Accounts (COA) standar UKM & Ritel Indonesia.
- [ ] Event Listener Otomatis: Posting jurnal double-entry dari event `sale.posted`, `payment.received`, `goods_receipt.posted`.
- [ ] Buku Besar (*General Ledger*), Neraca Saldo (*Trial Balance*), Laba Rugi Cabang.

### **Fase 6: Analitik, Business Dashboard & Reporting (Modul 10)**
- [ ] Worker agregasi analitik harian (*Daily Sales & Inventory Balances Aggregator*).
- [ ] API Dashboard Eksekutif: Omzet, Laba Kotor, Nilai Stok Berjalan, Kas.
- [ ] Reporting Streaming Exporter (Excel/CSV via chunking stream).
- [ ] Scheduled Report engine via WhatsApp & Email.

### **Fase 7: Front-End POS PWA Offline-First & Sinkronisasi**
- [ ] Setup React PWA dengan Service Worker dan IndexedDB storage.
- [ ] Local Cache katalog produk, pencarian barcode super-cepat (<50ms).
- [ ] Antrean transaksi offline (*Offline Sales Queue*) dengan UUID v7.
- [ ] Background Sync Engine: Batch sync saat online, deduplikasi via idempotency.
- [ ] Integrasi cetak struk Thermal ESC/POS (Bluetooth & WebUSB).

---

## 4. DEFINITION OF DONE (DOD) UNTUK SETIAP TAHAP

Sebuah tahap dianggap **DONE** apabila:
1. Skema database tervalidasi 100% cocok dengan dokumen blueprint kanonikal.
2. Seluruh endpoint API lulus pengujian unit/feature test (`php artisan test`).
3. Tidak ada kebocoran tenant (`tenant_id` teruji tidak saling tembus pada skenario multi-user).
4. Kode mematuhi standar PSR-12, Clean Architecture, dan Bounded Context Data Ownership.
