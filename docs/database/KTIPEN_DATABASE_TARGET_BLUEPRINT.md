# Blueprint Struktur Database Target KTipen

**Repository:** `armycahyono/KTipen`  
**Acuan Audit:** [KTIPEN_DATABASE_AUDIT.md](./KTIPEN_DATABASE_AUDIT.md)  
**Target Arsitektur:** Split-Database Modular Monolith (`ktipen_platform` + `ktipen_operational`)  

---

## 1. Prinsip Desain Target

1. **Pemisahan Tegas Dua Database Logis:**
   - `ktipen_platform`: hanya untuk administrasi SaaS, identitas admin platform, paket & langganan, billing, serta tiket dukungan.
   - `ktipen_operational`: hanya untuk identitas operasional tenant, organisasi (multi-branch & multi-warehouse M:N), katalog, pelanggan/pemasok, persediaan, POS/penjualan, pembelian, pengeluaran, dan pengaturan toko.
2. **Tidak Ada Foreign Key Lintas Database:**
   - Relasi `tenants.id ↔ tenant_id` dan `tenants.owner_user_id ↔ users.id` dijaga di *Application / Service Layer* melalui `TenantProvisioningService` dengan pola kompensasi atomik.
3. **Zero Legacy Bloat:**
   - Seluruh 154 tabel warisan SalamPOS (omnichannel, storefront, marketplace, accounting GL kompleks, tax engine kompleks, loyalty lanjutan) berada di luar Core KTipen. Storefront disiapkan sebagai modul/add-on terpisah pada fase mendatang.
4. **Multi-Tenancy & Multi-Organisasi Utuh:**
   - Mempertahankan penuh dukungan multi-tenant, multi-user, RBAC per tenant/cabang, multi-branch, multi-warehouse, *shared warehouse* M:N (`branch_warehouse`), akses user ke cabang (`user_branch_access`) dan gudang (`user_warehouse_access`).

---

## 2. Pembagian Tabel Target

### 2.1 Platform Database (`ktipen_platform` — 11 Tabel: 9 PLATFORM, 1 SUPPORTING, 1 UNKNOWN)

| Kelompok | Tabel Target | Klasifikasi | Peran |
|---|---|---|---|
| **Admin & Auth Platform** | `platform_users`, `platform_personal_access_tokens`, `platform_password_reset_tokens` | `PLATFORM` | Autentikasi & token Sanctum administrator konsol platform |
| **Tenant & Langganan** | `tenants`, `subscription_plans`, `tenant_subscriptions` | `PLATFORM` | Master tenant, katalog paket (`FREE`, `BUSINESS`, `PRO`, `TRIAL`) beserta JSON `limits`, dan status langganan |
| **Billing & Audit SaaS** | `invoices`, `platform_settings`, `platform_audit_logs` | `PLATFORM` | Tagihan langganan, pengaturan global platform, log audit konsol |
| **Billing Payment (Evaluasi)** | `platform_payments` | `UNKNOWN` | Disiapkan di skema awal namun belum dipakai aplikasi (dipertahankan tanpa alur spekulatif) |
| **Dukungan SaaS** | `support_tickets` | `SUPPORTING` | Tiket bantuan antara tenant dan tim platform |

### 2.2 Operational Database (`ktipen_operational` — 54 Tabel Core/Supporting: 51 CORE + 3 SUPPORTING)

| Modul / Domain | Tabel Target | Peran |
|---|---|---|
| **Identity & RBAC** | `users`, `personal_access_tokens`, `password_reset_tokens`, `tenant_users`, `roles`, `permissions`, `role_permissions`, `user_role_assignments` | Akun pengguna, token API, keanggotaan multi-tenant, peran & izin per tenant/cabang |
| **Organisasi & Akses** | `branches`, `warehouses`, `branch_warehouse`, `user_branch_access`, `user_warehouse_access` | Multi-cabang, multi-gudang, relasi M:N cabang–gudang, pembatasan akses user |
| **Katalog Produk** | `product_categories`, `units`, `products`, `product_variants`, `product_barcodes`, `product_unit_conversions` | Kategori bertingkat, satuan dasar & multi-satuan, barang & jasa, varian, barcode |
| **Pihak Ketiga** | `customers`, `customer_recipients`, `suppliers` | Pelanggan, penerima barang opsional, pemasok |
| **Persediaan & HPP** | `inventory_balances`, `inventory_cost_balances`, `inventory_transactions`, `inventory_transaction_items`, `stock_transfers`, `stock_transfer_items`, `stock_adjustments`, `stock_adjustment_items`, `stock_opnames`, `stock_opname_items` | Saldo stok & Moving Average Cost per gudang, kartu stok, transfer antar gudang, penyesuaian & stok opname |
| **Penjualan & POS** | `payment_methods`, `cash_registers`, `cashier_shifts`, `cash_movements`, `sales`, `sale_items`, `payments`, `held_transactions`, `sales_returns`, `sales_return_items` | Shift kasir, laci kas, checkout POS, multi-pembayaran, tahan nota, retur penjualan |
| **Pembelian & Pengeluaran** | `purchase_orders`, `purchase_order_items`, `goods_receipts`, `goods_receipt_items`, `purchase_returns`, `purchase_return_items`, `supplier_payments`, `expense_categories`, `expenses` | PO, penerimaan barang (GRN), retur pembelian, pembayaran pemasok, biaya operasional |
| **Sistem Operasional** | `tenant_settings`, `document_sequences`, `operational_audit_logs` | Konfigurasi toko (`experience_settings`, `store_pos_settings`, `store_tax_settings`, `store_profile`), penomoran dokumen, audit tenant |

### 2.3 Optional / Feature-Gated Tables (1 Tabel Operational: `OPTIONAL`)

Total keseluruhan tabel aktif pada blueprint ini adalah **66 tabel** (`11 Platform` + `54 Operational Core/Supporting` + `1 Operational Optional`).

| Tabel | Database | Pengendali | Catatan |
|---|---|---|---|
| `restaurant_tables` | `operational` | `store_pos_settings.enable_table_management` | Sudah diisolasi agar hanya aktif bila tenant menyalakan Manajemen Meja (terlepas dari Business Category). |
| `storefront_*` *(Fase Mendatang)* | Terpisah / Add-on | Add-on berbayar Storefront | Tidak dimasukkan ke dalam Core Operational KTipen sampai fase Storefront dimulai. |

---

## 3. Aturan Integritas & Keamanan Target

1. **Tenant Isolation:** Setiap tabel operasional bisnis wajib memiliki `tenant_id` dan indeks komposit yang diawali `tenant_id`. Seluruh kueri wajib menyaring `tenant_id` aktif.
2. **Proteksi Data Historis:** Master data yang sudah memiliki transaksi (`branches`, `warehouses`, `products`, `product_variants`, `customers`, `suppliers`) menggunakan `softDeletes()` + validasi aplikasi agar tidak terhapus fisik dan merusak riwayat `sales` atau `inventory_transactions`.
3. **Model Connection Explicitness:** Seluruh model Eloquent di `app/Modules/` wajib mendefinisikan `protected $connection = 'operational';` atau `protected $connection = 'platform';` secara eksplisit.
4. **Satu Jalur Migration Resmi:** Hanya `database/migrations/platform` dan `database/migrations/operational` yang menjadi sumber skema resmi. Artefak migration SalamPOS di root `database/migrations/` telah diarsipkan ke `database/legacy_migrations_archive/root/`, sedangkan migration di `app/Modules/*/Database/Migrations/` tidak dimuat oleh provider KTipen dan masih dipertahankan sebagai referensi historis hingga audit ketergantungan modul selesai pada fase berikutnya.

---

## 4. Roadmap Penyederhanaan Bertahap (Non-Destruktif)

1. **Phase 4B — Migration Safety, Model Connection Hardening & Audit Logger (Selesai):**
   - Mengarsipkan 23 migration root warisan ke `database/legacy_migrations_archive/root/` agar jalur migration resmi terisolasi hanya pada `database/migrations/platform/` dan `database/migrations/operational/`.
   - Menambahkan Composer scripts resmi (`migrate:platform`, `migrate:operational`, `migrate:all`) serta dokumentasi `KTIPEN_DATABASE_INSTALLATION.md` dan `KTIPEN_DATABASE_DELETE_POLICY.md`.
   - Menambahkan `protected $connection = 'operational';` secara eksplisit pada 6 model yang belum memilikinya (`Branch`, `Warehouse`, `CashRegister`, `CashMovement`, `GoodsReceipt`, `GoodsReceiptItem`).
   - Menyelaraskan `TenantAuditLogger` dari tabel warisan `activity_logs` ke `operational_audit_logs` dan `platform_audit_logs`.
2. **Phase 4C — Penyelarasan Billing/Audit Aktif & Evaluasi FK/Migration Modul (Selesai):**
   - Menyelaraskan `PlatformConsoleController` (`billing`, `confirmBilling`, `updateTenantSubscription`, `recordPlatformActivity`) ke `DB::connection('platform')` dan kolom resmi `ktipen_platform`.
   - Menyelaraskan `StoreSettingsController::requestSubscriptionChange` ke `support_tickets` (`platform`) dan `operational_audit_logs` (`operational`).
   - Memverifikasi bahwa `sales` dan detail transaksi operasional sudah dilindungi `restrictOnDelete()` terhadap master (`branches`, `warehouses`, `users`, `product_variants`, `payment_methods`), serta `tenants` memakai `softDeletes()` sehingga tidak memicu `ON DELETE CASCADE`.
   - Menetapkan **169 file** `app/Modules/*/Database/Migrations/` tetap sebagai referensi historis hingga 4 test lama yang merujuknya dimigrasikan, serta mempertahankan `PlatformBillingController`/`SubscriptionBillingService`/`platform_payments` untuk keputusan desain billing komersial pada fase berikutnya.
3. **Phase 4D — Konsolidasi Billing Invoice (`invoices` vs `saas_invoices`) & Pembersihan Test/Service Legacy:**
   - Memutuskan nasib `platform_payments`, mengonsolidasikan endpoint invoice `/api/v1/saas/invoices*` ke tabel `invoices` (`ktipen_platform`), memigrasikan 4 test lama dari `app/Modules/*/Database/Migrations/`, dan meninjau `cascadeOnDelete()` pada `tenants`.
4. **Phase 5 — Add-On Terpisah (Storefront / KDS):**
   - Bangun modul add-on (seperti Storefront atau Kitchen Display) di atas pondasi `operational_settings` dan entitlement tanpa mengotori tabel Core.
