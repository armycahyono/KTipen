# Audit Struktur Database KTipen (Phase 4A)

**Repository:** `armycahyono/KTipen`  
**Baseline:** Branch `main`, commit `ce48a5866ee734a763f3361639ffc1f23aa97813`  
**Branch Audit:** `audit/database-structure-simplification`  
**Tanggal Audit:** 2026-12-17  

---

## 1. Ringkasan Arsitektur Database Saat Ini

KTipen menggunakan arsitektur **Modular Monolith Laravel dengan Split-Database (dua database logis terpisah)** yang dikonfigurasi pada `config/database.php` dan `.env.example`:

1. **Koneksi `platform` (`ktipen_platform`):**
   - Menyimpan entitas administrasi SaaS: administrator platform, token Sanctum platform, tenant, paket langganan, langganan tenant, tagihan/invoice, pengaturan platform, log audit platform, dan tiket dukungan.
   - Dieksekusi secara eksplisit dari `database/migrations/platform/` (**4 file migration**, membentuk **11 tabel unik**).
2. **Koneksi `operational` (`ktipen_operational`, sekaligus default `DB_CONNECTION`):**
   - Menyimpan seluruh data operasional tenant: pengguna operasional, RBAC, cabang, gudang, akses cabang/gudang, katalog produk, pelanggan, penerima, pemasok, persediaan (saldo, HPP moving average, transaksi, transfer, adjustment, opname), POS & penjualan, retur, pembelian & penerimaan barang, pengeluaran, dan pengaturan toko.
   - Dieksekusi secara eksplisit dari `database/migrations/operational/` (**13 file migration**, membentuk **55 tabel unik**).
3. **Status Migration Warisan SalamPOS (Diarsipkan / Tidak Aktif di Split-DB):**
   - `ModularMonolithServiceProvider` mendaftarkan 11 module provider (`SaaS`, `Platform`, `Branch`, `Employee`, `Catalog`, `Sales`, `Inventory`, `Procurement`, `Customer`, `Expense`, `Reporting`), dan **tidak ada** provider yang memanggil `loadMigrationsFrom()`.
   - Sebelum Phase 4B, terdapat **20 file migration** langsung di `database/migrations/` dan **3 file** di `database/migrations/12_cross_module_fks/` (total 23 file yang membentuk **15 tabel** plus alter/backfill SalamPOS lama). Pada Phase 4B, seluruh 23 file tersebut telah diarsipkan ke `database/legacy_migrations_archive/root/` (termasuk subdirektori `12_cross_module_fks/`), sehingga perintah standar `php artisan migrate` tidak lagi memindai migration warisan.
   - Migration pada `app/Modules/*/Database/Migrations/` (**169 file**, **154 tabel unik**) tidak dimuat oleh provider KTipen. Pada Phase 4C diputuskan untuk **belum memindahkannya** karena masih terdapat 4 file test lama (`Phase4DatabaseRebuildTest.php`, `OfficialCommercialPricingSyncTest.php`, `Phase6HighBacklogCompletionTest.php`, `SharedWarehouseStage1MigrationAndEntitlementTest.php`) yang mereferensikan path tersebut secara langsung.

---

## 13. Hasil Evaluasi & Penyelarasan Phase 4C

- **Kode Aktif yang Diselaraskan ke Split-DB:**
  - `PlatformConsoleController`: seluruh 17 route aktif pada `app/Modules/Platform/Routes/api.php` (`overview`, `health`, `updateTenantSubscription`, `storePlan`, `billing`, `confirmBilling`, `tickets`, `storeTicket`, `updateTicketStatus`, `announcements`, `storeAnnouncement`, `toggleAnnouncement`, `team`, `storeTeamMember`, `updateTeamMember`, `deleteTeamMember`, `updateTeamRole`) serta `logSupportImpersonation` telah diselaraskan ke Split-DB (`DB::connection('platform')` untuk `tenants`, `subscription_plans.limits`, `tenant_subscriptions`, `platform_users`, `platform_personal_access_tokens`, `support_tickets`, `platform_settings`, dan `TenantAuditLogger::logPlatform(...)`; `DB::connection('operational')` untuk `users`, `sales`, `products`, `branches`, `jobs`, `failed_jobs` tanpa cross-DB SQL join). Method internal non-routed legacy di file yang sama (`tenants`, `toggleTenantStatus`, `resetTenantOwnerPassword`, `modules`, `plans`, `updatePlan`, `consoleAudit`, `tenantDetail`, `updateTenantAddons`, `toggleTenantModule`, `storeTenantDomain`, `deleteTenantDomain`, `retention`, `notificationsInbox*`, `notes*`, `tenantUsers*`, `userActivity`) tidak memiliki route aktif pada `app/Modules/Platform/Routes/api.php`.
  - **Hardening Keamanan Tim & Tiket Platform:** `updateTeamRole()`, `updateTeamMember()`, dan `deleteTeamMember()` berjalan dalam transaksi `DB::connection('platform')->transaction(...)` dengan `lockForUpdate()` pada `platform_users` untuk mencegah race condition yang menonaktifkan/menurunkan `super_admin` aktif terakhir atau akun diri sendiri, mencabut `platform_personal_access_tokens` saat role/status/kredensial berubah, dan mencatat audit melalui `recordPlatformActivity()` (termasuk `old_role` dan `new_role` pada perubahan role). `updateTicketStatus()` memverifikasi keberadaan tiket pada `support_tickets` (`platform`) dan mengembalikan HTTP 404 jika tidak ditemukan. Seluruh skenario ini diverifikasi pada `tests/Feature/DatabaseSplitConnectionAndModelHardeningTest.php`.
  - `StoreSettingsController::requestSubscriptionChange`: dipindahkan dari `system_notifications` & `activity_logs` ke `DB::connection('platform')->table('support_tickets')` + `TenantAuditLogger::logInternal(...)`, dengan `ticket_code` pada respons API identik dengan `support_tickets.ticket_code`.
- **Kode Legacy yang Sengaja Dipertahankan (Butuh Keputusan/Fase Lanjutan):**
  - `PlatformBillingController`, `SubscriptionBillingService`, `TenantSubscriptionPortalController` (`saas_invoices`, `platform_finance_*`, `tenant_addons`): masih memiliki route aktif (`/api/v1/platform/billing/overview`, `/api/v1/saas/invoices*`, `/api/v1/saas/subscription-portal/overview`) dan test lama; belum diselaraskan penuh ke `invoices` / `platform_payments` karena membutuhkan keputusan desain alur invoice & add-on komersial.
  - `TenantReportsController` (`/api/v1/reporting/center`) & `StockCount*` (`stock_counts`): dipertahankan sementara karena masih dirujuk route & test lama; endpoint laporan aktif KTipen menggunakan `KtipenReportingController` (`/api/v1/reports/*`).
  - `TenantOnboardingService`: dipertahankan untuk kompatibilitas test lama; registrasi aktif menggunakan `TenantProvisioningService`.

**Total Tabel Aktif KTipen Saat Ini:** **66 tabel** (`11 Platform` + `55 Operational`).

---

## 2. Diagram Hubungan Platform dan Operational

```mermaid
flowchart LR
    subgraph PlatformDB["ktipen_platform (11 Tabel)"]
        PU["platform_users"]
        PPAT["platform_personal_access_tokens"]
        T["tenants (PK: id)"]
        SP["subscription_plans"]
        TS["tenant_subscriptions (tenant_id -> tenants.id)"]
        INV["invoices (tenant_id -> tenants.id)"]
        PP["platform_payments (tenant_id, invoice_id)"]
        PS["platform_settings"]
        PAL["platform_audit_logs"]
        ST["support_tickets (tenant_id -> tenants.id)"]
    end

    subgraph OperationalDB["ktipen_operational (55 Tabel)"]
        U["users (PK: id)"]
        TU["tenant_users (tenant_id, user_id)"]
        BR["branches (tenant_id)"]
        WH["warehouses (tenant_id)"]
        BW["branch_warehouse (M:N)"]
        CAT["products / product_variants / units"]
        INV_OP["inventory_balances / inventory_cost_balances"]
        POS["sales / sale_items / payments / cashier_shifts"]
        PROC["purchase_orders / goods_receipts / expenses"]
        SET["tenant_settings / operational_audit_logs"]
    end

    T -. "logis: tenants.id = tenant_id (tanpa FK SQL)" .-> TU
    T -. "logis: tenants.owner_user_id = users.id (tanpa FK SQL)" .-> U
    T -. "logis: tenants.id = tenant_id" .-> BR
    T -. "logis: tenants.id = tenant_id" .-> POS
    TS -. "dibaca TenantEntitlementService untuk quota/status" .-> OperationalDB
```

---

## 3. Daftar Seluruh Tabel Aktif (66 Tabel)

### 3.1 Platform Database (`ktipen_platform` — 11 Tabel)

| No | Nama Tabel | Migration Pembentuk | PK | FK Internal | Indeks / Unique Penting | Model Terkait | Modul Pemilik | Refs (`app/`) | Klasifikasi |
|---|---|---|---|---|---|---|---|---|---|
| 1 | `platform_users` | `platform/2026_01_01_000001` | `id` | - | `UNIQUE(email)` | `PlatformUser` (`platform`) | Platform | 3 | `PLATFORM` |
| 2 | `platform_personal_access_tokens` | `platform/2026_01_01_000001` | `id` | - | `UNIQUE(token)`, `INDEX(tokenable_type, tokenable_id)` | `PlatformPersonalAccessToken` | Platform | 1 | `PLATFORM` |
| 3 | `platform_password_reset_tokens` | `platform/2026_01_01_000001` | `email` | - | `PRIMARY(email)` | - | Platform | 1 | `PLATFORM` |
| 4 | `tenants` | `platform/2026_01_01_000002` | `id` | - | `UNIQUE(tenant_code)`, `UNIQUE(slug)`, `INDEX(status)` | `Tenant` (`platform`) | SaaS/Platform | 36 | `PLATFORM` |
| 5 | `subscription_plans` | `platform/2026_01_01_000002` | `id` | - | `UNIQUE(code)` | `SubscriptionPlan` (`platform`) | SaaS/Platform | 9 | `PLATFORM` |
| 6 | `tenant_subscriptions` | `platform/2026_01_01_000002` | `id` | `tenant_id -> tenants.id` (cascade), `subscription_plan_id -> subscription_plans.id` | `INDEX(tenant_id, status)` | `TenantSubscription` (`platform`) | SaaS/Platform | 8 | `PLATFORM` |
| 7 | `invoices` | `platform/2026_01_01_000003` | `id` | `tenant_id -> tenants.id` (cascade), `subscription_plan_id -> subscription_plans.id` | `UNIQUE(invoice_number)`, `INDEX(tenant_id, status)` | - | Platform | 6 | `PLATFORM` |
| 8 | `platform_payments` | `platform/2026_01_01_000003` | `id` | `tenant_id -> tenants.id` (cascade), `invoice_id -> invoices.id` (cascade) | `UNIQUE(payment_number)` | - | Platform | 0 | `UNKNOWN` |
| 9 | `platform_settings` | `platform/2026_01_01_000003` | `id` | - | `UNIQUE(setting_key)` | - | Platform | 2 | `PLATFORM` |
| 10 | `platform_audit_logs` | `platform/2026_01_01_000003` | `id` | `platform_user_id -> platform_users.id` (nullOnDelete) | `INDEX(tenant_id, created_at)` | - | Platform | 4 | `PLATFORM` |
| 11 | `support_tickets` | `platform/2026_05_01_000113` | `id` | `tenant_id -> tenants.id` (cascade) | `UNIQUE(ticket_code)`, `INDEX(tenant_id, status)` | - | SaaS/Platform | 2 | `SUPPORTING` |

### 3.2 Operational Database (`ktipen_operational` — 55 Tabel)

| No | Nama Tabel | Migration Pembentuk | `tenant_id` | FK Utama | Model Terkait | Modul Pemilik | Refs (`app/`) | Klasifikasi |
|---|---|---|---|---|---|---|---|---|
| 12 | `users` | `operational/000101` | Tidak | - | `User` (`operational`) | SaaS/Employee | 20 | `CORE` |
| 13 | `personal_access_tokens` | `operational/000101` | Tidak | - | Sanctum | SaaS | 1 | `CORE` |
| 14 | `password_reset_tokens` | `operational/000101` | Tidak | - | - | SaaS | 1 | `SUPPORTING` |
| 15 | `tenant_users` | `operational/000101` | Ya | `user_id -> users.id` (cascade) | - | SaaS | 12 | `CORE` |
| 16 | `roles` | `operational/000101` | Ya | - | - | SaaS/Employee | 18 | `CORE` |
| 17 | `permissions` | `operational/000101` | Tidak | - | - | SaaS/Employee | 9 | `CORE` |
| 18 | `role_permissions` | `operational/000101` | Tidak | `role_id -> roles.id` (cascade), `permission_id -> permissions.id` (cascade) | - | SaaS/Employee | 3 | `CORE` |
| 19 | `user_role_assignments` | `operational/000101` | Ya | `user_id -> users.id` (cascade), `role_id -> roles.id` (cascade) | - | SaaS/Employee | 13 | `CORE` |
| 20 | `branches` | `operational/000102` | Ya | - | `Branch` | Branch | 41 | `CORE` |
| 21 | `warehouses` | `operational/000102` | Ya | - | `Warehouse` | Branch/Inventory | 40 | `CORE` |
| 22 | `branch_warehouse` | `operational/000102` | Ya | `branch_id -> branches.id` (cascade), `warehouse_id -> warehouses.id` (cascade) | - | Branch/Inventory | 19 | `CORE` |
| 23 | `user_branch_access` | `operational/000102` | Ya | `user_id -> users.id` (cascade), `branch_id -> branches.id` (cascade) | - | Branch/Employee | 14 | `CORE` |
| 24 | `user_warehouse_access` | `operational/000102` | Ya | `user_id -> users.id` (cascade), `warehouse_id -> warehouses.id` (cascade) | - | Branch/Inventory | 11 | `CORE` |
| 25 | `product_categories` | `operational/000103` (+`000109`) | Ya | `parent_id` (self) | `ProductCategory` | Catalog | 12 | `CORE` |
| 26 | `units` | `operational/000103` | Ya | - | `Unit` | Catalog | 12 | `CORE` |
| 27 | `products` | `operational/000103` (+`000109`) | Ya | `category_id`, `base_unit_id` | `Product` | Catalog | 35 | `CORE` |
| 28 | `product_variants` | `operational/000103` (+`000109`) | Ya | `product_id -> products.id` (cascade) | `ProductVariant` | Catalog | 18 | `CORE` |
| 29 | `product_barcodes` | `operational/000103` (+`000109`) | Ya | `product_variant_id -> product_variants.id` (cascade) | `ProductBarcode` | Catalog | 7 | `CORE` |
| 30 | `product_unit_conversions` | `operational/000109` | Ya | `product_id`, `unit_id` | `ProductUnitConversion` | Catalog | 5 | `CORE` |
| 31 | `customers` | `operational/000104` | Ya | - | `Customer` | Customer | 15 | `CORE` |
| 32 | `customer_recipients` | `operational/000113` | Ya | `customer_id -> customers.id` (cascade) | `CustomerRecipient` | Customer | 3 | `SUPPORTING` |
| 33 | `suppliers` | `operational/000104` | Ya | - | `Supplier` | Procurement | 16 | `CORE` |
| 34 | `inventory_balances` | `operational/000105` | Ya | `warehouse_id`, `product_variant_id` | `InventoryBalance` | Inventory | 13 | `CORE` |
| 35 | `inventory_cost_balances` | `operational/000105` | Ya | `warehouse_id`, `product_variant_id` | `InventoryCostBalance` | Inventory | 11 | `CORE` |
| 36 | `inventory_transactions` | `operational/000105` (+`000110`) | Ya | `warehouse_id`, `user_id` | `InventoryTransaction` | Inventory | 9 | `CORE` |
| 37 | `inventory_transaction_items` | `operational/000105` (+`000110`) | Ya | `inventory_transaction_id`, `product_variant_id` | `InventoryTransactionItem` | Inventory | 8 | `CORE` |
| 38 | `stock_transfers` | `operational/000105` (+`000110`) | Ya | `from_warehouse_id`, `to_warehouse_id` | `StockTransfer` | Inventory | 7 | `CORE` |
| 39 | `stock_transfer_items` | `operational/000105` | Ya | `stock_transfer_id`, `product_variant_id` | `StockTransferItem` | Inventory | 5 | `CORE` |
| 40 | `stock_adjustments` | `operational/000110` | Ya | `warehouse_id` | `StockAdjustment` | Inventory | 3 | `CORE` |
| 41 | `stock_adjustment_items` | `operational/000110` | Ya | `stock_adjustment_id`, `product_variant_id` | `StockAdjustmentItem` | Inventory | 2 | `CORE` |
| 42 | `stock_opnames` | `operational/000110` | Ya | `warehouse_id` | `StockOpname` | Inventory | 3 | `CORE` |
| 43 | `stock_opname_items` | `operational/000110` | Ya | `stock_opname_id`, `product_variant_id` | `StockOpnameItem` | Inventory | 1 | `CORE` |
| 44 | `payment_methods` | `operational/000106` | Ya | - | `PaymentMethod` | Sales | 15 | `CORE` |
| 45 | `cash_registers` | `operational/000106` | Ya | `branch_id` | `CashRegister` | Sales | 6 | `CORE` |
| 46 | `cashier_shifts` | `operational/000106` | Ya | `branch_id`, `cash_register_id`, `user_id` | `CashierShift` | Sales | 7 | `CORE` |
| 47 | `cash_movements` | `operational/000106` | Ya | `cashier_shift_id`, `user_id` | `CashMovement` | Sales | 4 | `CORE` |
| 48 | `sales` | `operational/000106` (+`000111`,`000113`) | Ya | `branch_id`, `warehouse_id`, `cashier_shift_id`, `customer_id`, `user_id` | `Sale` | Sales | 38 | `CORE` |
| 49 | `sale_items` | `operational/000106` (+`000111`) | Ya | `sale_id`, `product_id`, `product_variant_id`, `unit_id` | `SaleItem` | Sales | 9 | `CORE` |
| 50 | `payments` | `operational/000106` | Ya | `sale_id`, `payment_method_id`, `user_id` | `Payment` | Sales | 18 | `CORE` |
| 51 | `held_transactions` | `operational/000106` (+`000111`) | Ya | `branch_id`, `warehouse_id`, `user_id` | `HeldTransaction` | Sales | 3 | `CORE` |
| 52 | `sales_returns` | `operational/000111` | Ya | `sale_id`, `branch_id`, `warehouse_id` | `SalesReturn` | Sales | 11 | `CORE` |
| 53 | `sales_return_items` | `operational/000111` | Ya | `sales_return_id`, `sale_item_id`, `product_variant_id` | `SalesReturnItem` | Sales | 5 | `CORE` |
| 54 | `restaurant_tables` | `operational/000113` | Ya | `branch_id -> branches.id` (cascade) | - | Sales | 2 | `OPTIONAL` |
| 55 | `purchase_orders` | `operational/000107` (+`000112`) | Ya | `branch_id`, `warehouse_id`, `supplier_id`, `user_id` | `PurchaseOrder` | Procurement | 6 | `CORE` |
| 56 | `purchase_order_items` | `operational/000107` (+`000112`) | Ya | `purchase_order_id`, `product_variant_id`, `unit_id` | `PurchaseOrderItem` | Procurement | 4 | `CORE` |
| 57 | `goods_receipts` | `operational/000107` | Ya | `purchase_order_id`, `branch_id`, `warehouse_id`, `supplier_id`, `user_id` | `GoodsReceipt` | Procurement | 7 | `CORE` |
| 58 | `goods_receipt_items` | `operational/000107` | Ya | `goods_receipt_id`, `purchase_order_item_id`, `product_variant_id`, `unit_id` | `GoodsReceiptItem` | Procurement | 6 | `CORE` |
| 59 | `purchase_returns` | `operational/000112` | Ya | `supplier_id`, `branch_id`, `warehouse_id` | `PurchaseReturn` | Procurement | 4 | `CORE` |
| 60 | `purchase_return_items` | `operational/000112` | Ya | `purchase_return_id`, `product_variant_id` | `PurchaseReturnItem` | Procurement | 1 | `CORE` |
| 61 | `supplier_payments` | `operational/000112` | Ya | `supplier_id`, `purchase_order_id`, `payment_method_id` | `SupplierPayment` | Procurement | 3 | `CORE` |
| 62 | `expense_categories` | `operational/000107` | Ya | - | `ExpenseCategory` | Expense | 5 | `CORE` |
| 63 | `expenses` | `operational/000107` (+`000112`) | Ya | `branch_id`, `expense_category_id`, `payment_method_id`, `user_id` | `Expense` | Expense | 18 | `CORE` |
| 64 | `tenant_settings` | `operational/000108` | Ya | - | - | SaaS | 14 | `CORE` |
| 65 | `document_sequences` | `operational/000108` | Ya | - | - | Core/Sales/Inv/Proc | 9 | `CORE` |
| 66 | `operational_audit_logs` | `operational/000108` | Ya | - | - | SaaS | 13 | `SUPPORTING` |

---

## 4. Klasifikasi Tabel

| Kategori | Jumlah (Tabel Aktif) | Daftar / Cakupan |
|---|---:|---|
| **CORE** | 51 | `users`, `personal_access_tokens`, `tenant_users`, `roles`, `permissions`, `role_permissions`, `user_role_assignments`, `branches`, `warehouses`, `branch_warehouse`, `user_branch_access`, `user_warehouse_access`, `product_categories`, `units`, `products`, `product_variants`, `product_barcodes`, `product_unit_conversions`, `customers`, `suppliers`, `inventory_balances`, `inventory_cost_balances`, `inventory_transactions`, `inventory_transaction_items`, `stock_transfers`, `stock_transfer_items`, `stock_adjustments`, `stock_adjustment_items`, `stock_opnames`, `stock_opname_items`, `payment_methods`, `cash_registers`, `cashier_shifts`, `cash_movements`, `sales`, `sale_items`, `payments`, `held_transactions`, `sales_returns`, `sales_return_items`, `purchase_orders`, `purchase_order_items`, `goods_receipts`, `goods_receipt_items`, `purchase_returns`, `purchase_return_items`, `supplier_payments`, `expense_categories`, `expenses`, `tenant_settings`, `document_sequences` |
| **PLATFORM** | 9 | `platform_users`, `platform_personal_access_tokens`, `platform_password_reset_tokens`, `tenants`, `subscription_plans`, `tenant_subscriptions`, `invoices`, `platform_settings`, `platform_audit_logs` |
| **SUPPORTING** | 4 | `support_tickets`, `password_reset_tokens`, `customer_recipients`, `operational_audit_logs` |
| **OPTIONAL** | 1 | `restaurant_tables` (hanya aktif bila `enable_table_management = true`) |
| **UNKNOWN** | 1 | `platform_payments` (ada di `platform/2026_01_01_000003`, belum memiliki referensi di service/controller/model mana pun) |
| **LEGACY** | 0 (di DB aktif) / **154 + 15** (di folder migration non-aktif) | Seluruh migration di `app/Modules/*/Database/Migrations/` (154 tabel) & `database/migrations/` root non-split (15 tabel) yang tidak dijalankan oleh Split-DB KTipen |
| **DUPLICATE** | 0 (di DB aktif) / **Konseptual lintas kode** | Lihat bagian 6 (duplikasi antara skema aktif `invoices` vs kode legacy `saas_invoices` / `platform_finance_*` / `audit_logs` / `activity_logs`) |

---

## 5. Daftar Tabel Legacy (Tidak Aktif di Split-DB KTipen)

Seluruh tabel berikut **tidak** dibuat di `ktipen_platform` maupun `ktipen_operational`, namun file migration dan/atau referensinya masih berada di repositori (`app/Modules/*/Database/Migrations/` dan `database/migrations/` root):

1. **Omnichannel, Storefront & Marketplace (tidak termasuk Core KTipen):**
   - `online_stores`, `storefront_themes`, `storefront_templates`, `product_channel_listings`, `sales_channels`, `sales_orders`, `outbound_webhooks`, `marketplace_*`.
2. **Customer Loyalty, Store Credit & CRM Lanjutan:**
   - `customer_loyalty_accounts`, `loyalty_programs`, `customer_store_credit_ledgers` (direferensikan di root migration `2026_12_10_000002` & `000004`).
3. **Accounting GL, AR/AP & Tax Engine Kompleks:**
   - `financial_transactions`, `journal_entries`, `chart_of_accounts`, `tax_categories`, `tax_rates`, `tax_rules`, `calculation_rounding_rules` (masih direferensikan oleh `TenantOnboardingService` & `StoreSettingsController::updateTaxSettings` yang membungkusnya dengan `Schema::hasTable(...)`).
4. **Sistem Entitlement & Billing Lama SalamPOS:**
   - `modules`, `features`, `plan_modules`, `plan_features`, `plan_entitlements`, `addon_products`, `addon_entitlements`, `addon_dependencies`, `tenant_addons`, `tenant_modules`, `tenant_entitlement_overrides`, `core_feature_configurations`, `tenant_capacity_usage`, `saas_invoices`, `platform_finance_accounts`, `platform_finance_transactions`.
5. **Analitik, Notifikasi, Queue & Audit Lama:**
   - `analytics_daily_sales`, `analytics_daily_branches`, `analytics_daily_products`, `dashboard_widgets`, `user_dashboard_preferences`, `system_notifications`, `user_notification_reads`, `activity_logs`, `audit_logs`, `approval_requests`, `jobs`, `failed_jobs`, `cache`, `sessions`.
6. **Katalog & Inventori Kompleks SalamPOS:**
   - `brands`, `product_attributes`, `product_attribute_values`, `product_variant_attribute_values`, `product_media`, `product_compositions`, `product_recipes`, `product_recipe_items`, `price_lists`, `price_list_items`, `price_list_assignments`, `branch_product_codes`, `warehouse_locations`, `inventory_lots`, `inventory_serials`, `inventory_lot_balances`, `inventory_reservations`, `stock_counts`, `stock_count_items`, `stock_count_adjustments`, `stock_transfer_receipts`, `sale_item_components`, `sale_item_taxes`, `sale_discounts`, `sale_additional_charges`, `sale_additional_charge_taxes`, `payment_gateway_transactions`, `payment_refunds`, `sales_return_inspections`, `cashier_shift_payments`, `sale_number_sequences`, `offline_sync_batches`, `offline_sync_items`, `pos_terminal_sync_states`, `tenant_domains`.

---

## 6. Daftar Tabel Duplikat & Tumpang Tindih

1. **Di dalam 66 Tabel Aktif:** Tidak ada dua tabel aktif dengan fungsi identik.
2. **Konflik/Duplikasi antara Kode Lama (`app/`) dengan Skema Aktif:**
   - **Billing Platform:** Skema aktif memakai `invoices` (`ktipen_platform`), sementara `SubscriptionBillingService` & sebagian `PlatformBillingController` masih mereferensikan `saas_invoices`, `platform_finance_accounts`, `platform_finance_transactions`, dan `platform_payments` belum terhubung ke alur mana pun.
   - **Audit Log:** Skema aktif memiliki `platform_audit_logs` (`platform`) dan `operational_audit_logs` (`operational`), sementara beberapa service lama masih mencoba menulis ke `audit_logs` / `activity_logs`.
   - **Pajak:** Skema aktif menyimpan konfigurasi pajak di `tenant_settings` (`store_tax_settings`), sementara `StoreSettingsController::updateTaxSettings` masih melakukan `Schema::hasTable('tax_rates')` dan `TenantOnboardingService` (service lama yang tidak dipakai `AuthController`) masih mencoba insert ke `tax_categories`/`tax_rates`/`tax_rules`.
   - **Stock Count vs Stock Opname:** Skema aktif memiliki `stock_opnames` & `stock_opname_items` (`operational/000110`), sementara `TenantReportsController` & model lama masih merujuk ke `stock_counts`, `stock_count_items`, dan `stock_count_adjustments`.

---

## 7. Daftar Tabel yang Belum Dapat Dipastikan (`UNKNOWN`)

1. **`platform_payments` (`ktipen_platform`):**
   - Dibuat di `platform/2026_01_01_000003_create_platform_billing_and_settings_tables.php`, memiliki FK ke `tenants` dan `invoices`, namun memiliki **0 referensi** di `app/`, `database/seeders/`, `routes/`, maupun `tests/`.
   - Saat ini tabel `invoices` sudah menyimpan `amount`, `currency`, `status` (`draft, pending, paid, cancelled, expired`), `issued_at`, `due_at`, `paid_at`, `payment_proof_path`, dan `notes`, sementara kolom `payment_method`, `reference_number`, `verified_by_platform_user_id`, dan `verified_at` pada `platform_payments` belum digunakan. Tabel ini dipertahankan dengan status `UNKNOWN` tanpa menghapusnya atau membuat alur pembayaran spekulatif.

---

## 8. Audit Foreign Key dan Indeks

1. **Cascade Delete Berisiko pada Data Historis/Transaksi:**
   - Migration aktif menggunakan `cascadeOnDelete()` sebanyak **38 kali** (33 di `operational`, 5 di `platform`).
   - Contoh risiko:
     - `tenant_subscriptions`, `invoices`, `platform_payments`, `support_tickets` memiliki `tenant_id -> tenants.id` dengan `cascadeOnDelete()`. Penghapusan baris `tenants` secara fisik akan memusnahkan riwayat billing & audit.
     - `sale_items.sale_id`, `payments.sale_id`, `purchase_order_items.purchase_order_id`, `goods_receipt_items.goods_receipt_id` menggunakan `cascadeOnDelete()`. Untuk tabel transaksi, idealnya menggunakan soft-delete + `restrictOnDelete()` pada master (`branches`, `warehouses`, `product_variants`, `suppliers`, `customers`) agar master yang sudah bertransaksi tidak bisa terhapus fisik secara tidak sengaja.
2. **Indeks & Unique Constraint:**
   - Di `ktipen_operational`, tabel master per-tenant (`roles`, `branches`, `warehouses`, `product_categories`, `units`, `products`, `product_variants`, `product_barcodes`, `customers`, `suppliers`, `payment_methods`, `cash_registers`, `sales`, `document_sequences`, `tenant_settings`) sudah menyertakan `tenant_id` dalam composite unique index (misal `UNIQUE(tenant_id, sku)`, `UNIQUE(tenant_id, invoice_number)`).
   - **Pengecualian yang perlu diperhatikan:**
     - `users.email` bersifat `UNIQUE` global (bukan per `tenant_id`), karena satu user bisa menjadi anggota di `tenant_users` untuk lebih dari satu tenant.
     - `permissions.code` bersifat `UNIQUE` global, karena definisi permission bersifat sistem.
3. **Koneksi pada Model Eloquent:**
   - Pada Phase 4B, 6 model operational (`Branch`, `Warehouse`, `CashRegister`, `CashMovement`, `GoodsReceipt`, `GoodsReceiptItem`) telah ditambahkan `protected $connection = 'operational';` secara eksplisit sehingga seluruh model tabel aktif kini memiliki koneksi eksplisit.

---

## 9. Audit Tenant Isolation

1. **Isolasi Kolom `tenant_id`:**
   - Dari **55 tabel `operational`**, tepat **50 tabel** memiliki kolom `tenant_id`.
   - Tepat **5 tabel** tidak memiliki kolom `tenant_id` secara desain:
     1. `users`: identitas akun pengguna bersifat global agar satu user dapat tergabung di lebih dari satu tenant melalui `tenant_users`.
     2. `personal_access_tokens`: tabel token Laravel Sanctum (terikat polimorfik ke `users.id` dan membawa `abilities` ber-scope `tenant:{id}`).
     3. `password_reset_tokens`: tabel token reset sandi berbasis `email` akun pengguna.
     4. `permissions`: katalog definisi izin sistem yang berlaku global untuk seluruh tenant.
     5. `role_permissions`: tabel pivot `role_id ↔ permission_id` yang terisolasi per tenant melalui `roles.tenant_id`.
2. **Konsistensi Lintas Database (`platform` ↔ `operational`):**
   - Tidak ada FK SQL lintas database (hal ini **tepat** dan aman untuk arsitektur MySQL/MariaDB split-DB).
   - Referensi logis:
     - `tenants.id` (`ktipen_platform`) ↔ `tenant_id` (`ktipen_operational`)
     - `tenants.owner_user_id` (`ktipen_platform`) ↔ `users.id` (`ktipen_operational`)
   - **Risiko Transaksi Lintas Koneksi:**
     - `TenantProvisioningService::registerAndProvision()` sudah menerapkan pola kompensasi yang baik (Tahap A di `platform` status `provisioning` → Tahap B transaksi atomik di `operational` → Tahap C finalisasi `active` di `platform`, dengan kompensasi `provisioning_failed` jika Tahap B gagal).
     - Namun `TenantProvisioningService` belum memiliki pembersihan otomatis jika gagal di Tahap C setelah Tahap B ter-commit (meski sudah ditangani lewat retry idempotent dengan email yang sama).

---

## 10. Audit Migration

1. **Split-DB Migrations (`database/migrations/platform` & `database/migrations/operational`):**
   - Seluruh 17 file migration memiliki koneksi eksplisit (`Schema::connection('platform')` atau `Schema::connection('operational')`).
   - Seluruh 17 file memiliki method `down()` yang lengkap (`dropIfExists` / `dropColumn` / `dropForeign`).
   - Tidak ada migration backfill atau perubahan data tenant yang destruktif di dalam 17 file ini.
2. **Root Migrations & `12_cross_module_fks/` (Diarsipkan pada Phase 4B):**
   - Laravel secara standar memindai `database/migrations/*.php` saat `php artisan migrate` dijalankan tanpa `--path`. Sebelum Phase 4B, terdapat 20 file migration langsung di `database/migrations/` dan 3 file di `database/migrations/12_cross_module_fks/` yang berisiko gagal jika dieksekusi di `ktipen_operational`.
   - Seluruh 23 file tersebut kini telah dipindahkan tanpa mengubah isinya ke `database/legacy_migrations_archive/root/` (termasuk `12_cross_module_fks/`), sehingga hanya tersisa jalur resmi `platform/` dan `operational/` yang dijalankan melalui Composer scripts (`composer migrate:platform`, `composer migrate:operational`, `composer migrate:all`).
   - Migration pada `app/Modules/*/Database/Migrations/` tetap disimpan sebagai referensi historis dan tidak dimuat oleh provider KTipen.

---

## 11. Risiko Teknis

| Tingkat | Risiko | Dampak |
|---|---|---|
| **Tinggi** | Menjalankan `php artisan migrate` tanpa `--path` akan memicu root migrations SalamPOS dan gagal di DB operational | Kegagalan deployment / setup developer baru |
| **Tinggi** | Banyak service/controller/model di `app/` masih memanggil tabel warisan yang tidak ada di 66 tabel aktif (e.g., `saas_invoices`, `stock_counts`, `tax_rates`, `activity_logs`, `online_stores`, `tenant_capacity_usage`) | Potensi error `SQLSTATE[42S02]: Base table or view not found` saat endpoint terkait dipanggil |
| **Sedang** | 6 model Eloquent operational tidak mendefinisikan `$connection = 'operational'` secara eksplisit | Risiko query ke koneksi yang salah jika default berubah |
| **Sedang** | `cascadeOnDelete()` pada tabel transaksi (`sales`, `sale_items`, `payments`, `purchase_orders`, `invoices`) | Risiko kehilangan jejak audit/histori jika penghapusan fisik dilakukan |
| **Rendah** | Tabel `platform_payments` ada di skema tetapi belum terhubung ke kode manapun | Kebingungan arsitektur billing platform |

---

## 12. Rekomendasi Penyederhanaan (Untuk Fase Berikutnya)

1. **Pembersihan Artefak Migration Warisan (Non-Destruktif terhadap DB Aktif):**
   - Arsipkan atau pindahkan `app/Modules/*/Database/Migrations/` dan root `database/migrations/` non-split agar `php artisan migrate` tidak keliru mengeksekusi skema SalamPOS lama.
2. **Penyelarasan Service & Controller dengan 66 Tabel Aktif:**
   - Bersihkan atau nonaktifkan secara eksplisit kode yang masih menembak tabel warisan (`saas_invoices`, `platform_finance_*`, `stock_counts`, `activity_logs`, `audit_logs`, `tenant_capacity_usage`, `TenantOnboardingService` lama).
   - Putuskan status `platform_payments`: gunakan untuk pencatatan pembayaran invoice resmi atau hapus pada fase refactor billing jika tetap memakai `invoices`.
3. **Standarisasi Koneksi Model & Proteksi Historis:**
   - Tambahkan `protected $connection = 'operational';` pada `Branch`, `Warehouse`, `CashRegister`, `CashMovement`, `GoodsReceipt`, `GoodsReceiptItem`.
   - Pada fase hardening berikutnya, tinjau `cascadeOnDelete()` pada tabel transaksi agar diganti `restrictOnDelete()` di level aplikasi/skema.
4. **Pertahankan Seluruh 55 Tabel Operational + 10-11 Tabel Platform:**
   - Seluruh 51 tabel `CORE` dan 9 tabel `PLATFORM` sudah sangat ramping (jauh lebih sederhana dibanding 203 tabel SalamPOS) dan tidak perlu dipangkas lagi karena sudah mencerminkan kebutuhan minimum operasional UMKM multi-cabang, multi-gudang (M:N), POS, inventori moving average, pembelian, dan pengeluaran.
