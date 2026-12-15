# MASTER ERD & INVENTARIS SKEMA DATABASE LINTAS MODUL (184 TABEL)
# SALAMPOS 2.0 CONSOLIDATED DATABASE INVENTORY (CANONICAL SCHEMA)

**Proyek:** SalamPOS 2.0  
**Status:** DIKUNCI — BASELINE RESMI (CANONICAL ALIGNED)  
**Total Tabel:** 184 Tabel  
**Arsitektur Database:** Multi-Tenant Shared Database dengan Composite Context Isolation (`tenant_id`, `branch_id`).

---

## 1. REKAPITULASI JUMLAH TABEL PER MODUL

| No. | Kode Modul | Nama Modul | Jumlah Tabel | Dokumen Spesifikasi Resmi |
|---|---|---|---|---|
| 1 | MOD-01 | SaaS Platform, Tenancy, Organisasi & RBAC | 19 Tabel | [SPESIFIKASI_FINAL_MODUL_1_TENANT_AKSES.md](file:///c:/laragon/www/SalamPOS/docs/blueprints/SPESIFIKASI_FINAL_MODUL_1_TENANT_AKSES.md) |
| 2 | MOD-02 | Master Produk, Varian, UOM & Multi-Pricing | 20 Tabel | [SPESIFIKASI_FINAL_MODUL_2_PRODUK_HARGA.md](file:///c:/laragon/www/SalamPOS/docs/blueprints/SPESIFIKASI_FINAL_MODUL_2_PRODUK_HARGA.md) |
| 3 | MOD-03 | POS Terminal, Penjualan, Shift Kasir & Retur | 22 Tabel | [SPESIFIKASI_FINAL_MODUL_3_SALES_POS.md](file:///c:/laragon/www/SalamPOS/docs/blueprints/SPESIFIKASI_FINAL_MODUL_3_SALES_POS.md) |
| 4 | MOD-04 | Persediaan, Mutasi Stok, HPP & Batch/Lot | 19 Tabel | [SPESIFIKASI_FINAL_MODUL_4_INVENTORI.md](file:///c:/laragon/www/SalamPOS/docs/blueprints/SPESIFIKASI_FINAL_MODUL_4_INVENTORI.md) |
| 5 | MOD-05 | Pengadaan, Supplier, PO & Landed Cost | 17 Tabel | [SPESIFIKASI_FINAL_MODUL_5_PEMBELIAN.md](file:///c:/laragon/www/SalamPOS/docs/blueprints/SPESIFIKASI_FINAL_MODUL_5_PEMBELIAN.md) |
| 6 | MOD-06 | Two-Tier Finance, Kas/Bank & Akuntansi SAK | 24 Tabel | [SPESIFIKASI_FINAL_MODUL_6_KEUANGAN.md](file:///c:/laragon/www/SalamPOS/docs/blueprints/SPESIFIKASI_FINAL_MODUL_6_KEUANGAN.md) |
| 7 | MOD-07 | Pelanggan, B2B/B2C, Kredit & Loyalitas | 14 Tabel | [SPESIFIKASI_FINAL_MODUL_7_PELANGGAN_CRM.md](file:///c:/laragon/www/SalamPOS/docs/blueprints/SPESIFIKASI_FINAL_MODUL_7_PELANGGAN_CRM.md) |
| 8 | MOD-08 | Omnichannel, Toko Online & Sinkronisasi | 19 Tabel | [SPESIFIKASI_FINAL_MODUL_8_OMNICHANNEL.md](file:///c:/laragon/www/SalamPOS/docs/blueprints/SPESIFIKASI_FINAL_MODUL_8_OMNICHANNEL.md) |
| 9 | MOD-09 | Pajak, Diskon, Biaya Tambahan & Pembulatan | 11 Tabel | [SPESIFIKASI_FINAL_MODUL_9_PAJAK_PERHITUNGAN.md](file:///c:/laragon/www/SalamPOS/docs/blueprints/SPESIFIKASI_FINAL_MODUL_9_PAJAK_PERHITUNGAN.md) |
| 10 | MOD-10 | Laporan, Analitik, BI Dashboard & Proyeksi | 16 Tabel | [SPESIFIKASI_FINAL_MODUL_10_LAPORAN_ANALITIK.md](file:///c:/laragon/www/SalamPOS/docs/blueprints/SPESIFIKASI_FINAL_MODUL_10_LAPORAN_ANALITIK.md) |
| 11 | MOD-11 | Notifikasi, Audit Trail, Workflow & Outbox | 16 Tabel | [SPESIFIKASI_FINAL_MODUL_11_NOTIFIKASI_AUDIT_INTEGRASI.md](file:///c:/laragon/www/SalamPOS/docs/blueprints/SPESIFIKASI_FINAL_MODUL_11_NOTIFIKASI_AUDIT_INTEGRASI.md) |
| - | **TOTAL** | **KONSOLIDASI MENYELURUH SALAMPOS 2.0** | **184 TABEL** | - |

---

## 2. INVENTARIS RESMI 184 TABEL (CANONICAL NAMES)

### Modul 1: Tenancy, Akses & Perangkat (19 Tabel)
1. `tenants`
2. `tenant_profiles`
3. `subscription_plans`
4. `modules`
5. `features`
6. `plan_modules`
7. `plan_features`
8. `subscriptions`
9. `subscription_items`
10. `saas_invoices`
11. `saas_payments`
12. `branches`
13. `warehouses`
14. `users`
15. `roles`
16. `permissions`
17. `user_roles`
18. `role_permissions`
19. `pos_terminals`

### Modul 2: Master Produk & Multi-Pricing (20 Tabel)
20. `product_categories`
21. `brands`
22. `units`
23. `unit_conversions`
24. `products`
25. `product_variants`
26. `variant_attributes`
27. `variant_attribute_values`
28. `product_variant_combinations`
29. `product_barcodes`
30. `price_lists`
31. `product_prices`
32. `customer_group_price_lists`
33. `branch_price_lists`
34. `product_recipes`
35. `product_recipe_items`
36. `product_bundles`
37. `product_bundle_items`
38. `product_images`
39. `product_tags`

### Modul 3: Sales, POS & Kasir (22 Tabel)
40. `cashier_shifts`
41. `cashier_cash_transactions`
42. `sales`
43. `sale_items` *(Canonical: diselaraskan dari sales_items)*
44. `sales_item_modifiers`
45. `sales_promotions`
46. `sales_additional_charges`
47. `payments`
48. `payment_allocations`
49. `sales_returns`
50. `sales_return_items`
51. `sales_drafts`
52. `sales_draft_items`
53. `offline_sync_logs`
54. `approval_requests`
55. `sales_order_deliveries`
56. `sales_invoices`
57. `sales_reconciliations`
58. `sales_tips`
59. `sales_void_logs`
60. `pos_session_counters`
61. `sales_notes`

### Modul 4: Persediaan, Stok & HPP (19 Tabel)
62. `inventory_stocks`
63. `inventory_balances` *(Canonical: saldo cepat per varian & gudang)*
64. `inventory_transactions` *(Canonical: header transaksi inventori)*
65. `inventory_transaction_items` *(Canonical: buku besar rincian mutasi stok)*
66. `inventory_lots` *(Canonical: batch & lot tracking)*
67. `inventory_reservations` *(Canonical: soft & hard stock reservation)*
68. `stock_transfers`
69. `stock_transfer_items`
70. `stock_counts` *(Canonical: stok opname)*
71. `stock_count_items` *(Canonical: item stok opname)*
72. `stock_adjustments`
73. `stock_adjustment_items`
74. `inventory_cost_balances` *(Canonical: saldo valuasi & MAC HPP)*
75. `inventory_cost_adjustments` *(Canonical: penyesuaian HPP retroaktif)*
76. `reorder_rules`
77. `inventory_snapshots`
78. `stock_valuation_ledgers`
79. `stock_write_offs`
80. `stock_write_off_items`

### Modul 5: Pengadaan & Pembelian (17 Tabel)
81. `suppliers`
82. `supplier_contacts`
83. `supplier_products`
84. `purchase_requests`
85. `purchase_request_items`
86. `purchase_orders`
87. `purchase_order_items`
88. `goods_receipts`
89. `goods_receipt_items`
90. `supplier_invoices` *(Canonical: diselaraskan dari supplier_bills)*
91. `supplier_invoice_items`
92. `supplier_down_payments`
93. `landed_costs`
94. `landed_cost_allocations`
95. `purchase_returns`
96. `purchase_return_items`
97. `supplier_credit_notes`

### Modul 6: Keuangan, Kas & Akuntansi (24 Tabel)
98. `payment_methods`
99. `financial_accounts`
100. `cash_registers`
101. `cash_register_logs`
102. `financial_transactions`
103. `financial_transfers`
104. `expense_categories`
105. `expense_vouchers`
106. `expense_voucher_items`
107. `debt_receivable_ledgers`
108. `debt_receivable_settlements`
109. `chart_of_accounts`
110. `accounting_periods`
111. `journal_entries`
112. `journal_entry_lines`
113. `account_balances`
114. `fiscal_years`
115. `general_ledgers`
116. `tax_ledgers`
117. `fixed_assets`
118. `fixed_asset_depreciations`
119. `bank_reconciliations`
120. `bank_reconciliation_lines`
121. `reconciliation_adjustments`

### Modul 7: Pelanggan, CRM & Loyalitas (14 Tabel)
122. `customer_groups`
123. `customers`
124. `customer_profiles`
125. `customer_addresses`
126. `customer_credit_ledgers`
127. `loyalty_programs`
128. `loyalty_points_ledger`
129. `loyalty_tiers`
130. `customer_rfm_scores`
131. `customer_tags`
132. `customer_tag_relations`
133. `customer_interactions`
134. `customer_merge_histories`
135. `customer_consents`

### Modul 8: Omnichannel & Toko Online (19 Tabel)
136. `online_stores` *(Canonical: diselaraskan dari online_storefronts)*
137. `storefront_banners`
138. `storefront_nav_menus`
139. `online_product_catalog`
140. `sales_orders` *(Canonical: pesanan penjualan online/marketplace)*
141. `sales_order_items`
142. `sales_order_tracking`
143. `shipping_methods`
144. `shipping_zones`
145. `shipping_rates`
146. `promotions`
147. `coupons`
148. `coupon_usages`
149. `marketplace_integrations`
150. `marketplace_product_mappings`
151. `marketplace_order_sync_logs`
152. `marketplace_settlements`
153. `webhook_events`

### Modul 9: Pajak, Diskon & Perhitungan (11 Tabel)
154. `taxes`
155. `tax_rates`
156. `branch_taxes`
157. `product_taxes`
158. `additional_charges`
159. `branch_additional_charges`
160. `cashier_discount_limits`
161. `rounding_rules`
162. `tax_exemption_certificates`
163. `transaction_calculation_logs`
164. `rounding_ledgers`

### Modul 10: Laporan, Analitik & Dashboard (16 Tabel)
165. `report_definitions`
166. `report_categories`
167. `report_schedules`
168. `report_schedule_recipients`
169. `report_exports`
170. `dashboard_widgets`
171. `user_dashboard_preferences` *(Canonical: preferensi dashboard pengguna)*
172. `user_dashboard_widget_instances`
173. `analytics_daily_sales`
174. `analytics_daily_inventory`
175. `analytics_hourly_traffic`
176. `analytics_product_performances`
177. `analytics_cashier_metrics`
178. `analytics_branch_benchmarks`
179. `report_execution_logs`
180. `financial_snapshot_ledgers`

### Modul 11: Notifikasi, Audit & Integrasi (16 Tabel)
181. `system_notifications`
182. `notification_templates`
183. `user_notification_preferences`
184. `audit_logs`
185. `activity_logs`
186. `workflow_definitions`
187. `workflow_steps`
188. `approval_logs`
189. `automation_rules`
190. `automation_execution_logs`
191. `outbound_webhooks`
192. `webhook_deliveries`
193. `api_keys`
194. `external_service_credentials`
195. `system_error_logs`
196. `integration_outbox`

---

## 3. PRINSIP INTEGRITAS DATA & REFERENTIAL INTEGRITY

1. **Composite Primary & Foreign Keys:**
   Setiap tabel operasional memiliki `tenant_id`. Foreign key antar tabel anak dan induk wajib mengecek integritas `tenant_id` untuk mencegah isolasi bocor (*tenant leakage*).
2. **Cascading vs Restrict Policy:**
   - Hapus tenant (`tenants` ON DELETE CASCADE) menghapus seluruh cabang dan dokumen terkait.
   - Hapus cabang/gudang (`branches` / `warehouses`) **DILARANG (RESTRICT)** bila sudah ada riwayat transaksi penjualan (`sales`) atau mutasi stok (`inventory_transaction_items`).
3. **Audit Log & Ledger Append-Only Protection:**
   Tabel `audit_logs`, `inventory_transaction_items`, dan `journal_entry_lines` diproteksi secara kode di level Laravel Model Trait (`ImmutableModel`) yang melempar exception bila dipanggil metode `update()` atau `delete()`.
