# PETA KETERGANTUNGAN MODUL 1 S.D. 11
# SALAMPOS 2.0 ARCHITECTURAL DEPENDENCY & BOUNDED CONTEXT INTEGRATION MAP

**Proyek:** SalamPOS 2.0  
**Status:** DIKUNCI — BASELINE RESMI (HASIL REVISI & PENYELARASAN)  
**Tujuan Dokumen:** Menetapkan hierarki 4-layer dengan layanan horizontal, matriks ketergantungan terarah, urutan pembangunan (*build order*) yang diselaraskan dengan skema resmi, kontrak Domain Event Bus, batasan transaksi ACID vs Eventual Consistency, serta aturan kepemilikan data (*Bounded Context Data Ownership*).

---

# 1. HIERARKI DAN KLASIFIKASI EMPAT LAYER DENGAN LAYANAN HORIZONTAL

Untuk menghindari ketergantungan sirkular (*circular dependency*) dalam arsitektur *Modular Monolith*, seluruh modul diklasifikasikan ke dalam 4 layer terstruktur, dengan **Modul 11 (Notifikasi, Audit, Workflow, Outbox)** memposisikan diri sebagai **Layanan Lintas Layer Horizontal (Cross-Cutting Shared Service)** yang melayani seluruh tingkatan:

```text
┌────────────────────────────────────────────────────────────────────────┐
│                      LAYER 4: REPORTING & INTELLIGENCE                 │
│                 [Modul 10: Reports, Analytics & Dashboard]             │
└────────────────────────────────────┬───────────────────────────────────┘
                                     │ (Membaca via Service / Query Contract / Read-Model)
┌────────────────────────────────────┴───────────────────────────────────┐
│                 LAYER 3: TRANSACTION & SALES CHANNELS                  │
│             [Modul 8: Omnichannel]    [Modul 3: Sales & POS]           │
└──────────────────┬─────────────────────────────┬───────────────────────┘
                   │                             │
┌──────────────────┴─────────────────────────────┴───────────────────────┐
│                       LAYER 2: CORE BUSINESS DOMAIN                    │
│   [Modul 2: Produk & Harga]          [Modul 4: Inventori & HPP]        │
│   [Modul 5: Pembelian & Supplier]    [Modul 6: Keuangan & Akuntansi]   │
│   [Modul 7: Pelanggan & CRM]         [Modul 9: Pajak & Perhitungan]     │
└────────────────────────────────────┬───────────────────────────────────┘
                                     │
┌────────────────────────────────────┴───────────────────────────────────┐
│                      LAYER 1: FOUNDATION & ACCESS                      │
│                      [Modul 1: Tenancy & RBAC]                         │
└────────────────────────────────────────────────────────────────────────┘

══════════════════════════════════════════════════════════════════════════
  LAYANAN HORIZONTAL (CROSS-CUTTING SHARED SERVICES) — MODUL 11
  [Modul 11: System Notifications, Audit Trail, Workflow Engine, Outbox]
  (Melayani Kasir, Purchasing, Finance, Inventory, Omnichannel & Reporting)
══════════════════════════════════════════════════════════════════════════
```

---

# 2. MATRIKS KETERGANTUNGAN DAN KONTRAK LAYANAN

Hubungan antarmodul diatur secara ketat menggunakan prinsip *Unidirectional Dependency* melalui *Service Interface* / *Internal API Contract*, bukan direct coupling antar-service:

| Modul | Bergantung Langsung Pada (Prasyarat) | Menyediakan Layanan / Data Untuk | Catatan & Batasan Integrasi |
|---|---|---|---|
| **Modul 1: Tenancy & Akses** | *(Tidak ada — Root Provider)* | Semua Modul (2 s.d. 11) | Menyediakan konteks `tenant_id`, `branch_id`, otentikasi user, dan evaluasi permission RBAC. |
| **Modul 2: Produk & Harga** | Modul 1 | Modul 3, 4, 5, 8, 9, 10 | Menyediakan katalog master produk, varian, konversi UOM, barcode, dan hierarki harga jual (7-tier). |
| **Modul 7: Pelanggan & CRM** | Modul 1 | Modul 3, 6, 8, 10 | Menyediakan data pelanggan, customer group, plafon kredit (*credit limit*), dan buku besar poin loyalitas. |
| **Modul 9: Pajak & Perhitungan** | Modul 1, 2 | Modul 3, 5, 8 | **Mesin perhitungan universal:** Menyediakan kalkulasi pajak penjualan & pembelian, diskon, biaya tambahan, dan pembulatan transaksi. |
| **Modul 4: Inventori & HPP** | Modul 1, 2 | Modul 3, 5, 6, 8, 10 | Menyediakan validasi stok tersedia (*Available* vs *Reserved*), mutasi stok, alokasi batch/lot, dan valuasi HPP (Moving Average Cost). |
| **Modul 5: Pembelian & Supplier** | Modul 1, 2, 4, 9, 11 | Modul 4, 6, 10 | Mengelola alur PO, Goods Receipt, Landed Cost, dan Supplier Invoice. Menggunakan Modul 9 untuk pajak pembelian. |
| **Modul 3: Sales & POS** | Modul 1, 2, 4, 7, 9, 11 | Modul 4, 6, 7, 8, 10 | Eksekusi transaksi penjualan, shift kasir, split payment, retur, dan permohonan persetujuan supervisor. |
| **Modul 8: Omnichannel & Toko Online** | Modul 1, 2, 3, 4, 7, 9, 11 | Modul 3, 4, 10 | Mengelola toko online dan integrasi marketplace. Memisahkan antara *sales order creation*, *soft inventory reservation*, dan *sales invoice generation*. |
| **Modul 6: Keuangan & Akuntansi** | Modul 1 | Modul 3, 5, 7, 10 | Mengonsumsi dampak finansial dari transaksi modul lain: Universal Cash Book operasional dan akuntansi formal double-entry (SAK). |
| **Modul 10: Laporan & Analitik** | Modul 1 s.d. 9 (Read-only) | Dashboard & User Eksekutif | Membaca data historis dan proyeksi CQRS untuk analitik bisnis tanpa mengubah transaksi operasional. |
| **Modul 11: Notif, Audit, Workflow & Outbox** | Modul 1 | Seluruh Modul Operasional | Menyediakan layanan pencatatan audit append-only, log aktivitas, engine alur persetujuan, notifikasi multi-kanal, dan transactional outbox. |

> **Pencegahan Ketergantungan Melingkar (Anti-Circular Dependency):**  
> Modul 3 (Sales) memanggil `InventoryService::checkAvailability()` dan `InventoryService::commitDeduction()`. Modul 4 (Inventory) **TIDAK PERNAH** memanggil `SalesService`. Modul 4 hanya menerima parameter DTO dari Modul 3 atau mengonsumsi Domain Event `sale.posted`.

---

# 3. BUILD ORDER RESMI YANG DISELARASKAN

Daftar tabel pada urutan pembangunan (*build order*) telah diselaraskan 100% dengan dokumen spesifikasi final masing-masing modul. Tidak ada lagi deviasi penamaan tabel:

### **Tahap 1: Foundation & Shared Infrastructure**
1. **Modul 1 — SaaS, Tenancy, Organisasi & RBAC:**
   - Tabel: `tenants`, `tenant_profiles`, `subscription_plans`, `modules`, `features`, `plan_modules`, `plan_features`, `subscriptions`, `subscription_items`, `saas_invoices`, `saas_payments`, `branches`, `warehouses`, `users`, `roles`, `permissions`, `user_roles`, `role_permissions`, `pos_terminals`.
2. **Modul 11 — Audit Trail, Activity Log, Workflow & Event Infrastructure:**
   - Tabel: `audit_logs`, `activity_logs`, `workflow_definitions`, `workflow_steps`, `approval_logs`, `automation_rules`, `automation_execution_logs`, `outbound_webhooks`, `webhook_deliveries`, `api_keys`, `external_service_credentials`, `system_error_logs`, `integration_outbox`, `system_notifications`, `notification_templates`, `user_notification_preferences`.

### **Tahap 2: Master Data, CRM & Engine Kalkulasi**
3. **Modul 2 — Master Produk, Varian, Satuan & Harga:**
   - Tabel: `product_categories`, `brands`, `units`, `unit_conversions`, `products`, `product_variants`, `variant_attributes`, `variant_attribute_values`, `product_variant_combinations`, `product_barcodes`, `price_lists`, `product_prices`, `customer_group_price_lists`, `branch_price_lists`, `product_recipes`, `product_recipe_items`, `product_bundles`, `product_bundle_items`, `product_images`, `product_tags`.
4. **Modul 7 — Pelanggan, Profil Kredit & Loyalitas:**
   - Tabel: `customer_groups`, `customers`, `customer_profiles`, `customer_addresses`, `customer_credit_ledgers`, `loyalty_programs`, `loyalty_points_ledger`, `loyalty_tiers`, `customer_rfm_scores`, `customer_tags`, `customer_tag_relations`, `customer_interactions`, `customer_merge_histories`, `customer_consents`.
5. **Modul 9 — Pajak, Diskon, Biaya Tambahan & Perhitungan Transaksi:**
   - Tabel: `taxes`, `tax_rates`, `branch_taxes`, `product_taxes`, `additional_charges`, `branch_additional_charges`, `cashier_discount_limits`, `rounding_rules`, `tax_exemption_certificates`, `transaction_calculation_logs`, `rounding_ledgers`.

### **Tahap 3: Logistik Persediaan & Pengadaan**
6. **Modul 4 — Persediaan, Mutasi, Reservasi & HPP:**
   - Tabel: `inventory_stocks`, `inventory_balances`, `inventory_transactions`, `inventory_transaction_items`, `inventory_lots`, `inventory_reservations`, `stock_transfers`, `stock_transfer_items`, `stock_counts`, `stock_count_items`, `stock_adjustments`, `stock_adjustment_items`, `inventory_cost_balances`, `inventory_cost_adjustments`, `reorder_rules`, `inventory_snapshots`, `stock_valuation_ledgers`, `stock_write_offs`, `stock_write_off_items`.
7. **Modul 5 — Pengadaan, Supplier, PO & Penerimaan:**
   - Tabel: `suppliers`, `supplier_contacts`, `supplier_products`, `purchase_requests`, `purchase_request_items`, `purchase_orders`, `purchase_order_items`, `goods_receipts`, `goods_receipt_items`, `supplier_invoices`, `supplier_invoice_items`, `supplier_down_payments`, `landed_costs`, `landed_cost_allocations`, `purchase_returns`, `purchase_return_items`, `supplier_credit_notes`.

### **Tahap 4: Kanal Transaksi & Penjualan**
8. **Modul 3 — Penjualan, POS Kasir, Shift, Pembayaran & Retur:**
   - Tabel: `cashier_shifts`, `cashier_cash_transactions`, `sales`, `sale_items`, `sales_item_modifiers`, `sales_promotions`, `sales_additional_charges`, `payments`, `payment_allocations`, `sales_returns`, `sales_return_items`, `sales_drafts`, `sales_draft_items`, `offline_sync_logs`, `approval_requests`, `sales_order_deliveries`, `sales_invoices`, `sales_reconciliations`, `sales_tips`, `sales_void_logs`, `pos_session_counters`, `sales_notes`.
9. **Modul 8 — Omnichannel, Toko Online & Sinkronisasi:**
   - Tabel: `online_stores`, `storefront_banners`, `storefront_nav_menus`, `online_product_catalog`, `sales_orders`, `sales_order_items`, `sales_order_tracking`, `shipping_methods`, `shipping_zones`, `shipping_rates`, `promotions`, `coupons`, `coupon_usages`, `marketplace_integrations`, `marketplace_product_mappings`, `marketplace_order_sync_logs`, `marketplace_settlements`, `webhook_events`.

### **Tahap 5: Keuangan Operasional & Akuntansi**
10. **Modul 6 — Two-Tier Finance, Kas/Bank & Akuntansi SAK:**
    - Tabel: `payment_methods`, `financial_accounts`, `cash_registers`, `cash_register_logs`, `financial_transactions`, `financial_transfers`, `expense_categories`, `expense_vouchers`, `expense_voucher_items`, `debt_receivable_ledgers`, `debt_receivable_settlements`, `chart_of_accounts`, `accounting_periods`, `journal_entries`, `journal_entry_lines`, `account_balances`, `fiscal_years`, `general_ledgers`, `tax_ledgers`, `fixed_assets`, `fixed_asset_depreciations`, `bank_reconciliations`, `bank_reconciliation_lines`, `reconciliation_adjustments`.

### **Tahap 6: Analitik & Business Intelligence**
11. **Modul 10 — Laporan, Analitik & Dashboard:**
    - Tabel: `report_definitions`, `report_categories`, `report_schedules`, `report_schedule_recipients`, `report_exports`, `dashboard_widgets`, `user_dashboard_preferences`, `user_dashboard_widget_instances`, `analytics_daily_sales`, `analytics_daily_inventory`, `analytics_hourly_traffic`, `analytics_product_performances`, `analytics_cashier_metrics`, `analytics_branch_benchmarks`, `report_execution_logs`, `financial_snapshot_ledgers`.

---

# 4. KONTRAK STANDAR DOMAIN EVENT BUS

Seluruh event bisnis menggunakan penamaan eksplisit yang merefleksikan status transaksi sebenarnya:

### Daftar Event Baku Lintas Modul:
1. `sale.posted` — Transaksi penjualan POS telah sah dibukukan (memotong stok fisik, membentuk piutang/alokasi).
2. `payment.received` — Uang pembayaran diterima (menambah saldo kas/bank, mengalokasikan pembayaran ke invoice).
3. `sale.cancelled` — Penjualan dibatalkan sebelum realisasi pengiriman/pembayaran.
4. `sale.returned` — Barang retur diterima, stok masuk karantina/baik, dana dikembalikan atau dicatat deposit.
5. `sales_order.placed` — Pesanan toko online/marketplace masuk (memicu *soft reservation* stok).
6. `sales_order.confirmed` — Pesanan online disetujui penjual untuk diproses.
7. `sales_order.cancelled` — Pesanan online dibatalkan (melepas *soft reservation* stok).
8. `goods_receipt.posted` — Barang dari supplier resmi diterima di gudang (menambah stok fisik & memperbarui MAC HPP).
9. `inventory.low_stock` — Saldo stok berada di bawah batas minimum reorder point.

### Skema Baku Payload Domain Event
```json
{
  "event_id": "evt_01JMWXYZ7890ABCDEF123456",
  "event_type": "sale.posted",
  "aggregate_type": "sale",
  "aggregate_id": 100254,
  "tenant_id": 1,
  "branch_id": 2,
  "occurred_at": "2026-11-23T14:40:00.123456Z",
  "published_at": "2026-11-23T14:40:00.250100Z",
  "correlation_id": "corr_01JMWXYZ7890ABCDEF000001",
  "causation_id": "req_01JMWXYZ7890ABCDEF999999",
  "schema_version": "2.0",
  "data": {
    "invoice_number": "INV/20261123/0001",
    "customer_id": 45,
    "warehouse_id": 3,
    "grand_total": "150000.00",
    "total_tax": "14864.86",
    "total_discount": "0.00",
    "items_count": 2,
    "lines": [
      {
        "product_variant_id": 105,
        "quantity": 2.000,
        "unit_price": "75000.00",
        "uom_id": 1
      }
    ]
  }
}
```

---

# 5. ATURAN PEMBAGIAN ACID VS EVENTUAL CONSISTENCY

| Proses Bisnis | Mekanisme Konsistensi | Penjelasan Teknis & Alur |
|---|---|---|
| **Posting Penjualan POS Online** | **Strict ACID** | Validasi harga -> Validasi diskon/pajak (Modul 9) -> Validasi & Kunci Baris Stok `lockForUpdate` -> Posting Penjualan (Modul 3) -> Catat Pembayaran jika ada -> Buat Mutasi Inventori melalui `InventoryService` -> Tulis ke `integration_outbox` -> Commit DB Transaction. Jika ada yang gagal, seluruhnya rollback. |
| **Mutasi Stok Terkait Penjualan** | **Strict ACID** | Wajib melalui `InventoryService`, Modul 3 tidak boleh melakukan direct SQL update ke tabel persediaan. |
| **Pencatatan Pembayaran** | **Strict ACID** | Terikat dalam transaksi penjualan atau alokasi invoice kasir. |
| **Pencatatan Outbox Event** | **Strict ACID** | Ditulis dalam transaksi SQL yang sama dengan mutasi bisnis guna menjamin reliabilitas. |
| **POS Offline Sync** | **Eventual Consistency** | Terminal offline menyimpan ke IndexedDB lokal. Saat terhubung online, sync dilakukan secara batch dengan idempotency key. Stok negatif diperbolehkan sementara dengan alert anomali. |
| **Pesanan Marketplace / Omnichannel** | **Decoupled Workflow** | Pembuatan order, soft reservation stok, konfirmasi admin, dan pembayaran berjalan mengikuti state machine masing-masing. Tidak dipaksakan dalam 1 transaksi SQL. |
| **Pembaruan Analitik & Dashboard** | **Eventual Consistency** | Worker background membaca event dari outbox dan memperbarui tabel analitik proyeksi. |
| **Notifikasi Multi-Kanal (WA/Email)** | **Eventual Consistency** | Diproses oleh queue worker secara asinkron; kegagalan provider SMS/WA tidak membatalkan penjualan kasir. |
| **Webhook Keluar (Outbound)** | **Eventual Consistency** | Diproses dari outbox dengan mekanisme retry backoff eksponensial. |
| **Kalkulasi RFM Pelanggan** | **Eventual Consistency** | Agregasi periodik harian/mingguan via scheduler worker. |
| **Rekonsiliasi Analitik Finansial** | **Scheduled Task** | Pemeriksaan berkala mencocokkan total analitik dengan buku besar transaksi riil. |

---

# 6. ATURAN KEPEMILIKAN DATA (BOUNDED CONTEXT DATA OWNERSHIP)

Untuk menegakkan batas isolasi domain yang ketat, aturan kepemilikan data ditetapkan sebagai berikut:

```text
┌────────────────────────────────────────────────────────────────────────┐
│                        PRINSIP DATA GOVERNANCE                         │
│  "Setiap modul adalah pemilik eksklusif dari tabel datanya sendiri.    │
│   Modul lain DILARANG KERAS melakukan INSERT, UPDATE, atau DELETE      │
│   langsung pada tabel yang bukan miliknya. Akses baca lintas modul     │
│   wajib menggunakan Internal Service API atau Read-Model Contract."    │
└────────────────────────────────────────────────────────────────────────┘
```

### Matriks Kepemilikan & Akses Data:
| Entitas Data | Modul Pemilik Eksklusif | Modul yang Diizinkan Mengakses & Caranya |
|---|---|---|
| **Master Produk & Barcode** | **Modul 2** | Modul 3, 5, 8, 10 via `ProductQueryService` / Read Contract |
| **Hierarki Harga Jual** | **Modul 2** | Modul 3, 8 via `PricingEngineService` |
| **Fisik & Mutasi Stok** | **Modul 4** | Modul 3, 5, 8 via `InventoryService` (Mutasi, Reservasi, Cek Saldo) |
| **HPP & Valuasi Persediaan** | **Modul 4** | Modul 6 (Jurnal COGS), Modul 10 (Laporan Valuasi) |
| **Penjualan & Kasir** | **Modul 3** | Modul 4 (Stok keluar), Modul 6 (Jurnal penjualan), Modul 7 (Loyalitas), Modul 10 |
| **Pembayaran & Setoran Kasir** | **Modul 3** | Modul 6 (Buku kas operasional & rekonsiliasi), Modul 10 |
| **Pengadaan & Hutang Supplier** | **Modul 5** | Modul 4 (Penerimaan stok), Modul 6 (Jurnal AP & pembayaran supplier), Modul 10 |
| **Jurnal Akuntansi & Buku Kas** | **Modul 6** | Modul 10 via `FinancialReportQueryService` |
| **Pelanggan & Poin Loyalitas** | **Modul 7** | Modul 3, 8 via `CustomerService` (Cek limit kredit, mutasi poin) |
| **Perhitungan Pajak & Diskon** | **Modul 9** | Modul 3, 5, 8 via `CalculationPipelineService` (Penjualan & Pembelian) |
| **Audit Trail & Log Aktivitas** | **Modul 11** | Seluruh modul via `AuditService::log()` & `ActivityLogger::record()` |
| **Notifikasi & Pesan Keluar** | **Modul 11** | Seluruh modul via `NotificationDispatcher::dispatch()` |
