# SALAMPOS 2.0 — TECHNICAL IMPLEMENTATION BLUEPRINT
# TAHAP 3.4: MASTER MIGRATION EXECUTION PLAN (203 TABEL KANONIKAL)
# URUTAN DEPENDENSI FISIK, SKEMA FILE MIGRATION & STRATEGI TWO-PASS

**Proyek:** SalamPOS 2.0  
**Status:** DIKUNCI — MASTER MIGRATION PLAN RESMI (TAHAP 3.4)  
**Versi:** 1.0  
**Target Pengguna Dokumen:** AI Coding Agent & Database Administrator  
**Database Engine:** MySQL 8.0+ (InnoDB Engine, utf8mb4_unicode_ci)  
**Pola Eksekusi:** *Two-Pass Migration (Pass 1: Base Tables & Local FKs, Pass 2: Cross-Module Constraints).*

---

# 1. PRINSIP STRATEGI EKSEKUSI MIGRATION

Untuk menjamin bahwa perintah `php artisan migrate:fresh` dari database kosong berjalan **100% mulus, tanpa error constraint Foreign Key, dan tanpa ketergantungan melingkar (*circular dependency*)**, eksekusi migrasi diatur dengan prinsip berikut:

1. **One Table, One Migration File:**  
   Setiap tabel dari 203 tabel kanonikal memiliki tepat satu file migrasi mandiri.
2. **Strict Topological Dependency Order:**  
   Tabel induk (*parent*) selalu dibuat sebelum tabel anak (*child*) yang mereferensikannya.
3. **Pola Two-Pass Migration:**  
   - **Pass 1 (Batch 01 s.d. 11 — 203 File):**  
     Membuat seluruh struktur 203 tabel dengan kolom lengkap, tipe data presisi, indeks komposit, dan Foreign Key internal yang tabel induknya dijamin sudah ada di batch tersebut atau batch sebelumnya.
   - **Pass 2 (Batch 12 — 3 File Cross-Module Constraints):**  
     Menyematkan Foreign Key antar-modul yang berpotensi memiliki dependensi silang (*forward reference*), memastikan seluruh tabel dasar sudah berwujud fisik di MySQL.
4. **Zero Business Logic & Zero Hardcoded Seeders:**  
   File migrasi dilarang mengeksekusi logika bisnis atau menanam data awal. Pengisian data master dasar (Roles, Permissions, Currency, Standard COA) dilakukan melalui `DatabaseSeeder`.
5. **Idempotent & Safe Down Method:**  
   Setiap file migrasi wajib mengimplementasikan metode `down()` yang membersihkan Foreign Key terlebih dahulu (jika ada) baru mengeksekusi `Schema::dropIfExists('table_name')`.

---

# 2. STRUKTUR DIREKTORI MIGRATION LARAVEL

Seluruh berkas migrasi diletakkan di bawah direktori `database/migrations/` yang dikelompokkan ke dalam subdirektori batch terurut:

```text
database/migrations/
├── 01_tenancy/                         <-- 19 File (Modul 1: Tenancy, Akses & Perangkat)
├── 02_infrastructure/                  <-- 16 File (Modul 11: Audit, Workflow, Outbox)
├── 03_product/                         <-- 19 File (Modul 2: Produk, Varian, Multi-Pricing)
├── 04_crm/                             <-- 14 File (Modul 7: Pelanggan, Profil Kredit, Poin)
├── 05_tax/                             <-- 11 File (Modul 9: Pajak, Diskon, Aturan Perhitungan)
├── 06_inventory/                       <-- 18 File (Modul 4: Persediaan, Saldo, Mutasi, HPP)
├── 07_procurement/                     <-- 23 File (Modul 5: Supplier, PO, Penerimaan, Tagihan)
├── 08_sales/                           <-- 24 File (Modul 3: Penjualan, POS Kasir, Pembayaran)
├── 09_omnichannel/                     <-- 19 File (Modul 8: Toko Online, Pesanan, Ekspedisi)
├── 10_finance/                         <-- 24 File (Modul 6: Keuangan, Piutang, Hutang, Jurnal)
├── 11_reporting/                       <-- 16 File (Modul 10: Laporan, Dashboard, Analitik CQRS)
└── 12_cross_module_fks/                <-- 3 File (Pass 2: Foreign Key Lintas Modul)
```

---

# 3. DAFTAR LENGKAP 203 FILE MIGRATION BERURUTAN (PASS 1)

Berikut adalah urutan pembuatan file fisik migrasi dari nomor 001 sampai 203:

### BATCH 01: SAAS PLATFORM, TENANCY & RBAC (MODUL 1 — 19 FILE)
*Prasyarat: Tidak ada (Akar Fondasi Sistem).*

| Urut | Nama File Migrasi | Nama Tabel | Dependensi Parent Induk |
|---:|---|---|---|
| 001 | `2026_01_01_000001_create_tenants_table.php` | `tenants` | - (Akar Organisasi) |
| 002 | `2026_01_01_000002_create_tenant_settings_table.php` | `tenant_settings` | `tenants` |
| 003 | `2026_01_01_000003_create_tenant_domains_table.php` | `tenant_domains` | `tenants` |
| 004 | `2026_01_01_000004_create_subscription_plans_table.php` | `subscription_plans` | - (Master Global) |
| 005 | `2026_01_01_000005_create_plan_entitlements_table.php` | `plan_entitlements` | `subscription_plans` |
| 006 | `2026_01_01_000006_create_tenant_subscriptions_table.php` | `tenant_subscriptions` | `tenants`, `subscription_plans` |
| 007 | `2026_01_01_000007_create_modules_table.php` | `modules` | - (Master Global) |
| 008 | `2026_01_01_000008_create_plan_modules_table.php` | `plan_modules` | `subscription_plans`, `modules` |
| 009 | `2026_01_01_000009_create_tenant_modules_table.php` | `tenant_modules` | `tenants`, `modules` |
| 010 | `2026_01_01_000010_create_users_table.php` | `users` | - (User Global Platform) |
| 011 | `2026_01_01_000011_create_tenant_users_table.php` | `tenant_users` | `tenants`, `users` |
| 012 | `2026_01_01_000012_create_branches_table.php` | `branches` | `tenants` |
| 013 | `2026_01_01_000013_create_warehouses_table.php` | `warehouses` | `tenants`, `branches (nullable)` |
| 014 | `2026_01_01_000014_create_permissions_table.php` | `permissions` | - (Master Global) |
| 015 | `2026_01_01_000015_create_roles_table.php` | `roles` | `tenants` |
| 016 | `2026_01_01_000016_create_role_permissions_table.php` | `role_permissions` | `roles`, `permissions` |
| 017 | `2026_01_01_000017_create_user_role_assignments_table.php`| `user_role_assignments` | `tenants`, `users`, `roles`, `branches (nullable)` |
| 018 | `2026_01_01_000018_create_user_branch_access_table.php` | `user_branch_access` | `tenants`, `users`, `branches` |
| 019 | `2026_01_01_000019_create_pos_terminals_table.php` | `pos_terminals` | `tenants`, `branches` |

---

### BATCH 02: AUDIT TRAIL, WORKFLOW & OUTBOX (MODUL 11 — 16 FILE)
*Prasyarat: Batch 01 (Tenants, Users, Branches, Roles).*

| Urut | Nama File Migrasi | Nama Tabel | Dependensi Parent Induk |
|---:|---|---|---|
| 020 | `2026_01_01_000020_create_system_notifications_table.php` | `system_notifications` | `tenants`, `users` |
| 021 | `2026_01_01_000021_create_notification_templates_table.php` | `notification_templates` | `tenants` |
| 022 | `2026_01_01_000022_create_user_notification_preferences_table.php`| `user_notification_preferences`| `tenants`, `users` |
| 023 | `2026_01_01_000023_create_audit_logs_table.php` | `audit_logs` | `tenants`, `users (nullable)` |
| 024 | `2026_01_01_000024_create_activity_logs_table.php` | `activity_logs` | `tenants`, `branches (nullable)`, `users` |
| 025 | `2026_01_01_000025_create_workflow_definitions_table.php` | `workflow_definitions` | `tenants` |
| 026 | `2026_01_01_000026_create_workflow_steps_table.php` | `workflow_steps` | `workflow_definitions`, `roles`, `users` |
| 027 | `2026_01_01_000027_create_automation_rules_table.php` | `automation_rules` | `tenants` |
| 028 | `2026_01_01_000028_create_automation_execution_logs_table.php`| `automation_execution_logs` | `tenants`, `automation_rules` |
| 029 | `2026_01_01_000029_create_outbound_webhooks_table.php` | `outbound_webhooks` | `tenants` |
| 030 | `2026_01_01_000030_create_webhook_deliveries_table.php` | `webhook_deliveries` | `tenants`, `outbound_webhooks` |
| 031 | `2026_01_01_000031_create_api_keys_table.php` | `api_keys` | `tenants`, `users` |
| 032 | `2026_01_01_000032_create_external_service_credentials_table.php`| `external_service_credentials`| `tenants` |
| 033 | `2026_01_01_000033_create_system_error_logs_table.php` | `system_error_logs` | `tenants (nullable)` |
| 034 | `2026_01_01_000034_create_integration_outbox_table.php` | `integration_outbox` | `tenants` |
| 035 | `2026_01_01_000035_create_approval_logs_table.php` | `approval_logs` | `workflow_steps`, `users` *(FK approval_requests di Pass 2)* |

---

### BATCH 03: MASTER PRODUK, VARIAN & MULTI-PRICING (MODUL 2 — 19 FILE)
*Prasyarat: Batch 01 (Tenants, Branches).*

| Urut | Nama File Migrasi | Nama Tabel | Dependensi Parent Induk |
|---:|---|---|---|
| 036 | `2026_01_01_000036_create_product_categories_table.php` | `product_categories` | `tenants`, self `parent_id (nullable)` |
| 037 | `2026_01_01_000037_create_brands_table.php` | `brands` | `tenants` |
| 038 | `2026_01_01_000038_create_units_table.php` | `units` | `tenants` |
| 039 | `2026_01_01_000039_create_products_table.php` | `products` | `tenants`, `product_categories`, `brands` |
| 040 | `2026_01_01_000040_create_product_variants_table.php` | `product_variants` | `tenants`, `products`, `units (primary_unit_id)` |
| 041 | `2026_01_01_000041_create_product_attributes_table.php` | `product_attributes` | `tenants` |
| 042 | `2026_01_01_000042_create_product_attribute_values_table.php`| `product_attribute_values` | `product_attributes` |
| 043 | `2026_01_01_000043_create_product_variant_attribute_values_table.php`| `product_variant_attribute_values`| `product_variants`, `product_attribute_values` |
| 044 | `2026_01_01_000044_create_product_unit_conversions_table.php`| `product_unit_conversions` | `tenants`, `product_variants`, `units` |
| 045 | `2026_01_01_000045_create_product_barcodes_table.php` | `product_barcodes` | `tenants`, `product_variants`, `units` |
| 046 | `2026_01_01_000046_create_product_media_table.php` | `product_media` | `tenants`, `products`, `product_variants (nullable)`|
| 047 | `2026_01_01_000047_create_price_lists_table.php` | `price_lists` | `tenants` |
| 048 | `2026_01_01_000048_create_price_list_items_table.php` | `price_list_items` | `price_lists`, `product_variants`, `units` |
| 049 | `2026_01_01_000049_create_price_list_assignments_table.php` | `price_list_assignments` | `price_lists`, `branches (nullable)` *(FK group/channel di Pass 2)* |
| 050 | `2026_01_01_000050_create_branch_product_codes_table.php` | `branch_product_codes` | `tenants`, `branches`, `product_variants` |
| 051 | `2026_01_01_000051_create_product_channel_listings_table.php`| `product_channel_listings` | `tenants`, `product_variants` *(FK store/channel di Pass 2)* |
| 052 | `2026_01_01_000052_create_product_compositions_table.php` | `product_compositions` | `tenants`, `product_variants` |
| 053 | `2026_01_01_000053_create_product_recipes_table.php` | `product_recipes` | `product_compositions`, `units` |
| 054 | `2026_01_01_000054_create_product_recipe_items_table.php` | `product_recipe_items` | `product_recipes`, `product_variants`, `units` |

---

### BATCH 04: PELANGGAN, B2B/B2C, KREDIT & LOYALITAS (MODUL 7 — 14 FILE)
*Prasyarat: Batch 01 (Tenants, Users).*

| Urut | Nama File Migrasi | Nama Tabel | Dependensi Parent Induk |
|---:|---|---|---|
| 055 | `2026_01_01_000055_create_customer_groups_table.php` | `customer_groups` | `tenants` |
| 056 | `2026_01_01_000056_create_customers_table.php` | `customers` | `tenants` |
| 057 | `2026_01_01_000057_create_customer_addresses_table.php` | `customer_addresses` | `customers` |
| 058 | `2026_01_01_000058_create_customer_group_assignments_table.php`| `customer_group_assignments` | `customers`, `customer_groups` |
| 059 | `2026_01_01_000059_create_customer_contacts_table.php` | `customer_contacts` | `customers` (Multi-PIC B2B) |
| 060 | `2026_01_01_000060_create_customer_accounts_table.php` | `customer_accounts` | `customers` (Portal Web) |
| 061 | `2026_01_01_000061_create_customer_credit_profiles_table.php`| `customer_credit_profiles` | `customers` |
| 062 | `2026_01_01_000062_create_loyalty_programs_table.php` | `loyalty_programs` | `tenants` |
| 063 | `2026_01_01_000063_create_loyalty_accounts_table.php` | `loyalty_accounts` | `customers`, `loyalty_programs` |
| 064 | `2026_01_01_000064_create_loyalty_transactions_table.php` | `loyalty_transactions` | `loyalty_accounts` |
| 065 | `2026_01_01_000065_create_customer_rfm_segments_table.php` | `customer_rfm_segments` | `customers` |
| 066 | `2026_01_01_000066_create_customer_merge_logs_table.php` | `customer_merge_logs` | `customers`, `users` |
| 067 | `2026_01_01_000067_create_customer_activities_table.php` | `customer_activities` | `customers`, `users` |
| 068 | `2026_01_01_000068_create_customer_consents_table.php` | `customer_consents` | `customers` |

---

### BATCH 05: PAJAK, DISKON & PERHITUNGAN TRANSAKSI (MODUL 9 — 11 FILE)
*Prasyarat: Batch 01 (Tenants, Branches), Batch 03 (Product Variants), Batch 04 (Customers).*

| Urut | Nama File Migrasi | Nama Tabel | Dependensi Parent Induk |
|---:|---|---|---|
| 069 | `2026_01_01_000069_create_tax_categories_table.php` | `tax_categories` | `tenants` |
| 070 | `2026_01_01_000070_create_tax_rates_table.php` | `tax_rates` | `tax_categories` |
| 071 | `2026_01_01_000071_create_tax_rules_table.php` | `tax_rules` | `tenants`, `tax_rates`, `branches (nullable)` |
| 072 | `2026_01_01_000072_create_product_taxes_table.php` | `product_taxes` | `product_variants`, `tax_rules` |
| 073 | `2026_01_01_000073_create_tax_settings_table.php` | `tax_settings` | `tenants` |
| 074 | `2026_01_01_000074_create_discount_rules_table.php` | `discount_rules` | `tenants`, `branches (nullable)` |
| 075 | `2026_01_01_000075_create_discount_approval_rules_table.php`| `discount_approval_rules` | `tenants`, `branches (nullable)`, `roles` |
| 076 | `2026_01_01_000076_create_additional_charge_types_table.php`| `additional_charge_types` | `tenants` |
| 077 | `2026_01_01_000077_create_calculation_settings_table.php` | `calculation_settings` | `tenants` |
| 078 | `2026_01_01_000078_create_calculation_rounding_rules_table.php`| `calculation_rounding_rules`| `tenants`, `branches (nullable)` |
| 079 | `2026_01_01_000079_create_tax_exemptions_table.php` | `tax_exemptions` | `tax_rules`, `customers (nullable)` |

---

### BATCH 06: PERSEDIAAN, MUTASI STOK, HPP & LOT (MODUL 4 — 18 FILE)
*Prasyarat: Batch 01 (Tenants, Warehouses), Batch 03 (Product Variants).*

| Urut | Nama File Migrasi | Nama Tabel | Dependensi Parent Induk |
|---:|---|---|---|
| 080 | `2026_01_01_000080_create_inventory_settings_table.php` | `inventory_settings` | `tenants` |
| 081 | `2026_01_01_000081_create_inventory_warehouse_settings_table.php`| `inventory_warehouse_settings`| `warehouses` |
| 082 | `2026_01_01_000082_create_warehouse_locations_table.php` | `warehouse_locations` | `warehouses` |
| 083 | `2026_01_01_000083_create_inventory_lots_table.php` | `inventory_lots` | `product_variants` |
| 084 | `2026_01_01_000084_create_inventory_serials_table.php` | `inventory_serials` | `product_variants` |
| 085 | `2026_01_01_000085_create_inventory_balances_table.php` | `inventory_balances` | `tenants`, `warehouses`, `warehouse_locations`, `product_variants` |
| 086 | `2026_01_01_000086_create_inventory_lot_balances_table.php` | `inventory_lot_balances` | `inventory_lots`, `warehouse_locations` |
| 087 | `2026_01_01_000087_create_inventory_transactions_table.php` | `inventory_transactions` | `tenants`, `warehouses`, `users` |
| 088 | `2026_01_01_000088_create_inventory_transaction_items_table.php`| `inventory_transaction_items`| `inventory_transactions`, `product_variants`, `warehouse_locations`, `inventory_lots (nullable)` |
| 089 | `2026_01_01_000089_create_inventory_cost_balances_table.php` | `inventory_cost_balances` | `tenants`, `warehouses`, `product_variants` |
| 090 | `2026_01_01_000090_create_inventory_cost_adjustments_table.php`| `inventory_cost_adjustments`| `inventory_cost_balances`, `users` |
| 091 | `2026_01_01_000091_create_inventory_reservations_table.php` | `inventory_reservations` | `tenants`, `warehouses`, `product_variants` |
| 092 | `2026_01_01_000092_create_stock_transfers_table.php` | `stock_transfers` | `tenants`, `warehouses (source)`, `warehouses (dest)` |
| 093 | `2026_01_01_000093_create_stock_transfer_items_table.php` | `stock_transfer_items` | `stock_transfers`, `product_variants` |
| 094 | `2026_01_01_000094_create_stock_transfer_receipts_table.php`| `stock_transfer_receipts` | `stock_transfers`, `users` |
| 095 | `2026_01_01_000095_create_stock_counts_table.php` | `stock_counts` | `tenants`, `warehouses`, `users` |
| 096 | `2026_01_01_000096_create_stock_count_items_table.php` | `stock_count_items` | `stock_counts`, `product_variants`, `warehouse_locations` |
| 097 | `2026_01_01_000097_create_stock_count_adjustments_table.php`| `stock_count_adjustments` | `stock_counts`, `users` |

---

### BATCH 07: PENGADAAN, SUPPLIER, PO & PENERIMAAN (MODUL 5 — 23 FILE)
*Prasyarat: Batch 01 (Tenants, Branches, Warehouses), Batch 03 (Product Variants), Batch 06 (Inventory Lots).*

| Urut | Nama File Migrasi | Nama Tabel | Dependensi Parent Induk |
|---:|---|---|---|
| 098 | `2026_01_01_000098_create_supplier_categories_table.php` | `supplier_categories` | `tenants` |
| 099 | `2026_01_01_000099_create_suppliers_table.php` | `suppliers` | `tenants` |
| 100 | `2026_01_01_000100_create_supplier_contacts_table.php` | `supplier_contacts` | `suppliers` |
| 101 | `2026_01_01_000101_create_supplier_category_assignments_table.php`| `supplier_category_assignments`| `suppliers`, `supplier_categories` |
| 102 | `2026_01_01_000102_create_purchase_requisitions_table.php` | `purchase_requisitions` | `tenants`, `users` |
| 103 | `2026_01_01_000103_create_purchase_requisition_items_table.php`| `purchase_requisition_items`| `purchase_requisitions`, `product_variants` |
| 104 | `2026_01_01_000104_create_purchase_quotations_table.php` | `purchase_quotations` | `purchase_requisitions (nullable)`, `suppliers` |
| 105 | `2026_01_01_000105_create_purchase_quotation_items_table.php`| `purchase_quotation_items` | `purchase_quotations`, `product_variants` |
| 106 | `2026_01_01_000106_create_purchase_orders_table.php` | `purchase_orders` | `tenants`, `suppliers`, `branches`, `users` |
| 107 | `2026_01_01_000107_create_purchase_order_items_table.php` | `purchase_order_items` | `purchase_orders`, `product_variants`, `units` |
| 108 | `2026_01_01_000108_create_goods_receipts_table.php` | `goods_receipts` | `tenants`, `purchase_orders (nullable)`, `warehouses`, `users` |
| 109 | `2026_01_01_000109_create_goods_receipt_items_table.php` | `goods_receipt_items` | `goods_receipts`, `product_variants`, `inventory_lots (nullable)` |
| 110 | `2026_01_01_000110_create_supplier_invoices_table.php` | `supplier_invoices` | `tenants`, `suppliers`, `branches`, `users` |
| 111 | `2026_01_01_000111_create_supplier_invoice_items_table.php` | `supplier_invoice_items` | `supplier_invoices`, `product_variants (nullable)` |
| 112 | `2026_01_01_000112_create_supplier_invoice_receipts_table.php`| `supplier_invoice_receipts` | `supplier_invoices`, `goods_receipts` |
| 113 | `2026_01_01_000113_create_supplier_advances_table.php` | `supplier_advances` | `tenants`, `purchase_orders`, `users` |
| 114 | `2026_01_01_000114_create_supplier_advance_allocations_table.php`| `supplier_advance_allocations`| `supplier_advances`, `supplier_invoices` |
| 115 | `2026_01_01_000115_create_purchase_landed_costs_table.php` | `purchase_landed_costs` | `tenants`, `goods_receipts` |
| 116 | `2026_01_01_000116_create_purchase_landed_cost_allocations_table.php`| `purchase_landed_cost_allocations`| `purchase_landed_costs`, `goods_receipt_items` |
| 117 | `2026_01_01_000117_create_purchase_returns_table.php` | `purchase_returns` | `tenants`, `suppliers`, `branches`, `warehouses` |
| 118 | `2026_01_01_000118_create_purchase_return_items_table.php` | `purchase_return_items` | `purchase_returns`, `product_variants` |
| 119 | `2026_01_01_000119_create_supplier_credit_notes_table.php` | `supplier_credit_notes` | `tenants`, `suppliers`, `purchase_returns (nullable)` |
| 120 | `2026_01_01_000120_create_supplier_product_prices_table.php`| `supplier_product_prices` | `suppliers`, `product_variants`, `units` |

---

### BATCH 08: SALES, POS KASIR, SHIFT & PEMBAYARAN (MODUL 3 — 24 FILE)
*Prasyarat: Batch 01 (Tenants, Branches, Warehouses, Terminals), Batch 03 (Product Variants), Batch 04 (Customers).*

| Urut | Nama File Migrasi | Nama Tabel | Dependensi Parent Induk |
|---:|---|---|---|
| 121 | `2026_01_01_000121_create_cash_registers_table.php` | `cash_registers` | `tenants`, `branches` |
| 122 | `2026_01_01_000122_create_payment_methods_table.php` | `payment_methods` | `tenants` |
| 123 | `2026_01_01_000123_create_sale_number_sequences_table.php` | `sale_number_sequences` | `tenants`, `branches` |
| 124 | `2026_01_01_000124_create_cashier_shifts_table.php` | `cashier_shifts` | `tenants`, `branches`, `cash_registers`, `users` |
| 125 | `2026_01_01_000125_create_cash_movements_table.php` | `cash_movements` | `cashier_shifts`, `users` |
| 126 | `2026_01_01_000126_create_cashier_shift_payments_table.php` | `cashier_shift_payments` | `cashier_shifts`, `payment_methods` |
| 127 | `2026_01_01_000127_create_sales_table.php` | `sales` | `tenants`, `branches`, `warehouses`, `pos_terminals (nullable)`, `cashier_shifts (nullable)`, `customers (nullable)` |
| 128 | `2026_01_01_000128_create_sale_items_table.php` | `sale_items` | `sales`, `product_variants`, `units` |
| 129 | `2026_01_01_000129_create_sale_item_components_table.php` | `sale_item_components` | `sale_items`, `product_variants` |
| 130 | `2026_01_01_000130_create_sale_item_taxes_table.php` | `sale_item_taxes` | `sale_items` |
| 131 | `2026_01_01_000131_create_sale_discounts_table.php` | `sale_discounts` | `sales`, `sale_items (nullable)` |
| 132 | `2026_01_01_000132_create_sale_additional_charges_table.php`| `sale_additional_charges` | `sales` |
| 133 | `2026_01_01_000133_create_sale_additional_charge_taxes_table.php`| `sale_additional_charge_taxes`| `sale_additional_charges` |
| 134 | `2026_01_01_000134_create_payments_table.php` | `payments` | `tenants`, `payment_methods`, `users` |
| 135 | `2026_01_01_000135_create_payment_allocations_table.php` | `payment_allocations` | `payments` (Polymorphic `allocatable_type/id`) |
| 136 | `2026_01_01_000136_create_payment_gateway_transactions_table.php`| `payment_gateway_transactions`| `payments (nullable)` |
| 137 | `2026_01_01_000137_create_payment_refunds_table.php` | `payment_refunds` | `sales`, `users` |
| 138 | `2026_01_01_000138_create_sales_returns_table.php` | `sales_returns` | `sales`, `branches`, `users` |
| 139 | `2026_01_01_000139_create_sales_return_items_table.php` | `sales_return_items` | `sales_returns`, `sale_items` |
| 140 | `2026_01_01_000140_create_sales_return_inspections_table.php`| `sales_return_inspections` | `sales_return_items`, `users` |
| 141 | `2026_01_01_000141_create_approval_requests_table.php` | `approval_requests` | `tenants`, `branches (nullable)`, `users` |
| 142 | `2026_01_01_000142_create_offline_sync_batches_table.php` | `offline_sync_batches` | `pos_terminals`, `users` |
| 143 | `2026_01_01_000143_create_offline_sync_items_table.php` | `offline_sync_items` | `offline_sync_batches` |
| 144 | `2026_01_01_000144_create_pos_terminal_sync_states_table.php`| `pos_terminal_sync_states` | `pos_terminals` |

---

### BATCH 09: OMNICHANNEL, TOKO ONLINE & MARKETPLACE (MODUL 8 — 19 FILE)
*Prasyarat: Batch 01 (Tenants), Batch 03 (Product Variants), Batch 04 (Customers), Batch 08 (Sales).*

| Urut | Nama File Migrasi | Nama Tabel | Dependensi Parent Induk |
|---:|---|---|---|
| 145 | `2026_01_01_000145_create_sales_channels_table.php` | `sales_channels` | `tenants` |
| 146 | `2026_01_01_000146_create_sales_channel_accounts_table.php` | `sales_channel_accounts` | `sales_channels` |
| 147 | `2026_01_01_000147_create_online_stores_table.php` | `online_stores` | `tenants` |
| 148 | `2026_01_01_000148_create_store_settings_table.php` | `store_settings` | `online_stores` |
| 149 | `2026_01_01_000149_create_store_categories_table.php` | `store_categories` | `online_stores` |
| 150 | `2026_01_01_000150_create_store_category_products_table.php`| `store_category_products` | `store_categories`, `products` |
| 151 | `2026_01_01_000151_create_shipping_providers_table.php` | `shipping_providers` | `tenants` |
| 152 | `2026_01_01_000152_create_shipping_rates_table.php` | `shipping_rates` | `shipping_providers` |
| 153 | `2026_01_01_000153_create_promotions_table.php` | `promotions` | `tenants` |
| 154 | `2026_01_01_000154_create_coupons_table.php` | `coupons` | `promotions` |
| 155 | `2026_01_01_000155_create_promotion_usages_table.php` | `promotion_usages` | `promotions`, `coupons (nullable)`, `customers (nullable)`, `sales (nullable)` |
| 156 | `2026_01_01_000156_create_carts_table.php` | `carts` | `tenants`, `customers (nullable)` |
| 157 | `2026_01_01_000157_create_cart_items_table.php` | `cart_items` | `carts`, `product_variants` |
| 158 | `2026_01_01_000158_create_sales_orders_table.php` | `sales_orders` | `tenants`, `online_stores (nullable)`, `sales_channel_accounts (nullable)`, `customers (nullable)` |
| 159 | `2026_01_01_000159_create_sales_order_items_table.php` | `sales_order_items` | `sales_orders`, `product_variants` |
| 160 | `2026_01_01_000160_create_order_fulfillments_table.php` | `order_fulfillments` | `sales_orders` |
| 161 | `2026_01_01_000161_create_shipments_table.php` | `shipments` | `order_fulfillments`, `shipping_providers` |
| 162 | `2026_01_01_000162_create_channel_sync_logs_table.php` | `channel_sync_logs` | `sales_channel_accounts` |
| 163 | `2026_01_01_000163_create_webhook_events_table.php` | `webhook_events` | `tenants` |

---

### BATCH 10: TWO-TIER FINANCE, KAS & AKUNTANSI SAK (MODUL 6 — 24 FILE)
*Prasyarat: Batch 01 (Tenants, Branches), Batch 04 (Customers), Batch 07 (Suppliers).*

| Urut | Nama File Migrasi | Nama Tabel | Dependensi Parent Induk |
|---:|---|---|---|
| 164 | `2026_01_01_000164_create_currencies_table.php` | `currencies` | - (Master Global) |
| 165 | `2026_01_01_000165_create_exchange_rates_table.php` | `exchange_rates` | `currencies` |
| 166 | `2026_01_01_000166_create_financial_accounts_table.php` | `financial_accounts` | `tenants`, `branches (nullable)` |
| 167 | `2026_01_01_000167_create_financial_transfers_table.php` | `financial_transfers` | `financial_accounts (source)`, `financial_accounts (dest)` |
| 168 | `2026_01_01_000168_create_financial_transactions_table.php` | `financial_transactions` | `financial_accounts`, `users` |
| 169 | `2026_01_01_000169_create_financial_transaction_items_table.php`| `financial_transaction_items`| `financial_transactions`, `branches (nullable)` |
| 170 | `2026_01_01_000170_create_expense_categories_table.php` | `expense_categories` | `tenants`, self `parent_id (nullable)` |
| 171 | `2026_01_01_000171_create_expenses_table.php` | `expenses` | `tenants`, `branches`, `users` |
| 172 | `2026_01_01_000172_create_expense_items_table.php` | `expense_items` | `expenses`, `expense_categories` |
| 173 | `2026_01_01_000173_create_income_categories_table.php` | `income_categories` | `tenants` |
| 174 | `2026_01_01_000174_create_other_incomes_table.php` | `other_incomes` | `tenants`, `branches`, `income_categories`, `users` |
| 175 | `2026_01_01_000175_create_receivables_table.php` | `receivables` | `tenants`, `branches`, `customers` |
| 176 | `2026_01_01_000176_create_receivable_adjustments_table.php` | `receivable_adjustments` | `receivables`, `users` |
| 177 | `2026_01_01_000177_create_payables_table.php` | `payables` | `tenants`, `branches`, `suppliers` |
| 178 | `2026_01_01_000178_create_payable_adjustments_table.php` | `payable_adjustments` | `payables`, `users` |
| 179 | `2026_01_01_000179_create_financial_advances_table.php` | `financial_advances` | `tenants`, `customers (nullable)`, `users` |
| 180 | `2026_01_01_000180_create_financial_advance_allocations_table.php`| `financial_advance_allocations`| `financial_advances` |
| 181 | `2026_01_01_000181_create_financial_reconciliations_table.php`| `financial_reconciliations` | `financial_accounts`, `users` |
| 182 | `2026_01_01_000182_create_financial_reconciliation_items_table.php`| `financial_reconciliation_items`| `financial_reconciliations` |
| 183 | `2026_01_01_000183_create_chart_of_accounts_table.php` | `chart_of_accounts` | `tenants`, self `parent_id (nullable)` |
| 184 | `2026_01_01_000184_create_accounting_periods_table.php` | `accounting_periods` | `tenants` |
| 185 | `2026_01_01_000185_create_account_mappings_table.php` | `account_mappings` | `tenants`, `chart_of_accounts` |
| 186 | `2026_01_01_000186_create_journal_entries_table.php` | `journal_entries` | `tenants`, `branches (nullable)`, `accounting_periods`, `users` |
| 187 | `2026_01_01_000187_create_journal_entry_lines_table.php` | `journal_entry_lines` | `journal_entries`, `chart_of_accounts`, `branches (nullable)` |

---

### BATCH 11: LAPORAN, ANALITIK CQRS & DASHBOARD (MODUL 10 — 16 FILE)
*Prasyarat: Batch 01 (Tenants, Branches, Users, Roles), Batch 03 (Product Variants), Batch 04 (Customer Groups), Batch 06 (Warehouses).*

| Urut | Nama File Migrasi | Nama Tabel | Dependensi Parent Induk |
|---:|---|---|---|
| 188 | `2026_01_01_000188_create_report_categories_table.php` | `report_categories` | `tenants` |
| 189 | `2026_01_01_000189_create_report_definitions_table.php` | `report_definitions` | `report_categories` |
| 190 | `2026_01_01_000190_create_report_permissions_table.php` | `report_permissions` | `report_definitions`, `roles` |
| 191 | `2026_01_01_000191_create_report_schedules_table.php` | `report_schedules` | `tenants`, `report_definitions` |
| 192 | `2026_01_01_000192_create_report_subscriptions_table.php` | `report_subscriptions` | `report_schedules`, `users` |
| 193 | `2026_01_01_000193_create_dashboard_definitions_table.php` | `dashboard_definitions` | `tenants` |
| 194 | `2026_01_01_000194_create_dashboard_widgets_table.php` | `dashboard_widgets` | `dashboard_definitions` |
| 195 | `2026_01_01_000195_create_user_dashboard_preferences_table.php`| `user_dashboard_preferences`| `users` |
| 196 | `2026_01_01_000196_create_report_exports_table.php` | `report_exports` | `tenants`, `users` |
| 197 | `2026_01_01_000197_create_report_snapshots_table.php` | `report_snapshots` | `tenants` |
| 198 | `2026_01_01_000198_create_analytics_daily_sales_table.php` | `analytics_daily_sales` | `tenants`, `branches` |
| 199 | `2026_01_01_000199_create_analytics_daily_products_table.php`| `analytics_daily_products` | `tenants`, `branches`, `product_variants` |
| 200 | `2026_01_01_000200_create_analytics_daily_branches_table.php`| `analytics_daily_branches` | `tenants`, `branches` |
| 201 | `2026_01_01_000201_create_analytics_daily_customers_table.php`| `analytics_daily_customers` | `tenants`, `branches`, `customer_groups` |
| 202 | `2026_01_01_000202_create_analytics_inventory_snapshots_table.php`| `analytics_inventory_snapshots`| `tenants`, `warehouses` |
| 203 | `2026_01_01_000203_create_analytics_refresh_logs_table.php` | `analytics_refresh_logs` | `tenants` |

---

# 4. PASS 2 — BATCH 12: MIGRATION FOREIGN KEY LINTAS MODUL (3 FILE)

Tiga file penutup ini dieksekusi setelah seluruh 203 tabel terbentuk fisik, untuk menyematkan relasi lintas domain yang berpotensi *circular dependency*:

### 1. `2026_01_02_000001_add_cross_module_foreign_keys_to_infrastructure.php`
- Menambahkan Foreign Key pada tabel Modul 11 (`approval_logs`):
  ```sql
  ALTER TABLE approval_logs 
  ADD CONSTRAINT fk_appr_log_request 
  FOREIGN KEY (approval_request_id) REFERENCES approval_requests(id) ON DELETE CASCADE;
  ```

### 2. `2026_01_02_000002_add_cross_module_foreign_keys_to_sales_and_omnichannel.php`
- Menambahkan Foreign Key pada tabel Modul 2 (`price_list_assignments`):
  - `FOREIGN KEY (customer_group_id) REFERENCES customer_groups(id) ON DELETE CASCADE`
  - `FOREIGN KEY (sales_channel_id) REFERENCES sales_channels(id) ON DELETE CASCADE`
- Menambahkan Foreign Key pada tabel Modul 2 (`product_channel_listings`):
  - `FOREIGN KEY (online_store_id) REFERENCES online_stores(id) ON DELETE CASCADE`
  - `FOREIGN KEY (sales_channel_account_id) REFERENCES sales_channel_accounts(id) ON DELETE CASCADE`
- Menambahkan Foreign Key pada tabel Modul 3 (`sales`):
  - `FOREIGN KEY (sales_order_id) REFERENCES sales_orders(id) ON DELETE RESTRICT`
  - `UNIQUE KEY uq_sales_order_source (tenant_id, sales_order_id)`

### 3. `2026_01_02_000003_add_cross_module_foreign_keys_to_finance_and_payments.php`
- Menambahkan Foreign Key pada tabel Modul 6 (`financial_transactions`):
  - `FOREIGN KEY (payment_id) REFERENCES payments(id) ON DELETE RESTRICT`
  - `UNIQUE KEY uq_fin_trx_payment (tenant_id, financial_account_id, payment_id, direction)`

---

# 5. KESIMPULAN & TAHAP BERIKUTNYA

Dengan disahkannya **Rencana Eksekusi Migrasi 203 Tabel Tahap 3.4**:
1. **Urutan Dependensi 100% Bebas Deadlock:** Pola *Two-Pass* menjamin seluruh relasi master-anak dan jembatan lintas modul memiliki fondasi fisik sebelum FK dipasang.
2. **Kepatuhan Terhadap Registry:** Tidak ada penambahan atau pengurangan dari 203 tabel kanonikal resmi.
3. **Panduan Mesin yang Eksplisit:** AI Coding Agent memiliki urutan eksekusi file nomor 001 sampai 203 secara deterministik.

Selanjutnya, kita siap masuk ke tahap spesifikasi akhir perancangan implementasi: **Tahap 3.5: API Architecture, Sanctum, Outbox Dispatcher & React PWA Offline Foundation**.
