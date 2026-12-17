# Kebijakan Penghapusan & Retensi Data Database KTipen

**Status:** Dokumen Kebijakan (Phase 4B) — *Belum diterapkan sebagai perubahan FK/migration sampai disetujui.*

---

## 1. Prinsip Umum

1. **Transaksi historis tidak boleh hilang hanya karena master data dihapus.**
2. **Soft Delete diutamakan** untuk seluruh entitas master dan transaksi utama (`tenants`, `users`, `platform_users`, `branches`, `warehouses`, `products`, `product_variants`, `product_categories`, `customers`, `suppliers`, `sales`, `purchase_orders`, `expense_categories`, `expenses`).
3. **Hard Delete (`DELETE`)** hanya diperbolehkan untuk data sementara/token/konfigurasi non-historis (seperti `personal_access_tokens`, `password_reset_tokens`, `held_transactions`, `restaurant_tables` yang belum pernah dipakai transaksi, atau entri pivot akses yang dicabut).
4. **Penghapusan tenant** wajib mempertimbangkan kewajiban penyimpanan data historis billing (`invoices`, `tenant_subscriptions`), jejak audit (`platform_audit_logs`, `operational_audit_logs`), dan integritas lintas database.

---

## 2. Kebijakan per Entitas

| Entitas | Mekanisme yang Diizinkan | Kebijakan Relasi & Histori | Kondisi `restrict` / `cascade` / `nullOnDelete` |
|---|---|---|---|
| **Tenant** (`tenants`) | Soft Delete + Nonaktifkan status (`suspended` / `archived`) | Data billing (`invoices`, `tenant_subscriptions`), `platform_audit_logs`, dan seluruh data `operational` tidak boleh terhapus fisik secara otomatis. | Target fase hardening: ubah FK `tenant_id` pada `invoices` & `tenant_subscriptions` dari `cascadeOnDelete()` menjadi `restrictOnDelete()`. |
| **User** (`users`, `platform_users`) | Soft Delete + `status = 'inactive'` + pencabutan token (`personal_access_tokens`) | Transaksi POS (`sales.user_id`), shift (`cashier_shifts.user_id`), mutasi stok, dan audit log tetap menyimpan referensi `user_id` sebagai histori. | Token & akses (`user_branch_access`, `user_warehouse_access`) boleh `cascadeOnDelete()`; log audit menggunakan `nullOnDelete()` atau `restrictOnDelete()`. |
| **Branch** (`branches`) | Soft Delete + `status = 'inactive'` | Cabang yang sudah memiliki shift, penjualan, pembelian, atau stok tidak boleh dihapus fisik. | Pivot `branch_warehouse` & `user_branch_access` boleh `cascadeOnDelete()` hanya saat branch benar-benar belum bertransaksi; tabel transaksi wajib `restrictOnDelete()`. |
| **Warehouse** (`warehouses`) | Soft Delete + `status = 'inactive'` | Gudang yang memiliki saldo stok (`inventory_balances`), mutasi stok, atau transaksi tidak boleh dihapus fisik. | Tabel saldo/mutasi/transaksi wajib `restrictOnDelete()`; `user_warehouse_access` boleh `cascadeOnDelete()`. |
| **Produk & Varian** (`products`, `product_variants`) | Soft Delete + `is_active = false` | Produk yang sudah muncul di `sale_items`, `purchase_order_items`, `goods_receipt_items`, atau `inventory_transaction_items` tidak boleh dihapus fisik. | `product_barcodes` & `product_unit_conversions` boleh `cascadeOnDelete()` jika induk di-hard-delete sebelum pernah bertransaksi; tabel transaksi wajib `restrictOnDelete()`. |
| **Pelanggan & Supplier** (`customers`, `suppliers`) | Soft Delete + `is_active = false` | Riwayat penjualan (`sales.customer_id`), pembelian (`purchase_orders.supplier_id`), dan pembayaran pemasok harus tetap utuh. | Tabel transaksi wajib `restrictOnDelete()` (atau `nullOnDelete()` hanya jika diizinkan, namun `restrictOnDelete()` lebih aman untuk supplier/customer aktif). |
| **Transaksi** (`sales`, `purchase_orders`, `goods_receipts`, `inventory_transactions`, `expenses`) | **Tidak boleh dihapus fisik** (gunakan status `voided` / `cancelled` + jurnal pembalik/retur) | Seluruh transaksi operasional adalah catatan akuntansi & persediaan permanen. | Detail item (`sale_items`, `payments`, `purchase_order_items`, `goods_receipt_items`) tidak boleh ter-cascade secara independen karena header transaksi tidak pernah di-hard-delete. |
| **Log Audit** (`platform_audit_logs`, `operational_audit_logs`) | **Append-Only (Immutable)** | Tidak boleh diubah atau dihapus oleh aplikasi operasional; retensi mengikuti kebijakan arsip/compliance. | Referensi `user_id` / `platform_user_id` / `tenant_id` menggunakan `nullOnDelete()` agar log tetap bertahan bila user dinonaktifkan. |

---

## 3. Hasil Verifikasi Aktual & Rencana Implementasi

- **Sudah Terlindungi di Skema Aktif (`operational`):** `sales.branch_id`, `sales.warehouse_id`, `sales.user_id`, `sale_items.product_variant_id`, dan `payments.payment_method_id` **sudah** menggunakan `restrictOnDelete()`, sehingga penghapusan fisik master data yang sudah bertransaksi otomatis ditolak oleh database. `tenants` menggunakan `softDeletes()`, sehingga soft delete tidak memicu `ON DELETE CASCADE`.
- Perubahan lanjutan dari `cascadeOnDelete()` ke `restrictOnDelete()` pada `tenant_subscriptions.tenant_id` dan `invoices.tenant_id` (untuk mencegah risiko `forceDelete()`) **tidak dijalankan pada Phase 4C**, dan baru akan dieksekusi melalui migration terpisah setelah disetujui bersama keputusan bisnis retensi tenant.
