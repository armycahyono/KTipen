# SALAMPOS 2.0 — AUDIT RELASI 2.2-C: PENJUALAN, KASIR, PEMBAYARAN & RETUR
# PETA INTEGRITAS REFERENSIAL SALES & POS TRANSACTIONAL ENGINE

**Proyek:** SalamPOS 2.0  
**Status:** DOKUMEN AUDIT ARSITEKTUR TAHAP 2.2-C  
**Lingkup:** Modul 3 (Tabel 39–62 pada Registry)  
**Prinsip Dasar:** *Omnichannel Sales Header, Immutable Line Items, Split Payment Ledger, Shift Reconciliation, Inspection-Based Returns, Generic Supervisor Approval.*

---

## 1. STRUKTUR HIERARKI DOMAIN PENJUALAN & KASIR

```text
                                [tenants]
                                    │
            ┌───────────────────────┼───────────────────────┐
            ▼                       ▼                       ▼
       [branches]           [pos_terminals]          [payment_methods]
            │                       │                       │
            ├───────────────────────┴───────────────────────┤
            ▼                                               ▼
     [cash_registers]                                   [payments]
            │                                         (Tender/Change)
            ▼                                               │
     [cashier_shifts]                                       │
            │                                               ▼
            ├─────────────────┐                   [payment_allocations]
            ▼                 ▼                             │
     [cash_movements]  [cashier_shift_payments]             │
                                                            │
════════════════════════════════════════════════════════════╧══════════════════
                         DOKUMEN TRANSAKSI PENJUALAN
══════════════════════════════════════════════════════════════════════════════
                                 [sales] ◀──────────────────┘
                                    │
       ┌──────────────┬─────────────┼──────────────┬──────────────┐
       ▼              ▼             ▼              ▼              ▼
  [sale_items]   [discounts]   [add_charges]  [sequences]    [approvals]
       │                            │
       ├──────────────┬─────────────┤
       ▼              ▼             ▼
  [components]   [item_taxes]  [charge_taxes]

══════════════════════════════════════════════════════════════════════════════
                         ALUR RETUR & PEMBATALAN
══════════════════════════════════════════════════════════════════════════════
                             [sales_returns] ──▶ (Merujuk sales.id)
                                    │
                     ┌──────────────┴──────────────┐
                     ▼                             ▼
            [sales_return_items]      [sales_return_inspections]
                                      (Sellable / Quarantine / Damaged)
```

---

## 2. DAFTAR LENGKAP FOREIGN KEY & KARDINALITAS (BAGIAN 2.2-C)

| No. | Tabel Sumber (Child) | Kolom FK | Tabel Tujuan (Parent) | Kolom PK Induk | Kardinalitas | Nullable? | Aturan ON DELETE | Mekanisme Relasi & Validasi Integritas |
|---|---|---|---|---|---|---|---|---|
| 1 | `sales` | `tenant_id` | `tenants` | `id` | 1:N | **NOT NULL** | **RESTRICT** | Transaksi penjualan tidak boleh terhapus jika tenant ditutup. |
| 2 | `sales` | `branch_id` | `branches` | `id` | N:1 | **NOT NULL** | **RESTRICT** | Cabang penerbit transaksi. Wajib milik tenant yang sama. |
| 3 | `sales` | `pos_terminal_id` | `pos_terminals`| `id` | N:1 | **NULLABLE** | **RESTRICT** | Terminal kasir fisik (NULL jika pesanan online/order pickup). |
| 4 | `sales` | `cashier_shift_id`| `cashier_shifts`| `id` | N:1 | **NULLABLE** | **RESTRICT** | Sesi shift kasir yang memproses penjualan langsung di kasir. |
| 5 | `sales` | `customer_id` | `customers` | `id` | N:1 | **NULLABLE** | **RESTRICT** | Pelanggan pembeli (NULL = Pelanggan Umum / Guest). |
| 6 | `sales` | `warehouse_id` | `warehouses` | `id` | N:1 | **NOT NULL** | **RESTRICT** | Gudang toko tempat barang fisik dikeluarkan. |
| 7 | `sale_items` | `sale_id` | `sales` | `id` | 1:N | **NOT NULL** | **CASCADE** | Rincian item penjualan. Cascade hanya saat status `draft`. |
| 8 | `sale_items` | `product_variant_id`| `product_variants`| `id` | N:1 | **NOT NULL** | **RESTRICT** | Varian produk yang terjual. |
| 9 | `sale_items` | `unit_id` | `units` | `id` | N:1 | **NOT NULL** | **RESTRICT** | Satuan penjualan (Pcs, Box). Snapshot faktor konversi tersimpan. |
| 10 | `sale_item_components`| `sale_item_id` | `sale_items` | `id` | 1:N | **NOT NULL** | **CASCADE** | Snapshot bahan resep/bundle yang terpotong saat item terjual. |
| 11 | `sale_item_components`| `component_variant_id`| `product_variants`| `id`| N:1 | **NOT NULL** | **RESTRICT** | Varian bahan baku yang dipotong stok fisiknya. |
| 12 | `sale_item_taxes` | `sale_item_id` | `sale_items` | `id` | 1:N | **NOT NULL** | **CASCADE** | Rincian pajak per baris belanjaan (PPN, PBJT). |
| 13 | `sale_discounts` | `sale_id` | `sales` | `id` | 1:N | **NOT NULL** | **CASCADE** | Diskon level faktur maupun alokasi voucher promosi. |
| 14 | `sale_discounts` | `sale_item_id` | `sale_items` | `id` | N:1 | **NULLABLE** | **CASCADE** | Jika diskon melekat khusus pada baris item tertentu. |
| 15 | `sale_additional_charges`| `sale_id` | `sales` | `id` | 1:N | **NOT NULL** | **CASCADE** | Biaya tambahan transaksi (service charge, ongkir, packing). |
| 16 | `sale_additional_charge_taxes`| `sale_additional_charge_id`| `sale_additional_charges`| `id`| 1:N | **NOT NULL**| **CASCADE** | Rincian pajak yang dikenakan atas biaya tambahan. |
| 17 | `sale_number_sequences`| `branch_id` | `branches` | `id` | N:1 | **NOT NULL** | **CASCADE** | Counter urutan nomor faktur per cabang. |
| 18 | `payment_methods` | `tenant_id` | `tenants` | `id` | 1:N | **NOT NULL** | **CASCADE** | Master metode pembayaran (Tunai, QRIS, EDC BCA). |
| 19 | `payments` | `tenant_id` | `tenants` | `id` | 1:N | **NOT NULL** | **RESTRICT** | Buku arus uang riil. Dilarang dihapus secara fisik. |
| 20 | `payments` | `payment_method_id`| `payment_methods`| `id` | N:1 | **NOT NULL** | **RESTRICT** | Metode bayar. Tidak boleh dihapus jika sudah ada transaksi. |
| 21 | `payment_allocations` | `payment_id` | `payments` | `id` | 1:N | **NOT NULL** | **RESTRICT** | Alokasi pelunasan uang riil ke dokumen tagihan. |
| 22 | `payment_allocations` | `allocatable_id`| `sales` / `receivables`| `id` | N:1 | **NOT NULL** | **RESTRICT** | Polimorfik: menghubungkan alokasi ke dokumen tagihan sah. |
| 23 | `payment_gateway_transactions`| `payment_id`| `payments` | `id` | 1:1 | **NULLABLE** | **CASCADE** | Payload raw webhook dari payment gateway (Midtrans, Xendit). |
| 24 | `payment_refunds` | `sale_id` | `sales` | `id` | N:1 | **NOT NULL** | **RESTRICT** | Dokumen otorisasi pengembalian dana kepada pelanggan. |
| 25 | `cash_registers` | `branch_id` | `branches` | `id` | N:1 | **NOT NULL** | **RESTRICT** | Laci kasir fisik meja kasir (*Hardware Cash Drawer*). |
| 26 | `cashier_shifts` | `cash_register_id`| `cash_registers`| `id`| N:1 | **NOT NULL** | **RESTRICT** | Laci kasir yang dibuka pada sesi kerja tersebut. |
| 27 | `cashier_shifts` | `user_id` | `users` | `id` | N:1 | **NOT NULL** | **RESTRICT** | Kasir penanggung jawab shift. |
| 28 | `cashier_shift_payments`| `cashier_shift_id`| `cashier_shifts`| `id`| 1:N | **NOT NULL** | **CASCADE** | Rekapitulasi pembayaran non-tunai per shift per metode. |
| 29 | `cash_movements` | `cashier_shift_id`| `cashier_shifts`| `id`| 1:N | **NOT NULL** | **RESTRICT** | Mutasi uang kas masuk/keluar laci kasir di luar penjualan. |
| 30 | `sales_returns` | `sale_id` | `sales` | `id` | N:1 | **NOT NULL** | **RESTRICT** | Header retur penjualan. **Wajib merujuk faktur asli**. |
| 31 | `sales_return_items` | `sales_return_id`| `sales_returns`| `id` | 1:N | **NOT NULL** | **CASCADE** | Rincian item barang belanjaan yang dikembalikan. |
| 32 | `sales_return_items` | `sale_item_id` | `sale_items` | `id` | N:1 | **NOT NULL** | **RESTRICT** | Menunjuk baris item asli (kuantitas retur $\le$ kuantitas beli). |
| 33 | `sales_return_inspections`| `sales_return_item_id`| `sales_return_items`| `id`| 1:1| **NOT NULL**| **CASCADE** | Status fisik barang retur (*sellable, quarantine, damaged*). |
| 34 | `approval_requests` | `tenant_id` | `tenants` | `id` | 1:N | **NOT NULL** | **CASCADE** | Permohonan otorisasi supervisor generik. |
| 35 | `approval_requests` | `branch_id` | `branches` | `id` | N:1 | **NULLABLE** | **RESTRICT** | Cabang tempat permohonan diajukan. |
| 36 | `approval_requests` | `requested_by` | `users` | `id` | N:1 | **NOT NULL** | **RESTRICT** | Staf/kasir pemohon approval. |
| 37 | `approval_requests` | `approved_by` | `users` | `id` | N:1 | **NULLABLE** | **RESTRICT** | Supervisor penyetuju via PIN/token. |
| 38 | `offline_sync_batches`| `pos_terminal_id`| `pos_terminals`| `id`| N:1 | **NOT NULL** | **CASCADE** | Batch paket sinkronisasi kasir offline PWA. |
| 39 | `offline_sync_items` | `offline_sync_batch_id`| `offline_sync_batches`| `id`| 1:N | **NOT NULL**| **CASCADE**| Status per transaksi di dalam batch sinkronisasi offline. |
| 40 | `pos_terminal_sync_states`| `pos_terminal_id`| `pos_terminals`| `id`| 1:1| **NOT NULL**| **CASCADE**| Penanda delta timestamp sinkronisasi katalog lokal. |

---

## 3. ATURAN INTEGRITAS BISNIS KHUSUS 2.2-C

### 1. Immutability Dokumen Penjualan Bersejarah
- Ketika status penjualan menjadi `sales.status = 'posted'`, seluruh baris `sale_items`, `sale_item_taxes`, `sale_discounts`, dan `sale_additional_charges` **TIDAK BOLEH DIEDIT ATAU DIHAPUS**.
- Snapshot harga jual (`unit_price`), harga pokok perolehan (`cost_snapshot`), nama produk, dan barcode tersimpan permanen di `sale_items` untuk menjamin integritas audit forensik bila data master di Modul 2 berubah di kemudian hari.

### 2. Universal Payment Model (Tender, Change & Net)
- Transaksi tunai kasir mencatat 3 komponen nilai:
  $$\text{Net Amount (Uang Bersih)} = \text{Tender Amount (Uang Diterima)} - \text{Change Amount (Kembalian)}$$
- `payment_allocations` mengalokasikan nilai `net_amount` ke faktur penjualan terkait hingga saldo sisa tagihan menjadi Rp0.
- Transaksi *Split Payment* (sebagian Tunai, sebagian QRIS/Transfer) membentuk 2 baris di `payments` yang masing-masing dialokasikan ke `sales.id` yang sama.

### 3. Rekonsiliasi Kas Laci Kasir (*Cash Drawer Balancing*)
- Saldo fisik kas laci dihitung otomatis saat shift kasir ditutup:
  $$\text{Expected Cash} = \text{Opening Cash} + \sum \text{Net Cash Sales} + \sum \text{Cash In} - \sum \text{Cash Out}$$
- Selisih kas (`actual_cash - expected_cash`) dicatat secara transparan di `cashier_shifts` dan diekspor ke Modul 6 sebagai selisih kas operasional.

### 4. Integritas Retur Berdasarkan Inspeksi Fisik
- Kuantitas retur barang divalidasi ketat: $\sum \text{sales\_return\_items.quantity} \le \text{sale\_items.quantity}$.
- Barang retur tidak boleh otomatis masuk ke stok siap jual:
  - Jika `sales_return_inspections.condition = 'sellable'`: Modul 4 memasukkan kembali ke stok gudang aktif.
  - Jika `condition = 'damaged'`: Barang dialihkan ke gudang rusak (*damaged warehouse*) dan dilarang dijual kembali.
